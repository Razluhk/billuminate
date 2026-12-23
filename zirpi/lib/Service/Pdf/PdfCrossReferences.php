<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Zirpi\Service\Pdf;

use Closure;
use OCA\Zirpi\Service\ReaderException;

/**
 * The cross-reference data of a PDF (classic tables, cross-reference streams,
 * hybrid files, the /Prev chain): it says where each object is.
 *
 * A file whose data is wrong is refused; there is no scan of the whole file to
 * rebuild it, because such a scan is the one thing that would make the cost
 * depend on the file instead of on the path to the attachment.
 */
final class PdfCrossReferences {
    /**
     * Entries in all cross-reference sections together. Each costs an array
     * slot and a PHP loop iteration; real files with this many objects are
     * far larger than an invoice. 2^18.
     */
    public const MAX_ENTRIES = 262_144;

    /**
     * Decoded bytes of one cross-reference stream. The entry limit times the
     * widest legal row (3 fields of 8 bytes, plus the predictor byte) fits in
     * it; the check exists to stay correct if either limit is raised alone.
     */
    public const MAX_STREAM_BYTES = 8 * 1024 * 1024;

    /** Widest field of a cross-reference stream row (/W): an offset into a 50 MB file needs 4. */
    public const MAX_FIELD_WIDTH = 8;

    /**
     * Sections of the /Prev chain. Each incremental save adds one; a file
     * with more than this is either hostile or has been saved by hand a
     * hundred times. The visited set catches cycles, this catches long chains.
     */
    public const MAX_SECTIONS = 128;

    /** Where "startxref" is looked for, counted from the end. The standard says 1024; some writers append padding. */
    private const STARTXREF_TAIL_BYTES = 4096;

    private readonly int $len;
    private int $base = 0;

    /**
     * Object number => where it is: a positive in-file offset, a negative
     * object stream number, 0 for free.
     *
     * @var array<int, int>
     */
    private array $entries = [];
    private int $counted = 0;

    /**
     * Free entries of the table section being read. In a hybrid file the
     * table lists the objects of its cross-reference stream as free, so they
     * must not hide the stream's entries; they only count as free once the
     * stream has had its say.
     *
     * @var array<int, true>
     */
    private array $pendingFree = [];
    private mixed $rootRef = null;
    private bool $encrypted = false;

    public function __construct(
        private readonly string $pdf,
        private readonly PdfParser $parser,
    ) {
        $this->len = strlen($pdf);
    }

    /**
     * Reads all sections. Until it returns, entry() knows those read so far.
     *
     * The decoder belongs to the document and is only lent: kept here, the two
     * would hold each other, and PHP would free a read PDF much later.
     *
     * @param Closure(PdfStream, int, bool): string $decode the data of a stream, see PdfDocument::streamData()
     *
     * @throws ReaderException the data cannot be read or is too large
     */
    public function load(Closure $decode): void {
        $header = strpos(substr($this->pdf, 0, 1024), '%PDF-');
        if ($header === false) {
            throw new ReaderException(ReaderException::MALFORMED, 'no PDF header');
        }
        // Offsets in the file count from the header. Writers that put junk
        // before it and keep the offsets relative are common; writers that
        // keep them absolute exist. Try the header first, then the file start.
        $bases = $header === 0 ? [0] : [$header, 0];
        foreach ($bases as $i => $base) {
            $this->base = $base;
            $this->entries = [];
            $this->pendingFree = [];
            $this->counted = 0;
            $this->rootRef = null;
            try {
                $this->readSections($decode);
                break;
            } catch (ReaderException $e) {
                if ($e->reason !== ReaderException::MALFORMED || $i === count($bases) - 1) {
                    throw $e;
                }
            }
        }
    }

    /** Where the object is: an offset, a negative object stream number, or 0 for free or unknown. */
    public function entry(int $num): int {
        return $this->entries[$num] ?? 0;
    }

    /** What the offsets count from: the header of the file or its first byte. */
    public function base(): int {
        return $this->base;
    }

    /** The /Root of the trailer, usually a reference to the document catalog. */
    public function root(): mixed {
        return $this->rootRef;
    }

    public function encrypted(): bool {
        return $this->encrypted;
    }

