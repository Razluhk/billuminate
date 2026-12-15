<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

/**
 * Hostile PDFs. Each file is built here (nothing binary is committed) and
 * must end in a ReaderException or in "no invoice", within a time bound and
 * with a peak of memory that is small compared to the limits:
 *
 *  - time: 2 seconds per file (the slowest case takes a fraction of that;
 *    the bound is generous so that a loaded machine does not make it flaky);
 *  - memory: the peak above what was allocated before the call (the input
 *    itself is already counted there) may be the size of the input once more
 *    plus 32 MiB. The reader never copies the input; decoded streams are
 *    capped at the XML limit (20 MiB) or, for object streams, 16 MiB, so
 *    32 MiB cover one decode. Cases that are meant to use up the whole
 *    decode budget have their own, stated bound.
 *
 * The first block repeats the cases of the review harness (s1, s2, s2n, s3,
 * s7, s8) in their original form; those streams are off the path the reader
 * walks, so they cost nothing. The second block puts the same bytes on the
 * path, where the limits have to hold. The third block is everything else
 * found while writing the reader. A last block feeds the reader mutated
 * copies of the sample files and accepts nothing but a ReaderException or a
 * result: no PHP error of any other kind.
 */

use FilesteadInvoicesTests\PdfTools;
use OCA\FilesteadInvoices\Service\PdfExtractor;
use OCA\FilesteadInvoices\Service\ReaderException;

$hExtractor = new PdfExtractor();
$hMiB = 1024 * 1024;
$hCii = (string)file_get_contents(TESTS_ROOT . '/fixtures/cii/pdf_factur-x-en16931.xml');
$hSpec = '<< /Type /Filespec /F (factur-x.xml) /UF (factur-x.xml) /EF << /F 6 0 R >> >>';

/**
 * Runs the extractor on $pdf and checks outcome, time and memory.
 *
 * @param list<string> $allowed outcomes that pass: "null" (no invoice), "invoice", or a ReaderException reason
 * @param ?int $peakBound bytes of peak memory above the starting point; default input size + 32 MiB
 */
$hostile = static function (string $label, string $pdf, array $allowed, ?int $peakBound = null) use ($hExtractor, $hMiB): void {
    $before = memory_get_usage();
    memory_reset_peak_usage();
    $start = microtime(true);
    try {
        $result = $hExtractor->extractInvoice($pdf);
        $outcome = $result === null ? 'null' : 'invoice';
    } catch (ReaderException $e) {
        $outcome = $e->reason;
    }
    $seconds = microtime(true) - $start;
    $peak = memory_get_peak_usage() - $before;
    $bound = $peakBound ?? strlen($pdf) + 32 * $hMiB;
    $info = sprintf('%s: %s, %.2f s, peak +%.1f MiB, input %.1f MiB', $label, $outcome, $seconds, $peak / $hMiB, strlen($pdf) / $hMiB);
    check(in_array($outcome, $allowed, true), $info . ' (outcome allowed: ' . implode('/', $allowed) . ')');
    check($seconds < 2.0, "{$label}: finishes within 2 s (" . round($seconds, 2) . ' s)');
    check($peak < $bound, sprintf('%s: peak memory +%.1f MiB stays below %.1f MiB', $label, $peak / $hMiB, $bound / $hMiB));
};

/** A classic-table PDF as the review harness builds it; object 1 is the catalog. */
$hTable = static function (array $objects, string $catalogExtra = '/Names << /EmbeddedFiles 99 0 R >>'): string {
    return PdfTools::build([1 => "<< /Type /Catalog {$catalogExtra} >>"] + $objects, 1);
};

// ---------------------------------------------------------------- harness cases, as measured

// s1: an 8 KB PDF whose cross-reference stream inflates to 8 MB.
$hZ = (string)gzcompress(str_repeat("\0", 8 * $hMiB), 9);
$hS1 = "%PDF-1.7\n1 0 obj\n<< /Type /XRef /W [1 1 1] /Size 2 /Root 2 0 R /Filter /FlateDecode /Length " . strlen($hZ)
    . " >>\nstream\n{$hZ}\nendstream\nendobj\n2 0 obj << /Type /Catalog /Names << /EmbeddedFiles 3 0 R >> >> endobj\nstartxref\n9\n%%EOF\n";
unset($hZ);
check(strlen($hS1) < 16 * 1024, 's1: the PDF is small (' . round(strlen($hS1) / 1024, 1) . ' KB)');
$hostile('s1 xref stream inflating to 8 MB', $hS1, ['malformed']);

