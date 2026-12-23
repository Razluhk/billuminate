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

// Polish KSeF invoices, logical structure FA(3). The fixture is invented and
// valid against the official schema (FA(3) 1-0E); the variants below change
// one part of it each.
$ksReader = new InvoiceReader();
$ksXml = (string)file_get_contents(TESTS_ROOT . '/fixtures/ksef/FV-2026-12-042.xml');
$ks = $ksReader->read($ksXml);

check((new Detector())->detect($ksXml) === Detector::KSEF && $ks->format === Detector::KSEF, 'FA(3) is recognised as KSeF');
check($ks->value('BT-1') === 'FV/2026/12/042' && $ks->value('BT-2') === '2026-12-10' && $ks->value('BT-3') === '380' && $ks->value('BT-5') === 'PLN', 'number, date, type VAT (380) and currency');
check($ks->value('BG-4/BT-27') === 'Przykładowa Spółka sp. z o.o.' && $ks->value('BG-4/BT-31') === '1234563218' && $ks->value('BG-7/BT-48') === '7771002006', 'seller and buyer with their NIP');
check($ks->value('BG-4/BT-30') === 'KRS 0000012345' && $ks->value('BG-4/BG-5/BT-36') === '00-950 Warszawa', 'court register and the second address line');
check($ks->value('BT-9') === '2026-12-24' && $ks->value('BT-13') === 'ZAM/2026/77' && $ks->value('BG-13/BT-72') === '2026-12-08', 'due date, order number and delivery date');

// VAT groups: the rate comes from the lines, the exempt group names its legal basis.
$ksGroups = [];
foreach ($ks->all('BG-23') as $group) {
    $ksGroups[] = $group->value('BT-118') . '/' . $group->value('BT-119') . ':' . $group->value('BT-116') . '+' . $group->value('BT-117');
}
check($ksGroups === ['S/23:1000.00+230.00', 'S/8:200.00+16.00', 'E/0:50.00+0'], 'VAT groups 23 %, 8 % and exempt, with base and amount');
check(str_contains((string)$ks->all('BG-23')[2]->value('BT-120'), 'art. 43 ust. 1 pkt 37'), 'the exempt group carries the legal basis');
check($ks->value('BG-22/BT-109') === '1250.00' && $ks->value('BG-22/BT-110') === '246.00' && $ks->value('BG-22/BT-112') === '1496.00' && $ks->value('BG-22/BT-115') === '1496.00', 'totals: net and VAT summed over the groups, gross and due as stated');

// Lines.
$ksLines = $ks->all('BG-25');
check(count($ksLines) === 3 && $ksLines[0]->value('BT-129') === '10' && $ksLines[0]->value('BT-130') === 'godz.' && $ksLines[0]->value('BT-131') === '1000.00', 'lines with quantity, unit as written and net amount');
check($ksLines[2]->value('BG-30/BT-151') === 'E' && $ksLines[1]->value('BG-31/BT-157') === '4006381333931', 'an exempt line (zw) and a GTIN');

// Payment: a transfer to a Polish account number; in zloty there is no GiroCode.
check($ks->value('BG-16/BT-81') === '30' && $ks->value('BG-16/BG-17/BT-84') === '61109010140000071219812874', 'transfer (6) to the stated account number');
check(GiroCode::fromInvoice($ks) === null, 'no GiroCode for an invoice in zloty');

// Paid invoice: nothing due.
$ksPaid = $ksReader->read(str_replace('<Platnosc>', '<Platnosc><Zaplacono>1</Zaplacono><DataZaplaty>2026-12-10</DataZaplaty>', str_replace("<TerminPlatnosci>\n\t\t\t\t<Termin>2026-12-24</Termin>\n\t\t\t</TerminPlatnosci>\n", '', $ksXml)));
check($ksPaid->value('BG-22/BT-115') === '0.00' && $ksPaid->value('BG-22/BT-113') === '1496.00', 'a paid invoice is due nothing and shows the paid amount');

