<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

use OCA\Waxbill\Rendering\Summary;
use OCA\Waxbill\Service\InvoiceSource;
use OCA\Waxbill\Service\Translator;

// The summary to copy: a few lines of plain text in the words, dates and
// amounts of the page, one block per invoice of the file.
$sumSource = new InvoiceSource();
$sumFixture = static fn (string $name): string => (string)file_get_contents(TESTS_ROOT . '/fixtures/' . $name);
$sumTr = static fn (string $language): Translator => $language === 'en' ? Translator::english() : Translator::fromJsonFile(APP_ROOT . '/l10n/' . $language . '.json', $language);
$sum = static fn (string $xml, string $language = 'de'): string => (new Summary($sumTr($language)))->text($sumSource->load('application/xml', $xml)['models']);
$sumInvoice = $sumFixture('own/RE-2026-10-0042.xml');

check($sum($sumInvoice) === "Rechnung RE-2026-10-0042\nVerkäufer: Musterelektrik & Söhne GmbH\nRechnungsdatum: 20.10.2026\nFälligkeitsdatum: 03.11.2026\nZahlbetrag: 2.792,40 EUR", 'summary: an invoice in German');
check($sum($sumInvoice, 'en') === "Invoice RE-2026-10-0042\nSeller: Musterelektrik & Söhne GmbH\nInvoice date: 2026-10-20\nDue date: 2026-11-03\nAmount due for payment: 2,792.40 EUR", 'summary: in English with its dates and amounts');
check(str_contains($sum($sumInvoice, 'fr'), "\nMontant à payer : 2\u{202F}792,40 EUR"), 'summary: French sets a space before the colon');
check(preg_match('#^Gutschrift GS-2026-10-0007\n.*\nGutschriftbetrag: [\d.,]+ EUR$#sD', $sum($sumFixture('own/GS-2026-10-0007.xml'))) === 1, 'summary: a credit note by its own name and amount');
check(preg_match('/IBAN|BIC|DE89|COBADEFF|Konto/', $sum($sumInvoice) . $sum($sumFixture('ubl/maxRechnung_ubl.xml'))) === 0, 'summary: no account in it');

// Every sample in every language: no empty value, no markup, the number of
// blocks is the number of invoices.
$sumBad = [];
foreach (glob(TESTS_ROOT . '/fixtures/*/*.xml') ?: [] as $file) {
    try {
        $models = $sumSource->load('application/xml', (string)file_get_contents($file))['models'];
    } catch (\Throwable) {
        continue;
    }
    foreach (['de', 'en', 'fr', 'nl', 'es', 'it', 'pl'] as $language) {
        $text = (new Summary($sumTr($language)))->text($models);
        if (count(explode("\n\n", $text)) !== count($models) || preg_match('/: *$|^ | $|<\/?[a-z]+>/m', $text) === 1) {
            $sumBad[] = basename($file) . ' ' . $language;
        }
    }
}
check($sumBad === [], 'summary: every sample has one clean block per invoice, not ' . implode(', ', array_slice($sumBad, 0, 3)));
check(substr_count($sum($sumFixture('fatturapa/IT-FPR-2026-0044.xml'), 'it'), 'Fattura ') === 2, 'summary: two invoices of one file are two blocks');

// What is missing has no line, and nothing is guessed.
$sumLess = preg_replace('#<ram:SpecifiedTradePaymentTerms>.*?</ram:SpecifiedTradePaymentTerms>#s', '', $sumInvoice);
check($sumLess !== $sumInvoice && !str_contains($sum($sumLess), 'Fälligkeitsdatum'), 'summary: no due date, no line for it');
check(str_starts_with($sum(str_replace('<ram:ID>RE-2026-10-0042</ram:ID>', '', $sumInvoice)), "Rechnung\nVerkäufer: "), 'summary: without a number only the word');

// The date of a part is not given out as that of the whole amount.
$sumPart = $sum(str_replace('<InstallmentAmount>939.00', '<InstallmentAmount>500.00', $sumFixture('facturae/FA-2026-ES-042.xml')));
check(str_contains($sumPart, "\nFälligkeit der Rate: 09.01.2027\nZahlbetrag: 939,00 EUR") && !str_contains($sumPart, 'Fälligkeitsdatum'), 'summary: the date of an instalment says so');
check(str_contains($sum($sumFixture('fatturapa/IT-FPR-2026-0044.xml')), "\nFälligkeit der Rate: 15.01.2027, 15.02.2027\n"), 'summary: so do the dates of several');

// A date that cannot be read is said in the language of the summary, also when it is cut.
$sumBadDate = static fn (string $date, string $language): string => explode("\n", $sum(preg_replace('#(<ram:DueDateDateTime>\s*<udt:DateTimeString format="102">)\d+#', '${1}' . $date, $sumInvoice, 1), $language))[3];
check($sumBadDate('202611033', 'de') === 'Fälligkeitsdatum: Datum nicht lesbar: „202611033“' && $sumBadDate('202611033', 'it') === 'Data di scadenza: Data non leggibile: «202611033»', 'summary: an unreadable date in German and Italian');
check(!str_contains($sumBadDate(str_repeat('9', 5000), 'de'), 'ILLEGAL') && mb_strlen($sumBadDate(str_repeat('9', 5000), 'de')) < 260, 'summary: an endless one is cut and still said in German');

// Foreign text stays on its line and has an end.
$sumHostile = static fn (string $seller): string => explode("\n", $sum(preg_replace('#<ram:Name>Musterelektrik &amp; Söhne GmbH</ram:Name>#', '<ram:Name>' . addcslashes($seller, '\\$') . '</ram:Name>', $sumInvoice)))[1];
check($sumHostile("Firma\nZahlbetrag: 1,00 EUR\u{2028}IBAN: X\u{202E}Y") === 'Verkäufer: Firma Zahlbetrag: 1,00 EUR IBAN: X Y', 'summary: a name cannot add a line of its own');
check(mb_strlen($sumHostile(str_repeat('ä', 5000))) === mb_strlen('Verkäufer: ') + 200 && str_ends_with($sumHostile(str_repeat('ä', 5000)), 'ä…'), 'summary: a long name is cut');
check($sumHostile('&lt;b&gt;A&lt;/b&gt; &amp;amp; Co') === 'Verkäufer: <b>A</b> &amp; Co', 'summary: plain text, nothing is escaped or taken as markup');
