<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

use OCA\Zirpi\Payment\PaymentSummary;
use OCA\Zirpi\Rendering\TransferForm;
use OCA\Zirpi\Service\HtmlRenderer;
use OCA\Zirpi\Service\InvoiceSource;
use OCA\Zirpi\Service\Translator;

// The fields of a transfer that the panel beside the invoice copies one by
// one: what is seen, what is copied, and that there are none where the page
// offers no transfer.
$tfSource = new InvoiceSource();
$tfFixture = static fn (string $name): string => (string)file_get_contents(TESTS_ROOT . '/fixtures/' . $name);
$tfTr = static fn (string $language): Translator => $language === 'en' ? Translator::english() : Translator::fromJsonFile(APP_ROOT . '/l10n/' . $language . '.json', $language);
$tfForms = static fn (string $xml, string $language = 'de'): array => (new TransferForm($tfTr($language)))->forms($tfSource->load('application/xml', $xml)['models']);
$tfCopies = static fn (array $form): array => array_column($form['rows'], 'copy', 'label');
$tfInvoice = $tfFixture('own/RE-2026-10-0042.xml');

$tfGerman = $tfForms($tfInvoice);
check(count($tfGerman) === 1 && $tfGerman[0]['title'] === 'Rechnung RE-2026-10-0042', 'transfer form: one per invoice, with its name');
$tfCopied = $tfCopies($tfGerman[0]);
check(array_keys($tfCopied) === ['Empfänger', 'IBAN', 'BIC', 'Betrag', 'Verwendungszweck'], 'transfer form: the fields in the order of a transfer, in the words of the page');
check(preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]+$/D', $tfCopied['IBAN']) === 1 && $tfCopied['Betrag'] === '2792,40', 'transfer form: IBAN and amount are copied as a form takes them');
$tfSeen = array_column($tfGerman[0]['rows'], 'text', 'label');
check(preg_match('/^[A-Z]{2}\d{2}( [A-Z0-9]{1,4})+$/D', $tfSeen['IBAN']) === 1 && $tfSeen['Betrag'] === '2.792,40 EUR', 'transfer form: and shown as they are read');
check($tfCopies($tfForms($tfInvoice, 'en')[0])['Amount'] === '2792.40', 'transfer form: the amount in the notation of the reader');
check($tfCopies($tfForms($tfInvoice, 'fr')[0])['Montant'] === '2792,40', 'transfer form: no narrow space left between the thousands in French');

// A file with several invoices of which one asks for a transfer says which.
$tfSamples = $tfSource->load('application/xml', $tfInvoice)['models'];
$tfMixed = (new TransferForm($tfTr('de')))->forms([...$tfSamples, ...$tfSource->load('application/xml', $tfFixture('own/GS-2026-10-0007.xml'))['models']]);
check(count($tfMixed) === 1 && $tfMixed[0]['several'] === true && $tfGerman[0]['several'] === false, 'transfer form: one transfer of several invoices is marked');

$tfNoBic = $tfForms((string)preg_replace('#<ram:BICID>[^<]*</ram:BICID>#', '<ram:BICID>NONE</ram:BICID>', $tfInvoice));
check(!array_key_exists('BIC', $tfCopies($tfNoBic[0])), 'transfer form: a BIC that is none has no row');

// Exactly where the page offers a transfer, for every sample there is.
$tfWrong = [];
$tfOffered = 0;
foreach (glob(TESTS_ROOT . '/fixtures/*/*.xml') ?: [] as $tfFile) {
    try {
        $tfModels = $tfSource->load('application/xml', (string)file_get_contents($tfFile))['models'];
    } catch (\Throwable) {
        continue;
    }
    $tfExpected = count(array_filter($tfModels, static fn ($m): bool => PaymentSummary::of($m)->transfer !== null));
    $tfFound = (new TransferForm($tfTr('de')))->forms($tfModels);
    $tfOffered += $tfExpected;
    foreach ($tfFound as $tfForm) {
        foreach ($tfForm['rows'] as $tfRow) {
            if ($tfRow['copy'] === '' || $tfRow['text'] === '') {
                $tfWrong[] = basename($tfFile) . ' empty ' . $tfRow['label'];
            }
        }
    }
    if (count($tfFound) !== $tfExpected) {
        $tfWrong[] = basename($tfFile);
    }
}
check($tfOffered > 10 && $tfWrong === [], 'transfer form: where the page offers a transfer and nowhere else, no empty field: ' . implode(', ', array_slice($tfWrong, 0, 3)));
check($tfForms($tfFixture('own/GS-2026-10-0007.xml')) === [], 'transfer form: a credit note has none');
check($tfForms(str_replace('<InstallmentAmount>939.00', '<InstallmentAmount>500.00', $tfFixture('facturae/FA-2026-ES-042.xml'))) === [], 'transfer form: neither has an invoice paid in parts');

// Foreign text: what is copied is what was read.
$tfPayee = static fn (string $name): string => $tfCopies($tfForms((string)preg_replace('#<ram:Name>Musterelektrik &amp; Söhne GmbH</ram:Name>#', '<ram:Name>' . addcslashes($name, '\\$') . '</ram:Name>', $tfInvoice))[0])['Empfänger'];
check($tfPayee("Muster\u{202E}GmbH\u{200B} &amp; Co\n KG") === 'MusterGmbH & Co KG', 'transfer form: characters nobody sees are not copied, a line stays one line');
check($tfPayee('&lt;b&gt;A&lt;/b&gt;') === '<b>A</b>', 'transfer form: plain text, no markup is read');

// A text no transfer has room for is given in full, and the row says so.
$tfText = str_repeat('Rechnung ', 20) . 'Ende';
$tfLong = $tfForms((string)preg_replace('#<ram:PaymentReference>[^<]*</ram:PaymentReference>#', '<ram:PaymentReference>' . $tfText . '</ram:PaymentReference>', $tfInvoice))[0]['rows'];
$tfLast = $tfLong[count($tfLong) - 1];
check($tfLast['copy'] === $tfText && str_contains($tfLast['note'] ?? '', '184'), 'transfer form: a remittance text that is too long says so');
check(!isset($tfGerman[0]['rows'][4]['note']), 'transfer form: any other has no note');

// Belgium, where Peppol is mandatory between businesses: the enterprise
// number by its name, and the structured communication unchanged.
$tfBelgian = $tfFixture('own/BE-F-2026-118.xml');
check(array_values($tfCopies($tfForms($tfBelgian, 'nl')[0])) === ['Voorbeeld Drukkerij BV', 'BE68539007547034', 'GKCCBEBB', '227,00', '+++090/9337/55493+++'], 'transfer form: a Belgian invoice with its structured communication');
$tfBelgianPage = (new HtmlRenderer($tfTr('en')))->render($tfSource->load('application/xml', $tfBelgian)['models'][0], ['name' => 'F-2026-118.xml'], 'light');
check(str_contains($tfBelgianPage, 'Peppol BIS 3.0') && str_contains($tfBelgianPage, 'Belgian enterprise number'), 'the page of a Belgian invoice names Peppol and the enterprise number');