// Two due dates are instalments without an amount each: no GiroCode, even in euro.
$ksEuroTwoDates = $ksReader->read(str_replace(
    ['<KodWaluty>PLN</KodWaluty>', '<NrRB>61109010140000071219812874</NrRB>', '<Termin>2026-12-24</Termin>'],
    ['<KodWaluty>EUR</KodWaluty>', '<NrRB>PL61109010140000071219812874</NrRB>', '<Termin>2026-12-24</Termin></TerminPlatnosci><TerminPlatnosci><Termin>2027-01-24</Termin>'],
    $ksXml,
));
check($ksEuroTwoDates->value('BT-9') === '2026-12-24;2027-01-24', 'several due dates are kept together');
check(GiroCode::fromInvoice($ksEuroTwoDates) === null, 'no GiroCode for several due dates');
$ksEuro = $ksReader->read(str_replace(['<KodWaluty>PLN</KodWaluty>', '<NrRB>61109010140000071219812874</NrRB>'], ['<KodWaluty>EUR</KodWaluty>', '<NrRB>PL61109010140000071219812874</NrRB>'], $ksXml));
check((GiroCode::fromInvoice($ksEuro)['amount'] ?? null) === '1496.00', 'a GiroCode for one due date in euro with an IBAN');

// Correction (KOR): type 384, the corrected invoice and the lines before correction.
$ksCorrection = $ksReader->read(str_replace(
    ['<RodzajFaktury>VAT</RodzajFaktury>', "<NrWierszaFa>3</NrWierszaFa>\n"],
    ['<RodzajFaktury>KOR</RodzajFaktury><PrzyczynaKorekty>błędna cena</PrzyczynaKorekty><TypKorekty>1</TypKorekty><DaneFaKorygowanej><DataWystFaKorygowanej>2026-11-30</DataWystFaKorygowanej><NrFaKorygowanej>FV/2026/11/017</NrFaKorygowanej><NrKSeF>1</NrKSeF><NrKSeFFaKorygowanej>1234563218-20261130-0A1B2C3D4E5F-AB</NrKSeFFaKorygowanej></DaneFaKorygowanej>', "<NrWierszaFa>3</NrWierszaFa><StanPrzed>1</StanPrzed>\n"],
    $ksXml,
));
check($ksCorrection->value('BT-3') === '384' && $ksCorrection->value('BG-3/BT-25') === 'FV/2026/11/017' && $ksCorrection->value('BG-3/BT-26') === '2026-11-30', 'a correction names the corrected invoice');
$ksAttributes = array_map(static fn ($a): string => $a->value('BT-160') . '=' . $a->value('BT-161'), $ksCorrection->all('BG-25')[2]->find('BG-31')->childrenOf('BG-32'));
check(in_array('StanPrzed=stan przed korektą', $ksAttributes, true), 'a line before the correction is marked');

// A factor (Podmiot3, Rola 1) is paid instead of the seller.
$ksFactor = $ksReader->read(str_replace('<Fa>', '<Podmiot3><DaneIdentyfikacyjne><NIP>5260000005</NIP><Nazwa>Faktor Przykład S.A.</Nazwa></DaneIdentyfikacyjne><Rola>1</Rola></Podmiot3><Fa>', $ksXml));
check($ksFactor->value('BG-10/BT-59') === 'Faktor Przykład S.A.', 'a factor is the payee');

// Rates that are no number.
$ksRates = $ksReader->read(str_replace('<P_12>zw</P_12>', '<P_12>0 WDT</P_12>', $ksXml));
check($ksRates->all('BG-25')[2]->value('BG-30/BT-151') === 'K' && $ksRates->all('BG-25')[2]->value('BG-30/BT-152') === '0', '0 WDT is an intra-community supply at 0 %');

// The page: key facts, the KSeF block under Polish names, the guard.
$ksPage = (new HtmlRenderer(Translator::english()))->render($ks, ['name' => 'FV-2026-12-042.xml'], 'light');
(new OutputGuard())->check($ksPage);
check(str_contains($ksPage, '<title>Invoice FV/2026/12/042</title>') && str_contains($ksPage, 'KSeF, FA (3) 1-0E'), 'the page names the invoice and the structure');
check(str_contains($ksPage, '>KSeF</h3>') || str_contains($ksPage, 'KSeF</'), 'the Polish details have their own block');
check(str_contains($ksPage, 'P_1M miejsce wystawienia') && str_contains($ksPage, 'Warszawa'), 'Polish fields keep their names');

