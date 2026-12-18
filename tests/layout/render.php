<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Writes the invoice page of every sample in every language, with and
 * without field numbers, for check.py: php tests/layout/render.php <dir>
 */

declare(strict_types=1);

use OCA\Waxbill\Service\HtmlRenderer;
use OCA\Waxbill\Service\InvoiceSource;
use OCA\Waxbill\Service\Translator;

$root = dirname(__DIR__, 2);
$out = $argv[1] ?? '';
if ($out === '' || (!is_dir($out) && !mkdir($out, 0777, true))) {
    fwrite(STDERR, "usage: php tests/layout/render.php <dir>\n");
    exit(2);
}
spl_autoload_register(static function (string $class) use ($root): void {
    $prefix = 'OCA\\Waxbill\\';
    if (str_starts_with($class, $prefix)) {
        require_once $root . '/waxbill/lib/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    }
});

$translators = ['en' => Translator::english()];
foreach (glob($root . '/waxbill/l10n/*.json') ?: [] as $file) {
    $language = basename($file, '.json');
    $translators[$language] = Translator::fromJsonFile($file, $language);
}
$source = new InvoiceSource();
$pages = 0;
foreach (glob($root . '/tests/fixtures/*/*.xml') ?: [] as $file) {
    try {
        $models = $source->load('application/xml', (string)file_get_contents($file))['models'];
    } catch (\Throwable) {
        continue; // A sample that is refused on purpose has no page.
    }
    foreach ($translators as $language => $translator) {
        foreach ([false, true] as $ids) {
            $page = (new HtmlRenderer($translator, '2026-10-24'))->renderAll($models, ['name' => basename($file)], 'light', $ids);
            file_put_contents(sprintf('%s/%s__%s-%s-%d.html', $out, basename(dirname($file)), basename($file, '.xml'), $language, (int)$ids), $page);
            $pages++;
        }
    }
}
echo "{$pages} pages\n";
