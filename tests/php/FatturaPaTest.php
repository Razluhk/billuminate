<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

use OCA\Billuminate\Model\InvoiceModel;
use OCA\Billuminate\Model\Node;
use OCA\Billuminate\Reader\DecimalAmount;
use OCA\Billuminate\Reader\FatturaPaReader;
use OCA\Billuminate\Service\Detector;
use OCA\Billuminate\Payment\GiroCode;
use OCA\Billuminate\Service\HtmlRenderer;
use OCA\Billuminate\Service\InvoiceReader;
use OCA\Billuminate\Service\InvoiceSource;
use OCA\Billuminate\Service\OutputGuard;
use OCA\Billuminate\Service\Pkcs7;
use OCA\Billuminate\Service\Translator;

$fpReader = new InvoiceReader();
$fpGuard = new OutputGuard();
$fpEnglish = Translator::english();

// Every value the reader takes from an official example also appears in the
// text the official stylesheet of the Agenzia delle Entrate makes of it.
$fpMissing = [];
$fpCount = 0;
foreach (glob(TESTS_ROOT . '/fixtures/fatturapa/*.xml') as $file) {
    $name = basename($file, '.xml');
    $golden = (string)file_get_contents(TESTS_ROOT . "/golden/fatturapa/{$name}.txt");
    $models = $fpReader->readAll((string)file_get_contents($file));
    $fpGuard->check((new HtmlRenderer($fpEnglish))->renderAll($models, ['name' => basename($file)], 'light'));
    foreach ($models as $model) {
        $fpCount++;
        $walk = static function (Node $node) use (&$walk, &$fpMissing, $golden, $name): void {
            foreach ($node->children as $child) {
                $walk($child);
            }
            // Leaves the reader takes over unchanged; mapped codes, joined
            // values and the computed sum are checked by the cases below.
            $copied = !in_array($node->id, ['invoice', 'BT-3', 'BT-20', 'BT-24', 'BT-72', 'BT-31', 'BT-48', 'BT-81', 'BT-115', 'BT-118', 'BT-151', 'BT-125', 'BT-160'], true)
                && !str_starts_with($node->id, 'BG') && $node->id !== 'NAT';
            if ($copied && $node->value !== null && !str_contains($golden, $node->value)) {
                $fpMissing[] = "{$name} {$node->id}={$node->value}";
            }
        };
        $walk($model->root);
    }
}
check($fpCount === 8, "the six official examples hold eight invoices (got {$fpCount})");
check($fpMissing === [], 'every copied value appears in the official stylesheet output' . ($fpMissing === [] ? '' : ': ' . implode('; ', array_slice($fpMissing, 0, 6))));

// A business invoice with two bodies: two models, the same parties.
$fpr03 = $fpReader->readAll((string)file_get_contents(TESTS_ROOT . '/fixtures/fatturapa/IT01234567890_FPR03.xml'));
check(count($fpr03) === 2 && $fpr03[0]->value('BT-1') === '123' && $fpr03[1]->value('BT-1') === '456', 'FPR03 holds invoices 123 and 456');
check($fpr03[1]->value('BG-4/BT-27') === "SOCIETA' ALPHA SRL" && $fpr03[1]->value('BG-7/BT-44') === 'BETA GAMMA', 'every body carries the seller and buyer of the header');
check($fpr03[0]->format === Detector::FATTURAPA && $fpr03[0]->value('BT-3') === '380' && $fpr03[0]->value('BT-5') === 'EUR', 'format, document type TD01 as 380, currency');
check($fpr03[0]->value('BG-22/BT-115') === '32.95', 'the amount due is the instalment amount');
check($fpr03[0]->value('BG-4/BT-31') === 'IT01234567890', 'seller VAT id is country plus code');
$fpa01 = $fpReader->read((string)file_get_contents(TESTS_ROOT . '/fixtures/fatturapa/IT01234567890_FPA01.xml'));
// The official stylesheet does not show DataOraConsegna (2017-01-10T16:46:12.000+02:00 in the file).
check($fpa01->value('BG-13/BT-72') === '2017-01-10', 'the delivery date is the date part of DataOraConsegna');