// s2: an object stream with one array of 80000 numbers, not on the path.
$hInner = '5 0 [' . str_repeat(' 1', 80000) . ' ]';
$hZ = (string)gzcompress($hInner, 9);
$hostile('s2 object stream, array of 80000 numbers (off path)', $hTable([4 => "<< /Type /ObjStm /N 1 /First 4 /Filter /FlateDecode /Length " . strlen($hZ) . " >>\nstream\n{$hZ}\nendstream"]), ['null']);

// s2n: an object stream with 4000 nested arrays, not on the path.
$hZ = (string)gzcompress('5 0 ' . str_repeat('[', 4000) . str_repeat(']', 4000), 9);
$hostile('s2n object stream, 4000 nested arrays (off path)', $hTable([4 => "<< /Type /ObjStm /N 1 /First 4 /Filter /FlateDecode /Length " . strlen($hZ) . " >>\nstream\n{$hZ}\nendstream"]), ['null']);

// s3: 20000 stream objects without endstream.
$hObjs = [];
for ($i = 2; $i < 20002; $i++) {
    $hObjs[$i] = '<</Length 0>>stream';
}
$hostile('s3 20000 streams without endstream (off path)', $hTable($hObjs), ['null']);
unset($hObjs);

// s7: a 4 MB /Type /Metadata stream of <a/> elements.
$hMeta = '<x:xmpmeta xmlns:x="adobe:ns:meta/">' . str_repeat('<a/>', intdiv(4 * $hMiB, 4)) . '</x:xmpmeta>';
$hostile('s7 4 MB XMP metadata stream (off path)', $hTable([4 => '<< /Type /Metadata /Subtype /XML /Length ' . strlen($hMeta) . " >>\nstream\n{$hMeta}\nendstream"]), ['null']);
unset($hMeta);

// s8: a 40 MB ASCII85 stream of "z", not on the path.
$hData = str_repeat('z', 40 * $hMiB) . '~>';
$hostile('s8 40 MB ASCII85 of z (off path)', $hTable([4 => '<< /Filter /ASCII85Decode /Length ' . strlen($hData) . " >>\nstream\n{$hData}\nendstream"]), ['null']);

// ---------------------------------------------------------------- the same bytes on the path

// s2: the catalog itself sits in an object stream and holds an array of numbers.
foreach ([80000 => ['null'], 5_000_000 => ['too_large']] as $n => $allowed) {
    $hCatalog = '<< /Type /Catalog /Junk [' . str_repeat(' 1', $n) . ' ] >>';
    $hostile("s2 catalog in an object stream holds an array of {$n} numbers", PdfTools::xrefStream([], 1, [1 => $hCatalog], 4), $allowed);
}

// s2n: the catalog nests arrays 4000 deep, plain and in an object stream; and dictionaries.
foreach (['[' => ']', '<</A ' => '>>'] as $open => $close) {
    $hDeep = '<< /Type /Catalog /X ' . str_repeat($open, 4000) . str_repeat($close, 4000) . ' >>';
    $hostile('s2n catalog nested 4000 deep (' . trim($open) . ') in an object stream', PdfTools::xrefStream([], 1, [1 => $hDeep], 4), ['too_large']);
    $hostile('s2n catalog nested 4000 deep (' . trim($open) . ') as a plain object', PdfTools::build([1 => $hDeep], 1), ['too_large']);
}
// Deeply nested dictionaries inside the name tree, on the path to the file specifications.
$hDeep = str_repeat('<</A ', 4000) . str_repeat('>>', 4000);
$hostile('nested dictionaries in the name tree', $hTable([99 => "<< /Names [(a) << /X {$hDeep} >>] >>"]), ['too_large']);

