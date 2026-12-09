<?php
declare(strict_types=1);

/**
 * One 16px glyph per nav item. Inline SVG because the app ships as a
 * portable PHP binary with no build step and no dependencies, which
 * rules out an icon font. stroke="currentColor" makes them inherit
 * every state - muted at rest, white on the primary, blue when active -
 * with no extra CSS. Delete this function and its call site to remove
 * the icons; the stylesheet degrades without change.
 */
function layout_icon(string $name): string
{
    $paths = [
        'plus' => '<path d="M8 3v10M3 8h10"/>',
        'list' => '<path d="M5 4h8M5 8h8M5 12h8M2 4h.01M2 8h.01M2 12h.01"/>',
        'home' => '<path d="M2 7l6-5 6 5v7a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1z"/>',
        'book' => '<path d="M3 2h8a2 2 0 0 1 2 2v10H5a2 2 0 0 0-2 2z"/>',
    ];

    return '<svg viewBox="0 0 16 16" width="16" height="16" fill="none"'
         . ' stroke="currentColor" stroke-width="1.5" stroke-linecap="round"'
         . ' stroke-linejoin="round" aria-hidden="true" focusable="false">'
         . ($paths[$name] ?? '') . '</svg>';
}

function layout_head(string $title, string $active = ''): void
{
    // Ordered by how often the bookkeeper opens each screen, not by
    // hierarchy. Dashboard is where she starts - the launcher opens it
    // once per session - not somewhere she chooses to go, so it ranks
    // below the two screens she uses all day. Chart of accounts is
    // monthly maintenance, and sits away from the daily path.
    //   [label, icon, is primary action]
    $nav = [
        'voucher_new.php'  => ['New voucher',       'plus', true],
        'voucher_list.php' => ['Vouchers',          'list', false],
        'index.php'        => ['Dashboard',         'home', false],
        'accounts.php'     => ['Chart of accounts', 'book', false],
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
<a class="skip" href="#main">Skip to main content</a>

<aside class="sidebar">
    <div class="brand">
        <?= e(config('company.name')) ?>
        <small>Check vouchers</small>
    </div>

    <nav>
        <?php foreach ($nav as $href => [$label, $icon, $isPrimary]): ?>
            <?php
            $on  = $href === $active;
            // Current page is carried by four channels at once - left
            // bar, tint, weight and aria-current - so none is
            // load-bearing in greyscale or forced-colors.
            $cls = trim(($isPrimary ? 'primary ' : '') . ($on ? 'active' : ''));
            ?>
            <a href="<?= e($href) ?>"<?= $cls !== '' ? ' class="' . $cls . '"' : '' ?><?=
               $on ? ' aria-current="page"' : '' ?>>
                <?= layout_icon($icon) ?><span><?= e($label) ?></span>
            </a>
            <?php if ($isPrimary): ?><hr><?php endif; ?>
        <?php endforeach; ?>
    </nav>
</aside>

<main id="main" tabindex="-1">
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
