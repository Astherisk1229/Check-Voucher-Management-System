<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use DkCvms\VoucherRepository;

$id   = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$repo = new VoucherRepository();

/*
 * Demo mode: ?demo=1 renders a sample voucher without touching the
 * database, so the A4 layout can be checked against DK Trading's
 * paper form before any data entry exists.
 */
if (isset($_GET['demo'])) {
    $voucher = [
        'voucher_no'    => 'SAMPLE',
        'is_demo'       => true,
        'voucher_date'  => date('Y-m-d'),
        'payee'         => 'Southern Mindanao Hardware Supply',
        'address'       => "Nat'l Highway, Isulan, Sultan Kudarat",
        'project'       => 'Warehouse Re-roofing',
        'bank'          => 'Metrobank - Isulan Branch',
        'total_amount'  => '45750.00',
        'prepared_by'   => 'J. Morales',
        'prepared_date' => date('Y-m-d'),
        'approved_by'   => 'D. Kahn',
        'approved_date' => date('Y-m-d'),
        'reviewed_by'   => 'L. Santos',
        'received_by'   => '',
        'lines' => [
            ['particulars' => 'Corrugated GI sheets, ga. 26 x 10ft (120 pcs)',
             'account_title_snapshot' => 'Purchases',            'amount' => '32500.00'],
            ['particulars' => 'Tekscrew and roofing accessories',
             'account_title_snapshot' => 'Purchases',            'amount' => '4250.00'],
            ['particulars' => 'Hauling, Tacurong to Isulan',
             'account_title_snapshot' => 'Freight and Handling', 'amount' => '6000.00'],
            ['particulars' => 'Labor - installation crew, 3 days',
             'account_title_snapshot' => 'Professional Fees',    'amount' => '3000.00'],
        ],
        'checks' => [
            ['check_date' => date('Y-m-d'), 'check_no' => '0004871', 'amount' => '30000.00'],
            ['check_date' => date('Y-m-d', strtotime('+30 days')),
             'check_no' => '0004872', 'amount' => '15750.00'],
        ],
    ];
} else {
    $voucher = $repo->find($id);
    if ($voucher === null) {
        http_response_code(404);
        echo 'Voucher not found. Try <a href="?demo=1">the layout demo</a>.';
        exit;
    }
}

