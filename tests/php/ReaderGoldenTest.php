<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The oracle test: every fixture is read by the PHP reader, flattened, and
 * compared line by line with the golden file Saxon produced from the KoSIT
 * reference. Values are compared raw.
 *
 * Environment: ERL_GOLDEN_FILTER=<substring> limits the files,
 * ERL_GOLDEN_VERBOSE=1 prints every differing line.
 */

declare(strict_types=1);

use OCA\Waxbill\Service\InvoiceReader;
use WaxbillTests\Golden;

$reader = new InvoiceReader();
$filter = (string)getenv('ERL_GOLDEN_FILTER');
$verbose = getenv('ERL_GOLDEN_VERBOSE') === '1';

// What the reader takes from an invoice although the reference loses it. Each
// value is listed with its file: one more or one less is a failure.
// BT-128-1, the scheme of an object identifier on a line: these samples write
// it into ReferenceTypeCode, as the CII binding of EN 16931 says; the template
// of the reference looks there only beside a schemeID attribute.
$beyond = array_fill_keys([
    '01.01_comprehensive_test_uncefact', '01.02_comprehensive_test_uncefact', '01.03_comprehensive_test_uncefact',
    '01.04_comprehensive_test_uncefact', '02.01a-cvd_INVOICE_uncefact', '03.07a-INVOICE_uncefact',
], ['BG-25[1]/BT-128@scheme_identifier' => 'ABZ']);

$stats = ['ubl' => [0, 0], 'cii' => [0, 0]]; // [files, files with differences]
$slowest = [0.0, ''];
$fieldDiffs = [];
foreach (glob(TESTS_ROOT . '/golden/*.xr.xml') ?: [] as $goldenFile) {
    $name = basename($goldenFile, '.xr.xml');
    if ($filter !== '' && !str_contains($name, $filter)) {
        continue;
    }
    $syntax = is_file(TESTS_ROOT . "/fixtures/ubl/{$name}.xml") ? 'ubl' : 'cii';
    $source = (string)file_get_contents(TESTS_ROOT . "/fixtures/{$syntax}/{$name}.xml");

    $start = microtime(true);
    try {
        $model = $reader->read($source);
    } catch (\Throwable $e) {
        check(false, "{$name}: reader failed: " . get_class($e) . ': ' . $e->getMessage());
        $stats[$syntax][0]++;
        $stats[$syntax][1]++;
        continue;
    }
    $elapsed = (microtime(true) - $start) * 1000;
    if ($elapsed > $slowest[0]) {
        $slowest = [$elapsed, $name];
    }

    $expected = Golden::flattenFile($goldenFile);
    foreach ($beyond[$name] ?? [] as $path => $value) {
        if (array_key_exists($path, $expected)) {
            check(false, "{$name}: the reference has {$path} itself now, take it off the list");
        }
        $expected[$path] = $value;
    }
    $actual = $model->flatten();
    $diffs = [];
    foreach ($expected as $path => $value) {
        if (!array_key_exists($path, $actual)) {
            $diffs[] = "missing {$path} = " . json_encode($value, JSON_UNESCAPED_UNICODE);
        } elseif ($actual[$path] !== $value) {
            $diffs[] = "differs {$path}: golden " . json_encode($value, JSON_UNESCAPED_UNICODE)
                . ', reader ' . json_encode($actual[$path], JSON_UNESCAPED_UNICODE);
        }
    }
    foreach ($actual as $path => $value) {
        if (!array_key_exists($path, $expected)) {
            $diffs[] = "extra {$path} = " . json_encode($value, JSON_UNESCAPED_UNICODE);
        }
    }
    $stats[$syntax][0]++;
    if ($diffs !== []) {
        $stats[$syntax][1]++;
        foreach ($diffs as $d) {
            $field = preg_replace('/\[\d+\]/', '', explode(' ', $d)[1]);
            $fieldDiffs[$field] = ($fieldDiffs[$field] ?? 0) + 1;
        }
    }
    $shown = $verbose ? $diffs : array_slice($diffs, 0, 5);
    check($diffs === [], sprintf('%s: %d lines, %d differences (%.0f ms)', $name, count($expected), count($diffs), $elapsed)
        . ($shown === [] ? '' : "\n       " . implode("\n       ", $shown)));
}

arsort($fieldDiffs);
if ($fieldDiffs !== []) {
    echo "# differences by field: " . json_encode(array_slice($fieldDiffs, 0, 20, true)) . "\n";
}
foreach ($stats as $syntax => [$files, $bad]) {
    if ($files > 0) {
        check($bad === 0, strtoupper($syntax) . ": {$files} golden files, " . ($files - $bad) . ' without difference');
    }
}
check($slowest[0] < 200, sprintf('slowest file %s took %.0f ms (limit 200)', $slowest[1], $slowest[0]));
