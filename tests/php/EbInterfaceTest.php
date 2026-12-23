<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

use OCA\Zirpi\Service\Detector;
use OCA\Zirpi\Payment\GiroCode;
use OCA\Zirpi\Service\HtmlRenderer;
use OCA\Zirpi\Service\InvoiceReader;
use OCA\Zirpi\Service\OutputGuard;
use OCA\Zirpi\Service\Translator;

// Austrian ebInterface 6.1. The fixture is invented and valid against the
// official schema; the variants below change one part of it each.
$atReader = new InvoiceReader();
$atXml = (string)file_get_contents(TESTS_ROOT . '/fixtures/ebinterface/RE-2026-AT-042.xml');
$at = $atReader->read($atXml);

check((new Detector())->detect($atXml) === Detector::EBINTERFACE && $at->format === Detector::EBINTERFACE, 'ebInterface 6.1 is recognised');
check((new Detector())->detect(str_replace('ebinterface.at/schema/6p1/', 'ebinterface.at/schema/9p9/', $atXml)) === Detector::NONE, 'an unknown ebInterface version is not taken for 6.1');
check($at->value('BT-1') === 'AT-2026-042' && $at->value('BT-2') === '2026-12-10' && $at->value('BT-3') === '380' && $at->value('BT-5') === 'EUR', 'number, date, type and currency');
check($at->value('BG-4/BT-27') === 'Musterbau Wartung GmbH' && $at->value('BG-4/BT-31') === 'ATU99999999' && $at->value('BG-4/BT-30') === 'FN 123456a', 'seller with VAT number and company register number');
check($at->value('BG-7/BT-44') === 'Beispiel Handels GmbH' && $at->value('BT-13') === 'B-2026-77' && $at->value('BG-7/BT-46') === 'K-0815', 'buyer, order number and the customer number');
check($at->value('BT-9') === '2027-01-09' && str_contains((string)$at->value('BT-20'), 'Skonto 2 % bis 2026-12-20') && $at->value('BG-13/BT-72') === '2026-12-08', 'due date, discount and delivery date');

// VAT: AA (lower rate) is a standard rate in EN 16931; totals are added up.
$atGroups = [];
foreach ($at->all('BG-23') as $group) {
    $atGroups[] = $group->value('BT-118') . '/' . $group->value('BT-119') . ':' . $group->value('BT-116') . '+' . $group->value('BT-117');
}
check($atGroups === ['S/20:722.00+144.40', 'S/10:40.00+4.00'], 'VAT items 20 % and 10 %');
check($at->value('BG-22/BT-109') === '762.00' && $at->value('BG-22/BT-110') === '148.40' && $at->value('BG-22/BT-112') === '910.40' && $at->value('BG-22/BT-115') === '910.40', 'totals');
check($at->value('BG-20/BT-92') === '38.00' && $at->value('BG-20/BT-94') === '5' && $at->value('BG-20/BT-97') === 'Stammkundenrabatt', 'a document level allowance');

// Lines.
$atLines = $at->all('BG-25');
check(count($atLines) === 2 && $atLines[0]->value('BT-129') === '8' && $atLines[0]->value('BT-130') === 'HUR' && $atLines[0]->value('BG-31/BT-155') === 'W-100', 'lines with quantity, unit and article number');
check($atLines[1]->value('BG-31/BT-157') === '4006381333931' && $atLines[1]->value('BG-30/BT-151') === 'S' && $atLines[1]->value('BG-30/BT-152') === '10', 'GTIN and the reduced rate of a line');

// Payment: SEPA transfer with IBAN; a GiroCode in euro.
check($at->value('BG-16/BT-81') === '58' && $at->value('BG-16/BT-83') === 'AT-2026-042' && $at->value('BG-16/BG-17/BT-84') === 'AT611904300234573201', 'SEPA transfer with reference and IBAN');
check((GiroCode::fromInvoice($at)['amount'] ?? null) === '910.40', 'GiroCode over the amount due');

// Credit memo and self billing: other types, no GiroCode.
$atCredit = $atReader->read(str_replace('DocumentType="Invoice"', 'DocumentType="CreditMemo"', $atXml));
check($atCredit->value('BT-3') === '381' && GiroCode::fromInvoice($atCredit) === null, 'a credit memo is a credit note without GiroCode');
check($atReader->read(str_replace('DocumentType="Invoice"', 'DocumentType="SelfBilling"', $atXml))->value('BT-3') === '389', 'self billing is 389');

// The page.
$atPage = (new HtmlRenderer(Translator::english()))->render($at, ['name' => 'RE-2026-AT-042.xml'], 'light');
(new OutputGuard())->check($atPage);
check(str_contains($atPage, '<title>Invoice AT-2026-042</title>') && str_contains($atPage, 'ebInterface, ebInterface 6.1'), 'the page names the invoice and the format');
check(str_contains($atPage, 'Wartung laut Rahmenvertrag 2026') && str_contains($atPage, 'Rechnung Wartung Dezember'), 'header description and document title are notes');

