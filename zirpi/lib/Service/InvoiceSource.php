<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Zirpi\Service;

use OCA\Zirpi\Model\InvoiceModel;

/**
 * From file bytes to an invoice: XML directly, PDF through its embedded
 * invoice XML. Also answers the cheap question the file list asks for every
 * XML and PDF file: is there an invoice in here at all?
 *
 * Works on strings and stream handles only, so it is testable outside
 * Nextcloud; the controller does the file lookup.
 */
final class InvoiceSource {
    public const XML_MIMES = ['application/xml', 'text/xml'];
    public const PDF_MIME = 'application/pdf';

    /**
     * Signed invoices (.p7m, CAdES). Nextcloud has no mime type of its own for
     * them and stores application/octet-stream: mimeOf() decides by the name.
     */
    public const P7M_MIME = 'application/pkcs7-mime';

    /**
     * Bytes asked of the stream per read call. Storage wrappers hand out
     * 8 KB per call whatever is asked; the loop collects them, and the
     * header check runs as soon as the first kilobyte is there instead of
     * after the whole file.
     */
    private const PDF_CHUNK_BYTES = 1024 * 1024;

    /** Where a PDF header may sit: readers search the first kilobyte (PDF 32000-1, 7.5.2). */
    private const PDF_HEADER_WINDOW = 1024;

    public function __construct(
        private readonly InvoiceReader $reader = new InvoiceReader(),
        private readonly PdfExtractor $extractor = new PdfExtractor(),
        private readonly Detector $detector = new Detector(),
    ) {
    }

    public static function isCandidate(string $mime): bool {
        return $mime === self::PDF_MIME || $mime === self::P7M_MIME || in_array($mime, self::XML_MIMES, true);
    }

    /** The mime type the app works with: P7M_MIME for a .p7m file, the stored one otherwise. */
    public static function mimeOf(string $storedMime, string $name): string {
        $lower = strtolower($name);
        $signed = str_ends_with($lower, '.p7m')
            && in_array($storedMime, ['application/octet-stream', self::P7M_MIME], true);
        if ($signed) {
            return self::P7M_MIME;
        }
        // A signed Facturae (.xsig) is XML with the XAdES signature inside;
        // Nextcloud does not know the extension and stores it as octet-stream.
        return str_ends_with($lower, '.xsig') && $storedMime === 'application/octet-stream' ? 'application/xml' : $storedMime;
    }

    /** Size limit for the given mime type. */
    public static function maxBytes(string $mime): int {
        return $mime === self::PDF_MIME ? PdfExtractor::MAX_PDF_BYTES : XmlLoader::MAX_XML_BYTES;
    }

    /**
     * @return array{model: InvoiceModel, models: non-empty-list<InvoiceModel>, embedded: ?string} the first model, all models, and the
     *         attachment name when it came out of a PDF
     * @throws ReaderException
     */
    public function load(string $mime, string $bytes): array {
        if (strlen($bytes) > self::maxBytes($mime)) {
            throw new ReaderException(ReaderException::TOO_LARGE);
        }
        if ($mime === self::P7M_MIME) {
            $bytes = Pkcs7::content($bytes, XmlLoader::MAX_XML_BYTES)
                ?? throw new ReaderException(ReaderException::NOT_INVOICE, 'no signed-data envelope');
        }
        if ($mime !== self::PDF_MIME) {
            $models = $this->reader->readAll($bytes);
            return ['model' => $models[0], 'models' => $models, 'embedded' => null];
        }
        $file = $this->extractor->extractInvoice($bytes);
        if ($file === null) {
            throw new ReaderException(ReaderException::NOT_INVOICE, 'PDF carries no invoice XML');
        }
        $models = $this->reader->readAll($file['content']);
        return ['model' => $models[0], 'models' => $models, 'embedded' => $file['name']];
    }