// s3 on the path: a thousand file specifications whose streams have no endstream. Listing
// them costs nothing; asking for their content stops after the rationed searches.
$hObjs = [];
$hPairs = '';
for ($i = 0; $i < 1000; $i++) {
    $hObjs[100 + $i] = '<< /F (f' . $i . '.xml) /EF << /F ' . (1100 + $i) . ' 0 R >> >>';
    $hObjs[1100 + $i] = '<</Length 0>>' . "\nstream\n" . str_repeat('x', 1000);
    $hPairs .= '(f' . $i . '.xml) ' . (100 + $i) . ' 0 R ';
}
// One real endstream at the very end, so that every search finds it (after scanning the file).
$hPdf = $hTable($hObjs + [99 => "<< /Names [{$hPairs}] >>", 5000 => "<< /Length 0 >>\nstream\n\nendstream"]);
$hostile('s3 on the path: listing 1000 files without endstream', $hPdf, ['null']);
$hList = $hExtractor->listEmbedded($hPdf);
check(count($hList) === 1000, 's3 on the path: all 1000 are listed');
$hReason = 'none';
$hStart = microtime(true);
try {
    foreach ($hList as $hFile) {
        $hFile['content']();
    }
} catch (ReaderException $e) {
    $hReason = $e->reason;
}
check($hReason === 'too_large' && microtime(true) - $hStart < 2.0, 's3 on the path: reading their content is cut off by the endstream search limit (' . $hReason . ')');
unset($hObjs, $hList, $hPdf);

// s8 on the path: the attachment is 40 MB of ASCII85 "z" (160 MB decoded). The input is refused before it is decoded.
$hData = str_repeat('z', 40 * $hMiB) . '~>';
$hostile('s8 on the path: attachment of 40 MB ASCII85 z', PdfTools::onePage(PdfTools::NAMES_ONE_FILE, [
    6 => '<< /Filter /ASCII85Decode /Length ' . strlen($hData) . " >>\nstream\n{$hData}\nendstream",
    7 => $hSpec,
]), ['too_large']);
unset($hData);
// The same size as ASCIIHex and RunLength.
$hData = str_repeat('00', 20 * $hMiB) . '>';
$hostile('attachment of 40 MB ASCIIHex', PdfTools::onePage(PdfTools::NAMES_ONE_FILE, [
    6 => '<< /Filter /ASCIIHexDecode /Length ' . strlen($hData) . " >>\nstream\n{$hData}\nendstream",
    7 => $hSpec,
]), ['too_large']);
$hData = str_repeat("\x81\x00", 20 * $hMiB);
$hostile('attachment of 40 MB RunLength (each pair repeats a byte 128 times)', PdfTools::onePage(PdfTools::NAMES_ONE_FILE, [
    6 => PdfTools::stream($hData, 'RunLengthDecode'),
    7 => $hSpec,
]), ['too_large']);
unset($hData);

// A Flate bomb in front of an ASCIIHex stage: chained filters share the budget.
$hBomb = (string)gzcompress(str_repeat("\0", 30 * $hMiB), 9);
$hostile('Flate bomb of 30 MB on an attachment', PdfTools::onePage(PdfTools::NAMES_ONE_FILE, [6 => PdfTools::stream($hBomb, 'FlateDecode'), 7 => $hSpec]), ['too_large'], 32 * $hMiB);
unset($hBomb);

// Decode budget: the name tree is spread over six object streams of 15 MB decoded each (a few KB
// compressed). The sixth would take the total past the 64 MB budget. Memory: the streams are kept,
// so the peak may reach the budget plus 32 MiB.
$hMore = [];
$hKids = '';
$hInFile = [];
for ($i = 0; $i < 6; $i++) {
    // Object 20+i is a name tree node inside object stream 30+i; object 40+i is padding that is never parsed.
    $hMore[30 + $i] = [20 + $i => '<< /Names [] >>', 40 + $i => str_repeat(' ', 15 * $hMiB - 64)];
    $hKids .= (20 + $i) . ' 0 R ';
}
$hostile(
    'six object streams of 15 MB each on the path',
    PdfTools::xrefStream([], 1, [1 => "<< /Type /Catalog /Names << /EmbeddedFiles << /Kids [{$hKids}] >> >> >>"], 4, ['more' => $hMore]),
    ['too_large'],
    PdfExtractor::DECODE_BUDGET_BYTES + 32 * $hMiB,
);
unset($hMore);

// Token budget: twenty file specifications of 90000 tokens each (below the per-object cap,
// above the per-document one).
$hObjs = [];
$hPairs = '';
for ($i = 0; $i < 20; $i++) {
    $hObjs[100 + $i] = '<< /Junk [' . str_repeat(' 1', 90000) . '] >>';
    $hPairs .= '(f' . $i . ') ' . (100 + $i) . ' 0 R ';
}
$hostile('twenty objects of 90000 tokens exhaust the token budget', $hTable($hObjs + [99 => "<< /Names [{$hPairs}] >>"]), ['too_large']);