// Second release review 2026-12-18: account owner as payee, payment methods without counterpart.
$atOwner = $atReader->read(str_replace('<BankAccountOwner>Musterbau Wartung GmbH</BankAccountOwner>', '<BankAccountOwner>Factoring Beispiel AG</BankAccountOwner>', $atXml));
check($atOwner->value('BG-10/BT-59') === 'Factoring Beispiel AG' && (GiroCode::fromInvoice($atOwner)['name'] ?? null) === 'Factoring Beispiel AG', 'an account owner other than the biller is the payee of the GiroCode');
check($at->find('BG-10') === null, 'the biller as account owner names no extra payee');
$atNoPayment = $atReader->read(preg_replace('~<PaymentMethod>.*?</PaymentMethod>~s', '<PaymentMethod><NoPayment/></PaymentMethod>', $atXml) ?? '');
check($atNoPayment->value('BG-16/BT-82') === 'NoPayment' && GiroCode::fromInvoice($atNoPayment) === null, 'NoPayment is named and gets no GiroCode');

// Third release review 2026-12-18: the holder of the account the code uses, NoPayment.
$atAccount = static fn (string $iban, ?string $owner): string => '<BeneficiaryAccount><IBAN>' . $iban . '</IBAN>' . ($owner === null ? '' : '<BankAccountOwner>' . $owner . '</BankAccountOwner>') . '</BeneficiaryAccount>';
$atAccounts = static fn (string $accounts) => $atReader->read(preg_replace('~<BeneficiaryAccount>.*?</BeneficiaryAccount>~s', $accounts, $atXml, 1) ?? '');
$atTwoOwners = $atAccounts($atAccount('AT611904300234573201', 'Erste Inhaber GmbH') . $atAccount('DE02120300000000202051', 'Zweite Inhaber AG'));
$atTwoCode = GiroCode::fromInvoice($atTwoOwners);
check($atTwoOwners->find('BG-10') === null && ($atTwoCode['iban'] ?? null) === 'AT611904300234573201' && ($atTwoCode['name'] ?? null) === 'Erste Inhaber GmbH', 'two owners: the code names the holder of the account it uses');
$atOneWithout = $atAccounts($atAccount('AT611904300234573201', null) . $atAccount('DE02120300000000202051', 'Zweite Inhaber AG'));
$atOneWithoutCode = GiroCode::fromInvoice($atOneWithout);
check($atOneWithout->find('BG-10') === null && ($atOneWithoutCode['name'] ?? null) === 'Musterbau Wartung GmbH', 'an account without owner is the biller\'s; another account\'s owner is no payee');
$atNoPaymentPage = (new HtmlRenderer(Translator::english(), '2030-01-01'))->render($atNoPayment, ['name' => 'x.xml'], 'light');
check($atNoPayment->noPayment && !str_contains($atNoPaymentPage, '<span class="pay-hint'), 'NoPayment: no due date hint for a stated amount');

// Fourth release review 2026-12-18: NoPayment marks no amount as due anywhere.
$atNoPaymentHeader = (new HtmlRenderer(Translator::english(), '2030-01-01'))->render($atNoPayment, ['name' => 'x.xml'], 'light');
check(str_contains($atNoPaymentHeader, '<span class="pay-none">No payment required</span>') && !str_contains($atNoPaymentHeader, '<mark class="amount'), 'NoPayment: the header says so and no amount is marked as due');
check(str_contains($atNoPaymentHeader, '<td class="num">910,40 EUR</td>') || str_contains($atNoPaymentHeader, '910.40 EUR</td>'), 'NoPayment: the totals keep the amount the file states');
check(str_contains((new HtmlRenderer(Translator::english()))->render($at, ['name' => 'x.xml'], 'light'), '<mark class="amount">'), 'a transfer keeps its marked amount');

// Fifth release review 2026-12-18: the calculation starts at the net total ebInterface gives.
$atCalcPage = (new HtmlRenderer(Translator::english()))->render($at, ['name' => 'x.xml'], 'light');
check(str_contains($atCalcPage, '<div class="calc"><span>Total without VAT</span>') && !str_contains($atCalcPage, 'Other adjustments'), 'ebInterface: the calculation starts at the net total and invents no adjustment');

// Code review 2026-12-22: the texts of an item group and every identifier of the buyer.
$atGroup = $atReader->read((string)preg_replace(['~<ItemList>~', '~</ItemList>~'], ['<ItemList><HeaderDescription>Gruppe Montage</HeaderDescription>', '<FooterDescription>Ende Montage</FooterDescription></ItemList>'], $atXml, 1));
$atNotes = array_map(static fn ($n): ?string => $n->value('BT-22'), $atGroup->all('BG-1'));
check(in_array('Gruppe Montage', $atNotes, true) && in_array('Ende Montage', $atNotes, true) && count($atGroup->all('BG-25')) === 2, 'heading and closing text of an item group are notes');
$atIds = $at->root->find('BG-7')->childrenOf('BT-46');
$atMoreIds = $atReader->read((string)preg_replace('~(<InvoiceRecipient>.*?)(<Address>)~s', '$1<FurtherIdentification IdentificationType="DVR">D-1</FurtherIdentification><FurtherIdentification IdentificationType="FN">F-2</FurtherIdentification>$2', $atXml, 1));
$atMorePage = (new HtmlRenderer(Translator::english()))->render($atMoreIds, ['name' => 'x.xml'], 'light');
check(count($atMoreIds->root->find('BG-7')->childrenOf('BT-46')) === count($atIds) + 2 && str_contains($atMorePage, 'K-0815') && str_contains($atMorePage, 'D-1') && str_contains($atMorePage, 'F-2'), 'further identifications of the buyer are shown next to the customer number');
