<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Billuminate\Reader;

use OCA\Billuminate\Model\InvoiceModel;
use OCA\Billuminate\Model\Node;
use OCA\Billuminate\Service\Detector;

/**
 * Reads a Polish structured invoice of the national e-invoicing system KSeF
 * (logical structure FA(3), in force since 1 February 2026) into the
 * EN 16931 model, so that the page, the key facts, the field numbers and
 * printing work as for the other formats.
 *
 * FA(3) is not a syntax of EN 16931 and there is no official table between
 * the two. The assignment here follows the meaning of the fields as the
 * schema documents them (FA(3) 1-0E, crd.gov.pl/wzor/2025/06/25/13775) and
 * states only what the invoice states: the sums of the net amounts and of
 * the VAT amounts per rate are added up for the totals (the structure gives
 * them per rate only), and the rate of a VAT group is taken from the lines
 * when they name exactly one. Polish fields without an EN 16931 term go into
 * a group of national details ("NAT"), shown under their Polish element
 * names, as for FatturaPA.
 */
final class KsefReader {
    /** RodzajFaktury => UNTDID 1001 (BT-3). */
    private const DOCUMENT_TYPES = [
        'VAT' => '380', 'UPR' => '380', 'ROZ' => '380', 'ZAL' => '386',
        'KOR' => '384', 'KOR_ZAL' => '384', 'KOR_ROZ' => '384',
    ];

    /** FormaPlatnosci => UNTDID 4461 (BT-81); bon (3), kredyt (5) and mobilna (7) have no counterpart. */
    private const PAYMENT_MEANS = ['1' => '10', '2' => '48', '4' => '20', '6' => '30'];

    /**
     * The VAT groups of the invoice header: suffix of P_13_x / P_14_x =>
     * [VAT category (BT-118), rates of the lines that fall into the group].
     * Groups 1 to 4 are taxed at a rate the header does not repeat; group 11
     * (margin scheme) has no EN 16931 category and is named by its reason.
     */
    private const VAT_GROUPS = [
        '1' => ['S', ['23', '22']],
        '2' => ['S', ['8', '7']],
        '3' => ['S', ['5']],
        '4' => ['S', ['4', '3']],
        '5' => ['S', []],
        '6_1' => ['Z', []],
        '6_2' => ['K', []],
        '6_3' => ['G', []],
        '7' => ['E', []],
        '8' => ['O', []],
        '9' => ['AE', []],
        '10' => ['AE', []],
        '11' => [null, []],
    ];

    /** Rate of a line (P_12) => VAT category (BT-151) for the rates that are no number. */
    private const RATE_CATEGORIES = [
        '0 KR' => 'Z', '0 WDT' => 'K', '0 EX' => 'G', 'zw' => 'E', 'oo' => 'AE', 'np I' => 'O', 'np II' => 'O',
    ];

    /** Flags of Adnotacje that are shown when set (value 1), with what they mean. */
    private const FLAGS = [
        'P_16' => 'P_16 metoda kasowa',
        'P_17' => 'P_17 samofakturowanie',
        'P_18' => 'P_18 odwrotne obciążenie',
        'P_18A' => 'P_18A mechanizm podzielonej płatności',
        'P_23' => 'P_23 procedura uproszczona',
    ];

    /** Podmiot3/Rola => what the third party is, after the schema. */
    private const THIRD_PARTY_ROLES = [
        '1' => 'Faktor', '2' => 'Odbiorca', '3' => 'Podmiot pierwotny', '4' => 'Dodatkowy nabywca',
        '5' => 'Wystawca faktury', '6' => 'Dokonujący płatności', '7' => 'JST - wystawca', '8' => 'JST - odbiorca',
        '9' => 'Członek grupy VAT - wystawca', '10' => 'Członek grupy VAT - odbiorca', '11' => 'Pracownik',
    ];

    private \DOMXPath $xpath;

