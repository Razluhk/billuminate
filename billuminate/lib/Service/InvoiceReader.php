<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Billuminate\Service;

use OCA\Billuminate\Model\InvoiceModel;
use OCA\Billuminate\Reader\CiiReader;
use OCA\Billuminate\Reader\UblReader;

/**
 * Invoice XML in, EN 16931 model out: loads safely, decides the syntax by the
 * root element and hands the document to the matching reader.
 */
final class InvoiceReader {
    public function __construct(
        private readonly XmlLoader $loader = new XmlLoader(),
    ) {
    }

    /** @throws ReaderException */
    public function read(string $xml): InvoiceModel {
        [$doc, $format] = $this->loader->load($xml);
        $reader = match ($format) {
            Detector::UBL_INVOICE => new UblReader(false),
            Detector::UBL_CREDITNOTE => new UblReader(true),
            Detector::CII => new CiiReader(),
            Detector::ZUGFERD1 => throw new ReaderException(ReaderException::OLD_FORMAT),
            default => throw new ReaderException(ReaderException::NOT_INVOICE),
        };
        return $reader->read($doc, $format);
    }
}
