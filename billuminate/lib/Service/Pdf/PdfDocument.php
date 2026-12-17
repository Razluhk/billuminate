<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Billuminate\Service\Pdf;

use OCA\Billuminate\Service\ReaderException;

/**
 * Lazy access to the objects of a PDF: the cross-reference data is read once,
 * everything else only when somebody asks for it.
 *
 * The cross-reference data (classic tables, cross-reference streams, hybrid
 * files, the /Prev chain) says where each object is. Objects are parsed on
 * demand, from the file or out of an object stream that is decoded on first
 * use and then kept. Streams are never touched until streamData() is called
 * for one of them. A file whose xref data is wrong is refused; there is no
 * scan of the whole file to rebuild it, because such a scan is the one thing
 * that would make the cost depend on the file instead of on the path to the
 * attachment.
 */
final class PdfDocument {
    /**
     * Entries in all cross-reference sections together. Each costs an array
     * slot and a PHP loop iteration; real files with this many objects are
     * far larger than an invoice. 2^18.
     */
    public const MAX_XREF_ENTRIES = 262_144;

    /**
     * Decoded bytes of one cross-reference stream. The entry limit times the
     * widest legal row (3 fields of 8 bytes, plus the predictor byte) fits in
     * it; the check exists to stay correct if either limit is raised alone.
     */
    public const MAX_XREF_STREAM_BYTES = 8 * 1024 * 1024;

    /** Widest field of a cross-reference stream row (/W): an offset into a 50 MB file needs 4. */
    public const MAX_XREF_FIELD_WIDTH = 8;

    /**
     * Sections of the /Prev chain. Each incremental save adds one; a file
     * with more than this is either hostile or has been saved by hand a
     * hundred times. The visited set catches cycles, this catches long chains.
     */
    public const MAX_XREF_SECTIONS = 128;

    /** Decoded bytes of one object stream (typical: a few KB; large producers: up to a few MB). */
    public const MAX_OBJSTM_BYTES = 16 * 1024 * 1024;

    /** Objects one object stream may claim; the header is parsed in full once, so this bounds that work. */
    public const MAX_OBJSTM_OBJECTS = 65_536;

    /** References in a row (an object whose value is just another reference). */
    public const MAX_REF_CHAIN = 8;

    /**
     * Objects being resolved inside one another: an object stream's length
     * can live in an object stream, and so on. The in-progress set catches
     * cycles; this keeps the recursion shallow for chains that are not.
     */
    public const MAX_RESOLVE_DEPTH = 16;

    /**
     * Searches for "endstream" when a stream's /Length is wrong. Each one can
     * scan to the end of the file, so they are rationed; only streams that
     * are actually needed ever get here.
     */
    public const MAX_ENDSTREAM_SEARCHES = 16;

    /** Where "startxref" is looked for, counted from the end. The standard says 1024; some writers append padding. */
    private const STARTXREF_TAIL_BYTES = 4096;

    private readonly int $len;
    private readonly PdfWork $work;
    private readonly PdfParser $parser;
    private readonly PdfFilters $filters;
    private int $base = 0;

    /**
     * Object number => where it is: a positive in-file offset, a negative
     * object stream number, 0 for free.
     *
     * @var array<int, int>
     */
    private array $xref = [];
    private int $xrefEntries = 0;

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

    /** @var array<int, mixed> */
    private array $objects = [];
    /** @var array<int, true> */
    private array $resolving = [];
    /** @var array<int, array{data: string, parser: PdfParser, first: int, offsets: array<int, int>}> */
    private array $objectStreams = [];
    private int $endstreamSearches = 0;

    /**
     * @throws ReaderException the cross-reference data cannot be read, is too large, or the file is encrypted
     */
    public function __construct(
        private readonly string $pdf,
        int $decodeBudget,
    ) {
        $this->len = strlen($pdf);
        $this->work = new PdfWork();
        $this->parser = new PdfParser($pdf, $this->work);
        $this->filters = new PdfFilters($decodeBudget);

        $header = strpos(substr($pdf, 0, 1024), '%PDF-');
        if ($header === false) {
            throw new ReaderException(ReaderException::MALFORMED, 'no PDF header');
        }
        // Offsets in the file count from the header. Writers that put junk
        // before it and keep the offsets relative are common; writers that
        // keep them absolute exist. Try the header first, then the file start.
        $bases = $header === 0 ? [0] : [$header, 0];
        foreach ($bases as $i => $base) {
            $this->base = $base;
            $this->xref = [];
            $this->pendingFree = [];
            $this->xrefEntries = 0;
            $this->rootRef = null;
            try {
                $this->loadCrossReferences();
                break;
            } catch (ReaderException $e) {
                if ($e->reason !== ReaderException::MALFORMED || $i === count($bases) - 1) {
                    throw $e;
                }
            }
        }
        if ($this->encrypted) {
            throw new ReaderException(ReaderException::MALFORMED, 'encrypted PDFs are not supported');
        }
    }

