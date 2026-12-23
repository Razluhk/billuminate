<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Zirpi\Reader;

use OCA\Zirpi\Model\InvoiceModel;
use OCA\Zirpi\Model\Node;
use OCA\Zirpi\Service\Detector;
use OCA\Zirpi\Service\ReaderException;

/**
 * Reads an Italian FatturaPA (ordinary invoice, schema 1.2.x, FPR12 or
 * FPA12) into the EN 16931 model, so that the page, the key facts, the
 * GiroCode and the field numbers work as for XRechnung.
 *
 * The assignment of FatturaPA fields to EN 16931 terms follows the official
 * table of the Agenzia delle Entrate ("Technical rules for European
 * invoicing", v2.4, FatturaPA to EN 16931 direction). Where that table
 * concatenates several FatturaPA fields into one term, the same is done
 * here; where it marks a field as Italian only (EXT), the field goes into a
 * group of national details ("NAT"), shown under its Italian element name.
 * Nothing is computed that the invoice does not state, except the amount due
 * for payment, which FatturaPA states per instalment and EN 16931 as one sum.
 *
 * A file may hold several invoices (one FatturaElettronicaBody each) for the
 * same seller and buyer; each becomes a model of its own.
 */
final class FatturaPaReader {
    use XmlHelpers;

    /** XPath prefix of the invoice's elements (see XmlHelpers). */
    private const PREFIX = '';

    /** TipoDocumento => UNTDID 1001 (BT-3), after the official table; others are 380. */
    private const DOCUMENT_TYPES = ['TD02' => '386', 'TD03' => '386', 'TD04' => '381', 'TD05' => '383'];

    /** The blocks that name a document behind the invoice; each may carry its CUP and CIG. */
    private const RELATED_DOCUMENTS = ['DatiOrdineAcquisto', 'DatiContratto', 'DatiConvenzione', 'DatiRicezione', 'DatiFattureCollegate'];

    /**
     * ModalitaPagamento => UNTDID 4461 (BT-81) for the payment means that have
     * a clear counterpart; any other code is shown as it is.
     */
    private const PAYMENT_MEANS = [
        'MP01' => '10', 'MP02' => '20', 'MP03' => '20', 'MP05' => '30', 'MP08' => '48',
        'MP09' => '49', 'MP10' => '49', 'MP11' => '49', 'MP19' => '59', 'MP20' => '59', 'MP21' => '59',
    ];

    /** ModalitaPagamento as the schema names them, for the codes without a counterpart. */
    private const PAYMENT_MEANS_NAMES = [
        'MP04' => 'contanti presso Tesoreria', 'MP06' => 'vaglia cambiario', 'MP07' => 'bollettino bancario',
        'MP12' => 'RIBA', 'MP13' => 'MAV', 'MP14' => 'quietanza erario',
        'MP15' => 'giroconto su conti di contabilità speciale', 'MP16' => 'domiciliazione bancaria',
        'MP17' => 'domiciliazione postale', 'MP18' => 'bollettino di c/c postale',
        'MP22' => 'trattenuta su somme già riscosse', 'MP23' => 'PagoPA',
    ];

    /**
     * TipoDocumento of documents that ask nobody to pay the seller: the
     * buyer's integrazioni and autofatture (TD16 to TD20, TD28), the
     * issuer's own autofatture (TD21, TD27), extractions from a VAT
     * warehouse (TD22, TD23) and the notice of TD29.
     */
    private const SELF_ISSUED = ['TD16', 'TD17', 'TD18', 'TD19', 'TD20', 'TD21', 'TD22', 'TD23', 'TD27', 'TD28', 'TD29'];

    /** Natura (first part) => VAT category (BT-118), after the official table. */
    private const NATURE_CATEGORIES = [
        'N1' => 'Z', 'N2' => 'E', 'N3.1' => 'G', 'N3.2' => 'K', 'N3.3' => 'G', 'N3.4' => 'G',
        'N3.5' => 'G', 'N3.6' => 'K', 'N3' => 'G', 'N4' => 'E', 'N5' => 'E', 'N6' => 'AE',
    ];

