<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Zirpi\Reader;

use OCA\Zirpi\Model\InvoiceModel;
use OCA\Zirpi\Model\Node;
use OCA\Zirpi\Service\ReaderException;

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
    /**
     * How the model writes a date that cannot be read: these words of the
     * KoSIT reference, the value, then '".'. Format::date() says it in the
     * language of the page.
     */
    public const UNREADABLE_DATE = 'ILLEGAL DATE FORMAT of "';

    /** XPath of the elements that say whether an amount is a charge or an allowance. */
    protected const INDICATORS = '';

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
        $this->normalizeIndicators($doc);
        $children = $this->run($this->root, $root);
        array_push($children, ...$this->furtherDueDates($root, $children));
        return new InvoiceModel($format, new Node('invoice', 'invoice', null, [], $children), instalments: $this->paidInParts($root));
    }

    /**
     * Due dates the document gives outside the mapped terms.
     *
     * @param list<Node> $mapped what the mapping made of the document
     * @return list<Node> one BT-9 for each date that is not mapped yet
     */
    protected function furtherDueDates(\DOMElement $root, array $mapped): array {
        return [];
    }

    /** Whether the document says, outside the mapped terms, that only a part of the amount due is paid at a time. */
    protected function paidInParts(\DOMElement $root): bool {
        return false;
    }

    /**
     * Writes every charge indicator as "true" or "false" before the mapping
     * looks at it. The schemas of UBL and CII type it as xs:boolean, which is
     * also written "1" and "0" and may stand between white space; the
     * templates of the reference compare the text, and a charge written "1"
     * was neither a charge nor an allowance to them. Any other text stays.
     */
    private function normalizeIndicators(\DOMDocument $doc): void {
        foreach ($this->select(static::INDICATORS, $doc) as $indicator) {
            $value = match (trim($indicator->textContent)) {
                'true', '1' => 'true',
                'false', '0' => 'false',
                default => null,
            };
            if ($value !== null && $value !== $indicator->textContent) {
                $indicator->textContent = $value;
            }
        }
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
                // The element named by the mapping (ReferenceTypeCode in CII)
                // holds the scheme. The reference looks at it only when the
                // number has a schemeID attribute as well, and so loses the
                // scheme of an invoice that writes it where it belongs.
                $fromParam = $param !== null ? ($this->select($param, $node)[0] ?? null) : null;
                $scheme = $fromParam !== null && trim($fromParam->textContent) !== ''
                    ? $fromParam->textContent
                    : ($node->hasAttribute('schemeID') ? self::firstAttr($node, ['listID', 'schemeID']) : null);
                if ($scheme !== null) {
                    $attrs['scheme_identifier'] = $scheme;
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
     * A date as an ISO date: YYYYMMDD or YYYY-MM-DD, with what xs:date and
     * xs:dateTime allow after it (a time, a time zone) and white space
     * around it. Anything else is reported in the words of the KoSIT "date"
     * template, not guessed. That template is laxer: it reads the first eight
     * digits and ignores what follows, so "2026-12-310" became the 31st, a
     * due date that nobody wrote. The time and the time zone after it are
     * checked as xs:dateTime has them (hours 00 to 23, or 24:00:00 for the
     * end of the day; zones from -14:00 to +14:00), not only by their shape.
     */
    public static function date(string $raw): string {
        if (preg_match('/^(\d{4})(-?)(\d{2})\2(\d{2})(?:T(\d{2}):(\d{2}):(\d{2})(\.\d+)?)?(Z|[+-](\d{2}):(\d{2}))?$/D', trim($raw), $m, PREG_UNMATCHED_AS_NULL) === 1
            && checkdate((int)$m[3], (int)$m[4], (int)$m[1])
            && self::timeValid($m[5], $m[6], $m[7], $m[8])
            && self::zoneValid($m[10], $m[11])) {
            return "{$m[1]}-{$m[3]}-{$m[4]}";
        }
        return self::UNREADABLE_DATE . $raw . '".';
    }

    /** A time of xs:dateTime, or none: 00:00:00 to 23:59:59, or 24:00:00 exactly. */
    private static function timeValid(?string $hour, ?string $minute, ?string $second, ?string $fraction): bool {
        if ($hour === null) {
            return true;
        }
        if ($hour === '24') {
            return $minute === '00' && $second === '00' && ($fraction === null || trim($fraction, '.0') === '');
        }
        return (int)$hour <= 23 && (int)$minute <= 59 && (int)$second <= 59;
    }

    /** A time zone of xs:dateTime, or none: -14:00 to +14:00. */
    private static function zoneValid(?string $hours, ?string $minutes): bool {
        if ($hours === null) {
            return true;
        }
        return (int)$minutes <= 59 && ((int)$hours < 14 || ($hours === '14' && $minutes === '00'));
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
