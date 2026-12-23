<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

use OCA\Zirpi\Payment\PaymentSummary;
use OCA\Zirpi\Rendering\InvoiceTable;
use OCA\Zirpi\Service\InvoiceSource;
use OCA\Zirpi\Service\Translator;

// Invoices as lines of a table (CSV): every cell in its column, numbers a
// spreadsheet can add up, and no foreign text it would run.
$itSource = new InvoiceSource();
$itFixture = static fn (string $name): string => (string)file_get_contents(TESTS_ROOT . '/fixtures/' . $name);
$itTr = static fn (string $language): Translator => $language === 'en' ? Translator::english() : Translator::fromJsonFile(APP_ROOT . '/l10n/' . $language . '.json', $language);
/** Reads a table as a spreadsheet does: list of [name of the column => cell]. */
$itRead = static function (string $csv, string $separator): array {
    $stream = fopen('php://memory', 'w+b');
    fwrite($stream, substr($csv, 3));
    rewind($stream);
    $lines = [];
    while (($cells = fgetcsv($stream, null, $separator, '"', '')) !== false) {
        $lines[] = $cells;
    }
    $names = array_shift($lines);
    return array_map(static fn (array $cells): array => count($cells) === count($names) ? array_combine($names, $cells) : ['broken' => count($cells)], $lines);
};
$itTable = static function (string $xml, string $language = 'de', string $file = 'a.xml') use ($itTr, $itSource, $itRead): array {
    $table = new InvoiceTable($itTr($language));
    return $itRead($table->header() . $table->rows($file, $itSource->load('application/xml', $xml)['models']), $language === 'en' ? ',' : ';');
};
$itInvoice = $itFixture('own/RE-2026-10-0042.xml');

$itHead = (new InvoiceTable($itTr('de')))->header();
check(str_starts_with($itHead, "\xEF\xBB\xBF") && str_ends_with($itHead, "\r\n") && substr_count($itHead, "\n") === 1, 'table: marked as UTF-8, one line of names');
foreach (['de', 'fr', 'nl', 'es', 'it', 'pl'] as $itLanguage) {
    $itNames = str_getcsv(trim(substr((new InvoiceTable($itTr($itLanguage)))->header(), 3)), ';', '"', '');
    check(count($itNames) === 22 && count(array_unique($itNames)) === 22, "table: 22 columns, no name twice in {$itLanguage}");
}

$itRow = $itTable($itInvoice)[0];
check([$itRow['Datei'], $itRow['Rechnungsart'], $itRow['Rechnungsnummer'], $itRow['Rechnungsdatum'], $itRow['Fälligkeitsdatum'], $itRow['Bestellnummer']] === ['a.xml', 'Rechnung', 'RE-2026-10-0042', '2026-10-20', '2026-11-03', 'B-2026-331'], 'table: what it is, with dates every program reads');
check([$itRow['Währung'], $itRow['Gesamtsumme ohne Umsatzsteuer'], $itRow['Summe Umsatzsteuer'], $itRow['Gesamtsumme mit Umsatzsteuer'], $itRow['Zahlbetrag']] === ['EUR', '2354,60', '437,80', '2792,40', '2792,40'], 'table: the totals with a decimal comma and no marks between the thousands');
check([$itRow['Verkäufer'], $itRow['Empfänger'], $itRow['IBAN'], $itRow['BIC'], $itRow['Verwendungszweck'], $itRow['Hinweis']] === ['Musterelektrik & Söhne GmbH', 'Musterelektrik & Söhne GmbH', 'DE89370400440532013000', 'COBADEFFXXX', 'RE-2026-10-0042', ''], 'table: who is paid, on which account');
check($itTable($itInvoice, 'en')[0]['Total with VAT'] === '2792.40', 'table: English has the decimal point, and the comma between the cells');
check($itTable($itInvoice, 'fr')[0]['Montant à payer'] === '2792,40', 'table: no narrow space left between the thousands in French');

$itCredit = $itTable($itFixture('own/GS-2026-10-0007.xml'))[0];
check($itCredit['Rechnungsart'] === 'Gutschrift' && $itCredit['IBAN'] === '' && $itCredit['Verwendungszweck'] === '', 'table: a credit note says so and has no account to pay to');

// External review 2026-12-22 (P2): the date of an instalment never stands in
// the column of the due date, beside the whole amount.
$itTerms = '<ram:SpecifiedTradePaymentTerms><ram:DueDateDateTime><udt:DateTimeString format="102">%s</udt:DateTimeString></ram:DueDateDateTime></ram:SpecifiedTradePaymentTerms>';
$itTwice = $itTable((string)preg_replace('#<ram:SpecifiedTradePaymentTerms>.*</ram:SpecifiedTradePaymentTerms>#s', sprintf($itTerms, '20261103') . sprintf($itTerms, '20261203'), $itInvoice, 1))[0];
check([$itTwice['Fälligkeitsdatum'], $itTwice['Zahlbetrag'], $itTwice['IBAN'], $itTwice['Hinweis']] === ['', '2792,40', '', 'Zahlbar in Raten, fällig: 2026-11-03, 2026-12-03'], 'table: instalments have their dates in the note');
$itPart = $itTable((string)preg_replace('#(<ram:SpecifiedTradePaymentTerms>)(.*?</ram:DueDateDateTime>)#s', '$1$2<ram:PartialPaymentAmount>500.00</ram:PartialPaymentAmount>', $itInvoice, 1))[0];
check($itPart['Fälligkeitsdatum'] === '' && $itPart['Hinweis'] === 'Zahlbar in Raten, fällig: 2026-11-03', 'table: the one date of a part payment is no due date of the whole');