    /**
     * Invoices per file. Each body repeats the header's parties on the page,
     * so the count bounds what one file can make the renderer write.
     */
    public const MAX_BODIES = 50;

    /** @return list<InvoiceModel> one model per invoice body, in file order */
    public function readAll(\DOMDocument $doc): array {
        $this->xpath = new \DOMXPath($doc);
        $root = $doc->documentElement;
        if ($root === null) {
            return [];
        }
        $header = $this->first('FatturaElettronicaHeader', $root);
        $bodies = $this->all('FatturaElettronicaBody', $root);
        if (count($bodies) > self::MAX_BODIES) {
            throw new ReaderException(ReaderException::TOO_LARGE, 'FatturaPA with more invoices than the reader accepts');
        }
        $models = [];
        // SoggettoEmittente CC: the buyer (cessionario / committente) issued it.
        $buyerIssued = $this->text('SoggettoEmittente', $header) === 'CC';
        foreach ($bodies as $body) {
            $type = $this->text('DatiGenerali/DatiGeneraliDocumento/TipoDocumento', $body);
            $selfBilled = $buyerIssued || in_array($type, self::SELF_ISSUED, true);
            $invoice = new Node('invoice', 'invoice', null, [], $this->invoice($header, $body, $root, $selfBilled));
            $instalments = $this->all('DatiPagamento/DettaglioPagamento', $body);
            $models[] = new InvoiceModel(
                Detector::FATTURAPA,
                $invoice,
                $selfBilled,
                count($instalments) > 1,
                // Instalments, one of them without a readable amount: the sum
                // due is not known (see totals).
                dueUnclear: $instalments !== [] && $invoice->value('BG-22/BT-115') === null,
            );
        }
        return $models;
    }

