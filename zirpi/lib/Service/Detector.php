<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Zirpi\Service;

/**
 * Tells from the root element which invoice syntax an XML file uses.
 *
 * Only the head of the file is read (the caller passes at most HEAD_BYTES),
 * with a pull parser that stops at the first element, so probing a large
 * unrelated XML file in Files costs next to nothing. A DOCTYPE is refused
 * before any element is reached: invoices never need one, and refusing it
 * closes external entities and entity expansion in one step.
 */
final class Detector {
    public const HEAD_BYTES = 64 * 1024;

    public const UBL_INVOICE = 'ubl-invoice';
    public const UBL_CREDITNOTE = 'ubl-creditnote';
    public const CII = 'cii';
    public const ZUGFERD1 = 'zugferd1';
    public const FATTURAPA = 'fatturapa';
    /** Polish KSeF structured invoice, logical structure FA(3). */
    public const KSEF = 'ksef';
    /** Austrian ebInterface 6.1. */
    public const EBINTERFACE = 'ebinterface';
    /** Spanish Facturae 3.2, 3.2.1 and 3.2.2. */
    public const FACTURAE = 'facturae';
    public const NONE = 'none';

    /** namespace URI => [local name, format] */
    private const ROOTS = [
        'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2' => ['Invoice', self::UBL_INVOICE],
        'urn:oasis:names:specification:ubl:schema:xsd:CreditNote-2' => ['CreditNote', self::UBL_CREDITNOTE],
        'urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100' => ['CrossIndustryInvoice', self::CII],
        'urn:ferd:CrossIndustryDocument:invoice:1p0' => ['CrossIndustryDocument', self::ZUGFERD1],
        'http://ivaservizi.agenziaentrate.gov.it/docs/xsd/fatture/v1.2' => ['FatturaElettronica', self::FATTURAPA],
        'http://crd.gov.pl/wzor/2025/06/25/13775/' => ['Faktura', self::KSEF],
        'http://www.ebinterface.at/schema/6p1/' => ['Invoice', self::EBINTERFACE],
        'http://www.facturae.gob.es/formato/Versiones/Facturaev3_2_2.xml' => ['Facturae', self::FACTURAE],
        'http://www.facturae.gob.es/formato/Versiones/Facturaev3_2_1.xml' => ['Facturae', self::FACTURAE],
        'http://www.facturae.es/Facturae/2009/v3.2/Facturae' => ['Facturae', self::FACTURAE],
    ];

    /**
     * @param string $head the first bytes of the file (the whole file is fine too)
     * @return string one of the format constants
     * @throws ReaderException DOCTYPE present
     */
    public function detect(string $head): string {
        return $this->detectIn($head) ?? self::NONE;
    }

    /**
     * The same, but null when $head ends before the root element: a long
     * comment may stand in front of it. More of the file can still tell.
     *
     * @throws ReaderException DOCTYPE present
     */
    public function detectIn(string $head): ?string {
        if (trim($head) === '') {
            return self::NONE;
        }
        $reader = new \XMLReader();
        // No LIBXML_DTDLOAD / LIBXML_NOENT: nothing outside the string is read.
        if (!@$reader->XML($head, null, LIBXML_NONET)) {
            return self::NONE;
        }
        try {
            while (@$reader->read()) {
                if ($reader->nodeType === \XMLReader::DOC_TYPE) {
                    throw new ReaderException(ReaderException::DOCTYPE);
                }
                if ($reader->nodeType === \XMLReader::ELEMENT) {
                    $root = self::ROOTS[$reader->namespaceURI] ?? null;
                    return ($root !== null && $root[0] === $reader->localName) ? $root[1] : self::NONE;
                }
            }
            return null;
        } finally {
            $reader->close();
        }
    }

    /** Whether the format is one the readers turn into a model. */
    public static function isReadable(string $format): bool {
        return in_array($format, [self::UBL_INVOICE, self::UBL_CREDITNOTE, self::CII, self::FATTURAPA, self::KSEF, self::EBINTERFACE, self::FACTURAE], true);
    }
}
