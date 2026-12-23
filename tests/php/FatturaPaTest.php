<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

use OCA\Zirpi\Model\InvoiceModel;
use OCA\Zirpi\Model\Node;
use OCA\Zirpi\Reader\DecimalAmount;
use OCA\Zirpi\Reader\FatturaPaReader;
use OCA\Zirpi\Service\Detector;
use OCA\Zirpi\Payment\GiroCode;
use OCA\Zirpi\Service\HtmlRenderer;
use OCA\Zirpi\Service\InvoiceReader;
use OCA\Zirpi\Service\InvoiceSource;
use OCA\Zirpi\Service\OutputGuard;
use OCA\Zirpi\Service\Pkcs7;
use OCA\Zirpi\Service\Translator;

$fpReader = new InvoiceReader();
$fpGuard = new OutputGuard();
$fpEnglish = Translator::english();

// The repository's own FatturaPA invoices (tests/fixtures/fatturapa/), valid
// against the official schemas. The official examples and stylesheets of the
// Agenzia delle Entrate stay outside the repository: their publisher reserves
// all rights. scripts/check-fatturapa-stylesheet.php compares the reader with
// the official stylesheets on both, locally.
$fpFile = static fn (string $name): string => (string)file_get_contents(TESTS_ROOT . "/fixtures/fatturapa/{$name}.xml");
$fpCount = 0;
foreach (glob(TESTS_ROOT . '/fixtures/fatturapa/*.xml') ?: [] as $file) {
    $models = $fpReader->readAll((string)file_get_contents($file));
    $fpCount += count($models);
    $fpGuard->check((new HtmlRenderer($fpEnglish))->renderAll($models, ['name' => basename($file)], 'light'));
}
check($fpCount === 4, "the three example files hold four invoices (got {$fpCount})");

// Between businesses (FPR12): parties, references, two VAT rates, transfer.
$fpr = $fpReader->read($fpFile('IT-FPR-2026-0042'));
check($fpr->format === Detector::FATTURAPA && $fpr->value('BT-1') === 'FT-2026-0042' && $fpr->value('BT-2') === '2026-12-10' && $fpr->value('BT-3') === '380' && $fpr->value('BT-5') === 'EUR', 'number, date, TD01 as 380, currency');
check($fpr->value('BG-4/BT-27') === 'Officina Esempio Srl' && $fpr->value('BG-4/BT-31') === 'IT01234567897' && $fpr->value('BG-7/BT-44') === 'Bottega Prova Snc', 'seller with its VAT id as country plus code, buyer');
check($fpr->value('BT-13') === 'ORD-77' && $fpr->value('BT-16') === 'DDT-15' && $fpr->value('BT-9') === '2027-01-09', 'order, delivery note, due date');
check($fpr->value('BG-13/BT-72') === '2026-12-08', 'the delivery date is the date part of DataOraConsegna');
$fprGroups = array_map(static fn (Node $g): string => $g->value('BT-118') . '/' . $g->value('BT-119') . ':' . $g->value('BT-116') . '+' . $g->value('BT-117'), $fpr->all('BG-23'));
check($fprGroups === ['S/22.00:240.00+52.80', 'S/10.00:50.00+5.00'], 'VAT at 22 % and 10 %');
check($fpr->value('BG-22/BT-112') === '347.80' && $fpr->value('BG-22/BT-115') === '347.80' && count($fpr->all('BG-25')) === 2, 'total, amount due, two lines');
$fprCode = GiroCode::fromInvoice($fpr);
check(($fprCode['amount'] ?? null) === '347.80' && ($fprCode['iban'] ?? null) === 'IT60X0542811101000000123456' && ($fprCode['name'] ?? null) === 'Officina Esempio Srl', 'transfer (MP05) with a GiroCode to the seller');