    /** @return list<Node> */
    private function invoice(?\DOMElement $header, \DOMElement $body, \DOMElement $root, bool $selfBilled): array {
        $doc = $this->first('DatiGenerali/DatiGeneraliDocumento', $body);
        $general = $this->first('DatiGenerali', $body);
        $type = $this->text('TipoDocumento', $doc);
        $out = [];
        $this->leaf($out, 'BT-1', $this->text('Numero', $doc));
        $this->leaf($out, 'BT-2', $this->date('Data', $doc));
        // A self-billed invoice is 389; credit notes and advance invoices keep their code.
        $this->leaf($out, 'BT-3', $type === null ? null : (self::DOCUMENT_TYPES[$type] ?? ($selfBilled ? '389' : '380')));
        $this->leaf($out, 'BT-5', $this->text('Divisa', $doc));

        // Every due date of the instalments, kept together as CII writes them
        // (";"), so that no single date stands for the whole sum.
        $dates = array_values(array_unique(array_filter(array_map(
            fn (\DOMElement $e): ?string => $this->date('DataScadenzaPagamento', $e),
            $this->all('DatiPagamento/DettaglioPagamento', $body),
        ))));
        $this->leaf($out, 'BT-9', $dates === [] ? null : implode(';', $dates));
        // One invoice may cover several orders, contracts and delivery notes.
        $this->leaf($out, 'BT-10', $this->references(['DatiOrdineAcquisto'], 'CodiceCommessaConvenzione', $general));
        $this->leaf($out, 'BT-11', $this->references(self::RELATED_DOCUMENTS, 'CodiceCUP', $general));
        $this->leaf($out, 'BT-12', $this->references(['DatiContratto'], 'IdDocumento', $general));
        $this->leaf($out, 'BT-13', $this->references(['DatiOrdineAcquisto'], 'IdDocumento', $general));
        $this->leaf($out, 'BT-15', $this->references(['DatiRicezione'], 'IdDocumento', $general));
        $this->leaf($out, 'BT-16', $this->references(['DatiDDT'], 'NumeroDDT', $general));
        $this->leaf($out, 'BT-17', $this->references(self::RELATED_DOCUMENTS, 'CodiceCIG', $general));
        $this->leaf($out, 'BT-18', $this->references(['DatiConvenzione'], 'IdDocumento', $general));
        $this->leaf($out, 'BT-19', $this->text('CedentePrestatore/RiferimentoAmministrazione', $header));

        $terms = $this->join([
            $this->text('DatiPagamento/CondizioniPagamento', $body),
            $this->text('DatiPagamento/DettaglioPagamento/GiorniTerminiPagamento', $body),
        ], ' ');
        $this->leaf($out, 'BT-20', $terms);

        foreach ($this->all('Causale', $doc) as $note) {
            $out[] = new Node('BG-1', 'INVOICE_NOTE', null, [], [new Node('BT-22', 'Invoice_note', trim($note->textContent))]);
        }
        $out[] = new Node('BG-2', 'PROCESS_CONTROL', null, [], [
            new Node('BT-24', 'Specification_identifier', $root->getAttribute('versione') ?: '1.2'),
        ]);
        foreach ($this->all('DatiFattureCollegate', $general) as $preceding) {
            $children = [];
            $this->leaf($children, 'BT-25', $this->text('IdDocumento', $preceding));
            $this->leaf($children, 'BT-26', $this->date('Data', $preceding));
            if ($children !== []) {
                $out[] = new Node('BG-3', 'PRECEDING_INVOICE_REFERENCE', null, [], $children);
            }
        }

        $this->group($out, 'BG-4', $this->party($this->first('CedentePrestatore', $header), 'seller'));
        $this->group($out, 'BG-7', $this->party($this->first('CessionarioCommittente', $header), 'buyer'));
        $this->group($out, 'BG-11', $this->representative($this->first('RappresentanteFiscale', $header)));
        $this->group($out, 'BG-13', $this->delivery($this->first('DatiTrasporto', $general)));
        // A beneficiary other than the seller (an assignee, a factor) is the
        // payee: the payment code names who owns the account it fills in.
        $sellerName = $this->name($this->first('CedentePrestatore/DatiAnagrafici/Anagrafica', $header));
        $beneficiaries = array_values(array_unique(array_filter(array_map(
            fn (\DOMElement $e): string => trim($e->textContent),
            $this->all('DatiPagamento/DettaglioPagamento/Beneficiario', $body),
        ))));
        if (count($beneficiaries) === 1 && $beneficiaries[0] !== $sellerName) {
            $this->group($out, 'BG-10', [new Node('BT-59', 'BT-59', $beneficiaries[0])]);
        }

        foreach ($this->all('DatiPagamento/DettaglioPagamento', $body) as $instalment) {
            $this->group($out, 'BG-16', $this->payment($instalment));
        }
        $this->charges($out, $doc);
        $this->group($out, 'BG-22', $this->totals($doc, $body));
        foreach ($this->all('DatiBeniServizi/DatiRiepilogo', $body) as $summary) {
            $this->group($out, 'BG-23', $this->vat($summary));
        }
        foreach ($this->all('Allegati', $body) as $attachment) {
            $this->group($out, 'BG-24', $this->attachment($attachment));
        }
        foreach ($this->all('DatiBeniServizi/DettaglioLinee', $body) as $line) {
            $this->group($out, 'BG-25', $this->line($line));
        }
        $this->group($out, 'NAT', $this->national($header, $doc, $root, $type, $body));
        return $out;
    }

