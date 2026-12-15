<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace FilesteadInvoicesTests;

/**
 * Builds small PDFs for the cases the real fixtures do not cover: no
 * attachments, an attachment outside the name tree, cross-reference streams
 * in all their variants, and the hostile files of PdfHostileTest. Nothing
 * here is a stand-in for the reader: the files are real PDF syntax that the
 * reader has to cope with.
 */
final class PdfTools {
    /** Catalog entries that point the name tree at a single attachment, object 7. */
    public const NAMES_ONE_FILE = '/Names << /EmbeddedFiles << /Names [(factur-x.xml) 7 0 R] >> >> ';

    /**
     * @param array<int, string> $objects object number => body between "obj" and "endobj"
     * @param string $trailerExtra further trailer entries, for example "/Encrypt 9 0 R "
     */
    public static function build(array $objects, int $root, string $trailerExtra = ''): string {
        $pdf = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        ksort($objects);
        foreach ($objects as $num => $body) {
            $offsets[$num] = strlen($pdf);
            $pdf .= "{$num} 0 obj\n{$body}\nendobj\n";
        }
        $size = max(array_keys($objects)) + 1;
        $xref = strlen($pdf);
        $pdf .= "xref\n0 {$size}\n0000000000 65535 f \n";
        for ($i = 1; $i < $size; $i++) {
            $pdf .= isset($offsets[$i])
                ? sprintf("%010d 00000 n \n", $offsets[$i])
                : "0000000000 65535 f \n";
        }
        $pdf .= "trailer\n<< /Size {$size} /Root {$root} 0 R {$trailerExtra}>>\nstartxref\n{$xref}\n%%EOF\n";
        return $pdf;
    }

    /** A one-page PDF; $extraCatalog is spliced into the catalog dictionary. */
    public static function onePage(string $extraCatalog = '', array $extraObjects = []): string {
        return self::build(self::pageObjects($extraCatalog) + $extraObjects, 1);
    }

