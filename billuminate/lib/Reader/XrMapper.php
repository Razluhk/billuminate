<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Billuminate\Reader;

use OCA\Billuminate\Model\InvoiceModel;
use OCA\Billuminate\Model\Node;
use OCA\Billuminate\Service\ReaderException;

/**
 * Walks a syntax document along a generated mapping table (lib/Reader/Mapping)
 * and builds the EN 16931 node tree.
 *
 * The table has two shapes. A group entry lists [mode, select] instructions
 * evaluated relative to the group's source node, and the group exists only
 * when at least one instruction produced something. A leaf entry names the
 * value rule (text, identifier, date, ...). Where several entries share a
 * mode, the entry whose match pattern contains the node wins. Instructions
 * marked "manual" are implemented by the concrete reader.
 *
 * @phpstan-type Entry array{match: ?string, inline: string}|array{match: ?string, id: string, name: string, children?: list<array{0: string, 1: string}>, call?: string, param?: string}
 */
abstract class XrMapper {
    protected \DOMXPath $xpath;

    /** @var array<string, array<int, \DOMNode>> match pattern => the matching nodes by object id */
    private array $matchCache = [];

    /** @var array<string, list<Entry>> */
    private array $templates;

    /** @var list<array{0: string, 1: string}> */
    private array $root;

    /** @var array<string, string> */
    private array $namespaces;

    /**
     * @param array<string, string> $namespaces
     * @param list<array{0: string, 1: string}> $root
     * @param array<string, list<Entry>> $templates
     */
    protected function __construct(array $namespaces, array $root, array $templates) {
        $this->root = $root;
        $this->templates = $templates;
        $this->namespaces = $namespaces;
    }

    /**
     * Handles one "manual" instruction; returns the nodes it produces.
     *
     * @return list<Node>
     */
    abstract protected function manual(string $key, \DOMNode $context): array;

    public function read(\DOMDocument $doc, string $format): InvoiceModel {
        $this->xpath = new \DOMXPath($doc);
        foreach ($this->namespaces as $prefix => $uri) {
            $this->xpath->registerNamespace($prefix, $uri);
        }
        $this->matchCache = [];
        $root = $doc->documentElement;
        if ($root === null) {
            throw new ReaderException(ReaderException::MALFORMED, 'document without root element');
        }
        $children = $this->run($this->root, $root);
        return new InvoiceModel($format, new Node('invoice', 'invoice', null, [], $children));
    }

    /**
     * @param list<array{0: string, 1: string}> $instructions
     * @return list<Node>
     */
    protected function run(array $instructions, \DOMNode $context): array {
        $out = [];
        foreach ($instructions as [$mode, $select]) {
            if ($mode === 'manual') {
                array_push($out, ...$this->manual($select, $context));
                continue;
            }
            foreach ($this->select($select, $context) as $node) {
                array_push($out, ...$this->apply($mode, $node));
            }
        }
        return $out;
    }

    /**
     * Applies the template of a mode to one source node.
     *
     * @return list<Node>
     */
    protected function apply(string $mode, \DOMNode $node): array {
        $entry = $this->pick($mode, $node);
        if ($entry === null || isset($entry['inline'])) {
            return [];
        }
        if (isset($entry['children'])) {
            $children = $this->run($entry['children'], $node);
            return $children === [] ? [] : [new Node($entry['id'], $entry['name'], null, [], $children)];
        }
        if (!isset($entry['call'])) {
            throw new \LogicException("mapping entry {$entry['id']} has neither children nor a value rule");
        }
        [$value, $attrs] = $this->value($entry['call'], $node, $entry['param'] ?? null);
        return [new Node($entry['id'], $entry['name'], $value, $attrs)];
    }

    /** @return Entry|null the entry of $mode whose match pattern contains $node */
    private function pick(string $mode, \DOMNode $node): ?array {
        foreach ($this->templates[$mode] ?? [] as $entry) {
            if ($entry['match'] === null || $this->matches($entry['match'], $node)) {
                return $entry;
            }
        }
        return null;
    }

    private function matches(string $pattern, \DOMNode $node): bool {
        if (!isset($this->matchCache[$pattern])) {
            // An absolute pattern is evaluated from the root, a relative one
            // anywhere in the document; the node matches if it is in the set.
            $expr = str_starts_with($pattern, '/') ? $pattern : '//' . $pattern;
            // Keyed by object id, with the node itself as value: while the
            // cache holds the object, PHP hands out the same object for the
            // same source node, so the id identifies the node. A node path as
            // key costs one walk over all same-named siblings per call, which
            // made reading an invoice quadratic in its number of lines.
            $set = [];
            foreach ($this->xpath->query($expr, null, false) ?: [] as $hit) {
                if ($hit instanceof \DOMNode) {
                    $set[spl_object_id($hit)] = $hit;
                }
            }
            $this->matchCache[$pattern] = $set;
        }
        return ($this->matchCache[$pattern][spl_object_id($node)] ?? null) === $node;
    }