    /** The document catalog. @throws ReaderException when the trailer names none */
    public function root(): PdfDict {
        $root = $this->dict($this->rootRef);
        if ($root === null) {
            throw new ReaderException(ReaderException::MALFORMED, 'PDF has no document catalog');
        }
        return $root;
    }

    /**
     * Follows references until a direct value; null for a missing or free object.
     *
     * @throws ReaderException
     */
    public function resolve(mixed $value): mixed {
        for ($i = 0; $value instanceof PdfRef; $i++) {
            if ($i >= self::MAX_REF_CHAIN) {
                throw new ReaderException(ReaderException::MALFORMED, 'reference chain is too long');
            }
            $value = $this->object($value->num);
        }
        return $value;
    }

    /** The dictionary a value resolves to, or null. */
    public function dict(mixed $value): ?PdfDict {
        $value = $this->resolve($value);
        return $value instanceof PdfDict ? $value : null;
    }

    /** The stream a value resolves to, or null. */
    public function stream(mixed $value): ?PdfStream {
        $value = $this->resolve($value);
        return $value instanceof PdfStream ? $value : null;
    }

    /**
     * The array a value resolves to, or null.
     *
     * @return ?list<mixed>
     */
    public function list(mixed $value): ?array {
        $value = $this->resolve($value);
        return is_array($value) && array_is_list($value) ? $value : null;
    }

    public function int(mixed $value): ?int {
        $value = $this->resolve($value);
        return is_int($value) ? $value : null;
    }

    public function text(mixed $value): ?string {
        $value = $this->resolve($value);
        return $value instanceof PdfString ? $value->text() : null;
    }

    /** The name a value resolves to, or null (a PDF string is not a name). */
    public function name(mixed $value): ?string {
        $value = $this->resolve($value);
        return is_string($value) ? $value : null;
    }

    /**
     * The decoded data of a stream.
     *
     * @param int $limit largest result allowed; more is TOO_LARGE
     * @param bool $truncate cut at $limit instead (a caller that only needs a prefix)
     * @throws ReaderException
     */
    public function streamData(PdfStream $stream, int $limit, bool $truncate = false): string {
        [$off, $len] = $this->dataWindow($stream);

        $filters = [];
        $filterValue = $this->resolve($stream->dict->get('Filter'));
        if (is_string($filterValue)) {
            $filters = [$filterValue];
        } elseif (is_array($filterValue)) {
            if (count($filterValue) > PdfFilters::MAX_FILTERS) {
                throw new ReaderException(ReaderException::TOO_LARGE, 'stream has too many filters');
            }
            foreach ($filterValue as $f) {
                $name = $this->name($f);
                if ($name === null) {
                    throw new ReaderException(ReaderException::MALFORMED, 'invalid stream filter');
                }
                $filters[] = $name;
            }
        } elseif ($filterValue !== null) {
            throw new ReaderException(ReaderException::MALFORMED, 'invalid stream filter');
        }

        $parmValue = $this->resolve($stream->dict->get('DecodeParms'));
        $parmList = $parmValue instanceof PdfDict ? [$parmValue] : (is_array($parmValue) ? $parmValue : []);
        $params = [];
        foreach (array_keys($filters) as $i) {
            $params[] = $this->predictorParams($this->dict($parmList[$i] ?? null));
        }
        return $this->filters->decode($this->pdf, $off, $len, $filters, $params, $limit, $truncate);
    }

    /** @return array{predictor: int, columns: int, colors: int, bpc: int} */
    private function predictorParams(?PdfDict $d): array {
        return [
            'predictor' => $d === null ? 1 : ($this->int($d->get('Predictor')) ?? 1),
            'columns' => $d === null ? 1 : ($this->int($d->get('Columns')) ?? 1),
            'colors' => $d === null ? 1 : ($this->int($d->get('Colors')) ?? 1),
            'bpc' => $d === null ? 8 : ($this->int($d->get('BitsPerComponent')) ?? 8),
        ];
    }