    /**
     * The five objects of a one-page document (catalog 1, pages 2, page 3,
     * content 4, font 5).
     *
     * @return array<int, string>
     */
    public static function pageObjects(string $extraCatalog = ''): array {
        $content = "BT /F1 12 Tf 72 720 Td (Hallo) Tj ET";
        return [
            1 => "<< /Type /Catalog /Pages 2 0 R {$extraCatalog}>>",
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            4 => '<< /Length ' . strlen($content) . " >>\nstream\n{$content}\nendstream",
            5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
    }

    /**
     * Object 6 (the embedded file stream) and 7 (its file specification) for
     * a catalog with NAMES_ONE_FILE.
     *
     * @return array<int, string>
     */
    public static function attachmentObjects(string $data, bool $flate = false, string $name = 'factur-x.xml'): array {
        return [
            6 => self::embeddedFile($data, $flate),
            7 => "<< /Type /Filespec /F ({$name}) /UF ({$name}) /EF << /F 6 0 R >> >>",
        ];
    }

    /** Body of an embedded file stream object holding $data, optionally Flate-compressed. */
    public static function embeddedFile(string $data, bool $flate = false): string {
        $payload = $flate ? (string)gzcompress($data) : $data;
        return '<< /Type /EmbeddedFile /Subtype /text#2Fxml /Length ' . strlen($payload)
            . ($flate ? ' /Filter /FlateDecode' : '')
            . ' /Params << /Size ' . strlen($data) . " >> >>\nstream\n{$payload}\nendstream";
    }

    /** Body of a plain stream object whose bytes are already encoded with $filter. */
    public static function stream(string $encoded, string $filter): string {
        return '<< /Length ' . strlen($encoded) . " /Filter /{$filter} >>\nstream\n{$encoded}\nendstream";
    }

    /**
     * A PDF with a cross-reference stream (PDF 1.5), optionally with some of
     * its objects in an object stream.
     *
     * Options: flate (bool, default true), predictor (0, 2 for TIFF or 12 for
     * PNG Up, default 12), widths (array of 3 ints, default [1, 4, 2]),
     * extends (object number for /Extends of the object stream), xrefExtra
     * (text spliced into the cross-reference stream dictionary), objstmExtra
     * (same for the object stream), size (value of /Size, default the real one),
     * more (further object streams: stream number => objects), objstmN and
     * objstmFirst (override /N and /First of the object streams; null omits the key).
     *
     * @param array<int, string> $objects objects stored in the file
     * @param array<int, string> $compressed objects stored in the object stream
     * @param int $objStmNum number of the object stream (when $compressed is not empty)
     * @param array<string, mixed> $opt
     */
    public static function xrefStream(array $objects, int $root, array $compressed = [], int $objStmNum = 0, array $opt = []): string {
        $flate = $opt['flate'] ?? true;
        $predictor = $opt['predictor'] ?? 12;
        [$w0, $w1, $w2] = $opt['widths'] ?? [1, 4, 2];

        $pdf = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $num => $body) {
            $offsets[$num] = strlen($pdf);
            $pdf .= "{$num} 0 obj\n{$body}\nendobj\n";
        }
        // $compressed goes into object stream $objStmNum; opt "more" adds
        // further object streams: stream number => objects.
        $groups = ($compressed === [] ? [] : [$objStmNum => $compressed]) + ($opt['more'] ?? []);
        $inStream = [];
        $streamOf = [];
        foreach ($groups as $stmNum => $group) {
            $header = '';
            $bodies = '';
            $i = 0;
            foreach ($group as $num => $body) {
                $header .= "{$num} " . strlen($bodies) . ' ';
                $bodies .= $body . "\n";
                $inStream[$num] = $i++;
                $streamOf[$num] = $stmNum;
            }
            $data = $header . $bodies;
            $packed = $flate ? (string)gzcompress($data) : $data;
            // opt objstmN / objstmFirst override the true values (null leaves the key out).
            $n = array_key_exists('objstmN', $opt) ? $opt['objstmN'] : count($group);
            $first = array_key_exists('objstmFirst', $opt) ? $opt['objstmFirst'] : strlen($header);
            $dict = '<< /Type /ObjStm' . ($n === null ? '' : " /N {$n}") . ($first === null ? '' : " /First {$first}")
                . (isset($opt['extends']) ? " /Extends {$opt['extends']} 0 R" : '')
                . ($opt['objstmExtra'] ?? '')
                . ' /Length ' . strlen($packed) . ($flate ? ' /Filter /FlateDecode' : '') . ' >>';
            $offsets[$stmNum] = strlen($pdf);
            $pdf .= "{$stmNum} 0 obj\n{$dict}\nstream\n{$packed}\nendstream\nendobj\n";
        }

        $xrefNum = max(array_merge(array_keys($objects), array_keys($inStream), array_keys($groups), [$objStmNum])) + 1;
        $size = $opt['size'] ?? $xrefNum + 1;
        $xrefOffset = strlen($pdf);
        $offsets[$xrefNum] = $xrefOffset;

        $rows = [];
        for ($n = 0; $n <= $xrefNum; $n++) {
            if (isset($offsets[$n])) {
                $rows[] = self::field(1, $w0) . self::field($offsets[$n], $w1) . self::field(0, $w2);
            } elseif (isset($inStream[$n])) {
                $rows[] = self::field(2, $w0) . self::field($streamOf[$n], $w1) . self::field($inStream[$n], $w2);
            } else {
                $rows[] = self::field(0, $w0) . self::field(0, $w1) . self::field($n === 0 ? 65535 : 0, $w2);
            }
        }
        $rowBytes = $w0 + $w1 + $w2;
        $raw = self::predict($rows, $rowBytes, $predictor);
        $packed = $flate ? (string)gzcompress($raw) : $raw;
        $parms = $predictor > 0 ? " /DecodeParms << /Predictor {$predictor} /Columns {$rowBytes} >>" : '';
        $dict = "<< /Type /XRef /Size {$size} /W [{$w0} {$w1} {$w2}] /Root {$root} 0 R"
            . ($opt['xrefExtra'] ?? '')
            . ' /Length ' . strlen($packed) . ($flate ? ' /Filter /FlateDecode' : '') . $parms . ' >>';
        $pdf .= "{$xrefNum} 0 obj\n{$dict}\nstream\n{$packed}\nendstream\nendobj\n";
        return $pdf . "startxref\n{$xrefOffset}\n%%EOF\n";
    }

