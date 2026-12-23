<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

use OCA\Zirpi\Payment\PaymentSummary;
use OCA\Zirpi\Reader\XrMapper;
use OCA\Zirpi\Service\InvoiceReader;
use OCA\Zirpi\Service\ReaderException;
use ZirpiTests\Golden;

$reader = new InvoiceReader();

// Negative control for the golden comparison: a changed source value must
// show up as a difference, otherwise the 0 in ReaderGoldenTest means nothing.
$source = (string)file_get_contents(TESTS_ROOT . '/fixtures/ubl/01.01a-INVOICE_ubl.xml');
$changed = str_replace('<cbc:ID>123456XX</cbc:ID>', '<cbc:ID>999999XX</cbc:ID>', $source);
check($changed !== $source, 'negative control: invoice number replaced in the source');
$golden = Golden::flattenFile(TESTS_ROOT . '/golden/01.01a-INVOICE_ubl.xr.xml');
$flat = $reader->read($changed)->flatten();
check(($flat['BT-1'] ?? null) === '999999XX' && $golden['BT-1'] === '123456XX', 'negative control: the comparison sees the changed BT-1');

// Model access used by the renderer.
$model = $reader->read($source);
check($model->format === 'ubl-invoice', 'format is carried in the model');
check($model->value('BG-4/BT-27') === '[Seller name]', 'path access BG-4/BT-27');
check($model->find('BG-4/BG-5') !== null, 'nested group access BG-4/BG-5');
check(count($model->all('BG-25')) >= 1, 'line items are listed');

// CII through the same entry point.
$cii = $reader->read((string)file_get_contents(TESTS_ROOT . '/fixtures/cii/01.01a-INVOICE_uncefact.xml'));
check($cii->format === 'cii' && $cii->value('BT-1') === '123456XX', 'CII read through the same entry point');

// Refusals carry a reason code.
check(reasonOf(fn () => $reader->read('<rsm:CrossIndustryDocument xmlns:rsm="urn:ferd:CrossIndustryDocument:invoice:1p0"/>')) === ReaderException::OLD_FORMAT,
    'ZUGFeRD 1.0 is refused as old format');
check(reasonOf(fn () => $reader->read('<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"/>')) === ReaderException::NOT_INVOICE,
    'sitemap is refused as not an invoice');
$xxe = '<?xml version="1.0"?><!DOCTYPE Invoice [<!ENTITY xxe SYSTEM "file:///etc/passwd">]>'
    . '<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"><cbc:ID xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">&xxe;</cbc:ID></Invoice>';
check(reasonOf(fn () => $reader->read($xxe)) === ReaderException::DOCTYPE, 'DOCTYPE with external entity is refused by the reader');

// Date rule of the reference.
check(XrMapper::date('20160404') === '2016-04-04', 'date 102 format normalised');
check(XrMapper::date('2016-04-04') === '2016-04-04', 'ISO date unchanged');
check(XrMapper::date('00000000') === 'ILLEGAL DATE FORMAT of "00000000".', 'zero date reported, not guessed');
check(XrMapper::date('20160230') === 'ILLEGAL DATE FORMAT of "20160230".', 'impossible day reported');
check(XrMapper::date('heute') === 'ILLEGAL DATE FORMAT of "heute".', 'text date reported');
// Stricter than the reference on purpose: it reads the first eight digits and
// ignores the rest, so a typing error became a day that nobody wrote.
foreach (['2026-12-310', '20261231x', '2026123', '2026-12-3', '2026-1231', '202612311', '2026-12-31 10:00', '2026-12-31T25', '2026-12-31T99:75:70', '2026-12-31T23:60:00', '2026-12-31T24:00:01', '2026-12-31+25:00', '2026-12-31+14:30', '2026-12-31-05:60'] as $wrongDate) {
    check(XrMapper::date($wrongDate) === 'ILLEGAL DATE FORMAT of "' . $wrongDate . '".', "date {$wrongDate}: the whole value counts, not its first eight digits");
}
// What the schemas allow beside the plain day: a time zone (xs:date), a time, white space around it.
foreach (['2026-12-31Z', '2026-12-31+01:00', '2026-12-31-05:00', '2026-12-31T00:00:00', '2026-12-31T10:20:30.5+01:00', "\n  2026-12-31 ", '2026-12-31T23:59:59+14:00', '2026-12-31T24:00:00', '2026-12-31-05:30'] as $rightDate) {
    check(XrMapper::date($rightDate) === '2026-12-31', 'date ' . trim($rightDate) . ' is the 31st');
}
$ublDated = static fn (string $date): string => str_replace('<cbc:InvoiceTypeCode>', '<cbc:DueDate>' . $date . '</cbc:DueDate><cbc:InvoiceTypeCode>', (string)file_get_contents(TESTS_ROOT . '/fixtures/ubl/01.01a-INVOICE_ubl.xml'));
check(PaymentSummary::of($reader->read($ublDated('2026-12-310')))->daysUntilDue('2026-12-30') === null, 'a due date with a digit too many counts no days');
check(PaymentSummary::of($reader->read($ublDated('2026-12-31')))->daysUntilDue('2026-12-30') === 1, 'the same date written correctly does');
check(PaymentSummary::of($reader->read($ublDated('2026-12-31T99:75:70')))->daysUntilDue('2026-12-30') === null && PaymentSummary::of($reader->read($ublDated('2026-12-31+25:00')))->daysUntilDue('2026-12-30') === null, 'review 2026-12-21: an impossible time or zone counts no days either');

