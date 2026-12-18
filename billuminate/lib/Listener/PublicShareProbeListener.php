<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Billuminate\Listener;

use OCA\Billuminate\AppInfo\Application;
use OCA\Billuminate\Controller\PublicDocumentController;
use OCA\Billuminate\Service\DocumentPages;
use OCA\Files_Sharing\Event\BeforeTemplateRenderedEvent;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Files\File;
use Throwable;

/**
 * A public link to one file: the share page opens that file at once with
 * its default action, before the file list could ask whether it holds an
 * invoice. So the answer for the shared file comes with the page, as the
 * initial state "share-probe" ({fileId, format}); the file action then knows
 * it on its first look and takes the click from the Text app. A link to a
 * folder needs nothing: its files are opened by a click, after the probe.
 *
 * Registered by class name, like the other listeners: without the sharing
 * app the event never fires.
 *
 * @template-implements IEventListener<Event>
 */
final class PublicShareProbeListener implements IEventListener {
    public function __construct(
        private readonly IInitialState $initialState,
        private readonly DocumentPages $pages,
    ) {
    }

    public function handle(Event $event): void {
        // Only the share view itself: the same event renders the password
        // page of a protected share (another scope), which must not tell
        // anything about the file before the password was given.
        if (!($event instanceof BeforeTemplateRenderedEvent) || $event->getScope() !== null) {
            return;
        }
        try {
            $share = $event->getShare();
            $node = $share->getNode();
            if (!($node instanceof File)) {
                return;
            }
            // Probed under the same rules as the probe endpoint of the share:
            // a file that must not be shown is answered as no invoice.
            $format = $this->pages->probe($node, PublicDocumentController::downloadAllowed($share, $node));
        } catch (Throwable) {
            // The page works without the answer; the file list then asks itself.
            return;
        }
        if ($format === DocumentPages::PROBE_LATER) {
            return;
        }
        $this->initialState->provideInitialState('share-probe', ['fileId' => (string)$node->getId(), 'format' => $format]);
    }
}
