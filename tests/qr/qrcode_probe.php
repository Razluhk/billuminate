<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Compares QrCode::encode() module by module with reference symbols made by
 * the Python library qrcode (goldens.json: byte mode, error correction M, every
 * mask). Not segno: it appends a zero byte even when the data already ends on a
 * byte boundary, which still decodes but differs from ISO/IEC 18004 7.4.10.
 *
 * The mask chosen automatically is only checked for being one of the eight
 * reference symbols: the libraries weigh the penalty rules differently and
 * choose different masks, every one of which reads. auto_mask in goldens.json
 * is what qrcode chose, for information.
 *
 * Needs no ext-dom, so it runs in any PHP:
 *
 *   php tests/qr/qrcode_probe.php
 *
 * Prints one line per failure and a verdict; exit code 1 on any failure.
 */

declare(strict_types=1);

require __DIR__ . '/../../filestead_invoices/lib/Service/QrCode.php';

use OCA\FilesteadInvoices\Service\QrCode;

$cases = json_decode((string)file_get_contents(__DIR__ . '/goldens.json'), true, 512, JSON_THROW_ON_ERROR);
$failures = 0;
$checks = 0;

$fail = static function (string $message) use (&$failures): void {
    $failures++;
    echo "FAIL - {$message}\n";
};

foreach ($cases as $i => $case) {
    $data = base64_decode($case['data'], true);
    foreach ($case['masks'] as $mask => $expected) {
        $checks++;
        $got = QrCode::encode($data, (int)$mask);
        if ($got['version'] !== $case['version']) {
            $fail("case {$i} ({$case['bytes']} bytes) mask {$mask}: version {$got['version']}, expected {$case['version']}");
            continue;
        }
        if ($got['modules'] !== $expected) {
            $diff = 0;
            foreach ($expected as $r => $row) {
                for ($c = 0; $c < strlen($row); $c++) {
                    $diff += (int)(($got['modules'][$r][$c] ?? '?') !== $row[$c]);
                }
            }
            $fail("case {$i} ({$case['bytes']} bytes, version {$case['version']}) mask {$mask}: {$diff} modules differ");
        }
    }
    $checks++;
    $auto = QrCode::encode($data);
    if ($auto['modules'] !== ($case['masks'][(string)$auto['mask']] ?? null)) {
        $fail("case {$i}: the automatic choice (mask {$auto['mask']}) is not the reference symbol of that mask");
    }
}

$checks++;
try {
    QrCode::encode(str_repeat('x', QrCode::MAX_BYTES + 1));
    $fail('more than MAX_BYTES bytes is refused');
} catch (\InvalidArgumentException) {
}

echo $failures === 0 ? "all {$checks} checks passed\n" : "{$failures} of {$checks} check(s) failed\n";
exit($failures === 0 ? 0 : 1);
