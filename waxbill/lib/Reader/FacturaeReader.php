<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Waxbill\Reader;

use OCA\Waxbill\Model\InvoiceModel;
use OCA\Waxbill\Model\Node;
use OCA\Waxbill\Service\Detector;
use OCA\Waxbill\Service\ReaderException;

/**
 * Reads a Spanish Facturae 3.2.2 file (the format of FACe for invoices to the
 * public sector, also used between businesses) into the EN 16931 model, one
 * model per invoice of the file.
 *
 * Facturae is not a syntax of EN 16931 and there is no official table
 * between the two. The assignment here follows the meaning of the elements
 * as the schema describes them and states only what the invoice states.
 * Spanish fields without an EN 16931 term (withholdings, equivalence
 * surcharge, administrative centres, place of issue) go into a group of
 * national details ("NAT"), shown under their Facturae names.
 */
final class FacturaeReader {
    use XmlHelpers;

    /** XPath prefix of the invoice's elements (see XmlHelpers). */
    private const PREFIX = '';

    /** Invoices per file, as for FatturaPA: the count bounds what one file makes the page write. */
    public const MAX_INVOICES = 50;

    /** PaymentMeans => UNTDID 4461 (BT-81) where there is a clear counterpart. */
    private const PAYMENT_MEANS = ['01' => '10', '02' => '49', '04' => '30', '11' => '20', '14' => '97', '16' => '20', '19' => '48'];

    /** PaymentMeans as the schema names them, for the codes without a counterpart. */
    private const PAYMENT_MEANS_NAMES = [
        '03' => 'Recibo', '05' => 'Letra Aceptada', '06' => 'Crédito Documentario', '07' => 'Contrato Adjudicación',
        '08' => 'Letra de cambio', '09' => 'Pagaré a la Orden', '10' => 'Pagaré No a la Orden', '12' => 'Reposición',
        '13' => 'Especiales', '15' => 'Giro postal', '17' => 'Cheque bancario', '18' => 'Pago contra reembolso',
    ];

    /** UnitOfMeasure => UN/ECE Rec. 20 (BT-130) where there is a clear counterpart. */
    private const UNITS = [
        '01' => 'C62', '02' => 'HUR', '03' => 'KGM', '04' => 'LTR', '15' => 'CLT', '16' => 'CMT', '21' => 'GRM',
        '22' => 'KMT', '25' => 'MTR', '26' => 'MMT', '33' => 'MTQ', '34' => 'SEC', '35' => 'WTT', '36' => 'KWH',
    ];

    /** ISO 3166 alpha-3 (Facturae) => alpha-2 (EN 16931) for the countries the page names. */
    private const COUNTRIES = [
        'ESP' => 'ES', 'PRT' => 'PT', 'FRA' => 'FR', 'DEU' => 'DE', 'ITA' => 'IT', 'AND' => 'AD', 'GBR' => 'GB',
        'IRL' => 'IE', 'BEL' => 'BE', 'NLD' => 'NL', 'LUX' => 'LU', 'AUT' => 'AT', 'CHE' => 'CH', 'POL' => 'PL',
        'DNK' => 'DK', 'SWE' => 'SE', 'FIN' => 'FI', 'NOR' => 'NO', 'CZE' => 'CZ', 'SVK' => 'SK', 'HUN' => 'HU',
        'ROU' => 'RO', 'BGR' => 'BG', 'GRC' => 'GR', 'HRV' => 'HR', 'SVN' => 'SI', 'USA' => 'US', 'MAR' => 'MA',
    ];

    /** @return list<InvoiceModel> one model per invoice, in file order */
    public function readAll(\DOMDocument $doc): array {
        $this->xpath = new \DOMXPath($doc);
        $root = $doc->documentElement;
        $invoices = $this->all('Invoices/Invoice', $root);
        if (count($invoices) > self::MAX_INVOICES) {
            throw new ReaderException(ReaderException::TOO_LARGE, 'Facturae with more invoices than the reader accepts');
        }
        $models = [];
        foreach ($invoices as $invoice) {
            $models[] = new InvoiceModel(
                Detector::FACTURAE,
                new Node('invoice', 'invoice', null, [], $this->invoice($root, $invoice)),
                $this->selfBilled($root, $invoice),
                $this->paidInParts($root, $invoice),
            );
        }
        return $models;
    }