    /** @return list<Node> seller (BG-4) or buyer (BG-7) */
    private function party(?\DOMElement $party, string $role): array {
        if ($party === null) {
            return [];
        }
        $seller = $role === 'seller';
        $ids = $seller
            ? ['name' => 'BT-27', 'id' => 'BT-29', 'legal' => 'BT-30', 'vat' => 'BT-31', 'address' => 'BG-5', 'contact' => 'BG-6']
            : ['name' => 'BT-44', 'id' => 'BT-46', 'legal' => 'BT-47', 'vat' => 'BT-48', 'address' => 'BG-8', 'contact' => 'BG-9'];
        $data = $this->first('DatiAnagrafici', $party);
        $out = [];
        $this->leaf($out, $ids['name'], $this->name($this->first('Anagrafica', $data)));
        $eori = $this->text('Anagrafica/CodEORI', $data);
        if ($eori !== null) {
            $out[] = new Node($ids['id'], 'identifier', 'EORI:' . $eori);
        }
        if ($seller) {
            $rea = $this->join([$this->text('IscrizioneREA/Ufficio', $party), $this->text('IscrizioneREA/NumeroREA', $party)], '-');
            if ($rea !== null) {
                $out[] = new Node('BT-29', 'identifier', 'REA:' . $rea);
            }
            $register = $this->join([$this->text('AlboProfessionale', $data), $this->text('NumeroIscrizioneAlbo', $data), $this->text('DataIscrizioneAlbo', $data)], ' ');
            if ($register !== null) {
                $out[] = new Node('BT-29', 'identifier', $register);
            }
        }
        $this->leaf($out, $ids['legal'], $this->text('CodiceFiscale', $data));
        $this->leaf($out, $ids['vat'], $this->join([$this->text('IdFiscaleIVA/IdPaese', $data), $this->text('IdFiscaleIVA/IdCodice', $data)], ''));
        if ($seller) {
            $this->leaf($out, 'BT-33', $this->join([
                $this->text('IscrizioneREA/CapitaleSociale', $party),
                $this->text('IscrizioneREA/SocioUnico', $party),
                $this->text('IscrizioneREA/StatoLiquidazione', $party),
            ], ' '));
        } else {
            $this->leaf($out, 'BT-49', $this->codiceDestinatario($party) ?? $this->text('../DatiTrasmissione/PECDestinatario', $party));
        }
        $this->group($out, $ids['address'], $this->address($this->first('Sede', $party), $seller ? 'seller' : 'buyer'));
        if ($seller) {
            $contact = [];
            $this->leaf($contact, 'BT-42', $this->text('Contatti/Telefono', $party));
            $this->leaf($contact, 'BT-43', $this->text('Contatti/Email', $party));
            $this->group($out, 'BG-6', $contact);
        }
        return $out;
    }

    /** The SdI recipient code, unless it is the placeholder for "by PEC" (0000000). */
    private function codiceDestinatario(\DOMElement $buyer): ?string {
        $code = $this->text('../DatiTrasmissione/CodiceDestinatario', $buyer);
        return $code === null || trim($code, '0') === '' ? null : $code;
    }

    /** @return list<Node> */
    private function address(?\DOMElement $place, string $role): array {
        if ($place === null) {
            return [];
        }
        $ids = [
            'seller' => ['BT-35', 'BT-36', 'BT-37', 'BT-38', 'BT-39', 'BT-40'],
            'buyer' => ['BT-50', 'BT-51', 'BT-52', 'BT-53', 'BT-54', 'BT-55'],
            'delivery' => ['BT-75', 'BT-76', 'BT-77', 'BT-78', 'BT-79', 'BT-80'],
        ][$role];
        $out = [];
        foreach (['Indirizzo', 'NumeroCivico', 'Comune', 'CAP', 'Provincia', 'Nazione'] as $i => $field) {
            $this->leaf($out, $ids[$i], $this->text($field, $place));
        }
        return $out;
    }

    /** @return list<Node> */
    private function representative(?\DOMElement $rep): array {
        if ($rep === null) {
            return [];
        }
        $data = $this->first('DatiAnagrafici', $rep);
        $out = [];
        $this->leaf($out, 'BT-62', $this->name($this->first('Anagrafica', $data)));
        $this->leaf($out, 'BT-63', $this->join([$this->text('IdFiscaleIVA/IdPaese', $data), $this->text('IdFiscaleIVA/IdCodice', $data)], ''));
        return $out;
    }

    /** @return list<Node> */
    private function delivery(?\DOMElement $transport): array {
        if ($transport === null) {
            return [];
        }
        $out = [];
        $this->leaf($out, 'BT-72', $this->date('DataOraConsegna', $transport));
        $this->group($out, 'BG-15', $this->address($this->first('IndirizzoResa', $transport), 'delivery'));
        return $out;
    }

