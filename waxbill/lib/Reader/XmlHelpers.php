<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Waxbill\Reader;

use OCA\Waxbill\Model\Node;

/**
 * What the readers of the national formats (FatturaPA, KSeF, ebInterface,
 * Facturae) share: element lookups by XPath and building the model nodes.
 *
 * The class that uses it sets $xpath on its document and declares PREFIX:
 * the XPath prefix it registered for the namespace of the invoice's
 * elements ("f" turns "Fa/P_1" into "f:Fa/f:P_1"), or '' when the elements
 * have no namespace.
 */
trait XmlHelpers {
    private \DOMXPath $xpath;

    private function path(string $path): string {
        $prefix = self::PREFIX;
        return implode('/', array_map(
            static fn (string $step): string => ($prefix === '' || $step === '' || $step === '.' || $step === '..' || str_contains($step, ':')) ? $step : $prefix . ':' . $step,
            explode('/', $path),
        ));
    }

    private function first(string $path, ?\DOMNode $context): ?\DOMElement {
        if ($context === null) {
            return null;
        }
        $nodes = $this->xpath->query($this->path($path), $context, false);
        $node = $nodes === false ? null : $nodes->item(0);
        return $node instanceof \DOMElement ? $node : null;
    }

    /** @return list<\DOMElement> */
    private function all(string $path, ?\DOMNode $context): array {
        if ($context === null) {
            return [];
        }
        $result = [];
        foreach ($this->xpath->query($this->path($path), $context, false) ?: [] as $node) {
            if ($node instanceof \DOMElement) {
                $result[] = $node;
            }
        }
        return $result;
    }

    private function text(string $path, ?\DOMNode $context): ?string {
        $value = $this->first($path, $context)?->textContent;
        $value = $value === null ? null : trim($value);
        return $value === '' ? null : $value;
    }

    /**
     * A date as the model holds it: YYYY-MM-DD, or the words for one that
     * cannot be read. The same rule as in UBL and CII (XrMapper::date), so
     * that no format shows a wrong date as if it were a day.
     */
    private function date(string $path, ?\DOMNode $context): ?string {
        $value = $this->text($path, $context);
        return $value === null ? null : XrMapper::date($value);
    }

    /** @param list<?string> $parts */
    private function join(array $parts, string $glue): ?string {
        $parts = array_values(array_filter($parts, static fn (?string $p): bool => $p !== null && $p !== ''));
        return $parts === [] ? null : implode($glue, $parts);
    }

    /** @param list<Node> $out */
    private function leaf(array &$out, string $id, ?string $value): void {
        if ($value !== null && $value !== '') {
            $out[] = new Node($id, $id, $value);
        }
    }

    /**
     * @param list<Node> $out
     * @param list<Node> $children
     */
    private function group(array &$out, string $id, array $children): void {
        if ($children !== []) {
            $out[] = new Node($id, $id, null, [], $children);
        }
    }

    /** @param list<Node> $out */
    private function note(array &$out, ?string $text): void {
        if ($text !== null && $text !== '') {
            $out[] = new Node('BG-1', 'INVOICE_NOTE', null, [], [new Node('BT-22', 'Invoice_note', $text)]);
        }
    }
}