// ---------------------------------------------------------------- everything else

// Cyclic /Prev: a section that points at itself, and two that point at each other.
$hBase = PdfTools::onePage();
$hOffset = (int)substr($hBase, (int)strrpos($hBase, 'startxref') + 10);
$hostile('/Prev points at its own section', str_replace('/Root 1 0 R ', "/Root 1 0 R /Prev {$hOffset} ", $hBase), ['malformed']);
$hBase2 = str_replace('/Root 1 0 R ', '/Root 1 0 R /Prev 0000000000 ', $hBase);
$hUpdated = PdfTools::update($hBase2, [4 => '<< /Length 0 >>' . "\nstream\n\nendstream"], 1, 6);
$hSecond = (int)substr($hUpdated, (int)strrpos($hUpdated, 'startxref') + 10);
$hostile('two sections whose /Prev point at each other', str_replace('/Prev 0000000000', sprintf('/Prev %010d', $hSecond), $hUpdated), ['malformed']);
// A /Prev chain of 200 updates: longer than the limit of 128 sections.
$hChain = $hBase;
for ($i = 0; $i < 200; $i++) {
    $hChain = PdfTools::update($hChain, [100 => '<< /N ' . $i . ' >>'], 1, 101);
}
$hostile('a chain of 200 incremental updates', $hChain, ['too_large']);

// Cyclic /Extends on an object stream (not followed), cyclic /Length references.
$hostile(
    'object stream that /Extends itself',
    PdfTools::xrefStream([2 => '<< /Type /Pages /Kids [] /Count 0 >>'], 1, [1 => '<< /Type /Catalog /Pages 2 0 R >>'], 4, ['extends' => 4]),
    ['null'],
);
$hostile(
    'object streams that /Extends each other',
    PdfTools::xrefStream([], 1, [1 => '<< /Type /Catalog >>'], 4, ['extends' => 5, 'more' => [5 => [9 => '<< >>']]]),
    ['null'],
);
$hostile(
    'stream whose /Length is itself',
    PdfTools::onePage(PdfTools::NAMES_ONE_FILE, [6 => "<< /Type /EmbeddedFile /Length 8 0 R >>\nstream\n{$hCii}\nendstream", 7 => $hSpec, 8 => '8 0 R']),
    ['invoice'],
);

// The largest legal cross-reference data: 262144 entries, as a stream (PNG Up predictor,
// 2 MB of rows) and as a classic table (5 MB). All entries are free, so the catalog is
// missing at the end; what counts is the time the decoding takes.
$hRows = str_repeat("\x02\0\0\0\0\0\0\0", 262144);
$hZ = (string)gzcompress($hRows, 9);
$hostile('largest legal xref stream (262144 rows, PNG Up)', "%PDF-1.7\n1 0 obj\n<< /Type /XRef /W [1 4 2] /Size 262144 /Root 2 0 R /Filter /FlateDecode /DecodeParms << /Predictor 12 /Columns 7 >> /Length " . strlen($hZ) . " >>\nstream\n{$hZ}\nendstream\nendobj\nstartxref\n9\n%%EOF\n", ['malformed']);
unset($hRows, $hZ);
$hostile('largest legal classic xref table (262144 entries)', "%PDF-1.7\nxref\n0 262144\n" . str_repeat("0000000000 65535 f \n", 262144) . "trailer\n<< /Size 262144 /Root 1 0 R >>\nstartxref\n9\n%%EOF\n", ['malformed']);

