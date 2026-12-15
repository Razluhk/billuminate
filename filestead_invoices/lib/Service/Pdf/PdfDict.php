<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\FilesteadInvoices\Service\Pdf;

/**
 * A PDF dictionary. Arrays are plain PHP lists and names plain strings, so a
 * dictionary needs its own type to be told apart from an array.
 */
final class PdfDict {
    /** @param array<string|int, mixed> $items name => value (PHP turns numeric names into int keys) */
    public function __construct(
        public readonly array $items,
    ) {
    }

    public function get(string $key): mixed {
        return $this->items[$key] ?? null;
    }
}
