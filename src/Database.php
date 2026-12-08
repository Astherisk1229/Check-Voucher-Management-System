<?php
declare(strict_types=1);

namespace DkCvms;

use PDO;
use PDOException;
use RuntimeException;

/**
 * SQLite connection.
 *
 * One connection per request. PHP tears it down when the script exits,
 * so there is no pool to manage and no long-lived process to leak handles.
 */
final class Database
{
    private static ?PDO $pdo = null;

    public static function connection(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $file  = Paths::databaseFile();
        $fresh = !is_file($file);

        try {
            $pdo = new PDO('sqlite:' . $file, null, null, [
                // Throw on error rather than returning false. Silent
                // failures in a financial record are unacceptable.
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            throw new RuntimeException(
                'Cannot open the voucher database at ' . $file . '. ' . $e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        }

        // Foreign keys are OFF by default in SQLite, unlike MySQL. Without
        // this, a line referencing a non-existent account inserts happily
        // and corrupts the voucher. This must be set on every connection.
        $pdo->exec('PRAGMA foreign_keys = ON');

        // WAL survives an abrupt power loss far better than the default
        // rollback journal, which matters on an office PC with no UPS.
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA synchronous = FULL');

        // Wait rather than fail when another write is in flight. This is
        // what makes BEGIN IMMEDIATE behave like SELECT ... FOR UPDATE.
        $pdo->exec('PRAGMA busy_timeout = 10000');

        self::$pdo = $pdo;

        if ($fresh) {
            Installer::apply($pdo);
        }

        return self::$pdo;
    }

    public static function all(string $sql, array $params = []): array
    {
        $stmt = self::connection()->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $stmt = self::connection()->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }
}
