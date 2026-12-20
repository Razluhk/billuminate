<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Waxbill\Payment;

use OCA\Waxbill\Model\InvoiceModel;
use OCA\Waxbill\Service\QrCode;

/**
 * Writes a transfer as the payload of a GiroCode (EPC QR code, EPC069-12
 * version 002): what a banking app needs to fill it in. Who is paid, how much
 * and whether at all is decided before (PaymentSummary, Transfer).
 */
final class GiroCode {
    /** The characters a SEPA transfer has room for: the payee's name, the remittance information. */
    private const MAX_NAME = 70;
    public const MAX_REMITTANCE = 140;

    /**
     * The payload, or null when the code cannot hold the transfer: the
     * remittance information is longer than a transfer carries, or the text
     * has more bytes than the code. A cut reference would lose the very
     * number the seller looks for, so there is no code rather than that one.
     * Only the name is shortened, as banks do themselves.
     */
    public static function payload(Transfer $transfer): ?string {
        $reference = $transfer->structured ? $transfer->remittance : '';
        $text = $transfer->structured ? '' : $transfer->remittance;
        $payload = implode("\n", ['BCD', '002', '1', 'SCT', $transfer->bic, self::name($transfer), $transfer->iban, 'EUR' . $transfer->amount, '', $reference, $text]);
        return mb_strlen($text, 'UTF-8') <= self::MAX_REMITTANCE && strlen($payload) <= QrCode::MAX_BYTES ? $payload : null;
    }

    /** The payee as the code names them. */
    public static function name(Transfer $transfer): string {
        return rtrim(mb_substr($transfer->payee, 0, self::MAX_NAME, 'UTF-8'));
    }

    /**
     * The code of an invoice, for a caller that has no PaymentSummary of it.
     *
     * @return array{payload: string, name: string, iban: string, amount: string}|null
     *         the payload and what it pays to whom; or null when the invoice
     *         does not ask for a credit transfer in euro, or asks for one the
     *         code has no room for
     */
    public static function fromInvoice(InvoiceModel $m): ?array {
        $transfer = PaymentSummary::of($m)->transfer;
        $payload = $transfer === null ? null : self::payload($transfer);
        return $transfer === null || $payload === null ? null : ['payload' => $payload, 'name' => self::name($transfer), 'iban' => $transfer->iban, 'amount' => $transfer->amount];
    }

    /**
     * The transfer of an invoice with the payload of its code, for a caller
     * that has no PaymentSummary of it. The name is in full.
     *
     * @return array{payload: ?string, name: string, iban: string, amount: string, remittance: string, instruction: int, terms: array{name: string, remittance: string}}|null
     */
    public static function transfer(InvoiceModel $m): ?array {
        $transfer = PaymentSummary::of($m)->transfer;
        return $transfer === null ? null : [
            'payload' => self::payload($transfer),
            'name' => $transfer->payee,
            'iban' => $transfer->iban,
            'amount' => $transfer->amount,
            'remittance' => $transfer->remittance,
            'instruction' => $transfer->instruction,
            'terms' => ['name' => $transfer->payeeTerm, 'remittance' => $transfer->remittanceTerm],
        ];
    }

    /**
     * The ISO 13616 check digits (mod 97): an IBAN with a typing error is
     * not put into a code that a banking app would take as it is. A valid
     * checksum says nothing about whom the account belongs to.
     */
    public static function ibanChecksumValid(string $iban): bool {
        return CheckDigits::valid($iban);
    }
}
