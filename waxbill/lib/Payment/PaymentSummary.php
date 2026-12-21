<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Waxbill\Payment;

use OCA\Waxbill\Model\InvoiceModel;
use OCA\Waxbill\Model\Node;
use OCA\Waxbill\Service\CodeLists;
use OCA\Waxbill\Service\Detector;

/**
 * What an invoice says about paying it, decided once for every part that
 * needs it: what is due and when, and whether the page helps to pay it, with
 * whom, on which account and how much (Transfer). The header, the totals, the
 * payment block with its GiroCode and its rows to copy on a phone, and the
 * copied summary only read it. The readers have already worked out what is
 * due (BT-115, after payments made); this class only reads the model.
 */
final class PaymentSummary {
    /**
     * @param bool $credit a credit note: the money goes to the buyer
     * @param bool $selfBilled issued by the buyer (InvoiceModel::$selfBilled,
     *        or the type code 389 of UBL and CII)
     * @param ?string $amountDue BT-115 as the model has it
     * @param list<string> $dueDates the due dates (BT-9), YYYY-MM-DD
     * @param bool $instalments paid in several parts without one amount per
     *        date: what the reader says (InvoiceModel::$instalments), or
     *        several due dates. The due dates are those of parts then, not
     *        that of the amount due
     * @param bool $noPayment the document says no payment is required
     * @param bool $dueUnclear the document lists payments made that leave no
     *        one amount due (InvoiceModel::$dueUnclear): the amount due is
     *        null, and no transfer is offered
     * @param list<array{until: \DateTimeImmutable, percent: string, base: ?string}> $discounts
     *        the early payment discount steps with their last day, in the
     *        order the terms give them
     * @param ?Transfer $transfer the transfer to help with, or null when the
     *        invoice asks for none, or not for one amount at one date
     */
    private function __construct(
        public readonly bool $credit,
        public readonly bool $selfBilled,
        public readonly ?string $amountDue,
        public readonly string $currency,
        public readonly array $dueDates,
        public readonly bool $instalments,
        public readonly bool $noPayment,
        public readonly bool $dueUnclear,
        public readonly array $discounts,
        public readonly ?Transfer $transfer,
    ) {
    }

    public static function of(InvoiceModel $m): self {
        $type = trim((string)$m->value('BT-3'));
        // Every due date: UBL gives one per payment instruction (BT-9 more
        // than once), the other readers join theirs with ";". The same date
        // twice is one date.
        $dueDates = [];
        foreach (self::values($m->root, 'BT-9') as $dates) {
            foreach (explode(';', $dates) as $date) {
                $date = trim($date);
                if ($date !== '' && !in_array($date, $dueDates, true)) {
                    $dueDates[] = $date;
                }
            }
        }
        $issued = self::day((string)$m->value('BT-2'));
        $discounts = [];
        foreach (self::values($m->root, 'BT-20') as $terms) {
            foreach (PaymentTerms::parse($terms)->discounts() as $step) {
                if ($issued !== null) {
                    $discounts[] = ['until' => $issued->modify('+' . $step['days'] . ' days'), 'percent' => $step['percent'], 'base' => $step['base']];
                }
            }
        }
        $credit = $m->format === Detector::UBL_CREDITNOTE || in_array($type, CodeLists::CREDIT_TYPES, true);
        $selfBilled = $m->selfBilled || $type === '389';
        $instalments = $m->instalments || count($dueDates) > 1;
        // A reader that cannot tell what is left leaves BT-115 out; a value
        // that stands there anyway is not taken as the amount due.
        $amountDue = $m->dueUnclear ? null : $m->find('BG-22')?->value('BT-115');
        $currency = strtoupper(trim((string)$m->value('BT-5')));
        return new self(
            credit: $credit,
            selfBilled: $selfBilled,
            amountDue: $amountDue,
            currency: $currency,
            dueDates: $dueDates,
            instalments: $instalments,
            noPayment: $m->noPayment,
            dueUnclear: $m->dueUnclear,
            discounts: $discounts,
            transfer: self::rulesTransferOut($credit, $selfBilled, $instalments, $m->noPayment) || $m->dueUnclear ? null : Transfer::from($m, $amountDue, $currency),
        );
    }

    /** Whether a positive amount is due, and the document asks for it. */
    public function somethingDue(): bool {
        return !$this->noPayment && $this->amountDue !== null && is_numeric($this->amountDue) && (float)$this->amountDue > 0;
    }

    /**
     * Whether a code that fills in a credit transfer to the seller would be
     * wrong for this invoice whatever its account: a credit note moves the
     * money the other way, a self-billed invoice is issued by the buyer
     * itself, and instalments (FatturaPA instalments summed into the amount
     * due, or several due dates) have no one amount for one date: a transfer
     * over the whole amount would invite exactly the wrong payment. A transfer
     * also needs euro and an account; that is up to Transfer.
     */
    public function transferRuledOut(): bool {
        return self::rulesTransferOut($this->credit, $this->selfBilled, $this->instalments, $this->noPayment);
    }

    private static function rulesTransferOut(bool $credit, bool $selfBilled, bool $instalments, bool $noPayment): bool {
        return $credit || $selfBilled || $instalments || $noPayment;
    }

    /**
     * The one due date of the whole amount due, as the model has it; null
     * without one, and for instalments, where one date says nothing about the
     * whole sum.
     */
    public function wholeDueDate(): ?string {
        return count($this->dueDates) === 1 && !$this->instalments ? $this->dueDates[0] : null;
    }

    /** Days from $today (YYYY-MM-DD) to the due date of the whole amount; null without both. */
    public function daysUntilDue(?string $today): ?int {
        $from = self::day($today);
        $due = self::day($this->wholeDueDate());
        return $from === null || $due === null ? null : (int)$from->diff($due)->format('%r%a');
    }

    /**
     * Of a staggered discount (2 % for 7 days, 1 % for 14), the step that
     * runs out first among those still running on $today, in whatever order
     * the terms list them; without a date, the step that runs out first.
     *
     * @return array{until: \DateTimeImmutable, percent: string, base: ?string}|null
     */
    public function runningDiscount(?string $today): ?array {
        $from = self::day($today);
        $steps = array_values(array_filter($this->discounts, static fn (array $s): bool => $from === null || $from <= $s['until']));
        usort($steps, static fn (array $a, array $b): int => $a['until'] <=> $b['until'] ?: (float)$b['percent'] <=> (float)$a['percent']);
        return $steps[0] ?? null;
    }

    /** A plain date (YYYY-MM-DD) as a day, or null for anything else. */
    public static function day(?string $iso): ?\DateTimeImmutable {
        if ($iso === null || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $iso) !== 1) {
            return null;
        }
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $iso, new \DateTimeZone('UTC'));
        return $day !== false && $day->format('Y-m-d') === $iso ? $day : null;
    }

    /** @return list<string> every value of a term directly below a node (UBL may repeat the terms) */
    private static function values(Node $node, string $id): array {
        $values = [];
        foreach ($node->childrenOf($id) as $child) {
            if ($child->value !== null && $child->value !== '') {
                $values[] = $child->value;
            }
        }
        return $values;
    }
}
