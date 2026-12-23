<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

use OCA\Zirpi\Model\InvoiceModel;
use OCA\Zirpi\Payment\GiroCode;
use OCA\Zirpi\Payment\PaymentSummary;
use OCA\Zirpi\Service\HtmlRenderer;
use OCA\Zirpi\Service\InvoiceReader;
use OCA\Zirpi\Service\Translator;

// External review 2026-12-22 (P1): UBL allows due dates and part payments that
// EN 16931 has no term for. Read from whole XML files, so that the way from
// the file to the transfer is checked and not only the rule at its end.
$upXml = (string)file_get_contents(TESTS_ROOT . '/fixtures/ubl/01.01a-INVOICE_ubl.xml');
$upMeans = static fn (string $date): string => '<cac:PaymentMeans><cbc:PaymentMeansCode>58</cbc:PaymentMeansCode>' . ($date === '' ? '' : "<cbc:PaymentDueDate>{$date}</cbc:PaymentDueDate>")
    . '<cac:PayeeFinancialAccount><cbc:ID>DE89370400440532013000</cbc:ID></cac:PayeeFinancialAccount></cac:PaymentMeans>';
/** The invoice with its own payment terms: due date of the invoice, means, terms. */
$upRead = static function (string $due, string $means, string $terms) use ($upXml): InvoiceModel {
    $xml = (string)preg_replace(['#\s*<cbc:DueDate>[^<]*</cbc:DueDate>#', '#\s*<cac:PaymentTerms>.*?</cac:PaymentTerms>#s'], '', $upXml);
    $xml = (string)preg_replace('#<cac:PaymentMeans>.*</cac:PaymentMeans>#s', $means . $terms, $xml, 1);
    return (new InvoiceReader())->read($due === '' ? $xml : (string)preg_replace('#(<cbc:IssueDate>[^<]*</cbc:IssueDate>)#', '$1<cbc:DueDate>' . $due . '</cbc:DueDate>', $xml, 1));
};
$upTerms = static fn (string $content): string => "<cac:PaymentTerms>{$content}</cac:PaymentTerms>";

$upPlain = $upRead('2027-01-15', $upMeans(''), '');
$upTotal = (string)$upPlain->value('BG-22/BT-115');
check(!$upPlain->instalments && $upPlain->value('BT-9') === '2027-01-15' && (float)(GiroCode::fromInvoice($upPlain)['amount'] ?? 0) === (float)$upTotal, 'UBL: one due date, one transfer over the amount due');

$upParts = [
    'a date for each payment means' => $upRead('', $upMeans('2027-01-15') . $upMeans('2027-02-15'), ''),
    'another date than the one of the invoice' => $upRead('2027-01-15', $upMeans('2027-02-15'), ''),
    'a date for each of the terms' => $upRead('', $upMeans(''), $upTerms('<cbc:PaymentDueDate>2027-01-15</cbc:PaymentDueDate>') . $upTerms('<cbc:PaymentDueDate>2027-02-15</cbc:PaymentDueDate>')),
    'a date for each instalment' => $upRead('', $upMeans(''), $upTerms('<cbc:InstallmentDueDate>2027-01-15</cbc:InstallmentDueDate>') . $upTerms('<cbc:InstallmentDueDate>2027-02-15</cbc:InstallmentDueDate>')),
];
foreach ($upParts as $upName => $upModel) {
    $upPayment = PaymentSummary::of($upModel);
    check($upPayment->dueDates === ['2027-01-15', '2027-02-15'] && $upPayment->instalments, "UBL: {$upName}: both are named, paid in instalments");
    check($upPayment->transfer === null && GiroCode::fromInvoice($upModel) === null, "UBL: {$upName}: no transfer over all of it");
}
$upPage = (new HtmlRenderer(Translator::english(), '2027-01-20'))->render($upParts['a date for each payment means'], ['name' => 'x.xml'], 'light');
check(str_contains($upPage, '2027-01-15, 2027-02-15') && !str_contains($upPage, 'pay-hint overdue') && !str_contains($upPage, 'class="girocode'), 'UBL: the page names both dates, calls nothing overdue and has no GiroCode');

$upAmount = static fn (string $amount): string => $upTerms('<cbc:Amount currencyID="EUR">' . $amount . '</cbc:Amount>');
check($upRead('2027-01-15', $upMeans(''), $upAmount('100.00') . $upAmount('200.00'))->instalments, 'UBL: terms over parts of the amount due are instalments, also without dates');
check($upRead('2027-01-15', $upMeans(''), $upAmount('one half'))->instalments, 'UBL: terms over an amount nobody can read are not taken as the whole');
check($upRead('2027-01-15', $upMeans(''), $upTerms('<cbc:PaymentPercent>50</cbc:PaymentPercent>'))->instalments, 'UBL: terms over half of it are instalments');

// What must keep its transfer: the same said twice, or terms over all of it.
$upWhole = $upRead('2027-01-15', $upMeans('2027-01-15'), $upTerms('<cbc:Note>Zahlbar bis 15.01.2027</cbc:Note><cbc:PaymentPercent>100.00</cbc:PaymentPercent><cbc:Amount currencyID="EUR">' . $upTotal . '</cbc:Amount><cbc:PaymentDueDate>2027-01-15</cbc:PaymentDueDate>'));
check(!$upWhole->instalments && PaymentSummary::of($upWhole)->dueDates === ['2027-01-15'] && GiroCode::fromInvoice($upWhole) !== null, 'UBL: terms over the whole amount on the same day change nothing');
$upOnly = $upRead('', $upMeans('2027-01-15'), '');
check(PaymentSummary::of($upOnly)->wholeDueDate() === '2027-01-15' && GiroCode::fromInvoice($upOnly) !== null, 'UBL: a due date that only the payment means has is the due date');
check(PaymentSummary::of($upRead('2027-01-15', $upMeans('') . '', $upTerms('<cbc:PaymentDueDate></cbc:PaymentDueDate>')))->dueDates === ['2027-01-15'], 'UBL: an empty date says nothing');
