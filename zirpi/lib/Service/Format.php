<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Zirpi\Service;

use OCA\Zirpi\Reader\XrMapper;

/**
 * Display formatting of raw invoice values.
 *
 * Works on the decimal strings themselves, never through float, so an amount
 * is shown with exactly the digits the invoice carries (at least two
 * decimals for money, as in the KoSIT reference). A value that is not a
 * plain decimal is shown unchanged rather than guessed at.
 */
final class Format {
    /**
     * Per language: digit group separator, decimal separator, and the date
     * pattern for d, m and Y (null keeps the ISO date of the invoice).
     * French groups with a narrow no-break space, as its typography wants.
     */
    private const STYLES = [
        'de' => ['.', ',', 'd.m.Y'],
        'fr' => ["\u{202F}", ',', 'd/m/Y'],
        'nl' => ['.', ',', 'd-m-Y'],
        'es' => ['.', ',', 'd/m/Y'],
        'it' => ['.', ',', 'd/m/Y'],
        'pl' => ["\u{00A0}", ',', 'd.m.Y'],
        'en' => [',', '.', null],
    ];

    /** @var array{0: non-empty-string, 1: string, 2: ?string} */
    private array $style;

    /** For the one thing that is said in words: a date that cannot be read. */
    private ?Translator $tr = null;

    /** German or English formatting; forLanguage() knows more languages. */
    public function __construct(bool $german) {
        $this->style = self::STYLES[$german ? 'de' : 'en'];
    }

    /**
     * The formatting of a Nextcloud language code ("fr", "nl_BE", "de_DE");
     * a language without its own style is formatted the English way.
     */
    public static function forLanguage(string $language, ?Translator $tr = null): self {
        $format = new self(false);
        $format->tr = $tr;
        $format->style = self::STYLES[strtolower(substr($language, 0, 2))] ?? self::STYLES['en'];
        return $format;
    }

    /** "1234.5" + "EUR" => "1.234,50 EUR" (German), "1,234.50 EUR" (English). */
    public function amount(?string $raw, ?string $currency = null): string {
        if ($raw === null || trim($raw) === '') {
            return '';
        }
        $number = $this->decimal($raw, 2);
        return $currency !== null && $currency !== '' ? "{$number} {$currency}" : $number;
    }

    /**
     * What stands between the groups of three digits ("." in "1.234,50").
     *
     * @return non-empty-string
     */
    public function groupSeparator(): string {
        return $this->style[0];
    }

    /**
     * What separates the cells of a table (CSV) next to such numbers: a comma,
     * or a semicolon where the comma is taken by the decimals.
     */
    public function listSeparator(): string {
        return $this->style[1] === ',' ? ';' : ',';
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

    /**
     * "2026-10-06" => "06.10.2026" in German, "06/10/2026" in French; English
     * keeps ISO. A date the reader could not read is named as such, with the
     * value the invoice has.
     */
    public function date(?string $iso): string {
        if ($iso === null) {
            return '';
        }
        $pattern = $this->style[2];
        if ($pattern !== null && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $iso, $m)) {
            return strtr($pattern, ['d' => $m[3], 'm' => $m[2], 'Y' => $m[1]]);
        }
        if ($this->tr !== null && str_starts_with($iso, XrMapper::UNREADABLE_DATE)) {
            $value = substr($iso, strlen(XrMapper::UNREADABLE_DATE));
            return $this->tr->t('Unreadable date: "%s"', [str_ends_with($value, '".') ? substr($value, 0, -2) : $value]);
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
        [$group, $point] = $this->style;
        // A separator before every full group of three digits from the right;
        // the separator is inserted as it is, so a multibyte one stays whole.
        $grouped = preg_replace('/\B(?=(\d{3})+(?!\d))/', $group, $int) ?? $int;
        return $sign . $grouped . ($frac !== '' ? $point . $frac : '');
    }
}