// Charge or allowance: UBL and CII type the indicator as xs:boolean, which is
// also written "1" and "0" and may stand between white space.
$groups = static fn (string $xml): array => array_filter((array)$reader->read($xml)->flatten(), static fn (string $path): bool => preg_match('/^BG-2[01]|BG-2[78]|BT-14[78]/', $path) === 1, ARRAY_FILTER_USE_KEY);
foreach (['ubl/maxRechnung_ubl.xml' => 'cbc:ChargeIndicator', 'ubl/maxRechnung_creditnote.xml' => 'cbc:ChargeIndicator', 'cii/01.01_comprehensive_test_uncefact.xml' => 'udt:Indicator'] as $file => $tag) {
    $plain = (string)file_get_contents(TESTS_ROOT . '/fixtures/' . $file);
    $stated = $groups($plain);
    check(count(array_filter(array_keys($stated), static fn (string $p): bool => str_starts_with($p, 'BG-21'))) > 0 && count(array_filter(array_keys($stated), static fn (string $p): bool => str_contains($p, 'BG-28'))) > 0, "{$file} has charges on the document and on a line");
    check($groups(str_replace(["<{$tag}>true<", "<{$tag}>false<"], ["<{$tag}>1<", "<{$tag}>0<"], $plain)) === $stated, "{$file}: indicators written 1 and 0 lose no charge and no allowance");
    check($groups(str_replace(["<{$tag}>true<", "<{$tag}>false<"], ["<{$tag}>\n true <", "<{$tag}> false\t<"], $plain)) === $stated, "{$file}: nor do indicators between white space");
}

// CII keeps the scheme of an object identifier (BT-18, BT-128) in the element
// beside it. The reference reads that only when the number has a schemeID
// attribute, which the CII binding of EN 16931 does not use there.
$objectScheme = static fn (string $id, string $type): ?string => $reader->read(str_replace('<ram:ApplicableHeaderTradeAgreement>', '<ram:ApplicableHeaderTradeAgreement><ram:AdditionalReferencedDocument>' . $id . '<ram:TypeCode>130</ram:TypeCode>' . $type . '</ram:AdditionalReferencedDocument>', (string)file_get_contents(TESTS_ROOT . '/fixtures/cii/pdf_factur-x-en16931.xml')))->find('BT-18')?->attrs['scheme_identifier'] ?? null;
check($objectScheme('<ram:IssuerAssignedID>OBJ-1</ram:IssuerAssignedID>', '<ram:ReferenceTypeCode>ABT</ram:ReferenceTypeCode>') === 'ABT', 'BT-18: the scheme comes from ReferenceTypeCode');
check($objectScheme('<ram:IssuerAssignedID schemeID="XX">OBJ-1</ram:IssuerAssignedID>', '<ram:ReferenceTypeCode>ABT</ram:ReferenceTypeCode>') === 'ABT', 'BT-18: ReferenceTypeCode goes before an attribute, as in the reference');
check($objectScheme('<ram:IssuerAssignedID schemeID="XX">OBJ-1</ram:IssuerAssignedID>', '') === 'XX', 'BT-18: the attribute alone counts');
check($objectScheme('<ram:IssuerAssignedID>OBJ-1</ram:IssuerAssignedID>', '') === null, 'BT-18: without either there is no scheme');

// Large invoices: reading is linear in the number of lines and notes, and a
// document above the element limit is refused before the model is built.
// (The reader once took a node path per source node, which is a walk over all
// same-named siblings; the time quadrupled with every doubling. Measured now:
// about 1.3 s per 10 000 lines of this shape, 0.8 s for 100 000 notes.)
$invoice = static function (string $body): string {
    return '<?xml version="1.0"?><Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"'
        . ' xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2"'
        . ' xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">'
        . '<cbc:ID>R1</cbc:ID>' . $body . '</Invoice>';
};
$line = '<cac:InvoiceLine><cbc:ID>1</cbc:ID><cbc:InvoicedQuantity unitCode="H87">2</cbc:InvoicedQuantity>'
    . '<cbc:LineExtensionAmount currencyID="EUR">5.00</cbc:LineExtensionAmount>'
    . '<cac:Item><cbc:Name>Ware</cbc:Name></cac:Item><cac:Price><cbc:PriceAmount currencyID="EUR">2.50</cbc:PriceAmount></cac:Price></cac:InvoiceLine>';
