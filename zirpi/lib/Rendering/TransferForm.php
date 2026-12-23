<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Zirpi\Rendering;

use OCA\Zirpi\Model\InvoiceModel;
use OCA\Zirpi\Payment\GiroCode;
use OCA\Zirpi\Payment\PaymentSummary;
use OCA\Zirpi\Payment\Transfer;
use OCA\Zirpi\Service\Format;
use OCA\Zirpi\Service\Translator;

/**
 * The fields of a bank transfer, one by one, for the panel beside the invoice
 * that copies each with a click. Offered exactly where the page offers a
 * transfer: a credit note, a direct debit or an unclear amount has none.
 *
 * Every field has what the reader sees and what is copied. They differ where a
 * form takes less than the eye wants: the gaps in the IBAN, the marks between
 * the thousands and the currency are not copied.
 *
 * @phpstan-type Row array{label: string, text: string, copy: string, note?: string}
 * @phpstan-type Form array{title: string, several: bool, rows: list<Row>}
 */
final class TransferForm {
    private readonly Format $format;

    public function __construct(private readonly Translator $tr) {
        $this->format = Format::forLanguage($tr->language, $tr);
    }

    /**
     * @param list<InvoiceModel> $models the invoices of a file
     *
     * @return list<Form> one for each that asks for a transfer
     */
    public function forms(array $models): array {
        $forms = [];
        foreach ($models as $m) {
            $transfer = PaymentSummary::of($m)->transfer;
            if ($transfer !== null) {
                $forms[] = [
                    'title' => trim($this->tr->t('Invoice %s', [self::visible((string)$m->value('BT-1'))])),
                    // Whether the file holds more invoices than this one.
                    'several' => count($models) > 1,
                    'rows' => $this->rows($transfer),
                ];
            }
        }
        return $forms;
    }

    /** @return list<Row> */
    private function rows(Transfer $transfer): array {
        $payee = self::visible($transfer->payee);
        $amount = $this->format->amount($transfer->amount);
        $remittance = self::visible($transfer->remittance);
        $rows = [
            ['label' => $this->tr->t('Payee'), 'text' => $payee, 'copy' => $payee],
            ['label' => 'IBAN', 'text' => implode(' ', str_split($transfer->iban, 4)), 'copy' => $transfer->iban],
        ];
        if ($transfer->bic !== '') {
            $rows[] = ['label' => $this->tr->t('BIC'), 'text' => $transfer->bic, 'copy' => $transfer->bic];
        }
        $rows[] = ['label' => $this->tr->t('Amount'), 'text' => $this->format->amount($transfer->amount, 'EUR'), 'copy' => str_replace($this->format->groupSeparator(), '', $amount)];
        if ($remittance !== '') {
            $row = ['label' => $this->tr->t('Remittance information'), 'text' => $remittance, 'copy' => $remittance];
            $length = mb_strlen($remittance, 'UTF-8');
            if ($length > GiroCode::MAX_REMITTANCE) {
                $row['note'] = $this->tr->t('A transfer holds at most %1$s characters of remittance information, this one has %2$s. That is why there is no GiroCode.', [(string)GiroCode::MAX_REMITTANCE, (string)$length]);
            }
            $rows[] = $row;
        }
        return $rows;
    }

    /**
     * Text of a foreign file without characters nobody sees, such as those
     * that turn the direction of writing: what is copied is what was read.
     */
    private static function visible(string $text): string {
        return trim(preg_replace(['/\p{Cf}+/u', '/[\p{C}\p{Z}\s]+/u'], ['', ' '], mb_scrub($text, 'UTF-8')) ?? '');
    }
}