    /** @return list<Node> */
    private function invoice(?\DOMElement $root, \DOMElement $invoice): array {
        $header = $this->first('InvoiceHeader', $invoice);
        $issue = $this->first('InvoiceIssueData', $invoice);
        $class = $this->text('InvoiceClass', $header);
        $kind = $this->text('InvoiceDocumentType', $header);
        $out = [];
        $this->leaf($out, 'BT-1', $this->join([$this->text('InvoiceSeriesCode', $header), $this->text('InvoiceNumber', $header)], ''));
        $this->leaf($out, 'BT-2', $this->date('IssueDate', $issue));
        // A correction stays 384 when it is self-billed; the model says
        // self-billed on its own (InvoiceModel::$selfBilled).
        $this->leaf($out, 'BT-3', match (true) {
            in_array($class, ['OR', 'CR'], true) => '384',
            $this->selfBilled($root, $invoice) => '389',
            default => '380',
        });
        $this->leaf($out, 'BT-5', $this->text('InvoiceCurrencyCode', $issue));
        $taxCurrency = $this->text('TaxCurrencyCode', $issue);
        $this->leaf($out, 'BT-6', $taxCurrency !== $this->text('InvoiceCurrencyCode', $issue) ? $taxCurrency : null);
        // An invoice assigned to a factor is paid to the factor, on the
        // factor's terms (FileHeader/FactoringAssignmentData, whose payment
        // details the schema requires). Those cover the whole file: with
        // more than one invoice in it they are no instruction for this one,
        // so its own instalments are kept without an account (the factor's
        // accounts stay listed in the national block) and no payment code
        // pairs the factor with an account of the seller. Nor does the seller
        // get the factor's account: without the name of the factor it stays
        // in the national block only.
        [$installments, $withAccount] = $this->installments($root, $invoice);
        $dates = array_values(array_filter(array_map(fn (\DOMElement $i): ?string => $this->date('InstallmentDueDate', $i), $installments)));
        $this->leaf($out, 'BT-9', $dates === [] ? null : implode(';', $dates));
        $this->leaf($out, 'BT-12', $this->text('ReceiverContractReference', $issue));
        $this->leaf($out, 'BT-13', $this->text('ReceiverTransactionReference', $issue));

        $this->note($out, $this->text('InvoiceDescription', $issue));
        $corrective = $this->first('Corrective', $header);
        if ($corrective !== null) {
            $this->note($out, $this->join([$this->text('ReasonCode', $corrective), $this->text('ReasonDescription', $corrective), $this->text('CorrectionMethodDescription', $corrective)], ' '));
            $preceding = [];
            $this->leaf($preceding, 'BT-25', $this->join([$this->text('InvoiceSeriesCode', $corrective), $this->text('InvoiceNumber', $corrective)], ''));
            // The date of the corrected invoice; TaxPeriod is the tax period
            // it belongs to, listed in the national block.
            $this->leaf($preceding, 'BT-26', $this->date('InvoiceIssueDate', $corrective));
            $this->group($out, 'BG-3', $preceding);
        }
        foreach ($this->all('LegalLiterals/LegalReference', $invoice) as $legal) {
            $this->note($out, trim($legal->textContent));
        }
        $this->note($out, $this->text('AdditionalData/InvoiceAdditionalInformation', $invoice));
        $out[] = new Node('BG-2', 'PROCESS_CONTROL', null, [], [
            new Node('BT-24', 'Specification_identifier', 'Facturae ' . ($this->text('FileHeader/SchemaVersion', $root) ?? '3.2.2')),
        ]);

        $this->group($out, 'BG-4', $this->party($this->first('Parties/SellerParty', $root), 'seller'));
        $this->group($out, 'BG-7', $this->party($this->first('Parties/BuyerParty', $root), 'buyer'));
        $payee = [];
        $this->leaf($payee, 'BT-59', $this->name($this->first('FileHeader/FactoringAssignmentData/Assignee', $root)));
        $this->group($out, 'BG-10', $payee);
        $period = [];
        $this->leaf($period, 'BT-73', $this->date('InvoicingPeriod/StartDate', $issue));
        $this->leaf($period, 'BT-74', $this->date('InvoicingPeriod/EndDate', $issue));
        $this->group($out, 'BG-14', $period);
        $delivery = [];
        $this->leaf($delivery, 'BT-72', $this->date('OperationDate', $issue));
        $this->group($out, 'BG-13', $delivery);

        foreach ($installments as $installment) {
            $this->group($out, 'BG-16', $this->payment($installment, $withAccount));
        }
        $totals = $this->first('InvoiceTotals', $invoice);
        foreach ($this->all('GeneralDiscounts/Discount', $totals) as $discount) {
            $this->group($out, 'BG-20', $this->adjustment($discount, true));
        }
        foreach ($this->all('GeneralSurcharges/Charge', $totals) as $charge) {
            $this->group($out, 'BG-21', $this->adjustment($charge, false));
        }
        $this->group($out, 'BG-22', $this->totals($totals));
        foreach ($this->all('TaxesOutputs/Tax', $invoice) as $tax) {
            $this->group($out, 'BG-23', $this->vat($tax));
        }
        foreach ($this->all('AdditionalData/RelatedDocuments/Attachment', $invoice) as $attachment) {
            $this->group($out, 'BG-24', $this->attachment($attachment));
        }
        $position = 0;
        foreach ($this->all('Items/InvoiceLine', $invoice) as $line) {
            $position++;
            $this->group($out, 'BG-25', $this->line($line, $position));
        }
        $this->group($out, 'NAT', $this->national($root, $invoice, $issue, $kind, $class));
        return $out;
    }

