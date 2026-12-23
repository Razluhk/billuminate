<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

use OCA\Zirpi\Payment\GiroCode;
use OCA\Zirpi\Service\HtmlRenderer;
use OCA\Zirpi\Service\InvoiceReader;
use OCA\Zirpi\Service\Translator;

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
$unnamed = (string)preg_replace('#<cac:PayeeParty>.*?</cac:PayeeParty>#s', '<cac:PayeeParty><cac:PartyIdentification><cbc:ID>4711</cbc:ID></cac:PartyIdentification></cac:PayeeParty>', $fixture('ubl/maxRechnung_ubl.xml'), 1);
check($code($unnamed) === null && GiroCode::transfer($reader->read($unnamed)) === null, 'a payee without a name: no code that pays their account under the name of the seller');

// Without remittance information the invoice number is the text.
$standard = $fixture('ubl/01.01a-INVOICE_ubl.xml');
$plain = $code($standard);
check($plain !== null && str_ends_with($plain['payload'], "\n123456XX"), 'without remittance information the invoice number is used');
check($plain !== null && explode("\n", $plain['payload'])[4] === '', 'a missing BIC leaves its line empty');

// A creditor reference goes into the structured field, not the free text.
$rf = $code(preg_replace('#<cbc:PaymentMeansCode>58</cbc:PaymentMeansCode>#', '$0<cbc:PaymentID>RF18 5390 0754 7034</cbc:PaymentID>', $standard, 1));
check($rf !== null && str_ends_with($rf['payload'], "\n\nRF18539007547034\n"), 'an RF creditor reference goes into the reference field');
// Only one whose check digits are right (ISO 11649) is a reference; anything
// that merely looks like one stays the text it is.
$rfText = static fn (string $text): ?string => $code(preg_replace('#<cbc:PaymentMeansCode>58</cbc:PaymentMeansCode>#', '$0<cbc:PaymentID>' . $text . '</cbc:PaymentID>', $standard, 1))['payload'] ?? null;
check(str_ends_with((string)$rfText('rf18 5390 0754 7034'), "\n\nRF18539007547034\n"), 'a valid RF reference in small letters is one too');
foreach (['rf00 Test', 'RF19 5390 0754 7034', 'RF18 5390 0754 7035', 'RF18', 'RF Auftrag 12'] as $likeRf) {
    check(str_ends_with((string)$rfText($likeRf), "\n\n\n{$likeRf}"), "\"{$likeRf}\" stays the free text it is");
}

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
// Review 2026-12-21, P2.3: an empty text before the real one says nothing;
// the transfer carries the text that was checked, not the invoice number.
foreach (['', '   '] as $emptyRef) {
    $emptyFirst = $code($pair(str_replace('<cbc:PaymentID>REF-B</cbc:PaymentID>', '<cbc:PaymentID>' . $emptyRef . '</cbc:PaymentID><cbc:PaymentID>REF-B</cbc:PaymentID>', $meansB)));
    check($emptyFirst !== null && str_ends_with($emptyFirst['payload'], "\nREF-B"), 'P2.3: an empty remittance text (' . strlen($emptyRef) . ' spaces) before REF-B: the code carries REF-B');
}
check(str_contains((new HtmlRenderer($german))->render($reader->read($twoIdsOneMeans), ['name' => 'x.xml'], 'light'), '>REF-C</span>'), 'P1: both remittance texts of one instruction are shown');

// On the phone that shows the invoice the same transfer stands as rows to
// copy, because it cannot scan its own screen: for every sample exactly the
// values of the code, and no rows where there is no code.
$rowsOf = static function (string $page): array {
    preg_match_all('#<div class="transfer"><dl>(.*?)</dl>#s', $page, $blocks);
    return array_map(static function (string $block): array {
        preg_match_all('#<span class="(?:mono )?copy">(.*?)</span>(?= EUR</dd>|</dd>)#s', $block, $values);
        return array_map(static fn (string $v): string => html_entity_decode(strip_tags($v), ENT_QUOTES | ENT_HTML5, 'UTF-8'), $values[1]);
    }, $blocks[1]);
};
$withCode = 0;
$wrong = [];
foreach (glob(TESTS_ROOT . '/fixtures/*/*.xml') ?: [] as $file) {
    try {
        $model = $reader->read((string)file_get_contents($file));
    } catch (\Throwable) {
        continue;
    }
    $giro = GiroCode::fromInvoice($model);
    $expected = [];
    if ($giro !== null) {
        $withCode++;
        $line = explode("\n", $giro['payload']);
        $expected = [[$line[5], $line[6], str_replace('.', ',', substr($line[7], 3)), $line[9] !== '' ? $line[9] : $line[10]]];
    }
    if ($rowsOf((new HtmlRenderer($german))->render($model, ['name' => 'x.xml'], 'light')) !== $expected) {
        $wrong[] = basename($file);
    }
}
check($withCode > 50 && $wrong === [], 'phone: the rows to copy are the values of the GiroCode, and only with one; not in ' . implode(', ', $wrong));