/** Render one copy of the voucher. */
function render_copy(array $v): void
{
    // Blank rows keep the box a constant depth. Shared with the entry
    // form via config so the two can never disagree.
    $minLineRows  = (int) config('print.max_lines', 7);
    $minCheckRows = (int) config('print.max_checks', 5);

    $lines  = $v['lines']  ?? [];
    $checks = $v['checks'] ?? [];

    $blankLines  = max(0, $minLineRows  - count($lines));
    $blankChecks = max(0, $minCheckRows - count($checks));

    $total = array_sum(array_map(static fn($l) => (float) $l['amount'], $lines));

    $logoPath = (string) config('company.logo', '');
    $hasLogo  = $logoPath !== '' && is_file(__DIR__ . '/' . $logoPath);
    $bar      = (string) config('form.bar_color', '#2E75B6');
    $nameCol  = (string) config('form.name_color', '#1E7B34');
    ?>
    <div class="voucher-copy">
<?php if (!empty($v['is_demo'])): ?>
        <div class="demo-mark">SAMPLE &mdash; NOT A VALID VOUCHER</div>
<?php elseif (!empty($v['is_void'])): ?>
        <div class="demo-mark void-mark">VOID</div>
        <?php if (!empty($v['void_reason'])): ?>
            <div class="void-reason">Voided: <?= e($v['void_reason']) ?></div>
        <?php endif; ?>
<?php endif; ?>

        <div class="v-letterhead">
            <?php if ($hasLogo): ?>
                <img class="v-logo" src="<?= e($logoPath) ?>" alt="">
            <?php else: ?>
                <div class="v-logo-slot">LOGO<br>HERE</div>
            <?php endif; ?>
            <div class="v-letterhead-text">
                <div class="v-company" style="color: <?= e($nameCol) ?>">
                    <?= e(config('company.name')) ?>
                </div>
                <div class="v-address"><?= e(config('company.address')) ?></div>
                <div class="v-tel"><?= e(config('company.tel')) ?></div>
            </div>
        </div>

        <div class="v-bar">
            <div class="v-bar-title" style="background: <?= e($bar) ?>">CHECK VOUCHER</div>
            <div class="v-bar-cvno">
                <div class="lbl">CV No.</div>
                <div class="val"><?= e($v['voucher_no']) ?></div>
            </div>
        </div>

        <table class="v-meta">
            <colgroup>
                <col style="width:14mm"><col>
                <col style="width:16mm"><col style="width:34mm">
                <col style="width:12mm"><col style="width:38mm">
            </colgroup>
            <tr>
                <td class="lbl">Payee:</td>
                <td class="val"><strong><?= e($v['payee']) ?></strong></td>
                <td class="lbl">Date:</td>
                <td class="val"><?= e(date('m/d/Y', strtotime($v['voucher_date']))) ?></td>
                <td class="bank-lbl" rowspan="2">Bank</td>
                <td class="bank-val" rowspan="2"><?= e($v['bank']) ?></td>
            </tr>
            <tr>
                <td class="lbl">Addrs:</td>
                <td class="val"><?= e($v['address']) ?></td>
                <td class="lbl">Project:</td>
                <td class="val"><?= e($v['project']) ?></td>
            </tr>
        </table>

        <table class="v-lines">
            <colgroup>
                <col><col style="width:40mm"><col style="width:30mm">
            </colgroup>
            <thead>
                <tr>
                    <th>For Payment of the Following:</th>
                    <th>Account</th>
                    <th>Amount</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($lines as $line): ?>
                <tr>
                    <td><?= e($line['particulars']) ?></td>
                    <td><?= e($line['account_title_snapshot']) ?></td>
                    <!-- The row exists, so print its figure. Blank here used to
                         mean "not positive", which is indistinguishable on paper
                         from an unfilled form. Padding rows are a separate loop. -->
                    <td class="num"><?= money($line['amount']) ?></td>
                </tr>
                <?php endforeach; ?>
                <?php for ($i = 0; $i < $blankLines; $i++): ?>
                <tr><td></td><td></td><td></td></tr>
                <?php endfor; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td class="total-label" colspan="2">Total</td>
                    <td class="num"><?= $lines === [] ? '-' : money($total) ?></td>
                </tr>
            </tfoot>
        </table>

        <table class="v-bottom">
            <tr>
                <td style="width:78mm">

                    <table class="v-checks">
                        <colgroup>
                            <col style="width:24mm"><col style="width:28mm"><col>
                        </colgroup>
                        <thead>
                            <tr>
                                <th>Check Date</th>
                                <th>Check Number</th>
                                <th>Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($checks as $c): ?>
                            <tr>
                                <td><?= $c['check_date'] ? e(date('m/d/Y', strtotime($c['check_date']))) : '' ?></td>
                                <td><?= e($c['check_no']) ?></td>
                                <td class="num"><?= money($c['amount']) ?></td>
                            </tr>
                            <?php endforeach; ?>
                            <?php for ($i = 0; $i < $blankChecks; $i++): ?>
                            <tr><td></td><td></td><td class="num"><?= $i === 0 && $checks === [] ? '-' : '' ?></td></tr>
                            <?php endfor; ?>
                        </tbody>
                    </table>

                </td>
                <td class="gap"></td>
                <td>

                    <table class="v-sign">
                        <colgroup><col style="width:50%"><col style="width:50%"></colgroup>
                        <tr>
                            <td class="tall">
                                <span class="slot-lbl">Prepared by:</span>
                                <span class="slot-val"><?= e($v['prepared_by']) ?></span>
                            </td>
                            <td class="tall">
                                <span class="slot-lbl">Approved by:</span>
                                <span class="slot-val"><?= e($v['approved_by']) ?></span>
                            </td>
                        </tr>
                        <tr>
                            <td class="shortr">
                                <span class="slot-lbl">Date:
                                    <?= $v['prepared_date'] ? e(date('m/d/Y', strtotime($v['prepared_date']))) : '' ?>
                                </span>
                            </td>
                            <td class="shortr">
                                <span class="slot-lbl">Date:
                                    <?= $v['approved_date'] ? e(date('m/d/Y', strtotime($v['approved_date']))) : '' ?>
                                </span>
                            </td>
                        </tr>
                        <tr>
                            <td class="tall">
                                <span class="slot-lbl">Reviewed by:</span>
                                <span class="slot-val"><?= e($v['reviewed_by']) ?></span>
                            </td>
                            <td class="tall right-lbl">
                                <span class="slot-lbl">Payment Received by:</span>
                                <span class="slot-val"><?= e($v['received_by']) ?></span>
                            </td>
                        </tr>
                    </table>

                </td>
            </tr>
        </table>

    </div>
    <?php
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Check Voucher <?= e($voucher['voucher_no']) ?> - <?= e(config('company.name')) ?></title>
<link rel="stylesheet" href="assets/css/print.css">
</head>
<body>

<?php if (isset($_GET['saved']) && !isset($_GET['demo'])): ?>
<div class="saved-bar no-print" role="status">
    Saved as CV <strong><?= e($voucher['voucher_no']) ?></strong>.
    <a href="voucher_new.php">Start another voucher</a>
</div>
<?php endif; ?>

<div class="print-bar no-print">
    <button type="button" onclick="window.print()">Print</button>
    <a class="secondary" href="voucher_list.php">Back to list</a>
    <span class="print-hint">
        Set paper to A4, scale 100%, and turn OFF headers and footers.
    </span>
</div>

<?php if (isset($_GET['saved']) && !isset($_GET['demo'])): ?>
<script>
/* The button says "Save & print", so print. Deferred to load so the
   letterhead image is in place before the dialog opens. */
window.addEventListener('load', function () { window.print(); });
</script>
<?php endif; ?>

<div class="sheet">
    <?php render_copy($voucher); ?>
    <div class="cut-line"></div>
    <?php render_copy($voucher); ?>
</div>

</body>
</html>