// The page: both invoices, the second with its own anchors, Italian details.
$fpPage = (new HtmlRenderer($fpEnglish))->renderAll($fpr03, ['name' => 'IT01234567890_FPR03.xml'], 'light');
check(substr_count($fpPage, '<div class="invoice">') === 2 && str_contains($fpPage, 'id="overview-2"') && str_contains($fpPage, 'href="#lines-2"'), 'two invoices on one page, each with its own anchors');
check(str_contains($fpPage, 'Invoice 2 of 2 in this file') && str_contains($fpPage, 'FatturaPA, FPR12'), 'the page says which invoice of the file it is and names the format');
check(str_contains($fpPage, '<dt>RegimeFiscale</dt><dd>RF01</dd>') && str_contains($fpPage, '<dt>TipoDocumento</dt><dd>TD01</dd>'), 'Italian details under their element names');

// Mapped codes, sums and the GiroCode, on a small hand-made invoice.
$fpXml = static fn (string $body): string => '<?xml version="1.0" encoding="UTF-8"?>'
    . '<p:FatturaElettronica versione="FPR12" xmlns:p="http://ivaservizi.agenziaentrate.gov.it/docs/xsd/fatture/v1.2">'
    . '<FatturaElettronicaHeader><DatiTrasmissione><CodiceDestinatario>0000000</CodiceDestinatario></DatiTrasmissione>'
    . '<CedentePrestatore><DatiAnagrafici><IdFiscaleIVA><IdPaese>IT</IdPaese><IdCodice>01234567890</IdCodice></IdFiscaleIVA>'
    . '<Anagrafica><Nome>Mario</Nome><Cognome>Rossi</Cognome></Anagrafica><RegimeFiscale>RF19</RegimeFiscale></DatiAnagrafici>'
    . '<Sede><Indirizzo>Via Roma</Indirizzo><CAP>00100</CAP><Comune>Roma</Comune><Nazione>IT</Nazione></Sede></CedentePrestatore>'
    . '<CessionarioCommittente><DatiAnagrafici><CodiceFiscale>RSSMRA80A01H501U</CodiceFiscale><Anagrafica><Denominazione>Beta Srl</Denominazione></Anagrafica></DatiAnagrafici>'
    . '<Sede><Indirizzo>Via Milano</Indirizzo><CAP>20100</CAP><Comune>Milano</Comune><Nazione>IT</Nazione></Sede></CessionarioCommittente>'
    . '</FatturaElettronicaHeader><FatturaElettronicaBody>' . $body . '</FatturaElettronicaBody></p:FatturaElettronica>';
$fpCredit = $fpReader->read($fpXml('<DatiGenerali><DatiGeneraliDocumento><TipoDocumento>TD04</TipoDocumento><Divisa>EUR</Divisa><Data>2026-12-01</Data><Numero>NC-7</Numero></DatiGeneraliDocumento></DatiGenerali>'
    . '<DatiBeniServizi><DettaglioLinee><NumeroLinea>1</NumeroLinea><Descrizione>Reso</Descrizione><PrezzoUnitario>100.00</PrezzoUnitario><PrezzoTotale>100.00</PrezzoTotale><AliquotaIVA>0.00</AliquotaIVA><Natura>N3.2</Natura></DettaglioLinee>'
    . '<DatiRiepilogo><AliquotaIVA>0.00</AliquotaIVA><Natura>N3.2</Natura><ImponibileImporto>100.00</ImponibileImporto><Imposta>0.00</Imposta><RiferimentoNormativo>Art. 41</RiferimentoNormativo></DatiRiepilogo></DatiBeniServizi>'
    . '<DatiPagamento><CondizioniPagamento>TP01</CondizioniPagamento>'
    . '<DettaglioPagamento><ModalitaPagamento>MP05</ModalitaPagamento><ImportoPagamento>60.10</ImportoPagamento><IBAN>IT60X0542811101000000123456</IBAN></DettaglioPagamento>'
    . '<DettaglioPagamento><ModalitaPagamento>MP05</ModalitaPagamento><ImportoPagamento>39.9</ImportoPagamento><IBAN>IT60X0542811101000000123456</IBAN></DettaglioPagamento></DatiPagamento>'));