    /**
     * An attached document. Facturae gives it no name, only a description, a
     * format ("pdf") and how it is packed and written. Its size can be told
     * from base64 alone; for any other encoding it is left out.
     *
     * @return list<Node>
     */
    private function attachment(\DOMElement $attachment): array {
        $out = [];
        $this->leaf($out, 'BT-123', $this->text('AttachmentDescription', $attachment));
        $packing = $this->text('AttachmentCompressionAlgorithm', $attachment);
        $kind = $this->join([$this->text('AttachmentFormat', $attachment), in_array($packing, [null, 'NONE'], true) ? null : $packing], ', ');
        $base64 = in_array($this->text('AttachmentEncoding', $attachment), [null, 'BASE64'], true);
        $out[] = new Node('BT-125', 'Attached_document', $base64 ? (string)$this->text('AttachmentData', $attachment) : '', $kind === null ? [] : ['mime_code' => $kind]);
        return $out;
    }

    /** @return list<Node> seller (BG-4) or buyer (BG-7) */
    private function party(?\DOMElement $party, string $role): array {
        if ($party === null) {
            return [];
        }
        $seller = $role === 'seller';
        $person = $this->first('LegalEntity', $party) ?? $this->first('Individual', $party);
        $out = [];
        $this->leaf($out, $seller ? 'BT-27' : 'BT-44', $this->name($party));
        if ($seller) {
            $this->leaf($out, 'BT-28', $this->text('LegalEntity/TradeName', $party));
        }
        $this->leaf($out, $seller ? 'BT-29' : 'BT-46', $this->text('PartyIdentification', $party));
        $this->leaf($out, $seller ? 'BT-31' : 'BT-48', $this->text('TaxIdentification/TaxIdentificationNumber', $party));
        if ($seller) {
            $register = $this->first('LegalEntity/RegistrationData', $party);
            $this->leaf($out, 'BT-33', $register === null ? null : $this->join(array_map(
                fn (string $field): ?string => $this->text($field, $register) === null ? null : $field . ' ' . $this->text($field, $register),
                ['RegisterOfCompaniesLocation', 'Book', 'Volume', 'Sheet', 'Folio', 'Section', 'AdditionalRegistrationData'],
            ), ', '));
        }
        $this->group($out, $seller ? 'BG-5' : 'BG-8', $this->address($person, $seller ? 'seller' : 'buyer'));
        $contact = [];
        $this->leaf($contact, $seller ? 'BT-41' : 'BT-56', $this->text('ContactDetails/ContactPersons', $person));
        $this->leaf($contact, $seller ? 'BT-42' : 'BT-57', $this->text('ContactDetails/Telephone', $person));
        $this->leaf($contact, $seller ? 'BT-43' : 'BT-58', $this->text('ContactDetails/ElectronicMail', $person));
        $this->group($out, $seller ? 'BG-6' : 'BG-9', $contact);
        return $out;
    }

