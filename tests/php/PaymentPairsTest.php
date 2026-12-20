<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Two promises about paying, checked for every sample and for a table of
 * special cases per format:
 *
 *   1. Where a transfer is offered, its name and its account belong to the
 *      same payee.
 *   2. A due date never stands beside an amount it is not the due date of:
 *      the date of a part is called that.
 *
 * What is true of an invoice is read here from its XML with a few paths per
 * format, not from the model: a mistake in the readers must not agree with
 * itself.
 */

declare(strict_types=1);

use OCA\Waxbill\Model\InvoiceModel;
use OCA\Waxbill\Payment\GiroCode;
use OCA\Waxbill\Payment\PaymentSummary;
use OCA\Waxbill\Service\HtmlRenderer;
use OCA\Waxbill\Service\InvoiceReader;
use OCA\Waxbill\Service\ReaderException;
use OCA\Waxbill\Service\Translator;

/**
 * What the XML of one invoice says: who owns which account (null: an owner
 * without a name), and whether its one due date is that of the whole amount
 * due (null without any date).
 *
 * @return array{owners: array<string, list<?string>>, whole: ?bool}
 */
$ppTruth = static function (string $xml, int $index = 0): array {
    $doc = new \DOMDocument();
    $doc->loadXML($xml, LIBXML_NONET);
    $root = $doc->documentElement;
    $xpath = new \DOMXPath($doc);
    // Paths name elements without their namespaces.
    $all = static function (string $path, ?\DOMNode $at = null) use ($xpath, $root): array {
        $steps = array_map(static fn (string $s): string => '*[local-name()="' . $s . '"]', explode('/', $path));
        return iterator_to_array($xpath->query(implode('/', $steps), $at ?? $root), false);
    };
    $text = static function (string $path, ?\DOMNode $at = null) use ($all): ?string {
        $value = trim((string)(($all($path, $at)[0] ?? null)?->textContent));
        return $value === '' ? null : $value;
    };
    $owners = [];
    $owns = static function (?string $name, ?string $iban) use (&$owners): void {
        if ($iban !== null) {
            $owners[strtoupper(preg_replace('/\s+/', '', $iban) ?? '')][] = $name;
        }
    };
    $dates = [];   // the due dates
    $parts = null; // the amounts of the dates, where the format states any
    $due = null;
    $format = str_contains((string)$root->namespaceURI, 'ebinterface') ? 'ebInterface' : $root->localName;
    switch ($format) {
        case 'Invoice':
        case 'CreditNote':
            $payee = $all('PayeeParty')[0] ?? null;
            $name = $payee !== null ? $text('PartyName/Name', $payee) : $text('AccountingSupplierParty/Party/PartyLegalEntity/RegistrationName');
            foreach ($all('PaymentMeans/PayeeFinancialAccount/ID') as $id) {
                $owns($name, trim($id->textContent));
            }
            $dates = [$text('DueDate') ?? $text('PaymentMeans/PaymentDueDate')];
            break;
        case 'CrossIndustryInvoice':
            $trade = 'SupplyChainTradeTransaction/ApplicableHeaderTradeSettlement/';
            $payee = $all($trade . 'PayeeTradeParty')[0] ?? null;
            $name = $payee !== null ? $text('Name', $payee) : $text('SupplyChainTradeTransaction/ApplicableHeaderTradeAgreement/SellerTradeParty/Name');
            foreach (['IBANID', 'ProprietaryID'] as $kind) {
                foreach ($all($trade . 'SpecifiedTradeSettlementPaymentMeans/PayeePartyCreditorFinancialAccount/' . $kind) as $id) {
                    $owns($name, trim($id->textContent));
                }
            }
            $dates = array_map(static fn (\DOMNode $d): string => trim($d->textContent), $all($trade . 'SpecifiedTradePaymentTerms/DueDateDateTime/DateTimeString'));
            // The profile EXTENDED may give a term an amount of its own.
            $stated = array_map(static fn (\DOMNode $a): string => trim($a->textContent), $all($trade . 'SpecifiedTradePaymentTerms/PartialPaymentAmount'));
            $parts = $stated === [] ? null : $stated;
            $due = $text($trade . 'SpecifiedTradeSettlementHeaderMonetarySummation/DuePayableAmount');
            break;
        case 'Facturae':
            $invoice = $all('Invoices/Invoice')[$index];
            $factor = $all('FileHeader/FactoringAssignmentData')[0] ?? null;
            // An assigned invoice is owed to the factor: no account of the seller counts.
            $name = $factor !== null ? $text('Assignee/LegalEntity/CorporateName', $factor) : $text('Parties/SellerParty/LegalEntity/CorporateName');
            foreach ($all('PaymentDetails/Installment', $factor ?? $invoice) as $instalment) {
                $owns($name, $text('AccountToBeCredited/IBAN', $instalment));
            }
            $parts = [];
            $governs = $factor !== null && count($all('Invoices/Invoice')) === 1 ? $factor : $invoice;
            foreach ($all('PaymentDetails/Installment', $governs) as $instalment) {
                $dates[] = $text('InstallmentDueDate', $instalment);
                $parts[] = $text('InstallmentAmount', $instalment);
            }
            $due = $text('InvoiceTotals/TotalExecutableAmount', $invoice);
            break;
        case 'Faktura':
            $factors = array_values(array_filter($all('Podmiot3'), static fn (\DOMNode $p): bool => $text('Rola', $p) === '1'));
            foreach ($all('Fa/Platnosc/RachunekBankowyFaktora') as $account) {
                $owns($factors === [] ? null : $text('DaneIdentyfikacyjne/Nazwa', $factors[0]), $text('NrRB', $account));
            }
            foreach ($all('Fa/Platnosc/RachunekBankowy') as $account) {
                $owns($factors === [] ? $text('Podmiot1/DaneIdentyfikacyjne/Nazwa') : null, $text('NrRB', $account));
            }
            $terms = $all('Fa/Platnosc/TerminPlatnosci');
            $dates = array_map(static fn (\DOMNode $t): ?string => $text('Termin', $t), $terms);
            // A second term without a date splits the amount as well.
            $parts = count($terms) > 1 ? [null] : null;
            break;
        case 'FatturaElettronica':
            $body = $all('FatturaElettronicaBody')[$index];
            $seller = 'FatturaElettronicaHeader/CedentePrestatore/DatiAnagrafici/Anagrafica/';
            $name = $text($seller . 'Denominazione') ?? $text($seller . 'Nome') . ' ' . $text($seller . 'Cognome');
            // The amount due is the sum of the instalments: one is the whole.
            foreach ($all('DatiPagamento/DettaglioPagamento', $body) as $instalment) {
                $owns($text('Beneficiario', $instalment) ?? $name, $text('IBAN', $instalment));
                $dates[] = $text('DataScadenzaPagamento', $instalment);
            }
            break;
        case 'ebInterface':
            foreach ($all('PaymentMethod/UniversalBankTransaction/BeneficiaryAccount') as $account) {
                $owns($text('BankAccountOwner', $account) ?? $text('Biller/Address/Name'), $text('IBAN', $account));
            }
            $dates = [$text('PaymentConditions/DueDate')];
            break;
        default:
            throw new \LogicException("no paths for {$format}");
    }
    $dates = array_filter($dates);
    $whole = count($dates) === 1 && ($parts === null
        || (count($parts) === 1 && $parts[0] !== null && $due !== null && abs((float)$parts[0] - (float)$due) < 0.005));
    return ['owners' => $owners, 'whole' => $dates === [] ? null : $whole];
};

