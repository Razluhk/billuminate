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
 * Reads an Austrian ebInterface 6.1 invoice (the XML standard of AUSTRIAPRO,
 * accepted by e-rechnung.gv.at for invoices to the federal government) into
 * the EN 16931 model, so that the page, the key facts, the GiroCode, the
 * field numbers and printing work as for the other formats.
 *
 * ebInterface 6.1 has no official binding to EN 16931 (version 7.0 is to
 * bring one). The assignment here follows the meaning of the elements as the
 * schema and its documentation describe them and states only what the
 * invoice states, apart from the totals without VAT and of VAT, which are
 * added up from the VAT items. Fields without an EN 16931 term go into a
 * group of national details ("NAT"), shown under their ebInterface names.
 */
final class EbInterfaceReader {
    /** DocumentType => UNTDID 1001 (BT-3). */
    private const DOCUMENT_TYPES = [
        'Invoice' => '380', 'FinalSettlement' => '380', 'InvoiceForPartialDelivery' => '326',
        'InvoiceForAdvancePayment' => '386', 'CreditMemo' => '381', 'SubsequentCredit' => '381',
        'SubsequentDebit' => '383', 'SelfBilling' => '389',
    ];

    /** TaxCategoryCode (UNCL 5305) => VAT category of EN 16931; AA (lower rate) is a standard rate there. */
    private const CATEGORIES = ['AA' => 'S', 'S' => 'S', 'Z' => 'Z', 'E' => 'E', 'AE' => 'AE', 'K' => 'K', 'G' => 'G', 'O' => 'O', 'L' => 'L', 'M' => 'M'];

    private \DOMXPath $xpath;

    public function read(\DOMDocument $doc, string $format = Detector::EBINTERFACE): InvoiceModel {
        $root = $doc->documentElement;
        $this->xpath = new \DOMXPath($doc);
        $this->xpath->registerNamespace('e', (string)$root?->namespaceURI);
        return new InvoiceModel(Detector::EBINTERFACE, new Node('invoice', 'invoice', null, [], $this->invoice($root)));
    }

    /** @return list<Node> */
    private function invoice(?\DOMElement $root): array {
        $type = $root?->getAttribute('DocumentType') ?: null;
        $out = [];
        $this->leaf($out, 'BT-1', $this->text('InvoiceNumber', $root));
        $this->leaf($out, 'BT-2', $this->text('InvoiceDate', $root));
        $this->leaf($out, 'BT-3', $type === null ? null : (self::DOCUMENT_TYPES[$type] ?? '380'));
        $this->leaf($out, 'BT-5', $root?->getAttribute('InvoiceCurrency') ?: null);
        $this->leaf($out, 'BT-9', $this->text('PaymentConditions/DueDate', $root));
        $this->leaf($out, 'BT-13', $this->text('InvoiceRecipient/OrderReference/OrderID', $root));
        $this->leaf($out, 'BT-14', $this->text('Biller/OrderReference/OrderID', $root));
        $this->leaf($out, 'BT-16', $this->text('Delivery/DeliveryID', $root));
        $this->leaf($out, 'BT-19', $this->text('InvoiceRecipient/AccountingArea', $root));
        $this->leaf($out, 'BT-20', $this->terms($root));

        $this->note($out, $root?->getAttribute('DocumentTitle') ?: null);
        foreach (['Details/HeaderDescription', 'Comment', 'Details/FooterDescription'] as $path) {
            foreach ($this->all($path, $root) as $note) {
                $this->note($out, trim($note->textContent));
            }
        }
        foreach ($this->all('AdditionalInformation', $root) as $info) {
            $this->note($out, $this->join([$info->getAttribute('Key') ?: null, trim($info->textContent)], ': '));
        }
        $out[] = new Node('BG-2', 'PROCESS_CONTROL', null, [], [
            new Node('BT-24', 'Specification_identifier', 'ebInterface 6.1'),
        ]);
        foreach ([...$this->all('CancelledOriginalDocument', $root), ...$this->all('RelatedDocument', $root)] as $related) {
            $children = [];
            $this->leaf($children, 'BT-25', $this->text('InvoiceNumber', $related));
            $this->leaf($children, 'BT-26', $this->text('InvoiceDate', $related));
            $this->group($out, 'BG-3', $children);
        }

        $this->group($out, 'BG-4', $this->party($this->first('Biller', $root), 'seller'));
        $this->group($out, 'BG-7', $this->party($this->first('InvoiceRecipient', $root), 'buyer'));
        $period = [];
        $this->leaf($period, 'BT-73', $this->text('Delivery/Period/FromDate', $root));
        $this->leaf($period, 'BT-74', $this->text('Delivery/Period/ToDate', $root));
        $this->group($out, 'BG-14', $period);
        $this->group($out, 'BG-13', $this->delivery($this->first('Delivery', $root)));
        $this->group($out, 'BG-16', $this->payment($this->first('PaymentMethod', $root)));
        foreach (['Reduction' => 'BG-20', 'Surcharge' => 'BG-21', 'OtherVATableTax' => 'BG-21'] as $element => $id) {
            foreach ($this->all('ReductionAndSurchargeDetails/' . $element, $root) as $adjustment) {
                $this->group($out, $id, $this->adjustment($adjustment, $id === 'BG-20'));
            }
        }
        $this->group($out, 'BG-22', $this->totals($root));
        foreach ($this->all('Tax/TaxItem', $root) as $item) {
            $this->group($out, 'BG-23', $this->vat($item));
        }
        $position = 0;
        foreach ($this->all('Details/ItemList/ListLineItem', $root) as $line) {
            $position++;
            $this->group($out, 'BG-25', $this->line($line, $position));
        }
        $this->group($out, 'NAT', $this->national($root, $type));
        return $out;
    }

