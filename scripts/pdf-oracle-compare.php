<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Development-time comparison of the app's PDF reader with the library it
 * replaced (smalot/pdfparser 2.12.5, wrapped exactly as the app used it).
 * Run by scripts/pdf-oracle-compare.sh inside the Nextcloud test container,
 * one PDF per process so that a fatal error in the library cannot hide the
 * result for the other files.
 *
 *   php pdf-oracle-compare.php <root> <pdf>
 *
 * <root> holds filestead_invoices/lib (the app) and oracle/ (vendor + old/).
 * Prints one line: STATUS <tab> file <tab> details.
 */

declare(strict_types=1);

[$self, $root, $file] = $argv + [null, null, null];
if ($root === null || $file === null) {
    fwrite(STDERR, "usage: php pdf-oracle-compare.php <root> <pdf>\n");
    exit(2);
}

require_once $root . '/oracle/vendor/autoload.php';
spl_autoload_register(static function (string $class) use ($root): void {
    $map = [
        'OCA\\FilesteadInvoices\\' => $root . '/filestead_invoices/lib/',
        'ERLOracle\\Old\\' => $root . '/oracle/old/',
    ];
    foreach ($map as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $path = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($path)) {
                require_once $path;
            }
            return;
        }
    }
});

use OCA\FilesteadInvoices\Service\PdfExtractor;
use OCA\FilesteadInvoices\Service\ReaderException;

ini_set('memory_limit', '512M');
$bytes = (string)file_get_contents($file);

/**
 * @return array{state: string, files: array<int, string>, trimmed: array<int, string>, invoice: ?string, invoiceTrimmed: ?string}
 *         state is "ok", "refused:<reason>" or "error:<class>"; files lists
 *         "name|mime|md5" of every attachment; invoice the same for the one
 *         extractInvoice() picks.
 */
$run = static function (object $extractor) use ($bytes): array {
    $result = ['state' => 'ok', 'files' => [], 'trimmed' => [], 'invoice' => null, 'invoiceTrimmed' => null];
    try {
        foreach ($extractor->listEmbedded($bytes) as $f) {
            $content = ($f['content'])();
            $result['files'][] = $f['name'] . '|' . $f['mime'] . '|' . md5($content);
            $result['trimmed'][] = $f['name'] . '|' . $f['mime'] . '|' . md5(rtrim($content));
        }
        $inv = $extractor->extractInvoice($bytes);
        if ($inv !== null) {
            $result['invoice'] = $inv['name'] . '|' . $inv['mime'] . '|' . md5($inv['content']);
            $result['invoiceTrimmed'] = $inv['name'] . '|' . $inv['mime'] . '|' . md5(rtrim($inv['content']));
        }
    } catch (ReaderException $e) {
        $result['state'] = 'refused:' . $e->reason . ' (' . $e->getMessage() . ')';
    } catch (\Throwable $e) {
        $result['state'] = 'error:' . get_class($e) . ': ' . substr($e->getMessage(), 0, 100);
    }
    return $result;
};

$t = microtime(true);
$old = $run(new \ERLOracle\Old\PdfExtractor());
$tOld = microtime(true) - $t;
$t = microtime(true);
$new = $run(new PdfExtractor());
$tNew = microtime(true) - $t;

sort($old['files']);
sort($new['files']);
sort($old['trimmed']);
sort($new['trimmed']);
$name = str_replace($root . '/', '', $file);
$detail = sprintf(
    'old=%s files=%d invoice=%s (%.0f ms) | new=%s files=%d invoice=%s (%.0f ms)',
    $old['state'],
    count($old['files']),
    $old['invoice'] ?? '-',
    $tOld * 1000,
    $new['state'],
    count($new['files']),
    $new['invoice'] ?? '-',
    $tNew * 1000,
);

if ($old['state'] === 'ok' && $new['state'] === 'ok') {
    if ($old['files'] === $new['files'] && $old['invoice'] === $new['invoice']) {
        $status = $old['invoice'] === null ? 'SAME-NO-INVOICE' : 'IDENTICAL';
    } elseif ($old['invoice'] === $new['invoice']) {
        $status = 'SAME-INVOICE-OTHER-LIST';
    } elseif ($old['invoiceTrimmed'] === $new['invoiceTrimmed'] && $old['trimmed'] === $new['trimmed']) {
        // The library keeps the line break before "endstream" as part of the data.
        $status = 'EQUAL-EXCEPT-TRAILING-WS';
    } else {
        $status = 'DIFFERENT';
    }
} elseif ($old['state'] !== 'ok' && $new['state'] !== 'ok') {
    $status = 'BOTH-REFUSED';
} elseif ($old['state'] !== 'ok') {
    $status = 'OLD-REFUSED';
} else {
    $status = 'NEW-REFUSED';
}
// The last column lists the new reader's attachments, for scripts/pdf-oracle-pypdf.py.
echo $status, "\t", $name, "\t", $detail, "\t", json_encode($new['files']), "\n";
