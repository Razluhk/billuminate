<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Zirpi\Controller;

use OCA\Zirpi\Service\DocumentPages;
use OCA\Zirpi\Service\FileProbe;
use OCA\Zirpi\Service\InvoiceFile;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Serves the invoice page that the viewer iframe points at, and the probe the
 * file list uses to decide whether to offer the "show e-invoice" action, for
 * the files of the logged-in user. Public share links have their own
 * controller (PublicDocumentController); the pages themselves come from
 * DocumentPages.
 *
 * @phpstan-import-type SummaryAnswer from DocumentPages
 */
final class DocumentController extends Controller {
    /** File ids per probe request; the file list asks per visible folder. */
    public const MAX_PROBE_IDS = 100;

    /**
     * Files per request for the table: each is read as a whole. The file list
     * asks again for the rest. Must stay in sync with MAX_TABLE_IDS in
     * src/table.js.
     */
    public const MAX_TABLE_IDS = 20;

    /** See FileProbe::PROBE_LATER. */
    public const PROBE_LATER = FileProbe::PROBE_LATER;

    public function __construct(
        string $appName,
        IRequest $request,
        private readonly IRootFolder $rootFolder,
        private readonly IUserSession $userSession,
        private readonly IL10N $l,
        private readonly DocumentPages $pages,
        private readonly FileProbe $probe,
    ) {
        parent::__construct($appName, $request);
    }

    /**
     * @return DataDisplayResponse<Http::STATUS_*, array{Content-Type: string}>
     */
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function show(string $fileId, string $theme = '', string $fields = '', string $version = ''): DataDisplayResponse {
        // A storage that fails while the file is looked up fails like one
        // that fails while its share is checked: the page says the file
        // could not be read, and opening it again may work.
        try {
            $file = $this->resolve($fileId, $this->userFolder(), $error);
            if ($file === null) {
                [$message, $status] = $error;
                return $this->pages->error($message, $status, $theme);
            }
            $allowed = $this->downloadAllowed($file);
        } catch (\Throwable) {
            return $this->pages->error($this->l->t('The file could not be read.'), Http::STATUS_NOT_FOUND, $theme);
        }
        // fields=1 shows the ids of the EN 16931 terms next to the labels;
        // version is the etag of the file as the viewer opened it.
        return $this->pages->show($file, $theme, $fields === '1', $allowed, $version);
    }

    /**
     * The invoice in a few lines of plain text, see DocumentPages::summary().
     * Asked for by the button below the invoice with the request token.
     *
     * @return JSONResponse<Http::STATUS_*, SummaryAnswer, array{}>
     */
    #[NoAdminRequired]
    #[UserRateLimit(limit: 60, period: 60)]
    public function summary(string $fileId, string $version = ''): JSONResponse {
        // As in show(): a failing storage is one answer, wherever it fails.
        try {
            $file = $this->resolve($fileId, $this->userFolder(), $error);
            if ($file === null) {
                return DocumentPages::noSummary($error[1]);
            }
            $allowed = $this->downloadAllowed($file);
        } catch (\Throwable) {
            return DocumentPages::noSummary(Http::STATUS_NOT_FOUND);
        }
        return $this->pages->summary($file, $allowed, $version);
    }

    /** See InvoiceFile::sharesAllowDownload(). */
    private function downloadAllowed(File $file): bool {
        return InvoiceFile::sharesAllowDownload($file);
    }

    /**
     * Which of the given files hold an invoice: {"formats": {"<id>": "<format>"}}
     * with a Detector format constant, or PROBE_LATER for a file that could
     * not be read right now. Unknown, foreign or unsupported ids are left out.
     *
     * The limit is far above what the file list asks for (one request at a
     * time, up to 100 files each); it only stops a client that loops.
     *
     * @return JSONResponse<Http::STATUS_OK, array{formats: \stdClass}, array{}>
     */
    #[NoAdminRequired]
    #[UserRateLimit(limit: 120, period: 60)]
    public function probe(string $ids = ''): JSONResponse {
        $formats = [];
        $list = self::validIds($ids, self::MAX_PROBE_IDS);
        // One user folder for the whole batch; setting it up is the costly
        // part of a lookup.
        $folder = $this->userFolder();
        foreach ($list as $id) {
            // A storage that fails for one file says nothing about the
            // others, and nothing about this one: it is asked about later.
            try {
                $file = $this->resolve($id, $folder, $ignored);
                if ($file === null) {
                    continue;
                }
                $allowed = $this->downloadAllowed($file);
            } catch (\Throwable) {
                $formats[$id] = self::PROBE_LATER;
                continue;
            }
            $formats[$id] = $this->probe->format($file, $allowed);
        }
        return new JSONResponse(['formats' => (object)$formats]);
    }

    /**
     * The given files as lines of a table (CSV): {"header": "...", "rows":
     * "...", "invoices": 3, "failed": 1, "skipped": 0}, see
     * DocumentPages::tableRows(). The header comes with every answer, for the
     * first of several; rows is empty when no file holds an invoice. The
     * numbers are the invoices in the table, the files with a line that says
     * why they are not, and the files without an invoice.
     *
     * @return JSONResponse<Http::STATUS_OK, array{header: string, rows: string, invoices: int, failed: int, skipped: int}, array{}>
     */
    #[NoAdminRequired]
    #[UserRateLimit(limit: 60, period: 60)]
    public function table(string $ids = ''): JSONResponse {
        $rows = '';
        $invoices = $failed = $skipped = 0;
        $folder = $this->userFolder();
        foreach (self::validIds($ids, self::MAX_TABLE_IDS) as $id) {
            // A storage that fails for one file must not take the others along.
            try {
                $file = $this->resolve($id, $folder, $ignored);
                [$lines, $count] = $file === null ? [$this->pages->tableGap(), 0] : $this->pages->tableRows($file, $this->downloadAllowed($file));
            } catch (\Throwable) {
                [$lines, $count] = [$this->pages->tableGap(), 0];
            }
            $rows .= $lines;
            $invoices += $count;
            $failed += $count === 0 && $lines !== '' ? 1 : 0;
            $skipped += $lines === '' ? 1 : 0;
        }
        return new JSONResponse(['header' => $this->pages->tableHeader(), 'rows' => $rows, 'invoices' => $invoices, 'failed' => $failed, 'skipped' => $skipped]);
    }

    /** @return list<string> the valid ids of a comma separated list, each once */
    private static function validIds(string $ids, int $max): array {
        return array_slice(array_values(array_unique(array_filter(explode(',', $ids), static fn (string $id): bool => DocumentPages::validId($id)))), 0, $max);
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
     * @param-out array{0: string, 1: Http::STATUS_*} $error
     */
    private function resolve(string $fileId, ?Folder $folder, mixed &$error): ?File {
        if (!DocumentPages::validId($fileId)) {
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
            if ($node instanceof File && InvoiceFile::isCandidate($node)) {
                return $node;
            }
        }
        $error = [$this->l->t('File not found.'), Http::STATUS_NOT_FOUND];
        return null;
    }
}