    /** @return list<Node> seller (BG-4) or buyer (BG-7) */
    private function party(?\DOMElement $party, string $role): array {
        if ($party === null) {
            return [];
        }
        $seller = $role === 'seller';
        $address = $this->first('Address', $party);
        $out = [];
        $this->leaf($out, $seller ? 'BT-27' : 'BT-44', $this->text('Name', $address));
        // The number the other side knows this party by.
        $known = $this->text($seller ? 'InvoiceRecipientsBillerID' : 'BillersInvoiceRecipientID', $party);
        if ($known !== null) {
            $out[] = new Node($seller ? 'BT-29' : 'BT-46', 'identifier', $known);
        }
        foreach ($this->all('Address/AddressIdentifier', $party) as $id) {
            $kind = $id->getAttribute('AddressIdentifierType');
            $scheme = ['GLN' => '0088', 'DUNS' => '0060'][$kind] ?? null;
            $out[] = new Node($seller ? 'BT-29' : 'BT-46', 'identifier', trim($id->textContent), $scheme === null ? [] : ['scheme_identifier' => $scheme]);
        }
        foreach ($this->all('FurtherIdentification', $party) as $id) {
            $kind = $id->getAttribute('IdentificationType');
            // The company register number (Firmenbuchnummer) is the legal registration.
            if ($seller && $kind === 'FN') {
                $this->leaf($out, 'BT-30', 'FN ' . trim($id->textContent));
                continue;
            }
            $out[] = new Node($seller ? 'BT-29' : 'BT-46', 'identifier', $this->join([$kind ?: null, trim($id->textContent)], ' '));
        }
        $vat = $this->text('VATIdentificationNumber', $party);
        // "00000000" is the placeholder for a party without a VAT number.
        $this->leaf($out, $seller ? 'BT-31' : 'BT-48', $vat === null || trim($vat, '0') === '' ? null : $vat);
        $this->group($out, $seller ? 'BG-5' : 'BG-8', $this->address($address, $seller ? 'seller' : 'buyer'));
        $contact = [];
        $this->leaf($contact, $seller ? 'BT-41' : 'BT-56', $this->join([$this->text('Contact/Salutation', $party), $this->text('Contact/Name', $party)], ' '));
        $this->leaf($contact, $seller ? 'BT-42' : 'BT-57', $this->text('Contact/Phone', $party) ?? $this->text('Address/Phone', $party));
        $this->leaf($contact, $seller ? 'BT-43' : 'BT-58', $this->text('Contact/Email', $party) ?? $this->text('Address/Email', $party));
        $this->group($out, $seller ? 'BG-6' : 'BG-9', $contact);
        return $out;
    }

