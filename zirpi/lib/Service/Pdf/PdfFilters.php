<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Zirpi\Service\Pdf;

use OCA\Zirpi\Service\ReaderException;

/**
 * Stream decoding with one budget for the whole document.
 *
 * Every filter stops at an output limit while it decodes; nothing is decoded
 * first and measured afterwards. Every stage of a filter chain counts against
 * the document's budget, so a chain of bombs is bounded by the same total as a
 * single one. Supported: Flate (with PNG and TIFF predictors), ASCIIHex,
 * ASCII85 and RunLength. LZW is refused (PDF/A forbids it and its expansion
 * has no cheap bound); image filters are not data this reader can use.
 */
final class PdfFilters {
    /**
     * Filters on one stream. PDF/A attachments use one (Flate); the standard
     * allows more, but a chain longer than this is a way to multiply the
     * cost of a stream.
     */
    public const MAX_FILTERS = 4;

    /**
     * Input bytes for the filters that PHP has to decode byte by byte
     * (ASCII85, RunLength) and for ASCIIHex, which has no business being
     * large. No attachment of a PDF/A-3 invoice is stored this way; the
     * limit keeps their worst case well under a second.
     */
    public const MAX_TEXT_FILTER_INPUT_BYTES = 4 * 1024 * 1024;

    /**
     * Bytes in one row of a predictor. Cross-reference streams have rows of
     * a few bytes; the limit only stops a "Columns" value chosen to make the
     * per-row work large.
     */
    public const MAX_PREDICTOR_ROW_BYTES = 65536;

    /**
     * Input fed to zlib per call. One call can expand its input by at most
     * about 1000:1, so this bounds how far the output can overshoot the
     * limit before the loop notices (about 2 MB).
     */
    private const INFLATE_CHUNK = 2048;

    private const ASCII_WHITESPACE = "\0\t\n\f\r ";

    private int $used = 0;

    public function __construct(
        private readonly int $budget,
    ) {
    }

    /**
     * Decodes $len bytes of $src from $off through the filter chain.
     *
     * @param list<string> $filters filter names in the order they apply
     * @param list<array{predictor: int, columns: int, colors: int, bpc: int}> $params one per filter
     * @param int $limit largest output allowed
     * @param bool $truncate when the output exceeds $limit: cut it there (the
     *        caller only needs a prefix, for example the declared rows of a
     *        cross-reference stream) instead of refusing the stream
     * @throws ReaderException TOO_LARGE past the limit or the budget, MALFORMED for corrupt or unsupported data
     */
    public function decode(string $src, int $off, int $len, array $filters, array $params, int $limit, bool $truncate = false): string {
        if (count($filters) > self::MAX_FILTERS) {
            throw new ReaderException(ReaderException::TOO_LARGE, 'stream has too many filters');
        }
        $data = null;
        if ($filters === []) {
            $filters = ['Identity'];
        }
        foreach ($filters as $i => $filter) {
            $remaining = $this->budget - $this->used;
            if ($remaining <= 0) {
                throw new ReaderException(ReaderException::TOO_LARGE, 'decode budget exhausted');
            }
            $stageLimit = min($limit, $remaining);
            // Only the caller's own limit may cut; a spent budget always refuses.
            $cut = $truncate && $stageLimit === $limit;
            [$in, $inOff, $inLen] = $data === null ? [$src, $off, $len] : [$data, 0, strlen($data)];

            $out = match ($filter) {
                'FlateDecode', 'Fl' => $this->predict($this->inflate($in, $inOff, $inLen, $stageLimit), $params[$i] ?? null, $stageLimit, $cut),
                'ASCIIHexDecode', 'AHx' => $this->asciiHex($in, $inOff, $inLen, $stageLimit),
                'ASCII85Decode', 'A85' => $this->ascii85($in, $inOff, $inLen, $stageLimit),
                'RunLengthDecode', 'RL' => $this->runLength($in, $inOff, $inLen, $stageLimit),
                'Identity' => substr($in, $inOff, min($inLen, $stageLimit + 1)),
                'LZWDecode', 'LZW' => throw new ReaderException(ReaderException::MALFORMED, 'LZWDecode is not allowed (PDF/A forbids it)'),
                default => throw new ReaderException(ReaderException::MALFORMED, 'stream filter is not supported'),
            };

            if (strlen($out) > $stageLimit) {
                if (!$cut) {
                    throw new ReaderException(ReaderException::TOO_LARGE, 'decoded stream exceeds the limit');
                }
                $out = substr($out, 0, $limit);
            }
            $this->used += strlen($out);
            $data = $out;
        }
        return (string)$data;
    }

