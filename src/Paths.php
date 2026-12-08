<?php
declare(strict_types=1);

namespace DkCvms;

use RuntimeException;

/**
 * Where the app keeps writable data.
 *
 * The database must NOT live inside the install folder. On Windows the
 * app installs under Program Files, which is read-only for standard
 * users, and an upgrade would overwrite whatever sits there - taking
 * every voucher with it. The launcher sets CVMS_DATA_DIR to a per-machine
 * writable location; without it we fall back to ./data for portable use.
 */
final class Paths
{
    public static function dataDir(): string
    {
        $dir = getenv('CVMS_DATA_DIR') ?: '';

        if ($dir === '') {
            $dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data';
        }

        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException("Cannot create the data folder: {$dir}");
        }

        if (!is_writable($dir)) {
            throw new RuntimeException("The data folder is not writable: {$dir}");
        }

        return rtrim($dir, DIRECTORY_SEPARATOR);
    }

    public static function databaseFile(): string
    {
        return self::dataDir() . DIRECTORY_SEPARATOR . 'dk_cvms.sqlite';
    }

    public static function backupDir(): string
    {
        $dir = self::dataDir() . DIRECTORY_SEPARATOR . 'backups';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return $dir;
    }
}