// Text of a foreign file.
$itNumber = static fn (string $number): string => $itTable((string)preg_replace('#<ram:ID>RE-2026-10-0042</ram:ID>#', '<ram:ID>' . $number . '</ram:ID>', $itInvoice, 1))[0]['Rechnungsnummer'] ?? 'broken';
foreach (['=1+1', '+49', '-5', '@SUM(A1)', "\u{FF1D}1+1", " \u{200B}=1+1"] as $itFormula) {
    check(str_starts_with($itNumber($itFormula), "'"), 'table: not run as a formula: ' . json_encode($itFormula));
}
// Nextcloud in one language and the spreadsheet in another: the lines are split
// at the other separator, and quotes around a cell are no longer seen.
foreach ([['en', ';'], ['de', ',']] as [$itLanguage, $itOther]) {
    foreach (['=1+1', ' =1+1', '&quot;=1+1', '&quot; \'=1+1', '+1', '-1', '@A1'] as $itFormula) {
        $itXml = (string)preg_replace('#<ram:ID>RE-2026-10-0042</ram:ID>#', '<ram:ID>A' . $itOther . $itFormula . $itOther . 'B</ram:ID>', $itInvoice, 1);
        $itLine = (new InvoiceTable($itTr($itLanguage)))->rows('a.xml', $itSource->load('application/xml', $itXml)['models']);
        $itRun = array_filter(explode($itOther, $itLine), static fn (string $cell): bool => preg_match('/^[\s"]*[=+@-](?!\d+$)/', $cell) === 1);
        check(str_contains($itLine, 'A' . $itOther) && $itRun === [], "table: not run when split at {$itOther} in {$itLanguage}: {$itFormula}");
    }
}
check($itNumber('00042') === '00042', 'table: the leading zeros of a number are in the file');
check($itNumber('A;B "C" \'D\'') === 'A;B "C" \'D\'', 'table: separator and quotes stay inside their cell');
check($itNumber("A\n;B\r\nC") === 'A ;B C', 'table: a line break does not start a line');
check($itTable($itInvoice, 'de', '=cmd.xml')[0]['Datei'] === "'=cmd.xml", 'table: the name of a file is not run either');

$itGap = $itRead($itHead . (new InvoiceTable($itTr('de')))->failed('kaputt; alt.xml', 'Datei nicht lesbar'), ';')[0];
check($itGap['Datei'] === 'kaputt; alt.xml' && $itGap['Hinweis'] === 'Datei nicht lesbar' && count(array_filter($itGap)) === 2, 'table: a file that cannot be read has a line with the reason');

// Every sample there is: a line per invoice, amounts that are numbers.
$itWrong = [];
$itLines = 0;
foreach (glob(TESTS_ROOT . '/fixtures/*/*.xml') ?: [] as $itFile) {
    try {
        $itModels = $itSource->load('application/xml', (string)file_get_contents($itFile))['models'];
    } catch (\Throwable) {
        continue;
    }
    $itRows = $itRead($itHead . (new InvoiceTable($itTr('de')))->rows('a.xml', $itModels), ';');
    $itLines += count($itRows);
    if (count($itRows) !== count($itModels)) {
        $itWrong[] = basename($itFile) . ' lines';
        continue;
    }
    foreach ($itRows as $itIndex => $itCells) {
        $itPay = PaymentSummary::of($itModels[$itIndex]);
        foreach (['Gesamtsumme ohne Umsatzsteuer', 'Summe Umsatzsteuer', 'Gesamtsumme mit Umsatzsteuer', 'Bereits gezahlt', 'Zahlbetrag'] as $itName) {
            if (preg_match('/^(-?\d+,\d{2,})?$/D', $itCells[$itName] ?? 'missing') !== 1) {
                $itWrong[] = basename($itFile) . ' ' . $itName;
            }
        }
        if (($itCells['IBAN'] ?? null) !== ($itPay->transfer?->iban ?? '')) {
            $itWrong[] = basename($itFile) . ' IBAN';
        }
        if ($itPay->dueUnclear !== (($itCells['Hinweis'] ?? '') === 'Restbetrag unklar')) {
            $itWrong[] = basename($itFile) . ' note';
        }
    }
}
check($itLines > 50 && $itWrong === [], "table: {$itLines} invoices, a line each with amounts as numbers: " . implode(', ', array_slice($itWrong, 0, 4)));