    public function read(\DOMDocument $doc, string $format = Detector::KSEF): InvoiceModel {
        $root = $doc->documentElement;
        $this->xpath = new \DOMXPath($doc);
        $this->xpath->registerNamespace('f', (string)$root?->namespaceURI);
        // P_17: the buyer issued the invoice (samofakturowanie).
        $selfBilled = $this->text('Adnotacje/P_17', $this->first('Fa', $root)) === '1';
        return new InvoiceModel(Detector::KSEF, new Node('invoice', 'invoice', null, [], $this->invoice($root, $selfBilled)), $selfBilled);
    }

    /** @return list<Node> */
    private function invoice(?\DOMElement $root, bool $selfBilled): array {
        $fa = $this->first('Fa', $root);
        $kind = $this->text('RodzajFaktury', $fa);
        $out = [];
        $this->leaf($out, 'BT-1', $this->text('P_2', $fa));
        $this->leaf($out, 'BT-2', $this->text('P_1', $fa));
        $type = $kind === null ? null : (self::DOCUMENT_TYPES[$kind] ?? '380');
        // A self-billed invoice is 389; corrections and advance invoices keep their code.
        $this->leaf($out, 'BT-3', $selfBilled && $type === '380' ? '389' : $type);
        $this->leaf($out, 'BT-5', $this->text('KodWaluty', $fa));
        // An invoice in a foreign currency states its VAT in zloty as well
        // (P_14_xW); that is the VAT accounting currency of EN 16931.
        if ($this->first('*[starts-with(local-name(), "P_14_") and substring(local-name(), string-length(local-name())) = "W"]', $fa) !== null) {
            $this->leaf($out, 'BT-6', 'PLN');
        }

        // Several due dates are kept together, as CII writes them (";").
        $dates = array_values(array_filter(array_map(
            fn (\DOMElement $term): ?string => $this->text('Termin', $term),
            $this->all('Platnosc/TerminPlatnosci', $fa),
        )));
        $this->leaf($out, 'BT-9', $dates === [] ? null : implode(';', $dates));
        $this->leaf($out, 'BT-12', $this->join(array_map(fn (\DOMElement $e): ?string => $this->text('NrUmowy', $e), $this->all('WarunkiTransakcji/Umowy', $fa)), ', '));
        $this->leaf($out, 'BT-13', $this->join(array_map(fn (\DOMElement $e): ?string => $this->text('NrZamowienia', $e), $this->all('WarunkiTransakcji/Zamowienia', $fa)), ', '));
        $this->leaf($out, 'BT-16', $this->join(array_map(static fn (\DOMElement $e): string => trim($e->textContent), $this->all('WZ', $fa)), ', '));
        $this->leaf($out, 'BT-20', $this->terms($fa));

        foreach ($this->all('DodatkowyOpis', $fa) as $extra) {
            $this->note($out, $this->join([$this->text('Klucz', $extra), $this->text('Wartosc', $extra)], ': '));
        }
        $this->note($out, $this->text('PrzyczynaKorekty', $fa));
        foreach ($this->all('Stopka/Informacje/StopkaFaktury', $root) as $footer) {
            $this->note($out, trim($footer->textContent));
        }
        $header = $this->first('Naglowek/KodFormularza', $root);
        $out[] = new Node('BG-2', 'PROCESS_CONTROL', null, [], [
            new Node('BT-24', 'Specification_identifier', trim(($header?->getAttribute('kodSystemowy') ?: 'FA (3)') . ' ' . ($header?->getAttribute('wersjaSchemy') ?? ''))),
        ]);
        foreach ($this->all('DaneFaKorygowanej', $fa) as $corrected) {
            $children = [];
            $this->leaf($children, 'BT-25', $this->text('NrFaKorygowanej', $corrected));
            $this->leaf($children, 'BT-26', $this->text('DataWystFaKorygowanej', $corrected));
            $this->group($out, 'BG-3', $children);
        }

        $this->group($out, 'BG-4', $this->party($this->first('Podmiot1', $root), 'seller', $root));
        $this->group($out, 'BG-7', $this->party($this->first('Podmiot2', $root), 'buyer', $root));
        $this->group($out, 'BG-10', $this->payee($root));
        $period = [];
        $this->leaf($period, 'BT-73', $this->text('OkresFa/P_6_Od', $fa));
        $this->leaf($period, 'BT-74', $this->text('OkresFa/P_6_Do', $fa));
        $this->group($out, 'BG-14', $period);
        $this->group($out, 'BG-13', $this->delivery($fa));
        foreach ($this->payments($fa) as $payment) {
            $this->group($out, 'BG-16', $payment);
        }
        $this->group($out, 'BG-22', $this->totals($fa));
        foreach (self::VAT_GROUPS as $suffix => [$category, $rates]) {
            $this->group($out, 'BG-23', $this->vat($fa, (string)$suffix, $category, $rates));
        }
        foreach ($this->all('FaWiersz', $fa) as $line) {
            $this->group($out, 'BG-25', $this->line($line));
        }
        $this->group($out, 'NAT', $this->national($root, $fa, $kind));
        return $out;
    }

