<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Waxbill\Payment;

use OCA\Waxbill\Model\InvoiceModel;
use OCA\Waxbill\Model\Node;
use OCA\Waxbill\Reader\DecimalAmount;
use OCA\Waxbill\Service\Detector;
use OCA\Waxbill\Service\QrCode;

/**
 * The payload of a GiroCode (EPC QR code, EPC069-12 version 002): what a
 * banking app needs to fill in a SEPA credit transfer.
 *
 * Only for an invoice that asks for exactly that: amount due in euro, payment
 * by credit transfer (UNTDID 4461 code 30 or 58) to an account with an IBAN.
 * Anything else gets no code, rather than a code that fills in something the
 * invoice did not say.
 */
final class GiroCode {
    /** Payment means codes that are credit transfers: 30 credit transfer, 58 SEPA credit transfer. */
    private const TRANSFER_CODES = ['30', '58'];

    /** Formats whose BT-85 is the owner of the account, not just its name. */
    private const OWNER_FORMATS = [Detector::EBINTERFACE, Detector::FATTURAPA];

    /** The largest amount the EPC guideline allows. */
    private const MAX_CENTS = 99999999999;

    /** The characters a SEPA transfer has room for: the payee's name, the remittance information. */
    private const MAX_NAME = 70;
    public const MAX_REMITTANCE = 140;

    /**
     * @return array{payload: string, name: string, iban: string, amount: string}|null
     *         the payload and what it pays to whom; or null when the invoice
     *         does not ask for a credit transfer in euro, or asks for one the
     *         code has no room for
     */
    public static function fromInvoice(InvoiceModel $m): ?array {
        $transfer = self::transfer($m);
        if ($transfer === null || $transfer['payload'] === null) {
            return null;
        }
        return [
            'payload' => $transfer['payload'],
            'name' => self::nameInCode($transfer['name']),
            'iban' => $transfer['iban'],
            'amount' => $transfer['amount'],
        ];
    }

    /**
     * The transfer the invoice asks for, with the payee and the remittance
     * information in full, and the payload of its code.
     *
     * The payload is null when the code cannot hold the transfer: the
     * remittance information is longer than a transfer carries, or the text
     * has more bytes than the code. A cut reference would lose the very
     * number the seller looks for, so there is no code rather than that one.
     * Only the name is shortened for the code, as banks do themselves.
     *
     * @return array{payload: ?string, name: string, iban: string, amount: string, remittance: string, instruction: int, terms: array{name: string, remittance: string}}|null
     *         also the place of the payment instruction (BG-16) it comes
     *         from, and the terms that gave the name and the remittance
     *         information; null when the invoice does not ask for a credit
     *         transfer in euro
     */
    public static function transfer(InvoiceModel $m): ?array {
        // Credit notes, self-billed invoices and instalments (FatturaPA
        // instalments summed into the amount due, or several due dates) get
        // no code: one that fills in a transfer to the seller over the whole
        // amount would invite exactly the wrong payment. PaymentSummary
        // decides this for the whole page.
        $summary = PaymentSummary::of($m);
        if ($summary->currency !== 'EUR' || $summary->transferRuledOut()) {
            return null;
        }
        $amount = self::amount($summary->amountDue);
        if ($amount === null) {
            return null;
        }
        $account = self::account($m);
        if ($account === null) {
            return null;
        }
        [$iban, $bic, $remittanceInfo, $holder, $instruction] = $account;
        // Who is paid: the payee the invoice names (BG-10), else, where the
        // format makes BT-85 the owner of the account (ebInterface
        // BankAccountOwner, FatturaPA Beneficiario), the owner of exactly this
        // account, else the seller. Banks compare the name with the account
        // (verification of payee), so the name of one account never travels
        // with the IBAN of another. In UBL and CII, BT-85 is only the name of
        // the account and may be a label ("business account").
        $owner = in_array($m->format, self::OWNER_FORMATS, true) ? $holder : null;
        $party = $m->find('BG-10');
        $payee = $party?->value('BT-59');
        if ($party !== null && self::clean((string)$payee) === '') {
            // Somebody else is paid, but the invoice does not say who: the
            // account is theirs, and the seller's name does not belong to it.
            return null;
        }
        $name = self::clean((string)($payee ?? $owner ?? $m->find('BG-4')?->value('BT-27')));
        if ($name === '') {
            return null;
        }

        // The remittance information as the invoice gives it (BT-83): a
        // creditor reference (ISO 11649, "RF..", with check digits like an
        // IBAN) goes into its own field, any other text is free text and
        // stays as it is. Without one, the invoice number.
        $remittance = self::clean((string)$remittanceInfo);
        $reference = '';
        $remittanceTerm = 'BT-83';
        $compact = strtoupper(str_replace(' ', '', $remittance));
        if (preg_match('/^RF\d{2}[A-Z0-9]{1,21}$/D', $compact) === 1 && self::checkDigitsValid($compact)) {
            $reference = $compact;
            $remittance = '';
        } elseif ($remittance === '') {
            $remittance = self::clean((string)$m->value('BT-1'));
            $remittanceTerm = 'BT-1';
        }

        $payload = implode("\n", ['BCD', '002', '1', 'SCT', $bic, self::nameInCode($name), $iban, 'EUR' . $amount, '', $reference, $remittance]);
        $fits = mb_strlen($remittance, 'UTF-8') <= self::MAX_REMITTANCE && strlen($payload) <= QrCode::MAX_BYTES;
        return [
            'payload' => $fits ? $payload : null,
            'name' => $name,
            'iban' => $iban,
            'amount' => $amount,
            'remittance' => $reference !== '' ? $reference : $remittance,
            'instruction' => $instruction,
            'terms' => ['name' => $payee !== null ? 'BT-59' : ($owner !== null ? 'BT-85' : 'BT-27'), 'remittance' => $remittanceTerm],
        ];
    }

