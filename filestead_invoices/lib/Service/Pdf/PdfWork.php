<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\FilesteadInvoices\Service\Pdf;

use OCA\FilesteadInvoices\Service\ReaderException;

/**
 * What the tokenizer has looked at so far in one document, shared by the
 * parser of the file and the parsers of its object streams.
 *
 * The per-object caps bound memory, but every object on the path may use them
 * in full, so a hostile name tree with a thousand large objects would still
 * cost a thousand times the per-object work. These two counters bound the
 * sum, which is what makes the whole read linear in a fixed budget instead
 * of in what the file claims.
 */
final class PdfWork {
    /**
     * Tokens of all parsed objects together. Parsing is a PHP loop (about a
     * microsecond per token), so this keeps the worst case near half a
     * second. A real invoice PDF needs a few hundred; a name tree with a
     * thousand attachments about twenty thousand.
     */
    public const MAX_TOKENS = 500_000;

    /**
     * Bytes the tokenizer scans in all parts of the document together (whitespace
     * runs, strings, names, xref tables). Scanning is native-speed, so the
     * limit can be far larger than the token limit; it exists to stop a file
     * whose objects are mostly padding or long strings.
     */
    public const MAX_BYTES = 64 * 1024 * 1024;

    private int $tokens = 0;
    private int $bytes = 0;

    /** @throws ReaderException TOO_LARGE once either budget is used up */
    public function token(int $bytes = 1): void {
        if (++$this->tokens > self::MAX_TOKENS) {
            throw new ReaderException(ReaderException::TOO_LARGE, 'PDF needs too many tokens to read');
        }
        $this->bytes($bytes);
    }

    /** @throws ReaderException TOO_LARGE once the byte budget is used up */
    public function bytes(int $bytes): void {
        $this->bytes += $bytes;
        if ($this->bytes > self::MAX_BYTES) {
            throw new ReaderException(ReaderException::TOO_LARGE, 'PDF needs too many bytes scanned to read');
        }
    }
}
