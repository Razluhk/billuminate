<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Zirpi\Rendering;

use OCA\Zirpi\Model\InvoiceModel;
use OCA\Zirpi\Payment\PaymentSummary;
use OCA\Zirpi\Reader\DecimalAmount;
use OCA\Zirpi\Model\Node;
use OCA\Zirpi\Service\Detector;

/**
 * The header of an invoice: title line, key facts, the marked amount due with its hints, the source line.
 * Part of HtmlRenderer, which holds the state these methods share (language,
 * format, currency, field ids, anchors); split by topic to keep each file to
 * one part of the page.
 */
trait HeaderPart {
    /**
     * What a reader looks for first, in one line under the title: invoice
     * date, due date and purchase order. Seller and buyer follow as cards,
     * the amount due stands beside them (see amountDue). The same values stay
     * in the overview below; a value the invoice does not carry is left out.
     */
    private function keyFacts(InvoiceModel $m): string {
        $rows = [
            [$this->t('Invoice date'), $this->format->date($m->value('BT-2')), 'BT-2'],
            [$this->dueLabel(), $this->dueDates(), 'BT-9'],
            [$this->t('Purchase order reference'), (string)$m->value('BT-13'), 'BT-13', 'order'],
        ];
        // Each label and value form a group (a div inside dl is valid HTML),
        // so the groups can sit side by side and wrap as a whole.
        $html = '';
        foreach ($rows as $row) {
            [$label, $value, $ids] = $row;
            if (trim($value) === '') {
                continue;
            }
            // The order class lets narrow screens drop the least needed fact.
            $html .= (isset($row[3]) ? '<div class="' . $row[3] . '">' : '<div>') . '<dt>' . $this->e($label) . $this->bt($ids) . '</dt><dd>' . $this->e($value) . '</dd></div>';
        }
        return $html === '' ? '' : '<dl class="keyfacts">' . $html . '</dl>';
    }

    /** Every due date, as PaymentSummary has them, for the reader. */
    private function dueDates(): string {
        return implode(', ', array_map(fn (string $d): string => $this->format->date($d), $this->payment->dueDates));
    }

    /**
     * The name of the due date. The date of an instalment says so: beside the
     * amount due it would read as the date of the whole.
     */
    private function dueLabel(): string {
        return $this->payment->instalments ? $this->t('Instalment due') : $this->t('Due date');
    }

    /**
     * The amount due, marked like a highlighter, as a card in the corner of
     * the header. A click opens how it comes about, right under it; below it,
     * when they apply, when it is due and what an early payment discount
     * saves until when. A credit note gets its own colour and word.
     */
    private function amountDue(PaymentSummary $payment, ?Node $totals = null): string {
        if ($payment->dueUnclear) {
            return $this->dueUnclear($totals);
        }
        $amount = $this->format->amount($payment->amountDue, $this->currency);
        if (trim($amount) === '') {
            return '';
        }
        // The document says that nothing is to be paid (ebInterface
        // NoPayment): no amount is marked as due; the totals keep the
        // amount the file states.
        if ($payment->noPayment) {
            return '<a class="pay settled" href="#totals' . $this->anchor . '">'
                . '<span class="pay-label">' . $this->e($this->t('Amount due for payment')) . $this->bt('BT-115') . '</span>'
                . '<span class="pay-none">' . $this->e($this->t('No payment required')) . '</span></a>';
        }
        $hints = '';
        foreach ($this->dueHints($payment) as [$class, $text]) {
            $hints .= '<span class="pay-hint ' . $class . '">' . $this->e($text) . '</span>';
        }
        $label = '<span class="pay-label">' . $this->e($payment->credit ? $this->t('Credit amount') : $this->t('Amount due for payment')) . $this->bt('BT-115') . '</span>'
            . '<mark class="amount">' . $this->e($amount) . '</mark>';
        $hints = $hints !== '' ? '<span class="pay-hints">' . $hints . '</span>' : '';
        $class = 'pay' . ($payment->credit ? ' credit' : '');
        $calculation = $this->calculation($payment, $totals);
        // Without totals to show there is nothing to open: the card stays a card.
        if ($calculation === '') {
            return '<div class="' . $class . '">' . $label . $hints . '</div>';
        }
        // A click on the amount opens how it comes about, right under it,
        // with the same mark on the result; a second click closes it.
        return '<details class="' . $class . '"><summary>' . $label
            . '<span class="pay-toggle"><span class="pay-show">' . $this->e($this->t('Show calculation')) . '</span>'
            . '<span class="pay-hide">' . $this->e($this->t('Hide calculation')) . '</span></span>'
            . $hints . '</summary>' . $calculation . '</details>';
    }

