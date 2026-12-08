<?php
declare(strict_types=1);

namespace DkCvms;

use PDO;
use RuntimeException;

/**
 * First-run setup and routine backups.
 *
 * The clerk never runs a SQL script. The first time the app starts, the
 * database file does not exist, so the schema and the starter chart of
 * accounts are applied automatically.
 */
final class Installer
{
    public static function apply(PDO $pdo): void
    {
        $schema = dirname(__DIR__) . '/database/schema.sql';
        $seed   = dirname(__DIR__) . '/database/seed_accounts.sql';

        if (!is_file($schema)) {
            throw new RuntimeException('Missing database/schema.sql - the install is incomplete.');
        }

        $pdo->exec((string) file_get_contents($schema));

        if (is_file($seed)) {
            $pdo->exec((string) file_get_contents($seed));
        }

        // Default operator. The password is changed on first login.
        $exists = $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        if ((int) $exists === 0) {
            $stmt = $pdo->prepare(
                'INSERT INTO users (username, password_hash, full_name)
                 VALUES (:u, :p, :n)'
            );
            $stmt->execute([
                'u' => 'admin',
                'p' => password_hash('changeme', PASSWORD_DEFAULT),
                'n' => 'System Administrator',
            ]);
        }
    }

    /**
     * Copy the database aside on launch, keeping the most recent $keep.
     *
     * Cheap because the whole database is one file. This is the only
     * reason a single-PC system with no redundancy is defensible.
     */
    public static function backup(int $keep = 10): ?string
    {
        $db = Paths::databaseFile();
        if (!is_file($db)) {
            return null;
        }

        $target = Paths::backupDir() . DIRECTORY_SEPARATOR
                . 'dk_cvms_' . date('Y-m-d_His') . '.sqlite';

        // VACUUM INTO produces a consistent copy even while WAL is active;
        // a plain file copy can catch the database mid-write.
        try {
            $pdo = Database::connection();
            $stmt = $pdo->prepare('VACUUM INTO :path');
            $stmt->execute(['path' => $target]);
        } catch (\Throwable $e) {
            return null;
        }

        $all = glob(Paths::backupDir() . DIRECTORY_SEPARATOR . 'dk_cvms_*.sqlite') ?: [];
        sort($all);
        while (count($all) > $keep) {
            @unlink(array_shift($all));
        }

        return $target;
    }
}
