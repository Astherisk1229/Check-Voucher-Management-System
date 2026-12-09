<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/layout.php';

use DkCvms\Database;
use DkCvms\VoucherRepository;

$repo = new VoucherRepository();

$stats = [
    'total'      => Database::one('SELECT COUNT(*) AS c FROM vouchers WHERE is_void = 0')['c'] ?? 0,
    // SQLite has no YEAR()/MONTH()/CURDATE(); strftime is the equivalent.
    'this_month' => Database::one(
        "SELECT COUNT(*) AS c, COALESCE(SUM(total_amount),0) AS total
           FROM vouchers
          WHERE strftime('%Y-%m', voucher_date) = strftime('%Y-%m', 'now', 'localtime')
            AND is_void = 0"
    ),
    'accounts'   => Database::one('SELECT COUNT(*) AS c FROM accounts WHERE is_active = 1')['c'] ?? 0,
];

$recent = $repo->search([], 8);

layout_head('Dashboard', 'index.php');
?>

<h1>Dashboard</h1>
<p class="subtitle">Check voucher preparation for <?= e(config('company.name')) ?>.</p>

<div class="grid cols-4" style="margin-bottom:20px">
    <div class="card" style="margin:0">
        <label>Next voucher no.</label>
        <div style="font-size:22px; font-weight:700; font-variant-numeric:tabular-nums">
            <?= e($repo->previewNextNumber()) ?>
        </div>
    </div>
    <div class="card" style="margin:0">
        <label>Vouchers this month</label>
        <div style="font-size:22px; font-weight:700"><?= (int) $stats['this_month']['c'] ?></div>
    </div>
    <div class="card" style="margin:0">
        <label>Disbursed this month</label>
        <div style="font-size:22px; font-weight:700">
            <?= money($stats['this_month']['total']) ?>
        </div>
    </div>
    <div class="card" style="margin:0">
        <label>Active accounts</label>
        <div style="font-size:22px; font-weight:700"><?= (int) $stats['accounts'] ?></div>
    </div>
</div>

<div style="margin-bottom:20px">
    <a class="btn" href="voucher_new.php">New check voucher</a>
</div>

<div class="card" style="padding:0; overflow:hidden">
<?php if ($recent === []): ?>
    <div class="empty">No vouchers yet. <a href="voucher_new.php">Create the first one</a>.</div>
<?php else: ?>
    <table class="data">
        <thead><tr><th>CV No.</th><th>Date</th><th>Payee</th>
                   <th class="num">Amount</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($recent as $v): ?>
            <?php $void = (int) ($v['is_void'] ?? 0) === 1; ?>
            <tr<?= $void ? ' class="voided"' : '' ?>>
                <td><strong><?= e($v['voucher_no']) ?></strong>
                    <?php if ($void): ?><span class="badge void">Void</span><?php endif; ?>
                </td>
                <td><?= e(date('M j, Y', strtotime($v['voucher_date']))) ?></td>
                <td><?= e($v['payee']) ?></td>
                <td class="num"><?= money($v["total_amount"]) ?></td>
                <td style="text-align:right">
                    <a class="btn secondary small"
                       href="voucher_print.php?id=<?= (int) $v['id'] ?>">Reprint</a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
</div>

<?php layout_foot(); ?>