// To a public administration (FPA12): tender and project codes, split payment.
$fpa = $fpReader->read($fpFile('IT-FPA-2026-0043'));
check($fpa->value('BT-10') === 'COMM-9' && $fpa->value('BT-11') === 'B11B26000010001' && $fpa->value('BT-17') === 'Z0A1B2C3D4', 'commessa, CUP and CIG');
check($fpa->value('BG-7/BT-44') === 'Comune di Esempio' && $fpa->value('BG-7/BT-49') === 'UFXY12', 'the office code of the administration is its electronic address');
check($fpa->value('BG-22/BT-112') === '1220.00' && $fpa->value('BG-22/BT-115') === '1000.00', 'split payment: the administration pays the net amount, the VAT goes to the treasury');
$fpaNational = array_map(static fn (Node $row): string => $row->name . '=' . $row->value, $fpa->find('NAT')->childrenOf('NAT-ROW'));
check(in_array('EsigibilitaIVA=S', $fpaNational, true) && in_array('FormatoTrasmissione=FPA12', $fpaNational, true), 'split payment and format are listed as Italian details');
check(!in_array('EsigibilitaIVA=I', array_map(static fn (Node $row): string => $row->name . '=' . $row->value, $fpr->find('NAT')->childrenOf('NAT-ROW')), true), 'immediate VAT, the default, is not listed');

// Two invoices in one file, a person under the flat-rate scheme as seller.
$fpPair = $fpReader->readAll($fpFile('IT-FPR-2026-0044'));
check(count($fpPair) === 2 && $fpPair[0]->value('BT-1') === '2026/44' && $fpPair[1]->value('BT-1') === '2026/45', 'two invoices, in file order');
check($fpPair[1]->value('BG-4/BT-27') === 'Mario Esempio' && $fpPair[1]->value('BG-7/BT-44') === 'Lucia Prova' && $fpPair[1]->value('BG-7/BT-47') === 'PRVLCU80A01H501X', 'every body carries the parties of the header; persons by first and last name, the buyer tax code as legal id');
check($fpPair[0]->value('BG-23/BT-118') === 'E' && $fpPair[0]->value('BG-23/BT-120') === 'N2.2 Regime forfettario', 'Natura N2.2 is category E after the official technical rules, with its legal reference');
check($fpPair[0]->value('BG-16/BT-81') === '10' && GiroCode::fromInvoice($fpPair[0]) === null, 'cash (MP01): no GiroCode');
check($fpPair[1]->instalments && $fpPair[1]->value('BT-9') === '2027-01-15;2027-02-15' && $fpPair[1]->value('BG-22/BT-115') === '400.00' && GiroCode::fromInvoice($fpPair[1]) === null, 'two instalments: both dates, the sum due, no GiroCode');
check($fpPair[1]->all('BG-16')[1]->value('BT-82') === 'MP12 RIBA', 'the second instalment by RIBA keeps its Italian name');

