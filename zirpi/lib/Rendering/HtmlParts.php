<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Zirpi\Rendering;

use OCA\Zirpi\Model\Node;
use OCA\Zirpi\Service\CodeLists;

/**
 * Small building blocks of the page: escaping, translation, codes, dates, definition lists and tables.
 * Part of HtmlRenderer, which holds the state these methods share (language,
 * format, currency, field ids, anchors); split by topic to keep each file to
 * one part of the page.
 */
trait HtmlParts {
    /**
     * Every value a term has below a node. EN 16931 allows most terms once,
     * but both syntaxes can carry more (two source elements mapped to the same
     * term, or a repeatable element); the page must not drop the second one.
     *
     * @return list<string>
     */
    private function values(?Node $node, string $id): array {
        $values = [];
        foreach ($node?->childrenOf($id) ?? [] as $child) {
            if ($child->value !== null && $child->value !== '') {
                $values[] = $child->value;
            }
        }
        return $values;
    }

    /**
     * The ids of the terms behind a label, when they were asked for: "BT-1",
     * or several ("BT-73, BT-74"). Empty otherwise.
     */
    private function bt(string $ids): string {
        return $this->showIds && $ids !== '' ? ' <span class="bt">' . $this->e($ids) . '</span>' : '';
    }

    /** A heading with the id of the group it shows. */
    private function h3(string $text, string $ids = ''): string {
        return '<h3>' . $this->e($text) . $this->bt($ids) . '</h3>';
    }

    /**
     * @param list<string> $params
     */
    private function t(string $text, array $params = []): string {
        return $this->tr->t($text, $params);
    }

