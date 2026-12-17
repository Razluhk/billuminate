<?php
/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
// Runs every example invoice of an unpacked ZUGFeRD / Factur-X or KSeF package (XML
// and PDF) through the reader and the renderer and prints one line per file:
// profile, type, amount due, total, lines, GiroCode amount, render time.
// The package itself is not part of this repository (FeRD terms of use):
// download it from ferd-net.de (German) or fnfe-mpe.org (French) and pass
// the unpacked folder; examples are taken from a Beispiele, Exemples or
// Examples folder, or the KSeF examples of the Polish Ministry of Finance
// from a przyklady folder.
// Usage: php scripts/check-sample-package.php billuminate <unpacked package>
// Exit code 1 when any file fails.
declare(strict_types=1);

[$_, $appRoot, $dir] = $argv;
spl_autoload_register(static function (string $class) use ($appRoot): void {
    $prefix = 'OCA\\Billuminate\\';
    if (str_starts_with($class, $prefix)) {
        $path = $appRoot . '/lib/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($path)) {
            require_once $path;
        }
    }
});

use OCA\Billuminate\Payment\GiroCode;
use OCA\Billuminate\Service\HtmlRenderer;
use OCA\Billuminate\Service\InvoiceSource;
use OCA\Billuminate\Service\OutputGuard;
use OCA\Billuminate\Service\Translator;

$tr = Translator::fromJsonFile($appRoot . '/l10n/de.json', 'de');
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
$files = [];
foreach ($it as $f) {
    $p = $f->getPathname();
    // KSeF invoices are XML only; the PDF in that folder describes the examples.
    $isKsef = preg_match('#/przyklady/#i', $p) === 1;
    if (preg_match('#/(Beispiele|Exemples|Examples|przyklady|samples|ebinterface)/#i', $p) === 1 && !str_contains($p, '/attachments/') && preg_match($isKsef ? '/\.xml$/i' : '/\.(xml|pdf)$/i', $p)) {
        $files[] = $p;
    }
}
sort($files);
$ok = 0;
$bad = 0;
foreach ($files as $p) {
    $name = substr($p, strlen($dir) + 1);
    $mime = str_ends_with(strtolower($p), '.pdf') ? 'application/pdf' : 'application/xml';
    try {
        $loaded = (new InvoiceSource())->load($mime, (string)file_get_contents($p));
        $m = $loaded['models'][0];
        $t0 = microtime(true);
        $html = (new HtmlRenderer($tr))->renderAll($loaded['models'], ['name' => basename($p), 'embedded' => $loaded['embedded']], 'light');
        (new OutputGuard())->check($html);
        $ms = (microtime(true) - $t0) * 1000;
        $giro = GiroCode::fromInvoice($m);
        $spec = (string)$m->value('BG-2/BT-24');
        $profile = preg_replace('/.*[#:]/', '', $spec);
        printf("OK   %-95s %-12s type=%s due=%s total=%s lines=%d qr=%s %.0fms\n",
            mb_strimwidth($name, 0, 95), $profile, $m->value('BT-3'), $m->value('BG-22/BT-115'), $m->value('BG-22/BT-112'),
            count($m->all('BG-25')), $giro === null ? '-' : $giro['amount'], $ms);
        $ok++;
    } catch (Throwable $e) {
        printf("FAIL %-95s %s: %s\n", mb_strimwidth($name, 0, 95), $e::class, $e->getMessage());
        $bad++;
    }
}
echo "\n$ok ok, $bad failed\n";
exit($bad === 0 ? 0 : 1);
