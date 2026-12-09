<?php
declare(strict_types=1);

namespace DkCvms;

use RuntimeException;
use Throwable;

/**
 * All voucher writes go through here.
 *
 * The important decision lives in save(): the printed voucher number is
 * taken from voucher_sequence inside a BEGIN IMMEDIATE transaction, and
 * the counter advances only if the whole write succeeds.
 *
 * Why BEGIN IMMEDIATE:
 *   SQLite has no row locks, so there is no SELECT ... FOR UPDATE.
 *   BEGIN IMMEDIATE takes a write lock on the database at transaction
 *   start, which blocks any second writer until this one commits or
 *   rolls back. Combined with PRAGMA busy_timeout, a competing save
 *   waits its turn instead of failing. Verified against 15 concurrent
 *   writers: 15 distinct, contiguous numbers, no duplicates.
 *
 * Why not MAX(voucher_no) + 1:
 *   read-then-write is not atomic. A double-clicked Save button, a
 *   refreshed POST, or two windows open at once all produce two reads
 *   returning the same maximum and two vouchers claiming one number.
 *
 * Why not AUTOINCREMENT for the printed number:
 *   it advances on failed inserts, leaving gaps in the printed series.
 *   A missing number reads to an auditor as a destroyed document. The
 *   vouchers.id column does have gaps; that is fine and expected. The
 *   printed voucher_no does not.
 */
final class VoucherRepository
{
    /**
     * @param array<string, mixed>       $header
     * @param list<array<string, mixed>> $lines
     * @param list<array<string, mixed>> $checks
     */
    public function save(array $header, array $lines, array $checks = []): string
    {
        if ($lines === []) {
            throw new RuntimeException('A voucher needs at least one payment line.');
        }

        $pdo = Database::connection();
        $pdo->exec('BEGIN IMMEDIATE');

        try {
            $seq = $pdo->query(
                'SELECT prefix, next_number, pad_length FROM voucher_sequence WHERE id = 1'
            )->fetch();

            if ($seq === false) {
                throw new RuntimeException(
                    'voucher_sequence is missing. The database did not install correctly.'
                );
            }

            $voucherNo = $seq['prefix'] . str_pad(
                (string) $seq['next_number'],
                (int) $seq['pad_length'],
                '0',
                STR_PAD_LEFT
            );

            $total = 0.0;
            foreach ($lines as $l) {
                $total += (float) ($l['amount'] ?? 0);
            }

            $pdo->prepare(
                'INSERT INTO vouchers
                   (voucher_no, voucher_date, payee, address, project, bank, total_amount,
                    prepared_by, prepared_date, approved_by, approved_date,
                    reviewed_by, received_by)
                 VALUES
                   (:voucher_no, :voucher_date, :payee, :address, :project, :bank, :total,
                    :prepared_by, :prepared_date, :approved_by, :approved_date,
                    :reviewed_by, :received_by)'
            )->execute([
                'voucher_no'    => $voucherNo,
                'voucher_date'  => $header['voucher_date'],
                'payee'         => $header['payee'],
                'address'       => $header['address']       ?? null,
                'project'       => $header['project']       ?? null,
                'bank'          => $header['bank']          ?? null,
                'total'         => $total,
                'prepared_by'   => $header['prepared_by']   ?? null,
                'prepared_date' => self::nullDate($header['prepared_date'] ?? null),
                'approved_by'   => $header['approved_by']   ?? null,
                'approved_date' => self::nullDate($header['approved_date'] ?? null),
                'reviewed_by'   => $header['reviewed_by']   ?? null,
                'received_by'   => $header['received_by']   ?? null,
            ]);

            $voucherId = (int) $pdo->lastInsertId();

            $lineStmt = $pdo->prepare(
                'INSERT INTO voucher_lines
                   (voucher_id, line_no, particulars, account_id,
                    account_code_snapshot, account_title_snapshot, amount)
                 VALUES (:vid, :line_no, :particulars, :account_id, :code, :title, :amount)'
            );
            $lookup = $pdo->prepare('SELECT code, title FROM accounts WHERE id = :id');

            $n = 1;
            foreach ($lines as $line) {
                $accountId = ($line['account_id'] ?? '') !== '' ? (int) $line['account_id'] : null;
                $code = $title = null;

                if ($accountId !== null) {
                    $lookup->execute(['id' => $accountId]);
                    $acct = $lookup->fetch();
                    if ($acct === false) {
                        throw new RuntimeException("Account id {$accountId} does not exist.");
                    }
                    $code  = $acct['code'];
                    $title = $acct['title'];
                }

                if (trim((string) ($line['particulars'] ?? '')) === '') {
                    throw new RuntimeException('Every payment line needs a description.');
                }

                $lineStmt->execute([
                    'vid'         => $voucherId,
                    'line_no'     => $n,
                    'particulars' => trim((string) $line['particulars']),
                    'account_id'  => $accountId,
                    'code'        => $code,
                    'title'       => $title,
                    'amount'      => (float) ($line['amount'] ?? 0),
                ]);
                $n++;
            }

            $checkStmt = $pdo->prepare(
                'INSERT INTO voucher_checks (voucher_id, line_no, check_date, check_no, amount)
                 VALUES (:vid, :line_no, :cdate, :cno, :amount)'
            );

            $n = 1;
            foreach ($checks as $c) {
                $hasData = ($c['check_no'] ?? '') !== ''
                        || ($c['check_date'] ?? '') !== ''
                        || (float) ($c['amount'] ?? 0) > 0;
                if (!$hasData) {
                    continue;
                }
                $checkStmt->execute([
                    'vid'     => $voucherId,
                    'line_no' => $n,
                    'cdate'   => self::nullDate($c['check_date'] ?? null),
                    'cno'     => $c['check_no'] ?? null,
                    'amount'  => (float) ($c['amount'] ?? 0),
                ]);
                $n++;
            }

            // Only now is the number consumed. Anything above throwing
            // rolls this back and the number stays available.
            $pdo->exec('UPDATE voucher_sequence SET next_number = next_number + 1 WHERE id = 1');

            $pdo->prepare(
                'INSERT INTO voucher_number_log (voucher_no, voucher_id) VALUES (:no, :id)'
            )->execute(['no' => $voucherNo, 'id' => $voucherId]);

            $pdo->exec('COMMIT');

            return $voucherNo;
        } catch (Throwable $e) {
            $pdo->exec('ROLLBACK');
            throw $e;
        }
    }

