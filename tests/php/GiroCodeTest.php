<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

use OCA\Billuminate\Payment\GiroCode;
use OCA\Billuminate\Service\HtmlRenderer;
use OCA\Billuminate\Service\InvoiceReader;
use OCA\Billuminate\Service\Translator;

$reader = new InvoiceReader();
$fixture = static fn (string $name): string => (string)file_get_contents(TESTS_ROOT . '/fixtures/' . $name);
$code = static fn (string $xml): ?array => GiroCode::fromInvoice($reader->read($xml));

// A Factur-X invoice with SEPA credit transfer, IBAN, BIC and remittance text.
$factur = $code($fixture('cii/pdf_factur-x-en16931.xml'));
check(($factur['payload'] ?? null) === "BCD\n002\n1\nSCT\nCOBADEFFXXX\nMusterelektrik GmbH\nDE89370400440532013000\nEUR1402.72\n\n\nMU-2026-0001",
    'payload of a SEPA credit transfer: version 002, UTF-8, BIC, name, IBAN, amount, remittance text');

// The payee (BG-10) is paid when the invoice names one; code 30 counts as transfer.
$max = $code($fixture('ubl/maxRechnung_ubl.xml'));
check(($max['name'] ?? null) === 'Abweichender Zahlungsempfänger', 'the payee is paid when the invoice names one');
check(($max['amount'] ?? null) === '8320.00' && str_contains($max['payload'], "\nEUR8320.00\n"), 'amount with two decimals');
check(str_ends_with($max['payload'] ?? '', "\nVerwendungszweck"), 'remittance information of the invoice is the free text');

// Without remittance information the invoice number is the text.
$standard = $fixture('ubl/01.01a-INVOICE_ubl.xml');
$plain = $code($standard);
check($plain !== null && str_ends_with($plain['payload'], "\n123456XX"), 'without remittance information the invoice number is used');
check($plain !== null && explode("\n", $plain['payload'])[4] === '', 'a missing BIC leaves its line empty');

// A creditor reference goes into the structured field, not the free text.
$rf = $code(preg_replace('#<cbc:PaymentMeansCode>58</cbc:PaymentMeansCode>#', '$0<cbc:PaymentID>RF18 5390 0754 7034</cbc:PaymentID>', $standard, 1));
check($rf !== null && str_ends_with($rf['payload'], "\n\nRF18539007547034\n"), 'an RF creditor reference goes into the reference field');

// No code when the invoice does not ask for a credit transfer in euro.
check($code(str_replace('<cbc:DocumentCurrencyCode>EUR<', '<cbc:DocumentCurrencyCode>USD<', $standard)) === null, 'no GiroCode for another currency');
check($code(str_replace('<cbc:PaymentMeansCode>58<', '<cbc:PaymentMeansCode>49<', $standard)) === null, 'no GiroCode for a direct debit');
check($code(preg_replace('#<cbc:PayableAmount([^>]*)>[^<]*<#', '<cbc:PayableAmount$1>0.00<', $standard, 1)) === null, 'no GiroCode for nothing to pay');

// No code for documents that ask for no transfer to the seller.
check($code(str_replace('<cbc:InvoiceTypeCode>380<', '<cbc:InvoiceTypeCode>381<', $standard)) === null, 'no GiroCode for a credit note (381) in an Invoice document');
check($code(str_replace('<cbc:InvoiceTypeCode>380<', '<cbc:InvoiceTypeCode>389<', $standard)) === null, 'no GiroCode for a self-billed invoice (389)');
check($code(str_replace('<cbc:InvoiceTypeCode>380<', '<cbc:InvoiceTypeCode>384<', $standard)) !== null, 'a corrected invoice (384) keeps its GiroCode');
// An IBAN with a wrong check digit is not put into a code.
check($code(str_replace('DE79000000001234567890', 'DE79000000001234567891', $standard)) === null, 'no GiroCode for an IBAN with a wrong check digit');
check(GiroCode::ibanChecksumValid('DE89370400440532013000') && GiroCode::ibanChecksumValid('FR7630006000011234567890189') && !GiroCode::ibanChecksumValid('DE89370400440532013001'), 'IBAN check digits are computed mod 97');

