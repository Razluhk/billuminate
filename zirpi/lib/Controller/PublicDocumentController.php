<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Zirpi\Controller;

use OCA\Zirpi\Service\DocumentPages;
use OCA\Zirpi\Service\FileProbe;
use OCA\Zirpi\Service\InvoiceFile;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\PublicShareController;
use OCP\Constants;
use OCP\Files\File;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\IL10N;
use OCP\IRequest;
use OCP\ISession;
use OCP\Share\Exceptions\ShareNotFound;
use OCP\Share\IManager;
use OCP\Share\IShare;
use Throwable;

/**
 * The invoice page and the probe on a public share link (/s/<token>), for
 * people without an account: the tax adviser who got a link, for example.
 *
 * The core's PublicShareMiddleware runs before every method: it refuses when
 * link sharing is off, throttles wrong tokens (brute force protection), asks
 * isValidToken() and, for a share with a password, accepts only a browser
 * session that has entered it on the share page. Expired shares and shares of
 * owners who may no longer share by link are not found by the share manager.
 *
 * What is left to this class: the file must lie inside the shared node, the
 * share must grant read, and a share that hides the download shows no content
 * (the same rule as for users, see DocumentController::downloadAllowed()).
 */
final class PublicDocumentController extends PublicShareController {
    private ?IShare $share = null;

    public function __construct(
        string $appName,
        IRequest $request,
        ISession $session,
        private readonly IManager $shareManager,
        private readonly IL10N $l,
        private readonly DocumentPages $pages,
        private readonly FileProbe $probe,
    ) {
        parent::__construct($appName, $request, $session);
    }

    protected function getPasswordHash(): ?string {
        return $this->share()?->getPassword();
    }

    public function isValidToken(): bool {
        return $this->share() !== null;
    }

    protected function isPasswordProtected(): bool {
        return $this->share()?->getPassword() !== null;
    }

    /**
     * @return DataDisplayResponse<Http::STATUS_*, array{Content-Type: string}>
     */
    #[PublicPage]
    #[NoCSRFRequired]
    #[AnonRateLimit(limit: 60, period: 60)]
    public function show(string $token, string $fileId, string $theme = '', string $fields = '', string $version = ''): DataDisplayResponse {
        $share = $this->share();
        $file = $share === null ? null : $this->resolve($share, $fileId);
        if ($file === null) {
            return $this->pages->error($this->l->t('File not found.'), Http::STATUS_NOT_FOUND, $theme);
        }
        try {
            $allowed = self::downloadAllowed($share, $file);
        } catch (Throwable) {
            return $this->pages->error($this->l->t('The file could not be read.'), Http::STATUS_NOT_FOUND, $theme);
        }
        return $this->pages->show($file, $theme, $fields === '1', $allowed, $version);
    }

    /**
     * Same answer as DocumentController::summary(), for a file of this share.
     *
     * @return JSONResponse<Http::STATUS_*, array{text?: string, transfers?: list<array<string, mixed>>, refusal?: string}, array{}>
     */
    #[PublicPage]
    #[AnonRateLimit(limit: 60, period: 60)]
    public function summary(string $token, string $fileId, string $version = ''): JSONResponse {
        $share = $this->share();
        $file = $share === null ? null : $this->resolve($share, $fileId);
        if ($file === null) {
            return DocumentPages::noSummary(Http::STATUS_NOT_FOUND);
        }
        try {
            $allowed = self::downloadAllowed($share, $file);
        } catch (Throwable) {
            return DocumentPages::noSummary(Http::STATUS_NOT_FOUND);
        }
        return $this->pages->summary($file, $allowed, $version);
    }

    /**
     * Same answer as DocumentController::probe(), for files of this share.
     * The request token of the share page is required (no NoCSRFRequired).
     *
     * @return JSONResponse<Http::STATUS_OK, array{formats: \stdClass}, array{}>
     */
    #[PublicPage]
    #[AnonRateLimit(limit: 120, period: 60)]
    public function probe(string $token, string $ids = ''): JSONResponse {
        $share = $this->share();
        $formats = [];
        if ($share !== null) {
            $list = array_slice(array_unique(array_filter(explode(',', $ids), static fn (string $id): bool => DocumentPages::validId($id))), 0, DocumentController::MAX_PROBE_IDS);
            foreach ($list as $id) {
                // A lookup that failed (storage away for a moment) says nothing
                // about the file: "later", so that the browser asks again,
                // never the silence that it reads as "no invoice".
                try {
                    $file = $this->find($share, $id);
                } catch (Throwable) {
                    $formats[$id] = FileProbe::PROBE_LATER;
                    continue;
                }
                if ($file === null) {
                    continue;
                }
                try {
                    $allowed = self::downloadAllowed($share, $file);
                } catch (Throwable) {
                    $formats[$id] = FileProbe::PROBE_LATER;
                    continue;
                }
                $formats[$id] = $this->probe->format($file, $allowed);
            }
        }
        return new JSONResponse(['formats' => (object)$formats]);
    }

    /** The share behind the token: a link or mail share that is still valid. */
    private function share(): ?IShare {
        if ($this->share !== null) {
            return $this->share;
        }
        try {
            $share = $this->shareManager->getShareByToken($this->getToken());
        } catch (ShareNotFound) {
            return null;
        }
        if (!in_array($share->getShareType(), [IShare::TYPE_LINK, IShare::TYPE_EMAIL], true)) {
            return null;
        }
        return $this->share = $share;
    }

    /**
     * A share link with "hide download" (in older versions) or without the
     * "download" permission is view only, and so is a file below it that
     * reaches the sharer through a view-only share of someone else
     * (InvoiceFile::sharesAllowDownload()). The page shows every field of
     * the invoice as text that can be copied, so it would hand out exactly
     * what was withheld.
     */
    public static function downloadAllowed(IShare $share, File $file): bool {
        return !$share->getHideDownload()
            && $share->getAttributes()?->getAttribute('permissions', 'download') !== false
            && InvoiceFile::sharesAllowDownload($file);
    }

    /** The file behind an id, if it lies inside the shared node and is an XML or PDF; null also when the lookup failed. */
    private function resolve(IShare $share, string $fileId): ?File {
        try {
            return $this->find($share, $fileId);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * As resolve(), but a lookup that failed for another reason than a
     * missing or forbidden file throws, for the probe to tell the two apart.
     */
    private function find(IShare $share, string $fileId): ?File {
        if (!DocumentPages::validId($fileId) || ($share->getPermissions() & Constants::PERMISSION_READ) === 0) {
            return null;
        }
        try {
            $node = $share->getNode();
            if ($node instanceof File) {
                $file = $node->getId() === (int)$fileId ? $node : null;
            } else {
                // A share is a file or a folder (IShare::getNode). Searching
                // below the shared folder is what keeps the lookup inside the
                // share: an id from elsewhere is not found here.
                $found = $node->getFirstNodeById((int)$fileId);
                $file = $found instanceof File ? $found : null;
            }
        } catch (NotFoundException | NotPermittedException) {
            return null;
        }
        return $file !== null && InvoiceFile::isCandidate($file) ? $file : null;
    }
}