$ppReader = new InvoiceReader();
$ppPage = static fn (InvoiceModel $m): string => (new HtmlRenderer(Translator::english(), '2026-10-24'))->render($m, ['name' => 'x.xml'], 'light');

/**
 * Where an invoice breaks the two promises, in words.
 *
 * @param array{owners: array<string, list<?string>>, whole: ?bool} $truth
 */
$ppBroken = static function (InvoiceModel $m, array $truth) use ($ppPage): string {
    $broken = [];
    $transfer = GiroCode::transfer($m);
    if ($transfer !== null) {
        // White space in a name counts as one space, as in the code.
        $names = array_map(static fn (?string $n): ?string => $n === null ? null : preg_replace('/\s+/u', ' ', $n), $truth['owners'][$transfer['iban']] ?? []);
        if (!in_array($transfer['name'], $names, true)) {
            $broken[] = "pays {$transfer['iban']} to {$transfer['name']}, the account of " . json_encode($names, JSON_UNESCAPED_UNICODE);
        }
        if ($truth['whole'] === false) {
            $broken[] = 'offers the amount due although only a part is due';
        }
    }
    // Header and invoice data, on the screen as in print, name the date alike.
    $page = $ppPage($m);
    $whole = substr_count($page, '<dt>Due date</dt>');
    $part = substr_count($page, '<dt>Instalment due</dt>');
    if ($truth['whole'] === false && ($whole > 0 || $part === 0)) {
        $broken[] = 'the date of a part is called the due date';
    }
    if ($truth['whole'] === true && ($whole === 0 || $part > 0)) {
        $broken[] = 'the due date is called that of an instalment';
    }
    if ($truth['whole'] === false && PaymentSummary::of($m)->daysUntilDue('2026-10-24') !== null) {
        $broken[] = 'the days to the date of a part are counted';
    }
    return implode('; ', $broken);
};

