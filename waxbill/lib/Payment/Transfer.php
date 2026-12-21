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

/**
 * The credit transfer an invoice asks for: who is paid, on which account, how
 * much and with which text. PaymentSummary makes it once per invoice and
 * hands it to everything that helps to pay: the GiroCode and the rows to copy
 * on a phone.
 *
 * All of it is in full, as the invoice has it. What a code has room for is
 * the business of GiroCode.
 */
final class Transfer {
    /** Payment means codes that are credit transfers: 30 credit transfer, 58 SEPA credit transfer. */
    private const TRANSFER_CODES = ['30', '58'];

    /** Formats whose BT-85 is the owner of the account, not just its name. */
    private const OWNER_FORMATS = [Detector::EBINTERFACE, Detector::FATTURAPA];

    /** The largest amount the EPC guideline allows. */
    private const MAX_CENTS = 99999999999;

    /**
     * @param string $payee who is paid
     * @param string $payeeTerm the term that names them: BT-59, BT-85 or BT-27
     * @param string $iban in capitals, without spaces, its check digits are right
     * @param string $bic empty when the invoice gives none, or none that is one
     * @param string $amount in euro, as "1402.72"
     * @param bool $structured whether the remittance information is a creditor
     *        reference (ISO 11649), which has a field of its own in a transfer
     * @param string $remittance that reference, or the text
     * @param string $remittanceTerm the term it comes from: BT-83 or BT-1
     * @param int $instruction the place of the payment instruction (BG-16)
     *        that the account and the remittance information come from
     */
    private function __construct(
        public readonly string $payee,
        public readonly string $payeeTerm,
        public readonly string $iban,
        public readonly string $bic,
        public readonly string $amount,
        public readonly bool $structured,
        public readonly string $remittance,
        public readonly string $remittanceTerm,
        public readonly int $instruction,
    ) {
    }

    /**
     * Only for an invoice that asks for exactly that: an amount due in euro,
     * payment by credit transfer (UNTDID 4461 code 30 or 58) to an account
     * with an IBAN, and a payee it names. Anything else gives none, rather
     * than one that fills in something the invoice did not say. Whether the
     * invoice asks for money at all, and for one amount at one date, is
     * decided before (PaymentSummary::transferRuledOut).
     *
     * @param ?string $amountDue BT-115 as the model has it
     * @param string $currency the currency of the invoice, in capitals
     */
    public static function from(InvoiceModel $m, ?string $amountDue, string $currency): ?self {
        $amount = $currency === 'EUR' ? self::amount($amountDue) : null;
        $account = $amount === null ? null : self::account($m);
        if ($amount === null || $account === null) {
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
        $remittanceTerm = 'BT-83';
        $compact = strtoupper(str_replace(' ', '', $remittance));
        $structured = preg_match('/^RF\d{2}[A-Z0-9]{1,21}$/D', $compact) === 1 && CheckDigits::valid($compact);
        if ($structured) {
            $remittance = $compact;
        } elseif ($remittance === '') {
            $remittance = self::clean((string)$m->value('BT-1'));
            $remittanceTerm = 'BT-1';
        }
        return new self(
            payee: $name,
            payeeTerm: $payee !== null ? 'BT-59' : ($owner !== null ? 'BT-85' : 'BT-27'),
            iban: $iban,
            bic: $bic,
            amount: $amount,
            structured: $structured,
            remittance: $remittance,
            remittanceTerm: $remittanceTerm,
            instruction: $instruction,
        );
    }

    /**
     * The amount due as a transfer writes it ("1402.72"), or null when it
     * is not a positive amount the guideline allows.
     */
    private static function amount(?string $raw): ?string {
        // Read like every other amount ("1402.72", " .50", "1402."), then checked for the transfer.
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
            // transfer has to carry is not known, so there is none. Empty
            // ones and ones of white space only say nothing and do not count;
            // the text checked here is the one the transfer carries.
            $texts = array_values(array_unique(array_filter(array_map(self::clean(...), self::values($means, 'BT-83')), static fn (string $t): bool => $t !== '')));
            if (count($texts) > 1) {
                continue;
            }
            foreach ($means->childrenOf('BG-17') as $account) {
                foreach (self::values($account, 'BT-84') as $id) {
                    $iban = strtoupper(preg_replace('/\s+/', '', $id) ?? '');
                    if (preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/D', $iban) !== 1 || !CheckDigits::valid($iban)) {
                        continue;
                    }
                    $bic = strtoupper(preg_replace('/\s+/', '', (string)$account->value('BT-86')) ?? '');
                    // The BIC is optional; one that is not a BIC is left out.
                    if (preg_match('/^[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?$/D', $bic) !== 1) {
                        $bic = '';
                    }
                    $holder = trim((string)$account->value('BT-85'));
                    return [$iban, $bic, $texts[0] ?? null, $holder === '' ? null : $holder, $instruction];
                }
            }
        }
        return null;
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
     * One line of a transfer: line breaks and other control characters
     * become spaces (a break would shift every later field of a code), runs
     * of spaces one. Nothing else changes, and nothing is cut.
     */
    private static function clean(string $text): string {
        return trim(preg_replace('/[\x00-\x1F\x7F\s]+/u', ' ', $text) ?? '');
    }
}