// Huge /Size and entry counts.
$hostile('xref stream with /Size 4000000000', "%PDF-1.7\n1 0 obj\n<< /Type /XRef /W [1 1 1] /Size 4000000000 /Root 2 0 R /Length 0 >>\nstream\n\nendstream\nendobj\nstartxref\n9\n%%EOF\n", ['too_large']);
$hostile('xref stream with /Index [0 3000000000]', "%PDF-1.7\n1 0 obj\n<< /Type /XRef /W [1 1 1] /Size 4 /Index [0 3000000000] /Root 2 0 R /Length 0 >>\nstream\n\nendstream\nendobj\nstartxref\n9\n%%EOF\n", ['too_large']);
$hostile('xref stream with /Index [-5 2]', "%PDF-1.7\n1 0 obj\n<< /Type /XRef /W [1 1 1] /Size 4 /Index [-5 2] /Root 2 0 R /Length 0 >>\nstream\n\nendstream\nendobj\nstartxref\n9\n%%EOF\n", ['malformed']);
$hostile('classic table claiming 4000000000 entries', "%PDF-1.7\nxref\n0 4000000000\n0000000000 65535 f \ntrailer\n<< /Size 4000000000 /Root 1 0 R >>\nstartxref\n9\n%%EOF\n", ['too_large']);
$hostile('classic table whose subsections add up past the limit', "%PDF-1.7\nxref\n0 200000\n0000000000 65535 f \ntrailer\n<< >>\nstartxref\n9\n%%EOF\n", ['malformed', 'too_large']);
$hEntries = "%PDF-1.7\nxref\n0 262145\n" . str_repeat("0000000000 65535 f \n", 262145) . "trailer\n<< /Size 262145 /Root 1 0 R >>\nstartxref\n9\n%%EOF\n";
$hostile('classic table with one entry more than the limit', $hEntries, ['too_large']);
unset($hEntries);
// Declared /Size 100 but table of 3 entries: harmless, the object is simply not there.
$hostile('trailer /Size larger than the table', str_replace('/Size 6', '/Size 4000000000', PdfTools::onePage()), ['null']);

// Absurd /W.
foreach (['[1000000 1 1]', '[0 0 0]', '[-1 4 2]', '[9 9 9]', '[1 1]', '[1.5 1 1]', '/Name', '[8 8 8]'] as $hW) {
    $hostile("xref stream with /W {$hW}", "%PDF-1.7\n1 0 obj\n<< /Type /XRef /W {$hW} /Size 2 /Root 2 0 R /Length 6 >>\nstream\n\x00\x00\x00\x00\x00\x00\nendstream\nendobj\nstartxref\n9\n%%EOF\n", ['malformed', 'null']);
}
// Predictor parameters chosen to make the work large.
foreach (['/Predictor 12 /Columns 1000000000', '/Predictor 12 /Columns 0', '/Predictor 12 /Columns 7 /Colors 1000000 /BitsPerComponent 8', '/Predictor 99', '/Predictor 12 /Columns 7 /BitsPerComponent 3', '/Predictor 2 /Columns 7 /BitsPerComponent 16'] as $hParms) {
    $hZ = (string)gzcompress(str_repeat("\0", 70), 9);
    $hostile("xref stream with /DecodeParms << {$hParms} >>", "%PDF-1.7\n1 0 obj\n<< /Type /XRef /W [1 4 2] /Size 10 /Root 2 0 R /Filter /FlateDecode /DecodeParms << {$hParms} >> /Length " . strlen($hZ) . " >>\nstream\n{$hZ}\nendstream\nendobj\nstartxref\n9\n%%EOF\n", ['malformed', 'too_large']);
}

// Object streams: a million objects claimed, a header that lies, an offset past the data.
$hCat = [1 => '<< /Type /Catalog >>'];
$hostile('object stream claiming 1000000 objects', PdfTools::xrefStream([], 1, $hCat, 4, ['objstmN' => 1000000]), ['too_large']);
$hostile('object stream claiming 65536 objects with a header for one', PdfTools::xrefStream([], 1, $hCat, 4, ['objstmN' => 65536]), ['malformed']);
$hostile('object stream claiming 65537 objects', PdfTools::xrefStream([], 1, $hCat, 4, ['objstmN' => 65537]), ['too_large']);
$hostile('object stream with a negative /N', PdfTools::xrefStream([], 1, $hCat, 4, ['objstmN' => -3]), ['malformed']);
$hostile('object stream with /First past its data', PdfTools::xrefStream([], 1, $hCat, 4, ['objstmFirst' => 4000000]), ['malformed']);
$hostile('object stream with /First before the end of its header', PdfTools::xrefStream([], 1, $hCat, 4, ['objstmFirst' => 1]), ['malformed']);
$hostile('object stream without /N', PdfTools::xrefStream([], 1, $hCat, 4, ['objstmN' => null]), ['malformed']);
$hostile('object stream without /First', PdfTools::xrefStream([], 1, $hCat, 4, ['objstmFirst' => null]), ['malformed']);
// A name tree that lists an object stream as the place of an object inside a compressed object (container chain).
$hxref = PdfTools::xrefStream([2 => '<< >>'], 1, [1 => '<< /Type /Catalog /Names << /EmbeddedFiles << /Names [(a) 7 0 R] >> >> >>', 7 => '<< /EF << /F 8 0 R >> >>'], 4);
$hostile('file specification whose stream is an object inside an object stream', $hxref, ['null']);