// Release review 2026-12-17: payments already made and self-billing.
$ksEuroXml = str_replace(['<KodWaluty>PLN</KodWaluty>', '<NrRB>61109010140000071219812874</NrRB>'], ['<KodWaluty>EUR</KodWaluty>', '<NrRB>PL61109010140000071219812874</NrRB>'], $ksXml);
$ksPart = static function (int $mark, array $amounts) use ($ksEuroXml): string {
    $parts = '<ZnacznikZaplatyCzesciowej>' . $mark . '</ZnacznikZaplatyCzesciowej>';
    foreach ($amounts as $amount) {
        $parts .= '<ZaplataCzesciowa><KwotaZaplatyCzesciowej>' . $amount . '</KwotaZaplatyCzesciowej><DataZaplatyCzesciowej>2026-12-09</DataZaplatyCzesciowej><FormaPlatnosci>6</FormaPlatnosci></ZaplataCzesciowa>';
    }
    return str_replace('<Platnosc>', '<Platnosc>' . $parts, $ksEuroXml);
};
$ksSplit1 = $ksReader->read($ksPart(1, ['500.00']));
check($ksSplit1->value('BG-22/BT-113') === '500.00' && $ksSplit1->value('BG-22/BT-115') === '996.00' && (GiroCode::fromInvoice($ksSplit1)['amount'] ?? null) === '996.00', 'paid in part: the rest is due, and the code is over the rest');
$ksSplit2 = $ksReader->read($ksPart(2, ['500.00', '996.00']));
check($ksSplit2->value('BG-22/BT-113') === '1496.00' && $ksSplit2->value('BG-22/BT-115') === '0.00' && GiroCode::fromInvoice($ksSplit2) === null, 'paid in full in parts: nothing due, no code');
$ksSplitOver = $ksReader->read($ksPart(1, ['1000.00', '500.00']));
check($ksSplitOver->value('BG-22/BT-115') === '0.00' && GiroCode::fromInvoice($ksSplitOver) === null, 'parts beyond the total: nothing due, no code');
$ksSplitDeduct = $ksReader->read(str_replace('<Platnosc>', '<Rozliczenie><Odliczenia><Kwota>500.00</Kwota><Powod>zaliczka</Powod></Odliczenia><SumaOdliczen>500.00</SumaOdliczen><DoZaplaty>996.00</DoZaplaty></Rozliczenie><Platnosc>', $ksPart(1, ['500.00'])));
check($ksSplitDeduct->value('BG-22/BT-115') === null && GiroCode::fromInvoice($ksSplitDeduct) === null, 'part payments and deductions together: the rest is not known, no amount due, no code');