    /**
     * Inflates with a real output limit: zlib gets small pieces of input, and
     * the loop stops as soon as the output passes the limit. The result may
     * be a little longer than the limit (see INFLATE_CHUNK); the caller tells
     * "exactly the limit" from "more" by comparing its length.
     */
    private function inflate(string $src, int $off, int $len, int $limit): string {
        $ctx = inflate_init(ZLIB_ENCODING_DEFLATE);
        if ($ctx === false) {
            throw new ReaderException(ReaderException::MALFORMED, 'zlib is not available');
        }
        $out = '';
        $end = $off + $len;
        for ($pos = $off; $pos < $end; $pos += self::INFLATE_CHUNK) {
            $piece = @inflate_add($ctx, substr($src, $pos, min(self::INFLATE_CHUNK, $end - $pos)), ZLIB_NO_FLUSH);
            if ($piece === false) {
                throw new ReaderException(ReaderException::MALFORMED, 'corrupt Flate data');
            }
            $out .= $piece;
            if (strlen($out) > $limit) {
                // Over by at most the output of one input chunk; the caller cuts or refuses.
                return $out;
            }
            if (inflate_get_status($ctx) === ZLIB_STREAM_END) {
                break;
            }
        }
        return $out;
    }

    /**
     * Undoes a PNG (10 to 15) or TIFF (2) predictor on Flate output.
     *
     * @param ?array{predictor: int, columns: int, colors: int, bpc: int} $p
     * @param bool $cut data past the limit is cut to whole rows before the
     *        predictor is undone; without it the data comes back as it is
     *        and the caller refuses it
     */
    private function predict(string $data, ?array $p, int $limit, bool $cut): string {
        if ($p === null || $p['predictor'] <= 1) {
            return $data;
        }
        $over = strlen($data) > $limit;
        if ($over && !$cut) {
            return $data;
        }
        $colors = $p['colors'];
        $bpc = $p['bpc'];
        $columns = $p['columns'];
        if ($colors < 1 || $colors > 32 || !in_array($bpc, [1, 2, 4, 8, 16], true) || $columns < 1) {
            throw new ReaderException(ReaderException::MALFORMED, 'invalid predictor parameters');
        }
        $rowBytes = intdiv($colors * $bpc * $columns + 7, 8);
        if ($rowBytes > self::MAX_PREDICTOR_ROW_BYTES) {
            throw new ReaderException(ReaderException::TOO_LARGE, 'predictor row is too long');
        }
        if ($over) {
            // A PNG row starts with a byte that names its predictor.
            $stored = $p['predictor'] === 2 ? $rowBytes : $rowBytes + 1;
            $data = substr($data, 0, $limit - $limit % $stored);
        }
        if ($p['predictor'] === 2) {
            return $this->tiffPredictor($data, $rowBytes, $colors, $bpc);
        }
        if ($p['predictor'] < 10 || $p['predictor'] > 15) {
            throw new ReaderException(ReaderException::MALFORMED, 'unknown predictor');
        }
        return $this->pngPredictor($data, $rowBytes, max(1, intdiv($colors * $bpc + 7, 8)));
    }

    private function pngPredictor(string $data, int $rowBytes, int $bpp): string {
        $len = strlen($data);
        $out = '';
        $prev = array_fill(1, $rowBytes, 0);
        for ($pos = 0; $pos + 1 + $rowBytes <= $len; $pos += 1 + $rowBytes) {
            $type = ord($data[$pos]);
            $cur = unpack('C*', substr($data, $pos + 1, $rowBytes));
            if ($cur === false) {
                throw new ReaderException(ReaderException::MALFORMED, 'corrupt predictor data');
            }
            switch ($type) {
                case 0:
                    break;
                case 1:
                    for ($i = $bpp + 1; $i <= $rowBytes; $i++) {
                        $cur[$i] = ($cur[$i] + $cur[$i - $bpp]) & 0xFF;
                    }
                    break;
                case 2:
                    for ($i = 1; $i <= $rowBytes; $i++) {
                        $cur[$i] = ($cur[$i] + $prev[$i]) & 0xFF;
                    }
                    break;
                case 3:
                    for ($i = 1; $i <= $rowBytes; $i++) {
                        $left = $i > $bpp ? $cur[$i - $bpp] : 0;
                        $cur[$i] = ($cur[$i] + (($left + $prev[$i]) >> 1)) & 0xFF;
                    }
                    break;
                case 4:
                    for ($i = 1; $i <= $rowBytes; $i++) {
                        $a = $i > $bpp ? $cur[$i - $bpp] : 0;
                        $b = $prev[$i];
                        $c = $i > $bpp ? $prev[$i - $bpp] : 0;
                        $pa = abs($b - $c);
                        $pb = abs($a - $c);
                        $pc = abs($a + $b - 2 * $c);
                        $pred = ($pa <= $pb && $pa <= $pc) ? $a : ($pb <= $pc ? $b : $c);
                        $cur[$i] = ($cur[$i] + $pred) & 0xFF;
                    }
                    break;
                default:
                    throw new ReaderException(ReaderException::MALFORMED, 'unknown PNG row filter');
            }
            $out .= pack('C*', ...$cur);
            $prev = $cur;
        }
        return $out;
    }

