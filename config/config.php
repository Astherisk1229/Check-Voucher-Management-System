<?php
declare(strict_types=1);

/**
 * DK Trading - Check Voucher Management System
 *
 * There are no database credentials here. The app uses a SQLite file
 * created automatically on first launch, under the folder the launcher
 * supplies in CVMS_DATA_DIR.
 *
 * To override anything for one machine, copy this file to
 * config/config.local.php and edit that. It is gitignored.
 */

return [
    // ---- Letterhead printed on the voucher ------------------
    //      Taken from the company's existing form.
    'company' => [
        'name'    => 'DK TRADING',
        'address' => 'Door 5, Integrated Public Terminal, Isulan, South Cotabato',
        'tel'     => 'Tel No: (083) 8253-575',
        // Drop the company logo in as public/assets/img/logo.png.
        // If the file is absent the voucher prints a placeholder box.
        'logo'    => 'assets/img/logo.png',
    ],

    // ---- Form appearance ------------------------------------
    //      Sampled from the company's Excel form. Adjust if the
    //      printed colours do not match the original.
    'form' => [
        'bar_color'  => '#2E75B6',   // CHECK VOUCHER title bar
        'name_color' => '#1E7B34',   // "DK TRADING" logotype
    ],

    // ---- Printed form capacity ------------------------------
    //      The A4 two-copy layout gives each copy a fixed 137mm box.
    //      More rows than these will not fit and the second copy
    //      spills onto page 2. The entry form renders this many rows
    //      by default and warns past them; the print view pads up to
    //      them. Both read these values, so they cannot drift apart.
    //      Re-check the budget in print.css before raising either.
    'print' => [
        'max_lines'  => 7,
        'max_checks' => 5,
    ],

    // ---- Application ----------------------------------------
    'app' => [
        'name'        => 'Check Voucher Management System',
        'timezone'    => 'Asia/Manila',
        'currency'    => 'PHP',
        'backups'     => 10,      // how many launch-time copies to keep
        'debug'       => false,   // launcher sets this true for development
    ],
];