    /** @return list<Node> seller (BG-4) or buyer (BG-7) */
    private function party(?\DOMElement $party, string $role, ?\DOMElement $root): array {
        if ($party === null) {
            return [];
        }
        $seller = $role === 'seller';
        $data = $this->first('DaneIdentyfikacyjne', $party);
        $out = [];
        $this->leaf($out, $seller ? 'BT-27' : 'BT-44', $this->text('Nazwa', $data));
        $eori = $this->text('NrEORI', $party);
        if ($eori !== null) {
            $out[] = new Node($seller ? 'BT-29' : 'BT-46', 'identifier', 'EORI:' . $eori);
        }
        $nip = $this->text('NIP', $data);
        if ($seller) {
            // REGON is the statistical register number, KRS the court register.
            $regon = $this->text('Stopka/Rejestry/REGON', $root);
            if ($regon !== null) {
                $out[] = new Node('BT-29', 'identifier', 'REGON:' . $regon);
            }
            $this->leaf($out, 'BT-30', $this->text('Stopka/Rejestry/KRS', $root) === null ? null : 'KRS ' . $this->text('Stopka/Rejestry/KRS', $root));
            // The NIP is the VAT number in Poland; with the prefix the invoice
            // names for intra-community trade it is the EU VAT identifier.
            $this->leaf($out, 'BT-31', $nip === null ? null : ($this->text('PrefiksPodatnika', $party) ?? '') . $nip);
        } else {
            $this->leaf($out, 'BT-46', $this->join([$this->text('KodKraju', $data), $this->text('NrID', $data)], ' '));
            $this->leaf($out, 'BT-48', $nip ?? $this->join([$this->text('KodUE', $data), $this->text('NrVatUE', $data)], ''));
        }
        $this->group($out, $seller ? 'BG-5' : 'BG-8', $this->address($this->first('Adres', $party), $seller ? 'seller' : 'buyer'));
        $contact = [];
        $this->leaf($contact, $seller ? 'BT-42' : 'BT-57', $this->text('DaneKontaktowe/Telefon', $party));
        $this->leaf($contact, $seller ? 'BT-43' : 'BT-58', $this->text('DaneKontaktowe/Email', $party));
        $this->group($out, $seller ? 'BG-6' : 'BG-9', $contact);
        return $out;
    }

    /** @return list<Node> */
    private function address(?\DOMElement $place, string $role): array {
        if ($place === null) {
            return [];
        }
        // AdresL2 usually holds postcode and town together; it is shown as
        // the second address line, the way the invoice writes it.
        $ids = [
            'seller' => ['BT-35', 'BT-36', 'BT-40'],
            'buyer' => ['BT-50', 'BT-51', 'BT-55'],
            'delivery' => ['BT-75', 'BT-76', 'BT-80'],
        ][$role];
        $out = [];
        $this->leaf($out, $ids[0], $this->text('AdresL1', $place));
        $this->leaf($out, $ids[1], $this->text('AdresL2', $place));
        $this->leaf($out, $ids[2], $this->text('KodKraju', $place));
        return $out;
    }