    /** Corporate name, or name and surnames of a person. */
    private function name(?\DOMElement $party): ?string {
        return $this->text('LegalEntity/CorporateName', $party)
            ?? $this->join([$this->text('Individual/Name', $party), $this->text('Individual/FirstSurname', $party), $this->text('Individual/SecondSurname', $party)], ' ');
    }

    /** @return list<Node> */
    private function address(?\DOMElement $person, string $role): array {
        $spain = $this->first('AddressInSpain', $person);
        $abroad = $this->first('OverseasAddress', $person);
        if ($spain === null && $abroad === null) {
            return [];
        }
        $ids = ['seller' => ['BT-35', 'BT-37', 'BT-38', 'BT-39', 'BT-40'], 'buyer' => ['BT-50', 'BT-52', 'BT-53', 'BT-54', 'BT-55']][$role];
        $place = $spain ?? $abroad;
        $country = (string)$this->text('CountryCode', $place);
        $out = [];
        $this->leaf($out, $ids[0], $this->text('Address', $place));
        $this->leaf($out, $ids[1], $spain !== null ? $this->text('Town', $place) : $this->text('PostCodeAndTown', $place));
        $this->leaf($out, $ids[2], $spain !== null ? $this->text('PostCode', $place) : null);
        $this->leaf($out, $ids[3], $this->text('Province', $place));
        $this->leaf($out, $ids[4], self::COUNTRIES[$country] ?? ($country === '' ? null : $country));
        return $out;
    }

    /** @return list<Node> one instalment as payment instructions */
    private function payment(\DOMElement $installment, bool $withAccount): array {
        $out = [];
        $means = $this->text('PaymentMeans', $installment);
        // A code without a counterpart keeps its own name: as a bare number it
        // would read as a different UNTDID code (10 would be cash).
        $this->leaf($out, 'BT-81', $means === null ? null : (self::PAYMENT_MEANS[$means] ?? null));
        $this->leaf($out, 'BT-82', $means !== null && !isset(self::PAYMENT_MEANS[$means]) ? $this->join([$means, self::PAYMENT_MEANS_NAMES[$means] ?? null], ' ') : null);
        $this->leaf($out, 'BT-83', $this->text('PaymentReconciliationReference', $installment));
        $account = [];
        $this->leaf($account, 'BT-84', $this->text('AccountToBeCredited/IBAN', $installment) ?? $this->text('AccountToBeCredited/AccountNumber', $installment));
        $this->leaf($account, 'BT-86', $this->text('AccountToBeCredited/BIC', $installment));
        if ($withAccount) {
            $this->group($out, 'BG-17', $account);
        }
        $debit = [];
        $this->leaf($debit, 'BT-91', $this->text('AccountToBeDebited/IBAN', $installment));
        $this->group($out, 'BG-19', $debit);
        return $out;
    }

