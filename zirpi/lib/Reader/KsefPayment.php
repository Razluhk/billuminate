<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Zirpi\Reader;

use OCA\Zirpi\Model\Node;

/**
 * What a KSeF invoice says about paying it: whom, on which account, by when,
 * and what is still due. See KsefReader for the rest of the invoice.
 */
final class KsefPayment {
    use XmlHelpers;

    /** XPath prefix of the invoice's elements (see XmlHelpers). */
    private const PREFIX = 'f';

    /** FormaPlatnosci => UNTDID 4461 (BT-81); bon (3), kredyt (5) and mobilna (7) have no counterpart. */
    private const PAYMENT_MEANS = ['1' => '10', '2' => '48', '4' => '20', '6' => '30'];

    /** FormaPlatnosci as the schema names them, for the codes without a counterpart. */
    private const PAYMENT_MEANS_NAMES = ['3' => 'bon', '5' => 'kredyt', '7' => 'mobilna'];

    public function __construct(
        \DOMXPath $xpath,
        private readonly ?\DOMElement $root,
        private readonly ?\DOMElement $fa,
    ) {
        $this->xpath = $xpath;
    }

    /** Several due dates are kept together, as CII writes them (";"). */
    public function dueDates(): ?string {
        $dates = array_values(array_filter(array_map(
            fn (\DOMElement $term): ?string => $this->date('Termin', $term),
            $this->all('Platnosc/TerminPlatnosci', $this->fa),
        )));
        return $dates === [] ? null : implode(';', $dates);
    }

    /**
     * Several payment terms, with a date (Termin) or described (TerminOpis,
     * "30 days after delivery"), split the amount due.
     */
    public function inInstalments(): bool {
        return count($this->all('Platnosc/TerminPlatnosci', $this->fa)) > 1;
    }

    /**
     * A known amount to pay with no amount due left: the payments the invoice
     * lists leave the rest open (see paidAndDue).
     */
    public function dueUnclear(): bool {
        $base = $this->text('Rozliczenie/DoZaplaty', $this->fa) ?? $this->text('P_15', $this->fa);
        return $base !== null && $this->paidAndDue($this->text('P_15', $this->fa))[1] === null;
    }

    /**
     * A factor (Podmiot3 with Rola 1) is paid instead of the seller.
     *
     * @return list<Node>
     */
    public function payee(): array {
        $third = $this->factor();
        if ($third !== null) {
            $out = [];
            $this->leaf($out, 'BT-59', $this->text('DaneIdentyfikacyjne/Nazwa', $third));
            $this->leaf($out, 'BT-60', $this->text('DaneIdentyfikacyjne/NIP', $third));
            return $out;
        }
        return [];
    }

    /** The factor: the first third party with Rola 1, named or not. */
    private function factor(): ?\DOMElement {
        foreach ($this->all('Podmiot3', $this->root) as $third) {
            if ($this->text('Rola', $third) === '1') {
                return $third;
            }
        }
        return null;
    }

    /**
     * One payment instruction for the means of payment with the accounts to
     * pay to. An invoice that names a factor (Podmiot3, Rola 1) is paid to the
     * factor's accounts (RachunekBankowyFaktora) only; without them it names
     * no account to pay to, so the seller's are not offered under the factor's
     * name. Factor accounts without a named factor are just as unclear. Every
     * account stays listed in the national block.
     *
     * @return list<Node> empty when the invoice says nothing about it
     */
    public function instruction(): array {
        $pay = $this->first('Platnosc', $this->fa);
        if ($pay === null) {
            return [];
        }
        $out = [];
        $means = $this->text('FormaPlatnosci', $pay);
        // A code without a counterpart keeps its own name: as a bare number it
        // would read as a different UNTDID code.
        $this->leaf($out, 'BT-81', $means === null ? null : (self::PAYMENT_MEANS[$means] ?? null));
        $this->leaf($out, 'BT-82', $this->join([
            $means !== null && !isset(self::PAYMENT_MEANS[$means]) ? $this->join([$means, self::PAYMENT_MEANS_NAMES[$means] ?? null], ' ') : null,
            $this->text('OpisPlatnosci', $pay),
        ], ', '));
        // A factor named only by its tax number or not at all leaves the
        // payment code without the name of whom it pays: no account then.
        $factor = $this->factor();
        $factorAccounts = $this->all('RachunekBankowyFaktora', $pay);
        $accounts = match (true) {
            $factor !== null => $this->text('DaneIdentyfikacyjne/Nazwa', $factor) !== null ? $factorAccounts : [],
            default => $factorAccounts === [] ? $this->all('RachunekBankowy', $pay) : [],
        };
        foreach ($accounts as $account) {
            $children = [];
            $this->leaf($children, 'BT-84', $this->text('NrRB', $account));
            $this->leaf($children, 'BT-86', $this->text('SWIFT', $account));
            $this->group($out, 'BG-17', $children);
        }
        return $out;
    }