check($fpCredit->value('BT-3') === '381', 'TD04 is a credit note (381)');
check($fpCredit->value('BG-4/BT-27') === 'Mario Rossi' && $fpCredit->value('BG-7/BT-47') === 'RSSMRA80A01H501U', 'a person as seller, the buyer tax code as legal id');
check($fpCredit->value('BG-23/BT-118') === 'K' && $fpCredit->value('BG-23/BT-120') === 'N3.2 Art. 41' && $fpCredit->value('BG-25/BG-30/BT-151') === 'K', 'Natura N3.2 is an intra-community supply (K), with its legal reference');
check($fpCredit->value('BG-22/BT-115') === '100.00', 'the amount due is the exact sum of the instalments');
check($fpCredit->value('BG-16/BT-81') === '30' && count($fpCredit->all('BG-16')) === 2, 'MP05 is a credit transfer, one payment instruction per instalment');
check($fpCredit->value('BG-7/BT-49') === null, 'the placeholder recipient code 0000000 is no electronic address');
$fpGiro = GiroCode::fromInvoice($fpCredit);
// Spec change 2026-12-17: a credit note asks for no transfer, and a code over
// the sum of several instalments would pay them all at once on the first date.
check($fpGiro === null, 'no GiroCode for a credit note with instalments');
$fpOrdinary = static fn (string $payments): string => $fpXml('<DatiGenerali><DatiGeneraliDocumento><TipoDocumento>TD01</TipoDocumento><Divisa>EUR</Divisa><Data>2026-12-01</Data><Numero>FT-8</Numero></DatiGeneraliDocumento></DatiGenerali>'
    . '<DatiBeniServizi><DettaglioLinee><NumeroLinea>1</NumeroLinea><Descrizione>Servizio</Descrizione><PrezzoUnitario>100.00</PrezzoUnitario><PrezzoTotale>100.00</PrezzoTotale><AliquotaIVA>0.00</AliquotaIVA><Natura>N3.2</Natura></DettaglioLinee>'
    . '<DatiRiepilogo><AliquotaIVA>0.00</AliquotaIVA><Natura>N3.2</Natura><ImponibileImporto>100.00</ImponibileImporto><Imposta>0.00</Imposta><RiferimentoNormativo>Art. 41</RiferimentoNormativo></DatiRiepilogo></DatiBeniServizi>'
    . '<DatiPagamento><CondizioniPagamento>TP01</CondizioniPagamento>' . $payments . '</DatiPagamento>');
$instalment = static fn (string $amount, string $date): string => '<DettaglioPagamento><ModalitaPagamento>MP05</ModalitaPagamento><DataScadenzaPagamento>' . $date . '</DataScadenzaPagamento><ImportoPagamento>' . $amount . '</ImportoPagamento><IBAN>IT60X0542811101000000123456</IBAN></DettaglioPagamento>';
check(GiroCode::fromInvoice($fpReader->read($fpOrdinary($instalment('60.10', '2027-01-15') . $instalment('39.90', '2027-02-15')))) === null, 'no GiroCode over the sum of two instalments');
$single = GiroCode::fromInvoice($fpReader->read($fpOrdinary($instalment('100.00', '2027-01-15'))));
check(($single['iban'] ?? null) === 'IT60X0542811101000000123456' && ($single['amount'] ?? null) === '100.00', 'one instalment keeps its GiroCode');
check(str_contains((new HtmlRenderer($fpEnglish))->render($fpCredit, ['name' => 'x.xml'], 'light'), '<title>Credit note NC-7</title>'), 'the page calls a TD04 a credit note');