    /**
     * The amount due as the GiroCode writes it ("1402.72"), or null when it
     * is not a positive amount the guideline allows.
     */
    private static function amount(?string $raw): ?string {
        // Read like every other amount ("1402.72", " .50", "1402."), then checked for the code.
        $normal = $raw === null ? null : DecimalAmount::normalize($raw);
        if ($normal === null || preg_match('/^(\d+)(?:\.(\d+))?$/D', $normal, $match) !== 1) {
            return null;
        }
        $fraction = $match[2] ?? '';
        // More than two decimals are only allowed as trailing zeros.
        if (strlen($fraction) > 2 && trim(substr($fraction, 2), '0') !== '') {
            return null;
        }
        $whole = ltrim($match[1], '0');
        $cents = str_pad(substr($fraction, 0, 2), 2, '0');
        if (strlen($whole) > 9) {
            return null;
        }
        $value = (int)(($whole === '' ? '0' : $whole) . $cents);
        if ($value <= 0 || $value > self::MAX_CENTS) {
            return null;
        }
        return ($whole === '' ? '0' : $whole) . '.' . $cents;
    }

    /**
     * IBAN, BIC, remittance information and named holder (BT-85) of the
     * first credit transfer that names an IBAN, and which instruction it is.
     *
     * @return array{0: string, 1: string, 2: ?string, 3: ?string, 4: int}|null
     */
    private static function account(InvoiceModel $m): ?array {
        foreach ($m->all('BG-16') as $instruction => $means) {
            if (!in_array(trim((string)$means->value('BT-81')), self::TRANSFER_CODES, true)) {
                continue;
            }
            // Two remittance texts for the same accounts: which one the
            // transfer has to carry is not known, so no code.
            if (count(array_unique(self::values($means, 'BT-83'))) > 1) {
                continue;
            }
            foreach ($means->childrenOf('BG-17') as $account) {
                foreach (self::values($account, 'BT-84') as $id) {
                    $iban = strtoupper(preg_replace('/\s+/', '', $id) ?? '');
                    if (preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/D', $iban) !== 1 || !self::ibanChecksumValid($iban)) {
                        continue;
                    }
                    $bic = strtoupper(preg_replace('/\s+/', '', (string)$account->value('BT-86')) ?? '');
                    // The BIC is optional; one that is not a BIC is left out.
                    if (preg_match('/^[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?$/D', $bic) !== 1) {
                        $bic = '';
                    }
                    $holder = trim((string)$account->value('BT-85'));
                    return [$iban, $bic, $means->value('BT-83'), $holder === '' ? null : $holder, $instruction];
                }
            }
        }
        return null;
    }

    /**
     * The ISO 13616 check digits (mod 97): an IBAN with a typing error is
     * not put into a code that a banking app would take as it is. A valid
     * checksum says nothing about whom the account belongs to.
     */
    public static function ibanChecksumValid(string $iban): bool {
        return self::checkDigitsValid($iban);
    }

    /** The check digits in places 3 and 4 of an IBAN or an RF reference (ISO 7064, mod 97-10). */
    private static function checkDigitsValid(string $code): bool {
        $rearranged = substr($code, 4) . substr($code, 0, 4);
        $remainder = 0;
        foreach (str_split($rearranged) as $char) {
            $digits = ctype_digit($char) ? $char : (string)(ord($char) - 55);
            foreach (str_split($digits) as $digit) {
                $remainder = ($remainder * 10 + (int)$digit) % 97;
            }
        }
        return $remainder === 1;
    }

    /** @return list<string> */
    private static function values(Node $node, string $id): array {
        $values = [];
        foreach ($node->childrenOf($id) as $child) {
            if ($child->value !== null && $child->value !== '') {
                $values[] = $child->value;
            }
        }
        return $values;
    }

    /**
     * One line of the payload: line breaks and other control characters
     * become spaces (a break would shift every later field), runs of spaces
     * one. Nothing else changes, and nothing is cut.
     */
    private static function clean(string $text): string {
        return trim(preg_replace('/[\x00-\x1F\x7F\s]+/u', ' ', $text) ?? '');
    }

    private static function nameInCode(string $name): string {
        return rtrim(mb_substr($name, 0, self::MAX_NAME, 'UTF-8'));
    }
}