    /**
     * A hybrid-reference file: a classic table that lists the objects in the
     * file and marks the compressed ones as free, and a cross-reference
     * stream (named in /XRefStm) that supplies them.
     *
     * @param array<int, string> $objects
     * @param array<int, string> $compressed
     */
    public static function hybrid(array $objects, int $root, array $compressed, int $objStmNum): string {
        $pdf = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $num => $body) {
            $offsets[$num] = strlen($pdf);
            $pdf .= "{$num} 0 obj\n{$body}\nendobj\n";
        }
        $header = '';
        $bodies = '';
        $inStream = [];
        $i = 0;
        foreach ($compressed as $num => $body) {
            $header .= "{$num} " . strlen($bodies) . ' ';
            $bodies .= $body . "\n";
            $inStream[$num] = $i++;
        }
        $packed = (string)gzcompress($header . $bodies);
        $offsets[$objStmNum] = strlen($pdf);
        $pdf .= "{$objStmNum} 0 obj\n<< /Type /ObjStm /N " . count($compressed) . ' /First ' . strlen($header)
            . ' /Length ' . strlen($packed) . " /Filter /FlateDecode >>\nstream\n{$packed}\nendstream\nendobj\n";

        // The stream that supplies the compressed objects: only those.
        $xrefNum = max(array_merge(array_keys($objects), array_keys($inStream), [$objStmNum])) + 1;
        $nums = array_keys($inStream);
        sort($nums);
        $index = '';
        $rows = '';
        foreach ($nums as $n) {
            $index .= "{$n} 1 ";
            $rows .= pack('C', 2) . pack('N', $objStmNum) . pack('n', $inStream[$n]);
        }
        $packedRows = (string)gzcompress($rows);
        $streamOffset = strlen($pdf);
        $pdf .= "{$xrefNum} 0 obj\n<< /Type /XRef /Size " . ($xrefNum + 1) . " /W [1 4 2] /Index [{$index}] /Length "
            . strlen($packedRows) . " /Filter /FlateDecode >>\nstream\n{$packedRows}\nendstream\nendobj\n";

        $size = $xrefNum + 1;
        $tableOffset = strlen($pdf);
        $pdf .= "xref\n0 {$size}\n0000000000 65535 f \n";
        for ($n = 1; $n < $size; $n++) {
            $pdf .= isset($offsets[$n]) ? sprintf("%010d 00000 n \n", $offsets[$n]) : "0000000000 65535 f \n";
        }
        return $pdf . "trailer\n<< /Size {$size} /Root {$root} 0 R /XRefStm {$streamOffset} >>\nstartxref\n{$tableOffset}\n%%EOF\n";
    }

    /**
     * Appends an incremental update with a classic table: the given objects
     * replace or add to those of $pdf.
     *
     * @param array<int, string> $objects
     */
    public static function update(string $pdf, array $objects, int $root, int $size): string {
        preg_match_all('/startxref\s+(\d+)/', $pdf, $m);
        $prev = (int)end($m[1]);
        $out = $pdf;
        $offsets = [];
        ksort($objects);
        foreach ($objects as $num => $body) {
            $offsets[$num] = strlen($out);
            $out .= "{$num} 0 obj\n{$body}\nendobj\n";
        }
        $xref = strlen($out);
        $out .= "xref\n";
        foreach ($offsets as $num => $offset) {
            $out .= "{$num} 1\n" . sprintf("%010d 00000 n \n", $offset);
        }
        return $out . "trailer\n<< /Size {$size} /Root {$root} 0 R /Prev {$prev} >>\nstartxref\n{$xref}\n%%EOF\n";
    }

    /** A big-endian unsigned integer in exactly $width bytes. */
    private static function field(int $value, int $width): string {
        $out = '';
        for ($i = $width - 1; $i >= 0; $i--) {
            $out .= chr($i >= 8 ? 0 : ($value >> (8 * $i)) & 0xFF);
        }
        return $out;
    }

    /**
     * The row data with predictor 12 (PNG "Up", each row prefixed with its
     * filter type), 2 (TIFF, differences along the row) or none.
     *
     * @param list<string> $rows
     */
    private static function predict(array $rows, int $rowBytes, int $predictor): string {
        if ($predictor === 0) {
            return implode('', $rows);
        }
        $out = '';
        $prev = str_repeat("\0", $rowBytes);
        foreach ($rows as $row) {
            if ($predictor === 12) {
                $out .= "\x02";
                for ($i = 0; $i < $rowBytes; $i++) {
                    $out .= chr((ord($row[$i]) - ord($prev[$i])) & 0xFF);
                }
                $prev = $row;
            } else {
                $out .= $row[0];
                for ($i = 1; $i < $rowBytes; $i++) {
                    $out .= chr((ord($row[$i]) - ord($row[$i - 1])) & 0xFF);
                }
            }
        }
        return $out;
    }
}