    /** A factor (Podmiot3 with Rola 1) is paid instead of the seller. */
    private function payee(?\DOMElement $root): array {
        foreach ($this->all('Podmiot3', $root) as $third) {
            if ($this->text('Rola', $third) !== '1') {
                continue;
            }
            $out = [];
            $this->leaf($out, 'BT-59', $this->text('DaneIdentyfikacyjne/Nazwa', $third));
            $this->leaf($out, 'BT-60', $this->text('DaneIdentyfikacyjne/NIP', $third));
            return $out;
        }
        return [];
    }

    /** @return list<Node> */
    private function delivery(?\DOMElement $fa): array {
        $out = [];
        $this->leaf($out, 'BT-72', $this->text('P_6', $fa));
        $this->group($out, 'BG-15', $this->address($this->first('WarunkiTransakcji/Transport/WysylkaDo', $fa), 'delivery'));
        return $out;
    }

    /**
     * One payment instruction for the means of payment with the accounts to
     * pay to: the factor's accounts first, they are the ones to use when the
     * invoice names a factor.
     *
     * @return list<list<Node>>
     */
    private function payments(?\DOMElement $fa): array {
        $pay = $this->first('Platnosc', $fa);
        if ($pay === null) {
            return [];
        }
        $out = [];
        $means = $this->text('FormaPlatnosci', $pay);
        $this->leaf($out, 'BT-81', $means === null ? null : (self::PAYMENT_MEANS[$means] ?? $means));
        $this->leaf($out, 'BT-82', $this->text('OpisPlatnosci', $pay));
        foreach ([...$this->all('RachunekBankowyFaktora', $pay), ...$this->all('RachunekBankowy', $pay)] as $account) {
            $children = [];
            $this->leaf($children, 'BT-84', $this->text('NrRB', $account));
            $this->leaf($children, 'BT-86', $this->text('SWIFT', $account));
            $this->group($out, 'BG-17', $children);
        }
        return $out === [] ? [] : [$out];
    }

    /** Payment terms (BT-20): the terms described in words and the discount. */
    private function terms(?\DOMElement $fa): ?string {
        $parts = [];
        foreach ($this->all('Platnosc/TerminPlatnosci/TerminOpis', $fa) as $described) {
            $parts[] = $this->join([$this->text('Ilosc', $described), $this->text('Jednostka', $described), $this->text('ZdarzeniePoczatkowe', $described)], ' ');
        }
        $discount = $this->first('Platnosc/Skonto', $fa);
        if ($discount !== null) {
            $parts[] = $this->join(['Skonto:', $this->text('WarunkiSkonta', $discount), $this->text('WysokoscSkonta', $discount)], ' ');
        }
        return $this->join($parts, '; ');
    }

