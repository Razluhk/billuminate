<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Waxbill\Model;

/**
 * An invoice in the EN 16931 semantic model, keyed by BT-/BG- numbers.
 *
 * Both readers (UBL, CII) produce this structure; the renderer knows nothing
 * else. The tree has the shape of the KoSIT XR intermediate model, which is
 * what makes the field-by-field comparison with the golden files possible.
 */
final class InvoiceModel {
    /**
     * @param string $format Detector format constant (ubl-invoice, ubl-creditnote, cii)
     * @param Node $root the xr:invoice root, id "invoice"
     * @param bool $selfBilled the document asks nobody to pay the seller: the
     *        buyer issued it (self-billing), or the issuer issued it to itself
     *        (an Italian autofattura or integrazione), whatever its type code
     *        says: a corrected self-billed invoice stays a correction (384)
     * @param bool $instalments the amount due is paid in several parts, as the
     *        reader of the format knows it (several instalments or payment
     *        terms, also terms without a date)
     * @param bool $noPayment the document says that no payment is required
     *        (ebInterface NoPayment), whatever amount it states
     * @param bool $dueUnclear the document lists payments made, but they do
     *        not leave one amount that is still due (KSeF part payments
     *        without a clear state, an instalment without a readable
     *        amount): BT-115 is left out, and the page says so instead of
     *        offering any amount to pay
     */
    public function __construct(
        public readonly string $format,
        public readonly Node $root,
        public readonly bool $selfBilled = false,
        public readonly bool $instalments = false,
        public readonly bool $noPayment = false,
        public readonly bool $dueUnclear = false,
    ) {
    }

    public function value(string $path): ?string {
        return $this->root->value($path);
    }

    public function find(string $path): ?Node {
        return $this->root->find($path);
    }

    /** @return list<Node> */
    public function all(string $id): array {
        return $this->root->childrenOf($id);
    }

    /**
     * Flattens the model into "path = value" lines with the same rules as the
     * golden file flattening: path segments are ids, a 1-based index only on
     * ids repeated among siblings, attributes as "path@name".
     *
     * @return array<string, string>
     */
    public function flatten(): array {
        $lines = [];
        self::flattenChildren($this->root->children, '', $lines);
        return $lines;
    }

    /**
     * @param list<Node> $children
     * @param array<string, string> $lines
     */
    private static function flattenChildren(array $children, string $prefix, array &$lines): void {
        $counts = [];
        foreach ($children as $child) {
            $counts[$child->id] = ($counts[$child->id] ?? 0) + 1;
        }
        $seen = [];
        foreach ($children as $child) {
            $seen[$child->id] = ($seen[$child->id] ?? 0) + 1;
            $segment = $counts[$child->id] > 1 ? "{$child->id}[{$seen[$child->id]}]" : $child->id;
            $path = $prefix === '' ? $segment : "{$prefix}/{$segment}";
            foreach ($child->attrs as $name => $value) {
                $lines["{$path}@{$name}"] = $value;
            }
            if ($child->children !== []) {
                self::flattenChildren($child->children, $path, $lines);
            } else {
                $lines[$path] = $child->value ?? '';
            }
        }
    }
}
