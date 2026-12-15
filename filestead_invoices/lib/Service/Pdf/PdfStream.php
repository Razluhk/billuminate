<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\FilesteadInvoices\Service\Pdf;

/**
 * A stream object: its dictionary and where its data starts in the PDF. The
 * data itself stays in the file until PdfDocument::streamData() is asked for
 * it, so holding a stream costs nothing.
 */
final class PdfStream {
    public function __construct(
        public readonly PdfDict $dict,
        public readonly int $start,
    ) {
    }
}