// Review 2026-12-21, P1.1: parts and a state that do not fit together leave
// the rest open; the full sum (or more) is never offered.
$ksUnclear = [
    'a part without the state' => str_replace('<ZnacznikZaplatyCzesciowej>1</ZnacznikZaplatyCzesciowej>', '', $ksPart(1, ['500.00'])),
    'a part with a state the schema does not know' => $ksPart(3, ['500.00']),
    'a part below zero' => $ksPart(1, ['-500.00']),
    'paid in part, without any part' => $ksPart(1, []),
];
foreach ($ksUnclear as $ksCase => $ksCaseXml) {
    $ksCaseModel = $ksReader->read($ksCaseXml);
    check($ksCaseModel->dueUnclear && $ksCaseModel->value('BG-22/BT-115') === null && GiroCode::fromInvoice($ksCaseModel) === null, "{$ksCase}: the rest is unclear, no amount due, no code");
}
check($ksSplitDeduct->dueUnclear && !$ks->dueUnclear && !$ksSplit1->dueUnclear && !$ksSplit2->dueUnclear, 'unclear only where the rest is not known: not for an ordinary invoice or clear parts');
$ksUnclearPage = (new HtmlRenderer(Translator::english()))->render($ksReader->read($ksUnclear['a part without the state']), ['name' => 'x.xml'], 'light');
(new OutputGuard())->check($ksUnclearPage);
check(substr_count($ksUnclearPage, 'Remaining amount unclear') === 2 && str_contains($ksUnclearPage, '<details class="pay unclear">') && str_contains($ksUnclearPage, 'No transfer is suggested.'), 'the card and the totals say that the rest is unclear');
check(!str_contains($ksUnclearPage, 'class="transfer"') && !str_contains($ksUnclearPage, 'class="girocode"') && !str_contains($ksUnclearPage, '<mark class="amount'), 'no rows to pay on the phone, no GiroCode and no marked amount');
check(str_contains((new \OCA\Zirpi\Rendering\Summary(Translator::english()))->text([$ksReader->read($ksUnclear['a part below zero'])]), 'Amount due for payment: Remaining amount unclear'), 'the copied summary says so too');
$ksOverpaid = $ksReader->read(str_replace('<Platnosc>', '<Rozliczenie><Odliczenia><Kwota>1500.00</Kwota><Powod>TEST</Powod></Odliczenia><SumaOdliczen>1500.00</SumaOdliczen><DoRozliczenia>4.00</DoRozliczenia></Rozliczenie><Platnosc>', $ksEuroXml));
check($ksOverpaid->value('BG-22/BT-115') === '0.00' && GiroCode::fromInvoice($ksOverpaid) === null, 'overpaid (DoRozliczenia): nothing due, no code');
$ksSelf = $ksReader->read(str_replace('<P_17>2</P_17>', '<P_17>1</P_17>', $ksEuroXml));
check($ksSelf->selfBilled && $ksSelf->value('BT-3') === '389' && GiroCode::fromInvoice($ksSelf) === null, 'self-billed (P_17): 389, no code');
$ksSelfCorrection = $ksReader->read(str_replace(['<P_17>2</P_17>', '<RodzajFaktury>VAT</RodzajFaktury>'], ['<P_17>1</P_17>', '<RodzajFaktury>KOR</RodzajFaktury>'], $ksEuroXml));
check($ksSelfCorrection->selfBilled && $ksSelfCorrection->value('BT-3') === '384' && GiroCode::fromInvoice($ksSelfCorrection) === null, 'a self-billed correction stays 384 and gets no code');

// Second release review 2026-12-18: factor accounts, relative terms, national payment codes.
$ksFactor = '<Podmiot3><DaneIdentyfikacyjne><BrakID>1</BrakID><Nazwa>Faktor Przykład S.A.</Nazwa></DaneIdentyfikacyjne><Rola>1</Rola></Podmiot3>';
$ksFactorNoAccount = $ksReader->read(str_replace('<Fa>', $ksFactor . '<Fa>', $ksEuroXml));
check($ksFactorNoAccount->value('BG-10/BT-59') === 'Faktor Przykład S.A.' && $ksFactorNoAccount->find('BG-16/BG-17') === null && GiroCode::fromInvoice($ksFactorNoAccount) === null, 'a named factor without its own account: no seller account under its name, no code');
$ksFactorAccount = $ksReader->read(str_replace(['<Fa>', '</RachunekBankowy>'], [$ksFactor . '<Fa>', '</RachunekBankowy><RachunekBankowyFaktora><NrRB>PL27114020040000300201355387</NrRB></RachunekBankowyFaktora>'], $ksEuroXml));
$ksFactorCode = GiroCode::fromInvoice($ksFactorAccount);
check(($ksFactorCode['name'] ?? null) === 'Faktor Przykład S.A.' && ($ksFactorCode['iban'] ?? null) === 'PL27114020040000300201355387', 'a named factor is paid on its own account');
$ksFactorAccountUnnamed = $ksReader->read(str_replace('</RachunekBankowy>', '</RachunekBankowy><RachunekBankowyFaktora><NrRB>PL27114020040000300201355387</NrRB></RachunekBankowyFaktora>', $ksEuroXml));
check($ksFactorAccountUnnamed->find('BG-16/BG-17') === null && GiroCode::fromInvoice($ksFactorAccountUnnamed) === null, 'a factor account without a named factor: unclear, no account, no code');
$ksRelative = $ksReader->read(str_replace('</TerminPlatnosci>', '</TerminPlatnosci><TerminPlatnosci><TerminOpis><Ilosc>30</Ilosc><Jednostka>dni</Jednostka><ZdarzeniePoczatkowe>od odbioru</ZdarzeniePoczatkowe></TerminOpis></TerminPlatnosci>', $ksEuroXml));
check($ksRelative->instalments && GiroCode::fromInvoice($ksRelative) === null, 'one dated and one described term are instalments: no code over the full sum');
$ksVoucher = $ksReader->read(str_replace('<FormaPlatnosci>6</FormaPlatnosci>', '<FormaPlatnosci>3</FormaPlatnosci>', $ksEuroXml));
check($ksVoucher->value('BG-16/BT-81') === null && $ksVoucher->value('BG-16/BT-82') === '3 bon', 'a payment form without counterpart keeps its own name (3 is no UNTDID code here)');

