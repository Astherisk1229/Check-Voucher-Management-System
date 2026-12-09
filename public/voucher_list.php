<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/layout.php';

use DkCvms\VoucherRepository;

$repo    = new VoucherRepository();
$notice  = null;
$problem = null;

// Voiding is the only way to correct a issued voucher: the document is
// signed and filed, so it is superseded, never edited.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'void') {
    try {
        $repo->void((int) ($_POST['id'] ?? 0), (string) ($_POST['reason'] ?? ''));
        header('Location: voucher_list.php?voided=1');
        exit;
    } catch (Throwable $e) {
        $problem = $e->getMessage();
    }
}
if (isset($_GET['voided'])) {
    $notice = 'Voucher voided. Its number stays in the series, and the printed copies are marked.';
}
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

$perPage = 100;
$page    = max(1, (int) ($_GET['page'] ?? 1));
$total   = $repo->count($filters);
$pages   = max(1, (int) ceil($total / $perPage));
$page    = min($page, $pages);

$vouchers = $repo->search($filters, $perPage, $sortable[$sort], $dir, ($page - 1) * $perPage);

// Describes the whole filtered set, not this page, and excludes voided
// vouchers - otherwise the list and the dashboard report different money
// for the same query.
$filteredTotal = $repo->sumAmount($filters);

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
<?php if ($problem !== null): ?>
    <div class="alert error" role="alert"><?= e($problem) ?></div>
<?php endif; ?>
<?php if ($notice !== null): ?>
    <div class="alert ok" role="status"><?= e($notice) ?></div>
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
            <?php $void = (int) ($v['is_void'] ?? 0) === 1; ?>
            <tr<?= $void ? ' class="voided"' : '' ?>>
                <td><strong><?= e($v['voucher_no']) ?></strong>
                    <?php if ($void): ?><span class="badge void">Void</span><?php endif; ?>
                </td>
                <td><?= e(date('M j, Y', strtotime($v['voucher_date']))) ?></td>
                <td><?= e($v['payee']) ?></td>
                <td><?= e($v['project']) ?></td>
                <td class="num"><?= money($v["total_amount"]) ?></td>
                <td style="text-align:right; white-space:nowrap">
                    <a class="btn secondary small"
                       href="voucher_print.php?id=<?= (int) $v['id'] ?>">Reprint</a>
                    <?php if (!$void): ?>
                        <button type="button" class="btn secondary small voidBtn"
                                data-id="<?= (int) $v['id'] ?>"
                                data-cv="<?= e($v['voucher_no']) ?>">Void</button>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr>
                <th colspan="4" style="text-align:right">
                    <?= $total ?> voucher<?= $total === 1 ? '' : 's' ?> matched<?php
                        if ($pages > 1): ?> &mdash; showing <?= count($vouchers) ?>
                        on page <?= $page ?> of <?= $pages ?><?php endif; ?>
                </th>
                <th class="num"><?= money($filteredTotal) ?>
                    <span class="badge">excl. void</span></th>
                <th></th>
            </tr>
        </tfoot>
    </table>
<?php endif; ?>
</div>

<?php if ($pages > 1): ?>
<nav class="pager" aria-label="Voucher pages">
    <?php for ($p = 1; $p <= $pages; $p++): ?>
        <?php $qs = http_build_query($filters + ['sort' => $sort, 'dir' => $dir, 'page' => $p]); ?>
        <?php if ($p === $page): ?>
            <span class="current" aria-current="page"><?= $p ?></span>
        <?php else: ?>
            <a href="?<?= e($qs) ?>"><?= $p ?></a>
        <?php endif; ?>
    <?php endfor; ?>
</nav>
<?php endif; ?>

<form method="post" id="voidForm" hidden>
    <input type="hidden" name="action" value="void">
    <input type="hidden" name="id" id="voidId">
    <input type="hidden" name="reason" id="voidReason">
</form>
<script>
/* Voiding cannot be undone, so it names the voucher and requires a
   reason. The reason is printed on the superseded copies. */
document.querySelectorAll('.voidBtn').forEach(function (b) {
    b.addEventListener('click', function () {
        var cv = b.dataset.cv;
        var why = window.prompt(
            'Void CV ' + cv + '?\n\nThe number stays in the series and the '
            + 'printed copies will be marked void. This cannot be undone.\n\n'
            + 'Reason:');
        if (why === null || why.trim() === '') { return; }
        document.getElementById('voidId').value = b.dataset.id;
        document.getElementById('voidReason').value = why.trim();
        document.getElementById('voidForm').submit();
    });
});
</script>

<?php layout_foot(); ?>
