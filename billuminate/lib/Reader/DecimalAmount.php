<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Billuminate\Reader;

/**
 * Amounts as the invoice formats write them: decimal strings ("1496.00"),
 * added up exactly, without floating point and without PHP integers, so
 * neither size nor the number of decimals can overflow. Shared by the
 * readers and the page.
 */
final class DecimalAmount {
    /** The most digits, before and after the point together, an amount may have. */
    public const MAX_DIGITS = 64;

    /**
     * The amount in one canonical form, or null for text that is no decimal
     * amount. Every lexical form of xs:decimal is read: white space around
     * it (" 1496.00 "), a plus sign, no digit before the point (".50") or
     * none after it ("1."). The result has no plus sign, a digit before the
     * point and no point without digits after it ("0.50", "1"). More than
     * MAX_DIGITS digits are no amount either: no invoice needs them, and a
     * file must not make the sums slow.
     */
    public static function normalize(string $amount): ?string {
        $trimmed = trim($amount, " \t\n\r");
        if (strlen($trimmed) > self::MAX_DIGITS + 2 || preg_match('/^([+-]?)(\d*)(?:\.(\d*))?$/D', $trimmed, $m) !== 1 || $m[2] . ($m[3] ?? '') === '') {
            return null;
        }
        if (strlen($m[2] . ($m[3] ?? '')) > self::MAX_DIGITS) {
            return null;
        }
        $fraction = $m[3] ?? '';
        return ($m[1] === '-' ? '-' : '') . ($m[2] === '' ? '0' : $m[2]) . ($fraction === '' ? '' : '.' . $fraction);
    }

    /**
     * Exact sum of decimal strings. An empty entry stands for an absent
     * value and is left out; an entry that is no amount makes the sum
     * unknown (null), so that a value that could not be read never turns
     * into a total without it. Null as well when nothing is left.
     *
     * @param list<string> $amounts
     */
    public static function sum(array $amounts): ?string {
        $valid = [];
        foreach ($amounts as $amount) {
            if (trim($amount, " \t\n\r") === '') {
                continue;
            }
            $normal = self::normalize($amount);
            if ($normal === null) {
                return null;
            }
            $valid[] = $normal;
        }
        if ($valid === []) {
            return null;
        }
        if (count($valid) === 1) {
            return $valid[0];
        }
        $scale = max(array_map(static fn (string $a): int => strlen(explode('.', $a . '.')[1]), $valid));
        // The running total as a sign and a digit string in units of the smallest decimal.
        $negative = false;
        $total = '0';
        foreach ($valid as $a) {
            [$int, $frac] = explode('.', ltrim($a, '+-') . '.');
            $units = self::trimZeros($int . str_pad($frac, $scale, '0'));
            if ($units === '0') {
                continue;
            }
            $minus = $a[0] === '-';
            if ($minus === $negative) {
                $total = self::add($total, $units);
            } elseif (self::compare($total, $units) >= 0) {
                $total = self::subtract($total, $units);
            } else {
                $total = self::subtract($units, $total);
                $negative = $minus;
            }
        }
        $sign = $negative && $total !== '0' ? '-' : '';
        $digits = str_pad($total, $scale + 1, '0', STR_PAD_LEFT);
        return $scale === 0 ? $sign . $digits : $sign . substr($digits, 0, -$scale) . '.' . substr($digits, -$scale);
    }

    /** Whether the text is a decimal amount, with or without a sign and white space around it. */
    public static function isAmount(string $amount): bool {
        return self::normalize($amount) !== null;
    }

    /**
     * The amount with the opposite sign; null for text that is no amount.
     * "+500.00" and "500.00" both give "-500.00", "-500.00" gives "500.00".
     */
    public static function negate(string $amount): ?string {
        $normal = self::normalize($amount);
        if ($normal === null) {
            return null;
        }
        return $normal[0] === '-' ? substr($normal, 1) : '-' . $normal;
    }

    /**
     * Exact a - b; null when either is no amount, so that a value that could
     * not be read never turns into a result without it.
     */
    public static function difference(string $a, string $b): ?string {
        $minusB = self::negate($b);
        return $minusB === null || !self::isAmount($a) ? null : self::sum([$a, $minusB]);
    }

    /** Sum of two digit strings without leading zeros ("0" for zero). */
    private static function add(string $a, string $b): string {
        $length = max(strlen($a), strlen($b));
        $a = str_pad($a, $length, '0', STR_PAD_LEFT);
        $b = str_pad($b, $length, '0', STR_PAD_LEFT);
        $out = [];
        $carry = 0;
        for ($i = $length - 1; $i >= 0; $i--) {
            $digit = (int)$a[$i] + (int)$b[$i] + $carry;
            $out[] = $digit % 10;
            $carry = intdiv($digit, 10);
        }
        return self::trimZeros(($carry > 0 ? (string)$carry : '') . implode('', array_reverse($out)));
    }

    /** a - b of two digit strings, a not smaller than b. */
    private static function subtract(string $a, string $b): string {
        $b = str_pad($b, strlen($a), '0', STR_PAD_LEFT);
        $out = [];
        $borrow = 0;
        for ($i = strlen($a) - 1; $i >= 0; $i--) {
            $digit = (int)$a[$i] - (int)$b[$i] - $borrow;
            $borrow = $digit < 0 ? 1 : 0;
            $out[] = $digit + 10 * $borrow;
        }
        return self::trimZeros(implode('', array_reverse($out)));
    }

    /** -1, 0 or 1 for two digit strings without leading zeros. */
    private static function compare(string $a, string $b): int {
        return strlen($a) <=> strlen($b) ?: strcmp($a, $b) <=> 0;
    }

    private static function trimZeros(string $digits): string {
        $digits = ltrim($digits, '0');
        return $digits === '' ? '0' : $digits;
    }
}
