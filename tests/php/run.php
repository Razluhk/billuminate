<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Plain PHP test runner, no PHPUnit needed. Runs every tests/php/*Test.php
 * file in name order. Needs ext-dom, so it runs inside the Nextcloud
 * container (scripts/test-in-container.sh), not in the WSL PHP.
 *
 *   php tests/php/run.php            all test files
 *   php tests/php/run.php Golden     only files whose name contains "Golden"
 */

declare(strict_types=1);

const TESTS_ROOT = __DIR__ . '/..';
const APP_ROOT = __DIR__ . '/../../filestead_invoices';

$failures = 0;
$checks = 0;

function check(bool $condition, string $message): void {
    global $failures, $checks;
    $checks++;
    if ($condition) {
        echo "ok   - {$message}\n";
        return;
    }
    $failures++;
    echo "FAIL - {$message}\n";
}

/**
 * The reason code of the ReaderException that $fn throws, or null when it
 * throws none. Any other exception propagates and fails the test file.
 */
function reasonOf(callable $fn): ?string {
    try {
        $fn();
    } catch (\OCA\FilesteadInvoices\Service\ReaderException $e) {
        return $e->reason;
    }
    return null;
}

// The app's classes, resolved the way Nextcloud does: through the vendored
// composer autoloader when it exists, otherwise straight from lib/.
if (is_file(APP_ROOT . '/composer/autoload.php')) {
    require_once APP_ROOT . '/composer/autoload.php';
}
spl_autoload_register(static function (string $class): void {
    $map = [
        'OCA\\FilesteadInvoices\\' => APP_ROOT . '/lib/',
        'FilesteadInvoicesTests\\' => __DIR__ . '/',
    ];
    foreach ($map as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require_once $file;
            }
            return;
        }
    }
});

$filter = $argv[1] ?? '';
$files = glob(__DIR__ . '/*Test.php') ?: [];
sort($files);
foreach ($files as $file) {
    if ($filter !== '' && !str_contains(basename($file), $filter)) {
        continue;
    }
    echo '# ' . basename($file) . "\n";
    try {
        require $file;
    } catch (\Throwable $e) {
        check(false, basename($file) . ' aborted: ' . get_class($e) . ': ' . $e->getMessage());
    }
}

echo $failures === 0
    ? "\nall {$checks} checks passed\n"
    : "\n{$failures} of {$checks} check(s) failed\n";
exit($failures === 0 ? 0 : 1);