    /**
     * The card where the invoice lists payments made that leave no one
     * amount due: it says so where the amount would stand, without a mark,
     * and opens the figures the invoice does give. No amount is offered.
     */
    private function dueUnclear(?Node $totals): string {
        $label = '<span class="pay-label">' . $this->e($this->t('Amount due for payment')) . $this->bt('BT-115') . '</span>'
            . '<span class="pay-none">' . $this->e($this->t('Remaining amount unclear')) . '</span>';
        $hints = '<span class="pay-hints"><span class="pay-hint">' . $this->e($this->t('The payments listed in the invoice do not show what is still due.')) . '</span></span>';
        $rows = '';
        foreach ([['BT-112', $this->t('Total with VAT')], ['BT-113', $this->t('Paid amount')]] as [$id, $text]) {
            $value = $totals?->value($id);
            if ($value !== null && DecimalAmount::isAmount($value)) {
                $rows .= '<div class="calc"><span>' . $this->e($text) . '</span><span class="num">' . $this->e($this->format->amount($value, $this->currency)) . '</span></div>';
            }
        }
        if ($rows === '') {
            return '<div class="pay unclear">' . $label . $hints . '</div>';
        }
        return '<details class="pay unclear"><summary>' . $label
            . '<span class="pay-toggle"><span class="pay-show">' . $this->e($this->t('Show the figures')) . '</span>'
            . '<span class="pay-hide">' . $this->e($this->t('Hide the figures')) . '</span></span>'
            . $hints . '</summary><div class="calcs">' . $rows
            . '<p class="calc-note">' . $this->e($this->t('No transfer is suggested. Ask the seller for the amount still due.')) . '</p></div></details>';
    }

