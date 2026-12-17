<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Billuminate\Controller;

use OCA\Billuminate\AppInfo\Application;
use OCA\Billuminate\Http\SandboxPolicy;
use OCA\Billuminate\Service\Detector;
use OCA\Billuminate\Service\HtmlRenderer;
use OCA\Billuminate\Service\InvoiceSource;
use OCA\Billuminate\Service\OutputGuard;
use OCA\Billuminate\Service\ReaderException;
use OCA\Billuminate\Service\Translator;
use OCP\App\IAppManager;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\EmptyContentSecurityPolicy;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\Files\Storage\ISharedStorage;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\Lock\LockedException;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Serves the invoice page that the viewer iframe points at, and the probe the
 * file list uses to decide whether to offer the "show e-invoice" action.
 *
 * Every page of this controller carries the sandbox policy, including the
 * error pages, because the document endpoint is reachable as a top level
 * navigation.
 */
final class DocumentController extends Controller {
    /** File ids per probe request; the file list asks per visible folder. */
    public const MAX_PROBE_IDS = 100;

    /**
     * Probe answer for a file the server could not look into right now (the
     * storage failed, not the file). The file list asks again later instead
     * of taking it for "no invoice". Must stay in sync with PROBE_LATER in
     * src/probe.js.
     */
    public const PROBE_LATER = 'later';

    /** Probe answers are kept per file version (etag) for a week. */
    private const PROBE_TTL = 7 * 24 * 3600;

    private ?ICache $probeCache = null;

