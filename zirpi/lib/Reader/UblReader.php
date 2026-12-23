<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Zirpi\Reader;

use OCA\Zirpi\Model\Node;
use OCA\Zirpi\Reader\Mapping\UblCreditNoteMap;
use OCA\Zirpi\Reader\Mapping\UblInvoiceMap;

/**
 * UBL 2.1 Invoice and CreditNote into the EN 16931 model.
 *
 * The field mapping is the generated table; this class adds the three blocks
 * the KoSIT reference writes by hand: invoice notes with subject codes (BG-1),
 * process control (BG-2) and payment instructions grouped by means code
 * (BG-16).
 */
final class UblReader extends XrMapper {
    protected const INDICATORS = '//cbc:ChargeIndicator';

    public function __construct(bool $creditNote) {
        if ($creditNote) {
            parent::__construct(UblCreditNoteMap::NAMESPACES, UblCreditNoteMap::ROOT, UblCreditNoteMap::TEMPLATES);
        } else {
            parent::__construct(UblInvoiceMap::NAMESPACES, UblInvoiceMap::ROOT, UblInvoiceMap::TEMPLATES);
        }
    }

    /**
     * @return list<Node>
     */
    protected function manual(string $key, \DOMNode $context): array {
        return match ($key) {
            'root:BG-1' => $this->notes($context),
            'root:BG-2' => $this->processControl($context),
            'root:BG-16' => $this->paymentInstructions($context),
            default => throw new \LogicException("UBL reader has no implementation for {$key}"),
        };
    }

    /**
     * EN 16931 knows one due date, cbc:DueDate of an invoice. UBL itself also
     * allows one for each payment means and for each of the payment terms.
     * Whoever reads only the first pays everything on that day, so every
     * other date is named too; more than one means payment in parts.
     */
    protected function furtherDueDates(\DOMElement $root, array $mapped): array {
        $known = [];
        foreach ($mapped as $node) {
            if ($node->id === 'BT-9') {
                $known[] = $node->value;
            }
        }
        $out = [];
        foreach ($this->select('./cac:PaymentMeans/cbc:PaymentDueDate | ./cac:PaymentTerms/cbc:PaymentDueDate | ./cac:PaymentTerms/cbc:InstallmentDueDate', $root) as $node) {
            if (trim($node->textContent) === '') {
                continue;
            }
            $date = $this->value('date', $node)[0];
            if (!in_array($date, $known, true)) {
                $known[] = $date;
                $out[] = new Node('BT-9', 'Payment_due_date', $date);
            }
        }
        return $out;
    }

    /**
     * Payment terms may cover a part of the payment only: an amount of their
     * own (cbc:Amount) other than the one due, or a percentage below the
     * whole. One that cannot be read counts as a part.
     */
    protected function paidInParts(\DOMElement $root): bool {
        $due = $this->select('./cac:LegalMonetaryTotal/cbc:PayableAmount', $root)[0] ?? null;
        foreach ($this->select('./cac:PaymentTerms/cbc:Amount', $root) as $part) {
            $difference = $due === null ? null : DecimalAmount::difference(trim($part->textContent), trim($due->textContent));
            if ($difference === null || (float)$difference != 0.0) {
                return true;
            }
        }
        foreach ($this->select('./cac:PaymentTerms/cbc:PaymentPercent', $root) as $percent) {
            $percent = trim($percent->textContent);
            if (!is_numeric($percent) || (float)$percent != 100.0) {
                return true;
            }
        }
        return false;
    }

    /**
     * cbc:Note elements; a note of exactly three capital letters followed by
     * another note is the subject code (BT-21) of that next note (BT-22).
     *
     * @return list<Node>
     */
    private function notes(\DOMNode $context): array {
        $groups = [];
        // The notes come in document order, so the following sibling note is
        // the next list entry. Grouping by list position keeps this linear; a
        // sibling query and a node path per note made it quadratic.
        $notes = $this->select('./cbc:Note', $context);
        foreach ($notes as $i => $note) {
            $key = (isset($notes[$i + 1]) && preg_match('/^[A-Z]{3}$/D', $note->textContent)) ? $i + 1 : $i;
            $groups[$key][] = $note;
        }
        $out = [];
        foreach ($groups as $group) {
            $children = [];
            if (count($group) > 1) {
                $children[] = new Node('BT-21', 'Invoice_note_subject_code', $group[0]->textContent);
            }
            $children[] = new Node('BT-22', 'Invoice_note', $group[count($group) - 1]->textContent);
            $out[] = new Node('BG-1', 'INVOICE_NOTE', null, [], $children);
        }
        return $out;
    }

    /** @return list<Node> */
    private function processControl(\DOMNode $context): array {
        $join = fn (string $expr): string => implode(' ', array_map(
            static fn (\DOMNode $n): string => $n->textContent,
            $this->select($expr, $context),
        ));
        $children = [];
        if ($this->select('./cbc:ProfileID', $context) !== []) {
            $children[] = new Node('BT-23', 'Business_process_type', $join('./cbc:ProfileID'));
        }
        $children[] = new Node('BT-24', 'Specification_identifier', $join('./cbc:CustomizationID'));
        return [new Node('BG-2', 'PROCESS_CONTROL', null, [], $children)];
    }

    /**
     * cac:PaymentMeans grouped by payment means code: one BG-16 per code,
     * holding the accounts, cards and mandates of all means with that code,
     * as the KoSIT mapping does. Means of one code that name different
     * remittance information (cbc:PaymentID) stay apart, one BG-16 each:
     * merged, an account would no longer say which text belongs to it.
     *
     * @return list<Node>
     */
    private function paymentInstructions(\DOMNode $context): array {
        $groups = [];
        foreach ($this->groupBy($this->select('cac:PaymentMeans', $context), 'cbc:PaymentMeansCode') as $group) {
            $references = array_map(function (\DOMNode $means): string {
                $ids = array_values(array_unique(array_map(static fn (\DOMNode $id): string => $id->textContent, $this->select('cbc:PaymentID', $means))));
                sort($ids);
                return implode("\n", $ids);
            }, $group);
            if (count(array_unique($references)) > 1) {
                foreach ($group as $means) {
                    $groups[] = [$means];
                }
            } else {
                $groups[] = $group;
            }
        }
        $out = [];
        foreach ($groups as $group) {
            $first = $group[0];
            $children = [];
            foreach ($this->select('cbc:PaymentMeansCode', $first) as $code) {
                array_push($children, ...$this->apply('BT-81', $code));
            }
            foreach ($this->select('cbc:PaymentMeansCode/@name', $first) as $name) {
                array_push($children, ...$this->apply('BT-82', $name));
            }
            $paymentIds = [];
            foreach ($group as $means) {
                array_push($paymentIds, ...$this->select('cbc:PaymentID', $means));
            }
            $seenIds = [];
            foreach ($paymentIds as $paymentId) {
                if (!isset($seenIds[$paymentId->textContent])) {
                    $seenIds[$paymentId->textContent] = true;
                    array_push($children, ...$this->apply('BT-83', $paymentId));
                }
            }
            foreach (['BG-17' => 'cac:PayeeFinancialAccount', 'BG-18' => 'cac:CardAccount', 'BG-19' => 'cac:PaymentMandate'] as $mode => $expr) {
                foreach ($group as $means) {
                    foreach ($this->select($expr, $means) as $node) {
                        array_push($children, ...$this->apply($mode, $node));
                    }
                }
            }
            $out[] = new Node('BG-16', 'PAYMENT_INSTRUCTIONS', null, [], $children);
        }
        return $out;
    }
}