    /** Payment terms (BT-20): the terms described in words and the discount. */
    public function terms(): ?string {
        $parts = [];
        foreach ($this->all('Platnosc/TerminPlatnosci/TerminOpis', $this->fa) as $described) {
            $parts[] = $this->join([$this->text('Ilosc', $described), $this->text('Jednostka', $described), $this->text('ZdarzeniePoczatkowe', $described)], ' ');
        }
        $discount = $this->first('Platnosc/Skonto', $this->fa);
        if ($discount !== null) {
            $parts[] = $this->join(['Skonto:', $this->text('WarunkiSkonta', $discount), $this->text('WysokoscSkonta', $discount)], ' ');
        }
        return $this->join($parts, '; ');
    }

    /**
     * @param list<int|string> $groups the VAT groups of the header, by their suffix
     *
     * @return list<Node>
     */
    public function totals(array $groups): array {
        $net = [];
        $vat = [];
        $vatPln = [];
        foreach ($groups as $suffix) {
            $net[] = (string)$this->text('P_13_' . $suffix, $this->fa);
            $vat[] = (string)$this->text('P_14_' . $suffix, $this->fa);
            $vatPln[] = (string)$this->text('P_14_' . $suffix . 'W', $this->fa);
        }
        $total = $this->text('P_15', $this->fa);
        [$paid, $due] = $this->paidAndDue($total);
        $out = [];
        $this->leaf($out, 'BT-109', DecimalAmount::sum($net));
        $this->leaf($out, 'BT-110', DecimalAmount::sum($vat));
        $this->leaf($out, 'BT-111', DecimalAmount::sum($vatPln));
        $this->leaf($out, 'BT-112', $total);
        $this->leaf($out, 'BT-113', $paid);
        $this->leaf($out, 'BT-115', $due);
        return $out;
    }

    /**
     * What has been paid (BT-113) and what is still due (BT-115).
     *
     * Rozliczenie/DoZaplaty is P_15 with charges and deductions applied, and
     * DoRozliczenia an amount overpaid that is to be settled or refunded.
     * Platnosc says whether the invoice was paid: Zaplacono = 1 in full,
     * ZnacznikZaplatyCzesciowej = 2 in full in several parts, = 1 in part,
     * with the parts listed. A part that also stands among the deductions
     * would count twice; with both, the rest is not known and no amount is
     * given as due, so no payment code over the full sum is offered either.
     * The same holds where the parts and their state do not fit together:
     * parts listed without the state, or with a state the schema does not
     * know, a state of payment in part without any part, and a part below
     * zero on an invoice to pay. Taking the full amount there would offer
     * the payment once more; the rest is not known.
     *
     * @return array{0: ?string, 1: ?string} paid, due
     */
    private function paidAndDue(?string $total): array {
        $base = $this->text('Rozliczenie/DoZaplaty', $this->fa) ?? $total;
        $mark = $this->text('Platnosc/ZnacznikZaplatyCzesciowej', $this->fa);
        $partValues = array_map(fn (\DOMElement $part): string => (string)$this->text('KwotaZaplatyCzesciowej', $part), $this->all('Platnosc/ZaplataCzesciowa', $this->fa));
        // One part that cannot be read leaves the sum of the parts unknown;
        // it must not be dropped and the rest computed without it.
        $parts = array_filter($partValues, static fn (string $v): bool => !DecimalAmount::isAmount($v)) === [] ? DecimalAmount::sum($partValues) : null;
        // Paid in full is the amount to pay after charges and deductions
        // (DoZaplaty), not the gross total.
        if ($this->text('Platnosc/Zaplacono', $this->fa) === '1') {
            return [$base, '0.00'];
        }
        if ($mark === '2') {
            return [$parts ?? $base, '0.00'];
        }
        if ($this->text('Rozliczenie/DoRozliczenia', $this->fa) !== null) {
            return [null, '0.00'];
        }
        if ($mark === null && $partValues === []) {
            return [null, $base];
        }
        if ($mark !== '1' || $partValues === []) {
            return [$parts, null];
        }
        $negative = array_filter($partValues, static fn (string $v): bool => str_starts_with((string)DecimalAmount::normalize($v), '-'));
        if ($negative !== [] && $base !== null && !str_starts_with((string)DecimalAmount::normalize($base), '-')) {
            return [$parts, null];
        }
        if ($parts === null || $base === null || $this->all('Rozliczenie/Odliczenia', $this->fa) !== []) {
            return [$parts, null];
        }
        $rest = DecimalAmount::difference($base, $parts);
        if ($rest === null) {
            return [$parts, null];
        }
        return [$parts, str_starts_with($rest, '-') ? '0.00' : $rest];
    }
}