// Every sample, every invoice in it.
$ppSeen = $ppOffered = 0;
foreach (glob(TESTS_ROOT . '/fixtures/*/*.xml') ?: [] as $ppFile) {
    $ppXml = (string)file_get_contents($ppFile);
    foreach ($ppReader->readAll($ppXml) as $ppIndex => $ppModel) {
        $ppSeen++;
        $ppOffered += GiroCode::transfer($ppModel) === null ? 0 : 1;
        $ppFound = $ppBroken($ppModel, $ppTruth($ppXml, $ppIndex));
        if ($ppFound !== '') {
            check(false, basename($ppFile) . ' #' . ($ppIndex + 1) . ': ' . $ppFound);
        }
    }
}
check($ppSeen >= 110 && $ppOffered >= 60, "every sample: payee and account, due date and amount belong together ({$ppSeen} invoices, {$ppOffered} transfers)");

/*
 * Format by special case. A cell is the case made out of the sample, with
 * what has to come out:
 *
 *   [changes, transfer, date]
 *     changes   what is replaced in the sample, once each
 *     transfer  [name, IBAN, amount], or null when none may be offered
 *     date      how the header names the date, or null without one
 *
 * or a sentence that says why the format has no such case. Every format
 * answers every case, so that none can be forgotten.
 */
$ppCases = [
    'ordinary', 'paid in part before', 'other payee', 'other payee without a name', 'self-billed',
    'several instalments', 'one instalment below the amount due', 'credit note',
];
$ppSample = static fn (string $name): string => (string)file_get_contents(TESTS_ROOT . '/fixtures/' . $name);

// UBL: the sample has no due date; every case gets one.
$ppUblDate = '<cbc:DueDate>2026-11-03</cbc:DueDate>';
$ppUblType = static fn (string $type): array => ['<cbc:InvoiceTypeCode>380<' => $ppUblDate . '<cbc:InvoiceTypeCode>' . $type . '<'];
$ppUblPayee = static fn (string $party): array => $ppUblType('380') + ['<cac:PaymentMeans>' => '<cac:PayeeParty>' . $party . '</cac:PayeeParty><cac:PaymentMeans>'];
$ppUblIban = 'DE79000000001234567890';
$ppUblRow = [
    'ordinary' => [$ppUblType('380'), ['[Seller name]', $ppUblIban, '336.90'], 'Due date'],
    'paid in part before' => [$ppUblType('380') + ['<cbc:PayableAmount currencyID="EUR">336.9<' => '<cbc:PrepaidAmount currencyID="EUR">100.00</cbc:PrepaidAmount><cbc:PayableAmount currencyID="EUR">236.9<'], ['[Seller name]', $ppUblIban, '236.90'], 'Due date'],
    'other payee' => [$ppUblPayee('<cac:PartyName><cbc:Name>Factor Beispiel AG</cbc:Name></cac:PartyName>'), ['Factor Beispiel AG', $ppUblIban, '336.90'], 'Due date'],
    'other payee without a name' => [$ppUblPayee('<cac:PartyIdentification><cbc:ID>4711</cbc:ID></cac:PartyIdentification>'), null, 'Due date'],
    'self-billed' => [$ppUblType('389'), null, 'Due date'],
    'several instalments' => 'a UBL invoice has one DueDate; its terms are free text',
    'one instalment below the amount due' => 'a UBL invoice has one DueDate and no amount for it',
    'credit note' => [$ppUblType('381'), null, 'Due date'],
];