    /**
     * Follows the chain of sections from the newest to the oldest.
     *
     * @param Closure(PdfStream, int, bool): string $decode see load()
     * @throws ReaderException
     */
    private function readSections(Closure $decode): void {
        $tailStart = max(0, $this->len - self::STARTXREF_TAIL_BYTES);
        $at = strrpos(substr($this->pdf, $tailStart), 'startxref');
        if ($at === false) {
            throw new ReaderException(ReaderException::MALFORMED, 'no startxref');
        }
        $pos = $tailStart + $at + 9;
        $next = $this->parser->readUInt($pos, 12);
        if ($next === null) {
            throw new ReaderException(ReaderException::MALFORMED, 'startxref has no offset');
        }

        $visited = [];
        $sections = 0;
        while ($next !== null) {
            $trailer = $this->readSection($next, $visited, $sections, $decode);
            if ($this->rootRef === null) {
                $this->rootRef = $trailer->get('Root');
            }
            if ($trailer->get('Encrypt') !== null) {
                $this->encrypted = true;
            }
            // A hybrid file: the table comes first, then its /XRefStm, then /Prev.
            $stm = $trailer->get('XRefStm');
            if (is_int($stm) && $stm >= 0 && !isset($visited[$stm + $this->base])) {
                $this->readSection($stm, $visited, $sections, $decode);
            }
            foreach ($this->pendingFree as $num => $_) {
                $this->entries[$num] ??= 0;
            }
            $this->pendingFree = [];
            $prev = $trailer->get('Prev');
            if (is_float($prev) && $prev >= 0 && $prev == floor($prev) && $prev < PHP_INT_MAX) {
                $prev = (int)$prev;
            }
            $next = is_int($prev) && $prev >= 0 ? $prev : null;
        }
        if ($this->rootRef === null) {
            throw new ReaderException(ReaderException::MALFORMED, 'trailer has no /Root');
        }
    }

    /**
     * Reads the section at the given offset (a classic table or a stream) into $this->entries.
     *
     * @param array<int, true> $visited
     * @param Closure(PdfStream, int, bool): string $decode see load()
     * @throws ReaderException
     */
    private function readSection(int $offset, array &$visited, int &$sections, Closure $decode): PdfDict {
        $at = $offset + $this->base;
        if ($at >= $this->len) {
            throw new ReaderException(ReaderException::MALFORMED, 'cross-reference offset is outside the file');
        }
        if (isset($visited[$at])) {
            throw new ReaderException(ReaderException::MALFORMED, 'cross-reference sections form a cycle');
        }
        $visited[$at] = true;
        if (++$sections > self::MAX_SECTIONS) {
            throw new ReaderException(ReaderException::TOO_LARGE, 'too many cross-reference sections');
        }
        $pos = $this->parser->skipWs($at);
        if ($this->parser->matchKeyword($pos, 'xref')) {
            return $this->readTable($pos + 4);
        }
        return $this->readStreamSection($pos, $decode);
    }

    private function countEntries(int $n): void {
        $this->counted += $n;
        if ($n < 0 || $this->counted > self::MAX_ENTRIES) {
            throw new ReaderException(ReaderException::TOO_LARGE, 'cross-reference data has too many entries');
        }
    }

    /** A classic table: subsections of fixed-width entries, then "trailer" and its dictionary. */
    private function readTable(int $pos): PdfDict {
        while (true) {
            $pos = $this->parser->skipWs($pos);
            if ($this->parser->matchKeyword($pos, 'trailer')) {
                $pos += 7;
                $trailer = $this->parser->valueAt($this->parser->skipWs($pos));
                if (!$trailer instanceof PdfDict) {
                    throw new ReaderException(ReaderException::MALFORMED, 'trailer is not a dictionary');
                }
                return $trailer;
            }
            $first = $this->parser->readUInt($pos);
            $count = $this->parser->readUInt($pos);
            if ($first === null || $count === null) {
                throw new ReaderException(ReaderException::MALFORMED, 'damaged cross-reference table');
            }
            $this->countEntries($count);
            for ($i = 0; $i < $count; $i++) {
                $offset = $this->parser->readUInt($pos, 12, false);
                $gen = $this->parser->readUInt($pos, 6, false);
                $pos = $this->parser->skipWs($pos);
                $type = $this->pdf[$pos] ?? '';
                $pos++;
                if ($offset === null || $gen === null || ($type !== 'n' && $type !== 'f')) {
                    throw new ReaderException(ReaderException::MALFORMED, 'damaged cross-reference entry');
                }
                // Some writers start a table that begins with object 0 at "1 N".
                if ($i === 0 && $first === 1 && $type === 'f' && $gen === 65535) {
                    $first = 0;
                }
                $num = $first + $i;
                if (!isset($this->entries[$num])) {
                    if ($type === 'n' && $offset > 0) {
                        $this->entries[$num] = $offset;
                    } else {
                        $this->pendingFree[$num] = true;
                    }
                }
            }
        }
    }

