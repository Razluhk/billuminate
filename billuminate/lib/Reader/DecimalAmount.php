<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Billuminate\Reader;

/**
 * Amounts as the invoice formats write them: decimal strings ("1496.00"),
 * added up exactly, without floating point. Shared by the national readers.
 */
final class DecimalAmount {
    /**
     * Exact sum of decimal strings, without floating point; null for none.
     *
     * @param list<string> $amounts
     */
    public static function sum(array $amounts): ?string {
        $valid = array_values(array_filter($amounts, static fn (string $a): bool => preg_match('/^[+-]?\d+(\.\d+)?$/D', $a) === 1));
        if ($valid === []) {
            return null;
        }
        if (count($valid) === 1) {
            return $valid[0];
        }
        $scale = max(array_map(static fn (string $a): int => strlen(explode('.', $a . '.')[1]), $valid));
        $total = 0;
        foreach ($valid as $a) {
            $negative = $a[0] === '-';
            [$int, $frac] = explode('.', ltrim($a, '+-') . '.');
            $units = (int)($int . str_pad($frac, $scale, '0'));
            $total += $negative ? -$units : $units;
        }
        $sign = $total < 0 ? '-' : '';
        $digits = str_pad((string)abs($total), $scale + 1, '0', STR_PAD_LEFT);
        return $scale === 0 ? $sign . $digits : $sign . substr($digits, 0, -$scale) . '.' . substr($digits, -$scale);
    }

    /** Whether the text is a decimal amount, with or without a sign. */
    public static function isAmount(string $amount): bool {
        return preg_match('/^[+-]?\d+(\.\d+)?$/D', $amount) === 1;
    }

    /**
     * The amount with the opposite sign; null for text that is no amount.
     * "+500.00" and "500.00" both give "-500.00", "-500.00" gives "500.00".
     */
    public static function negate(string $amount): ?string {
        if (!self::isAmount($amount)) {
            return null;
        }
        return $amount[0] === '-' ? substr($amount, 1) : '-' . ltrim($amount, '+');
    }

    /**
     * Exact a - b; null when either is no amount, so that a value that could
     * not be read never turns into a result without it.
     */
    public static function difference(string $a, string $b): ?string {
        $minusB = self::negate($b);
        return $minusB === null || !self::isAmount($a) ? null : self::sum([$a, $minusB]);
    }
}