// Third release review 2026-12-18: a factor named only by its tax number.
$ksFactorIdOnly = '<Podmiot3><DaneIdentyfikacyjne><NIP>5260250995</NIP></DaneIdentyfikacyjne><Rola>1</Rola></Podmiot3>';
$ksFactorIdAccount = $ksReader->read(str_replace(['<Fa>', '</RachunekBankowy>'], [$ksFactorIdOnly . '<Fa>', '</RachunekBankowy><RachunekBankowyFaktora><NrRB>PL27114020040000300201355387</NrRB></RachunekBankowyFaktora>'], $ksEuroXml));
check($ksFactorIdAccount->find('BG-16/BG-17') === null && GiroCode::fromInvoice($ksFactorIdAccount) === null, 'a factor without a name: no account, no code with the seller\'s name');

// Fourth release review 2026-12-18: np II is reverse charge (AE) on the line as in the header (P_13_9).
$ksNpTwo = $ksReader->read(preg_replace('~<P_12>23</P_12>~', '<P_12>np II</P_12>', $ksXml, 1) ?? '');
$ksNpOne = $ksReader->read(preg_replace('~<P_12>23</P_12>~', '<P_12>np I</P_12>', $ksXml, 1) ?? '');
check($ksNpTwo->all('BG-25')[0]->value('BG-30/BT-151') === 'AE' && $ksNpOne->all('BG-25')[0]->value('BG-30/BT-151') === 'O', 'np II is AE like P_13_9, np I stays O like P_13_8');

// Fifth release review 2026-12-18: signs read in one place, a part that cannot be read, paid in full after a deduction.
$ksPlus = $ksReader->read($ksPart(1, ['+500.00']));
check($ksPlus->value('BG-22/BT-115') === '996.00' && (GiroCode::fromInvoice($ksPlus)['amount'] ?? null) === '996.00', 'a part payment written with a plus sign is taken off like one without');
$ksBadPart = $ksReader->read($ksPart(1, ['500.00', 'abc']));
check($ksBadPart->value('BG-22/BT-115') === null && GiroCode::fromInvoice($ksBadPart) === null, 'a part that cannot be read: the rest is not known, no code');
$ksPaidDeduct = $ksReader->read(str_replace('<Platnosc>', '<Rozliczenie><Odliczenia><Kwota>500.00</Kwota><Powod>zaliczka</Powod></Odliczenia><SumaOdliczen>500.00</SumaOdliczen><DoZaplaty>996.00</DoZaplaty></Rozliczenie><Platnosc><Zaplacono>1</Zaplacono><DataZaplaty>2026-12-10</DataZaplaty>', $ksEuroXml));
check($ksPaidDeduct->value('BG-22/BT-113') === '996.00' && $ksPaidDeduct->value('BG-22/BT-115') === '0.00', 'paid in full after a deduction: the paid amount is what was to pay');
check(\OCA\Zirpi\Reader\DecimalAmount::negate('+500.00') === '-500.00' && \OCA\Zirpi\Reader\DecimalAmount::negate('-0.50') === '0.50' && \OCA\Zirpi\Reader\DecimalAmount::negate('abc') === null
    && \OCA\Zirpi\Reader\DecimalAmount::difference('1496.00', '+500.00') === '996.00' && \OCA\Zirpi\Reader\DecimalAmount::difference('1496.00', '') === null, 'signs are read in one place; text that is no amount gives no result');
