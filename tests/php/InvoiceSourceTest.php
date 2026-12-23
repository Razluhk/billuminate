<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

use OCA\Zirpi\Service\Detector;
use OCA\Zirpi\Service\InvoiceSource;
use OCA\Zirpi\Service\ReaderException;
use ZirpiTests\ChunkedStream;
use ZirpiTests\PdfTools;

$source = new InvoiceSource();

$stream = static function (string $bytes) {
    $h = fopen('php://memory', 'w+b');
    fwrite($h, $bytes);
    rewind($h);
    return $h;
};
$probe = static fn (string $mime, string $bytes): string => $source->probe($mime, $stream($bytes), strlen($bytes));

// Candidates and limits.
check(InvoiceSource::isCandidate('application/xml') && InvoiceSource::isCandidate('text/xml') && InvoiceSource::isCandidate('application/pdf'), 'XML and PDF are candidates');
check(!InvoiceSource::isCandidate('text/html'), 'HTML is not a candidate');

// Probe: XML by its head.
check($probe('application/xml', (string)file_get_contents(TESTS_ROOT . '/fixtures/ubl/01.01a-INVOICE_ubl.xml')) === Detector::UBL_INVOICE, 'probe: UBL invoice');
check($probe('text/xml', (string)file_get_contents(TESTS_ROOT . '/fixtures/cii/01.01a-INVOICE_uncefact.xml')) === Detector::CII, 'probe: CII');
check($probe('application/xml', '<?xml version="1.0"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"/>') === Detector::NONE, 'probe: sitemap is none');
check($probe('application/xml', '<!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><x>&e;</x>') === Detector::NONE, 'probe: DOCTYPE is none, not an error');

// Probe: PDFs.
foreach (['factur-x-en16931', 'factur-x-xrechnung', 'factur-x-creditnote', 'factur-x-en16931-objstm', 'factur-x-en16931-update', 'MustangBeispiel20221026'] as $name) {
    check($probe('application/pdf', (string)file_get_contents(TESTS_ROOT . "/fixtures/pdf/{$name}.pdf")) === Detector::CII, "probe: {$name}.pdf is CII");
}
check($probe('application/pdf', (string)file_get_contents(TESTS_ROOT . '/fixtures/pdf/zugferd1.pdf')) === Detector::ZUGFERD1, 'probe: zugferd1.pdf is the old format');
check($probe('application/pdf', PdfTools::onePage()) === Detector::NONE, 'probe: plain PDF is none');
check($source->probe('application/pdf', $stream('%PDF-1.7'), 60 * 1024 * 1024) === Detector::NONE, 'probe: PDF above the limit is none without reading');

// The PDF is read in chunks of 1 MB; one that is larger than a chunk, with the
// cross-reference data after more than 1 MB of other objects, is still read in
// full and found. (There is no marker scan any more, see InvoiceSource::probe.)
$cii = (string)file_get_contents(TESTS_ROOT . '/fixtures/cii/pdf_factur-x-en16931.xml');
$padding = str_repeat('a', 1024 * 1024 + 5);
$large = PdfTools::onePage(PdfTools::NAMES_ONE_FILE, PdfTools::attachmentObjects($cii) + [
    8 => '<< /Length ' . strlen($padding) . " >>\nstream\n{$padding}\nendstream",
]);
check(strlen($large) > 1024 * 1024, 'test PDF is larger than one read chunk');
check($probe('application/pdf', $large) === Detector::CII, 'probe: PDF larger than one chunk is read in full and found');

// A PDF whose first kilobyte has no header is dropped after the first chunk,
// not read to its end.
$notPdf = $stream(str_repeat('x', 5 * 1024 * 1024));
check($source->probe('application/pdf', $notPdf, 5 * 1024 * 1024) === Detector::NONE, 'probe: content without a PDF header is none');
check(ftell($notPdf) <= 1024 * 1024, 'probe: content without a PDF header is not read beyond the first chunk (read ' . ftell($notPdf) . ' bytes)');

// A PDF with none of the strings the former byte scan looked for in clear text
// (no /Type /EmbeddedFile on the stream, name tree and file specification in a
// compressed object stream): the scan would have skipped it, the reader finds it.
$compressedTree = PdfTools::xrefStream(
    [2 => '<< /Type /Pages /Kids [] /Count 0 >>', 6 => PdfTools::stream((string)gzcompress($cii), 'FlateDecode')],
    1,
    [1 => '<< /Type /Catalog /Pages 2 0 R /Names << /EmbeddedFiles << /Names [(f) 7 0 R] >> >> >>', 7 => '<< /F (factur-x.xml) /EF << /F 6 0 R >> >>'],
    8,
);
$hasOldMarker = false;
foreach (['embeddedfile', 'factur-x', 'zugferd', 'xrechnung'] as $marker) {
    $hasOldMarker = $hasOldMarker || stripos($compressedTree, $marker) !== false;
}
check(!$hasOldMarker, 'test PDF carries none of the former marker strings in clear text');
check($probe('application/pdf', $compressedTree) === Detector::CII, 'probe: invoice without any marker string in clear text is found');