    /** @return list<Node> */
    private function totals(?\DOMElement $fa): array {
        $net = [];
        $vat = [];
        $vatPln = [];
        foreach (array_keys(self::VAT_GROUPS) as $suffix) {
            $net[] = (string)$this->text('P_13_' . $suffix, $fa);
            $vat[] = (string)$this->text('P_14_' . $suffix, $fa);
            $vatPln[] = (string)$this->text('P_14_' . $suffix . 'W', $fa);
        }
        $total = $this->text('P_15', $fa);
        [$paid, $due] = $this->paidAndDue($fa, $total);
        $out = [];
        $this->leaf($out, 'BT-109', FatturaPaReader::sum($net));
        $this->leaf($out, 'BT-110', FatturaPaReader::sum($vat));
        $this->leaf($out, 'BT-111', FatturaPaReader::sum($vatPln));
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
     *
     * @return array{0: ?string, 1: ?string} paid, due
     */
    private function paidAndDue(?\DOMElement $fa, ?string $total): array {
        $base = $this->text('Rozliczenie/DoZaplaty', $fa) ?? $total;
        $mark = $this->text('Platnosc/ZnacznikZaplatyCzesciowej', $fa);
        $parts = FatturaPaReader::sum(array_map(fn (\DOMElement $part): string => (string)$this->text('KwotaZaplatyCzesciowej', $part), $this->all('Platnosc/ZaplataCzesciowa', $fa)));
        if ($this->text('Platnosc/Zaplacono', $fa) === '1') {
            return [$total, '0.00'];
        }
        if ($mark === '2') {
            return [$parts ?? $total, '0.00'];
        }
        if ($this->text('Rozliczenie/DoRozliczenia', $fa) !== null) {
            return [null, '0.00'];
        }
        if ($mark !== '1') {
            return [null, $base];
        }
        if ($parts === null || $base === null || $this->all('Rozliczenie/Odliczenia', $fa) !== []) {
            return [$parts, null];
        }
        $rest = FatturaPaReader::sum([$base, str_starts_with($parts, '-') ? substr($parts, 1) : '-' . $parts]);
        return [$parts, $rest === null || str_starts_with($rest, '-') ? '0.00' : $rest];
    }

    /**
     * One VAT group of the header, when the invoice fills it in.
     *
     * @param list<string> $rates rates of the lines that belong to the group
     * @return list<Node>
     */
    private function vat(?\DOMElement $fa, string $suffix, ?string $category, array $rates): array {
        $base = $this->text('P_13_' . $suffix, $fa);
        if ($base === null) {
            return [];
        }
        $out = [];
        $this->leaf($out, 'BT-116', $base);
        $this->leaf($out, 'BT-117', $this->text('P_14_' . $suffix, $fa) ?? ($category === 'S' ? null : '0'));
        $this->leaf($out, 'BT-118', $category);
        $this->leaf($out, 'BT-119', $this->groupRate($fa, $rates) ?? ($category !== null && $category !== 'S' ? '0' : null));
        $this->leaf($out, 'BT-120', match ($suffix) {
            '7' => $this->join(['zw', $this->text('Adnotacje/Zwolnienie/P_19A', $fa), $this->text('Adnotacje/Zwolnienie/P_19B', $fa), $this->text('Adnotacje/Zwolnienie/P_19C', $fa)], ' '),
            '8' => 'np I',
            '9' => 'np II',
            '10' => 'oo',
            '11' => 'P_13_11 procedura marży',
            default => null,
        });
        return $out;
    }

    /**
     * The rate of a header group, when the lines name exactly one of the
     * group's rates.
     *
     * @param list<string> $rates
     */
    private function groupRate(?\DOMElement $fa, array $rates): ?string {
        if ($rates === []) {
            return null;
        }
        $found = [];
        foreach ($this->all('FaWiersz/P_12', $fa) as $rate) {
            $value = trim($rate->textContent);
            if (in_array($value, $rates, true)) {
                $found[$value] = true;
            }
        }
        return count($found) === 1 ? (string)array_key_first($found) : null;
    }

    /** @return list<Node> one invoice line (FaWiersz) */
    private function line(\DOMElement $line): array {
        $out = [];
        $this->leaf($out, 'BT-126', $this->text('NrWierszaFa', $line));
        $this->leaf($out, 'BT-129', $this->text('P_8B', $line));
        $this->leaf($out, 'BT-130', $this->text('P_8A', $line));
        $this->leaf($out, 'BT-131', $this->text('P_11', $line));
        $discount = [];
        $this->leaf($discount, 'BT-136', $this->text('P_10', $line));
        $this->group($out, 'BG-27', $discount);
        $price = [];
        $this->leaf($price, 'BT-146', $this->text('P_9A', $line));
        $this->group($out, 'BG-29', $price);

        $rate = $this->text('P_12', $line);
        $vat = [];
        if ($rate !== null) {
            $numeric = is_numeric($rate);
            $this->leaf($vat, 'BT-151', $numeric ? ((float)$rate > 0 ? 'S' : 'Z') : (self::RATE_CATEGORIES[$rate] ?? null));
            $this->leaf($vat, 'BT-152', $numeric ? $rate : (str_starts_with($rate, '0 ') ? '0' : null));
        }
        $this->group($out, 'BG-30', $vat);

        $item = [];
        $this->leaf($item, 'BT-153', $this->text('P_7', $line));
        $this->leaf($item, 'BT-155', $this->text('Indeks', $line));
        $gtin = $this->text('GTIN', $line);
        if ($gtin !== null) {
            $item[] = new Node('BT-157', 'Item_standard_identifier', $gtin, ['scheme_identifier' => '0160']);
        }
        foreach (['PKWiU', 'CN', 'PKOB'] as $list) {
            $code = $this->text($list, $line);
            if ($code !== null) {
                $item[] = new Node('BT-158', 'Item_classification_identifier', $code, ['scheme_identifier' => $list]);
            }
        }
        $attributes = [];
        if ($rate !== null && !is_numeric($rate)) {
            $attributes[] = ['P_12', $rate];
        }
        foreach (['P_6A', 'P_9B', 'P_11A', 'P_11Vat', 'KursWaluty', 'GTU', 'Procedura', 'P_12_XII', 'UU_ID'] as $field) {
            $value = $this->text($field, $line);
            if ($value !== null) {
                $attributes[] = [$field, $value];
            }
        }
        if ($this->text('StanPrzed', $line) === '1') {
            $attributes[] = ['StanPrzed', 'stan przed korektą'];
        }
        foreach ($attributes as [$name, $value]) {
            $item[] = new Node('BG-32', 'ITEM_ATTRIBUTES', null, [], [
                new Node('BT-160', 'Item_attribute_name', $name),
                new Node('BT-161', 'Item_attribute_value', $value),
            ]);
        }
        $this->group($out, 'BG-31', $item);
        return $out;
    }

    /**
     * The Polish fields without an EN 16931 term, under their element name.
     *
     * @return list<Node>
     */
    private function national(?\DOMElement $root, ?\DOMElement $fa, ?string $kind): array {
        $rows = [
            ['RodzajFaktury', $kind],
            ['P_1M miejsce wystawienia', $this->text('P_1M', $fa)],
            ['TypKorekty', $this->text('TypKorekty', $fa)],
            ['NrKSeFFaKorygowanej', $this->text('DaneFaKorygowanej/NrKSeFFaKorygowanej', $fa)],
            ['P_15ZK', $this->text('P_15ZK', $fa)],
            ['KursWalutyZ', $this->text('KursWalutyZ', $fa)],
        ];
        foreach (self::FLAGS as $field => $label) {
            if ($this->text('Adnotacje/' . $field, $fa) === '1') {
                $rows[] = [$label, 'tak'];
            }
        }
        if ($this->text('Adnotacje/Zwolnienie/P_19', $fa) === '1') {
            $rows[] = ['P_19 zwolnienie', $this->join([$this->text('Adnotacje/Zwolnienie/P_19A', $fa), $this->text('Adnotacje/Zwolnienie/P_19B', $fa), $this->text('Adnotacje/Zwolnienie/P_19C', $fa)], ' ') ?? 'tak'];
        }
        if ($this->text('Adnotacje/PMarzy/P_PMarzy', $fa) === '1') {
            $rows[] = ['P_PMarzy procedura marży', 'tak'];
        }
        if ($this->text('Platnosc/Zaplacono', $fa) === '1') {
            $rows[] = ['Zapłacono', $this->text('Platnosc/DataZaplaty', $fa) ?? 'tak'];
        }
        foreach ($this->all('Platnosc/ZaplataCzesciowa', $fa) as $part) {
            $rows[] = ['ZaplataCzesciowa', $this->join([$this->text('DataZaplatyCzesciowej', $part), $this->text('KwotaZaplatyCzesciowej', $part)], ' ')];
        }
        foreach ($this->all('Rozliczenie/Obciazenia', $fa) as $charge) {
            $rows[] = ['Obciążenia', $this->join([$this->text('Powod', $charge), $this->text('Kwota', $charge)], ' ')];
        }
        foreach ($this->all('Rozliczenie/Odliczenia', $fa) as $deduction) {
            $rows[] = ['Odliczenia', $this->join([$this->text('Powod', $deduction), $this->text('Kwota', $deduction)], ' ')];
        }
        $rows[] = ['DoRozliczenia', $this->text('Rozliczenie/DoRozliczenia', $fa)];
        foreach ($this->all('Podmiot3', $root) as $third) {
            $role = $this->text('Rola', $third);
            // Row names are fixed text; a free role description from the file goes into the value.
            $rows[] = ['Podmiot3 ' . (self::THIRD_PARTY_ROLES[$role] ?? 'RolaInna'), $this->join([
                isset(self::THIRD_PARTY_ROLES[$role]) ? null : $this->text('OpisRoli', $third),
                $this->text('DaneIdentyfikacyjne/Nazwa', $third),
                $this->text('DaneIdentyfikacyjne/NIP', $third) === null ? null : 'NIP ' . $this->text('DaneIdentyfikacyjne/NIP', $third),
                $this->text('Udzial', $third) === null ? null : $this->text('Udzial', $third) . ' %',
            ], ', ')];
        }
        foreach ([...$this->all('Platnosc/RachunekBankowyFaktora', $fa), ...$this->all('Platnosc/RachunekBankowy', $fa)] as $account) {
            $rows[] = ['NazwaBanku', $this->join([$this->text('NazwaBanku', $account), $this->text('NrRB', $account)], ', ')];
        }
        $rows[] = ['NrKlienta', $this->text('Podmiot2/NrKlienta', $root)];
        $rows[] = ['BDO', $this->text('Stopka/Rejestry/BDO', $root)];
        $out = [];
        foreach ($rows as [$name, $value]) {
            if ($value !== null && $value !== '') {
                $out[] = new Node('NAT-ROW', $name, $value);
            }
        }
        return $out;
    }

    /** @param list<Node> $out */
    private function note(array &$out, ?string $text): void {
        if ($text !== null && $text !== '') {
            $out[] = new Node('BG-1', 'INVOICE_NOTE', null, [], [new Node('BT-22', 'Invoice_note', $text)]);
        }
    }

    // ------------------------------------------------------------------ helpers

    /**
     * A path of element names in the invoice's namespace: "Fa/P_1" becomes
     * "f:Fa/f:P_1". The structure puts every element in one namespace.
     */
    private function path(string $path): string {
        return implode('/', array_map(
            static fn (string $step): string => ($step === '' || $step === '.' || $step === '..' || str_contains($step, ':')) ? $step : 'f:' . $step,
            explode('/', $path),
        ));
    }

    private function first(string $path, ?\DOMNode $context): ?\DOMElement {
        if ($context === null) {
            return null;
        }
        $node = $this->xpath->query($this->path($path), $context)?->item(0);
        return $node instanceof \DOMElement ? $node : null;
    }

    /** @return list<\DOMElement> */
    private function all(string $path, ?\DOMNode $context): array {
        if ($context === null) {
            return [];
        }
        $result = [];
        foreach ($this->xpath->query($this->path($path), $context) ?: [] as $node) {
            if ($node instanceof \DOMElement) {
                $result[] = $node;
            }
        }
        return $result;
    }

    private function text(string $path, ?\DOMNode $context): ?string {
        $value = $this->first($path, $context)?->textContent;
        $value = $value === null ? null : trim($value);
        return $value === '' ? null : $value;
    }

    /** @param list<?string> $parts */
    private function join(array $parts, string $glue): ?string {
        $parts = array_values(array_filter($parts, static fn (?string $p): bool => $p !== null && $p !== ''));
        return $parts === [] ? null : implode($glue, $parts);
    }

    /** @param list<Node> $out */
    private function leaf(array &$out, string $id, ?string $value): void {
        if ($value !== null && $value !== '') {
            $out[] = new Node($id, $id, $value);
        }
    }

    /**
     * @param list<Node> $out
     * @param list<Node> $children
     */
    private function group(array &$out, string $id, array $children): void {
        if ($children !== []) {
            $out[] = new Node($id, $id, null, [], $children);
        }
    }
}
