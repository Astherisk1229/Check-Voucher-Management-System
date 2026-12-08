<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/layout.php';

use DkCvms\Database;
use DkCvms\VoucherRepository;

$repo     = new VoucherRepository();
$accounts = Database::all(
    'SELECT id, code, title FROM accounts WHERE is_active = 1 ORDER BY title'
);

// The printed form's capacity. Both this form and voucher_print.php read
// these, so the box depth on screen always matches the box on paper.
$maxLines  = (int) config('print.max_lines', 7);
$maxChecks = (int) config('print.max_checks', 5);

/**
 * Amounts arrive as free text so a value pasted from the old Excel file
 * ("32,500.00", or with a non-breaking space) is accepted rather than
 * silently becoming 0.00. Returns null for a blank cell.
 */
$parseAmount = static function (string $raw, string $where) use (&$parseAmount): ?float {
    $clean = str_replace([',', ' ', "\xC2\xA0", "\u{20B1}"], '', trim($raw));
    if ($clean === '') {
        return null;
    }
    if (!is_numeric($clean)) {
        throw new RuntimeException(sprintf('%s: "%s" is not a valid amount.', $where, $raw));
    }
    return (float) $clean;
};

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $lines = [];
        foreach ($_POST['line_particulars'] ?? [] as $i => $particulars) {
            $particulars = trim((string) $particulars);
            $rawAmount   = (string) ($_POST['line_amount'][$i] ?? '');
            $amount      = $parseAmount($rawAmount, sprintf('Line %d', $i + 1));
            $accountId   = $_POST['line_account'][$i] ?? '';

            if ($particulars === '' && $amount === null && $accountId === '') {
                continue;   // row left blank
            }
            if ($particulars === '') {
                throw new RuntimeException(sprintf(
                    'Line %d has an amount or an account but no description.', $i + 1
                ));
            }
            $amount ??= 0.0;
            $lines[] = [
                'particulars' => $particulars,
                'account_id'  => $accountId,
                'amount'      => $amount,
            ];
        }

        if ($lines === []) {
            throw new RuntimeException('Enter at least one payment line.');
        }

        $checks = [];
        foreach ($_POST['check_no'] ?? [] as $i => $cno) {
            $checks[] = [
                'check_no'   => trim((string) $cno),
                'check_date' => $_POST['check_date'][$i] ?? '',
                'amount'     => $parseAmount(
                    (string) ($_POST['check_amount'][$i] ?? ''),
                    sprintf('Check %d', $i + 1)
                ) ?? 0.0,
            ];
        }

        if (trim((string) ($_POST['payee'] ?? '')) === '') {
            throw new RuntimeException('Payee is required.');
        }

        $lineTotal  = array_sum(array_column($lines, 'amount'));
        $checkTotal = array_sum(array_column($checks, 'amount'));

        // If any check is entered, the checks must settle the voucher in
        // full. Catching this here is cheaper than catching it at the bank.
        if ($checkTotal > 0 && abs($checkTotal - $lineTotal) > 0.005) {
            throw new RuntimeException(sprintf(
                'Checks total %s but the voucher totals %s. Difference: %s.',
                money($checkTotal), money($lineTotal), money(abs($checkTotal - $lineTotal))
            ));
        }

        $repo->save([
            'voucher_date'  => $_POST['voucher_date'] ?: date('Y-m-d'),
            'payee'         => trim((string) $_POST['payee']),
            'address'       => trim((string) ($_POST['address'] ?? '')),
            'project'       => trim((string) ($_POST['project'] ?? '')),
            'bank'          => trim((string) ($_POST['bank'] ?? '')),
            'prepared_by'   => trim((string) ($_POST['prepared_by'] ?? '')),
            'prepared_date' => $_POST['prepared_date'] ?? '',
            'approved_by'   => trim((string) ($_POST['approved_by'] ?? '')),
            'approved_date' => $_POST['approved_date'] ?? '',
            'reviewed_by'   => trim((string) ($_POST['reviewed_by'] ?? '')),
            'received_by'   => trim((string) ($_POST['received_by'] ?? '')),
        ], $lines, $checks);

        // POST/redirect/GET: refreshing after a save must not resubmit it.
        $saved = Database::one('SELECT id FROM vouchers ORDER BY id DESC LIMIT 1');
        header('Location: voucher_print.php?id=' . (int) $saved['id'] . '&saved=1');
        exit;
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

layout_head('New Voucher', 'voucher_new.php');
?>

<h1>New Check Voucher</h1>
<p class="subtitle">
    Next CV No.: <span class="badge next"><?= e($repo->previewNextNumber()) ?></span>
    &mdash; assigned when you save, not now. Closing this page without saving uses nothing.
</p>

<?php if ($error !== null): ?>
    <div class="alert error"><?= e($error) ?></div>
<?php endif; ?>