// Exact decimal sums, without floating point.
check(DecimalAmount::sum(['0.1', '0.2']) === '0.3' && DecimalAmount::sum(['-1.50', '1']) === '-0.50' && DecimalAmount::sum([]) === null, 'decimal sums are exact');

// Detection: a FatturaPA root is recognised, other Italian roots are not.
$fpDetector = new Detector();
check($fpDetector->detect('<p:FatturaElettronica xmlns:p="http://ivaservizi.agenziaentrate.gov.it/docs/xsd/fatture/v1.2" versione="FPR12"/>') === Detector::FATTURAPA, 'FatturaElettronica is detected');
check($fpDetector->detect('<p:FatturaElettronicaSemplificata xmlns:p="http://ivaservizi.agenziaentrate.gov.it/docs/xsd/fatture/v1.0"/>') === Detector::NONE, 'the simplified invoice is not offered yet');

// Bounds: at most MAX_BODIES invoices per file, and one line budget per page.
$fpBody = '<FatturaElettronicaBody><DatiGenerali><DatiGeneraliDocumento><TipoDocumento>TD01</TipoDocumento><Divisa>EUR</Divisa><Data>2026-12-01</Data><Numero>X</Numero></DatiGeneraliDocumento></DatiGenerali>'
    . '<DatiBeniServizi>' . str_repeat('<DettaglioLinee><NumeroLinea>1</NumeroLinea><Descrizione>A</Descrizione><PrezzoUnitario>1.00</PrezzoUnitario><PrezzoTotale>1.00</PrezzoTotale><AliquotaIVA>22.00</AliquotaIVA></DettaglioLinee>', 120)
    . '</DatiBeniServizi></FatturaElettronicaBody>';
$fpMany = static fn (int $n): string => '<p:FatturaElettronica versione="FPR12" xmlns:p="http://ivaservizi.agenziaentrate.gov.it/docs/xsd/fatture/v1.2"><FatturaElettronicaHeader/>' . str_repeat($fpBody, $n) . '</p:FatturaElettronica>';
check(reasonOf(fn () => $fpReader->readAll($fpMany(FatturaPaReader::MAX_BODIES + 1))) === 'too_large', 'more than MAX_BODIES invoices in one file are refused');
$fpFifty = $fpReader->readAll($fpMany(FatturaPaReader::MAX_BODIES));
$fpBig = (new HtmlRenderer($fpEnglish))->renderAll($fpFifty, ['name' => 'x.xml'], 'light');
check(count($fpFifty) === 50 && substr_count($fpBig, '<tr class="line') === HtmlRenderer::MAX_LINES, 'fifty invoices of 120 lines show MAX_LINES lines in total');

// Signed invoices (.p7m): the content comes out of DER, BER (indefinite
// lengths, chunks), PEM and plain base64, byte for byte.
$fpPlain = (string)file_get_contents(TESTS_ROOT . '/fixtures/fatturapa/IT01234567890_FPR01.xml');
foreach (['', '-ber', '-pem', '-base64'] as $variant) {
    $signed = (string)file_get_contents(TESTS_ROOT . "/fixtures/fatturapa/signed/IT01234567890_FPR01{$variant}.xml.p7m");
    check(Pkcs7::content($signed, 1 << 20) === $fpPlain, "the signed content comes out of the {$variant} envelope unchanged");
}
$fpSource = new InvoiceSource();
$fpSigned = (string)file_get_contents(TESTS_ROOT . '/fixtures/fatturapa/signed/IT01234567890_FPR01-ber.xml.p7m');
$fpLoaded = $fpSource->load(InvoiceSource::P7M_MIME, $fpSigned);
check($fpLoaded['model']->value('BT-1') === '123' && $fpLoaded['model']->format === Detector::FATTURAPA, 'a signed FatturaPA is shown like the plain one');
$fpStream = fopen('php://memory', 'r+');
fwrite($fpStream, $fpSigned);
rewind($fpStream);
check($fpSource->probe(InvoiceSource::P7M_MIME, $fpStream, strlen($fpSigned)) === Detector::FATTURAPA, 'the file list recognises a signed FatturaPA');
check(InvoiceSource::mimeOf('application/octet-stream', 'IT0123_FPR01.XML.P7M') === InvoiceSource::P7M_MIME
    && InvoiceSource::mimeOf('application/octet-stream', 'archive.bin') === 'application/octet-stream'
    && InvoiceSource::mimeOf('application/pdf', 'x.p7m') === 'application/pdf', 'a .p7m name makes an octet-stream file a signed invoice, nothing else does');