// A line break in a name must not shift the fields after it.
$broken = $code(preg_replace('#<cbc:RegistrationName>[^<]*</cbc:RegistrationName>#', "<cbc:RegistrationName>Erste Zeile\nZweite Zeile</cbc:RegistrationName>", $standard, 1));
check($broken !== null && explode("\n", $broken['payload'])[5] === 'Erste Zeile Zweite Zeile', 'line breaks in a name become a space');

// The page shows the code below the payment details, and only when there is one.
$german = Translator::fromJsonFile(APP_ROOT . '/l10n/de.json', 'de');
$page = (new HtmlRenderer($german))->render($reader->read($standard), ['name' => 'x.xml'], 'light');
check(str_contains($page, '<div class="girocode"><div class="qr" aria-hidden="true"><table><tbody><tr><td class="k"></td>'), 'the page draws the code as a table of modules');
check(str_contains($page, 'Überweisung von 336,90 EUR an'), 'the text below the code names amount and payee');
$usd = (new HtmlRenderer($german))->render($reader->read(str_replace('<cbc:DocumentCurrencyCode>EUR<', '<cbc:DocumentCurrencyCode>USD<', $standard)), ['name' => 'x.xml'], 'light');
check(!str_contains($usd, '<div class="girocode">'), 'no code on a page without one');

// In UBL and CII, BT-85 is the name of the account, which may be a label; the
// code names the seller there, not the account name (KoSIT 03.06a names the
// buyer as account name).
check(($code($fixture('cii/03.06a-INVOICE_uncefact.xml'))['name'] ?? null) === 'Testverkäufer', 'CII: the payment account name is no payee');

// External review 2026-12-18 (P1): an account and its remittance information
// stay a pair. Two UBL instructions with the same code but their own
// PaymentID must not be merged into one, or the code pays B's IBAN with A's text.
$pair = static fn (string $means): string => preg_replace('#<cac:PaymentMeans>.*?</cac:PaymentMeans>#s', $means, $standard, 1);
$meansA = '<cac:PaymentMeans><cbc:PaymentMeansCode>58</cbc:PaymentMeansCode><cbc:PaymentID>REF-A</cbc:PaymentID><cac:PayeeFinancialAccount><cbc:ID>12345678</cbc:ID></cac:PayeeFinancialAccount></cac:PaymentMeans>';
$meansB = '<cac:PaymentMeans><cbc:PaymentMeansCode>58</cbc:PaymentMeansCode><cbc:PaymentID>REF-B</cbc:PaymentID><cac:PayeeFinancialAccount><cbc:ID>DE79000000001234567890</cbc:ID></cac:PayeeFinancialAccount></cac:PaymentMeans>';
$twoRefs = $pair($meansA . $meansB);
$twoRefsCode = $code($twoRefs);
check($twoRefsCode !== null && str_contains($twoRefsCode['payload'], "\nDE79000000001234567890\n") && str_ends_with($twoRefsCode['payload'], "\nREF-B") && !str_contains($twoRefsCode['payload'], 'REF-A'), 'P1: the IBAN of instruction B is paid with the remittance information of B');
$twoRefsPage = (new HtmlRenderer($german))->render($reader->read($twoRefs), ['name' => 'x.xml'], 'light');
check(str_contains($twoRefsPage, '>REF-A</span>') && str_contains($twoRefsPage, '>REF-B</span>'), 'P1: the payment overview shows the remittance information of both instructions');
$bWithoutRef = $code($pair($meansA . str_replace('<cbc:PaymentID>REF-B</cbc:PaymentID>', '', $meansB)));
check($bWithoutRef !== null && !str_contains($bWithoutRef['payload'], 'REF-A') && str_ends_with($bWithoutRef['payload'], "\n123456XX"), 'P1: an instruction without remittance information does not take that of another');
$twoIdsOneMeans = $pair(str_replace('<cbc:PaymentID>REF-B</cbc:PaymentID>', '<cbc:PaymentID>REF-B</cbc:PaymentID><cbc:PaymentID>REF-C</cbc:PaymentID>', $meansB));
check($code($twoIdsOneMeans) === null, 'P1: no GiroCode when one instruction names two remittance texts for its account');
check(str_contains((new HtmlRenderer($german))->render($reader->read($twoIdsOneMeans), ['name' => 'x.xml'], 'light'), '>REF-C</span>'), 'P1: both remittance texts of one instruction are shown');