// Nextcloud's storage wrappers hand out 8 KB per read. The head must still
// be read in full: an invoice whose root element sits after a 20 KB prolog.
$prolog = '<?xml version="1.0" encoding="UTF-8"?><!--' . str_repeat('x', 20 * 1024) . '-->';
$ubl = (string)file_get_contents(TESTS_ROOT . '/fixtures/ubl/01.01a-INVOICE_ubl.xml');
$late = $prolog . substr($ubl, strpos($ubl, '?>') + 2);
check(strlen((string)fread(ChunkedStream::open($late), Detector::HEAD_BYTES)) === 8192, 'test stream reproduces the 8 KB reads of storage wrappers');
check($source->probe('application/xml', ChunkedStream::open($late), strlen($late)) === Detector::UBL_INVOICE, 'probe: root after a 20 KB prolog found through 8 KB reads');

// External review 2026-12-23: behind a comment longer than the head the root
// element was never reached, and "none" was kept for a week.
$later = '<?xml version="1.0" encoding="UTF-8"?><!--' . str_repeat('x', Detector::HEAD_BYTES) . '-->' . substr($ubl, strpos($ubl, '?>') + 2);
check($source->probe('application/xml', ChunkedStream::open($later), strlen($later)) === Detector::UBL_INVOICE, 'probe: root behind a comment longer than the head is found');
$cut = false;
try {
    $source->probe('application/xml', $stream(substr($later, 0, Detector::HEAD_BYTES + 100)), strlen($later));
} catch (\RuntimeException) {
    $cut = true;
}
check($cut, 'probe: a storage that fails while the rest is read throws as well');
foreach (['another root' => '<a>' . str_repeat('x', 200 * 1024) . '</a>', 'no XML' => str_repeat('x', 200 * 1024)] as $what => $other) {
    $otherStream = $stream($other);
    check($source->probe('application/xml', $otherStream, strlen($other)) === Detector::NONE && ftell($otherStream) <= Detector::HEAD_BYTES, "probe: {$what}: the rest is not read");
}
$embedded = (string)preg_replace('~\?>~', '?><!--' . str_repeat('x', Detector::HEAD_BYTES) . '-->', $cii, 1);
check($probe('application/pdf', PdfTools::onePage(PdfTools::NAMES_ONE_FILE, PdfTools::attachmentObjects($embedded))) === Detector::CII, 'probe: the same for the invoice inside a PDF');

$pdf = (string)file_get_contents(TESTS_ROOT . '/fixtures/pdf/factur-x-en16931.pdf');
check($source->probe('application/pdf', ChunkedStream::open($pdf), strlen($pdf)) === Detector::CII, 'probe: PDF read in full through 8 KB reads');

// A storage that delivers less than the file size is an error, not "none":
// the controller must not cache it as the file's answer.
$thrown = false;
try {
    $source->probe('application/pdf', $stream(substr($pdf, 0, 1000)), strlen($pdf));
} catch (\RuntimeException) {
    $thrown = true;
}
check($thrown, 'probe: short delivery from the storage throws instead of answering none');

// Load.
$loaded = $source->load('application/pdf', (string)file_get_contents(TESTS_ROOT . '/fixtures/pdf/factur-x-en16931.pdf'));
check($loaded['embedded'] === 'factur-x.xml' && $loaded['model']->format === Detector::CII, 'load: PDF gives the model and the attachment name');
$loaded = $source->load('application/xml', (string)file_get_contents(TESTS_ROOT . '/fixtures/ubl/01.01a-INVOICE_ubl.xml'));
check($loaded['embedded'] === null && $loaded['model']->value('BT-1') === '123456XX', 'load: XML gives the model');

check(reasonOf(fn () => $source->load('application/pdf', PdfTools::onePage())) === ReaderException::NOT_INVOICE, 'load: plain PDF is not an invoice');
check(reasonOf(fn () => $source->load('application/pdf', (string)file_get_contents(TESTS_ROOT . '/fixtures/pdf/zugferd1.pdf'))) === ReaderException::OLD_FORMAT, 'load: ZUGFeRD 1.0 PDF is the old format');
check(reasonOf(fn () => $source->load('application/xml', str_repeat(' ', 20 * 1024 * 1024 + 1))) === ReaderException::TOO_LARGE, 'load: XML above 20 MB is too large');
