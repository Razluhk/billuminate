<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Waxbill\Reader;

use OCA\Waxbill\Model\Node;
use OCA\Waxbill\Reader\Mapping\CiiMap;

/**
 * UN/CEFACT CII D16B (XRechnung CII, ZUGFeRD 2, Factur-X) into the EN 16931
 * model.
 *
 * The field mapping is the generated table; this class adds the blocks the
 * KoSIT reference writes by hand: tax point date, due date and payment terms
 * that may occur several times and are joined with ";", payment instructions
 * grouped by type code (BG-16), and the price base quantity that may sit on
 * the net or the gross price (BT-149, BT-150).
 */
final class CiiReader extends XrMapper {
    protected const INDICATORS = '//ram:ChargeIndicator/udt:Indicator';

    private const SETTLEMENT = './rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement';

    public function __construct() {
        parent::__construct(CiiMap::NAMESPACES, CiiMap::ROOT, CiiMap::TEMPLATES);
    }

    /**
     * @return list<Node>
     */
    protected function manual(string $key, \DOMNode $context): array {
        return match ($key) {
            'root:BT-7' => $this->taxPointDate($context),
            'root:BT-9' => $this->joined($context, 'BT-9', 'Payment_due_date',
                self::SETTLEMENT . "/ram:SpecifiedTradePaymentTerms/ram:DueDateDateTime/udt:DateTimeString[@format = '102']", 'date'),
            'root:BT-20' => $this->joined($context, 'BT-20', 'Payment_terms',
                self::SETTLEMENT . '/ram:SpecifiedTradePaymentTerms/ram:Description', 'text'),
            'root:BG-16' => $this->paymentInstructions($context),
            'BG-29:BT-149' => $this->basisQuantity($context, 'BT-149', 'Item_price_base_quantity', ''),
            'BG-29:BT-150' => $this->basisQuantity($context, 'BT-150', 'Item_price_base_quantity_unit_of_measure', '/@unitCode'),
            default => throw new \LogicException("CII reader has no implementation for {$key}"),
        };
    }

    /**
     * The profile EXTENDED may give payment terms an amount of their own
     * (PartialPaymentAmount). EN 16931 has no term for it, so the page does
     * not show it; but terms over another amount than the one due, or over
     * one that cannot be read, ask for a part of it.
     */
    protected function paidInParts(\DOMElement $root): bool {
        $due = $this->select(self::SETTLEMENT . '/ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:DuePayableAmount', $root)[0] ?? null;
        foreach ($this->select(self::SETTLEMENT . '/ram:SpecifiedTradePaymentTerms/ram:PartialPaymentAmount', $root) as $part) {
            $difference = $due === null ? null : DecimalAmount::difference(trim($part->textContent), trim($due->textContent));
            if ($difference === null || (float)$difference != 0.0) {
                return true;
            }
        }
        return false;
    }

    /**
     * BT-7 may be given per VAT breakdown; the distinct dates are joined.
     *
     * @return list<Node>
     */
    private function taxPointDate(\DOMNode $context): array {
        $nodes = $this->select(self::SETTLEMENT . "/ram:ApplicableTradeTax/ram:TaxPointDate/udt:DateString[@format = '102']", $context);
        if ($nodes === []) {
            return [];
        }
        $distinct = array_values(array_unique(array_map(static fn (\DOMNode $n): string => $n->textContent, $nodes)));
        return [new Node('BT-7', 'Value_added_tax_point_date', implode(';', array_map([self::class, 'date'], $distinct)))];
    }

    /** @return list<Node> one node whose value joins all occurrences with ";" */
    private function joined(\DOMNode $context, string $id, string $name, string $expr, string $call): array {
        $nodes = $this->select($expr, $context);
        if ($nodes === []) {
            return [];
        }
        $values = array_map(fn (\DOMNode $n): string => $this->value($call, $n)[0], $nodes);
        return [new Node($id, $name, implode(';', $values))];
    }

    /**
     * Payment means grouped by type code. Reference, accounts, cards and the
     * direct debit block are collected over the whole group; the direct
     * debit block (BG-19) comes from the settlement and is offered to every
     * group, as in the reference.
     *
     * @return list<Node>
     */
    private function paymentInstructions(\DOMNode $context): array {
        $out = [];
        $means = $this->select(self::SETTLEMENT . '/ram:SpecifiedTradeSettlementPaymentMeans', $context);
        foreach ($this->groupBy($means, 'ram:TypeCode') as $group) {
            $first = $group[0];
            $children = [];
            foreach ($this->select('ram:TypeCode', $first) as $node) {
                array_push($children, ...$this->apply('BT-81', $node));
            }
            foreach ($this->select('./ram:Information', $first) as $node) {
                array_push($children, ...$this->apply('BT-82', $node));
            }
            $collect = function (string $expr) use ($group): array {
                $nodes = [];
                foreach ($group as $item) {
                    array_push($nodes, ...$this->select($expr, $item));
                }
                return self::unique($nodes);
            };
            foreach ($collect('../ram:PaymentReference') as $node) {
                array_push($children, ...$this->apply('BT-83', $node));
            }
            foreach ($collect('ram:PayeePartyCreditorFinancialAccount') as $node) {
                array_push($children, ...$this->apply('BG-17', $node));
            }
            foreach ($collect('ram:ApplicableTradeSettlementFinancialCard') as $node) {
                array_push($children, ...$this->apply('BG-18', $node));
            }
            foreach ($collect('../../ram:ApplicableHeaderTradeSettlement') as $node) {
                array_push($children, ...$this->apply('BG-19', $node));
            }
            $out[] = new Node('BG-16', 'PAYMENT_INSTRUCTIONS', null, [], $children);
        }
        return $out;
    }

    /**
     * Price base quantity (or its unit) from the net or the gross price; when
     * both carry one, the gross price wins. The reference has no template for
     * these modes, so the plain string value is used.
     *
     * @return list<Node>
     */
    private function basisQuantity(\DOMNode $context, string $id, string $name, string $suffix): array {
        $net = $this->select('./ram:NetPriceProductTradePrice/ram:BasisQuantity' . $suffix, $context);
        $gross = $this->select('./ram:GrossPriceProductTradePrice/ram:BasisQuantity' . $suffix, $context);
        if ($net === [] && $gross === []) {
            return [];
        }
        $sources = ($net !== [] && $gross !== []) ? $gross : [...$net, ...$gross];
        $value = implode('', array_map(static fn (\DOMNode $n): string => $n->textContent, $sources));
        return [new Node($id, $name, $value)];
    }
}