    /** @return list<Node> one instalment (DettaglioPagamento) as payment instructions */
    private function payment(\DOMElement $instalment): array {
        $out = [];
        $mode = $this->text('ModalitaPagamento', $instalment);
        $this->leaf($out, 'BT-81', $mode === null ? null : (self::PAYMENT_MEANS[$mode] ?? null));
        $this->leaf($out, 'BT-82', $mode !== null && !isset(self::PAYMENT_MEANS[$mode]) ? $this->join([$mode, self::PAYMENT_MEANS_NAMES[$mode] ?? null], ' ') : null);
        $this->leaf($out, 'BT-83', $this->text('CodicePagamento', $instalment));
        $account = [];
        $this->leaf($account, 'BT-84', $this->text('IBAN', $instalment));
        $this->leaf($account, 'BT-85', $this->text('Beneficiario', $instalment));
        $this->leaf($account, 'BT-86', $this->text('BIC', $instalment));
        $this->group($out, 'BG-17', $account);
        return $out;
    }

    /**
     * What the repeatable blocks give for one element, each value once.
     *
     * @param list<string> $blocks
     */
    private function references(array $blocks, string $element, ?\DOMElement $general): ?string {
        $values = [];
        foreach ($blocks as $block) {
            foreach ($this->all($block . '/' . $element, $general) as $found) {
                $values[] = trim($found->textContent);
            }
        }
        return $this->join(array_values(array_unique($values)), ', ');
    }

    /**
     * Stamp duty (DatiBollo) and pension fund contributions (DatiCassaPrevidenziale)
     * as document level charges (BG-21), as the official table assigns them,
     * and the discounts and surcharges on the whole invoice (ScontoMaggiorazione),
     * which that table keeps as an extension, as BG-20 and BG-21.
     *
     * @param list<Node> $out
     */
    private function charges(array &$out, ?\DOMElement $doc): void {
        $stamp = $this->first('DatiBollo', $doc);
        if ($stamp !== null) {
            $charge = [];
            $this->leaf($charge, 'BT-99', $this->text('ImportoBollo', $stamp));
            $this->leaf($charge, 'BT-104', 'Bollo');
            $this->group($out, 'BG-21', $charge);
        }
        foreach ($this->all('DatiCassaPrevidenziale', $doc) as $fund) {
            $charge = [];
            $this->leaf($charge, 'BT-99', $this->text('ImportoContributoCassa', $fund));
            $this->leaf($charge, 'BT-100', $this->text('ImponibileCassa', $fund));
            $this->leaf($charge, 'BT-101', $this->text('AlCassa', $fund));
            $this->leaf($charge, 'BT-103', $this->text('AliquotaIVA', $fund));
            $this->leaf($charge, 'BT-104', $this->join([$this->text('TipoCassa', $fund), $this->text('Natura', $fund)], ' '));
            $this->group($out, 'BG-21', $charge);
        }
        foreach ($this->all('ScontoMaggiorazione', $doc) as $adjust) {
            $isCharge = $this->text('Tipo', $adjust) === 'MG';
            $adjustment = [];
            $this->leaf($adjustment, $isCharge ? 'BT-99' : 'BT-92', $this->text('Importo', $adjust));
            $this->leaf($adjustment, $isCharge ? 'BT-101' : 'BT-94', $this->text('Percentuale', $adjust));
            $this->leaf($adjustment, $isCharge ? 'BT-104' : 'BT-97', $isCharge ? 'Maggiorazione' : 'Sconto');
            $this->group($out, $isCharge ? 'BG-21' : 'BG-20', $adjustment);
        }
    }

    /** @return list<Node> */
    private function totals(?\DOMElement $doc, \DOMElement $body): array {
        $out = [];
        $this->leaf($out, 'BT-112', $this->text('ImportoTotaleDocumento', $doc));
        $this->leaf($out, 'BT-114', $this->text('Arrotondamento', $doc));
        // The amount due is the sum of the instalments; one without a
        // readable amount leaves it unknown rather than smaller.
        $amounts = [];
        foreach ($this->all('DatiPagamento/DettaglioPagamento', $body) as $instalment) {
            $amount = $this->text('ImportoPagamento', $instalment);
            if ($amount === null) {
                $amounts = null;
                break;
            }
            $amounts[] = $amount;
        }
        $this->leaf($out, 'BT-115', $amounts === null ? null : DecimalAmount::sum($amounts));
        return $out;
    }