// Name trees: cycles, fan-out and depth.
$hostile('name tree: two nodes that are each other\'s kid', $hTable([99 => '<< /Kids [98 0 R] >>', 98 => '<< /Kids [99 0 R] >>']), ['null']);
$hostile('name tree: node with 40000 kids that all point at itself', $hTable([99 => '<< /Kids [' . str_repeat('99 0 R ', 40000) . '] >>']), ['null']);
$hostile('name tree: node with 200000 kids (more tokens than one object may have)', $hTable([99 => '<< /Kids [' . str_repeat('99 0 R ', 200000) . '] >>']), ['too_large']);
$hObjs = [];
for ($i = 0; $i < 5000; $i++) {
    $hObjs[99 + $i] = '<< /Kids [' . (100 + $i) . ' 0 R] >>';
}
$hostile('name tree: chain of 5000 nested nodes', $hTable($hObjs), ['null']);
$hObjs = [];
$hKids = '';
for ($i = 0; $i < 5000; $i++) {
    $hObjs[100 + $i] = '<< /Names [] >>';
    $hKids .= (100 + $i) . ' 0 R ';
}
$hostile('name tree: 5000 empty leaves', $hTable($hObjs + [99 => "<< /Kids [{$hKids}] >>"]), ['null']);
$hPairs = '';
for ($i = 0; $i < 5000; $i++) {
    $hPairs .= "(n{$i}) 7 0 R ";
}
$hostile('name tree: 5000 entries (only 1000 are read)', $hTable([99 => "<< /Names [{$hPairs}] >>", 7 => '<< /F (x.xml) >>']), ['null']);

// Long tokens and padding. $hBig wraps an object-1 body into a file with a correct cross-reference table.
$hBig = static function (string $body): string {
    $head = "%PDF-1.7\n1 0 obj\n" . $body . "\nendobj\n";
    return $head . "xref\n0 2\n0000000000 65535 f \n0000000009 00000 n \ntrailer\n<< /Size 2 /Root 1 0 R >>\nstartxref\n" . strlen($head) . "\n%%EOF\n";
};
$hostile('a 50 MB string of "(" in the catalog', $hBig('<< /A ' . str_repeat('(', 49 * $hMiB)), ['too_large']);
$hostile('a 50 MB file of "(" after the header', '%PDF-1.7' . str_repeat('(', 50 * $hMiB - 10), ['malformed']);
foreach (['[' => 'array', '<<' => 'dictionary', '/' => 'name', '<' => 'hex string'] as $hChar => $hWhat) {
    $hostile("20 MB of {$hWhat} openers in the catalog", $hBig('<< /A ' . str_repeat($hChar, 20 * $hMiB)), ['too_large', 'malformed']);
}
$hostile('catalog followed by 40 MB of white space', $hBig('<< /Type /Catalog >>' . str_repeat(' ', 40 * $hMiB)), ['null']);
$hostile('catalog with 40 MB of comment inside', $hBig('<< /Type /Catalog %' . str_repeat('c', 40 * $hMiB) . "\n>>"), ['null']);
$hostile('catalog with 40 MB of line continuations in a string', $hBig('<< /A (' . str_repeat("\\\n", 20 * $hMiB) . ') >>'), ['too_large']);
$hostile('a name of 2 MB', $hTable([99 => '<< /' . str_repeat('N', 2 * $hMiB) . ' 1 >>']), ['too_large']);
$hostile('a number of 2 MB of digits', $hTable([99 => '<< /A ' . str_repeat('9', 2 * $hMiB) . ' >>']), ['malformed']);
$hostile('a hex string of 2 MB', $hTable([99 => '<< /Names [<' . str_repeat('A', 2 * $hMiB) . '> 1 0 R] >>']), ['too_large']);

// The header, the tail, and nothing to read.
$hostile('empty input', '', ['malformed']);
$hostile('header only', '%PDF-1.7', ['malformed']);
$hostile('startxref without a number', "%PDF-1.7\nstartxref\n%%EOF", ['malformed']);
$hostile('startxref with a number past the file', "%PDF-1.7\nstartxref\n999999999\n%%EOF", ['malformed']);
$hostile('startxref with a 40-digit number', "%PDF-1.7\nstartxref\n" . str_repeat('9', 40) . "\n%%EOF", ['malformed']);
$hostile('50 MB of zero bytes after the header', '%PDF-1.7' . str_repeat("\0", 50 * $hMiB - 10), ['malformed']);