    private function e(?string $value): string {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    /**
     * "S (Standard rate)" when the code is known, the bare code otherwise.
     *
     * @param array<array-key, string> $names
     */
    private function code(string $code, array $names): string {
        if ($code === '') {
            return '';
        }
        $name = $names[$code] ?? null;
        return $name === null
            ? '<span class="code">' . $this->e($code) . '</span>'
            : '<span class="code">' . $this->e($code) . '</span> ' . $this->e($this->t($name));
    }

    /**
     * The unit's name in the number of the quantity ("1 hour", "12.5 hours");
     * a unit without a plural form or an unknown code is shown as it is.
     */
    private function unit(string $code, ?string $quantity): string {
        $one = $quantity !== null && preg_match('/^\s*\+?0*1(?:\.0*)?\s*$/D', $quantity) === 1;
        $name = $one ? (CodeLists::UNITS[$code] ?? null) : (CodeLists::UNITS_PLURAL[$code] ?? CodeLists::UNITS[$code] ?? null);
        return $name === null ? $code : $this->t($name);
    }

    /** The country's name when the ISO code is known, else the code itself. */
    private function country(?string $code): ?string {
        if ($code === null || $code === '') {
            return $code;
        }
        $name = CodeLists::COUNTRIES[strtoupper(trim($code))] ?? null;
        return $name === null ? $code : $this->t($name);
    }

    /** Text compare for "says the same thing": trimmed, case-folded. */
    private function fold(string $text): string {
        return mb_strtolower(trim($text));
    }

    /** A cell of the lines table. */
    private function cell(string $html, bool $numeric = false): string {
        return '<td' . ($numeric ? ' class="num"' : '') . '>' . $html . '</td>';
    }

    /**
     * "123456789 (0002 SIREN)" when the scheme is known, "value (code)" when
     * not. Item classifications (BT-158) use other code lists, so they pass
     * $named = false and keep the bare code.
     */
    private function withScheme(?Node $node, bool $named = true): string {
        if ($node === null || $node->value === null) {
            return '';
        }
        $scheme = $node->attrs['scheme_identifier'] ?? null;
        if ($scheme === null) {
            return $node->value;
        }
        $name = $named ? (CodeLists::IDENTIFIER_SCHEMES[strtoupper(trim($scheme))] ?? null) : null;
        return $name !== null
            ? "{$node->value} ({$scheme} {$this->t($name)})"
            : "{$node->value} ({$scheme})";
    }

    /**
     * Every identifier of a repeatable term, each with its scheme.
     *
     * @param list<Node> $nodes
     */
    private function withSchemes(array $nodes, bool $named = true): string {
        return $this->join(array_map(fn (Node $n): string => $this->withScheme($n, $named), $nodes));
    }

    /** CII may carry several tax point dates, joined with ";". */
    private function dates(?string $value): string {
        if ($value === null) {
            return '';
        }
        return implode(', ', array_map(fn (string $d): string => $this->format->date($d), explode(';', $value)));
    }

    private function period(?Node $period, string $start, string $end): string {
        if ($period === null) {
            return '';
        }
        $from = $this->format->date($period->value($start));
        $to = $this->format->date($period->value($end));
        if ($from !== '' && $to !== '') {
            return "{$from} - {$to}";
        }
        return $from !== '' ? $this->t('from %s', [$from]) : ($to !== '' ? $this->t('until %s', [$to]) : '');
    }

    /** @param list<?string> $parts */
    private function join(array $parts): string {
        return implode(', ', array_filter($parts, static fn ($p) => $p !== null && $p !== ''));
    }

    /**
     * A definition list; rows whose value is empty are left out, and an
     * all-empty list renders as nothing.
     *
     * @param list<array{0: string, 1: string, 2?: string, 3?: bool}> $rows
     *        label (plain), value (HTML), ids of the terms (plain, optional),
     *        whether a phone shows the value further up already (optional)
     * @param bool $pairs whether label and value share an element, so that the
     *        label can stand above its value
     */
    private function dl(array $rows, string $class = 'fields', bool $pairs = false): string {
        $html = '';
        foreach ($rows as $row) {
            [$label, $value] = $row;
            if (trim(strip_tags($value)) === '') {
                continue;
            }
            $again = ($row[3] ?? false) ? ' class="again"' : '';
            $pair = "<dt{$again}>" . $this->e($label) . $this->bt($row[2] ?? '') . "</dt><dd{$again}>" . $value . '</dd>';
            $html .= $pairs ? '<div>' . $pair . '</div>' : $pair;
        }
        return $html === '' ? '' : '<dl class="' . $class . '">' . $html . '</dl>';
    }

    /**
     * @param list<string|array{0: string, 1: string}> $head plain labels, or
     *        label and ids of the terms
     * @param list<list<string>> $rows HTML cells
     * @param list<int> $numeric column indexes aligned right
     * @param list<string> $stack what each column becomes on a phone, where a
     *        row is a block of its own: "lead" (its first line), "side" (at
     *        the right of that line), "row" (label and value), "strong" (the
     *        amount, last of these) or "text" (label above a longer text).
     *        Every cell then carries its label, which only a phone shows; a
     *        table drawn as blocks is none for a screen reader, the labels
     *        say there what the column heads said.
     */
    private function table(array $head, array $rows, array $numeric = [], array $stack = []): string {
        // Wide tables scroll inside their own box; the page itself never
        // scrolls sideways on a phone.
        // A column that is empty in every row says nothing and only pushes the
        // others apart, so it is left out. The first column always stays.
        $keep = [];
        foreach (array_keys($head) as $i) {
            foreach ($rows as $row) {
                if ($i === 0 || trim(strip_tags($row[$i] ?? '')) !== '') {
                    $keep[] = $i;
                    break;
                }
            }
        }
        $html = '<div class="scroll"><table' . ($stack === [] ? '' : ' class="stack"') . '><thead><tr>';
        foreach ($keep as $i) {
            $class = in_array($i, $numeric, true) ? ' class="num"' : '';
            [$text, $ids] = is_array($head[$i]) ? $head[$i] : [$head[$i], ''];
            $html .= "<th scope=\"col\"{$class}>" . $this->e($text) . $this->bt($ids) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $html .= '<tr>';
            foreach ($keep as $i) {
                $value = $row[$i] ?? '';
                $classes = in_array($i, $numeric, true) ? ['num'] : [];
                if ($stack !== []) {
                    [$text, $ids] = is_array($head[$i]) ? $head[$i] : [$head[$i], ''];
                    $classes[] = trim(strip_tags($value)) === '' ? 'none' : ($stack[$i] ?? 'row');
                    $value = '<span class="lbl"><span class="txt">' . $this->e($text) . '</span>' . $this->bt($ids) . '</span><span class="val">' . $value . '</span>';
                }
                $html .= '<td' . ($classes === [] ? '' : ' class="' . implode(' ', $classes) . '"') . '>' . $value . '</td>';
            }
            $html .= '</tr>';
        }
        return $html . '</tbody></table></div>';
    }
}
