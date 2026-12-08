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

/**
 * Amount in words - required on most Philippine check vouchers.
 *
 * Uses the intl extension when available, otherwise falls back to a
 * built-in converter. XAMPP does not always enable intl, and a fatal
 * error at print time is not an acceptable failure mode.
 */
function amount_in_words(float $amount): string
{
    $pesos    = (int) floor($amount);
    $centavos = (int) round(($amount - $pesos) * 100);

    if (class_exists('NumberFormatter')) {
        $formatter = new NumberFormatter('en', NumberFormatter::SPELLOUT);
        $words     = $formatter->format($pesos);
        $centWords = $centavos > 0 ? $formatter->format($centavos) : '';
    } else {
        $words     = spell_number($pesos);
        $centWords = $centavos > 0 ? spell_number($centavos) : '';
    }

    $result = $words . ($pesos === 1 ? ' peso' : ' pesos');
    if ($centWords !== '') {
        $result .= ' and ' . $centWords . ($centavos === 1 ? ' centavo' : ' centavos');
    }

    return strtoupper($result) . ' ONLY';
}

/** Fallback integer-to-words, good to 999,999,999,999. */
function spell_number(int $number): string
{
    if ($number === 0) {
        return 'zero';
    }
    if ($number < 0) {
        return 'negative ' . spell_number(-$number);
    }

    $ones = [
        '', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight',
        'nine', 'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen',
        'sixteen', 'seventeen', 'eighteen', 'nineteen',
    ];
    $tens = [
        '', '', 'twenty', 'thirty', 'forty', 'fifty',
        'sixty', 'seventy', 'eighty', 'ninety',
    ];

    $chunk = static function (int $n) use ($ones, $tens, &$chunk): string {
        if ($n < 20) {
            return $ones[$n];
        }
        if ($n < 100) {
            $rest = $n % 10;
            return $tens[intdiv($n, 10)] . ($rest > 0 ? '-' . $ones[$rest] : '');
        }
        $rest = $n % 100;
        return $ones[intdiv($n, 100)] . ' hundred'
            . ($rest > 0 ? ' ' . $chunk($rest) : '');
    };

    $scales = [
        1000000000 => 'billion',
        1000000    => 'million',
        1000       => 'thousand',
    ];

    $parts = [];
    foreach ($scales as $value => $name) {
        if ($number >= $value) {
            $count  = intdiv($number, $value);
            $number %= $value;
            $parts[] = $chunk($count) . ' ' . $name;
        }
    }
    if ($number > 0) {
        $parts[] = $chunk($number);
    }

    return implode(' ', $parts);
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