foreach ([['20 000 lines', str_repeat($line, 20000), 'BG-25', 20000], ['100 000 notes', str_repeat('<cbc:Note>x</cbc:Note>', 100000), 'BG-1', 100000]] as [$what, $body, $group, $expected]) {
    $start = microtime(true);
    $model = $reader->read($invoice($body));
    $seconds = microtime(true) - $start;
    check(count($model->all($group)) === $expected, "{$what} are all read");
    check($seconds < 6.0, sprintf('%s read in %.2f s (limit 6 s)', $what, $seconds));
    unset($model);
}
$tooMany = $invoice(str_repeat('<cbc:Note>x</cbc:Note>', \OCA\Zirpi\Service\XmlLoader::MAX_XML_ELEMENTS + 1));
check(strlen($tooMany) < \OCA\Zirpi\Service\XmlLoader::MAX_XML_BYTES, 'the element limit is tested with a document below the size limit');
$start = microtime(true);
check(reasonOf(fn () => $reader->read($tooMany)) === ReaderException::TOO_LARGE, 'more elements than the limit are refused as too large');
check(microtime(true) - $start < 3.0, sprintf('the refusal took %.2f s (limit 3 s)', microtime(true) - $start));
unset($tooMany);

// The largest document of this shape the limit admits (eight elements per
// line) stays far below the memory limit and is bounded in time.
$before = memory_get_usage();
memory_reset_peak_usage();
$start = microtime(true);
$model = $reader->read($invoice(str_repeat($line, intdiv(\OCA\Zirpi\Service\XmlLoader::MAX_XML_ELEMENTS - 10, 8))));
$seconds = microtime(true) - $start;
// Only what this read takes: all tests share one process, and what the files
// before left behind (64 MB on 2026-12-23) is not the reader's.
$peak = intdiv(memory_get_peak_usage() - $before, 1024 * 1024);
// PHP 8.2 needs about twice the memory of 8.4 for the same DOM; the limit
// here is for the heavier one and still far below a memory_limit of 512 MB.
check($peak < 300, "peak memory with the largest admitted line count: {$peak} MB (limit 300 MB)");
check($seconds < 15.0, sprintf('the largest admitted line count read in %.2f s (limit 15 s)', $seconds));
unset($model);

// External review 2026-12-18 (P5): the reader's own prefixes win over those
// the document declares. A UBL invoice that writes cbc as "b" and binds "cbc"
// to another namespace keeps its invoice number and amount due; same for CII
// with "ram" written as "r".
$otherPrefix = preg_replace(['#<(/?)cbc:#', '#xmlns:cbc=#'], ['<$1b:', 'xmlns:cbc="urn:example:not-ubl" xmlns:b='], $source);
$otherModel = $reader->read($otherPrefix);
check($otherModel->value('BT-1') === '123456XX' && $otherModel->find('BG-22')?->value('BT-115') !== null, 'P5: UBL with another prefix for cbc and a foreign cbc binding still reads BT-1 and BT-115');
$ciiSource = (string)file_get_contents(TESTS_ROOT . '/fixtures/cii/01.01a-INVOICE_uncefact.xml');
$ciiOther = $reader->read(preg_replace(['#<(/?)ram:#', '#xmlns:ram=#'], ['<$1r:', 'xmlns:ram="urn:example:not-cii" xmlns:r='], $ciiSource));
check($ciiOther->value('BT-1') === '123456XX' && $ciiOther->find('BG-22')?->value('BT-115') !== null, 'P5: CII with another prefix for ram and a foreign ram binding still reads BT-1 and BT-115');
// The same for the readers with their own prefix (KSeF "f"): a document that binds "f" elsewhere.
$ksefSource = (string)file_get_contents(TESTS_ROOT . '/fixtures/ksef/FV-2026-12-042.xml');
$ksefPlain = $reader->read($ksefSource);
$ksefOther = $reader->read(preg_replace('#<Faktura #', '<Faktura xmlns:f="urn:example:not-ksef" ', $ksefSource, 1));
check($ksefPlain->value('BT-1') !== null && $ksefOther->value('BT-1') === $ksefPlain->value('BT-1') && $ksefOther->find('BG-22')?->value('BT-115') === $ksefPlain->find('BG-22')?->value('BT-115'), 'P5: KSeF with "f" bound to another namespace reads the same number and amount');