    /** @return list<Node> */
    private function address(?\DOMElement $place, string $role): array {
        if ($place === null) {
            return [];
        }
        $ids = [
            'seller' => ['BT-35', 'BT-36', 'BT-37', 'BT-38', 'BT-40'],
            'buyer' => ['BT-50', 'BT-51', 'BT-52', 'BT-53', 'BT-55'],
            'delivery' => ['BT-75', 'BT-76', 'BT-77', 'BT-78', 'BT-80'],
        ][$role];
        $out = [];
        $this->leaf($out, $ids[0], $this->text('Street', $place));
        $this->leaf($out, $ids[1], $this->join([$this->text('POBox', $place) === null ? null : 'Postfach ' . $this->text('POBox', $place), $this->text('AdditionalInformation', $place)], ', '));
        $this->leaf($out, $ids[2], $this->text('Town', $place));
        $this->leaf($out, $ids[3], $this->text('ZIP', $place));
        $country = $this->first('Country', $place);
        $this->leaf($out, $ids[4], $country === null ? null : ($country->getAttribute('CountryCode') ?: trim($country->textContent)));
        return $out;
    }

    /** @return list<Node> */
    private function delivery(?\DOMElement $delivery): array {
        if ($delivery === null) {
            return [];
        }
        $out = [];
        $this->leaf($out, 'BT-70', $this->text('Address/Name', $delivery));
        foreach ($this->all('Address/AddressIdentifier', $delivery) as $id) {
            $scheme = ['GLN' => '0088', 'DUNS' => '0060'][$id->getAttribute('AddressIdentifierType')] ?? null;
            $out[] = new Node('BT-71', 'identifier', trim($id->textContent), $scheme === null ? [] : ['scheme_identifier' => $scheme]);
        }
        $this->leaf($out, 'BT-72', $this->text('Date', $delivery));
        $this->group($out, 'BG-15', $this->address($this->first('Address', $delivery), 'delivery'));
        return $out;
    }

    /** @return list<Node> */
    private function payment(?\DOMElement $method): array {
        if ($method === null) {
            return [];
        }
        $out = [];
        $transfer = $this->first('UniversalBankTransaction', $method);
        $code = match (true) {
            $transfer !== null => '58',
            $this->first('SEPADirectDebit', $method) !== null => '59',
            $this->first('PaymentCard', $method) !== null => '48',
            default => null,
        };
        $this->leaf($out, 'BT-81', $code);
        $this->leaf($out, 'BT-82', $this->text('Comment', $method));
        $this->leaf($out, 'BT-83', $this->text('PaymentReference', $transfer));
        foreach ($this->all('BeneficiaryAccount', $transfer) as $account) {
            $children = [];
            $this->leaf($children, 'BT-84', $this->text('IBAN', $account) ?? $this->text('BankAccountNr', $account));
            $this->leaf($children, 'BT-85', $this->text('BankAccountOwner', $account));
            $this->leaf($children, 'BT-86', $this->text('BIC', $account));
            $this->group($out, 'BG-17', $children);
        }
        $debit = $this->first('SEPADirectDebit', $method);
        $mandate = [];
        $this->leaf($mandate, 'BT-89', $this->text('MandateReference', $debit));
        $this->leaf($mandate, 'BT-90', $this->text('CreditorID', $debit));
        $this->leaf($mandate, 'BT-91', $this->text('IBAN', $debit));
        $this->group($out, 'BG-19', $mandate);
        return $out;
    }

    /** Payment terms (BT-20): the discounts and the comment. */
    private function terms(?\DOMElement $root): ?string {
        $parts = [];
        foreach ($this->all('PaymentConditions/Discount', $root) as $discount) {
            $parts[] = $this->join(['Skonto', $this->text('Percentage', $discount) === null ? null : $this->text('Percentage', $discount) . ' %',
                $this->text('Amount', $discount), $this->text('PaymentDate', $discount) === null ? null : 'bis ' . $this->text('PaymentDate', $discount)], ' ');
        }
        $parts[] = $this->text('PaymentConditions/Comment', $root);
        return $this->join($parts, '; ');
    }

