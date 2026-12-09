<?php
declare(strict_types=1);

/**
 * Loaded by every page in public/.
 * Hand-rolled autoloader so the project runs without Composer -
 * one less thing to install on the office machine.
 */

spl_autoload_register(static function (string $class): void {
    $prefix = 'DkCvms\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $file     = __DIR__ . '/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

$configFile = __DIR__ . '/../config/config.local.php';
if (!is_file($configFile)) {
    $configFile = __DIR__ . '/../config/config.php';
}
$GLOBALS['cvms_config'] = require $configFile;

date_default_timezone_set($GLOBALS['cvms_config']['app']['timezone'] ?? 'Asia/Manila');

if (getenv('CVMS_DEBUG') === '1') {
    $GLOBALS['cvms_config']['app']['debug'] = true;
}

if ($GLOBALS['cvms_config']['app']['debug'] ?? false) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}

/** Escape for HTML output. */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Format a peso amount for display and printing. */
function money(float|string|null $amount): string
{
    return number_format((float) $amount, 2, '.', ',');
}

function config(string $path, mixed $default = null): mixed
{
    $segments = explode('.', $path);
    $value    = $GLOBALS['cvms_config'];
    foreach ($segments as $segment) {
        if (!is_array($value) || !array_key_exists($segment, $value)) {
            return $default;
        }
        $value = $value[$segment];
    }

    return $value;
}
