<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Zirpi\Service;

use OCA\Zirpi\AppInfo\Application;
use OCP\Files\File;
use Psr\Log\LoggerInterface;
use Throwable;

/** Log entries about a file, without anything of its content. */
final class FailureLog {
    public function __construct(
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Logs a failure without the exception object: its trace can carry the
     * arguments of the readers, and those are the bytes of the invoice.
     */
    public function log(string $message, File $file, Throwable $failure, bool $asError = true): void {
        $context = [
            'app' => Application::APP_ID,
            'fileId' => $file->getId(),
            'failure' => $failure::class . ': ' . $failure->getMessage() . ' (' . basename($failure->getFile()) . ':' . $failure->getLine() . ')',
        ];
        $asError ? $this->logger->error($message, $context) : $this->logger->info($message, $context);
    }
}
