<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Zirpi\Rendering;

/**
 * The style rules that name the invoice beside the page number on paper, so
 * that a loose second sheet still says where it belongs. The first page has
 * the number in its title and keeps its footer; so does every page in a
 * browser that does not know page margins.
 *
 * The only way to write into a page margin is a CSS string, and the number is
 * text of a foreign file. Everything but plain letters, digits and spaces is
 * therefore written as a CSS escape: no quote, backslash, line break or "</"
 * of the file can appear in the style sheet, whatever it contains.
 */
final class PrintFooter {
    /** Longer numbers are cut: the footer has one line for all of it. */
    private const MAX_LENGTH = 40;

    private const PAGES = 'counter(page) "  /  " counter(pages)';

    /**
     * The number as the footer shows it: one line of visible characters, cut
     * at MAX_LENGTH. Empty when nothing visible is left.
     */
    public static function number(?string $number): string {
        $text = mb_scrub((string)$number, 'UTF-8');
        // Control and direction characters as well as every kind of space.
        $text = trim(preg_replace('/[\p{C}\p{Z}\s]+/u', ' ', $text) ?? '');
        return mb_strlen($text, 'UTF-8') > self::MAX_LENGTH
            ? rtrim(mb_substr($text, 0, self::MAX_LENGTH - 1, 'UTF-8')) . "\u{2026}"
            : $text;
    }

    /**
     * @param list<string> $labels what to call each invoice of the file
     *        ("Invoice RE-42"), in the order of the page; empty for one
     *        without a number
     */
    public static function css(array $labels): string {
        $css = '';
        foreach ($labels as $i => $label) {
            if ($label === '') {
                continue;
            }
            // Several invoices of one file: each has its own kind of page.
            $name = count($labels) === 1 ? '' : 'invoice-' . ($i + 1);
            if ($name !== '') {
                $css .= '@media print{.invoice:nth-child(' . ($i + 1) . "){page:{$name}}}\n";
            }
            $css .= "@page {$name}{@bottom-right{content:" . self::string($label) . ' "   " "\B7" "   " ' . self::PAGES . "}}\n"
                . "@page {$name}:first{@bottom-right{content:" . self::PAGES . "}}\n";
        }
        return $css === '' ? '' : "\n" . $css;
    }

    /** Any text as a CSS string. */
    private static function string(string $text): string {
        $escaped = preg_replace_callback(
            '/[^A-Za-z0-9 ]/u',
            // Six digits, and the space that ends an escape and belongs to it.
            static fn (array $char): string => sprintf('\\%06X ', mb_ord($char[0], 'UTF-8')),
            $text,
        );
        return '"' . ($escaped ?? '') . '"';
    }
}
