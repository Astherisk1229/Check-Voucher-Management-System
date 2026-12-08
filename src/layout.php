<?php
declare(strict_types=1);

function layout_head(string $title, string $active = ''): void
{
    $nav = [
        'index.php'        => 'Dashboard',
        'voucher_new.php'  => 'New Voucher',
        'voucher_list.php' => 'Vouchers',
        'accounts.php'     => 'Chart of Accounts',
    ];
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> - <?= e(config('company.name')) ?></title>
<link rel="stylesheet" href="assets/css/app.css">
</head>
<body>
<header class="topbar">
    <div class="brand">
        <?= e(config('company.name')) ?>
        <small><?= e(config('app.name')) ?></small>
    </div>
    <nav class="topnav">
        <?php foreach ($nav as $href => $label): ?>
            <a href="<?= e($href) ?>"<?= $href === $active ? ' class="active"' : '' ?>>
                <?= e($label) ?>
            </a>
        <?php endforeach; ?>
    </nav>
</header>
<main>
    <?php
}

function layout_foot(): void
{
    ?>
</main>
</body>
</html>
    <?php
}
