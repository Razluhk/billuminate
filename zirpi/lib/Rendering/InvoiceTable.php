<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Zirpi\Rendering;

use OCA\Zirpi\Model\InvoiceModel;
use OCA\Zirpi\Payment\PaymentSummary;
use OCA\Zirpi\Service\CodeLists;
use OCA\Zirpi\Service\Format;
use OCA\Zirpi\Service\Translator;

/**
 * Invoices as a table (CSV), one line each, for a spreadsheet or a program
 * that takes such a file. A line is written for every invoice of a file, and
 * for a file that cannot be read: it has only the name and the reason, so
 * that nothing is missing without a word.
 *
 * The notation is the one a spreadsheet of the reader's language opens with a
 * double click: decimal comma and semicolon, or decimal point and comma.
 * Dates are YYYY-MM-DD in every language, amounts have no marks between the
 * thousands and are the ones the invoice states, a credit note's included.
 */
final class InvoiceTable {
    /** Tells spreadsheets that the file is UTF-8. */
    private const BOM = "\u{FEFF}";

    /**
     * Where a spreadsheet would run a text as a formula: at its start, and
     * behind anything that separates cells. A spreadsheet set to another
     * language than Nextcloud splits the lines at its own separator, which may
     * stand in the middle of a text here.
     */
    private const FORMULA_START = '/((?:^|[;,|])[\s"\']*)(?=[=+\-@\x{FF1D}\x{FF0B}\x{FF0D}\x{FF20}])/u';

    private readonly Format $format;

    /** English keeps the ISO date and still names one that cannot be read. */
    private readonly Format $dates;

    public function __construct(private readonly Translator $tr) {
        $this->format = Format::forLanguage($tr->language, $tr);
        $this->dates = Format::forLanguage('en', $tr);
    }

    /** The line with the names of the columns, at the start of the file. */
    public function header(): string {
        return self::BOM . $this->line($this->columns());
    }

    /** @param list<InvoiceModel> $models the invoices of a file */
    public function rows(string $file, array $models): string {
        return implode('', array_map(fn (InvoiceModel $m): string => $this->row($file, $m), $models));
    }

    /** The line of a file without an invoice to show, with the reason. */
    public function failed(string $file, string $reason): string {
        return $this->line([self::text($file), ...array_fill(0, count($this->columns()) - 2, ''), self::text($reason)]);
    }

    /** @return list<string> the names of the columns, in the order of row() */
    private function columns(): array {
        return [
            $this->tr->t('File'),
            $this->tr->t('Invoice type'),
            $this->tr->t('Invoice number'),
            $this->tr->t('Invoice date'),
            $this->tr->t('Due date'),
            $this->tr->t('Seller'),
            $this->tr->t('VAT identifier'),
            $this->tr->t('Buyer'),
            $this->tr->t('Purchase order reference'),
            $this->tr->t('Project reference'),
            $this->tr->t('Buyer reference'),
            $this->tr->t('Currency'),
            $this->tr->t('Total without VAT'),
            $this->tr->t('Total VAT'),
            $this->tr->t('Total with VAT'),
            $this->tr->t('Paid amount'),
            $this->tr->t('Amount due for payment'),
            $this->tr->t('Payee'),
            'IBAN',
            $this->tr->t('BIC'),
            $this->tr->t('Remittance information'),
            $this->tr->t('Note'),
        ];
    }

    private function row(string $file, InvoiceModel $m): string {
        $payment = PaymentSummary::of($m);
        // Bank details only where the page offers a transfer as well.
        $transfer = $payment->transfer;
        $seller = $m->find('BG-4');
        $totals = $m->find('BG-22');
        $type = trim((string)$m->value('BT-3'));
        $known = CodeLists::INVOICE_TYPES[$type] ?? ($payment->credit ? 'Credit note' : null);
        return $this->line([
            self::text($file),
            $known === null ? self::text($type) : $this->tr->t($known),
            self::text($m->value('BT-1')),
            self::text($this->dates->date($m->value('BT-2'))),
            // Only a date the whole amount due is to be paid by: a program that
            // takes the file would pay it all on the day of an instalment.
            $payment->instalments ? '' : self::text($this->dueDates($payment)),
            self::text($seller?->value('BT-27')),
            self::text($seller?->value('BT-31')),
            self::text($m->find('BG-7')?->value('BT-44')),
            self::text($m->value('BT-13')),
            self::text($m->value('BT-11')),
            self::text($m->value('BT-10')),
            self::text($payment->currency),
            $this->number($totals?->value('BT-109')),
            $this->number($totals?->value('BT-110')),
            $this->number($totals?->value('BT-112')),
            $this->number($totals?->value('BT-113')),
            $this->number($payment->amountDue),
            self::text($transfer?->payee),
            self::text($transfer?->iban),
            self::text($transfer?->bic),
            self::text($transfer?->remittance),
            self::text($this->note($payment)),
        ]);
    }

    private function dueDates(PaymentSummary $payment): string {
        return implode(', ', array_map($this->dates->date(...), $payment->dueDates));
    }

    /** What the reader has to know before using the amount due. */
    private function note(PaymentSummary $payment): string {
        $notes = [];
        if ($payment->dueUnclear) {
            $notes[] = $this->tr->t('Remaining amount unclear');
        } elseif ($payment->noPayment) {
            $notes[] = $this->tr->t('No payment required');
        }
        if ($payment->instalments) {
            $dates = $this->dueDates($payment);
            $notes[] = $dates === '' ? $this->tr->t('To be paid in instalments') : $this->tr->t('To be paid in instalments, due: %s', [$dates]);
        }
        return implode(', ', $notes);
    }

    /** An amount as a number a spreadsheet can add up; anything else is text. */
    private function number(?string $raw): string {
        $raw = trim((string)$raw);
        return preg_match('/^[+-]?(\d+\.?\d*|\.\d+)$/D', $raw) === 1
            ? str_replace($this->format->groupSeparator(), '', $this->format->amount($raw))
            : self::text($raw);
    }

    /**
     * Text of a foreign file as one line of visible characters. Spreadsheets
     * run a cell that starts like a formula; an apostrophe makes it text.
     */
    private static function text(?string $value): string {
        $text = trim(preg_replace(['/\p{Cf}+/u', '/[\p{C}\p{Z}\s]+/u'], ['', ' '], mb_scrub((string)$value, 'UTF-8')) ?? '');
        return preg_replace(self::FORMULA_START, "$1'", $text) ?? '';
    }

    /** @param list<string> $cells */
    private function line(array $cells): string {
        $separator = $this->format->listSeparator();
        return implode($separator, array_map(
            static fn (string $cell): string => strpbrk($cell, $separator . '"') === false ? $cell : '"' . str_replace('"', '""', $cell) . '"',
            $cells,
        )) . "\r\n";
    }
}