    // ---------------------------------------------------------------- objects

    /**
     * The value of an object, parsed on first use. Null when the object is
     * free or not in the cross-reference data.
     *
     * @throws ReaderException
     */
    private function object(int $num): mixed {
        if (array_key_exists($num, $this->objects)) {
            return $this->objects[$num];
        }
        $entry = $this->xref[$num] ?? 0;
        if ($entry === 0) {
            // Not cached: while the cross-reference data is still being read,
            // a later (older) section may yet define the object.
            return null;
        }
        if (isset($this->resolving[$num]) || count($this->resolving) >= self::MAX_RESOLVE_DEPTH) {
            throw new ReaderException(ReaderException::MALFORMED, 'objects depend on each other in a cycle');
        }
        $this->resolving[$num] = true;
        try {
            $value = $entry > 0 ? $this->readInFile($num, $entry) : $this->readCompressed($num, -$entry);
        } finally {
            unset($this->resolving[$num]);
        }
        return $this->objects[$num] = $value;
    }

    private function readInFile(int $num, int $offset): mixed {
        [$found, , $value, $streamStart] = $this->parser->indirectAt($offset + $this->base);
        if ($found !== $num) {
            throw new ReaderException(ReaderException::MALFORMED, 'object number does not match the cross-reference entry');
        }
        if ($streamStart !== null && $value instanceof PdfDict) {
            return new PdfStream($value, $streamStart);
        }
        return $value;
    }

    private function readCompressed(int $num, int $streamNum): mixed {
        $container = $this->objectStream($streamNum);
        $offset = $container['offsets'][$num] ?? null;
        if ($offset === null) {
            return null;
        }
        return $container['parser']->valueAt($container['first'] + $offset);
    }

    /**
     * Decodes an object stream (once) and reads its header: N pairs of
     * object number and offset.
     *
     * @return array{data: string, parser: PdfParser, first: int, offsets: array<int, int>}
     * @throws ReaderException
     */
    private function objectStream(int $streamNum): array {
        if (isset($this->objectStreams[$streamNum])) {
            return $this->objectStreams[$streamNum];
        }
        // An object stream lives in the file itself; one inside another
        // object stream is not allowed and would let a file chain them.
        if (($this->xref[$streamNum] ?? 0) <= 0) {
            throw new ReaderException(ReaderException::MALFORMED, 'object stream is not a top-level object');
        }
        $stream = $this->object($streamNum);
        if (!$stream instanceof PdfStream) {
            throw new ReaderException(ReaderException::MALFORMED, 'object stream is not a stream');
        }
        $n = $this->int($stream->dict->get('N'));
        $first = $this->int($stream->dict->get('First'));
        if ($n === null || $first === null || $n < 0 || $first < 0) {
            throw new ReaderException(ReaderException::MALFORMED, 'object stream lacks /N or /First');
        }
        if ($n > self::MAX_OBJSTM_OBJECTS) {
            throw new ReaderException(ReaderException::TOO_LARGE, 'object stream claims too many objects');
        }
        // /Extends is not followed: the cross-reference data names the stream
        // that holds each object, so the chain adds nothing but a cycle risk.
        $data = $this->streamData($stream, self::MAX_OBJSTM_BYTES);
        if ($first > strlen($data)) {
            throw new ReaderException(ReaderException::MALFORMED, 'object stream /First is past its data');
        }
        $parser = new PdfParser($data, $this->work);
        $offsets = [];
        $pos = 0;
        for ($i = 0; $i < $n; $i++) {
            $objNum = $parser->readUInt($pos);
            $objOff = $parser->readUInt($pos);
            if ($objNum === null || $objOff === null || $pos > $first) {
                throw new ReaderException(ReaderException::MALFORMED, 'object stream header is damaged');
            }
            $offsets[$objNum] ??= $objOff;
        }
        return $this->objectStreams[$streamNum] = ['data' => $data, 'parser' => $parser, 'first' => $first, 'offsets' => $offsets];
    }

