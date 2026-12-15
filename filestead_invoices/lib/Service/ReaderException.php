<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\FilesteadInvoices\Service;

/**
 * Why a file cannot be shown. The reason is a fixed code, so the error page in
 * the sandbox can say something precise without echoing parser messages that
 * may contain fragments of the foreign file.
 */
final class ReaderException extends \RuntimeException {
    /** The file or the embedded XML exceeds the size limit. */
    public const TOO_LARGE = 'too_large';
    /** Not well-formed XML, or a PDF the parser cannot read. */
    public const MALFORMED = 'malformed';
    /** The XML declares a DOCTYPE; refused outright (XXE, entity expansion). */
    public const DOCTYPE = 'doctype';
    /** ZUGFeRD 1.0 (CrossIndustryDocument), recognised but not shown. */
    public const OLD_FORMAT = 'old_format';
    /** Neither UBL invoice/credit note nor CII invoice, or a PDF without one. */
    public const NOT_INVOICE = 'not_invoice';

    public function __construct(
        public readonly string $reason,
        string $message = '',
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message === '' ? $reason : $message, 0, $previous);
    }
}
