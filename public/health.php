<?php
declare(strict_types=1);

/**
 * Readiness probe for the launcher.
 *
 * The launcher polls this before opening the app window. Opening it
 * early shows a connection error, which a non-technical user reads
 * as "the system is broken".
 */

header('Content-Type: text/plain');
echo "ok\n";
