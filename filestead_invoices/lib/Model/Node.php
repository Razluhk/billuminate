<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\FilesteadInvoices\Model;

/**
 * One business term (BT-n) or business group (BG-n) of EN 16931.
 *
 * A group has children and no value; a term has a value and possibly
 * attributes (scheme_identifier, mime_code, filename, ...). Values are kept
 * exactly as in the invoice, only dates are normalised to YYYY-MM-DD the way
 * the KoSIT reference does it; formatting happens in the renderer.
 */
final class Node {
    /**
     * @param array<string, string> $attrs
     * @param list<Node> $children
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly ?string $value = null,
        public readonly array $attrs = [],
        public readonly array $children = [],
    ) {
    }

    /** First direct child with this id. */
    public function child(string $id): ?Node {
        foreach ($this->children as $child) {
            if ($child->id === $id) {
                return $child;
            }
        }
        return null;
    }

    /** @return list<Node> all direct children with this id */
    public function childrenOf(string $id): array {
        return array_values(array_filter($this->children, static fn (Node $c): bool => $c->id === $id));
    }

    /** Value of the first node at a slash path below this one ("BG-5/BT-35"), or null. */
    public function value(string $path): ?string {
        $node = $this->find($path);
        return $node?->value;
    }

    /** First node at a slash path below this one. */
    public function find(string $path): ?Node {
        $node = $this;
        foreach (explode('/', $path) as $id) {
            $node = $node->child($id);
            if ($node === null) {
                return null;
            }
        }
        return $node;
    }
}
