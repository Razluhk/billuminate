<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Zirpi\Service\Pdf;

use OCA\Zirpi\Service\ReaderException;

/**
 * Lazy access to the objects of a PDF: the cross-reference data is read once
 * (PdfCrossReferences), everything else only when somebody asks for it.
 *
 * Objects are parsed on demand, from the file or out of an object stream that
 * is decoded on first use and then kept. Streams are never touched until
 * streamData() is called for one of them.
 */
final class PdfDocument {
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

    private readonly int $len;
    private readonly PdfWork $work;
    private readonly PdfParser $parser;
    private readonly PdfFilters $filters;
    private readonly PdfCrossReferences $xref;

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

        // A cross-reference stream is a stream like any other: this document
        // decodes it, with the entries read so far.
        $this->xref = new PdfCrossReferences($pdf, $this->parser);
        $this->xref->load($this->streamData(...));
        if ($this->xref->encrypted()) {
            throw new ReaderException(ReaderException::MALFORMED, 'encrypted PDFs are not supported');
        }
    }

    /** The document catalog. @throws ReaderException when the trailer names none */
    public function root(): PdfDict {
        $root = $this->dict($this->xref->root());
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
        $entry = $this->xref->entry($num);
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
        [$found, , $value, $streamStart] = $this->parser->indirectAt($offset + $this->xref->base());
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
        if ($this->xref->entry($streamNum) <= 0) {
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
}
