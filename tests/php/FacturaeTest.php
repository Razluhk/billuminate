<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

use OCA\Waxbill\Service\Detector;
use OCA\Waxbill\Payment\GiroCode;
use OCA\Waxbill\Service\HtmlRenderer;
use OCA\Waxbill\Service\InvoiceReader;
use OCA\Waxbill\Service\InvoiceSource;
use OCA\Waxbill\Service\OutputGuard;
use OCA\Waxbill\Service\Translator;

// Spanish Facturae 3.2.2. The fixture is invented and valid against the
// official schema; the variants below change one part of it each.
$esReader = new InvoiceReader();
$esXml = (string)file_get_contents(TESTS_ROOT . '/fixtures/facturae/FA-2026-ES-042.xml');
$es = $esReader->read($esXml);

check((new Detector())->detect($esXml) === Detector::FACTURAE && $es->format === Detector::FACTURAE, 'Facturae 3.2.2 is recognised');
check((new Detector())->detect(str_replace('Facturaev3_2_2.xml', 'Facturaev3_2_1.xml', $esXml)) === Detector::FACTURAE, 'Facturae 3.2.1 is recognised too');
check($es->value('BT-1') === 'FA2026-042' && $es->value('BT-2') === '2026-12-10' && $es->value('BT-3') === '380' && $es->value('BT-5') === 'EUR', 'series and number, date, type and currency');
check($es->value('BG-4/BT-27') === 'Servicios Ejemplo S.L.' && $es->value('BG-4/BT-31') === 'ESB12345674' && str_contains((string)$es->value('BG-4/BT-33'), 'Madrid'), 'seller with NIF and register data');
check($es->value('BG-4/BG-5/BT-40') === 'ES' && $es->value('BG-7/BG-8/BT-52') === 'Barcelona', 'three letter country codes become two letter codes');
check($es->value('BT-13') === 'PED-2026-77' && $es->value('BT-9') === '2027-01-09' && $es->value('BG-13/BT-72') === '2026-12-08', 'order reference, due date and operation date');

$esGroups = [];
foreach ($es->all('BG-23') as $group) {
    $esGroups[] = $group->value('BT-118') . '/' . $group->value('BT-119') . ':' . $group->value('BT-116') . '+' . $group->value('BT-117');
}
check($esGroups === ['S/21.00:800.00+168.00', 'S/10.00:110.00+11.00'], 'IVA at 21 % and 10 %');
check($es->value('BG-22/BT-112') === '1089.00' && $es->value('BG-22/BT-115') === '939.00', 'the amount due is the executable amount after the withholding');
$esNational = array_map(static fn ($row): string => $row->name . '=' . $row->value, $es->find('NAT')->childrenOf('NAT-ROW'));
check(in_array('TaxesWithheld=04 15.00 % 150.00', $esNational, true), 'the withholding (IRPF) is listed');

$esLines = $es->all('BG-25');
check(count($esLines) === 2 && $esLines[0]->value('BT-130') === 'HUR' && $esLines[0]->value('BT-131') === '800.00' && $esLines[0]->value('BG-31/BT-155') === 'MNT-01', 'lines with unit, net amount and article code');

check($es->value('BG-16/BT-81') === '30' && (GiroCode::fromInvoice($es)['amount'] ?? null) === '939.00', 'transfer with a GiroCode over the amount due');
$esTwo = $esReader->read(str_replace('</Installment>', '</Installment><Installment><InstallmentDueDate>2027-02-09</InstallmentDueDate><InstallmentAmount>100.00</InstallmentAmount><PaymentMeans>04</PaymentMeans></Installment>', $esXml));
check($esTwo->value('BT-9') === '2027-01-09;2027-02-09' && GiroCode::fromInvoice($esTwo) === null, 'two instalments: both dates, no GiroCode');

