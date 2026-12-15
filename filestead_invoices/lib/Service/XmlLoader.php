<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\FilesteadInvoices\Service;

/**
 * The one place where foreign XML becomes a DOM.
 *
 * Every invoice is untrusted input: size is capped, a DOCTYPE is refused
 * before the DOM parser sees the document, and the parser runs without
 * network access, without DTD loading and without entity substitution.
 */
final class XmlLoader {
    public const MAX_XML_BYTES = 20 * 1024 * 1024;

    /**
     * Elements one invoice may have. The size limit alone does not bound the
     * work: 20 MB of minimal elements are millions of nodes, and the reader
     * builds its model from every one of them. An invoice with 5000 lines,
     * the most the page shows, has about 200 000 elements; this leaves room
     * above that. Measured with the largest admitted document: about 4 s, and
     * a peak of 140 MB on PHP 8.4 but 290 MB on PHP 8.2 and 8.3 (their DOM
     * objects are twice as heavy), which stays below the memory_limit
     * Nextcloud recommends (512 MB).
     */
    public const MAX_XML_ELEMENTS = 250000;

    public function __construct(
        private readonly Detector $detector = new Detector(),
    ) {
    }

    /**
     * @return array{0: \DOMDocument, 1: string} the document and its format (Detector constant)
     * @throws ReaderException
     */
    public function load(string $xml): array {
        if (strlen($xml) > self::MAX_XML_BYTES) {
            throw new ReaderException(ReaderException::TOO_LARGE, 'XML exceeds the size limit');
        }
        // Refuses a DOCTYPE in the prolog; the root decides the format.
        $format = $this->detector->detect($xml);

        $previous = libxml_use_internal_errors(true);
        try {
            $doc = new \DOMDocument();
            $ok = $doc->loadXML($xml, LIBXML_NONET);
            libxml_clear_errors();
        } finally {
            libxml_use_internal_errors($previous);
        }
        if (!$ok || $doc->documentElement === null) {
            throw new ReaderException(ReaderException::MALFORMED, 'XML is not well-formed');
        }
        // Second lock: whatever the pull parser saw, a DOM with a doctype is refused.
        if ($doc->doctype !== null) {
            throw new ReaderException(ReaderException::DOCTYPE);
        }
        // One walk over the tree; everything after this is bounded by the count.
        if ($doc->getElementsByTagName('*')->length > self::MAX_XML_ELEMENTS) {
            throw new ReaderException(ReaderException::TOO_LARGE, 'XML has more elements than the reader accepts');
        }
        return [$doc, $format];
    }
}
