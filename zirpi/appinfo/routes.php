<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

return [
    'routes' => [
        [
            // The invoice page itself. Only ever loaded as the src of a
            // sandboxed iframe, but hardened for top level navigation too.
            'name' => 'document#show',
            'url' => '/document/{fileId}',
            'verb' => 'GET',
        ],
        [
            // The same invoice in a few lines of plain text, for copying.
            'name' => 'document#summary',
            'url' => '/document/{fileId}/summary',
            'verb' => 'GET',
        ],
        [
            // ?ids=1,2,3 => which of these files hold an e-invoice.
            'name' => 'document#probe',
            'url' => '/probe',
            'verb' => 'GET',
        ],
        [
            // ?ids=1,2,3 => these invoices as lines of a table (CSV).
            'name' => 'document#table',
            'url' => '/table',
            'verb' => 'GET',
        ],
        [
            // The first three on a public share link; the token is checked by
            // the core's PublicShareMiddleware before the controller runs.
            'name' => 'public_document#show',
            'url' => '/s/{token}/document/{fileId}',
            'verb' => 'GET',
        ],
        [
            'name' => 'public_document#summary',
            'url' => '/s/{token}/document/{fileId}/summary',
            'verb' => 'GET',
        ],
        [
            'name' => 'public_document#probe',
            'url' => '/s/{token}/probe',
            'verb' => 'GET',
        ],
    ],
];
