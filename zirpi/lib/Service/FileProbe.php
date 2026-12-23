<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Zirpi\Service;

use OCA\Zirpi\AppInfo\Application;
use OCP\App\IAppManager;
use OCP\Files\File;
use OCP\ICache;
use OCP\ICacheFactory;
use Throwable;

/**
 * Whether a file holds an invoice, and of which format: the file list asks
 * before it offers the invoice view. The answer is kept per file version.
 */
final class FileProbe {
    /**
     * Probe answer for a file the server could not look into right now (the
     * storage failed, not the file). The file list asks again later instead
     * of taking it for "no invoice". Must stay in sync with PROBE_LATER in
     * src/probe.js.
     */
    public const PROBE_LATER = 'later';

    /** Probe answers are kept per file version (etag) for a week. */
    private const PROBE_TTL = 7 * 24 * 3600;

    private ?ICache $cache = null;

    public function __construct(
        private readonly IAppManager $appManager,
        private readonly ICacheFactory $cacheFactory,
        private readonly FailureLog $failures,
    ) {
    }

    /**
     * The format of a file for the probe: a Detector constant, or PROBE_LATER
     * when the storage could not be read right now.
     *
     * @param bool $downloadAllowed see DocumentPages::show(); a file that must not be shown
     *        is answered as "no invoice", so the action is not offered
     */
    public function format(File $file, bool $downloadAllowed): string {
        try {
            // Checked before the cache: the cache is per file, not per user
            // or per share.
            if (!$downloadAllowed) {
                return Detector::NONE;
            }
            // Every caller gets the same guard, also the share page of one
            // file: no type without invoices and no file over the limit is opened.
            if (!InvoiceFile::probeable(InvoiceSource::mimeOf($file->getMimeType(), $file->getName()), $file->getSize())) {
                return Detector::NONE;
            }
            // The app version is part of the key: an update that recognises
            // more files must not keep answering from the old version's cache.
            // ... and the type the file is read as: a rename can change it
            // (.p7m to .xsig) while Nextcloud keeps the etag.
            $key = $this->appManager->getAppVersion(Application::APP_ID) . ':' . $file->getId() . ':' . $file->getEtag()
                . ':' . InvoiceSource::mimeOf($file->getMimeType(), $file->getName());
            $cached = $this->withCache($file, static fn (ICache $cache): mixed => $cache->get($key));
            if (is_string($cached)) {
                return $cached;
            }
            $stream = $file->fopen('rb');
            if (!is_resource($stream)) {
                throw new \RuntimeException('file could not be opened');
            }
            try {
                $format = (new InvoiceSource())->probe(InvoiceSource::mimeOf($file->getMimeType(), $file->getName()), $stream, (int)$file->getSize());
            } finally {
                fclose($stream);
            }
        } catch (Throwable $storage) {
            // The storage failed, not the file: say so and do not remember
            // it, the file list asks again after a pause.
            $this->failures->log('Probing a file failed, answer not cached', $file, $storage, false);
            return self::PROBE_LATER;
        }
        $this->withCache($file, static fn (ICache $cache): bool => $cache->set($key, $format, self::PROBE_TTL));
        return $format;
    }

    /**
     * Uses the probe cache. It only saves work: when it fails, the answer is
     * worked out again, not lost.
     *
     * @param callable(ICache): mixed $use
     */
    private function withCache(File $file, callable $use): mixed {
        try {
            return $use($this->cache ??= $this->cacheFactory->createDistributed(Application::APP_ID . '-probe'));
        } catch (Throwable $failure) {
            $this->failures->log('The probe cache failed, going on without it', $file, $failure, false);
            return null;
        }
    }
}
