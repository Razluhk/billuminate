<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

use OCA\Billuminate\Service\HtmlRenderer;
use OCA\Billuminate\Service\InvoiceReader;
use OCA\Billuminate\Service\OutputGuard;
use OCA\Billuminate\Service\Translator;

// Every translation goes through vsprintf, as Nextcloud's IL10N::t() runs
// every one of them: a lone "%" or a placeholder the source does not give
// throws there and takes the whole page down (third review, 2026-12-18: the
// Polish "Stawka 0%" broke eight test invoices in Polish).
$l10nLanguages = ['de', 'fr', 'nl', 'es', 'it', 'pl'];
$l10nBroken = [];
foreach ($l10nLanguages as $language) {
    $data = json_decode((string)file_get_contents(APP_ROOT . "/l10n/{$language}.json"), true);
    $translator = Translator::fromJsonFile(APP_ROOT . "/l10n/{$language}.json", $language);
    foreach (array_keys($data['translations']) as $source) {
        // As many arguments as the source asks for (%s, %d, %1$s ...).
        preg_match_all('/%(?:%|(\d+)\$[sd]|[sd])/', $source, $found, PREG_SET_ORDER);
        $needed = 0;
        foreach ($found as $match) {
            if ($match[0] !== '%%') {
                $needed = isset($match[1]) && $match[1] !== '' ? max($needed, (int)$match[1]) : $needed + 1;
            }
        }
        try {
            $translator->t($source, array_fill(0, $needed, 'X'));
        } catch (\Throwable $error) {
            $l10nBroken[] = "{$language}: {$source} (" . $error->getMessage() . ')';
        }
    }
}
check($l10nBroken === [], 'every translation formats with the arguments of its source' . ($l10nBroken === [] ? '' : ': ' . implode('; ', array_slice($l10nBroken, 0, 4))));

// One invoice per format in every language and every theme, through the
// output guard: what the reviewer ran as 3,472 renderings, in small.
$l10nReader = new InvoiceReader();
$l10nGuard = new OutputGuard();
$l10nFixtures = [
    'ubl/01.01a-INVOICE_ubl.xml', 'cii/01.01a-INVOICE_uncefact.xml', 'ubl/maxRechnung_creditnote.xml',
    'fatturapa/IT-FPR-2026-0044.xml', 'ksef/FV-2026-12-042.xml', 'ebinterface/RE-2026-AT-042.xml', 'facturae/FA-2026-ES-042.xml',
];
$l10nFailed = [];
$l10nPages = 0;
foreach ($l10nFixtures as $fixture) {
    $models = $l10nReader->readAll((string)file_get_contents(TESTS_ROOT . '/fixtures/' . $fixture));
    foreach (['en', ...$l10nLanguages] as $language) {
        $translator = $language === 'en' ? Translator::english() : Translator::fromJsonFile(APP_ROOT . "/l10n/{$language}.json", $language);
        foreach ([HtmlRenderer::THEME_LIGHT, HtmlRenderer::THEME_DARK, HtmlRenderer::THEME_LIGHT_CONTRAST, HtmlRenderer::THEME_DARK_CONTRAST] as $theme) {
            try {
                $l10nGuard->check((new HtmlRenderer($translator, '2026-12-18'))->renderAll($models, ['name' => basename($fixture)], $theme, true));
                $l10nPages++;
            } catch (\Throwable $error) {
                $l10nFailed[] = "{$fixture} {$language} {$theme}: " . $error->getMessage();
            }
        }
    }
}
check($l10nFailed === [] && $l10nPages === count($l10nFixtures) * 7 * 4, "every format renders in all seven languages and four themes ({$l10nPages} pages)" . ($l10nFailed === [] ? '' : ': ' . implode('; ', array_slice($l10nFailed, 0, 3))));