// The page: both invoices, the second with its own anchors, Italian details.
$fpPage = (new HtmlRenderer($fpEnglish))->renderAll($fpPair, ['name' => 'IT-FPR-2026-0044.xml'], 'light');
check(substr_count($fpPage, '<div class="invoice">') === 2 && str_contains($fpPage, 'id="overview-2"') && str_contains($fpPage, 'href="#lines-2"'), 'two invoices on one page, each with its own anchors');
check(str_contains($fpPage, 'Invoice 2 of 2 in this file') && str_contains($fpPage, 'FatturaPA, FPR12'), 'the page says which invoice of the file it is and names the format');
check(str_contains($fpPage, '<dt>RegimeFiscale</dt><dd>RF19</dd>') && str_contains($fpPage, '<dt>TipoDocumento</dt><dd>TD01</dd>'), 'Italian details under their element names');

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
$fpNoAmount = $fpReader->read($fpOrdinary($instalment('60.10', '2027-01-15') . str_replace('<ImportoPagamento>39.90</ImportoPagamento>', '', $instalment('39.90', '2027-02-15'))));
check($fpNoAmount->dueUnclear && $fpNoAmount->value('BG-22/BT-115') === null, 'review 2026-12-21: an instalment without its amount leaves the sum due unclear');
check(!$fpReader->read($fpOrdinary(''))->dueUnclear, 'without any instalment nothing is unclear, only not stated');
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
// lengths, chunks), PEM and plain base64, byte for byte. Signed with a
// throwaway certificate whose key was deleted; the app checks no signatures.
$fpPlain = $fpFile('IT-FPR-2026-0042');
foreach (['', '-ber', '-pem', '-base64'] as $variant) {
    $signed = (string)file_get_contents(TESTS_ROOT . "/fixtures/fatturapa/signed/IT-FPR-2026-0042{$variant}.xml.p7m");
    check(Pkcs7::content($signed, 1 << 20) === $fpPlain, "the signed content comes out of the {$variant} envelope unchanged");
}
$fpSource = new InvoiceSource();
$fpSigned = (string)file_get_contents(TESTS_ROOT . '/fixtures/fatturapa/signed/IT-FPR-2026-0042-ber.xml.p7m');
$fpLoaded = $fpSource->load(InvoiceSource::P7M_MIME, $fpSigned);
check($fpLoaded['model']->value('BT-1') === 'FT-2026-0042' && $fpLoaded['model']->format === Detector::FATTURAPA, 'a signed FatturaPA is shown like the plain one');
$fpStream = fopen('php://memory', 'r+');
fwrite($fpStream, $fpSigned);
rewind($fpStream);
check($fpSource->probe(InvoiceSource::P7M_MIME, $fpStream, strlen($fpSigned)) === Detector::FATTURAPA, 'the file list recognises a signed FatturaPA');
check(InvoiceSource::mimeOf('application/octet-stream', 'IT0123_FPR01.XML.P7M') === InvoiceSource::P7M_MIME
    && InvoiceSource::mimeOf('application/octet-stream', 'archive.bin') === 'application/octet-stream'
    && InvoiceSource::mimeOf('application/pdf', 'x.p7m') === 'application/pdf', 'a .p7m name makes an octet-stream file a signed invoice, nothing else does');

// Hostile envelopes: refused, never an exception or a hang.
$fpDer = (string)file_get_contents(TESTS_ROOT . '/fixtures/fatturapa/signed/IT-FPR-2026-0042.xml.p7m');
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
// External review 2026-12-22 (P2): the page and the table say the same about it.
foreach (['TD17', 'TD27'] as $fpKind) {
    $fpOwn = $fpReader->read(str_replace('<TipoDocumento>TD01</TipoDocumento>', "<TipoDocumento>{$fpKind}</TipoDocumento>", $fpSingle));
    $fpOwnPage = (new HtmlRenderer(Translator::english(), '2027-03-01'))->render($fpOwn, ['name' => 'x.xml'], 'light');
    check($fpOwn->value('BT-3') === '389' && str_contains($fpOwnPage, 'Self-billed invoice') && !str_contains($fpOwnPage, 'class="pay-hint'), "{$fpKind} is a self-billed invoice, and nobody is late with it");
}
check(str_contains((new HtmlRenderer(Translator::english(), '2027-03-01'))->render($fpReader->read($fpSingle), ['name' => 'x.xml'], 'light'), 'pay-hint overdue'), 'an ordinary invoice of that day is overdue');
check(!$fpReader->read($fpSingle)->selfBilled && !$fpReader->read($fpSingle)->instalments, 'an ordinary invoice with one instalment is neither');
$fpTwo = $fpReader->read($fpOrdinary($instalment('60.10', '2027-01-15') . $instalment('39.90', '2027-02-15')));
check($fpTwo->instalments && $fpTwo->value('BT-9') === '2027-01-15;2027-02-15', 'two instalments: both due dates, marked as instalments');
$fpTwoPage = (new HtmlRenderer(Translator::english(), '2027-01-20'))->render($fpTwo, ['name' => 'x.xml'], 'light');
check(!str_contains($fpTwoPage, 'pay-hint overdue') && !str_contains($fpTwoPage, 'pay-hint soon'), 'between two instalments the whole sum is not shown as overdue');
$fpBeneficiary = $fpReader->read($fpOrdinary(str_replace('<IBAN>', '<Beneficiario>Factor Italia SpA</Beneficiario><IBAN>', $instalment('100.00', '2027-01-15'))));
check($fpBeneficiary->value('BG-10/BT-59') === 'Factor Italia SpA' && (GiroCode::fromInvoice($fpBeneficiary)['name'] ?? null) === 'Factor Italia SpA', 'a beneficiary other than the seller is the payee of the GiroCode');
$fpRiba = $fpReader->read($fpOrdinary(str_replace('MP05', 'MP12', $instalment('100.00', '2027-01-15'))));
check($fpRiba->value('BG-16/BT-81') === null && $fpRiba->value('BG-16/BT-82') === 'MP12 RIBA' && GiroCode::fromInvoice($fpRiba) === null, 'MP12 keeps its own name and is no transfer');