// CII, alone and inside a PDF.
$ppCiiIban = 'DE89370400440532013000';
$ppCiiType = static fn (string $type): array => ['<ram:TypeCode>380</ram:TypeCode>' => '<ram:TypeCode>' . $type . '</ram:TypeCode>'];
$ppCiiPayee = static fn (string $party): array => ['<ram:SpecifiedTradeSettlementPaymentMeans>' => '<ram:PayeeTradeParty>' . $party . '</ram:PayeeTradeParty><ram:SpecifiedTradeSettlementPaymentMeans>'];
$ppCiiRow = [
    'ordinary' => [[], ['Musterelektrik GmbH', $ppCiiIban, '1402.72'], 'Due date'],
    'paid in part before' => [['<ram:DuePayableAmount>1402.72' => '<ram:TotalPrepaidAmount>400.00</ram:TotalPrepaidAmount><ram:DuePayableAmount>1002.72'], ['Musterelektrik GmbH', $ppCiiIban, '1002.72'], 'Due date'],
    'other payee' => [$ppCiiPayee('<ram:Name>Factor Beispiel AG</ram:Name>'), ['Factor Beispiel AG', $ppCiiIban, '1402.72'], 'Due date'],
    'other payee without a name' => [$ppCiiPayee('<ram:ID>4711</ram:ID>'), null, 'Due date'],
    'self-billed' => [$ppCiiType('389'), null, 'Due date'],
    'several instalments' => [['</ram:SpecifiedTradePaymentTerms>' => '</ram:SpecifiedTradePaymentTerms><ram:SpecifiedTradePaymentTerms><ram:DueDateDateTime><udt:DateTimeString format="102">20261203</udt:DateTimeString></ram:DueDateDateTime></ram:SpecifiedTradePaymentTerms>'], null, 'Instalment due'],
    'one instalment below the amount due' => 'EN 16931 has no amount for a due date; only the profile EXTENDED does (PartialPaymentAmount)',
    'credit note' => [$ppCiiType('381'), null, 'Due date'],
];
$ppCii = $ppSample('cii/pdf_factur-x-en16931.xml');
$ppCiiPart = static fn (string $amount): array => ['</ram:DueDateDateTime>' => '</ram:DueDateDateTime><ram:PartialPaymentAmount>' . $amount . '</ram:PartialPaymentAmount>'];

$ppEsPart = static fn (string $date, string $amount, string $iban = ''): string => '<Installment><InstallmentDueDate>' . $date . '</InstallmentDueDate>'
    . ($amount === '' ? '' : '<InstallmentAmount>' . $amount . '</InstallmentAmount>') . '<PaymentMeans>04</PaymentMeans>'
    . ($iban === '' ? '' : '<AccountToBeCredited><IBAN>' . $iban . '</IBAN></AccountToBeCredited>') . '</Installment>';
$ppEsFactorIban = 'DE02120300000000202051';
$ppEsAssign = static fn (string $name, string $amount): array => ['</Batch>' => '</Batch><FactoringAssignmentData><Assignee><TaxIdentification><TaxIdentificationNumber>ESA11111111</TaxIdentificationNumber></TaxIdentification>'
    . '<LegalEntity><CorporateName>' . $name . '</CorporateName></LegalEntity></Assignee><PaymentDetails>' . $ppEsPart('2027-01-15', $amount, $ppEsFactorIban) . '</PaymentDetails></FactoringAssignmentData>'];
$ppEsIban = 'ES9121000418450200051332';

