<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Reads the golden XR intermediate files (Saxon output of the KoSIT
 * stylesheets) and flattens them into "path = value" lines, the form in which
 * the reader's model is compared against them.
 */

declare(strict_types=1);

namespace FilesteadInvoicesTests;

final class Golden {
    public const XR_NS = 'urn:ce.eu:en16931:2017:xoev-de:kosit:standard:xrechnung-1';

    /**
     * Flattens one golden file.
     *
     * Path segments are the xr:id values (BT-/BG- numbers) from the root down.
     * A segment gets a 1-based index only when its id occurs more than once
     * among its siblings, so a single line item is "BG-25/BT-126" and the
     * second of two is "BG-25[2]/BT-126". Plain attributes (scheme_identifier,
     * mime_code, ...) become "path@name" lines. Values are raw text: no
     * trimming, no number or date formatting.
     *
     * @return array<string, string> path => value, in document order
     */
    public static function flattenFile(string $path): array {
        $xml = file_get_contents($path);
        if ($xml === false) {
            throw new \RuntimeException("cannot read {$path}");
        }
        $doc = new \DOMDocument();
        if (!$doc->loadXML($xml, LIBXML_NONET)) {
            throw new \RuntimeException("not well-formed: {$path}");
        }
        $root = $doc->documentElement;
        if ($root === null || $root->namespaceURI !== self::XR_NS || $root->localName !== 'invoice') {
            throw new \RuntimeException("not an XR invoice: {$path}");
        }
        $lines = [];
        self::walk($root, '', $lines);
        return $lines;
    }

    /** @param array<string, string> $lines */
    private static function walk(\DOMElement $parent, string $prefix, array &$lines): void {
        $children = [];
        $counts = [];
        foreach ($parent->childNodes as $child) {
            if (!$child instanceof \DOMElement) {
                continue;
            }
            $id = $child->getAttributeNS(self::XR_NS, 'id');
            if ($id === '') {
                throw new \RuntimeException("element {$child->nodeName} under '{$prefix}' has no xr:id");
            }
            $children[] = [$id, $child];
            $counts[$id] = ($counts[$id] ?? 0) + 1;
        }
        $seen = [];
        foreach ($children as [$id, $child]) {
            $seen[$id] = ($seen[$id] ?? 0) + 1;
            $segment = $counts[$id] > 1 ? "{$id}[{$seen[$id]}]" : $id;
            $path = $prefix === '' ? $segment : "{$prefix}/{$segment}";

            foreach ($child->attributes as $attr) {
                if ($attr->namespaceURI === self::XR_NS) {
                    continue;
                }
                $lines["{$path}@{$attr->localName}"] = $attr->value;
            }

            $hasElements = false;
            foreach ($child->childNodes as $grandchild) {
                if ($grandchild instanceof \DOMElement) {
                    $hasElements = true;
                    break;
                }
            }
            if ($hasElements) {
                self::walk($child, $path, $lines);
            } else {
                $lines[$path] = $child->textContent;
            }
        }
    }
}
