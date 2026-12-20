<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Every date the national formats put into the model goes through the same
 * rule as in UBL and CII: a day, or the word that it cannot be read.
 */

declare(strict_types=1);

use OCA\Waxbill\Payment\PaymentSummary;
use OCA\Waxbill\Service\HtmlRenderer;
use OCA\Waxbill\Service\InvoiceReader;
use OCA\Waxbill\Service\Translator;

$ndReader = new InvoiceReader();
$ndGerman = Translator::fromJsonFile(APP_ROOT . '/l10n/de.json', 'de');
$ndSample = static fn (string $name): string => (string)file_get_contents(TESTS_ROOT . '/fixtures/' . $name);

/*
 * Per format: the sample, and for every term with a date the element that
 * holds it, "@" for the date. A term that the sample does not have is a pair:
 * what to replace in the sample, and by what.
 */
$ndFormats = [
    'Facturae' => [$ndSample('facturae/FA-2026-ES-042.xml'), [
        'BT-2' => '<IssueDate>@</IssueDate>',
        'BT-9' => '<InstallmentDueDate>@</InstallmentDueDate>',
        'BG-13/BT-72' => '<OperationDate>@</OperationDate>',
        'BG-3/BT-26' => ['<InvoiceClass>OO</InvoiceClass>', '<InvoiceClass>OR</InvoiceClass><Corrective><InvoiceNumber>1</InvoiceNumber><InvoiceIssueDate>@</InvoiceIssueDate></Corrective>'],
        'BG-14/BT-73' => ['<TaxCurrencyCode>', '<InvoicingPeriod><StartDate>@</StartDate><EndDate>2026-12-31</EndDate></InvoicingPeriod><TaxCurrencyCode>'],
        'BG-14/BT-74' => ['<TaxCurrencyCode>', '<InvoicingPeriod><StartDate>2026-12-01</StartDate><EndDate>@</EndDate></InvoicingPeriod><TaxCurrencyCode>'],
        'BG-25/BG-26/BT-134' => ['<InvoiceLine>', '<InvoiceLine><LineItemPeriod><StartDate>@</StartDate></LineItemPeriod>'],
        'BG-25/BG-26/BT-135' => ['<InvoiceLine>', '<InvoiceLine><LineItemPeriod><EndDate>@</EndDate></LineItemPeriod>'],
    ]],
    'KSeF' => [$ndSample('ksef/FV-2026-12-042.xml'), [
        'BT-2' => '<P_1>@</P_1>',
        'BT-9' => '<Termin>@</Termin>',
        'BG-13/BT-72' => '<P_6>@</P_6>',
        'BG-3/BT-26' => ['<FaWiersz>', '<DaneFaKorygowanej><DataWystFaKorygowanej>@</DataWystFaKorygowanej><NrFaKorygowanej>1</NrFaKorygowanej></DaneFaKorygowanej><FaWiersz>'],
        'BG-14/BT-73' => ['<FaWiersz>', '<OkresFa><P_6_Od>@</P_6_Od></OkresFa><FaWiersz>'],
        'BG-14/BT-74' => ['<FaWiersz>', '<OkresFa><P_6_Do>@</P_6_Do></OkresFa><FaWiersz>'],
    ]],
    'FatturaPA' => [$ndSample('fatturapa/IT-FPR-2026-0042.xml'), [
        'BT-2' => '<Data>@</Data>',
        'BT-9' => '<DataScadenzaPagamento>@</DataScadenzaPagamento>',
        'BG-13/BT-72' => '<DataOraConsegna>@</DataOraConsegna>',
        'BG-3/BT-26' => ['</DatiGenerali>', '<DatiFattureCollegate><IdDocumento>1</IdDocumento><Data>@</Data></DatiFattureCollegate></DatiGenerali>'],
        'BG-25/BG-26/BT-134' => ['<DettaglioLinee>', '<DettaglioLinee><DataInizioPeriodo>@</DataInizioPeriodo>'],
        'BG-25/BG-26/BT-135' => ['<DettaglioLinee>', '<DettaglioLinee><DataFinePeriodo>@</DataFinePeriodo>'],
    ]],
    'ebInterface' => [$ndSample('ebinterface/RE-2026-AT-042.xml'), [
        'BT-2' => '<InvoiceDate>@</InvoiceDate>',
        'BT-9' => '<DueDate>@</DueDate>',
        'BG-13/BT-72' => '<Date>@</Date>',
        'BG-3/BT-26' => ['<Delivery>', '<RelatedDocument><InvoiceNumber>1</InvoiceNumber><InvoiceDate>@</InvoiceDate></RelatedDocument><Delivery>'],
        'BG-14/BT-73' => ['<Delivery>', '<Delivery><Period><FromDate>@</FromDate><ToDate>2026-12-31</ToDate></Period>'],
        'BG-14/BT-74' => ['<Delivery>', '<Delivery><Period><FromDate>2026-12-01</FromDate><ToDate>@</ToDate></Period>'],
    ]],
];