    /** @return list<Node> a document level discount (BG-20) or charge (BG-21) */
    private function adjustment(\DOMElement $adjustment, bool $allowance): array {
        $out = [];
        $this->leaf($out, $allowance ? 'BT-92' : 'BT-99', $this->text($allowance ? 'DiscountAmount' : 'ChargeAmount', $adjustment));
        $this->leaf($out, $allowance ? 'BT-94' : 'BT-101', $this->text($allowance ? 'DiscountRate' : 'ChargeRate', $adjustment));
        $this->leaf($out, $allowance ? 'BT-97' : 'BT-104', $this->text($allowance ? 'DiscountReason' : 'ChargeReason', $adjustment));
        return $out;
    }

    /** @return list<Node> */
    private function totals(?\DOMElement $totals): array {
        $out = [];
        $this->leaf($out, 'BT-106', $this->text('TotalGrossAmount', $totals));
        $this->leaf($out, 'BT-107', $this->text('TotalGeneralDiscounts', $totals));
        $this->leaf($out, 'BT-108', $this->text('TotalGeneralSurcharges', $totals));
        $this->leaf($out, 'BT-109', $this->text('TotalGrossAmountBeforeTaxes', $totals));
        $this->leaf($out, 'BT-110', $this->text('TotalTaxOutputs', $totals));
        $this->leaf($out, 'BT-112', $this->text('InvoiceTotal', $totals));
        $this->leaf($out, 'BT-113', $this->text('TotalPaymentsOnAccount', $totals));
        // The executable amount is what is left to pay after withholdings and
        // payments on account.
        $this->leaf($out, 'BT-115', $this->text('TotalExecutableAmount', $totals));
        return $out;
    }

    /** @return list<Node> one tax of the invoice */
    private function vat(\DOMElement $tax): array {
        $out = [];
        $rate = $this->text('TaxRate', $tax);
        $this->leaf($out, 'BT-116', $this->text('TaxableBase/TotalAmount', $tax));
        $this->leaf($out, 'BT-117', $this->text('TaxAmount/TotalAmount', $tax) ?? '0');
        $this->leaf($out, 'BT-118', $this->category($this->text('TaxTypeCode', $tax), $rate));
        $this->leaf($out, 'BT-119', $rate);
        return $out;
    }

    /** 01 IVA (standard or, at 0 %, exempt), 02 IPSI (Ceuta, Melilla), 03 IGIC (Canary Islands). */
    private function category(?string $type, ?string $rate): ?string {
        return match ($type) {
            '01' => ($rate !== null && (float)$rate > 0) ? 'S' : 'E',
            '02' => 'M',
            '03' => 'L',
            default => null,
        };
    }