    /** @return list<Node> a document level allowance (BG-20) or charge (BG-21) */
    private function adjustment(\DOMElement $adjustment, bool $allowance): array {
        $ids = $allowance ? ['BT-92', 'BT-93', 'BT-94', 'BT-95', 'BT-96', 'BT-97'] : ['BT-99', 'BT-100', 'BT-101', 'BT-102', 'BT-103', 'BT-104'];
        $out = [];
        $this->leaf($out, $ids[0], $this->text('Amount', $adjustment) ?? $this->text('TaxAmount', $adjustment));
        $this->leaf($out, $ids[1], $this->text('BaseAmount', $adjustment) ?? $this->text('TaxableAmount', $adjustment));
        $this->leaf($out, $ids[2], $this->text('Percentage', $adjustment));
        $rate = $this->first('TaxItem/TaxPercent', $adjustment) ?? $this->first('TaxPercent', $adjustment);
        $this->leaf($out, $ids[3], $rate === null ? null : (self::CATEGORIES[$rate->getAttribute('TaxCategoryCode')] ?? null));
        $this->leaf($out, $ids[4], $rate === null ? null : trim($rate->textContent));
        $this->leaf($out, $ids[5], $this->join([$this->text('TaxID', $adjustment), $this->text('Comment', $adjustment)], ' '));
        return $out;
    }

    /** @return list<Node> */
    private function totals(?\DOMElement $root): array {
        $net = [];
        $vat = [];
        foreach ($this->all('Tax/TaxItem', $root) as $item) {
            $net[] = (string)$this->text('TaxableAmount', $item);
            $vat[] = (string)$this->text('TaxAmount', $item);
        }
        $out = [];
        $this->leaf($out, 'BT-109', FatturaPaReader::sum($net));
        $this->leaf($out, 'BT-110', FatturaPaReader::sum($vat));
        $this->leaf($out, 'BT-112', $this->text('TotalGrossAmount', $root));
        $this->leaf($out, 'BT-113', $this->text('PrepaidAmount', $root));
        $this->leaf($out, 'BT-114', $this->text('RoundingAmount', $root));
        $this->leaf($out, 'BT-115', $this->text('PayableAmount', $root));
        return $out;
    }

    /** @return list<Node> one VAT item */
    private function vat(\DOMElement $item): array {
        $rate = $this->first('TaxPercent', $item);
        $out = [];
        $this->leaf($out, 'BT-116', $this->text('TaxableAmount', $item));
        $this->leaf($out, 'BT-117', $this->text('TaxAmount', $item) ?? '0');
        $this->leaf($out, 'BT-118', $rate === null ? null : (self::CATEGORIES[$rate->getAttribute('TaxCategoryCode')] ?? null));
        $this->leaf($out, 'BT-119', $rate === null ? null : trim($rate->textContent));
        $this->leaf($out, 'BT-120', $this->text('Comment', $item));
        return $out;
    }