// What is copied has no gaps and no thousands marks; the stylesheet draws
// them, with the mark each language uses.
check(str_contains($page, '<span class="mono copy"><span class="four">DE79</span><span class="four">0000</span>') && !str_contains($page, 'DE79 0000'), 'phone: the IBAN reads in groups of four without spaces in the text');
$big = (new HtmlRenderer($german))->render($reader->read(preg_replace('#<cbc:PayableAmount([^>]*)>[^<]*<#', '<cbc:PayableAmount$1>1234567.80<', $standard, 1)), ['name' => 'x.xml'], 'light');
check(str_contains($big, '<span class="copy">1<span class="thousands"></span>234<span class="thousands"></span>567,80</span> EUR'), 'phone: an amount is copied as 1234567,80');
$css = \OCA\Zirpi\Service\Stylesheet::CSS;
foreach (['de', 'en', 'fr', 'nl', 'es', 'it', 'pl'] as $language) {
    $drawn = preg_match('/^:lang\(' . $language . '\) \.thousands::before\{content:"([^"]+)"\}$/m', $css, $own) === 1 ? $own[1] : '.';
    $drawn = preg_replace_callback('/^\\\\([0-9A-F]+)$/D', static fn (array $hex): string => mb_chr((int)hexdec($hex[1]), 'UTF-8'), $drawn);
    check($drawn === \OCA\Zirpi\Service\Format::forLanguage($language)->groupSeparator(), "phone: the drawn thousands mark is the one of {$language}");
}

// A phone does not repeat these values further down, but only in the
// instruction they come from: another one keeps its own account and reference.
$two = $reader->read(preg_replace('#<cac:PaymentMeans>.*?</cac:PaymentMeans>#s', '<cac:PaymentMeans><cbc:PaymentMeansCode>58</cbc:PaymentMeansCode><cbc:PaymentID>REF-A</cbc:PaymentID><cac:PayeeFinancialAccount><cbc:ID>DE89 3704 0044 0532 0130 00</cbc:ID></cac:PayeeFinancialAccount></cac:PaymentMeans><cac:PaymentMeans><cbc:PaymentMeansCode>58</cbc:PaymentMeansCode><cbc:PaymentID>REF-B</cbc:PaymentID><cac:PayeeFinancialAccount><cbc:ID>DE89370400440532013000</cbc:ID></cac:PayeeFinancialAccount></cac:PaymentMeans>', $standard, 1));
$twoPage = (new HtmlRenderer($german))->render($two, ['name' => 'x.xml'], 'light');
check(($rowsOf($twoPage)[0][3] ?? null) === 'REF-A' && substr_count($twoPage, '<dd class="again">') === 2, 'phone: account and reference come from the same instruction and are hidden only there');
check(str_contains($twoPage, '<dd><span class="copy">REF-B</span></dd>') && str_contains($twoPage, '<dd><span class="mono copy"><span class="four">DE89</span><span class="four">3704</span>'), 'phone: the second instruction keeps its own account and reference');

// The code is folded on a phone only: the fold is a marker in front of it that
// other widths and print leave out, so the code itself never is inside it.
check(str_contains($page, '<details class="narrow"><summary>GiroCode zum Scannen mit einem anderen Gerät</summary></details><div class="girocode">'), 'phone: the code waits behind a heading that says what it is for');

// Field numbers name the terms the values really come from.
$ids = (new HtmlRenderer($german))->render($reader->read($standard), ['name' => 'x.xml'], 'light', true);
check(str_contains($ids, '<dt>Verwendungszweck <span class="bt">BT-1</span></dt><dd><span class="copy">123456XX</span></dd>') && str_contains($ids, '<dt>Empfänger <span class="bt">BT-27</span></dt>'), 'phone: without remittance information the row names the invoice number as its source');

