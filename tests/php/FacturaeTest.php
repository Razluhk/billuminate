<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

use OCA\Billuminate\Service\Detector;
use OCA\Billuminate\Service\GiroCode;
use OCA\Billuminate\Service\HtmlRenderer;
use OCA\Billuminate\Service\InvoiceReader;
use OCA\Billuminate\Service\InvoiceSource;
use OCA\Billuminate\Service\OutputGuard;
use OCA\Billuminate\Service\Translator;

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