<form method="post" id="voucherForm">
    <div class="card">
        <div class="grid cols-3">
            <div style="grid-column: span 2">
                <label for="payee">Payee</label>
                <input type="text" id="payee" name="payee" required
                       value="<?= e($_POST['payee'] ?? '') ?>">
            </div>
            <div>
                <label for="voucher_date">Date</label>
                <input type="date" id="voucher_date" name="voucher_date"
                       value="<?= e($_POST['voucher_date'] ?? date('Y-m-d')) ?>" required>
            </div>
        </div>
        <div class="grid cols-3" style="margin-top:14px">
            <div style="grid-column: span 2">
                <label for="address">Address</label>
                <input type="text" id="address" name="address" value="<?= e($_POST['address'] ?? '') ?>">
            </div>
            <div>
                <label for="project">Project</label>
                <input type="text" id="project" name="project" value="<?= e($_POST['project'] ?? '') ?>">
            </div>
        </div>
        <div style="margin-top:14px">
            <label for="bank">Bank</label>
            <input type="text" id="bank" name="bank" value="<?= e($_POST['bank'] ?? '') ?>">
        </div>
    </div>

    <div class="card">
        <label style="margin-bottom:10px">For payment of the following</label>
        <table class="data" id="linesTable">
            <thead>
                <tr>
                    <th style="width:48%">Description</th>
                    <th style="width:32%">Account</th>
                    <th class="num" style="width:20%">Amount</th>
                </tr>
            </thead>
            <tbody>
                <?php
                // Render whatever was posted, so a rejected save never
                // discards typed rows. Falls back to the printed capacity.
                $postParts = $_POST['line_particulars'] ?? [];
                $postAccts = $_POST['line_account']     ?? [];
                $postAmts  = $_POST['line_amount']      ?? [];
                $lineRows  = max($maxLines, count($postParts));
                for ($i = 0; $i < $lineRows; $i++):
                    $selAcct = (string) ($postAccts[$i] ?? '');
                ?>
                <tr>
                    <td><input type="text" name="line_particulars[]"
                               value="<?= e($postParts[$i] ?? '') ?>"></td>
                    <td>
                        <select name="line_account[]">
                            <option value="">-- select --</option>
                            <?php foreach ($accounts as $a): ?>
                                <option value="<?= (int) $a['id'] ?>"
                                    <?= $selAcct === (string) $a['id'] ? 'selected' : '' ?>>
                                    <?= e($a['title']) ?> &mdash; <?= e($a['code']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                    <td><input type="text" inputmode="decimal" class="num lineAmt"
                               name="line_amount[]" value="<?= e($postAmts[$i] ?? '') ?>"></td>
                </tr>
                <?php endfor; ?>
            </tbody>
            <tfoot>
                <tr>
                    <th colspan="2" style="text-align:right">Total</th>
                    <th class="num" id="lineTotal">0.00</th>
                </tr>
            </tfoot>
        </table>
        <button type="button" class="btn secondary small" id="addLine" style="margin-top:12px">
            + Add line
        </button>
        <span class="cap-note" id="lineCap"></span>
    </div>

    <div class="card">
        <label style="margin-bottom:10px">Check(s) issued</label>
        <table class="data" id="checksTable">
            <thead>
                <tr>
                    <th style="width:34%">Check date</th>
                    <th style="width:34%">Check number</th>
                    <th class="num" style="width:32%">Amount</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $postCDates = $_POST['check_date']   ?? [];
                $postCNos   = $_POST['check_no']     ?? [];
                $postCAmts  = $_POST['check_amount'] ?? [];
                $checkRows  = max($maxChecks, count($postCNos));
                for ($i = 0; $i < $checkRows; $i++):
                ?>
                <tr>
                    <td><input type="date" name="check_date[]"
                               value="<?= e($postCDates[$i] ?? '') ?>"></td>
                    <td><input type="text" name="check_no[]"
                               value="<?= e($postCNos[$i] ?? '') ?>"></td>
                    <td><input type="text" inputmode="decimal" class="num checkAmt"
                               name="check_amount[]" value="<?= e($postCAmts[$i] ?? '') ?>"></td>
                </tr>
                <?php endfor; ?>
            </tbody>
            <tfoot>
                <tr>
                    <th colspan="2" style="text-align:right">Total</th>
                    <th class="num" id="checkTotal">0.00</th>
                </tr>
            </tfoot>
        </table>
        <button type="button" class="btn secondary small" id="addCheck" style="margin-top:12px">
            + Add check
        </button>
        <span class="cap-note" id="checkCap"></span>
        <div class="balance-note" id="balanceNote"></div>
    </div>

    <div class="card">
        <div class="grid cols-2">
            <div>
                <label for="prepared_by">Prepared by</label>
                <input type="text" id="prepared_by" name="prepared_by" value="<?= e($_POST['prepared_by'] ?? '') ?>">
            </div>
            <div>
                <label for="approved_by">Approved by</label>
                <input type="text" id="approved_by" name="approved_by" value="<?= e($_POST['approved_by'] ?? '') ?>">
            </div>
        </div>
        <div class="grid cols-2" style="margin-top:14px">
            <div>
                <label for="prepared_date">Date prepared</label>
                <input type="date" id="prepared_date" name="prepared_date" value="<?= e($_POST['prepared_date'] ?? date('Y-m-d')) ?>">
            </div>
            <div>
                <label for="approved_date">Date approved</label>
                <input type="date" id="approved_date" name="approved_date" value="<?= e($_POST['approved_date'] ?? '') ?>">
            </div>
        </div>
        <div class="grid cols-2" style="margin-top:14px">
            <div>
                <label for="reviewed_by">Reviewed by</label>
                <input type="text" id="reviewed_by" name="reviewed_by" value="<?= e($_POST['reviewed_by'] ?? '') ?>">
            </div>
            <div>
                <label for="received_by">Payment received by</label>
                <input type="text" id="received_by" name="received_by" value="<?= e($_POST['received_by'] ?? '') ?>">
            </div>
        </div>
        <div style="margin-top:18px; display:flex; gap:10px">
            <button type="submit" class="btn" id="saveBtn">Save &amp; print</button>
            <a class="btn secondary" href="index.php">Cancel</a>
        </div>
    </div>
</form>

<script>
window.CVMS_CAP = {
    lines:  <?= (int) $maxLines ?>,
    checks: <?= (int) $maxChecks ?>
};
</script>
<script src="assets/js/voucher-form.js"></script>

<?php layout_foot(); ?>
