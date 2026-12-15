<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\FilesteadInvoices\AppInfo;

use OCA\FilesteadInvoices\Listener\LoadViewerScriptListener;
use OCA\Files\Event\LoadAdditionalScriptsEvent;
use OCA\Viewer\Event\LoadViewer;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

final class Application extends App implements IBootstrap {
    public const APP_ID = 'filestead_invoices';

    public function __construct(array $urlParams = []) {
        parent::__construct(self::APP_ID, $urlParams);
    }

    public function register(IRegistrationContext $context): void {
        // The events the Viewer app listens to itself; see the listener.
        $context->registerEventListener(LoadAdditionalScriptsEvent::class, LoadViewerScriptListener::class);
        $context->registerEventListener(LoadViewer::class, LoadViewerScriptListener::class);
    }

    public function boot(IBootContext $context): void {
    }
}