    /**
     * The format of the invoice a file holds, as cheaply as possible:
     * XML by its first 64 KB, all of it only when no element stands in them;
     * PDF by reading it in chunks and giving up as soon as it cannot be one, then by the path-driven PdfExtractor. Whatever the
     * content holds, the answer is a format; "none" is a statement about the
     * file and may be cached.
     *
     * There is no byte scan for markers before the PDF is read any more. It
     * existed because the former library parsed every object of a file; the
     * own reader looks at the cross-reference data and the objects on the
     * path to the attachment, so asking it is cheaper than scanning, and it
     * also finds invoices that no marker string betrays (a compressed name
     * tree and a file name that is none of the standard ones). What
     * remains of the read cost is the read itself: proving that a large PDF
     * has no attachment takes its cross-reference data, which sits at its
     * end, and a stream wrapper cannot skip ahead.
     *
     * @param resource $stream readable, positioned at the start
     * @param int $size the size the storage reports
     * @throws \RuntimeException when the storage does not deliver the bytes;
     *         that says nothing about the file and must not be cached
     */
    public function probe(string $mime, $stream, int $size): string {
        if ($size > self::maxBytes($mime)) {
            return Detector::NONE;
        }
        $isPdf = $mime === self::PDF_MIME;
        $isSigned = $mime === self::P7M_MIME;
        // The envelope must be read whole to reach the content.
        $want = $isPdf || $isSigned ? $size : min($size, Detector::HEAD_BYTES);
        $bytes = $this->readFully($stream, $want, $isPdf);
        if ($bytes === null) {
            // Not a PDF after the first bytes: nothing else of it was read.
            return Detector::NONE;
        }
        if ($want < $size && $this->endsBeforeRoot($bytes)) {
            $bytes .= $this->readFully($stream, $size - $want, false);
        }
        try {
            if ($isSigned) {
                $content = Pkcs7::content($bytes, XmlLoader::MAX_XML_BYTES);
                return $content === null ? Detector::NONE : $this->detector->detect($content);
            }
            if (!$isPdf) {
                return $this->detector->detect($bytes);
            }
            $file = $this->extractor->extractInvoice($bytes);
            return $file === null ? Detector::NONE : $this->detector->detect($file['content']);
        } catch (\Throwable) {
            // Unreadable, refused (DOCTYPE, too large to decode) or broken:
            // the content itself is the reason, so this answer is final.
            return Detector::NONE;
        }
    }

    /**
     * Whether the head of an XML file ends before its first element, behind a
     * long comment for example. Only what looks like XML so far is worth
     * reading the rest.
     */
    private function endsBeforeRoot(string $head): bool {
        try {
            return str_contains(substr(ltrim($head), 0, 8), '<') && $this->detector->detectIn($head) === null;
        } catch (ReaderException) {
            return false;
        }
    }

    /**
     * Reads $want bytes. A single fread returns one chunk (8 KB) on most
     * Nextcloud storage wrappers, so the loop reads until it has the bytes or
     * the stream ends. With $pdfHeader the first kilobyte is checked for the
     * PDF header as soon as it is there, and a file without one is dropped
     * unread (null).
     *
     * @param resource $stream
     * @throws \RuntimeException when the stream ends early
     */
    private function readFully($stream, int $want, bool $pdfHeader): ?string {
        $bytes = '';
        $checked = !$pdfHeader;
        while (strlen($bytes) < $want) {
            // At least one byte: the loop runs only while bytes are missing.
            $chunk = fread($stream, max(1, min(self::PDF_CHUNK_BYTES, $want - strlen($bytes))));
            if ($chunk === false || $chunk === '') {
                break;
            }
            $bytes .= $chunk;
            if (!$checked && strlen($bytes) >= min($want, self::PDF_HEADER_WINDOW)) {
                if (!str_contains(substr($bytes, 0, self::PDF_HEADER_WINDOW), '%PDF-')) {
                    return null;
                }
                $checked = true;
            }
        }
        if (strlen($bytes) < $want) {
            throw new \RuntimeException('the storage delivered fewer bytes than the file has');
        }
        return $bytes;
    }
}
