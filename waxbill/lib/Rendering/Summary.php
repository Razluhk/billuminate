<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Waxbill\Rendering;

use OCA\Waxbill\Model\InvoiceModel;
use OCA\Waxbill\Payment\PaymentSummary;
use OCA\Waxbill\Service\Format;
use OCA\Waxbill\Service\Translator;

/**
 * The invoice in a few lines of plain text, for a mail or a ticket: what it
 * is, from whom, when, and how much. The words, dates and amounts are those
 * of the page. A value the invoice does not carry has no line; nothing is
 * guessed. Accounts are left out on purpose: a copied text travels further
 * than the file, and paying belongs to the page and its GiroCode.
 *
 * Every value is text of a foreign file. It becomes one line of visible
 * characters and is cut at MAX_LENGTH, so that a file cannot add lines of its
 * own that read like ours.
 */
final class Summary {
    private const MAX_LENGTH = 200;

    private readonly Format $format;

    public function __construct(private readonly Translator $tr) {
        $this->format = Format::forLanguage($tr->language, $tr);
    }

    /** @param list<InvoiceModel> $models the invoices of a file, one block each */
    public function text(array $models): string {
        return implode("\n\n", array_filter(array_map($this->block(...), $models), static fn (string $block): bool => $block !== ''));
    }

    private function block(InvoiceModel $m): string {
        $payment = PaymentSummary::of($m);
        $lines = [
            // Without a number the word alone: "Invoice".
            trim($this->tr->t($payment->credit ? 'Credit note %s' : 'Invoice %s', [$this->line($m->value('BT-1'))])),
            $this->row($this->tr->t('Seller'), $this->line($m->find('BG-4')?->value('BT-27'))),
            $this->row($this->tr->t('Invoice date'), $this->format->date($this->line($m->value('BT-2')))),
            // The date of an instalment says so, as on the page: above the whole
            // amount due it would read as the date for all of it.
            $this->row($payment->instalments ? $this->tr->t('Instalment due') : $this->tr->t('Due date'), implode(', ', array_map(fn (string $day): string => $this->format->date($this->line($day)), $payment->dueDates))),
            $this->amount($payment),
        ];
        return implode("\n", array_filter($lines, static fn (string $line): bool => $line !== ''));
    }

    /** The amount as the card beside the title names it. */
    private function amount(PaymentSummary $payment): string {
        if ($payment->dueUnclear) {
            return $this->row($this->tr->t('Amount due for payment'), $this->tr->t('Remaining amount unclear'));
        }
        $amount = $this->line($payment->amountDue);
        if ($amount === '') {
            return '';
        }
        return $this->row(
            $payment->credit ? $this->tr->t('Credit amount') : $this->tr->t('Amount due for payment'),
            $payment->noPayment ? $this->tr->t('No payment required') : $this->format->amount($amount, $this->line($payment->currency)),
        );
    }

    private function row(string $label, string $value): string {
        // French sets a space before the colon.
        return $value === '' ? '' : $label . (str_starts_with($this->tr->language, 'fr') ? ' : ' : ': ') . $value;
    }

    private function line(?string $value): string {
        $text = trim(preg_replace('/[\p{C}\p{Z}\s]+/u', ' ', mb_scrub((string)$value, 'UTF-8')) ?? '');
        return mb_strlen($text, 'UTF-8') > self::MAX_LENGTH ? rtrim(mb_substr($text, 0, self::MAX_LENGTH - 1, 'UTF-8')) . "\u{2026}" : $text;
    }
}
