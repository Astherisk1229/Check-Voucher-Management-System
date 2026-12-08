<?php
declare(strict_types=1);

/**
 * Router for PHP's built-in server.
 *
 * Returning false hands the request back to the server, which then
 * serves the file from the document root with correct MIME types.
 * Anything that is not an existing file goes to the dashboard, so a
 * stray URL shows the app rather than a bare 404.
 */

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = urldecode($path);

// Refuse traversal outright rather than relying on the server.
if (str_contains($path, '..')) {
    http_response_code(400);
    echo 'Bad request';
    return true;
}

$docRoot = __DIR__ . DIRECTORY_SEPARATOR . 'public';
$target  = $docRoot . str_replace('/', DIRECTORY_SEPARATOR, $path);

if ($path !== '/' && is_file($target)) {
    return false;   // let the built-in server stream it
}

if ($path === '/' || $path === '') {
    require $docRoot . DIRECTORY_SEPARATOR . 'index.php';
    return true;
}

http_response_code(404);
require $docRoot . DIRECTORY_SEPARATOR . 'index.php';
return true;
