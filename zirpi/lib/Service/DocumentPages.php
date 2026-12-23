<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Zirpi\Service;

use OCA\Zirpi\AppInfo\Application;
use OCA\Zirpi\Http\SandboxPolicy;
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
use OCP\IDateTimeZone;
use OCP\IL10N;
use OCP\IRequest;
use OCP\Lock\LockedException;
use Throwable;

/**
 * The invoice page, its summary and its line in a table, shared by the
 * controller for logged-in users and the one for public share links. Each
 * controller decides which file may be read and whether its content may be
 * shown; this class only turns that decision and the file into a response.
 *
 * Every page carries the sandbox policy, including the error pages, because
 * the document endpoints are reachable as a top level navigation.
 *
 * @phpstan-type SummaryAnswer array{text?: string, transfers?: list<array<string, mixed>>, table?: string, refusal?: string}
 */
final class DocumentPages {
    public function __construct(
        private readonly IRequest $request,
        private readonly IL10N $l,
        private readonly IAppManager $appManager,
        private readonly FailureLog $failures,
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
            InvoiceFile::checkReadable($file, $version);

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

            $loaded = InvoiceFile::load($file);
            $html = $renderer->renderAll($loaded['models'], ['name' => $file->getName(), 'embedded' => $loaded['embedded']], $theme, $showIds);
            (new OutputGuard())->check($html);
        } catch (ReaderException $refused) {
            return $this->refusal($renderer, $refused->reason, $theme);
        } catch (NotPermittedException | NotFoundException) {
            return $this->error($this->l->t('The file could not be read.'), Http::STATUS_NOT_FOUND, $theme);
        } catch (LockedException) {
            return $this->error($this->l->t('The file is in use at the moment and cannot be read.'), Http::STATUS_LOCKED, $theme);
        } catch (Throwable $failure) {
            $this->failures->log('Showing the e-invoice failed', $file, $failure);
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
     * @return JSONResponse<Http::STATUS_*, SummaryAnswer, array{}>
     */
    public function summary(File $file, bool $downloadAllowed, string $version = ''): JSONResponse {
        try {
            if (!$downloadAllowed) {
                return self::noSummary(Http::STATUS_FORBIDDEN);
            }
            InvoiceFile::checkReadable($file, $version);
            $models = InvoiceFile::load($file)['models'];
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
            $this->failures->log('Summing up the e-invoice failed', $file, $failure);
            return self::noSummary(Http::STATUS_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * An answer of summary() without a text.
     *
     * @param Http::STATUS_* $status
     *
     * @return JSONResponse<Http::STATUS_*, SummaryAnswer, array{}>
     */
    public static function noSummary(int $status): JSONResponse {
        return self::summaryAnswer([], $status);
    }

    /**
     * @param SummaryAnswer $data
     * @param Http::STATUS_* $status
     *
     * @return JSONResponse<Http::STATUS_*, SummaryAnswer, array{}>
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
     * an invoice that cannot be shown has a line with the reason, and so has
     * an empty file: it is what an interrupted upload leaves behind.
     *
     * @param bool $downloadAllowed see show()
     * @return array{0: string, 1: int} the lines, and how many invoices they hold
     */
    public function tableRows(File $file, bool $downloadAllowed): array {
        $table = new InvoiceTable($this->translator());
        $name = $file->getName();
        $failed = static fn (string $reason): array => [$table->failed($name, $reason), 0];
        try {
            if (!$downloadAllowed) {
                return $failed($this->l->t('This file was shared without permission to download it, so its content is not shown.'));
            }
            if ($file->getSize() === 0) {
                return $failed($this->l->t('The file is empty.'));
            }
            InvoiceFile::checkReadable($file, '');
            $models = InvoiceFile::load($file)['models'];
            return [$table->rows($name, $models), count($models)];
        } catch (ReaderException $refused) {
            return $refused->reason === ReaderException::NOT_INVOICE ? ['', 0] : $failed($this->refusalText($refused->reason)[0]);
        } catch (LockedException) {
            return $failed($this->l->t('The file is in use at the moment and cannot be read.'));
        } catch (NotPermittedException | NotFoundException) {
            return $failed($this->l->t('The file could not be read.'));
        } catch (Throwable $failure) {
            $this->failures->log('Putting the e-invoice into a table failed', $file, $failure);
            return $failed($this->l->t('The file could not be read.'));
        }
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
            InvoiceFile::REFUSAL_CHANGED => [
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
