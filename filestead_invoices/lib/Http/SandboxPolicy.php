<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Self-contained on purpose: this app shares no code with other apps.
 */

declare(strict_types=1);

namespace OCA\FilesteadInvoices\Http;

/**
 * The policy that makes serving the invoice page from our own domain safe.
 *
 * It is emitted as a raw header, not through Nextcloud's policy object, for two
 * reasons. The policy object cannot express `sandbox` at all, and
 * CSPMiddleware::afterController merges any policy that is not exactly an
 * EmptyContentSecurityPolicy into the default policy, which would silently
 * loosen ours. Response::getHeaders() merges explicitly set headers over the
 * generated one, so the raw header is the value that reaches the browser.
 *
 * `sandbox` without allow-scripts and without allow-same-origin puts the
 * document into an opaque origin: no scripts, no cookies, no localStorage, no
 * access to the embedding page. Unlike the iframe sandbox attribute it also
 * holds when the endpoint is opened as a top level navigation.
 */
final class SandboxPolicy {
    /**
     * The sandbox tokens. Must stay in sync with IFRAME_SANDBOX in
     * src/InvoiceViewerComponent.js.
     *
     * Empty on purpose: the invoice page links to nothing outside itself, so
     * it needs not even allow-popups. allow-scripts and
     * allow-same-origin must never appear here.
     */
    public const SANDBOX_TOKENS = '';

    public static function header(): string {
        return implode('; ', [
            trim('sandbox ' . self::SANDBOX_TOKENS),
            // Nothing may be loaded from anywhere by default.
            "default-src 'none'",
            // The page's own embedded style sheet.
            "style-src 'unsafe-inline'",
            "img-src 'none'",
            "font-src 'none'",
            "frame-ancestors 'self'",
            "form-action 'none'",
            "base-uri 'none'",
        ]) . ';';
    }
}