    /** @return list<Node> one VAT summary (DatiRiepilogo) */
    private function vat(\DOMElement $summary): array {
        $out = [];
        $rate = $this->text('AliquotaIVA', $summary);
        $nature = $this->text('Natura', $summary);
        $this->leaf($out, 'BT-116', $this->text('ImponibileImporto', $summary));
        $this->leaf($out, 'BT-117', $this->text('Imposta', $summary));
        $this->leaf($out, 'BT-118', $this->category($nature, $rate));
        $this->leaf($out, 'BT-119', $rate);
        $this->leaf($out, 'BT-120', $this->join([$nature, $this->text('RiferimentoNormativo', $summary)], ' '));
        return $out;
    }

    /** @return list<Node> */
    private function attachment(\DOMElement $attachment): array {
        $out = [];
        $this->leaf($out, 'BT-122', $this->text('NomeAttachment', $attachment));
        $this->leaf($out, 'BT-123', $this->text('DescrizioneAttachment', $attachment));
        $content = $this->text('Attachment', $attachment);
        if ($content !== null) {
            $attrs = ['filename' => (string)$this->text('NomeAttachment', $attachment)];
            $format = $this->text('FormatoAttachment', $attachment);
            if ($format !== null) {
                $attrs['mime_code'] = $format;
            }
            $out[] = new Node('BT-125', 'Attached_document', $content, $attrs);
        }
        return $out;
    }