$esCorrective = $esReader->read(str_replace('<InvoiceClass>OO</InvoiceClass>', '<InvoiceClass>OR</InvoiceClass><Corrective><InvoiceNumber>017</InvoiceNumber><InvoiceSeriesCode>FA2026-</InvoiceSeriesCode><ReasonCode>01</ReasonCode><ReasonDescription>Número de la factura</ReasonDescription><TaxPeriod><StartDate>2026-11-01</StartDate><EndDate>2026-11-30</EndDate></TaxPeriod><CorrectionMethod>01</CorrectionMethod><CorrectionMethodDescription>Rectificación íntegra</CorrectionMethodDescription></Corrective>', $esXml));
check($esCorrective->value('BT-3') === '384' && $esCorrective->value('BG-3/BT-25') === 'FA2026-017', 'a corrective invoice names the corrected one');
check($esReader->read(str_replace('<InvoiceDocumentType>FC</InvoiceDocumentType>', '<InvoiceDocumentType>AF</InvoiceDocumentType>', $esXml))->value('BT-3') === '389', 'a self-billed invoice (AF) is 389');

// A file with two invoices gives two models.
$esBatch = preg_replace('~(<Invoice>.*</Invoice>)~s', '$1$1', $esXml) ?? '';
check(count($esReader->readAll($esBatch)) === 2, 'two invoices in one file');

// A signed Facturae (.xsig) is read as XML.
check(InvoiceSource::mimeOf('application/octet-stream', 'factura.xsig') === 'application/xml' && InvoiceSource::mimeOf('application/octet-stream', 'datos.bin') === 'application/octet-stream', '.xsig is XML');

$esPage = (new HtmlRenderer(Translator::english()))->render($es, ['name' => 'FA-2026-ES-042.xml'], 'light');
(new OutputGuard())->check($esPage);
check(str_contains($esPage, '<title>Invoice FA2026-042</title>') && str_contains($esPage, 'Facturae, Facturae 3.2.2'), 'the page names the invoice and the format');

// Release review 2026-12-17: self-billing, factoring, date of the corrected invoice.
$esSelf = $esReader->read(str_replace('<InvoiceIssuerType>EM</InvoiceIssuerType>', '<InvoiceIssuerType>RE</InvoiceIssuerType>', $esXml));
check($esSelf->selfBilled && $esSelf->value('BT-3') === '389' && GiroCode::fromInvoice($esSelf) === null, 'issued by the buyer (RE): 389, no GiroCode');
$esSelfCorrective = $esReader->read(str_replace(['<InvoiceIssuerType>EM</InvoiceIssuerType>', '<InvoiceClass>OO</InvoiceClass>'], ['<InvoiceIssuerType>RE</InvoiceIssuerType>', '<InvoiceClass>OR</InvoiceClass><Corrective><InvoiceNumber>017</InvoiceNumber><ReasonCode>01</ReasonCode><ReasonDescription>Número de la factura</ReasonDescription><TaxPeriod><StartDate>2026-11-01</StartDate><EndDate>2026-11-30</EndDate></TaxPeriod><CorrectionMethod>01</CorrectionMethod><CorrectionMethodDescription>Rectificación íntegra</CorrectionMethodDescription><InvoiceIssueDate>2026-11-18</InvoiceIssueDate></Corrective>'], $esXml));
check($esSelfCorrective->value('BT-3') === '384' && $esSelfCorrective->selfBilled && GiroCode::fromInvoice($esSelfCorrective) === null, 'a self-billed correction stays 384 and gets no GiroCode');
check($esSelfCorrective->value('BG-3/BT-26') === '2026-11-18', 'the corrected invoice is dated by its issue date, not by the start of the tax period');
check($esCorrective->value('BG-3/BT-26') === null, 'without an issue date of the corrected invoice the date stays empty');

$esFactoring = '<FactoringAssignmentData><Assignee><TaxIdentification><PersonTypeCode>J</PersonTypeCode><ResidenceTypeCode>R</ResidenceTypeCode><TaxIdentificationNumber>ESA11111111</TaxIdentificationNumber></TaxIdentification><LegalEntity><CorporateName>Factor Ejemplo S.A.</CorporateName><AddressInSpain><Address>Calle Factor 1</Address><PostCode>28002</PostCode><Town>Madrid</Town><Province>Madrid</Province><CountryCode>ESP</CountryCode></AddressInSpain></LegalEntity></Assignee>'
    . '<PaymentDetails><Installment><InstallmentDueDate>2027-01-15</InstallmentDueDate><InstallmentAmount>939.00</InstallmentAmount><PaymentMeans>04</PaymentMeans><AccountToBeCredited><IBAN>DE02120300000000202051</IBAN></AccountToBeCredited></Installment></PaymentDetails>'
    . '<FactoringAssignmentClauses>Cedido a Factor Ejemplo S.A.</FactoringAssignmentClauses></FactoringAssignmentData>';
