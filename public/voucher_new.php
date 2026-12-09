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
// Values already typed on past vouchers, offered as suggestions. The
// signatories genuinely change per voucher, so these are suggestions,
// never defaults - she still picks, she just stops retyping.
$suggestFor = static function (string $column): array {
    // $column comes only from the whitelist below, never from input.
    return array_column(Database::all(
        "SELECT DISTINCT {$column} AS v FROM vouchers
          WHERE {$column} IS NOT NULL AND TRIM({$column}) <> ''
       ORDER BY {$column} LIMIT 200"
    ), 'v');
};
$suggest = [];
foreach (['payee', 'address', 'bank', 'prepared_by',
          'approved_by', 'reviewed_by', 'received_by'] as $column) {
    $suggest[$column] = $suggestFor($column);
}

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
    // The inputs were type=number min=0 before they had to accept
    // separators, so the browser used to reject this. Nothing else
    // does: a negative check total would make the settlement rule
    // below ($checkTotal > 0) skip entirely, saving a voucher whose
    // checks do not match it.
    if ((float) $clean < 0) {
        throw new RuntimeException(sprintf('%s: an amount cannot be negative.', $where));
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
    <div class="alert error" role="alert"><?= e($error) ?></div>
<?php endif; ?>

<?php
// One datalist per suggestible field.
foreach ($suggest as $column => $values):
    if ($values === []) { continue; } ?>
    <datalist id="dl_<?= e($column) ?>">
        <?php foreach ($values as $v): ?><option value="<?= e($v) ?>"><?php endforeach; ?>
    </datalist>
<?php endforeach; ?>

<form method="post" id="voucherForm">
    <div class="card">
        <div class="grid cols-3">
            <div style="grid-column: span 2">
                <label for="payee">Payee</label>
                <input type="text" id="payee" name="payee" required autofocus
                       list="dl_payee" autocomplete="off"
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
                <input type="text" id="address" name="address" list="dl_address" autocomplete="off"
                   value="<?= e($_POST['address'] ?? '') ?>">
            </div>
            <div>
                <label for="project">Project</label>
                <input type="text" id="project" name="project" value="<?= e($_POST['project'] ?? '') ?>">
            </div>
        </div>
        <div style="margin-top:14px">
            <label for="bank">Bank</label>
            <input type="text" id="bank" name="bank" list="dl_bank" autocomplete="off"
                   value="<?= e($_POST['bank'] ?? '') ?>">
        </div>
    </div>

    <div class="card">
        <label style="margin-bottom:10px">For payment of the following</label>
        <table class="data" id="linesTable">
            <thead>
                <tr>
                    <!-- Matches the printed voucher's column exactly; she is
                         transcribing from the paper form. -->
                    <th scope="col" style="width:44%">For payment of the following</th>
                    <th scope="col" style="width:32%">Account</th>
                    <th scope="col" class="num" style="width:18%">Amount</th>
                    <th style="width:38px"><span class="sr-only">Remove</span></th>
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
                               aria-label="Line <?= $i + 1 ?> description"
                               value="<?= e($postParts[$i] ?? '') ?>"></td>
                    <td>
                        <select name="line_account[]" aria-label="Line <?= $i + 1 ?> account">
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
                               name="line_amount[]" aria-label="Line <?= $i + 1 ?> amount"
                               value="<?= e($postAmts[$i] ?? '') ?>"></td>
                    <td><button type="button" class="rowDel"
                                aria-label="Remove line <?= $i + 1 ?>">&times;</button></td>
                </tr>
                <?php endfor; ?>
            </tbody>
            <tfoot>
                <tr>
                    <th colspan="2" style="text-align:right">Total</th>
                    <th class="num" id="lineTotal">0.00</th>
                    <th></th>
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
                    <th scope="col" style="width:34%">Check date</th>
                    <th scope="col" style="width:34%">Check number</th>
                    <th scope="col" class="num" style="width:30%">Amount</th>
                    <th style="width:38px"><span class="sr-only">Remove</span></th>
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
                               aria-label="Check <?= $i + 1 ?> date"
                               value="<?= e($postCDates[$i] ?? '') ?>"></td>
                    <td><input type="text" name="check_no[]"
                               aria-label="Check <?= $i + 1 ?> number"
                               value="<?= e($postCNos[$i] ?? '') ?>"></td>
                    <td><input type="text" inputmode="decimal" class="num checkAmt"
                               name="check_amount[]" aria-label="Check <?= $i + 1 ?> amount"
                               value="<?= e($postCAmts[$i] ?? '') ?>"></td>
                    <td><button type="button" class="rowDel"
                                aria-label="Remove check <?= $i + 1 ?>">&times;</button></td>
                </tr>
                <?php endfor; ?>
            </tbody>
            <tfoot>
                <tr>
                    <th colspan="2" style="text-align:right">Total</th>
                    <th class="num" id="checkTotal">0.00</th>
                    <th></th>
                </tr>
            </tfoot>
        </table>
        <button type="button" class="btn secondary small" id="addCheck" style="margin-top:12px">
            + Add check
        </button>
        <span class="cap-note" id="checkCap"></span>
        <div class="balance-note" id="balanceNote" aria-live="polite" aria-atomic="true"></div>
    </div>

    <div class="card">
        <?php
        // Name and date are grouped per signatory, so Tab runs
        // prepared_by -> prepared_date rather than jumping across the
        // grid to approved_by. Dates are not pre-filled: a date
        // printing above an empty name line is worse than a blank.
        $signatories = [
            ['prepared_by',  'Prepared by',          'prepared_date', 'Date prepared'],
            ['approved_by',  'Approved by',          'approved_date', 'Date approved'],
            ['reviewed_by',  'Reviewed by',          null,            null],
            ['received_by',  'Payment received by',  null,            null],
        ];
        ?>
        <div class="grid cols-2">
            <?php foreach ($signatories as [$nameF, $nameL, $dateF, $dateL]): ?>
            <div>
                <label for="<?= e($nameF) ?>"><?= e($nameL) ?></label>
                <input type="text" id="<?= e($nameF) ?>" name="<?= e($nameF) ?>"
                       list="dl_<?= e($nameF) ?>" autocomplete="off"
                       value="<?= e($_POST[$nameF] ?? '') ?>">
                <?php if ($dateF !== null): ?>
                    <label for="<?= e($dateF) ?>" style="margin-top:10px"><?= e($dateL) ?></label>
                    <input type="date" id="<?= e($dateF) ?>" name="<?= e($dateF) ?>"
                           value="<?= e($_POST[$dateF] ?? '') ?>">
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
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
