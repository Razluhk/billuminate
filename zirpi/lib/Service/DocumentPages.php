<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Zirpi\Service;

use OCA\Zirpi\AppInfo\Application;
use OCA\Zirpi\Http\SandboxPolicy;
use OCA\Zirpi\Model\InvoiceModel;
use OCA\Zirpi\Rendering\InvoiceTable;
use OCA\Zirpi\Rendering\Summary;
use OCA\Zirpi\Rendering\TransferForm;
use OCP\App\IAppManager;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\EmptyContentSecurityPolicy;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Files\File;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\Files\Storage\ISharedStorage;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IDateTimeZone;
use OCP\IL10N;
use OCP\IRequest;
use OCP\Lock\LockedException;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The invoice page and the probe answer for one file, shared by the
 * controller for logged-in users and the one for public share links. Each
 * controller decides which file may be read and whether its content may be
 * shown; this class only turns that decision and the file into a response.
 *
 * Every page carries the sandbox policy, including the error pages, because
 * the document endpoints are reachable as a top level navigation.
 */
final class DocumentPages {
    /**
     * Probe answer for a file the server could not look into right now (the
     * storage failed, not the file). The file list asks again later instead
     * of taking it for "no invoice". Must stay in sync with PROBE_LATER in
     * src/probe.js.
     */
    public const PROBE_LATER = 'later';

    /** The refusal reason when the file is no longer the version that was opened. */
    public const REFUSAL_CHANGED = 'changed';

    /** Probe answers are kept per file version (etag) for a week. */
    private const PROBE_TTL = 7 * 24 * 3600;

    private ?ICache $probeCache = null;

    public function __construct(
        private readonly IRequest $request,
        private readonly IL10N $l,
        private readonly IAppManager $appManager,
        private readonly ICacheFactory $cacheFactory,
        private readonly LoggerInterface $logger,
        private readonly IDateTimeZone $timeZone,
    ) {
    }

    public static function validId(string $id): bool {
        return $id !== '' && strlen($id) <= 18 && ctype_digit($id) && $id[0] !== '0';
    }

    /** The theme as asked for, or light for anything unknown. */
    public static function theme(string $theme): string {
        return HtmlRenderer::isKnownTheme($theme) ? $theme : HtmlRenderer::THEME_LIGHT;
    }

    /**
     * The core's view-only rule (ViewOnly in files_sharing), for the file and
     * every folder above it: a share on the way whose "download" permission
     * was denied makes the file view only. Checking the file's own storage
     * alone would miss a view-only share mounted inside another shared
     * folder, for example in a folder that is then shared by link.
     *
     * The page shows every field of the invoice as text that can be copied,
     * so it would hand out exactly what the sharer withheld.
     */
    public static function sharesAllowDownload(File $file): bool {
        $node = $file;
        // A path has at most a few dozen levels; the bound only guards
        // against a storage that reports itself as its own parent.
        for ($depth = 0; $depth < 256; $depth++) {
            $storage = $node->getStorage();
            if ($storage->instanceOfStorage(ISharedStorage::class)) {
                /** @var ISharedStorage $storage */
                if ($storage->getShare()->getAttributes()?->getAttribute('permissions', 'download') === false) {
                    return false;
                }
            }
            try {
                $parent = $node->getParent();
            } catch (NotFoundException) {
                return true;
            }
            if ($parent->getPath() === $node->getPath() || $parent->getPath() === '/') {
                return true;
            }
            $node = $parent;
        }
        return false;
    }

    /** Whether a file of this name and type can hold an invoice at all. */
    public static function isCandidate(File $file): bool {
        return InvoiceSource::isCandidate(InvoiceSource::mimeOf($file->getMimeType(), $file->getName()));
    }

    /**
     * Whether the probe may open a file of this type and size: a type that
     * can hold an invoice, not empty and within the size limit of the type.
     * Anything else is no invoice without reading a byte of it.
     */
    public static function probeable(string $mime, int|float $size): bool {
        return InvoiceSource::isCandidate($mime) && $size > 0 && $size <= InvoiceSource::maxBytes($mime);
    }