    /**
     * The way from the line amounts to the amount due, in the order a reader
     * checks it: lines, allowances, charges, VAT, paid, rounding. Where the
     * totals of the invoice do not add up to the amount due (withholdings,
     * national deductions), one row names the difference instead of hiding
     * it.
     */
    private function calculation(PaymentSummary $payment, ?Node $totals): string {
        if ($totals === null || $payment->amountDue === null) {
            return '';
        }
        // The start is the sum of the lines with allowances and charges; a
        // format that gives only the net total (ebInterface, KSeF) starts there.
        $start = $totals->value('BT-106') !== null
            ? [['BT-106', $this->t('Sum of line net amounts'), ''], ['BT-107', $this->t('Sum of allowances'), '-'], ['BT-108', $this->t('Sum of charges'), '+']]
            : [['BT-109', $this->t('Total without VAT'), '']];
        if ($totals->value($start[0][0]) === null) {
            // FatturaPA gives neither; without a start there is nothing to add up.
            return '';
        }
        $steps = [
            ...$start,
            ['BT-110', $this->t('Total VAT'), '+'],
            ['BT-113', $this->t('Paid amount'), '-'],
            ['BT-114', $this->t('Rounding amount'), '+'],
        ];
        $rows = '';
        $parts = [];
        foreach ($steps as [$id, $label, $sign]) {
            $value = DecimalAmount::normalize((string)$totals->value($id));
            if ($value === null) {
                continue;
            }
            // What the row adds to the amount due, with its real sign: a
            // negative rounding amount is taken off, not added.
            $part = $sign === '-' ? (string)DecimalAmount::negate($value) : $value;
            if ($sign !== '' && (float)$part == 0.0) {
                continue;
            }
            $parts[] = $part;
            $shown = $sign === ''
                ? $this->e($this->format->amount($value, $this->currency))
                : (str_starts_with($part, '-') ? '&minus; ' : '+ ') . $this->e($this->format->amount(ltrim($part, '+-'), $this->currency));
            $rows .= '<div class="calc"><span>' . $this->e($label) . '</span><span class="num">' . $shown . '</span></div>';
        }
        if ($rows === '') {
            return '';
        }
        $sum = DecimalAmount::sum($parts);
        $difference = $sum === null ? null : DecimalAmount::difference((string)$payment->amountDue, $sum);
        if ($difference !== null && (float)$difference != 0.0) {
            $rows .= '<div class="calc"><span>' . $this->e($this->t('Other adjustments')) . '</span><span class="num">'
                . (str_starts_with($difference, '-') ? '&minus; ' : '+ ') . $this->e($this->format->amount(ltrim($difference, '-'), $this->currency)) . '</span></div>';
        }
        return '<div class="calcs">' . $rows . '<div class="calc final"><span>'
            . $this->e($payment->credit ? $this->t('Credit amount') : $this->t('Amount due for payment')) . '</span>'
            . '<mark class="amount">' . $this->e($this->format->amount($payment->amountDue, $this->currency)) . '</mark></div></div>';
    }

    /**
     * Short hints under the amount due: how far off the due date is (only
     * with a date of today, and only within two weeks or when it has passed)
     * and the last day of the early payment discount step still running.
     * Nothing when nothing is to be paid.
     *
     * A credit note asks nothing of the reader: the money goes to them. So
     * it gets no countdown, is never overdue and has no discount to take,
     * only the date of the credit in plain words when it has one.
     *
     * @return list<array{0: string, 1: string}> class, text
     */
    private function dueHints(PaymentSummary $payment): array {
        // A self-billed invoice asks the reader for no payment to the seller,
        // so there is nothing to be late with and no discount to take.
        if (!$payment->somethingDue() || $payment->selfBilled) {
            return [];
        }
        if ($payment->credit) {
            // "Credit as of" needs a day; a date that cannot be read stands above.
            $day = $payment->wholeDueDate();
            $date = PaymentSummary::day($day) !== null ? $this->format->date($day) : '';
            return trim($date) === '' ? [] : [['credit', $this->t('Credit as of %s', [$date])]];
        }
        $hints = [];
        $days = $payment->daysUntilDue($this->today);
        if ($days !== null) {
            $text = match (true) {
                $days < 0 => $this->t('Overdue since %s', [$this->format->date($payment->dueDates[0])]),
                $days === 0 => $this->t('Due today'),
                $days === 1 => $this->t('Due tomorrow'),
                $days <= 14 => $this->t('Due in %s days', [(string)$days]),
                default => '',
            };
            if ($text !== '') {
                $hints[] = [$days < 0 ? 'overdue' : 'soon', $text];
            }
        }
        $step = $payment->runningDiscount($this->today);
        if ($step !== null) {
            // What the discount saves, on the stated base or else on the amount due.
            $base = $step['base'] ?? $payment->amountDue;
            $saving = $base !== null && is_numeric($base) ? number_format(abs((float)$base) * (float)$step['percent'] / 100, 2, '.', '') : null;
            // A number never parts from its unit at a line break ("55,85 EUR", "2,00 %").
            $keep = static fn (string $text): string => str_replace(' ', "\u{00A0}", $text);
            $percent = $keep($this->format->percent($step['percent']));
            $until = $this->format->date($step['until']->format('Y-m-d'));
            $hints[] = ['discount', $saving !== null && (float)$saving > 0
                ? $this->t('%1$s early payment discount until %2$s, saves %3$s', [$percent, $until, $keep($this->format->amount($saving, $this->currency))])
                : $this->t('%1$s early payment discount until %2$s', [$percent, $until])];
        }
        return $hints;
    }