$esFactored = $esReader->read(str_replace('</Batch>', '</Batch>' . $esFactoring, $esXml));
$esFactoredCode = GiroCode::fromInvoice($esFactored);
check(($esFactoredCode['name'] ?? null) === 'Factor Ejemplo S.A.' && ($esFactoredCode['iban'] ?? null) === 'DE02120300000000202051' && $esFactored->value('BT-9') === '2027-01-15', 'factoring: the factor is paid on its own account and date');
$esFactoredBatch = $esReader->readAll(preg_replace('~(<Invoice>.*</Invoice>)~s', '$1$1', str_replace('</Batch>', '</Batch>' . $esFactoring, $esXml)) ?? '');
check(count($esFactoredBatch) === 2 && GiroCode::fromInvoice($esFactoredBatch[0]) === null && $esFactoredBatch[0]->find('BG-16/BG-17') === null, 'factoring over several invoices: no account and no GiroCode per invoice');
$esFactoredRows = array_map(static fn ($row): string => $row->name . '=' . $row->value, $esFactoredBatch[0]->find('NAT')->childrenOf('NAT-ROW'));
check(in_array('FactoringAssignmentData=2027-01-15 939.00 DE02120300000000202051', $esFactoredRows, true), "the factor's account stays listed");

// Second release review 2026-12-18: payment means after the schema, instalments.
$esMeans = static fn (string $code) => $esReader->read(str_replace('<PaymentMeans>04</PaymentMeans>', '<PaymentMeans>' . $code . '</PaymentMeans>', $esXml));
check($esMeans('10')->value('BG-16/BT-81') === null && $esMeans('10')->value('BG-16/BT-82') === '10 Pagaré No a la Orden', 'code 10 is a promissory note, not cash');
check($esMeans('12')->value('BG-16/BT-82') === '12 Reposición' && $esMeans('13')->value('BG-16/BT-82') === '13 Especiales', 'codes 12 and 13 keep their own names, they are no cheques');
check($esMeans('11')->value('BG-16/BT-81') === '20' && $esMeans('02')->value('BG-16/BT-81') === '49' && $esMeans('14')->value('BG-16/BT-81') === '97', 'cheque, direct debit and set-off after the schema');
check(GiroCode::fromInvoice($esMeans('10')) === null, 'no GiroCode for a promissory note');
$esTwoInstalments = $esReader->read(str_replace('</Installment>', '</Installment><Installment><InstallmentDueDate>2027-02-09</InstallmentDueDate><InstallmentAmount>100.00</InstallmentAmount><PaymentMeans>04</PaymentMeans></Installment>', $esXml));
check($esTwoInstalments->instalments, 'two instalments are marked as such');

// Third release review 2026-12-18: the factor's single instalment decides, not the invoice's own plan.
$esSplitPlan = str_replace(['<InstallmentAmount>939.00</InstallmentAmount>', '</Installment>'], ['<InstallmentAmount>500.00</InstallmentAmount>', '</Installment><Installment><InstallmentDueDate>2027-02-09</InstallmentDueDate><InstallmentAmount>439.00</InstallmentAmount><PaymentMeans>04</PaymentMeans><AccountToBeCredited><IBAN>ES9121000418450200051332</IBAN></AccountToBeCredited></Installment>'], $esXml);
$esFactoredPlan = $esReader->read(str_replace('</Batch>', '</Batch>' . $esFactoring, $esSplitPlan));
check(!$esFactoredPlan->instalments && $esFactoredPlan->value('BT-9') === '2027-01-15' && (GiroCode::fromInvoice($esFactoredPlan)['name'] ?? null) === 'Factor Ejemplo S.A.', 'factoring: the factor\'s single instalment governs, not the invoice\'s own plan');

