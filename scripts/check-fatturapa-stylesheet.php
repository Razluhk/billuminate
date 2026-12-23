<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

// Compares the FatturaPA reader with the official stylesheets of the Agenzia
// delle Entrate: every value the reader takes over unchanged has to appear in
// the text the stylesheet makes of the same file. The stylesheets and the
// official examples are not part of this repository (their publisher reserves
// all rights); keep them in a local folder.
//
// Usage: php scripts/check-fatturapa-stylesheet.php zirpi <folder> [<stylesheet folder>]
//   <folder> holds the *.xml invoices, <stylesheet folder> (default: <folder>)
//   Foglio_di_stile_fatturaPA_v1.2.4.xsl and
//   Foglio_di_stile_fattura_ordinaria_ver1.2.4.xsl from fatturapa.gov.it.
// Needs ext-xsl. The last line is the verdict; exit 1 when a value is missing.

[$_, $app, $folder] = $argv + [null, null, null];
$sheets = $argv[3] ?? $folder;
if ($app === null || $folder === null || !is_dir($folder)) {
    fwrite(STDERR, "usage: php scripts/check-fatturapa-stylesheet.php zirpi <folder> [<stylesheet folder>]\n");
    exit(2);
}
if (!class_exists(XSLTProcessor::class)) {
    fwrite(STDERR, "ext-xsl is missing\n");
    exit(2);
}
spl_autoload_register(static function (string $class) use ($app): void {
    $prefix = 'OCA\\Zirpi\\';
    if (str_starts_with($class, $prefix)) {
        $path = $app . '/lib/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($path)) {
            require_once $path;
        }
    }
});

use OCA\Zirpi\Model\Node;
use OCA\Zirpi\Service\InvoiceReader;

$stylesheet = static function (string $name) use ($sheets): XSLTProcessor {
    $xsl = new DOMDocument();
    if (!$xsl->load($sheets . '/' . $name)) {
        fwrite(STDERR, "stylesheet missing: {$name}\n");
        exit(2);
    }
    $processor = new XSLTProcessor();
    $processor->importStylesheet($xsl);
    return $processor;
};
$forPa = $stylesheet('Foglio_di_stile_fatturaPA_v1.2.4.xsl');
$forBusiness = $stylesheet('Foglio_di_stile_fattura_ordinaria_ver1.2.4.xsl');

// Leaves the reader takes over unchanged; mapped codes, joined values and
// computed sums are left out (the tests check those).
$skip = ['invoice', 'BT-3', 'BT-9', 'BT-20', 'BT-24', 'BT-72', 'BT-31', 'BT-48', 'BT-59', 'BT-81', 'BT-82', 'BT-115', 'BT-118', 'BT-151', 'BT-125', 'BT-160'];
// Values the reader joins from several elements (first and last name, Natura
// and its legal reference, several orders or delivery notes): the stylesheet
// shows the parts apart, so each part has to appear.
$joined = ['BT-10', 'BT-11', 'BT-12', 'BT-13', 'BT-15', 'BT-16', 'BT-17', 'BT-18', 'BT-27', 'BT-28', 'BT-44', 'BT-45', 'BT-120'];
$reader = new InvoiceReader();
$files = glob(rtrim($folder, '/') . '/*.xml') ?: [];
sort($files);
$invoices = 0;
$missing = [];
foreach ($files as $file) {
    $xml = (string)file_get_contents($file);
    $doc = new DOMDocument();
    $doc->loadXML($xml);
    $processor = $doc->documentElement?->getAttribute('versione') === 'FPA12' ? $forPa : $forBusiness;
    $html = new DOMDocument();
    @$html->loadHTML((string)$processor->transformToXml($doc));
    $text = preg_replace('/\s+/u', ' ', $html->textContent) ?? '';
    foreach ($reader->readAll($xml) as $model) {
        $invoices++;
        $walk = static function (Node $node) use (&$walk, &$missing, $text, $file, $skip, $joined): void {
            foreach ($node->children as $child) {
                $walk($child);
            }
            $copied = !in_array($node->id, $skip, true) && !str_starts_with($node->id, 'BG') && $node->id !== 'NAT';
            $found = $node->value === null || str_contains($text, $node->value) || (in_array($node->id, $joined, true)
                && array_filter(explode(' ', $node->value), static fn (string $part): bool => $part !== '' && !str_contains($text, rtrim($part, ','))) === []);
            if ($copied && !$found) {
                $missing[] = basename($file) . " {$node->id}={$node->value}";
            }
        };
        $walk($model->root);
    }
}
foreach ($missing as $line) {
    echo "MISSING {$line}\n";
}
echo count($files) . ' files, ' . $invoices . ' invoices, ' . count($missing) . " values not in the stylesheet text\n";
exit($missing === [] && $files !== [] ? 0 : 1);