$ksCalcPage = (new HtmlRenderer(Translator::english()))->render($ksReader->read($ksEuroXml), ['name' => 'x.xml'], 'light');
check(str_contains($ksCalcPage, '<div class="calc"><span>Total without VAT</span>') && !str_contains($ksCalcPage, 'Other adjustments'), 'KSeF: the calculation starts at the net total and invents no adjustment');

// The attachment of FA(3): blocks of text and tables inside the invoice. The
// page names every block; it used to say that there was no attachment.
$ksBlocks = '<Zalacznik><BlokDanych><ZNaglowek>Zestawienie zużycia energii</ZNaglowek><MetaDane><ZKlucz>Licznik</ZKlucz><ZWartosc>77</ZWartosc></MetaDane></BlokDanych>'
    . '<BlokDanych><MetaDane><ZKlucz>A</ZKlucz><ZWartosc>B</ZWartosc></MetaDane><Tekst><Akapit>Opis bez nagłówka</Akapit></Tekst></BlokDanych>'
    . '<BlokDanych><MetaDane><ZKlucz>C</ZKlucz><ZWartosc>D</ZWartosc></MetaDane></BlokDanych></Zalacznik></Faktura>';
$ksWith = $ksReader->read(str_replace('</Faktura>', $ksBlocks, $ksXml));
$ksNames = array_map(static fn ($doc): string => $doc->value('BT-122') . ': ' . $doc->value('BT-123'), $ksWith->all('BG-24'));
check($ksNames === ['Załącznik: Zestawienie zużycia energii', 'Załącznik: Opis bez nagłówka', 'Załącznik: '], 'every block of the attachment is named, with its heading or first paragraph');
check($ks->all('BG-24') === [], 'an invoice without an attachment lists none');

// Code review 2026-12-22: the order behind an advance invoice (ZAL), the
// advance invoices of a settlement (ROZ), several corrected invoices and
// several identifiers of the buyer.
$ksText = static function ($model): string {
    $page = (new HtmlRenderer(Translator::english()))->render($model, ['name' => 'x.xml'], 'light');
    (new OutputGuard())->check($page);
    return trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string)preg_replace(['~<style.*?</style>~s', '~<~'], ['', ' <'], $page)))));
};
$ksOrder = '<Zamowienie><WartoscZamowienia>12298.77</WartoscZamowienia><ZamowienieWiersz><NrWierszaZam>1</NrWierszaZam><UU_IDZ>u-1</UU_IDZ><P_7Z>Maszyna testowa</P_7Z><IndeksZ>M-1</IndeksZ><GTINZ>4006381333931</GTINZ>'
    . '<P_8AZ>szt.</P_8AZ><P_8BZ>2</P_8BZ><P_9AZ>4999.50</P_9AZ><P_11NettoZ>9999.00</P_11NettoZ><P_11VatZ>2299.77</P_11VatZ><P_12Z>23</P_12Z><StanPrzedZ>1</StanPrzedZ></ZamowienieWiersz></Zamowienie>';
$ksAdvance = $ksReader->read((string)preg_replace(['~<FaWiersz>.*</FaWiersz>~s', '~</Fa>~'], ['', $ksOrder . '</Fa>'], str_replace('<RodzajFaktury>VAT<', '<RodzajFaktury>ZAL<', $ksXml)));
$ksOrdered = $ksAdvance->all('BG-25');
check($ksAdvance->value('BT-3') === '386' && count($ksOrdered) === 1 && $ksOrdered[0]->value('BT-126') === '1' && $ksOrdered[0]->value('BT-129') === '2' && $ksOrdered[0]->value('BT-131') === '9999.00'
    && $ksOrdered[0]->value('BG-29/BT-146') === '4999.50' && $ksOrdered[0]->value('BG-30/BT-152') === '23' && $ksOrdered[0]->value('BG-31/BT-153') === 'Maszyna testowa'
    && $ksOrdered[0]->value('BG-31/BT-155') === 'M-1' && $ksOrdered[0]->value('BG-31/BT-157') === '4006381333931', 'an advance invoice lists the lines of the order');