    /**
     * A short name of the format and its version for the title line, such
     * as "XRechnung 3.0", "Factur-X EN 16931" or "KSeF FA (3)". Empty when
     * the specification identifier names nothing known.
     *
     * @param array{name: string, embedded?: ?string} $source
     */
    private function formatLabel(InvoiceModel $model, array $source): string {
        $spec = trim((string)$model->value('BG-2/BT-24'));
        $lower = strtolower($spec);
        switch ($model->format) {
            case Detector::FATTURAPA:
                return preg_match('/^FP[AR](\d)(\d)$/D', $spec, $v) === 1 ? "FatturaPA {$v[1]}.{$v[2]}" : 'FatturaPA';
            case Detector::KSEF:
                return preg_match('/^(FA\s*\(\d+\))/', $spec, $v) === 1 ? 'KSeF ' . $v[1] : 'KSeF';
            case Detector::EBINTERFACE:
            case Detector::FACTURAE:
                return $spec;
        }
        if (preg_match('/xrechnung_(\d+\.\d+)/', $lower, $v) === 1) {
            return 'XRechnung ' . $v[1];
        }
        if (str_contains($lower, 'peppol.eu:2017:poacc:billing:3.0')) {
            return 'Peppol BIS 3.0';
        }
        $profile = match (true) {
            str_ends_with($lower, ':minimum') => 'MINIMUM',
            str_ends_with($lower, ':basicwl') => 'BASIC WL',
            str_ends_with($lower, ':basic') => 'BASIC',
            str_ends_with($lower, ':extended') => 'EXTENDED',
            $lower === 'urn:cen.eu:en16931:2017' => 'EN 16931',
            default => '',
        };
        if ($profile === '') {
            return '';
        }
        $embedded = strtolower((string)($source['embedded'] ?? ''));
        $family = match (true) {
            str_starts_with($embedded, 'zugferd') => 'ZUGFeRD',
            $embedded !== '' || str_contains($lower, 'factur-x') => 'Factur-X',
            default => '',
        };
        return trim($family . ' ' . $profile);
    }

    /**
     * @param array{name: string, embedded?: ?string} $source
     */
    private function notice(InvoiceModel $model, array $source): string {
        $syntax = match ($model->format) {
            Detector::UBL_INVOICE => 'UBL Invoice',
            Detector::UBL_CREDITNOTE => 'UBL CreditNote',
            Detector::FATTURAPA => 'FatturaPA',
            Detector::KSEF => 'KSeF',
            Detector::EBINTERFACE => 'ebInterface',
            Detector::FACTURAE => 'Facturae',
            default => 'UN/CEFACT CII',
        };
        $file = ($source['embedded'] ?? null) !== null
            ? $this->t('%1$s embedded in %2$s', [(string)$source['embedded'], $source['name']])
            : $source['name'];
        $spec = (string)$model->value('BG-2/BT-24');
        return $this->t('Source: %1$s, %2$s, %3$s', [$file, $syntax, $spec]);
    }

    /**
     * The ZUGFeRD / Factur-X profile when it is one the page has to say
     * something about: "minimum" and "basicwl" carry no lines at all, and
     * "extended" carries fields beyond EN 16931 that the KoSIT mapping, and
     * with it this page, does not know. Empty for every other document.
     */
    private function profile(InvoiceModel $model): string {
        $spec = strtolower(trim((string)$model->value('BG-2/BT-24')));
        return preg_match('/:(?:1p0|2p0):(minimum|basicwl|extended)$/D', $spec, $m) === 1 ? $m[1] : '';
    }
}