    /** TIFF predictor 2: each sample is stored as the difference to the one before it in the row. Only 8 bits per sample. */
    private function tiffPredictor(string $data, int $rowBytes, int $colors, int $bpc): string {
        if ($bpc !== 8) {
            throw new ReaderException(ReaderException::MALFORMED, 'TIFF predictor needs 8 bits per component');
        }
        $len = strlen($data);
        $out = '';
        for ($pos = 0; $pos + $rowBytes <= $len; $pos += $rowBytes) {
            $row = unpack('C*', substr($data, $pos, $rowBytes));
            if ($row === false) {
                throw new ReaderException(ReaderException::MALFORMED, 'corrupt predictor data');
            }
            for ($i = $colors + 1; $i <= $rowBytes; $i++) {
                $row[$i] = ($row[$i] + $row[$i - $colors]) & 0xFF;
            }
            $out .= pack('C*', ...$row);
        }
        return $out;
    }

    private function asciiHex(string $src, int $off, int $len, int $limit): string {
        if ($len > self::MAX_TEXT_FILTER_INPUT_BYTES) {
            throw new ReaderException(ReaderException::TOO_LARGE, 'ASCIIHex stream is too large');
        }
        $in = substr($src, $off, $len);
        $eod = strpos($in, '>');
        if ($eod !== false) {
            $in = substr($in, 0, $eod);
        }
        $hex = str_replace(["\0", "\t", "\n", "\f", "\r", ' '], '', $in);
        if (strspn($hex, '0123456789abcdefABCDEF') !== strlen($hex)) {
            throw new ReaderException(ReaderException::MALFORMED, 'invalid ASCIIHex data');
        }
        if (strlen($hex) % 2 === 1) {
            $hex .= '0';
        }
        if (intdiv(strlen($hex), 2) > $limit) {
            return str_repeat("\0", $limit + 1);
        }
        return (string)hex2bin($hex);
    }

    private function ascii85(string $src, int $off, int $len, int $limit): string {
        if ($len > self::MAX_TEXT_FILTER_INPUT_BYTES) {
            throw new ReaderException(ReaderException::TOO_LARGE, 'ASCII85 stream is too large');
        }
        $in = substr($src, $off, $len);
        $n = strlen($in);
        $i = strspn($in, self::ASCII_WHITESPACE);
        if (substr($in, $i, 2) === '<~') {
            $i += 2;
        }
        $out = '';
        $acc = 0;
        $count = 0;
        for (; $i < $n; $i++) {
            $c = ord($in[$i]);
            if ($c === 126) {
                break;
            }
            if ($c === 122 && $count === 0) {
                $out .= "\0\0\0\0";
            } elseif ($c >= 33 && $c <= 117) {
                $acc = $acc * 85 + ($c - 33);
                if (++$count === 5) {
                    $out .= pack('N', $acc & 0xFFFFFFFF);
                    $acc = 0;
                    $count = 0;
                }
            } elseif (!str_contains(self::ASCII_WHITESPACE, $in[$i])) {
                throw new ReaderException(ReaderException::MALFORMED, 'invalid ASCII85 data');
            }
            if (strlen($out) > $limit) {
                return $out;
            }
        }
        if ($count === 1) {
            throw new ReaderException(ReaderException::MALFORMED, 'truncated ASCII85 group');
        }
        if ($count > 1) {
            for ($k = $count; $k < 5; $k++) {
                $acc = $acc * 85 + 84;
            }
            $out .= substr(pack('N', $acc & 0xFFFFFFFF), 0, $count - 1);
        }
        return $out;
    }

    private function runLength(string $src, int $off, int $len, int $limit): string {
        if ($len > self::MAX_TEXT_FILTER_INPUT_BYTES) {
            throw new ReaderException(ReaderException::TOO_LARGE, 'RunLength stream is too large');
        }
        $in = substr($src, $off, $len);
        $n = strlen($in);
        $out = '';
        for ($i = 0; $i < $n;) {
            $b = ord($in[$i++]);
            if ($b === 128) {
                break;
            }
            if ($b < 128) {
                $out .= substr($in, $i, $b + 1);
                $i += $b + 1;
            } elseif ($i < $n) {
                $out .= str_repeat($in[$i++], 257 - $b);
            }
            if (strlen($out) > $limit) {
                return $out;
            }
        }
        return $out;
    }
}