    /**
     * A cross-reference stream: its dictionary doubles as the trailer.
     *
     * @param Closure(PdfStream, int, bool): string $decode see load()
     */
    private function readStreamSection(int $pos, Closure $decode): PdfDict {
        [, , $dict, $start] = $this->parser->indirectAt($pos);
        if (!$dict instanceof PdfDict || $start === null) {
            throw new ReaderException(ReaderException::MALFORMED, 'cross-reference section is neither a table nor a stream');
        }
        $stream = new PdfStream($dict, $start);

        $w = $dict->get('W');
        if (!is_array($w) || count($w) !== 3) {
            throw new ReaderException(ReaderException::MALFORMED, 'cross-reference stream lacks /W');
        }
        foreach ($w as $width) {
            if (!is_int($width) || $width < 0 || $width > self::MAX_FIELD_WIDTH) {
                throw new ReaderException(ReaderException::MALFORMED, 'cross-reference stream /W is out of range');
            }
        }
        [$w0, $w1, $w2] = $w;
        $row = $w0 + $w1 + $w2;
        if ($row === 0) {
            throw new ReaderException(ReaderException::MALFORMED, 'cross-reference stream rows are empty');
        }

        $size = $dict->get('Size');
        $index = $dict->get('Index') ?? (is_int($size) ? [0, $size] : null);
        if (!is_array($index) || count($index) % 2 !== 0) {
            throw new ReaderException(ReaderException::MALFORMED, 'cross-reference stream lacks /Size or /Index');
        }
        $subsections = [];
        $total = 0;
        for ($i = 0; $i < count($index); $i += 2) {
            [$first, $count] = [$index[$i], $index[$i + 1]];
            if (!is_int($first) || !is_int($count) || $first < 0 || $count < 0) {
                throw new ReaderException(ReaderException::MALFORMED, 'cross-reference stream /Index is invalid');
            }
            $this->countEntries($count);
            $total += $count;
            $subsections[] = [$first, $count];
        }
        // One predictor byte per row at most; the Flate stage stops there, so
        // a stream that inflates to far more is cut instead of decoded.
        $limit = $total * ($row + 1);
        if ($limit > self::MAX_STREAM_BYTES) {
            throw new ReaderException(ReaderException::TOO_LARGE, 'cross-reference stream is too large');
        }
        $data = $decode($stream, $limit, true);
        if (strlen($data) < $total * $row) {
            throw new ReaderException(ReaderException::MALFORMED, 'cross-reference stream is shorter than its /Index says');
        }

        $p = 0;
        foreach ($subsections as [$first, $count]) {
            for ($i = 0; $i < $count; $i++) {
                $type = $w0 === 0 ? 1 : $this->field($data, $p, $w0);
                $f2 = $this->field($data, $p + $w0, $w1);
                $p += $row;
                $num = $first + $i;
                if (isset($this->entries[$num])) {
                    continue;
                }
                $this->entries[$num] = match (true) {
                    $type === 1 && $f2 > 0 => $f2,
                    $type === 2 && $f2 > 0 => -$f2,
                    default => 0,
                };
            }
        }
        return $dict;
    }

    /** A big-endian unsigned integer of $width bytes (0 gives 0). */
    private function field(string $data, int $pos, int $width): int {
        switch ($width) {
            case 0:
                return 0;
            case 1:
                return ord($data[$pos]);
            case 2:
                return (ord($data[$pos]) << 8) | ord($data[$pos + 1]);
        }
        $value = 0;
        for ($i = 0; $i < $width; $i++) {
            $value = ($value << 8) | ord($data[$pos + $i]);
        }
        // Eight bytes can set the sign bit; no offset or object number is that large.
        return $value < 0 ? PHP_INT_MAX : $value;
    }
}