$ppKsIban = 'PL61109010140000071219812874';
$ppKsFactorIban = 'PL27114020040000300201355387';
$ppKsFactor = static fn (string $who): array => [
    '<Fa>' => '<Podmiot3><DaneIdentyfikacyjne>' . $who . '</DaneIdentyfikacyjne><Rola>1</Rola></Podmiot3><Fa>',
    '</RachunekBankowy>' => '</RachunekBankowy><RachunekBankowyFaktora><NrRB>' . $ppKsFactorIban . '</NrRB></RachunekBankowyFaktora>',
];
$ppKsSeller = 'Przykładowa Spółka sp. z o.o.';

$ppItIban = 'IT60X0542811101000000123456';
$ppAtIban = 'AT611904300234573201';

$ppTable = [
    'XRechnung UBL' => [$ppSample('ubl/01.01a-INVOICE_ubl.xml'), $ppUblRow],
    'XRechnung CII' => [str_replace('urn:cen.eu:en16931:2017<', 'urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0<', $ppCii), $ppCiiRow],
    'ZUGFeRD / Factur-X' => [$ppCii, $ppCiiRow],
    'ZUGFeRD / Factur-X EXTENDED' => [str_replace('urn:cen.eu:en16931:2017<', 'urn:cen.eu:en16931:2017#conformant#urn:factur-x.eu:1p0:extended<', $ppCii), array_replace($ppCiiRow, [
        'one instalment below the amount due' => [$ppCiiPart('500.00'), null, 'Instalment due'],
    ])],
    'Facturae' => [$ppSample('facturae/FA-2026-ES-042.xml'), [
        'ordinary' => [[], ['Servicios Ejemplo S.L.', $ppEsIban, '939.00'], 'Due date'],
        'paid in part before' => [['<TotalExecutableAmount>939.00' => '<TotalPaymentsOnAccount>100.00</TotalPaymentsOnAccount><TotalExecutableAmount>839.00', '<InstallmentAmount>939.00' => '<InstallmentAmount>839.00'], ['Servicios Ejemplo S.L.', $ppEsIban, '839.00'], 'Due date'],
        'other payee' => [$ppEsAssign('Factor Ejemplo S.A.', '939.00'), ['Factor Ejemplo S.A.', $ppEsFactorIban, '939.00'], 'Due date'],
        'other payee without a name' => [$ppEsAssign(' ', '939.00'), null, 'Due date'],
        'self-billed' => [['<InvoiceIssuerType>EM<' => '<InvoiceIssuerType>RE<'], null, 'Due date'],
        'several instalments' => [['</Installment>' => '</Installment>' . $ppEsPart('2027-02-09', '100.00')], null, 'Instalment due'],
        'one instalment below the amount due' => [['<InstallmentAmount>939.00' => '<InstallmentAmount>500.00'], null, 'Instalment due'],
        'credit note' => 'Facturae has no credit note: it corrects with a corrective invoice (384)',
    ]],
    'KSeF' => [str_replace(['<KodWaluty>PLN</KodWaluty>', '<NrRB>61'], ['<KodWaluty>EUR</KodWaluty>', '<NrRB>PL61'], $ppSample('ksef/FV-2026-12-042.xml')), [
        'ordinary' => [[], [$ppKsSeller, $ppKsIban, '1496.00'], 'Due date'],
        'paid in part before' => [['<Platnosc>' => '<Platnosc><ZnacznikZaplatyCzesciowej>1</ZnacznikZaplatyCzesciowej><ZaplataCzesciowa><KwotaZaplatyCzesciowej>500.00</KwotaZaplatyCzesciowej><DataZaplatyCzesciowej>2026-12-09</DataZaplatyCzesciowej></ZaplataCzesciowa>'], [$ppKsSeller, $ppKsIban, '996.00'], 'Due date'],
        'other payee' => [$ppKsFactor('<NIP>5260250995</NIP><Nazwa>Faktor Przykład S.A.</Nazwa>'), ['Faktor Przykład S.A.', $ppKsFactorIban, '1496.00'], 'Due date'],
        'other payee without a name' => [$ppKsFactor('<NIP>5260250995</NIP>'), null, 'Due date'],
        'self-billed' => [['<P_17>2</P_17>' => '<P_17>1</P_17>'], null, 'Due date'],
        'several instalments' => [['</TerminPlatnosci>' => '</TerminPlatnosci><TerminPlatnosci><Termin>2027-01-24</Termin></TerminPlatnosci>'], null, 'Instalment due'],
        'one instalment below the amount due' => 'a KSeF term has no amount',
        'credit note' => 'KSeF has no credit note: it corrects with KOR (384)',
    ]],
    'FatturaPA' => [$ppSample('fatturapa/IT-FPR-2026-0042.xml'), [
        'ordinary' => [[], ['Officina Esempio Srl', $ppItIban, '347.80'], 'Due date'],
        'paid in part before' => 'FatturaPA states what is to be paid (ImportoPagamento), not what has been paid',
        'other payee' => [['<IBAN>' => '<Beneficiario>Factor Italia SpA</Beneficiario><IBAN>'], ['Factor Italia SpA', $ppItIban, '347.80'], 'Due date'],
        'other payee without a name' => 'the name (Beneficiario) is the only sign of another payee',
        'self-billed' => [['<TipoDocumento>TD01<' => '<TipoDocumento>TD17<'], null, 'Due date'],
        'several instalments' => [['</DettaglioPagamento>' => '</DettaglioPagamento><DettaglioPagamento><ModalitaPagamento>MP05</ModalitaPagamento><DataScadenzaPagamento>2027-03-15</DataScadenzaPagamento><ImportoPagamento>10.00</ImportoPagamento><IBAN>' . $ppItIban . '</IBAN></DettaglioPagamento>'], null, 'Instalment due'],
        'one instalment below the amount due' => 'the amount due is the sum of the instalments, so a single one is the whole',
        'credit note' => [['<TipoDocumento>TD01<' => '<TipoDocumento>TD04<'], null, 'Due date'],
    ]],
    'ebInterface' => [$ppSample('ebinterface/RE-2026-AT-042.xml'), [
        'ordinary' => [[], ['Musterbau Wartung GmbH', $ppAtIban, '910.40'], 'Due date'],
        'paid in part before' => [['<PayableAmount>910.40' => '<PrepaidAmount>400.00</PrepaidAmount><PayableAmount>510.40'], ['Musterbau Wartung GmbH', $ppAtIban, '510.40'], 'Due date'],
        'other payee' => [['<BankAccountOwner>Musterbau Wartung GmbH<' => '<BankAccountOwner>Factoring Beispiel AG<'], ['Factoring Beispiel AG', $ppAtIban, '910.40'], 'Due date'],
        'other payee without a name' => 'the name (BankAccountOwner) is the only sign of another payee',
        'self-billed' => [['DocumentType="Invoice"' => 'DocumentType="SelfBilling"'], null, 'Due date'],
        'several instalments' => 'ebInterface 6.1 has one DueDate',
        'one instalment below the amount due' => 'ebInterface 6.1 has one DueDate and no amount for it',
        'credit note' => [['DocumentType="Invoice"' => 'DocumentType="CreditMemo"'], null, 'Due date'],
    ]],
];
foreach ($ppTable as $ppFormat => [$ppXml, $ppRow]) {
    check(array_keys($ppRow) === $ppCases, "{$ppFormat}: every special case has an answer");
    foreach ($ppRow as $ppCase => $ppCell) {
        if (is_string($ppCell)) {
            continue;
        }
        [$ppChanges, $ppWanted, $ppLabel] = $ppCell;
        $ppVariant = $ppXml;
        foreach ($ppChanges as $ppFrom => $ppTo) {
            $ppAt = strpos($ppVariant, $ppFrom);
            if ($ppAt === false) {
                check(false, "{$ppFormat}, {$ppCase}: the sample does not hold {$ppFrom}");
                continue 2;
            }
            $ppVariant = substr_replace($ppVariant, $ppTo, $ppAt, strlen($ppFrom));
        }
        $ppModel = $ppReader->read($ppVariant);
        $ppGot = GiroCode::transfer($ppModel);
        $ppGot = $ppGot === null ? null : [$ppGot['name'], $ppGot['iban'], $ppGot['amount']];
        check($ppGot === $ppWanted, "{$ppFormat}, {$ppCase}: " . ($ppWanted === null ? 'no transfer is offered' : "{$ppWanted[0]} is paid {$ppWanted[2]}") . ($ppGot === $ppWanted ? '' : ', got ' . json_encode($ppGot, JSON_UNESCAPED_UNICODE)));
        preg_match('#<dl class="keyfacts">.*?</dl>#s', $ppPage($ppModel), $ppFacts);
        preg_match('#<dt>(Due date|Instalment due)</dt>#', $ppFacts[0] ?? '', $ppShown);
        check(($ppShown[1] ?? null) === $ppLabel, "{$ppFormat}, {$ppCase}: the header names the date \"{$ppLabel}\"" . (($ppShown[1] ?? null) === $ppLabel ? '' : ', got ' . json_encode($ppShown[1] ?? null)));
        $ppFound = $ppBroken($ppModel, $ppTruth($ppVariant));
        check($ppFound === '', "{$ppFormat}, {$ppCase}: payee, account, date and amount belong together" . ($ppFound === '' ? '' : ': ' . $ppFound));
    }
}