$ksRates = static fn ($model): array => array_map(static fn ($g): ?string => $g->value('BT-119'), $model->all('BG-23'));
check($ksRates($ksAdvance)[0] === '23' && $ksRates($ksAdvance)[0] === $ksRates($ksReader->read($ksXml))[0], 'the VAT breakdown of an advance invoice names the rate of the order lines');
$ksTwoRates = str_replace('</Zamowienie>', '<ZamowienieWiersz><NrWierszaZam>2</NrWierszaZam><P_12Z>22</P_12Z></ZamowienieWiersz></Zamowienie>', $ksOrder);
check($ksRates($ksReader->read((string)preg_replace(['~<FaWiersz>.*</FaWiersz>~s', '~</Fa>~'], ['', $ksTwoRates . '</Fa>'], $ksXml)))[0] === null, 'no rate when the order lines name two of the group');
$ksOrderedNotes = array_map(static fn ($a): string => $a->value('BT-160') . '=' . $a->value('BT-161'), $ksOrdered[0]->find('BG-31')->childrenOf('BG-32'));
check($ksOrderedNotes === ['Zamowienie=pozycja zamówienia', 'P_11VatZ=2299.77', 'UU_IDZ=u-1', 'StanPrzedZ=stan przed korektą'], 'they are marked as order lines, under their own field names');
$ksAdvanceText = $ksText($ksAdvance);
check(str_contains($ksAdvanceText, 'WartoscZamowienia 12298.77') && !str_contains($ksAdvanceText, 'The invoice has no lines') && str_contains($ksAdvanceText, 'Prepayment invoice'), 'the page names the value of the order and the type of the invoice');

$ksSettlement = $ksReader->read(str_replace(
    '<RodzajFaktury>VAT</RodzajFaktury>',
    '<RodzajFaktury>ROZ</RodzajFaktury><FakturaZaliczkowa><NrKSeFFaZaliczkowej>1234563218-20261101-0A1B2C3D4E5F-AB</NrKSeFFaZaliczkowej></FakturaZaliczkowa><FakturaZaliczkowa><NrKSeFZN>1</NrKSeFZN><NrFaZaliczkowej>ZAL/7</NrFaZaliczkowej></FakturaZaliczkowa>',
    $ksXml,
));
check(array_map(static fn ($g): ?string => $g->value('BT-25'), $ksSettlement->all('BG-3')) === ['1234563218-20261101-0A1B2C3D4E5F-AB', 'ZAL/7'] && str_contains($ksText($ksSettlement), 'ZAL/7'), 'a settlement names the advance invoices it settles');

$ksCorrected = static fn (string $n): string => "<DaneFaKorygowanej><DataWystFaKorygowanej>2026-11-30</DataWystFaKorygowanej><NrFaKorygowanej>FV/{$n}</NrFaKorygowanej><NrKSeF>1</NrKSeF><NrKSeFFaKorygowanej>KSEF-{$n}</NrKSeFFaKorygowanej></DaneFaKorygowanej>";
check(str_contains($ksText($ksReader->read(str_replace('<RodzajFaktury>VAT</RodzajFaktury>', '<RodzajFaktury>KOR</RodzajFaktury>' . $ksCorrected('1') . $ksCorrected('2'), $ksXml))), 'KSEF-1, KSEF-2'), 'a correction of two invoices gives both KSeF numbers');

$ksForeign = $ksReader->read((string)preg_replace('~<Podmiot2>(.*?)<NIP>[^<]*</NIP>~s', '<Podmiot2><NrEORI>DE123</NrEORI>$1<KodKraju>US</KodKraju><NrID>77-1</NrID>', $ksXml));
check(str_contains($ksText($ksForeign), 'EORI:DE123, US 77-1'), 'every identifier of the buyer is shown');