foreach ($ndFormats as $ndFormat => [$ndXml, $ndTerms]) {
    foreach ($ndTerms as $ndPath => $ndPlace) {
        $ndWith = static function (string $date) use ($ndXml, $ndPlace): string {
            if (is_string($ndPlace)) {
                return (string)preg_replace('#' . str_replace('@', '[^<]+', $ndPlace) . '#', str_replace('@', $date, $ndPlace), $ndXml, 1);
            }
            [$ndAnchor, $ndInsert] = $ndPlace;
            return substr_replace($ndXml, str_replace('@', $date, $ndInsert), (int)strpos($ndXml, $ndAnchor), strlen($ndAnchor));
        };
        $ndModel = static fn (string $date) => $ndReader->read($ndWith($date));
        check($ndModel('2026-12-31')->value($ndPath) === '2026-12-31', "{$ndFormat} {$ndPath}: a day stays the day");
        check($ndModel('2026-12-31Z')->value($ndPath) === '2026-12-31', "{$ndFormat} {$ndPath}: a time zone is no part of the day");
        $ndWrong = [];
        foreach (['2026-12-310', '2026-02-30', '31.12.2026', 'demnächst'] as $ndDate) {
            $ndBad = $ndModel($ndDate);
            $ndPage = (new HtmlRenderer($ndGerman, '2026-12-25'))->render($ndBad, ['name' => 'x.xml'], 'light');
            if ($ndBad->value($ndPath) !== 'ILLEGAL DATE FORMAT of "' . $ndDate . '".' || !str_contains($ndPage, 'Datum nicht lesbar: „' . $ndDate . '“')) {
                $ndWrong[] = $ndDate . ' as ' . json_encode($ndBad->value($ndPath), JSON_UNESCAPED_UNICODE);
            }
            if ($ndPath === 'BT-9' && (PaymentSummary::of($ndBad)->daysUntilDue('2026-12-25') !== null || str_contains($ndPage, 'class="pay-hint'))) {
                $ndWrong[] = $ndDate . ' counts days';
            }
        }
        check($ndWrong === [], "{$ndFormat} {$ndPath}: a date that cannot be read is said to be one" . ($ndWrong === [] ? '' : ', not ' . implode(', ', $ndWrong)));
    }
}

// FatturaPA writes the delivery with its time; only the day is a term.
$ndDelivery = static fn (string $when): ?string => $ndReader->read((string)preg_replace('#<DataOraConsegna>[^<]+#', '<DataOraConsegna>' . $when, $ndFormats['FatturaPA'][0]))->value('BG-13/BT-72');
check($ndDelivery('2026-12-08T10:30:00.000+01:00') === '2026-12-08', 'FatturaPA: the day of a delivery with its time');
check($ndDelivery('2026-12-310T10:30:00') === 'ILLEGAL DATE FORMAT of "2026-12-310T10:30:00".', 'FatturaPA: a wrong day is not cut to a right one');

// Two instalments, one date unreadable: both are named, nothing is counted.
$ndTwo = $ndReader->read(str_replace('</Installment>', '</Installment><Installment><InstallmentDueDate>2027-13-09</InstallmentDueDate><InstallmentAmount>100.00</InstallmentAmount></Installment>', $ndFormats['Facturae'][0]));
check($ndTwo->value('BT-9') === '2027-01-09;ILLEGAL DATE FORMAT of "2027-13-09".' && $ndTwo->instalments && PaymentSummary::of($ndTwo)->daysUntilDue('2026-12-25') === null, 'one unreadable date among instalments stands beside the other');