    /**
     * The invoice page of a file the caller has already found readable.
     *
     * @param bool $downloadAllowed false for a file shared without the right
     *        to download it: the page would hand out exactly what was withheld
     *
     * @return DataDisplayResponse<Http::STATUS_*, array{Content-Type: string}>
     */
    public function show(File $file, string $theme, bool $showIds, bool $downloadAllowed, string $version = ''): DataDisplayResponse {
        // The header says how far off the due date is, so the page depends
        // on the reader's date as well.
        $today = (new \DateTimeImmutable('now', $this->timeZone->getTimeZone()))->format('Y-m-d');
        $renderer = new HtmlRenderer($this->translator(), $today);
        $theme = self::theme($theme);

        // Whatever the storage or the readers throw from here on, this
        // endpoint answers with the sandbox headers on: a framework error
        // page here would be a page of our own origin without them. That
        // includes the storage calls, which can fail on a locked file or an
        // external storage that is offline.
        try {
            if (!$downloadAllowed) {
                return $this->error(
                    $this->l->t('This file was shared without permission to download it, so its content is not shown.'),
                    Http::STATUS_FORBIDDEN,
                    $theme,
                );
            }
            self::checkReadable($file, $version);

            // The page is a pure function of the file version, the app version,
            // the language, the theme, the field ids and the reader's date; an
            // unchanged file is answered with 304 on the same day.
            $etag = sha1(implode("\0", [
                $file->getEtag(),
                (string)$file->getId(),
                $theme,
                $showIds ? 'ids' : '',
                $this->appManager->getAppVersion(Application::APP_ID),
                $this->l->getLanguageCode(),
                $today,
                // The page names the file; a rename keeps the etag.
                $file->getName(),
            ]));
            if (str_contains($this->request->getHeader('If-None-Match'), $etag)) {
                return $this->page('', Http::STATUS_NOT_MODIFIED, $etag);
            }

            $loaded = self::load($file);
            $html = $renderer->renderAll($loaded['models'], ['name' => $file->getName(), 'embedded' => $loaded['embedded']], $theme, $showIds);
            (new OutputGuard())->check($html);
        } catch (ReaderException $refused) {
            return $this->refusal($renderer, $refused->reason, $theme);
        } catch (NotPermittedException | NotFoundException) {
            return $this->error($this->l->t('The file could not be read.'), Http::STATUS_NOT_FOUND, $theme);
        } catch (LockedException) {
            return $this->error($this->l->t('The file is in use at the moment and cannot be read.'), Http::STATUS_LOCKED, $theme);
        } catch (Throwable $failure) {
            $this->logFailure('Showing the e-invoice failed', $file, $failure);
            return $this->error($this->l->t('This file could not be displayed.'), Http::STATUS_INTERNAL_SERVER_ERROR, $theme);
        }

        return $this->page($html, Http::STATUS_OK, $etag);
    }