    /** @return list<Node> one invoice line (ListLineItem) */
    private function line(\DOMElement $line, int $position): array {
        $out = [];
        $this->leaf($out, 'BT-126', $this->text('PositionNumber', $line) ?? (string)$position);
        $quantity = $this->first('Quantity', $line);
        $this->leaf($out, 'BT-129', $quantity === null ? null : trim($quantity->textContent));
        $this->leaf($out, 'BT-130', $quantity?->getAttribute('Unit') ?: null);
        $this->leaf($out, 'BT-131', $this->text('LineItemAmount', $line));
        $this->leaf($out, 'BT-132', $this->text('InvoiceRecipientsOrderReference/OrderPositionNumber', $line));
        foreach (['ReductionListLineItem' => true, 'SurchargeListLineItem' => false] as $element => $allowance) {
            foreach ($this->all('ReductionAndSurchargeListLineItemDetails/' . $element, $line) as $adjustment) {
                $children = [];
                $this->leaf($children, $allowance ? 'BT-136' : 'BT-141', $this->text('Amount', $adjustment));
                $this->leaf($children, $allowance ? 'BT-137' : 'BT-142', $this->text('BaseAmount', $adjustment));
                $this->leaf($children, $allowance ? 'BT-138' : 'BT-143', $this->text('Percentage', $adjustment));
                $this->leaf($children, $allowance ? 'BT-139' : 'BT-144', $this->text('Comment', $adjustment));
                $this->group($out, $allowance ? 'BG-27' : 'BG-28', $children);
            }
        }
        $price = [];
        $unitPrice = $this->first('UnitPrice', $line);
        $this->leaf($price, 'BT-146', $unitPrice === null ? null : trim($unitPrice->textContent));
        $this->leaf($price, 'BT-149', $unitPrice?->getAttribute('BaseQuantity') ?: null);
        $this->group($out, 'BG-29', $price);
        $rate = $this->first('TaxItem/TaxPercent', $line);
        $vat = [];
        $this->leaf($vat, 'BT-151', $rate === null ? null : (self::CATEGORIES[$rate->getAttribute('TaxCategoryCode')] ?? null));
        $this->leaf($vat, 'BT-152', $rate === null ? null : trim($rate->textContent));
        $this->group($out, 'BG-30', $vat);

        $item = [];
        $this->leaf($item, 'BT-153', $this->join(array_map(static fn (\DOMElement $d): string => trim($d->textContent), $this->all('Description', $line)), ' '));
        foreach ($this->all('ArticleNumber', $line) as $number) {
            $value = trim($number->textContent);
            match ($number->getAttribute('ArticleNumberType')) {
                'BillersArticleNumber' => $item[] = new Node('BT-155', 'Item_Sellers_identifier', $value),
                'InvoiceRecipientsArticleNumber' => $item[] = new Node('BT-156', 'Item_Buyers_identifier', $value),
                'GTIN' => $item[] = new Node('BT-157', 'Item_standard_identifier', $value, ['scheme_identifier' => '0160']),
                default => $item[] = new Node('BT-158', 'Item_classification_identifier', $value, ['scheme_identifier' => $number->getAttribute('ArticleNumberType') ?: 'PZN']),
            };
        }
        foreach ($this->all('AdditionalInformation', $line) as $info) {
            $item[] = new Node('BG-32', 'ITEM_ATTRIBUTES', null, [], [
                new Node('BT-160', 'Item_attribute_name', $info->getAttribute('Key') ?: 'AdditionalInformation'),
                new Node('BT-161', 'Item_attribute_value', trim($info->textContent)),
            ]);
        }
        $this->group($out, 'BG-31', $item);
        return $out;
    }

    /**
     * The ebInterface fields without an EN 16931 term, under their element name.
     *
     * @return list<Node>
     */
    private function national(?\DOMElement $root, ?string $type): array {
        $rows = [
            ['DocumentType', $type],
            ['Language', $root?->getAttribute('Language') ?: null],
            ['SubOrganizationID', $this->text('InvoiceRecipient/SubOrganizationID', $root)],
            ['OrderingParty', $this->join([$this->text('OrderingParty/Address/Name', $root), $this->text('OrderingParty/VATIdentificationNumber', $root)], ', ')],
            ['MinimumPayment', $this->text('PaymentConditions/MinimumPayment', $root)],
        ];
        foreach ($this->all('Tax/OtherTax', $root) as $tax) {
            $rows[] = ['OtherTax', $this->join([$this->text('Comment', $tax), $this->text('TaxAmount', $tax)], ' ')];
        }
        foreach ($this->all('Details/BelowTheLineItem', $root) as $item) {
            $rows[] = ['BelowTheLineItem', $this->join([$this->text('Description', $item), $this->text('LineItemAmount', $item)], ' ')];
        }
        $exchange = $this->first('CurrencyExchangeInformation', $root);
        if ($exchange !== null) {
            $rows[] = ['CurrencyExchangeInformation', $this->join([$this->text('Currency', $exchange), $this->text('ExchangeRate', $exchange), $this->text('ExchangeRateDate', $exchange)], ' ')];
        }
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

    /** A path of element names in the invoice's namespace: "Biller/Address" becomes "e:Biller/e:Address". */
    private function path(string $path): string {
        return implode('/', array_map(
            static fn (string $step): string => ($step === '' || $step === '.' || $step === '..' || str_contains($step, ':')) ? $step : 'e:' . $step,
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