// External review 2026-12-18 (P2): an instalment without a readable amount
// leaves the amount due unknown instead of summing the others.
check($fpReader->read($fpOrdinary($instalment('60.10', '2027-01-15') . $instalment('39.90', '2027-02-15')))->find('BG-22')?->value('BT-115') === '100.00', 'P2: two readable instalments add up');
check($fpReader->read($fpOrdinary($instalment('11.82', '2027-01-15') . $instalment('abc', '2027-02-15')))->find('BG-22')?->value('BT-115') === null, 'P2: an unreadable instalment amount gives no amount due');
check($fpReader->read($fpOrdinary($instalment('11.82', '2027-01-15') . str_replace('<ImportoPagamento>1.00</ImportoPagamento>', '', $instalment('1.00', '2027-02-15'))))->find('BG-22')?->value('BT-115') === null, 'P2: an instalment without an amount gives no amount due');
// P3: the amount of each instalment is shown, with its date and payment means.
$fpTwoRows = array_map(static fn (Node $row): string => $row->name . '=' . $row->value, $fpTwo->find('NAT')?->childrenOf('NAT-ROW') ?? []);
check(in_array('DettaglioPagamento=2027-01-15 60.10 MP05', $fpTwoRows, true) && in_array('DettaglioPagamento=2027-02-15 39.90 MP05', $fpTwoRows, true), 'P3: each instalment is listed with date, amount and payment means');
check(str_contains($fpTwoPage, '2027-01-15 60.10 MP05'), 'P3: the page shows the instalments');
check(!str_contains(implode("\n", array_map(static fn (Node $row): string => $row->name, $fpReader->read($fpOrdinary($instalment('100.00', '2027-01-15')))->find('NAT')?->childrenOf('NAT-ROW') ?? [])), 'DettaglioPagamento'), 'P3: a single payment needs no instalment list');

// Code review 2026-12-22: repeatable references, CUP and CIG outside the
// contract, a discount on the whole invoice, a percentage without a base, item
// codes with their kind, and a rounding amount without a net total.
$faRead = static fn (array $changes) => (new InvoiceReader())->read(str_replace(array_keys($changes), array_values($changes), (string)file_get_contents(TESTS_ROOT . '/fixtures/fatturapa/IT-FPR-2026-0042.xml'), $faDone));
$faText = static function ($model): string {
    $page = (new HtmlRenderer(Translator::english()))->render($model, ['name' => 'x.xml'], 'light');
    (new OutputGuard())->check($page);
    return trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string)preg_replace(['~<style.*?</style>~s', '~<~'], ['', ' <'], $page)))));
};
$faOrder = static fn (string $id): string => "<DatiOrdineAcquisto><IdDocumento>{$id}</IdDocumento><CodiceCUP>CUP-1</CodiceCUP><CodiceCIG>CIG-{$id}</CodiceCIG></DatiOrdineAcquisto>";
$faDdt = static fn (string $id): string => "<DatiDDT><NumeroDDT>{$id}</NumeroDDT><DataDDT>2026-12-01</DataDDT></DatiDDT>";
$faMany = $faRead(['</DatiGeneraliDocumento>' => '</DatiGeneraliDocumento>' . $faOrder('ORD-77') . $faOrder('ORD-78') . $faDdt('DDT-15') . $faDdt('DDT-16')]);
check(str_contains((string)$faMany->value('BT-13'), 'ORD-77, ORD-78') && $faMany->value('BT-16') === 'DDT-15, DDT-16', 'several orders and delivery notes are all named');
check(substr_count((string)$faMany->value('BT-11'), 'CUP-1') === 1 && str_contains((string)$faMany->value('BT-17'), 'CIG-ORD-77, CIG-ORD-78'), 'CUP and CIG of an order are read, each value once');