// Mutated copies of the sample files and of hand-built ones: a ReaderException or a result, never any other error.
mt_srand(20261113);
$hSources = [];
foreach (['factur-x-en16931', 'factur-x-en16931-objstm', 'factur-x-en16931-update', 'zugferd1'] as $hName) {
    $hSources[$hName] = (string)file_get_contents(TESTS_ROOT . "/fixtures/pdf/{$hName}.pdf");
}
$hSources['hand-built xref stream'] = PdfTools::xrefStream(
    [2 => '<< /Type /Pages /Kids [] /Count 0 >>', 6 => PdfTools::embeddedFile($hCii, true)],
    1,
    [1 => '<< /Type /Catalog /Pages 2 0 R ' . PdfTools::NAMES_ONE_FILE . '>>', 7 => $hSpec],
    8,
);
$hSources['hand-built hybrid'] = PdfTools::hybrid(
    [2 => '<< /Type /Pages /Kids [] /Count 0 >>', 6 => PdfTools::embeddedFile($hCii, true)],
    1,
    [1 => '<< /Type /Catalog /Pages 2 0 R ' . PdfTools::NAMES_ONE_FILE . '>>', 7 => $hSpec],
    8,
);
$hSources['hand-built classic'] = PdfTools::onePage(PdfTools::NAMES_ONE_FILE, PdfTools::attachmentObjects($hCii, true));
$hFuzzRuns = 0;
$hOutcomes = [];
$hFuzzOther = [];
$hFuzzSlow = 0.0;
foreach ($hSources as $hName => $hOriginal) {
    for ($i = 0; $i < 120; $i++) {
        $hMutant = $hOriginal;
        $hLen = strlen($hMutant);
        switch ($i % 5) {
            case 0: // flip a few bytes
                for ($k = 0, $n = mt_rand(1, 8); $k < $n; $k++) {
                    $hMutant[mt_rand(0, $hLen - 1)] = chr(mt_rand(0, 255));
                }
                break;
            case 1: // truncate
                $hMutant = substr($hMutant, 0, mt_rand(0, $hLen));
                break;
            case 2: // cut out a piece
                $hFrom = mt_rand(0, $hLen - 1);
                $hMutant = substr($hMutant, 0, $hFrom) . substr($hMutant, $hFrom + mt_rand(1, 200));
                break;
            case 3: // insert garbage
                $hFrom = mt_rand(0, $hLen - 1);
                $hMutant = substr($hMutant, 0, $hFrom) . implode('', array_map(static fn (int $b): string => chr($b), array_map(static fn (): int => mt_rand(0, 255), range(1, mt_rand(1, 64))))) . substr($hMutant, $hFrom);
                break;
            default: // damage digits and delimiters, the bytes the syntax hangs on
                for ($k = 0, $n = mt_rand(1, 6); $k < $n; $k++) {
                    $hAt = mt_rand(0, $hLen - 1);
                    $hMutant[$hAt] = ['0', '9', ' ', '/', '<', '>', '[', ']', '(', ')', '-'][mt_rand(0, 10)];
                }
        }
        $hStart = microtime(true);
        try {
            $hResult = $hExtractor->extractInvoice($hMutant);
            $hOutcomes[$hResult === null ? 'null' : 'invoice'] = ($hOutcomes[$hResult === null ? 'null' : 'invoice'] ?? 0) + 1;
        } catch (ReaderException $e) {
            // the expected way to refuse
            $hOutcomes[$e->reason] = ($hOutcomes[$e->reason] ?? 0) + 1;
        } catch (\Throwable $e) {
            $hFuzzOther[] = $hName . '#' . $i . ': ' . get_class($e) . ': ' . $e->getMessage();
        }
        $hFuzzSlow = max($hFuzzSlow, microtime(true) - $hStart);
        $hFuzzRuns++;
    }
}
ksort($hOutcomes);
check($hFuzzOther === [], "{$hFuzzRuns} mutated PDFs end in a ReaderException or a result, nothing else (" . json_encode($hOutcomes) . ')' . ($hFuzzOther === [] ? '' : ': ' . implode(' | ', array_slice($hFuzzOther, 0, 5))));
check($hFuzzSlow < 2.0, sprintf('slowest mutated PDF takes %.3f s', $hFuzzSlow));
