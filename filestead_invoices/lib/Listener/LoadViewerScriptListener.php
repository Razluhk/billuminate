<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\FilesteadInvoices\Listener;

use OCA\FilesteadInvoices\AppInfo\Application;
use OCA\Files\Event\LoadAdditionalScriptsEvent;
use OCA\Viewer\Event\LoadViewer;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Util;

/**
 * Loads the viewer handler and the file action where the Viewer itself is
 * loaded: when the Files app renders (LoadAdditionalScriptsEvent) and when
 * another app asks for the Viewer (LoadViewer, dispatched only while the
 * Viewer app is enabled). Other pages, such as the login page or the
 * settings, do not get the script.
 *
 * Both events are registered by class name, which does not load the class;
 * a class that does not exist (Viewer app disabled) is never dispatched and
 * the instanceof checks below simply fail for it.
 *
 * @template-implements IEventListener<Event>
 */
final class LoadViewerScriptListener implements IEventListener {
    private static bool $loaded = false;

    public function handle(Event $event): void {
        if (!($event instanceof LoadViewer || $event instanceof LoadAdditionalScriptsEvent)) {
            return;
        }

        // Both events can fire for one page; the files only need to be queued once.
        if (self::$loaded) {
            return;
        }
        self::$loaded = true;

        // Must run after the Viewer app, otherwise OCA.Viewer does not exist yet.
        Util::addScript(Application::APP_ID, 'main', 'viewer');
        Util::addStyle(Application::APP_ID, 'main');
    }
}