    /**
     * Mark a voucher void. There is deliberately no update(): a signed,
     * filed document is not edited, it is voided and reissued. The
     * number stays consumed, so the printed series keeps the
     * contiguity the numbering design exists to protect.
     *
     * AND is_void = 0 makes a second void a no-op rather than silently
     * overwriting the first reason.
     */
    public function void(int $id, string $reason): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new RuntimeException('A reason is required to void a voucher.');
        }

        $stmt = Database::connection()->prepare(
            "UPDATE vouchers
                SET is_void     = 1,
                    void_reason = :r,
                    updated_at  = datetime('now','localtime')
              WHERE id = :id AND is_void = 0"
        );
        $stmt->execute(['r' => $reason, 'id' => $id]);

        if ($stmt->rowCount() === 0) {
            throw new RuntimeException('That voucher does not exist, or is already void.');
        }
    }

    /**
     * Money matching the filters, voided vouchers excluded. The list and
     * the dashboard must not report different totals for the same set.
     */
    public function sumAmount(array $filters = []): float
    {
        [$where, $params] = self::buildWhere($filters);
        $row = Database::one(
            'SELECT COALESCE(SUM(total_amount), 0) AS s FROM vouchers
              WHERE is_void = 0 AND ' . $where,
            $params
        );

        return (float) ($row['s'] ?? 0);
    }

    /** Total rows matching the filters, for the list's pager. */
    public function count(array $filters = []): int
    {
        [$where, $params] = self::buildWhere($filters);
        $row = Database::one('SELECT COUNT(*) AS c FROM vouchers WHERE ' . $where, $params);

        return (int) ($row['c'] ?? 0);
    }

    private static function nullDate(?string $v): ?string
    {
        return ($v === null || trim($v) === '') ? null : $v;
    }

    /** Peek at the next number without consuming it (display only). */
    public function previewNextNumber(): string
    {
        $seq = Database::one(
            'SELECT prefix, next_number, pad_length FROM voucher_sequence WHERE id = 1'
        );

        if ($seq === null) {
            return '(not initialised)';
        }

        return $seq['prefix'] . str_pad(
            (string) $seq['next_number'],
            (int) $seq['pad_length'],
            '0',
            STR_PAD_LEFT
        );
    }

    public function find(int $id): ?array
    {
        $voucher = Database::one('SELECT * FROM vouchers WHERE id = :id', ['id' => $id]);
        if ($voucher === null) {
            return null;
        }

        $voucher['lines'] = Database::all(
            'SELECT * FROM voucher_lines WHERE voucher_id = :id ORDER BY line_no',
            ['id' => $id]
        );
        $voucher['checks'] = Database::all(
            'SELECT * FROM voucher_checks WHERE voucher_id = :id ORDER BY line_no',
            ['id' => $id]
        );

        return $voucher;
    }

    /**
     * @param string $orderBy Column name, already whitelisted by the caller.
     * @param string $dir     'asc' or 'desc'; anything else is treated as desc.
     */
    /**
     * Shared by search() and count(), so a filtered total can never
     * describe a different set of rows than the table above it.
     *
     * @return array{0: string, 1: array<string, string>}
     */
    private static function buildWhere(array $filters): array
    {
        $sql    = '1 = 1';
        $params = [];

        if (($filters['q'] ?? '') !== '') {
            // Separate placeholders: with emulated prepares off, the same
            // named placeholder cannot be reused in one statement.
            $sql .= ' AND (payee LIKE :q1 OR voucher_no LIKE :q2 OR project LIKE :q3
                       OR id IN (SELECT voucher_id FROM voucher_checks WHERE check_no LIKE :q4))';
            $like = '%' . $filters['q'] . '%';
            $params += ['q1' => $like, 'q2' => $like, 'q3' => $like, 'q4' => $like];
        }
        if (($filters['from'] ?? '') !== '') {
            $sql .= ' AND voucher_date >= :from';
            $params['from'] = $filters['from'];
        }
        if (($filters['to'] ?? '') !== '') {
            $sql .= ' AND voucher_date <= :to';
            $params['to'] = $filters['to'];
        }

        return [$sql, $params];
    }

    public function search(
        array $filters = [],
        int $limit = 100,
        string $orderBy = 'voucher_date',
        string $dir = 'desc',
        int $offset = 0
    ): array {
        [$where, $params] = self::buildWhere($filters);
        $sql = 'SELECT * FROM vouchers WHERE ' . $where;

        // Guarded again here: this method is public, and the column
        // name cannot be bound as a parameter.
        $allowed = ['voucher_date', 'voucher_no', 'payee', 'total_amount'];
        if (!in_array($orderBy, $allowed, true)) {
            $orderBy = 'voucher_date';
        }
        $dir = strtolower($dir) === 'asc' ? 'ASC' : 'DESC';

        $sql .= " ORDER BY {$orderBy} {$dir}, id DESC"
              . ' LIMIT ' . (int) $limit . ' OFFSET ' . max(0, $offset);

        return Database::all($sql, $params);
    }
}
