<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\FilesteadInvoices\Service;

use OCA\FilesteadInvoices\Service\Pdf\PdfDict;
use OCA\FilesteadInvoices\Service\Pdf\PdfDocument;
use OCA\FilesteadInvoices\Service\Pdf\PdfRef;
use OCA\FilesteadInvoices\Service\Pdf\PdfStream;

/**
 * Pulls the invoice XML out of a ZUGFeRD 2 / Factur-X / XRechnung hybrid PDF.
 *
 * The only way in is the document catalog's /Names /EmbeddedFiles name tree,
 * which these standards (PDF/A-3) require. Nothing else in the file is parsed
 * or decoded, so a PDF without attachments yields nothing however its pages
 * look, and what a hostile PDF can cost is set by the limits of the Pdf
 * classes and the ones below, not by what the file contains. Catalog and
 * name tree may sit in compressed object streams (PDF 1.5 and later).
 */
final class PdfExtractor {
    public const MAX_PDF_BYTES = 50 * 1024 * 1024;

    /**
     * Bytes all streams of one PDF may decode to together: cross-reference
     * streams, the object streams on the path and the attachment itself
     * (at most XmlLoader::MAX_XML_BYTES, 20 MB) fit with room to spare. Half
     * of the 128 MB the library-based reader allowed, because this reader
     * decodes only what the path needs and keeps what it decodes.
     */
    public const DECODE_BUDGET_BYTES = 64 * 1024 * 1024;

    /** Attachment names the standards prescribe, in order of preference (case-insensitive). */
    public const INVOICE_NAMES = ['factur-x.xml', 'zugferd-invoice.xml', 'xrechnung.xml'];

    /** Bounds for walking the name tree: it is foreign data and may be cyclic. */
    private const MAX_TREE_DEPTH = 16;
    private const MAX_TREE_ENTRIES = 1000;

    /**
     * Nodes visited in one name tree. Entries are bounded above, but a tree
     * of thousands of empty /Kids would still cost a lookup each.
     */
    private const MAX_TREE_NODES = 2000;

    /**
     * Returns the embedded invoice XML, or null when the PDF carries none.
     *
     * @return array{name: string, mime: string, content: string}|null
     * @throws ReaderException too large, unreadable, or embedded XML too large
     */
    public function extractInvoice(string $pdf): ?array {
        $byName = [];
        foreach ($this->listEmbedded($pdf) as $file) {
            $byName[strtolower($file['name'])] ??= $file;
        }
        foreach (self::INVOICE_NAMES as $name) {
            if (!isset($byName[$name])) {
                continue;
            }
            $file = $byName[$name];
            // The decoder stops at the XML limit, so an attachment that
            // inflates to gigabytes never gets that far.
            $content = $file['content'](XmlLoader::MAX_XML_BYTES);
            return ['name' => $file['name'], 'mime' => $file['mime'], 'content' => $content];
        }
        return null;
    }

    /**
     * Lists the files in the EmbeddedFiles name tree. Contents are decoded only
     * when the returned closure is called; its optional argument is the
     * largest size accepted (TOO_LARGE beyond), by default what is left of
     * the document's decode budget.
     *
     * @return list<array{name: string, mime: string, size: ?int, content: \Closure(?int=): string}>
     * @throws ReaderException too large or unreadable
     */
    public function listEmbedded(string $pdf): array {
        if (strlen($pdf) > self::MAX_PDF_BYTES) {
            throw new ReaderException(ReaderException::TOO_LARGE, 'PDF exceeds the size limit');
        }
        // The header may follow a few junk bytes; readers search the first 1 KB.
        if (!str_contains(substr($pdf, 0, 1024), '%PDF-')) {
            throw new ReaderException(ReaderException::MALFORMED, 'no PDF header');
        }

        $doc = new PdfDocument($pdf, self::DECODE_BUDGET_BYTES);
        $names = $doc->dict($doc->root()->get('Names'));
        $tree = $names === null ? null : $names->get('EmbeddedFiles');
        if ($doc->dict($tree) === null) {
            return [];
        }

        $entries = [];
        $seen = [];
        $nodes = 0;
        $this->walkNameTree($doc, $tree, 0, $entries, $seen, $nodes);

        $files = [];
        foreach ($entries as [$key, $spec]) {
            $spec = $doc->dict($spec);
            if ($spec === null) {
                continue;
            }
            $ef = $doc->dict($spec->get('EF'));
            $stream = $ef === null ? null : ($doc->stream($ef->get('F')) ?? $doc->stream($ef->get('UF')));
            if (!$stream instanceof PdfStream) {
                continue;
            }
            $name = $doc->text($spec->get('UF')) ?? $doc->text($spec->get('F')) ?? $key;
            $params = $doc->dict($stream->dict->get('Params'));
            $files[] = [
                'name' => $name,
                'mime' => $doc->name($stream->dict->get('Subtype')) ?? '',
                'size' => $params === null ? null : $doc->int($params->get('Size')),
                'content' => static fn (?int $limit = null): string => $doc->streamData($stream, $limit ?? self::DECODE_BUDGET_BYTES),
            ];
        }
        return $files;
    }

    /**
     * Collects [key, file spec] pairs from a name tree node (/Names leaves,
     * /Kids intermediate nodes). A node reached twice is skipped.
     *
     * @param list<array{0: string, 1: mixed}> $entries
     * @param array<int, true> $seen object numbers already visited
     */
    private function walkNameTree(PdfDocument $doc, mixed $node, int $depth, array &$entries, array &$seen, int &$nodes): void {
        if ($depth > self::MAX_TREE_DEPTH || count($entries) >= self::MAX_TREE_ENTRIES || ++$nodes > self::MAX_TREE_NODES) {
            return;
        }
        if ($node instanceof PdfRef) {
            if (isset($seen[$node->num])) {
                return;
            }
            $seen[$node->num] = true;
        }
        $dict = $doc->dict($node);
        if (!$dict instanceof PdfDict) {
            return;
        }

        $pairs = $doc->list($dict->get('Names'));
        if ($pairs !== null) {
            for ($i = 0; $i + 1 < count($pairs); $i += 2) {
                $entries[] = [$doc->text($pairs[$i]) ?? '', $pairs[$i + 1]];
                if (count($entries) >= self::MAX_TREE_ENTRIES) {
                    return;
                }
            }
        }

        $kids = $doc->list($dict->get('Kids'));
        if ($kids !== null) {
            foreach ($kids as $kid) {
                $this->walkNameTree($doc, $kid, $depth + 1, $entries, $seen, $nodes);
            }
        }
    }
}