// The UBL credit note is a document of its own: the money goes to the buyer, whatever it says.
check(GiroCode::transfer($ppReader->read($ppSample('ubl/maxRechnung_creditnote.xml'))) === null, 'UBL CreditNote: no transfer is offered');

// EXTENDED: a term over exactly the amount due is the whole, however it is written; one that cannot be read is not.
$ppExtended = static fn (string $amount): array => [$ppReader->read(strtr($ppCii, $ppCiiPart($amount))), $ppTruth(strtr($ppCii, $ppCiiPart($amount)))];
[$ppWholeTerm, $ppWholeTruth] = $ppExtended('1402.720');
check((GiroCode::transfer($ppWholeTerm)['amount'] ?? null) === '1402.72' && $ppBroken($ppWholeTerm, $ppWholeTruth) === '', 'EXTENDED: a term over the whole amount due keeps its transfer and its due date');
check(GiroCode::transfer($ppExtended('abc')[0]) === null, 'EXTENDED: a term with an amount that cannot be read offers no transfer');

// An assignment that leaves out the amount: whether the factor gets all of it is not known.
$ppEs = $ppSample('facturae/FA-2026-ES-042.xml');
$ppNoAmount = $ppReader->read(str_replace('</Batch>', $ppEsAssign('Factor Ejemplo S.A.', '')['</Batch>'], $ppEs));
check(GiroCode::transfer($ppNoAmount) === null && str_contains($ppPage($ppNoAmount), '<dt>Instalment due</dt>'), 'Facturae: a factor\'s instalment without an amount offers no transfer over the amount due');
check(str_contains($ppPage($ppNoAmount), $ppEsFactorIban), 'Facturae: the account of the factor is still shown as the file states it');
$ppNoName = $ppPage($ppReader->read(str_replace('</Batch>', $ppEsAssign(' ', '939.00')['</Batch>'], $ppEs)));
check(str_contains($ppNoName, '2027-01-15 939.00 ' . $ppEsFactorIban) && !str_contains($ppNoName, $ppEsIban) && !str_contains($ppNoName, 'class="transfer"') && !str_contains($ppNoName, 'class="girocode"'), 'Facturae: an assignment without a name shows its data, no rows to copy, no code and no account of the seller');

// A single instalment of the invoice itself below the amount due is listed with its amount.
$ppOwnPart = $ppPage($ppReader->read(str_replace('<InstallmentAmount>939.00', '<InstallmentAmount>500.00', $ppEs)));
check(str_contains($ppOwnPart, '<dt>Installment</dt><dd>2027-01-09 500.00</dd>'), 'Facturae: a single instalment below the amount due is listed with its amount');
check(!str_contains($ppPage($ppReader->read($ppEs)), '<dt>Installment</dt>'), 'Facturae: one over the whole amount is not listed twice');
