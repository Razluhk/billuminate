<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\FilesteadInvoices\Service\Pdf;

/** An indirect reference ("12 0 R"). The generation is parsed but never used. */
final class PdfRef {
    public function __construct(
        public readonly int $num,
        public readonly int $gen,
    ) {
    }
}
