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
$parseAmount = static function (string $raw, string $where): ?float {
    // Normalise the currency sign and the several Unicode spaces Excel
    // pastes, but do NOT remove the separators yet.
    $norm = str_replace(
        ["\u{20B1}", "\u{00A0}", "\u{2007}", "\u{2009}", "\u{202F}"],
        ['', ' ', ' ', ' ', ' '],
        trim($raw)
    );
    if ($norm === '') {
        return null;
    }

    // Validate the GROUPING before stripping anything. Stripping first
    // turns the European "32 500,00" into 3250000 - a silent hundredfold
    // error on a signed cheque. Commas and spaces are accepted only as
    // thousands separators in groups of three.
    //
    // Deliberately not is_numeric(), which takes '1e-3' and '  12';
    // deliberately not a prefix match, since the client's parseFloat()
    // would otherwise read '74OO' as 74. Both ends accept or reject the
    // whole string, and neither accepts a sign.
    $grouped = '/^(?:\d{1,3}(?:[, ]\d{3})+|\d+)(?:\.\d{1,2})?$/';
    if (preg_match($grouped, $norm) !== 1) {
        throw new RuntimeException(sprintf('%s: "%s" is not a valid amount.', $where, $raw));
    }

    return (float) str_replace([',', ' '], '', $norm);
};

/**
 * The grids post parallel arrays. A hand-made or malformed POST can
 * send a scalar where an array is expected, or an array where a string
 * is expected; count() and e() are both fatal on those under
 * strict_types. Normalise the shape once, here, and read only these.
 */
$postList = static function (mixed $v): array {
    if (!is_array($v)) {
        return [];
    }
    return array_map(
        static fn (mixed $x): string => is_scalar($x) || $x === null ? (string) $x : '',
        $v
    );
};

$postParts  = $postList($_POST['line_particulars'] ?? null);
$postAccts  = $postList($_POST['line_account']     ?? null);
$postAmts   = $postList($_POST['line_amount']      ?? null);
$postCDates = $postList($_POST['check_date']       ?? null);
$postCNos   = $postList($_POST['check_no']         ?? null);
$postCAmts  = $postList($_POST['check_amount']     ?? null);

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $lines = [];
        foreach ($postParts as $i => $particulars) {
            $particulars = trim($particulars);
            $amount      = $parseAmount($postAmts[$i] ?? '', sprintf('Line %d', $i + 1));
            $accountId   = $postAccts[$i] ?? '';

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
        foreach ($postCNos as $i => $cno) {
            $checks[] = [
                'check_no'   => trim($cno),
                'check_date' => $postCDates[$i] ?? '',
                'amount'     => $parseAmount(
                    $postCAmts[$i] ?? '',
                    sprintf('Check %d', $i + 1)
                ) ?? 0.0,
            ];
        }

        if (trim((string) ($_POST['payee'] ?? '')) === '') {
            throw new RuntimeException('Payee is required.');
        }

        $lineTotal  = array_sum(array_column($lines, 'amount'));
        $checkTotal = array_sum(array_column($checks, 'amount'));

        if (count($lines) > $maxLines) {
            throw new RuntimeException(sprintf(
                '%d payment lines will not fit the printed form, which holds %d. '
                . 'Put the rest on a continuation voucher.',
                count($lines), $maxLines
            ));
        }

        $usedChecks = array_filter(
            $checks,
            static fn (array $c): bool => $c['check_no'] !== ''
                || trim((string) $c['check_date']) !== ''
                || (float) $c['amount'] !== 0.0
        );
        if (count($usedChecks) > $maxChecks) {
            throw new RuntimeException(sprintf(
                '%d checks will not fit the printed form, which holds %d.',
                count($usedChecks), $maxChecks
            ));
        }

        // Settle on whether a check was ENTERED, not on whether the
        // total is positive. Guarding with $checkTotal > 0 meant a
        // check row with a number but no amount, or two checks netting
        // to zero, skipped this rule entirely and saved unsettled.
        if ($usedChecks !== [] && abs($checkTotal - $lineTotal) > 0.005) {
            throw new RuntimeException(sprintf(
                'Checks total %s but the voucher totals %s. Difference: %s.',
                money($checkTotal), money($lineTotal), money(abs($checkTotal - $lineTotal))
            ));
        }

        $voucherNo = $repo->save([
            'voucher_date'  => ($_POST['voucher_date'] ?? '') ?: date('Y-m-d'),
            'payee'         => trim((string) ($_POST['payee'] ?? '')),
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
        // Look the row up by the number save() returned rather than by
        // "newest row", which is only correct while exactly one writer
        // exists - the case the numbering design explicitly does not
        // assume.
        $saved = Database::one(
            'SELECT id FROM vouchers WHERE voucher_no = :no',
            ['no' => $voucherNo]
        );
        header('Location: voucher_print.php?id=' . (int) ($saved['id'] ?? 0) . '&saved=1');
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
                $lineRows = max($maxLines, count($postParts));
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
                $checkRows = max($maxChecks, count($postCNos));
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
