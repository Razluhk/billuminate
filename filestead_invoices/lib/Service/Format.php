<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\FilesteadInvoices\Service;

/**
 * Display formatting of raw invoice values.
 *
 * Works on the decimal strings themselves, never through float, so an amount
 * is shown with exactly the digits the invoice carries (at least two
 * decimals for money, as in the KoSIT reference). A value that is not a
 * plain decimal is shown unchanged rather than guessed at.
 */
final class Format {
    public function __construct(
        private readonly bool $german,
    ) {
    }

    /** "1234.5" + "EUR" => "1.234,50 EUR" (German) or "1,234.50 EUR". */
    public function amount(?string $raw, ?string $currency = null): string {
        if ($raw === null || trim($raw) === '') {
            return '';
        }
        $number = $this->decimal($raw, 2);
        return $currency !== null && $currency !== '' ? "{$number} {$currency}" : $number;
    }

    /** A quantity or other decimal, with the decimals it has. */
    public function number(?string $raw): string {
        if ($raw === null || trim($raw) === '') {
            return '';
        }
        return $this->decimal($raw, 0);
    }

    /** "19" => "19,00 %". */
    public function percent(?string $raw): string {
        if ($raw === null || trim($raw) === '') {
            return '';
        }
        return $this->decimal($raw, 2) . ' %';
    }

    /** "2026-10-06" => "06.10.2026" in German; anything else unchanged. */
    public function date(?string $iso): string {
        if ($iso === null) {
            return '';
        }
        if ($this->german && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $iso, $m)) {
            return "{$m[3]}.{$m[2]}.{$m[1]}";
        }
        return $iso;
    }

    private function decimal(string $raw, int $minDecimals): string {
        if (!preg_match('/^\s*([+-]?)(\d*)(?:\.(\d*))?\s*$/D', $raw, $m) || ($m[2] === '' && ($m[3] ?? '') === '')) {
            return $raw;
        }
        $sign = $m[1] === '-' ? '-' : '';
        $int = ltrim($m[2], '0');
        $int = $int === '' ? '0' : $int;
        $frac = $m[3] ?? '';
        if (strlen($frac) < $minDecimals) {
            $frac = str_pad($frac, $minDecimals, '0');
        }
        [$group, $point] = $this->german ? ['.', ','] : [',', '.'];
        $grouped = ltrim(strrev(implode($group, str_split(strrev($int), 3))), $group);
        return $sign . $grouped . ($frac !== '' ? $point . $frac : '');
    }
}