    /**
     * The invoice in a few lines of plain text, for the copy button, and the
     * fields of its transfers, for the panel that copies them one by one:
     * {"text": "...", "transfers": [...], "table": "..."}, see Summary,
     * TransferForm and InvoiceTable. Under
     * the same rules as the page. What cannot be shown has no
     * summary either and is answered like the page's refusals with 200 and
     * the reason, {"refusal": "changed"}; a forbidden download and a failure
     * have their status.
     *
     * @param bool $downloadAllowed see show()
     *
     * @return JSONResponse<Http::STATUS_*, array{text?: string, transfers?: list<array<string, mixed>>, refusal?: string}, array{}>
     */
    public function summary(File $file, bool $downloadAllowed, string $version = ''): JSONResponse {
        try {
            if (!$downloadAllowed) {
                return self::noSummary(Http::STATUS_FORBIDDEN);
            }
            self::checkReadable($file, $version);
            $models = self::load($file)['models'];
            $table = new InvoiceTable($this->translator());
            return self::summaryAnswer([
                'text' => (new Summary($this->translator()))->text($models),
                'transfers' => (new TransferForm($this->translator()))->forms($models),
                'table' => $table->header() . $table->rows($file->getName(), $models),
            ]);
        } catch (ReaderException $refused) {
            return self::summaryAnswer(['refusal' => $refused->reason]);
        } catch (NotPermittedException | NotFoundException) {
            return self::noSummary(Http::STATUS_NOT_FOUND);
        } catch (LockedException) {
            return self::noSummary(Http::STATUS_LOCKED);
        } catch (Throwable $failure) {
            $this->logFailure('Summing up the e-invoice failed', $file, $failure);
            return self::noSummary(Http::STATUS_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * An answer of summary() without a text.
     *
     * @param Http::STATUS_* $status
     *
     * @return JSONResponse<Http::STATUS_*, array{text?: string, transfers?: list<array<string, mixed>>, refusal?: string}, array{}>
     */
    public static function noSummary(int $status): JSONResponse {
        return self::summaryAnswer([], $status);
    }

    /**
     * @param array{text?: string, transfers?: list<array<string, mixed>>, refusal?: string} $data
     * @param Http::STATUS_* $status
     *
     * @return JSONResponse<Http::STATUS_*, array{text?: string, transfers?: list<array<string, mixed>>, refusal?: string}, array{}>
     */
    private static function summaryAnswer(array $data, int $status = Http::STATUS_OK): JSONResponse {
        return new JSONResponse($data, $status);
    }

    /** The first line of a table of invoices, see tableRows(). */
    public function tableHeader(): string {
        return (new InvoiceTable($this->translator()))->header();
    }

    /** The line for a file that could not be looked up. */
    public function tableGap(): string {
        return (new InvoiceTable($this->translator()))->failed('', $this->l->t('File not found.'));
    }

    /**
     * The lines of a file in a table of invoices (CSV), see InvoiceTable,
     * under the same rules as the page. A file without an invoice has none;
     * an invoice that cannot be shown has a line with the reason.
     *
     * @param bool $downloadAllowed see show()
     */
    public function tableRows(File $file, bool $downloadAllowed): string {
        $table = new InvoiceTable($this->translator());
        $name = $file->getName();
        try {
            if (!$downloadAllowed) {
                return $table->failed($name, $this->l->t('This file was shared without permission to download it, so its content is not shown.'));
            }
            self::checkReadable($file, '');
            return $table->rows($name, self::load($file)['models']);
        } catch (ReaderException $refused) {
            return $refused->reason === ReaderException::NOT_INVOICE ? '' : $table->failed($name, $this->refusalText($refused->reason)[0]);
        } catch (LockedException) {
            return $table->failed($name, $this->l->t('The file is in use at the moment and cannot be read.'));
        } catch (NotPermittedException | NotFoundException) {
            return $table->failed($name, $this->l->t('The file could not be read.'));
        } catch (Throwable $failure) {
            $this->logFailure('Putting the e-invoice into a table failed', $file, $failure);
            return $table->failed($name, $this->l->t('The file could not be read.'));
        }
    }

    /**
     * What every answer with content of the file checks before it reads any.
     *
     * The viewer asks for the version it opened: printing and copying come
     * after the page, and must not take a file that was replaced meanwhile.
     *
     * @throws ReaderException
     */
    private static function checkReadable(File $file, string $version): void {
        if (self::versionChanged($version, $file->getEtag())) {
            throw new ReaderException(self::REFUSAL_CHANGED);
        }
        if ($file->getSize() > InvoiceSource::maxBytes(InvoiceSource::mimeOf($file->getMimeType(), $file->getName()))) {
            throw new ReaderException(ReaderException::TOO_LARGE);
        }
    }

    /**
     * @return array{models: non-empty-list<InvoiceModel>, embedded: ?string}
     * @throws ReaderException
     */
    private static function load(File $file): array {
        return (new InvoiceSource())->load(InvoiceSource::mimeOf($file->getMimeType(), $file->getName()), $file->getContent());
    }

    /**
     * Whether the file is no longer the version the viewer opened. $asked is
     * the etag the viewer reported (WebDAV puts it in quotes), '' when it
     * reported none: then any version is the one to show.
     */
    public static function versionChanged(string $asked, string $current): bool {
        $asked = trim($asked, ' "');
        return $asked !== '' && $asked !== trim($current, ' "');
    }

    /**
     * An error page with the sandbox headers.
     *
     * @return DataDisplayResponse<Http::STATUS_*, array{Content-Type: string}>
     */
    public function error(string $message, int $status, string $theme): DataDisplayResponse {
        $renderer = new HtmlRenderer($this->translator());
        return $this->page($renderer->renderError($this->l->t('E-invoice'), $message, self::theme($theme)), $status);
    }

    /**
     * The format of a file for the probe: a Detector constant, or PROBE_LATER
     * when the storage could not be read right now.
     *
     * @param bool $downloadAllowed see show(); a file that must not be shown
     *        is answered as "no invoice", so the action is not offered
     */
    public function probe(File $file, bool $downloadAllowed): string {
        try {
            // Checked before the cache: the cache is per file, not per user
            // or per share.
            if (!$downloadAllowed) {
                return Detector::NONE;
            }
            // Every caller gets the same guard, also the share page of one
            // file: no type without invoices and no file over the limit is opened.
            if (!self::probeable(InvoiceSource::mimeOf($file->getMimeType(), $file->getName()), $file->getSize())) {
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
            $this->logFailure('Probing a file failed, answer not cached', $file, $storage, false);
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
            return $use($this->probeCache ??= $this->cacheFactory->createDistributed(Application::APP_ID . '-probe'));
        } catch (Throwable $failure) {
            $this->logFailure('The probe cache failed, going on without it', $file, $failure, false);
            return null;
        }
    }

    /**
     * Logs a failure without the exception object: its trace can carry the
     * arguments of the readers, and those are the bytes of the invoice.
     */
    private function logFailure(string $message, File $file, Throwable $failure, bool $asError = true): void {
        $context = [
            'app' => Application::APP_ID,
            'fileId' => $file->getId(),
            'failure' => $failure::class . ': ' . $failure->getMessage() . ' (' . basename($failure->getFile()) . ':' . $failure->getLine() . ')',
        ];
        $asError ? $this->logger->error($message, $context) : $this->logger->info($message, $context);
    }

    /**
     * @return DataDisplayResponse<Http::STATUS_*, array{Content-Type: string}>
     */
    private function refusal(HtmlRenderer $renderer, string $reason, string $theme): DataDisplayResponse {
        // A refusal is a regular answer of this page, not a failed request:
        // 200, with the reason in a header for scripts and the smoke test.
        // A 4xx would show up as an error in the browser console every time
        // someone opens an old ZUGFeRD file.
        [$heading, $message] = $this->refusalText($reason);
        $response = $this->page($renderer->renderError($heading, $message, $theme), Http::STATUS_OK);
        $response->addHeader('X-ERechnung-Refusal', $reason);
        return $response;
    }

    /** @return array{0: string, 1: string} a refusal in two words, and explained */
    private function refusalText(string $reason): array {
        return match ($reason) {
            ReaderException::TOO_LARGE => [
                $this->l->t('File too large'),
                $this->l->t('The file exceeds the size limit for display (XML 20 MB, PDF 50 MB).'),
            ],
            ReaderException::DOCTYPE => [
                $this->l->t('File refused'),
                $this->l->t('For safety reasons this file is not displayed. For your IT: the XML contains a DOCTYPE declaration, which e-invoices never need.'),
            ],
            ReaderException::OLD_FORMAT => [
                $this->l->t('Old ZUGFeRD format'),
                $this->l->t('This is a ZUGFeRD 1.0 invoice, an old format that is recognised but not displayed.'),
            ],
            self::REFUSAL_CHANGED => [
                $this->l->t('File changed'),
                $this->l->t('This file has changed since it was opened. Open it again to see the current version.'),
            ],
            ReaderException::NOT_INVOICE => [
                $this->l->t('No e-invoice'),
                $this->l->t('The file contains no e-invoice in a format the app reads (XRechnung, Peppol BIS, ZUGFeRD 2, Factur-X, FatturaPA, KSeF, ebInterface, Facturae).'),
            ],
            default => [
                $this->l->t('File not readable'),
                $this->l->t('The file is damaged or incomplete and cannot be read. For your IT: the XML is not well-formed, or the PDF or the signed file (.p7m) cannot be opened.'),
            ],
        };
    }

    private function translator(): Translator {
        return new Translator(
            fn (string $text, array $params): string => $this->l->t($text, $params),
            $this->l->getLanguageCode(),
        );
    }

    /**
     * @return DataDisplayResponse<Http::STATUS_*, array{Content-Type: string}>
     */
    private function page(string $body, int $statusCode, ?string $etag = null): DataDisplayResponse {
        // @phpstan-ignore argument.type (OCP types the status as a list of every HTTP code; ours are Http::STATUS_* constants)
        $response = new DataDisplayResponse($body, $statusCode, ['Content-Type' => 'text/html; charset=utf-8']);
        // The exact EmptyContentSecurityPolicy makes CSPMiddleware leave the
        // response alone; the explicit header then wins in Response::getHeaders().
        $response->setContentSecurityPolicy(new EmptyContentSecurityPolicy());
        $response->addHeader('Content-Security-Policy', SandboxPolicy::header());
        $response->addHeader('X-Content-Type-Options', 'nosniff');
        $response->addHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->addHeader('Referrer-Policy', 'no-referrer');
        if ($etag !== null) {
            $response->setETag($etag);
            $response->addHeader('Cache-Control', 'no-cache, private');
        } else {
            $response->addHeader('Cache-Control', 'no-store, private');
        }
        $response->addHeader('Content-Disposition', 'inline');
        return $response;
    }
}
