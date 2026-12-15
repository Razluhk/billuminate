<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

use OCA\FilesteadInvoices\Service\Detector;
use OCA\FilesteadInvoices\Service\ReaderException;
use OCA\FilesteadInvoices\Service\XmlLoader;

$detector = new Detector();

$head = static fn (string $file): string => (string)file_get_contents($file, false, null, 0, Detector::HEAD_BYTES);

// Every fixture is recognised from its head alone.
$wrong = [];
$counts = [];
foreach (glob(TESTS_ROOT . '/fixtures/ubl/*.xml') ?: [] as $file) {
    $format = $detector->detect($head($file));
    $expected = str_contains((string)file_get_contents($file), 'CreditNote-2') ? Detector::UBL_CREDITNOTE : Detector::UBL_INVOICE;
    $counts[$format] = ($counts[$format] ?? 0) + 1;
    if ($format !== $expected) {
        $wrong[] = basename($file) . " => {$format}";
    }
}
foreach (glob(TESTS_ROOT . '/fixtures/cii/*.xml') ?: [] as $file) {
    $format = $detector->detect($head($file));
    $counts[$format] = ($counts[$format] ?? 0) + 1;
    if ($format !== Detector::CII) {
        $wrong[] = basename($file) . " => {$format}";
    }
}
check($wrong === [], 'all 106 fixtures detected from the first 64 KB' . ($wrong === [] ? '' : ': ' . implode(', ', $wrong)));
check(($counts[Detector::UBL_INVOICE] ?? 0) + ($counts[Detector::UBL_CREDITNOTE] ?? 0) === 56, 'UBL: 56 (' . json_encode($counts) . ')');
check(($counts[Detector::UBL_CREDITNOTE] ?? 0) >= 1, 'at least one UBL credit note among the fixtures');
check(($counts[Detector::CII] ?? 0) === 50, 'CII: 50');

// A large file is decided by its head: the cut in the middle does not matter.
$big = (string)file_get_contents(TESTS_ROOT . '/fixtures/ubl/01.01_comprehensive_test_ubl.xml');
check(strlen($big) > Detector::HEAD_BYTES, 'comprehensive UBL test file is larger than the head');
check($detector->detect(substr($big, 0, Detector::HEAD_BYTES)) === Detector::UBL_INVOICE, 'truncated head still detected');

// Things that are XML but no invoice.
$sitemap = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>https://example.org/</loc></url></urlset>';
check($detector->detect($sitemap) === Detector::NONE, 'sitemap is none');
check($detector->detect('<Invoice><ID>1</ID></Invoice>') === Detector::NONE, 'Invoice without UBL namespace is none');
check($detector->detect('<x:Invoice xmlns:x="urn:oasis:names:specification:ubl:schema:xsd:CreditNote-2"/>') === Detector::NONE, 'local name and namespace must match');
check($detector->detect('') === Detector::NONE, 'empty input is none');
check($detector->detect('%PDF-1.7 binary') === Detector::NONE, 'non-XML is none');
check($detector->detect('<rsm:CrossIndustryDocument xmlns:rsm="urn:ferd:CrossIndustryDocument:invoice:1p0"/>') === Detector::ZUGFERD1, 'ZUGFeRD 1.0 root recognised');
check(!Detector::isReadable(Detector::ZUGFERD1) && Detector::isReadable(Detector::CII), 'ZUGFeRD 1.0 is recognised but not readable');

// DOCTYPE with an external entity: refused before any element is read.
$xxe = '<?xml version="1.0"?><!DOCTYPE Invoice [<!ENTITY xxe SYSTEM "file:///etc/passwd">]>'
    . '<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"><ID>&xxe;</ID></Invoice>';
check(reasonOf(fn () => $detector->detect($xxe)) === ReaderException::DOCTYPE, 'detector refuses DOCTYPE');

// The loader refuses the same, and never shows the entity's content.
$loader = new XmlLoader();
check(reasonOf(fn () => $loader->load($xxe)) === ReaderException::DOCTYPE, 'loader refuses DOCTYPE with external entity');

check(reasonOf(fn () => $loader->load('<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"><ID>1</ID>')) === ReaderException::MALFORMED, 'loader refuses broken XML as malformed');

check(reasonOf(fn () => $loader->load(str_repeat(' ', XmlLoader::MAX_XML_BYTES + 1))) === ReaderException::TOO_LARGE, 'loader refuses XML above 20 MB');

[$doc, $format] = $loader->load((string)file_get_contents(TESTS_ROOT . '/fixtures/cii/01.01a-INVOICE_uncefact.xml'));
check($doc instanceof \DOMDocument && $format === Detector::CII, 'loader returns DOM and format for a CII fixture');
