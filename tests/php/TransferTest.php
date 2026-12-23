<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

use OCA\Zirpi\Payment\GiroCode;
use OCA\Zirpi\Payment\PaymentSummary;
use OCA\Zirpi\Service\InvoiceReader;

// The one decision about paying an invoice: who, on which account, how much,
// with which text, and where each of them comes from.
$trReader = new InvoiceReader();
$trOf = static fn (string $xml): PaymentSummary => PaymentSummary::of($trReader->read($xml));
$trPlainXml = (string)file_get_contents(TESTS_ROOT . '/fixtures/ubl/01.01a-INVOICE_ubl.xml');

$trPlain = $trOf($trPlainXml)->transfer;
check($trPlain !== null && [$trPlain->payee, $trPlain->payeeTerm, $trPlain->iban, $trPlain->amount, $trPlain->instruction] === ['[Seller name]', 'BT-27', 'DE79000000001234567890', '336.90', 0], 'the seller is paid the amount due on the account of the first instruction');
check($trPlain !== null && !$trPlain->structured && [$trPlain->remittance, $trPlain->remittanceTerm] === ['123456XX', 'BT-1'], 'without a text of its own the invoice number is the remittance information');

$trPaid = static fn (string $text) => $trOf((string)preg_replace('#<cbc:PaymentMeansCode>58</cbc:PaymentMeansCode>#', '$0<cbc:PaymentID>' . $text . '</cbc:PaymentID>', $trPlainXml, 1))->transfer;
check($trPaid('rf18 5390 0754 7034')?->structured === true && $trPaid('rf18 5390 0754 7034')?->remittance === 'RF18539007547034' && $trPaid('rf18 5390 0754 7034')?->remittanceTerm === 'BT-83', 'a creditor reference is marked as one, in the form a transfer carries');
check($trPaid('rf00 Test')?->structured === false && $trPaid('rf00 Test')?->remittance === 'rf00 Test', 'a text that only looks like one stays a text');

// The transfer is in full; what does not fit is up to the code.
$trLong = $trPaid(str_repeat('x', 150));
check($trLong !== null && strlen($trLong->remittance) === 150 && GiroCode::payload($trLong) === null, 'a text too long for a code is kept, and gives none');

// The date that belongs to the whole amount, and none for a part.
$trDue = static fn (string $date): string => str_replace('<cbc:InvoiceTypeCode>', '<cbc:DueDate>' . $date . '</cbc:DueDate><cbc:InvoiceTypeCode>', $trPlainXml);
check($trOf($trDue('2026-11-03'))->wholeDueDate() === '2026-11-03' && $trOf($trPlainXml)->wholeDueDate() === null, 'the one due date is that of the whole amount');
$trParts = $trOf((string)file_get_contents(TESTS_ROOT . '/fixtures/facturae/FA-2026-ES-042.xml'));
$trPart = $trOf(str_replace('<InstallmentAmount>939.00', '<InstallmentAmount>500.00', (string)file_get_contents(TESTS_ROOT . '/fixtures/facturae/FA-2026-ES-042.xml')));
check($trParts->wholeDueDate() === '2027-01-09' && $trPart->wholeDueDate() === null && $trPart->dueDates === ['2027-01-09'] && $trPart->transfer === null, 'the date of a part is known, but not as that of the whole, and no transfer is offered');

// Decided once: the parts of the page read it, none works it out again.
$trAsking = [];
foreach ([...(glob(APP_ROOT . '/lib/Rendering/*.php') ?: []), ...(glob(APP_ROOT . '/lib/Service/*.php') ?: [])] as $trFile) {
    $trCount = preg_match_all('/PaymentSummary::of\(|GiroCode::(?:transfer|fromInvoice)\(|Transfer::from\(/', (string)file_get_contents($trFile));
    if ($trCount > 0) {
        $trAsking[basename($trFile)] = $trCount;
    }
}
check($trAsking === ['InvoiceTable.php' => 1, 'Summary.php' => 1, 'TransferForm.php' => 1, 'HtmlRenderer.php' => 1], 'the page, the copied summary, the fields to copy and the table each ask once per invoice: ' . json_encode($trAsking));