$faDiscount = $faRead(['</DatiGeneraliDocumento>' => '<ScontoMaggiorazione><Tipo>SC</Tipo><Percentuale>5.00</Percentuale><Importo>33.33</Importo></ScontoMaggiorazione><ScontoMaggiorazione><Tipo>MG</Tipo><Importo>4.44</Importo></ScontoMaggiorazione></DatiGeneraliDocumento>']);
check($faDiscount->value('BG-20/BT-92') === '33.33' && $faDiscount->value('BG-20/BT-94') === '5.00' && $faDiscount->value('BG-20/BT-97') === 'Sconto', 'a discount on the whole invoice is a document level allowance');
$faSurcharges = array_map(static fn ($g): string => $g->value('BT-99') . ' ' . $g->value('BT-104'), $faDiscount->all('BG-21'));
check(in_array('4.44 Maggiorazione', $faSurcharges, true), 'a surcharge on the whole invoice is a document level charge');
check(str_contains($faText($faDiscount), '33.33 EUR'), 'the page shows the discount');

$faLine = static fn (string $more) => $faRead(['</PrezzoUnitario>' => '</PrezzoUnitario>' . $more]);
$faPercent = '<ScontoMaggiorazione><Tipo>SC</Tipo><Percentuale>10.00</Percentuale>%s</ScontoMaggiorazione>';
$faBoth = $faText($faLine(sprintf($faPercent, '<Importo>12.00</Importo>')));
check(str_contains($faBoth, 'Allowance 12.00 EUR, 10.00 %') && !str_contains($faBoth, '10.00 % of'), 'a percentage without a base amount stands alone');
check(!str_contains($faText($faLine(sprintf($faPercent, ''))), '10.00 % of'), 'the same without an amount');

$faCodes = $faText($faRead(['</NumeroLinea>' => '</NumeroLinea><CodiceArticolo><CodiceTipo>INTERNO</CodiceTipo><CodiceValore>MAN-01</CodiceValore></CodiceArticolo><CodiceArticolo><CodiceTipo>EAN</CodiceTipo><CodiceValore>4006381333931</CodiceValore></CodiceArticolo>']));
check(str_contains($faCodes, 'MAN-01 (INTERNO), 4006381333931 (EAN)'), 'every article code is shown with its kind');

$faRounded = $faRead(['</DatiGeneraliDocumento>' => '<Arrotondamento>0.01</Arrotondamento></DatiGeneraliDocumento>']);
$faRoundedText = $faText($faRounded);
check($faRounded->value('BG-22/BT-114') === '0.01' && !str_contains($faRoundedText, 'Other adjustments') && str_contains($faRoundedText, 'Rounding amount'), 'a rounding amount is in the totals and starts no calculation');

$faAdvance = $faRead(['<TipoDocumento>TD01</TipoDocumento>' => '<TipoDocumento>TD02</TipoDocumento>']);
check($faAdvance->value('BT-3') === '386' && str_contains($faText($faAdvance), 'Prepayment invoice'), 'an advance invoice (TD02) has its type in words');