    /**
     * Where a stream's data starts and how long it is. /Length is trusted
     * only when "endstream" follows it; otherwise one bounded search for the
     * keyword, starting at the data, finds the end.
     *
     * @return array{0: int, 1: int}
     * @throws ReaderException
     */
    private function dataWindow(PdfStream $stream): array {
        $start = $stream->start;
        try {
            $length = $this->int($stream->dict->get('Length'));
        } catch (ReaderException $e) {
            // /Length is only a hint that "endstream" confirms. One that
            // cannot be resolved (a cycle) is as good as a wrong one.
            if ($e->reason !== ReaderException::MALFORMED) {
                throw $e;
            }
            $length = null;
        }
        if ($length !== null && $length >= 0 && $start + $length <= $this->len) {
            $p = $start + $length;
            $p += strspn($this->pdf, "\r\n ", $p, 4);
            if (substr_compare($this->pdf, 'endstream', $p, 9) === 0) {
                return [$start, $length];
            }
        }
        if (++$this->endstreamSearches > self::MAX_ENDSTREAM_SEARCHES) {
            throw new ReaderException(ReaderException::TOO_LARGE, 'too many streams with a wrong /Length');
        }
        $end = strpos($this->pdf, 'endstream', $start);
        if ($end === false) {
            throw new ReaderException(ReaderException::MALFORMED, 'stream has no endstream');
        }
        // The line break before "endstream" is not part of the data.
        if ($end > $start && $this->pdf[$end - 1] === "\n") {
            $end--;
            if ($end > $start && $this->pdf[$end - 1] === "\r") {
                $end--;
            }
        } elseif ($end > $start && $this->pdf[$end - 1] === "\r") {
            $end--;
        }
        return [$start, $end - $start];
    }

    // -------------------------------------------------------- cross-references

    private function loadCrossReferences(): void {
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
            $trailer = $this->readSection($next, $visited, $sections);
            if ($this->rootRef === null) {
                $this->rootRef = $trailer->get('Root');
            }
            if ($trailer->get('Encrypt') !== null) {
                $this->encrypted = true;
            }
            // A hybrid file: the table comes first, then its /XRefStm, then /Prev.
            $stm = $trailer->get('XRefStm');
            if (is_int($stm) && $stm >= 0 && !isset($visited[$stm + $this->base])) {
                $this->readSection($stm, $visited, $sections);
            }
            foreach ($this->pendingFree as $num => $_) {
                $this->xref[$num] ??= 0;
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
     * Reads the section at the given offset (a classic table or a stream) into $this->xref.
     *
     * @param array<int, true> $visited
     * @throws ReaderException
     */
    private function readSection(int $offset, array &$visited, int &$sections): PdfDict {
        $at = $offset + $this->base;
        if ($at >= $this->len) {
            throw new ReaderException(ReaderException::MALFORMED, 'cross-reference offset is outside the file');
        }
        if (isset($visited[$at])) {
            throw new ReaderException(ReaderException::MALFORMED, 'cross-reference sections form a cycle');
        }
        $visited[$at] = true;
        if (++$sections > self::MAX_XREF_SECTIONS) {
            throw new ReaderException(ReaderException::TOO_LARGE, 'too many cross-reference sections');
        }
        $pos = $this->parser->skipWs($at);
        if ($this->parser->matchKeyword($pos, 'xref')) {
            return $this->readTable($pos + 4);
        }
        return $this->readStreamSection($pos);
    }

    private function countEntries(int $n): void {
        $this->xrefEntries += $n;
        if ($n < 0 || $this->xrefEntries > self::MAX_XREF_ENTRIES) {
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
                if (!isset($this->xref[$num])) {
                    if ($type === 'n' && $offset > 0) {
                        $this->xref[$num] = $offset;
                    } else {
                        $this->pendingFree[$num] = true;
                    }
                }
            }
        }
    }

    /** A cross-reference stream: its dictionary doubles as the trailer. */
    private function readStreamSection(int $pos): PdfDict {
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
            if (!is_int($width) || $width < 0 || $width > self::MAX_XREF_FIELD_WIDTH) {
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
        if ($limit > self::MAX_XREF_STREAM_BYTES) {
            throw new ReaderException(ReaderException::TOO_LARGE, 'cross-reference stream is too large');
        }
        $data = $this->streamData($stream, $limit, true);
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
                if (isset($this->xref[$num])) {
                    continue;
                }
                $this->xref[$num] = match (true) {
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
