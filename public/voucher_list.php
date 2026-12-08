<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/layout.php';

use DkCvms\VoucherRepository;

$repo    = new VoucherRepository();
$filters = [
    'q'    => trim((string) ($_GET['q']    ?? '')),
    'from' => trim((string) ($_GET['from'] ?? '')),
    'to'   => trim((string) ($_GET['to']   ?? '')),
];
$vouchers = $repo->search($filters);

layout_head('Vouchers', 'voucher_list.php');
?>

<h1>Vouchers</h1>
<p class="subtitle">Search by payee, voucher number, or check number. Any voucher can be reprinted.</p>

<div class="card">
    <form method="get" class="grid cols-4" style="align-items:end">
        <div style="grid-column: span 2">
            <label for="q">Search</label>
            <input type="text" id="q" name="q" value="<?= e($filters['q']) ?>"
                   placeholder="Payee, CV no., project, or check no.">
        </div>
        <div>
            <label for="from">From</label>
            <input type="date" id="from" name="from" value="<?= e($filters['from']) ?>">
        </div>
        <div style="display:flex; gap:8px">
            <div style="flex:1">
                <label for="to">To</label>
                <input type="date" id="to" name="to" value="<?= e($filters['to']) ?>">
            </div>
            <button type="submit" class="btn" style="height:38px">Search</button>
        </div>
    </form>
</div>

<div class="card" style="padding:0; overflow:hidden">
<?php if ($vouchers === []): ?>
    <div class="empty">
        No vouchers found.
        <?php if ($filters['q'] !== '' || $filters['from'] !== '' || $filters['to'] !== ''): ?>
            <br><a href="voucher_list.php">Clear the filters</a> to see everything.
        <?php else: ?>
            <br><a href="voucher_new.php">Create the first one</a>.
        <?php endif; ?>
    </div>
<?php else: ?>
    <table class="data">
        <thead>
            <tr>
                <th>CV No.</th>
                <th>Date</th>
                <th>Payee</th>
                <th>Project</th>
                <th class="num">Amount</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($vouchers as $v): ?>
            <tr>
                <td><strong><?= e($v['voucher_no']) ?></strong></td>
                <td><?= e(date('M j, Y', strtotime($v['voucher_date']))) ?></td>
                <td><?= e($v['payee']) ?></td>
                <td><?= e($v['project']) ?></td>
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
