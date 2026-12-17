<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Billuminate\Service;

/**
 * Second lock before delivery: the finished page is parsed again and must
 * consist only of the elements and attributes the renderer itself writes.
 *
 * The renderer escapes every foreign value, so this check never fires in
 * normal operation. It exists for the day a code change forgets an escape:
 * then the page is refused instead of delivered. Unlike a sanitizer it does
 * not repair anything, it only says yes or no, which keeps it small enough
 * to trust.
 */
final class OutputGuard {
    private const ELEMENTS = [
        'html', 'head', 'meta', 'title', 'style', 'body', 'header', 'nav', 'main', 'section',
        'h1', 'h2', 'h3', 'p', 'div', 'span', 'a', 'br', 'dl', 'dt', 'dd', 'mark', 'details', 'summary',
        'table', 'thead', 'tbody', 'tr', 'th', 'td',
    ];

    private const ATTRIBUTES = ['class', 'id', 'href', 'lang', 'charset', 'name', 'content', 'scope', 'aria-label', 'aria-hidden', 'data-label', 'open'];

    /** @throws \RuntimeException naming the first offending construct */
    public function check(string $html): void {
        // Cheap textual tripwires first; they also cover what a parser might
        // normalise away. Only tag openings: escaped invoice text never
        // contains a raw "<", while words like "javascript:" may legitimately
        // appear in it and are harmless as text.
        foreach (['<script', '<iframe', '<object', '<embed', '<link', '<img', '<form', '<svg', '<base'] as $needle) {
            if (stripos($html, $needle) !== false) {
                throw new \RuntimeException("output contains {$needle}");
            }
        }

        $doc = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            // The page declares utf-8 in a meta element; libxml honours it.
            $ok = $doc->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            libxml_clear_errors();
        } finally {
            libxml_use_internal_errors($previous);
        }
        if (!$ok) {
            throw new \RuntimeException('output does not parse');
        }

        $styles = 0;
        foreach ($doc->getElementsByTagName('*') as $el) {
            $tag = strtolower($el->nodeName);
            if (!in_array($tag, self::ELEMENTS, true)) {
                throw new \RuntimeException("element <{$tag}> is not allowed");
            }
            if ($tag === 'style' && ++$styles > 1) {
                throw new \RuntimeException('more than one style element');
            }
            foreach ($el->attributes ?? [] as $attr) {
                $name = strtolower($attr->nodeName);
                if (!in_array($name, self::ATTRIBUTES, true)) {
                    throw new \RuntimeException("attribute {$name} on <{$tag}> is not allowed");
                }
                if ($name === 'href' && !str_starts_with($attr->nodeValue ?? '', '#')) {
                    throw new \RuntimeException('link to outside the page');
                }
            }
        }
    }
}