// Nothing is cut in silence. The rows to copy hold the full texts of the
// invoice; a remittance text longer than a transfer carries gets no code,
// because a cut one would lose the number at its end. Characters count, not
// bytes, so an umlaut is one of them.
$withTexts = static function (string $remittance, ?string $seller = null) use ($standard, $reader, $german): array {
    $escape = static fn (string $text): string => addcslashes(htmlspecialchars($text, ENT_XML1), '\\$');
    $xml = preg_replace('#<cbc:PaymentMeansCode>58</cbc:PaymentMeansCode>#', '$0<cbc:PaymentID>' . $escape($remittance) . '</cbc:PaymentID>', $standard, 1);
    $xml = $seller === null ? $xml : preg_replace('#<cbc:RegistrationName>[^<]*</cbc:RegistrationName>#', '<cbc:RegistrationName>' . $escape($seller) . '</cbc:RegistrationName>', $xml, 1);
    $model = $reader->read($xml);
    return [GiroCode::fromInvoice($model), (new HtmlRenderer($german))->render($model, ['name' => 'x.xml'], 'light')];
};
$limit = 'Eine Überweisung fasst höchstens 140 Zeichen Verwendungszweck, dieser hat 141. Deshalb gibt es keinen GiroCode.';
foreach (['letters' => 'Kundennummer', 'letters with umlauts' => 'Müllerstraße'] as $what => $word) {
    $text = static fn (int $length): string => mb_substr(str_repeat($word, 20), 0, $length);
    $fits = $text(136) . 'K-77';
    [$giro, $longPage] = $withTexts($fits);
    check($giro !== null && str_ends_with($giro['payload'], "\n" . $fits) && ($rowsOf($longPage)[0][3] ?? null) === $fits && !str_contains($longPage, 'class="limit"'), "long texts: 140 {$what} of remittance information go whole into code and row");
    $over = $text(137) . 'K-77';
    [$giro, $longPage] = $withTexts($over);
    check($giro === null && !str_contains($longPage, '<div class="girocode">') && str_contains($longPage, '<span class="copy">' . $over . '</span><span class="limit">' . $limit . '</span>') && str_contains($longPage, '<p class="notice wide">' . $limit . '</p>'), "long texts: 141 {$what} get no code, the full row and the reason");
    $name = $text(69) . 'Z';
    [$giro, $longPage] = $withTexts('RE-1', $name);
    check(($giro['name'] ?? null) === $name && ($rowsOf($longPage)[0][0] ?? null) === $name, "long texts: a payee of 70 {$what} stays whole");
    [$giro, $longPage] = $withTexts('RE-1', $name . 'Y');
    check(($giro['name'] ?? null) === $name && explode("\n", $giro['payload'])[5] === $name && ($rowsOf($longPage)[0][0] ?? null) === $name . 'Y', "long texts: of 71 {$what} the code takes 70, the row shows all");
}
// The code holds 331 bytes. Umlauts take two each, so both texts can be short
// enough and still not fit; that went without a word, rows included.
$bytes = str_repeat('ä', 120);
[$giro, $longPage] = $withTexts($bytes, str_repeat('ü', 70));
check($giro === null && ($rowsOf($longPage)[0] ?? []) !== [] && str_contains($longPage, '<span class="copy">' . $bytes . '</span><span class="limit">Empfänger und Verwendungszweck sind zu lang für einen GiroCode.</span>'), 'long texts: too many bytes for the code leave the rows and name the reason');
[$giro, $longPage] = $withTexts("Kunde\n4711 & <b>Rechnung</b>\t42");
check(($rowsOf($longPage)[0][3] ?? null) === 'Kunde 4711 & <b>Rechnung</b> 42' && str_ends_with($giro['payload'] ?? '', "\nKunde 4711 & <b>Rechnung</b> 42"), 'long texts: line breaks and tabs become one space, every other character stays');
// The exception is for length alone: what asks for no transfer still has neither.
$creditLong = preg_replace('#<cbc:PaymentMeansCode>58</cbc:PaymentMeansCode>#', '$0<cbc:PaymentID>' . str_repeat('A', 200) . '</cbc:PaymentID>', str_replace('<cbc:InvoiceTypeCode>380<', '<cbc:InvoiceTypeCode>381<', $standard), 1);
$creditPage = (new HtmlRenderer($german))->render($reader->read($creditLong), ['name' => 'x.xml'], 'light');
check(!str_contains($creditPage, 'class="transfer"') && !str_contains($creditPage, 'class="limit"') && !str_contains($creditPage, 'class="notice wide"'), 'long texts: a credit note shows no rows and no reason, however long its text');

// Review 2026-12-21, P1.2: on paper the code takes the width it needs. A
// fixed column of 108 pt held codes up to 37 modules; larger ones reached
// into the remittance text (24 of 40 long texts touched the code or its
// quiet zone in Chromium, none with the column as wide as the code).
check(str_contains($css, 'grid-template-columns:minmax(0,1fr) max-content;') && !str_contains($css, 'minmax(0,1fr) 108pt'), 'P1.2: the printed code has a column as wide as itself');
// P3.11: a large code keeps square modules on the narrowest phones.
$longRef = $code(preg_replace('#<cbc:PaymentMeansCode>58</cbc:PaymentMeansCode>#', '$0<cbc:PaymentID>' . str_repeat('Ä', 116) . '</cbc:PaymentID>', $standard, 1));
$longPage = (new HtmlRenderer($german))->render($reader->read(preg_replace('#<cbc:PaymentMeansCode>58</cbc:PaymentMeansCode>#', '$0<cbc:PaymentID>' . str_repeat('Ä', 116) . '</cbc:PaymentID>', $standard, 1)), ['name' => 'x.xml'], 'light');
check($longRef !== null && str_contains($longPage, '<div class="qr large"') && str_contains((new HtmlRenderer($german))->render($reader->read($standard), ['name' => 'x.xml'], 'light'), '<div class="qr"'), 'P3.11: only a large code gets the smaller modules');
check(str_contains($css, '@media screen and (max-width:360px){.qr.large{padding:12px}.qr.large td{width:3px;height:3px}}'), 'P3.11: 3 px modules with a quiet zone of four modules');
