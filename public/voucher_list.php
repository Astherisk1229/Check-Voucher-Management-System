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
// A reversed range returns nothing and reads as "no such vouchers",
// so swap it and say so rather than showing an empty table.
$swapped = false;
if ($filters['from'] !== '' && $filters['to'] !== '' && $filters['from'] > $filters['to']) {
    [$filters['from'], $filters['to']] = [$filters['to'], $filters['from']];
    $swapped = true;
}

// Whitelisted: this reaches an ORDER BY, which cannot be bound.
$sortable = [
    'cv'     => 'voucher_no',
    'date'   => 'voucher_date',
    'payee'  => 'payee',
    'amount' => 'total_amount',
];
$sort = array_key_exists((string) ($_GET['sort'] ?? ''), $sortable) ? (string) $_GET['sort'] : 'date';
$dir  = (($_GET['dir'] ?? '') === 'asc') ? 'asc' : 'desc';

$vouchers = $repo->search($filters, 100, $sortable[$sort], $dir);

$shownTotal = array_sum(array_map(
    static fn (array $v): float => (float) $v['total_amount'],
    $vouchers
));

/** Column heading link, flipping direction when already sorted on it. */
$sortLink = static function (string $key, string $label) use ($sort, $dir, $filters): string {
    $next = ($sort === $key && $dir === 'desc') ? 'asc' : 'desc';
    $qs   = http_build_query($filters + ['sort' => $key, 'dir' => $next]);
    $mark = $sort === $key ? ($dir === 'desc' ? ' &#9662;' : ' &#9652;') : '';
    return '<a href="?' . e($qs) . '">' . e($label) . $mark . '</a>';
};

layout_head('Vouchers', 'voucher_list.php');
?>

<h1>Vouchers</h1>
<p class="subtitle">Search by payee, CV number, project, or check number. Any voucher can be reprinted.</p>

<?php if ($swapped): ?>
    <div class="alert ok" role="status">Those dates were the other way round, so they have been swapped.</div>
<?php endif; ?>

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
                <th scope="col"><?= $sortLink('cv', 'CV No.') ?></th>
                <th scope="col"><?= $sortLink('date', 'Date') ?></th>
                <th scope="col"><?= $sortLink('payee', 'Payee') ?></th>
                <th scope="col">Project</th>
                <th scope="col" class="num"><?= $sortLink('amount', 'Amount') ?></th>
                <th scope="col"><span class="sr-only">Actions</span></th>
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
        <tfoot>
            <tr>
                <th colspan="4" style="text-align:right">
                    <?= count($vouchers) ?> voucher<?= count($vouchers) === 1 ? '' : 's' ?>
                    <?php if (count($vouchers) >= 100): ?>
                        <span class="badge">first 100 only</span>
                    <?php endif; ?>
                </th>
                <th class="num"><?= money($shownTotal) ?></th>
                <th></th>
            </tr>
        </tfoot>
    </table>
<?php endif; ?>
</div>

<?php layout_foot(); ?>