    /** @return list<\DOMNode> */
    protected function select(string $expr, \DOMNode $context): array {
        $result = $this->xpath->query($expr, $context, false);
        if ($result === false) {
            throw new \LogicException("invalid XPath in mapping: {$expr}");
        }
        // The mappings select elements, attributes and text; a namespace
        // node (namespace::*) is no DOMNode and never part of the model.
        return array_values(array_filter(iterator_to_array($result, false), static fn ($n): bool => $n instanceof \DOMNode));
    }

    /**
     * The value rules of the KoSIT reference (common-xr.xsl).
     *
     * @return array{0: string, 1: array<string, string>}
     */
    protected function value(string $call, \DOMNode $node, ?string $param = null): array {
        $text = $node->textContent;
        $attrs = [];
        if (!$node instanceof \DOMElement) {
            return [$call === 'date' ? self::date($text) : $text, []];
        }
        switch ($call) {
            case 'date':
                return [self::date($text), []];
            case 'identifier':
                $scheme = self::firstAttr($node, ['listID', 'schemeID']);
                if ($scheme !== null) {
                    $attrs['scheme_identifier'] = $scheme;
                }
                $version = self::firstAttr($node, ['listVersionID', 'schemeVersionID']);
                if ($version !== null) {
                    $attrs['scheme_version_identifier'] = $version;
                }
                return [$text, $attrs];
            case 'identifier-with-scheme':
                if ($node->hasAttribute('schemeID')) {
                    $fromParam = $param !== null ? ($this->select($param, $node)[0] ?? null) : null;
                    $scheme = $fromParam !== null
                        ? $fromParam->textContent
                        : self::firstAttr($node, ['listID', 'schemeID']);
                    if ($scheme !== null) {
                        $attrs['scheme_identifier'] = $scheme;
                    }
                }
                return [$text, $attrs];
            case 'binary_object':
                if ($node->hasAttribute('mimeCode')) {
                    $attrs['mime_code'] = $node->getAttribute('mimeCode');
                }
                if ($node->hasAttribute('filename')) {
                    $attrs['filename'] = $node->getAttribute('filename');
                }
                return [$text, $attrs];
            default:
                // text, code, amount, percentage, quantity, unit_price_amount,
                // document_reference: the string value, unchanged.
                return [$text, []];
        }
    }

    /** @param list<string> $names */
    private static function firstAttr(\DOMElement $el, array $names): ?string {
        foreach ($names as $name) {
            if ($el->hasAttribute($name)) {
                return $el->getAttribute($name);
            }
        }
        return null;
    }

    /**
     * Date normalisation of the KoSIT "date" template: hyphens dropped,
     * whitespace normalised, then YYYYMMDD read into an ISO date. Anything
     * else is reported, not guessed.
     */
    public static function date(string $raw): string {
        $normalized = trim((string)preg_replace('/\s+/', ' ', str_replace('-', '', $raw)));
        $part = static function (int $start, int $len, int $max) use ($normalized): int {
            $s = substr($normalized, $start, $len);
            if (!preg_match('/^[0-9]{' . $len . '}/', $s)) {
                return 0;
            }
            $n = (int)$s;
            return ($n > 0 && $n <= $max) ? $n : 0;
        };
        $year = $part(0, 4, PHP_INT_MAX);
        $month = $part(4, 2, 12);
        $day = $part(6, 2, 31);
        if ($year > 0 && $month > 0 && $day > 0 && checkdate($month, $day, $year)) {
            return sprintf('%04d-%02d-%02d', $year, $month, $day);
        }
        return 'ILLEGAL DATE FORMAT of "' . $raw . '".';
    }

    /**
     * Removes duplicates (same source node) and keeps document order of first appearance.
     *
     * @template T of object
     * @param list<T> $nodes
     * @return list<T>
     */
    protected static function unique(array $nodes): array {
        $seen = [];
        $out = [];
        foreach ($nodes as $node) {
            // All nodes are alive in $nodes, so their object ids are distinct
            // per source node (see matches() for why not the node path).
            $key = spl_object_id($node);
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $out[] = $node;
            }
        }
        return $out;
    }

    /**
     * XSLT for-each-group group-by on the string values of $keyExpr, in order
     * of first appearance; items without a key belong to no group.
     *
     * @param list<\DOMNode> $items
     * @return list<list<\DOMNode>>
     */
    protected function groupBy(array $items, string $keyExpr): array {
        $groups = [];
        foreach ($items as $item) {
            $keys = array_unique(array_map(
                static fn (\DOMNode $k): string => $k->textContent,
                $this->select($keyExpr, $item),
            ));
            foreach ($keys as $key) {
                $groups[$key][] = $item;
            }
        }
        return array_values($groups);
    }
}
