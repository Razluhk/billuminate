<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\FilesteadInvoices\Service\Pdf;

/**
 * A PDF string (literal or hex) as the raw bytes the file holds. Names are
 * plain PHP strings in this reader, so the type tells the two apart.
 */
final class PdfString {
    public function __construct(
        public readonly string $bytes,
    ) {
    }

    /**
     * The string read as a PDF text string, as UTF-8: UTF-16 with a byte
     * order mark, UTF-8 (with or without BOM), otherwise PDFDocEncoding.
     * PDFDocEncoding is treated as Latin-1; the two differ only in a few
     * punctuation marks in 0x18-0x1F and 0x80-0x9F, which do not occur in
     * the file names this reader compares or shows.
     */
    public function text(): string {
        $b = $this->bytes;
        if (str_starts_with($b, "\xFE\xFF")) {
            return self::utf16(substr($b, 2), false);
        }
        if (str_starts_with($b, "\xFF\xFE")) {
            return self::utf16(substr($b, 2), true);
        }
        if (str_starts_with($b, "\xEF\xBB\xBF")) {
            $b = substr($b, 3);
        }
        // Valid UTF-8 (which includes plain ASCII) is taken as it is: several
        // producers write UTF-8 file names without the BOM the standard asks for.
        if (preg_match('//u', $b) === 1) {
            return $b;
        }
        return (string)preg_replace_callback(
            '/[\x80-\xFF]/',
            static fn (array $m): string => self::utf8(ord($m[0])),
            $b,
        );
    }

    private static function utf16(string $b, bool $littleEndian): string {
        $units = unpack($littleEndian ? 'v*' : 'n*', substr($b, 0, strlen($b) - strlen($b) % 2));
        if ($units === false) {
            return '';
        }
        $out = '';
        $units = array_values($units);
        $n = count($units);
        for ($i = 0; $i < $n; $i++) {
            $u = $units[$i];
            if ($u >= 0xD800 && $u <= 0xDBFF && $i + 1 < $n && $units[$i + 1] >= 0xDC00 && $units[$i + 1] <= 0xDFFF) {
                $u = 0x10000 + (($u - 0xD800) << 10) + ($units[$i + 1] - 0xDC00);
                $i++;
            } elseif ($u >= 0xD800 && $u <= 0xDFFF) {
                $u = 0xFFFD;
            }
            $out .= self::utf8($u);
        }
        return $out;
    }

    private static function utf8(int $cp): string {
        if ($cp < 0x80) {
            return chr($cp);
        }
        if ($cp < 0x800) {
            return chr(0xC0 | ($cp >> 6)) . chr(0x80 | ($cp & 0x3F));
        }
        if ($cp < 0x10000) {
            return chr(0xE0 | ($cp >> 12)) . chr(0x80 | (($cp >> 6) & 0x3F)) . chr(0x80 | ($cp & 0x3F));
        }
        return chr(0xF0 | ($cp >> 18)) . chr(0x80 | (($cp >> 12) & 0x3F)) . chr(0x80 | (($cp >> 6) & 0x3F)) . chr(0x80 | ($cp & 0x3F));
    }
}