// Fourth release review 2026-12-18: position numbers keep their value.
$esNumbered = $esReader->read(preg_replace(['~<InvoiceLine>~', '~<InvoiceLine>(?!<SequenceNumber>)~'], ['<InvoiceLine><SequenceNumber>10</SequenceNumber>', '<InvoiceLine><SequenceNumber>100.00</SequenceNumber>'], $esXml, 1) ?? '');
$esPositions = array_map(static fn ($line): ?string => $line->value('BT-126'), $esNumbered->all('BG-25'));
check($esPositions === ['10', '100'], 'SequenceNumber 10 and 100.00 stay 10 and 100 (got ' . implode(',', array_map('strval', $esPositions)) . ')');

// Design for the launch (2026-12-18): the withholding is no total of the invoice; the calculation names the difference.
$esCalcPage = (new HtmlRenderer(Translator::english()))->render($es, ['name' => 'x.xml'], 'light');
check(preg_match('#<div class="calc"><span>Other adjustments</span><span class="num">&minus; 150.00 EUR</span></div>#', $esCalcPage) === 1, 'the withholding shows as a difference in the calculation, not hidden');

// Fifth release review 2026-12-18: a factor's instalment below the amount due, and the amounts of the invoice's own instalments.
$esFactorPart = $esReader->read(str_replace('</Batch>', '</Batch>' . str_replace('<InstallmentAmount>939.00</InstallmentAmount>', '<InstallmentAmount>500.00</InstallmentAmount>', $esFactoring), $esXml));
check($esFactorPart->instalments && GiroCode::fromInvoice($esFactorPart) === null, 'a factor instalment that is not the amount due: no transfer over the amount due');
$esPlanRows = array_map(static fn ($row): string => $row->name . '=' . $row->value, $esTwoInstalments->find('NAT')->childrenOf('NAT-ROW'));
check(count(array_filter($esPlanRows, static fn (string $r): bool => str_starts_with($r, 'Installment='))) === 2 && in_array('Installment=2027-02-09 100.00', $esPlanRows, true), 'each instalment of the invoice is listed with its amount');

// Attached documents (RelatedDocuments): named with description, format,
// packing and size. The page used to say that there were none.
$esAttach = static fn (string $attachments): string => preg_replace('#<AdditionalData>.*?</AdditionalData>#s', '', $esXml) === $esXml
    ? str_replace('</Invoice>', '<AdditionalData><RelatedDocuments>' . $attachments . '</RelatedDocuments></AdditionalData></Invoice>', $esXml)
    : (string)preg_replace('#<AdditionalData>(<RelatedInvoice>.*?</RelatedInvoice>)?#s', '$0<RelatedDocuments>' . $attachments . '</RelatedDocuments>', $esXml, 1);
$esWith = $esReader->read($esAttach(
    '<Attachment><AttachmentCompressionAlgorithm>ZIP</AttachmentCompressionAlgorithm><AttachmentFormat>pdf</AttachmentFormat><AttachmentEncoding>BASE64</AttachmentEncoding><AttachmentDescription>Parte de trabajo</AttachmentDescription><AttachmentData>' . base64_encode(str_repeat('x', 3000)) . '</AttachmentData></Attachment>'
    . '<Attachment><AttachmentFormat>xml</AttachmentFormat><AttachmentEncoding>NONE</AttachmentEncoding><AttachmentData>texto</AttachmentData></Attachment>',
));
check(count($esWith->all('BG-24')) === 2, 'both attached documents are read');
$esWithPage = (new HtmlRenderer(Translator::english()))->render($esWith, ['name' => 'x.xml'], 'light');
check(str_contains($esWithPage, 'Parte de trabajo') && str_contains($esWithPage, 'pdf, ZIP, 2.9 KB') && preg_match('#<span class="val">xml</span>#', $esWithPage) === 1, 'the page names description, format, packing and size, and no size that it cannot tell');
check(!str_contains($esWithPage, 'lists no supporting documents'), 'the page does not deny them');
