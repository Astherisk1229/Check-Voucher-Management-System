<?php
declare(strict_types=1);

/**
 * Runs once, from the launcher, before the web server starts.
 *
 *   1. creates the data folder if this is the first launch
 *   2. creates and seeds the database if it does not exist
 *   3. takes a backup copy of the database
 *
 * Doing this here rather than on first HTTP request means a failure
 * is reported in the launcher, where it can stop the launch, instead
 * of appearing as a broken page after the window has already opened.
 */

require __DIR__ . '/../src/bootstrap.php';

use DkCvms\Database;
use DkCvms\Installer;
use DkCvms\Paths;

try {
    $dir   = Paths::dataDir();
    $fresh = !is_file(Paths::databaseFile());

    Database::connection();   // creates and installs on first run

    if ($fresh) {
        echo "Set up a new voucher database in {$dir}\n";
    } else {
        $copy = Installer::backup((int) config('app.backups', 10));
        echo $copy === null
            ? "Running. Backup skipped.\n"
            : 'Running. Backup: ' . basename($copy) . "\n";
    }

    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, 'Startup failed: ' . $e->getMessage() . "\n");
    exit(1);
}
