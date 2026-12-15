<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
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
            // ?ids=1,2,3 => which of these files hold an e-invoice.
            'name' => 'document#probe',
            'url' => '/probe',
            'verb' => 'GET',
        ],
    ],
];
