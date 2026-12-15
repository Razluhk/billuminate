<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The golden files are the oracle for every reader test. This file checks that
 * all of them are present and flatten cleanly.
 */

declare(strict_types=1);

use FilesteadInvoicesTests\Golden;

$goldenFiles = glob(TESTS_ROOT . '/golden/*.xr.xml') ?: [];
check(count($goldenFiles) === 106, 'golden directory holds 106 files (86 testsuite + 14 visualization edge cases + 1 Mustangproject PDF + 5 generated sample PDFs) (found ' . count($goldenFiles) . ')');

$read = 0;
$totalLines = 0;
$broken = [];
foreach ($goldenFiles as $file) {
    try {
        $lines = Golden::flattenFile($file);
    } catch (\Throwable $e) {
        $broken[] = basename($file) . ': ' . $e->getMessage();
        continue;
    }
    // Every EN 16931 invoice carries at least number, date, type, currency.
    if (!isset($lines['BT-1'], $lines['BT-2'], $lines['BT-3'], $lines['BT-5'])) {
        $broken[] = basename($file) . ': BT-1/2/3/5 missing';
        continue;
    }
    $read++;
    $totalLines += count($lines);
}
check($broken === [], 'every golden file flattens' . ($broken === [] ? '' : ': ' . implode('; ', $broken)));
check($read === 106, "106 golden files read ({$read}, {$totalLines} lines)");

// Shape of the flattening on a known file: indices only on repeated siblings,
// attributes as @lines, values raw.
$lines = Golden::flattenFile(TESTS_ROOT . '/golden/01.01a-INVOICE_ubl.xr.xml');
check(($lines['BT-1'] ?? null) === '123456XX', 'BT-1 of 01.01a UBL is 123456XX');
check(($lines['BG-4/BT-34@scheme_identifier'] ?? null) === 'EM', 'attribute line BG-4/BT-34@scheme_identifier');
check(isset($lines['BG-4/BT-27']), 'single seller group has no index');
