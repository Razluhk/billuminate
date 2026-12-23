<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Zirpi\Service;

use OCA\Zirpi\Model\InvoiceModel;
use OCP\Files\File;
use OCP\Files\NotFoundException;
use OCP\Files\Storage\ISharedStorage;

/**
 * What is asked about a file before its invoice is shown: may its content be
 * shown, can it hold an invoice, is it still the version that was opened. And
 * the way from the file to the invoices in it.
 */
final class InvoiceFile {
    /** The refusal reason when the file is no longer the version that was opened. */
    public const REFUSAL_CHANGED = 'changed';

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
     * What every answer with content of the file checks before it reads any.
     *
     * The viewer asks for the version it opened: printing and copying come
     * after the page, and must not take a file that was replaced meanwhile.
     *
     * @throws ReaderException
     */
    public static function checkReadable(File $file, string $version): void {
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
    public static function load(File $file): array {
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
}