    /** @return list<Node> one invoice line */
    private function line(\DOMElement $line, int $position): array {
        $out = [];
        $sequence = $this->text('SequenceNumber', $line);
        // SequenceNumber is an xs:double: "10.00" is position 10, never 1.
        $this->leaf($out, 'BT-126', $sequence === null ? (string)$position : (preg_match('/^(\d+)\.0+$/D', $sequence, $whole) === 1 ? $whole[1] : $sequence));
        $this->leaf($out, 'BT-129', $this->text('Quantity', $line));
        $unit = $this->text('UnitOfMeasure', $line);
        $this->leaf($out, 'BT-130', $unit === null ? null : (self::UNITS[$unit] ?? $unit));
        $this->leaf($out, 'BT-131', $this->text('GrossAmount', $line));
        $this->leaf($out, 'BT-132', $this->text('ReceiverTransactionReference', $line));
        foreach ($this->all('DiscountsAndRebates/Discount', $line) as $discount) {
            $children = [];
            $this->leaf($children, 'BT-136', $this->text('DiscountAmount', $discount));
            $this->leaf($children, 'BT-138', $this->text('DiscountRate', $discount));
            $this->leaf($children, 'BT-139', $this->text('DiscountReason', $discount));
            $this->group($out, 'BG-27', $children);
        }
        foreach ($this->all('Charges/Charge', $line) as $charge) {
            $children = [];
            $this->leaf($children, 'BT-141', $this->text('ChargeAmount', $charge));
            $this->leaf($children, 'BT-143', $this->text('ChargeRate', $charge));
            $this->leaf($children, 'BT-144', $this->text('ChargeReason', $charge));
            $this->group($out, 'BG-28', $children);
        }
        $period = [];
        $this->leaf($period, 'BT-134', $this->date('LineItemPeriod/StartDate', $line));
        $this->leaf($period, 'BT-135', $this->date('LineItemPeriod/EndDate', $line));
        $this->group($out, 'BG-26', $period);
        $price = [];
        $this->leaf($price, 'BT-146', $this->text('UnitPriceWithoutTax', $line));
        $this->group($out, 'BG-29', $price);
        $tax = $this->first('TaxesOutputs/Tax', $line);
        $vat = [];
        $this->leaf($vat, 'BT-151', $this->category($this->text('TaxTypeCode', $tax), $this->text('TaxRate', $tax)));
        $this->leaf($vat, 'BT-152', $this->text('TaxRate', $tax));
        $this->group($out, 'BG-30', $vat);

        $item = [];
        $this->leaf($item, 'BT-153', $this->text('ItemDescription', $line));
        $this->leaf($item, 'BT-155', $this->text('ArticleCode', $line));
        $attributes = [];
        foreach (['AdditionalLineItemInformation', 'TransactionDate', 'IssuerContractReference', 'IssuerTransactionReference', 'FileReference'] as $field) {
            $value = $this->text($field, $line);
            if ($value !== null) {
                $attributes[] = [$field, $value];
            }
        }
        foreach ($this->all('DeliveryNotesReferences/DeliveryNote/DeliveryNoteNumber', $line) as $note) {
            $attributes[] = ['DeliveryNote', trim($note->textContent)];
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
     * The Spanish fields without an EN 16931 term, under their element name.
     *
     * @return list<Node>
     */
    /**
     * The instalments that say how this invoice is paid, and whether their
     * accounts apply: the factor's when the file is assigned to one and holds
     * only this invoice, else the invoice's own, without accounts when a
     * factor's terms cover several invoices. The account of a factor without
     * a name does not apply either: whom it pays is not known.
     *
     * @return array{0: list<\DOMElement>, 1: bool}
     */
    private function installments(?\DOMElement $root, \DOMElement $invoice): array {
        $factoring = $this->first('FileHeader/FactoringAssignmentData', $root);
        $single = count($this->all('Invoices/Invoice', $root)) === 1;
        return $factoring !== null && $single
            ? [$this->all('PaymentDetails/Installment', $factoring), $this->name($this->first('Assignee', $factoring)) !== null]
            : [$this->all('PaymentDetails/Installment', $invoice), $factoring === null];
    }

    /**
     * Paid in several parts: more than one instalment, or one that is not the
     * amount due (a factor paid 500 of 939 is paid a part). Either way no one
     * transfer over the amount due is offered.
     */
    private function paidInParts(?\DOMElement $root, \DOMElement $invoice): bool {
        $installments = $this->installments($root, $invoice)[0];
        if (count($installments) > 1) {
            return true;
        }
        return $installments !== [] && $this->isPart($installments[0], $invoice);
    }

    /**
     * Whether an instalment is not the whole amount due. One that leaves out
     * its amount, against the schema, counts as a part: nothing says that it
     * is the whole.
     */
    private function isPart(\DOMElement $installment, \DOMElement $invoice): bool {
        $due = $this->text('InvoiceTotals/TotalExecutableAmount', $invoice);
        if ($due === null) {
            return false;
        }
        $amount = $this->text('InstallmentAmount', $installment);
        $difference = $amount === null ? null : DecimalAmount::difference($amount, $due);
        return $difference === null || (float)$difference != 0.0;
    }

    /** Issued by the buyer: issuer type RE (receptor), or the document type AF (autofactura). */
    private function selfBilled(?\DOMElement $root, \DOMElement $invoice): bool {
        return $this->text('FileHeader/InvoiceIssuerType', $root) === 'RE'
            || $this->text('InvoiceHeader/InvoiceDocumentType', $invoice) === 'AF';
    }

    /**
     * @return list<Node>
     */
    private function national(?\DOMElement $root, \DOMElement $invoice, ?\DOMElement $issue, ?string $kind, ?string $class): array {
        $rows = [
            ['InvoiceDocumentType', $kind],
            ['InvoiceClass', $class],
            ['InvoiceIssuerType', $this->text('FileHeader/InvoiceIssuerType', $root)],
            ['PlaceOfIssue', $this->join([$this->text('PlaceOfIssue/PostCode', $issue), $this->text('PlaceOfIssue/PlaceOfIssueDescription', $issue)], ' ')],
            ['FileReference', $this->text('FileReference', $issue)],
        ];
        foreach ($this->all('TaxesWithheld/Tax', $invoice) as $tax) {
            $rows[] = ['TaxesWithheld', $this->join([$this->text('TaxTypeCode', $tax), $this->text('TaxRate', $tax) === null ? null : $this->text('TaxRate', $tax) . ' %', $this->text('TaxAmount/TotalAmount', $tax)], ' ')];
        }
        foreach ($this->all('TaxesOutputs/Tax', $invoice) as $tax) {
            if ($this->text('EquivalenceSurcharge', $tax) !== null) {
                $rows[] = ['EquivalenceSurcharge', $this->join([$this->text('EquivalenceSurcharge', $tax) . ' %', $this->text('EquivalenceSurchargeAmount/TotalAmount', $tax)], ' ')];
            }
        }
        $corrective = $this->first('InvoiceHeader/Corrective', $invoice);
        $rows[] = ['Corrective TaxPeriod', $this->join([$this->text('TaxPeriod/StartDate', $corrective), $this->text('TaxPeriod/EndDate', $corrective)], ' - ')];
        // The invoice's own instalments with their amounts: EN 16931 has a
        // due date per instalment, but no amount. A single one over the whole
        // amount due says nothing new.
        $own = $this->all('PaymentDetails/Installment', $invoice);
        if (count($own) > 1 || ($own !== [] && $this->isPart($own[0], $invoice))) {
            foreach ($own as $installment) {
                $rows[] = ['Installment', $this->join([$this->text('InstallmentDueDate', $installment), $this->text('InstallmentAmount', $installment)], ' ')];
            }
        }
        $factoring = $this->first('FileHeader/FactoringAssignmentData', $root);
        foreach ($this->all('PaymentDetails/Installment', $factoring) as $installment) {
            $rows[] = ['FactoringAssignmentData', $this->join([
                $this->text('InstallmentDueDate', $installment),
                $this->text('InstallmentAmount', $installment),
                $this->text('AccountToBeCredited/IBAN', $installment) ?? $this->text('AccountToBeCredited/AccountNumber', $installment),
            ], ' ')];
        }
        $rows[] = ['FactoringAssignmentClauses', $this->text('FactoringAssignmentClauses', $factoring)];
        $rows[] = ['TotalTaxesWithheld', $this->text('InvoiceTotals/TotalTaxesWithheld', $invoice)];
        $rows[] = ['TotalOutstandingAmount', $this->text('InvoiceTotals/TotalOutstandingAmount', $invoice)];
        foreach ($this->all('Parties/BuyerParty/AdministrativeCentres/AdministrativeCentre', $root) as $centre) {
            // Row names are fixed text; the role code from the file goes into the value.
            $rows[] = ['AdministrativeCentre', $this->join([$this->text('RoleTypeCode', $centre), $this->text('CentreCode', $centre), $this->text('CentreDescription', $centre)], ' ')];
        }
        $out = [];
        foreach ($rows as [$name, $value]) {
            if ($value !== null && $value !== '' && $value !== '0.00' && $value !== '0') {
                $out[] = new Node('NAT-ROW', $name, $value);
            }
        }
        return $out;
    }
}