    public function __construct(
        string $appName,
        IRequest $request,
        private readonly IRootFolder $rootFolder,
        private readonly IUserSession $userSession,
        private readonly IL10N $l,
        private readonly IAppManager $appManager,
        private readonly ICacheFactory $cacheFactory,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct($appName, $request);
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function show(string $fileId, string $theme = '', string $fields = ''): DataDisplayResponse {
        $renderer = new HtmlRenderer($this->translator());
        // fields=1 shows the ids of the EN 16931 terms next to the labels.
        $showIds = $fields === '1';
        if (!HtmlRenderer::isKnownTheme($theme)) {
            $theme = HtmlRenderer::THEME_LIGHT;
        }

        $file = $this->resolve($fileId, $this->userFolder(), $error);
        if ($file === null) {
            [$message, $status] = $error;
            return $this->page($renderer->renderError($this->l->t('E-invoice'), $message, $theme), $status);
        }

        // Whatever the storage or the readers throw from here on, this
        // endpoint answers with the sandbox headers on: a framework error
        // page here would be a page of our own origin without them. That
        // includes the storage calls, which can fail on a locked file or an
        // external storage that is offline.
        try {
            if (!$this->downloadAllowed($file)) {
                return $this->page($renderer->renderError(
                    $this->l->t('E-invoice'),
                    $this->l->t('This file was shared without permission to download it, so its content is not shown.'),
                    $theme,
                ), Http::STATUS_FORBIDDEN);
            }
            if ($file->getSize() > InvoiceSource::maxBytes(InvoiceSource::mimeOf($file->getMimeType(), $file->getName()))) {
                return $this->refusal($renderer, ReaderException::TOO_LARGE, $theme);
            }

            // The page is a pure function of the file version, the app version,
            // the language, the theme and the field ids; an unchanged file is
            // answered with 304.
            $etag = sha1(implode("\0", [
                $file->getEtag(),
                (string)$file->getId(),
                $theme,
                $showIds ? 'ids' : '',
                $this->appManager->getAppVersion(Application::APP_ID),
                $this->l->getLanguageCode(),
            ]));
            if (str_contains($this->request->getHeader('If-None-Match'), $etag)) {
                return $this->page('', Http::STATUS_NOT_MODIFIED, $etag);
            }

            $loaded = (new InvoiceSource())->load(InvoiceSource::mimeOf($file->getMimeType(), $file->getName()), $file->getContent());
            $html = $renderer->renderAll($loaded['models'], ['name' => $file->getName(), 'embedded' => $loaded['embedded']], $theme, $showIds);
            (new OutputGuard())->check($html);
        } catch (ReaderException $refused) {
            return $this->refusal($renderer, $refused->reason, $theme);
        } catch (NotPermittedException | NotFoundException) {
            return $this->page($renderer->renderError($this->l->t('E-invoice'), $this->l->t('The file could not be read.'), $theme), Http::STATUS_NOT_FOUND);
        } catch (LockedException) {
            return $this->page($renderer->renderError($this->l->t('E-invoice'), $this->l->t('The file is in use at the moment and cannot be read.'), $theme), Http::STATUS_LOCKED);
        } catch (Throwable $failure) {
            $this->logFailure('Showing the e-invoice failed', $file, $failure);
            return $this->page($renderer->renderError($this->l->t('E-invoice'), $this->l->t('This file could not be displayed.'), $theme), Http::STATUS_INTERNAL_SERVER_ERROR);
        }

        return $this->page($html, Http::STATUS_OK, $etag);
    }

    /**
     * The core's own view-only rule (ViewOnly in files_sharing): a file that
     * reaches this user through a share whose "download" permission was denied.
     * The page shows every field of the invoice as text that can be copied, so
     * it would hand out exactly what the sharer withheld.
     */
    private function downloadAllowed(File $file): bool {
        $storage = $file->getStorage();
        if (!$storage->instanceOfStorage(ISharedStorage::class)) {
            return true;
        }
        /** @var ISharedStorage $storage */
        return $storage->getShare()->getAttributes()?->getAttribute('permissions', 'download') !== false;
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
     * Which of the given files hold an invoice: {"formats": {"<id>": "<format>"}}
     * with a Detector format constant, or PROBE_LATER for a file that could
     * not be read right now. Unknown, foreign or unsupported ids are left out.
     *
     * The limit is far above what the file list asks for (one request at a
     * time, up to 100 files each); it only stops a client that loops.
     */
    #[NoAdminRequired]
    #[UserRateLimit(limit: 120, period: 60)]
    public function probe(string $ids = ''): JSONResponse {
        $formats = [];
        $list = array_slice(array_unique(array_filter(explode(',', $ids), static fn (string $id): bool => self::validId($id))), 0, self::MAX_PROBE_IDS);
        // One user folder for the whole batch; setting it up is the costly
        // part of a lookup.
        $folder = $this->userFolder();
        foreach ($list as $id) {
            $file = $this->resolve($id, $folder, $ignored);
            if ($file === null) {
                continue;
            }
            $formats[$id] = $this->probeFile($file);
        }
        return new JSONResponse(['formats' => (object)$formats]);
    }

    private function probeFile(File $file): string {
        $cache = $this->probeCache ??= $this->cacheFactory->createDistributed(Application::APP_ID . '-probe');
        try {
            // Not offered where the content must not be shown (see show()).
            // Checked before the cache: the cache is per file, not per user.
            if (!$this->downloadAllowed($file)) {
                return Detector::NONE;
            }
            // The app version is part of the key: an update that recognises
            // more files must not keep answering from the old version's cache.
            $key = $this->appManager->getAppVersion(Application::APP_ID) . ':' . $file->getId() . ':' . $file->getEtag();
            $cached = $cache->get($key);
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
        $cache->set($key, $format, self::PROBE_TTL);
        return $format;
    }

    /** The logged-in user's folder, or null without a user. */
    private function userFolder(): ?Folder {
        $user = $this->userSession->getUser();
        if ($user === null) {
            return null;
        }
        try {
            return $this->rootFolder->getUserFolder($user->getUID());
        } catch (NotFoundException | NotPermittedException) {
            return null;
        }
    }

    /**
     * The file behind an id, if this user may read it and it is an XML or PDF.
     *
     * @param ?Folder $folder the user's folder, null when nobody is logged in
     * @param mixed $error set to [message, status] when null is returned
     */
    private function resolve(string $fileId, ?Folder $folder, mixed &$error): ?File {
        if (!self::validId($fileId)) {
            $error = [$this->l->t('Invalid file reference.'), Http::STATUS_BAD_REQUEST];
            return null;
        }
        if ($folder === null) {
            $error = [$this->l->t('Login required.'), Http::STATUS_UNAUTHORIZED];
            return null;
        }
        // Resolving through the user folder is what limits the endpoint to
        // files this user may actually read.
        try {
            $nodes = $folder->getById((int)$fileId);
        } catch (NotFoundException | NotPermittedException) {
            $nodes = [];
        }
        foreach ($nodes as $node) {
            if ($node instanceof File && InvoiceSource::isCandidate(InvoiceSource::mimeOf($node->getMimeType(), $node->getName()))) {
                return $node;
            }
        }
        $error = [$this->l->t('File not found.'), Http::STATUS_NOT_FOUND];
        return null;
    }

    private static function validId(string $id): bool {
        return $id !== '' && strlen($id) <= 18 && ctype_digit($id) && $id[0] !== '0';
    }

    private function refusal(HtmlRenderer $renderer, string $reason, string $theme): DataDisplayResponse {
        // A refusal is a regular answer of this page, not a failed request:
        // 200, with the reason in a header for scripts and the smoke test.
        // A 4xx would show up as an error in the browser console every time
        // someone opens an old ZUGFeRD file.
        [$heading, $message] = match ($reason) {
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
                $this->l->t('This is a ZUGFeRD 1.0 invoice. Only XRechnung, Peppol BIS, ZUGFeRD 2, Factur-X and FatturaPA are displayed.'),
            ],
            ReaderException::NOT_INVOICE => [
                $this->l->t('No e-invoice'),
                $this->l->t('The file contains no XRechnung, Peppol BIS, ZUGFeRD 2, Factur-X or FatturaPA invoice.'),
            ],
            default => [
                $this->l->t('File not readable'),
                $this->l->t('The file is damaged or incomplete and cannot be read. For your IT: the XML is not well-formed, or the PDF or the signed file (.p7m) cannot be opened.'),
            ],
        };
        $response = $this->page($renderer->renderError($heading, $message, $theme), Http::STATUS_OK);
        $response->addHeader('X-ERechnung-Refusal', $reason);
        return $response;
    }

    private function translator(): Translator {
        return new Translator(
            fn (string $text, array $params): string => $this->l->t($text, $params),
            $this->l->getLanguageCode(),
        );
    }

    private function page(string $body, int $statusCode, ?string $etag = null): DataDisplayResponse {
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