    /** @return list<Node> one invoice line (DettaglioLinee) */
    private function line(\DOMElement $line): array {
        $out = [];
        $this->leaf($out, 'BT-126', $this->text('NumeroLinea', $line));
        $this->leaf($out, 'BT-129', $this->text('Quantita', $line));
        $this->leaf($out, 'BT-130', $this->text('UnitaMisura', $line));
        $this->leaf($out, 'BT-131', $this->text('PrezzoTotale', $line));
        $this->leaf($out, 'BT-133', $this->text('RiferimentoAmministrazione', $line));
        $period = [];
        $this->leaf($period, 'BT-134', $this->date('DataInizioPeriodo', $line));
        $this->leaf($period, 'BT-135', $this->date('DataFinePeriodo', $line));
        $this->group($out, 'BG-26', $period);
        foreach ($this->all('ScontoMaggiorazione', $line) as $adjust) {
            $isCharge = $this->text('Tipo', $adjust) === 'MG';
            $adjustment = [];
            $this->leaf($adjustment, $isCharge ? 'BT-141' : 'BT-136', $this->text('Importo', $adjust));
            $this->leaf($adjustment, $isCharge ? 'BT-143' : 'BT-138', $this->text('Percentuale', $adjust));
            $this->group($out, $isCharge ? 'BG-28' : 'BG-27', $adjustment);
        }
        $price = [];
        $this->leaf($price, 'BT-146', $this->text('PrezzoUnitario', $line));
        $this->group($out, 'BG-29', $price);
        $rate = $this->text('AliquotaIVA', $line);
        $vat = [];
        $this->leaf($vat, 'BT-151', $this->category($this->text('Natura', $line), $rate));
        $this->leaf($vat, 'BT-152', $rate);
        $this->group($out, 'BG-30', $vat);

        $item = [];
        $this->leaf($item, 'BT-153', $this->text('Descrizione', $line));
        foreach ($this->all('CodiceArticolo', $line) as $code) {
            $value = $this->text('CodiceValore', $code);
            if ($value !== null) {
                $scheme = $this->text('CodiceTipo', $code);
                $item[] = new Node('BT-155', 'Item_Sellers_identifier', $value, $scheme === null ? [] : ['scheme_identifier' => $scheme]);
            }
        }
        $attributes = [];
        $kind = $this->text('TipoCessionePrestazione', $line);
        if ($kind !== null) {
            $attributes[] = ['TipoCessionePrestazione', $kind];
        }
        if ($this->text('Ritenuta', $line) !== null) {
            $attributes[] = ['Ritenuta', (string)$this->text('Ritenuta', $line)];
        }
        if ($this->text('Natura', $line) !== null) {
            $attributes[] = ['Natura', (string)$this->text('Natura', $line)];
        }
        foreach ($this->all('AltriDatiGestionali', $line) as $other) {
            $attributes[] = [
                (string)$this->text('TipoDato', $other),
                (string)$this->join([$this->text('RiferimentoTesto', $other), $this->text('RiferimentoNumero', $other), $this->text('RiferimentoData', $other)], ' '),
            ];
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
     * The Italian fields without an EN 16931 term, under their element name.
     *
     * @return list<Node>
     */
    private function national(?\DOMElement $header, ?\DOMElement $doc, \DOMElement $root, ?string $type, \DOMElement $body): array {
        $rows = [
            ['FormatoTrasmissione', $this->text('DatiTrasmissione/FormatoTrasmissione', $header)],
            ['TipoDocumento', $type],
            ['RegimeFiscale', $this->text('CedentePrestatore/DatiAnagrafici/RegimeFiscale', $header)],
            ['CodiceDestinatario', $this->text('DatiTrasmissione/CodiceDestinatario', $header)],
            ['PECDestinatario', $this->text('DatiTrasmissione/PECDestinatario', $header)],
            ['Art73', $this->text('Art73', $doc)],
        ];
        foreach ($this->all('DatiRitenuta', $doc) as $tax) {
            $rows[] = ['DatiRitenuta', $this->join([
                $this->text('TipoRitenuta', $tax), $this->text('ImportoRitenuta', $tax),
                $this->text('AliquotaRitenuta', $tax) === null ? null : $this->text('AliquotaRitenuta', $tax) . ' %',
                $this->text('CausalePagamento', $tax),
            ], ' ')];
        }
        $rows[] = ['BolloVirtuale', $this->text('DatiBollo/BolloVirtuale', $doc)];
        // When the VAT is due: D deferred, S split payment (scissione dei
        // pagamenti: a public buyer pays the VAT to the treasury, so the
        // amount to pay is the net amount). I, immediate, is the default.
        $due = array_values(array_unique(array_filter(
            array_map(fn (\DOMElement $e): string => trim($e->textContent), $this->all('DatiBeniServizi/DatiRiepilogo/EsigibilitaIVA', $body)),
            static fn (string $v): bool => $v !== '' && $v !== 'I',
        )));
        $rows[] = ['EsigibilitaIVA', implode(', ', $due)];
        // Instalments with their amounts: EN 16931 has a due date per
        // instalment, but no amount.
        $instalments = $this->all('DatiPagamento/DettaglioPagamento', $body);
        if (count($instalments) > 1) {
            foreach ($instalments as $instalment) {
                $mode = $this->text('ModalitaPagamento', $instalment);
                $rows[] = ['DettaglioPagamento', $this->join([
                    $this->text('DataScadenzaPagamento', $instalment),
                    $this->text('ImportoPagamento', $instalment),
                    $mode === null ? null : $this->join([$mode, self::PAYMENT_MEANS_NAMES[$mode] ?? null], ' '),
                ], ' ')];
            }
        }
        $out = [];
        foreach ($rows as [$name, $value]) {
            if ($value !== null && $value !== '') {
                $out[] = new Node('NAT-ROW', $name, $value);
            }
        }
        return $out;
    }

    /** VAT category of a rate and an optional Natura code. */
    private function category(?string $nature, ?string $rate): ?string {
        if ($nature !== null && $nature !== '') {
            return self::NATURE_CATEGORIES[$nature] ?? self::NATURE_CATEGORIES[substr($nature, 0, 2)] ?? null;
        }
        return $rate === null ? null : 'S';
    }

    /** Denominazione, or Titolo Nome Cognome of a person. */
    private function name(?\DOMElement $registry): ?string {
        if ($registry === null) {
            return null;
        }
        return $this->text('Denominazione', $registry)
            ?? $this->join([$this->text('Titolo', $registry), $this->text('Nome', $registry), $this->text('Cognome', $registry)], ' ');
    }
}