// Hostile envelopes: refused, never an exception or a hang.
$fpDer = (string)file_get_contents(TESTS_ROOT . '/fixtures/fatturapa/signed/IT01234567890_FPR01.xml.p7m');
check(Pkcs7::content(substr($fpDer, 0, 200), 1 << 20) === null, 'a truncated envelope gives no content');
check(Pkcs7::content('not an envelope at all', 1 << 20) === null && Pkcs7::content('', 1 << 20) === null, 'other bytes give no content');
check(Pkcs7::content(str_repeat("\x30\x80", 5000) . str_repeat("\x00\x00", 5000), 1 << 20) === null, 'deep nesting is refused');
check(Pkcs7::content($fpDer, 100) === null, 'content beyond the size limit is refused');
check(reasonOf(fn () => $fpSource->load(InvoiceSource::P7M_MIME, 'garbage')) === 'not_invoice', 'a .p7m without envelope is no invoice');

// Second release review 2026-12-18: issued by the buyer or to oneself, instalments, payee, national payment codes.
$fpSingle = $fpOrdinary($instalment('100.00', '2027-01-15'));
$fpBuyerIssued = $fpReader->read(str_replace('</FatturaElettronicaHeader>', '<SoggettoEmittente>CC</SoggettoEmittente></FatturaElettronicaHeader>', $fpSingle));
check($fpBuyerIssued->selfBilled && GiroCode::fromInvoice($fpBuyerIssued) === null, 'SoggettoEmittente CC: issued by the buyer, no GiroCode');
$fpSelfInvoice = $fpReader->read(str_replace('<TipoDocumento>TD01</TipoDocumento>', '<TipoDocumento>TD17</TipoDocumento>', $fpSingle));
check($fpSelfInvoice->selfBilled && GiroCode::fromInvoice($fpSelfInvoice) === null, 'TD17 (integrazione / autofattura): no GiroCode');
check(!$fpReader->read($fpSingle)->selfBilled && !$fpReader->read($fpSingle)->instalments, 'an ordinary invoice with one instalment is neither');
$fpTwo = $fpReader->read($fpOrdinary($instalment('60.10', '2027-01-15') . $instalment('39.90', '2027-02-15')));
check($fpTwo->instalments && $fpTwo->value('BT-9') === '2027-01-15;2027-02-15', 'two instalments: both due dates, marked as instalments');
$fpTwoPage = (new HtmlRenderer(Translator::english(), '2027-01-20'))->render($fpTwo, ['name' => 'x.xml'], 'light');
check(!str_contains($fpTwoPage, 'pay-hint overdue') && !str_contains($fpTwoPage, 'pay-hint soon'), 'between two instalments the whole sum is not shown as overdue');
$fpBeneficiary = $fpReader->read($fpOrdinary(str_replace('<IBAN>', '<Beneficiario>Factor Italia SpA</Beneficiario><IBAN>', $instalment('100.00', '2027-01-15'))));
check($fpBeneficiary->value('BG-10/BT-59') === 'Factor Italia SpA' && (GiroCode::fromInvoice($fpBeneficiary)['name'] ?? null) === 'Factor Italia SpA', 'a beneficiary other than the seller is the payee of the GiroCode');
$fpRiba = $fpReader->read($fpOrdinary(str_replace('MP05', 'MP12', $instalment('100.00', '2027-01-15'))));
check($fpRiba->value('BG-16/BT-81') === null && $fpRiba->value('BG-16/BT-82') === 'MP12 RIBA' && GiroCode::fromInvoice($fpRiba) === null, 'MP12 keeps its own name and is no transfer');
