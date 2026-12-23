<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

use OCA\Zirpi\Model\InvoiceModel;
use OCA\Zirpi\Model\Node;
use OCA\Zirpi\Service\Format;
use OCA\Zirpi\Service\HtmlRenderer;
use OCA\Zirpi\Service\InvoiceReader;
use OCA\Zirpi\Service\OutputGuard;
use OCA\Zirpi\Service\Translator;

$german = Translator::fromJsonFile(APP_ROOT . '/l10n/de.json', 'de');
$english = Translator::english();
$reader = new InvoiceReader();
$guard = new OutputGuard();

// Every fixture renders, in both languages and both themes, and passes the
// output guard.
$failed = [];
$slowest = [0.0, ''];
foreach ([...glob(TESTS_ROOT . '/fixtures/ubl/*.xml'), ...glob(TESTS_ROOT . '/fixtures/cii/*.xml')] as $file) {
    $model = $reader->read((string)file_get_contents($file));
    foreach ([[$german, 'light'], [$english, 'dark']] as [$tr, $theme]) {
        $start = microtime(true);
        $html = (new HtmlRenderer($tr))->render($model, ['name' => basename($file)], $theme);
        $ms = (microtime(true) - $start) * 1000;
        if ($ms > $slowest[0]) {
            $slowest = [$ms, basename($file)];
        }
        try {
            $guard->check($html);
        } catch (\RuntimeException $e) {
            $failed[] = basename($file) . " ({$theme}): " . $e->getMessage();
        }
    }
}
check($failed === [], 'all 106 fixtures render and pass the output guard in de/light and en/dark' . ($failed === [] ? '' : ': ' . implode('; ', array_slice($failed, 0, 5))));
check($slowest[0] < 200, sprintf('slowest render %s took %.0f ms', $slowest[1], $slowest[0]));

// The German page: banner, sections, formatted values.
$source = (string)file_get_contents(TESTS_ROOT . '/fixtures/ubl/01.01a-INVOICE_ubl.xml');
$model = $reader->read($source);
$html = (new HtmlRenderer($german))->render($model, ['name' => '01.01a-INVOICE_ubl.xml'], 'light');
// Spec change 2026-12-18 (launch design): one caption line above the title holds
// the format and "display only"; the source opens below it. Before that (new
// header): "display only" was the visible line, the source opened below it.
check(str_contains($html, '<details class="source"><summary><span class="format">XRechnung 3.0</span><span class="srcnote">Anzeige, keine Prüfung</span></summary><p class="notice">Quelle: 01.01a-INVOICE_ubl.xml, UBL Invoice, urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0</p></details>'),
    'banner names display-only, file, syntax and specification');
check(strpos($html, '<span class="format">XRechnung 3.0</span>') < strpos($html, '<h1>Rechnung 123456XX</h1>'), 'the caption line above the title names the format in short');
foreach (['id="overview"', 'id="lines"', 'id="supplements"', 'href="#lines"'] as $needle) {
    check(str_contains($html, $needle), "page has {$needle}");
}
check(str_contains($html, '<title>Rechnung 123456XX</title>'), 'title is "Rechnung <number>"');
check(str_contains($html, '04.04.2016'), 'invoice date in German format');
check(!str_contains($html, '<script') && !str_contains($html, 'http-equiv'), 'no script, no meta refresh');
check(preg_match('/<style>/', $html) === 1, 'exactly the one embedded style sheet');

// Key facts under the title: invoice date, due date, seller, amount due.
$keyFacts = static fn (string $page): string => preg_match('#<dl class="keyfacts">.*?</dl>#s', $page, $kf) === 1 ? $kf[0] : '';
$facts = $keyFacts($html);
// Spec change 2026-12-18 (launch design): the source line moved above the title,
// so the key facts are checked against the tab bar instead of the banner.
check($facts !== '' && strpos($html, '<h1>') < strpos($html, $facts) && strpos($html, $facts) < strpos($html, '<nav class="jump"'), 'key facts stand in the header, under the title');
check(str_contains($facts, '<dt>Rechnungsdatum</dt><dd>04.04.2016</dd>'), 'key facts give the invoice date');
// Spec change 2026-12-18 (design for the launch): the amount due opens its
// calculation in place (details) instead of jumping to the totals; before that,
// spec change 2026-12-18 (new header): the amount due left the key facts; it
// stands marked beside them and links to the totals, where the same mark is.
check(!str_contains($facts, 'Zahlbetrag') && str_contains($html, '<details class="pay"><summary><span class="pay-label">Zahlbetrag</span><mark class="amount">336,90 EUR</mark>'), 'the header marks the amount due with its currency and links to the totals');
check(str_contains($html, '<div class="sum" id="totals">') && str_contains($html, '<td class="num"><mark class="amount copy">336,90 EUR</mark></td>') && str_contains($html, '<a href="#top">Nach oben</a>'), 'the totals carry the same mark and a way back');
check(!str_contains($facts, 'Fälligkeitsdatum'), 'an invoice without due date shows no due date in the key facts');
$maxPage = (new HtmlRenderer($english))->render(
    $reader->read((string)file_get_contents(TESTS_ROOT . '/fixtures/ubl/maxRechnung_ubl.xml')),
    ['name' => 'maxRechnung_ubl.xml'],
    'dark',
);
$maxFacts = $keyFacts($maxPage);
check(str_contains($maxFacts, '<dt>Due date</dt><dd>2018-10-29</dd>'), 'key facts give the due date when there is one');
// Spec change 2026-12-18 (launch design): the seller stands as a card right under
// the key facts, which give the purchase order instead.
check(!str_contains($maxFacts, '<dt>Seller</dt>') && preg_match('#<details class="card party"><summary><h3>Seller</h3><span class="name">EntServ Deutschland GmbH</span></summary>#', $maxPage) === 1, 'the seller stands as a card under the key facts');
check(!str_contains($maxFacts, 'Amount due'), 'the amount due is not repeated in the key facts');

// Peppol BIS Billing 3.0 is UBL under EN 16931: read and shown like XRechnung.
$peppol = preg_replace(
    '#<cbc:CustomizationID>[^<]*</cbc:CustomizationID>#',
    '<cbc:CustomizationID>urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0</cbc:CustomizationID>',
    (string)file_get_contents(TESTS_ROOT . '/fixtures/ubl/maxRechnung_ubl.xml'),
    1,
    $peppolReplaced,
);
$peppolPage = (new HtmlRenderer($english))->render($reader->read($peppol), ['name' => 'peppol.xml'], 'light');
$guard->check($peppolPage);
check($peppolReplaced === 1 && str_contains($peppolPage, 'urn:fdc:peppol.eu:2017:poacc:billing:3.0') && str_contains($peppolPage, '<mark class="amount">8,320.00 EUR</mark>'),
    'a Peppol BIS Billing 3.0 invoice is read and shown');

// Field numbers: off unless asked for, then next to labels, headings and columns.
check(!str_contains($html, 'class="bt"'), 'the page shows no field numbers unless asked for');
$withIds = (new HtmlRenderer($german))->render(
    $reader->read((string)file_get_contents(TESTS_ROOT . '/fixtures/ubl/maxRechnung_ubl.xml')),
    ['name' => 'maxRechnung_ubl.xml'],
    'light',
    true,
);
foreach ([
    '<dt>Rechnungsnummer <span class="bt">BT-1</span></dt>' => 'a field of the invoice data',
    '<dt>Rechnungsdatum <span class="bt">BT-2</span></dt>' => 'the key facts',
    '<h3>Verkäufer <span class="bt">BG-4</span></h3>' => 'the heading of a party card',
    '<th scope="row">Zahlbetrag <span class="bt">BT-115</span></th>' => 'a row of the totals',
    'Umsatzsteuerkategorie <span class="bt">BT-118</span></th>' => 'a column of the VAT breakdown',
    'Pos. <span class="bt">BT-126</span></th>' => 'a column of the lines table',
] as $needle => $what) {
    check(str_contains($withIds, $needle), "field numbers appear at {$what}");
}
$idFailures = [];
foreach ([...glob(TESTS_ROOT . '/fixtures/ubl/*.xml'), ...glob(TESTS_ROOT . '/fixtures/cii/*.xml')] as $file) {
    try {
        $guard->check((new HtmlRenderer($english))->render($reader->read((string)file_get_contents($file)), ['name' => basename($file)], 'dark', true));
    } catch (\RuntimeException $e) {
        $idFailures[] = basename($file) . ': ' . $e->getMessage();
    }
}
check($idFailures === [], 'all fixtures with field numbers pass the output guard' . ($idFailures === [] ? '' : ': ' . implode('; ', array_slice($idFailures, 0, 5))));

// Foreign markup in values is text: item name and note with tags.
$hostile = str_replace(
    '<cbc:Note>#ADU#',
    '<cbc:Note>&lt;img src=x onerror=alert(1)&gt;' . "\n" . 'zweite Zeile #ADU#',
    $source,
);
$hostile = preg_replace('#<cbc:Name>([^<]*)</cbc:Name>(\s*<cac:SellersItemIdentification>)#', '<cbc:Name>&lt;script&gt;alert(document.cookie)&lt;/script&gt;</cbc:Name>$2', $hostile, 1, $replaced);
$html = (new HtmlRenderer($german))->render($reader->read($hostile), ['name' => 'x.xml'], 'light');
check($replaced === 1, 'hostile item name was planted in the source');
check(str_contains($html, '&lt;script&gt;alert(document.cookie)&lt;/script&gt;'), 'script markup in an item name is shown as text');
check(!str_contains($html, '<script') && !str_contains($html, '<img'), 'no element from invoice values reaches the page');
check(str_contains($html, '&lt;img src=x onerror=alert(1)&gt;'), 'img markup in a note is shown as text');
check(str_contains($html, "&gt;\nzweite Zeile"), 'line break of a free text survives (shown via pre-wrap)');
$guardOk = true;
try {
    $guard->check($html);
} catch (\RuntimeException) {
    $guardOk = false;
}
check($guardOk, 'page with hostile values passes the guard (they are text)');

// The guard refuses what the renderer must never produce.
foreach ([
    '<html><body><script>x()</script></body></html>' => 'script',
    '<html><body><p onclick="x()">a</p></body></html>' => 'event handler',
    '<html><body><a href="https://example.org">a</a></body></html>' => 'outside link',
    '<html><body><img src="data:image/png;base64,AA" alt=""></body></html>' => 'image',
    '<html><body><p style="background:red">a</p></body></html>' => 'style attribute',
    '<html><head><style>a{}</style><style>b{}</style></head><body></body></html>' => 'second style element',
] as $bad => $what) {
    $refused = false;
    try {
        $guard->check($bad);
    } catch (\RuntimeException) {
        $refused = true;
    }
    check($refused, "guard refuses {$what}");
}

// Empty groups leave no empty headings.
$minimal = $reader->read((string)file_get_contents(TESTS_ROOT . '/fixtures/ubl/01.05_minimal_test_ubl.xml'));
$html = (new HtmlRenderer($german))->render($minimal, ['name' => 'min.xml'], 'light');
check(!str_contains($html, '<h3>Fremdforderungen</h3>'), 'no heading for absent third party payments');
check(!str_contains($html, '<dl class="fields"></dl>'), 'no empty definition list');
// Spec change 1.7.0: without attachments there is no section at all. Before
// that it stood there with the sentence that there were none.
check(!str_contains($html, 'id="attachments"') && !str_contains($html, '<h2>Anlagen') && !str_contains($html, 'rechnungsbegründenden Unterlagen'),
    'no attachments section without attachments');

// Sub invoice lines are rendered nested.
$sub = $reader->read((string)file_get_contents(TESTS_ROOT . '/fixtures/ubl/sub-invoice-lines-deep-nesting_ubl.xml'));
$html = (new HtmlRenderer($german))->render($sub, ['name' => 'sub.xml'], 'light');
check(str_contains($html, 'class="line depth1"') && str_contains($html, 'class="line depth2"'), 'sub lines are indented by depth');

// Credit notes are titled as such.
$credit = $reader->read((string)file_get_contents(TESTS_ROOT . '/fixtures/ubl/maxRechnung_creditnote.xml'));
$html = (new HtmlRenderer($german))->render($credit, ['name' => 'gs.xml'], 'light');
check(str_contains($html, '<title>Gutschrift '), 'credit note is titled "Gutschrift"');

// A PDF source names the attachment.
$html = (new HtmlRenderer($german))->render($minimal, ['name' => 'r.pdf', 'embedded' => 'factur-x.xml'], 'dark');
check(str_contains($html, 'factur-x.xml eingebettet in r.pdf'), 'banner names the embedded attachment and the PDF');
check(str_contains($html, 'class="dark"'), 'dark theme class is set');

// The line cap.
$lines = [];
for ($i = 1; $i <= HtmlRenderer::MAX_LINES + 2; $i++) {
    $lines[] = new Node('BG-25', 'INVOICE_LINE', null, [], [new Node('BT-126', 'Invoice_line_identifier', (string)$i)]);
}
$big = new InvoiceModel('cii', new Node('invoice', 'invoice', null, [], [new Node('BT-1', 'Invoice_number', 'X'), ...$lines]));
$html = (new HtmlRenderer($german))->render($big, ['name' => 'big.xml'], 'light');
check(str_contains($html, 'Gezeigt werden nur die ersten 5000 von 5002 Positionen.'), 'more than 5000 lines: notice with counts');
check(substr_count($html, '<tr class="line') === HtmlRenderer::MAX_LINES, 'exactly 5000 line rows rendered');

// Card numbers are masked.
$card = new InvoiceModel('cii', new Node('invoice', 'invoice', null, [], [
    new Node('BG-16', 'PAYMENT_INSTRUCTIONS', null, [], [
        new Node('BT-81', 'Payment_means_type_code', '48'),
        new Node('BG-18', 'PAYMENT_CARD_INFORMATION', null, [], [new Node('BT-87', 'Payment_card_primary_account_number', '1234567812345678')]),
    ]),
]));
$html = (new HtmlRenderer($german))->render($card, ['name' => 'c.xml'], 'light');
check(str_contains($html, '•••• 5678') && !str_contains($html, '12345678'), 'card number shows only the last four digits');

// Number formatting works on the decimal strings.
$de = new Format(true);
$en = new Format(false);
check($de->amount('1234.5', 'EUR') === '1.234,50 EUR', 'German amount 1.234,50 EUR');
check($en->amount('1234567.125', 'EUR') === '1,234,567.125 EUR', 'English amount keeps three decimals');
check($de->amount('-0.5') === '-0,50', 'negative amount');
check($de->amount('12,34') === '12,34', 'non-decimal value shown unchanged');
check($de->percent('19') === '19,00 %', 'percent with two decimals');
check($de->number('45.0') === '45,0', 'quantity keeps its decimals');
check($de->date('2026-10-06') === '06.10.2026' && $en->date('2026-10-06') === '2026-10-06', 'date per language');
check($de->date('ILLEGAL DATE FORMAT of "x".') === 'ILLEGAL DATE FORMAT of "x".', 'reported bad date passes through');

// A date that cannot be read is said in the language of the page, with the
// value as the invoice has it. The model keeps the words of the reference,
// which the golden files hold.
$badDate = static fn (string $value): string => str_replace('<cbc:InvoiceTypeCode>', '<cbc:DueDate>' . $value . '</cbc:DueDate><cbc:InvoicePeriod><cbc:StartDate>' . $value . '</cbc:StartDate></cbc:InvoicePeriod><cbc:InvoiceTypeCode>', (string)file_get_contents(TESTS_ROOT . '/fixtures/ubl/01.01a-INVOICE_ubl.xml'));
$badDateModel = $reader->read($badDate('2026-12-310'));
check($badDateModel->value('BT-9') === 'ILLEGAL DATE FORMAT of "2026-12-310".', 'the model says it in the words of the reference');
foreach ([
    'en' => 'Unreadable date: &quot;2026-12-310&quot;', 'de' => 'Datum nicht lesbar: „2026-12-310“', 'fr' => "Date illisible : «\u{00A0}2026-12-310\u{00A0}»",
    'nl' => 'Onleesbare datum: ‘2026-12-310’', 'es' => 'Fecha ilegible: «2026-12-310»', 'it' => 'Data non leggibile: «2026-12-310»', 'pl' => 'Nieczytelna data: „2026-12-310”',
] as $language => $said) {
    $translator = $language === 'en' ? Translator::english() : Translator::fromJsonFile(APP_ROOT . "/l10n/{$language}.json", $language);
    $facts = preg_match('#<dl class="keyfacts">.*?</dl>#s', (new HtmlRenderer($translator))->render($badDateModel, ['name' => 'x.xml'], 'light'), $match) === 1 ? $match[0] : '';
    check(str_contains($facts, $said), "{$language}: the page says that the date cannot be read, and shows it");
    foreach (['wrong-date-with-text-uncefact', 'wrong-date-with-zeros-uncefact'] as $name) {
        $page = (new HtmlRenderer($translator))->render($reader->read((string)file_get_contents(TESTS_ROOT . "/fixtures/cii/{$name}.xml")), ['name' => 'x.xml'], 'light');
        check(!str_contains($page, 'ILLEGAL') && str_contains($page, $name === 'wrong-date-with-text-uncefact' ? 'Dies ist kein Datum' : '00000000'), "{$language}, {$name}: no text of the reference is left on the page, the value is");
    }
}
$badDateHtml = (new HtmlRenderer(Translator::english()))->render($reader->read($badDate('&lt;b&gt;100%s&lt;/b&gt;')), ['name' => 'x.xml'], 'light');
check(str_contains($badDateHtml, 'Unreadable date: &quot;&lt;b&gt;100%s&lt;/b&gt;&quot;') && !str_contains($badDateHtml, '<b>100'), 'a value with markup or a placeholder stays text');

// French and Dutch: their own separators and dates; unknown languages go English.
$fr = Format::forLanguage('fr');
$nl = Format::forLanguage('nl_BE');
check($fr->amount('1234567.5', 'EUR') === "1\u{202F}234\u{202F}567,50 EUR", 'French amount with narrow spaces and decimal comma');
check($fr->date('2026-10-06') === '06/10/2026', 'French date');
check($nl->amount('1234.5', 'EUR') === '1.234,50 EUR' && $nl->date('2026-10-06') === '06-10-2026', 'Dutch amount and date, also for nl_BE');
check(Format::forLanguage('de_DE')->date('2026-10-06') === '06.10.2026', 'de_DE formats as German');
check(Format::forLanguage('sv')->amount('1234.5') === '1,234.50' && Format::forLanguage('sv')->date('2026-10-06') === '2026-10-06', 'a language without its own style is formatted the English way');

// The French and Dutch pages: translated labels, their formats, their lang attribute.
foreach (['fr' => ['<html lang="fr"', 'Montant à payer', '336,90 EUR', '04/04/2016'], 'nl' => ['<html lang="nl"', 'Te betalen bedrag', '336,90 EUR', '04-04-2016'], 'es' => ['<html lang="es"', 'Importe a pagar', '336,90 EUR', '04/04/2016'], 'it' => ['<html lang="it"', 'Importo da pagare', '336,90 EUR', '04/04/2016'], 'pl' => ['<html lang="pl"', 'Kwota do zapłaty', '336,90 EUR', '04.04.2016']] as $language => $needles) {
    $page = (new HtmlRenderer(Translator::fromJsonFile(APP_ROOT . "/l10n/{$language}.json", $language)))
        ->render($reader->read((string)file_get_contents(TESTS_ROOT . '/fixtures/ubl/01.01a-INVOICE_ubl.xml')), ['name' => 'x.xml'], 'light');
    $guard->check($page);
    foreach ($needles as $needle) {
        check(str_contains($page, $needle), "{$language} page contains {$needle}");
    }
}

// Error page.
$html = (new HtmlRenderer($german))->renderError('Keine E-Rechnung', 'Die Datei <x> enthält nichts.', 'light');
check(str_contains($html, 'Die Datei &lt;x&gt; enthält nichts.'), 'error message is escaped');

// Own-producer fixtures (drafthorse, 2026-10-23): country names, unit plurals,
// readable discount terms, no duplicated payment means text, and the labels
// the narrow layout needs on every line cell.
$ownSource = (string)file_get_contents(TESTS_ROOT . '/fixtures/own/RE-2026-10-0042.xml');
$own = $reader->read($ownSource);
$html = (new HtmlRenderer($german))->render($own, ['name' => 'RE-2026-10-0042.xml'], 'light');
$guard->check($html);
check(str_contains($html, '38100 Braunschweig<br>Deutschland'), 'country code DE is shown as Deutschland');
check(!preg_match('/<br>DE<\/p>/', $html), 'bare country code no longer shown');
check(str_contains($html, '12,5 Stunden'), 'quantity 12.5 HUR reads "12,5 Stunden"');
check(str_contains($html, '>1 Stück<'), 'quantity 1 C62 reads "1 Stück"');
check(str_contains($html, '120 m<'), 'metre keeps its symbol');
check(str_contains($html, '<span class="code">58</span> SEPA-Überweisung</dd>'), 'payment means text equal to the code name is left out');
check(!str_contains($html, '(SEPA-Überweisung)'), 'no duplicated payment means text');
check(!str_contains($html, '#SKONTO#'), 'machine form of the discount line is not shown');
check(str_contains($html, '<dt>Skonto</dt><dd>2,00 % bei Zahlung innerhalb von 7 Tagen</dd>'), 'discount line reads as a sentence');
check(str_contains($html, '<dt>Zahlungsbedingungen</dt><dd><span class="ml">Zahlbar bis 03.11.2026. Bei Zahlung innerhalb von 7 Tagen 2 % Skonto.</span></dd>'), 'free text of the terms stays, without the machine line');
// Spec change 2026-12-18 (repo review): the narrow layout keeps a table with its
// head, so the cells no longer repeat their column label (data-label).
check(str_contains($html, '<td>1</td>') && str_contains($html, '<td class="num">12,5 Stunden</td>') && !str_contains($html, 'data-label'), 'line cells carry no column label; the head names the columns');
// Spec change 2026-12-18 (launch design, as in the mockup): narrow screens keep the
// table with number, item and net amount; quantity, price and VAT open under the
// item. Before that: one labelled row per cell.
check(str_contains($html, '@media screen and (max-width:700px)') && str_contains($html, 'details.narrow:not([open])~*{display:none}'), 'narrow layout keeps number, item and net amount, the rest opens under the item');

$html = (new HtmlRenderer($english))->render($own, ['name' => 'RE-2026-10-0042.xml'], 'light');
check(str_contains($html, '38100 Braunschweig<br>Germany'), 'English page names the country in English');
check(str_contains($html, '12.5 hours') && str_contains($html, '>1 piece<'), 'English unit plural and singular');
check(str_contains($html, '<dt>Early payment discount</dt><dd>2.00 % if paid within 7 days</dd>'), 'English discount sentence');

// Terms consisting only of machine lines, with base amount and late payment.
$machine = str_replace(
    "Zahlbar bis 03.11.2026. Bei Zahlung innerhalb von 7 Tagen 2 % Skonto.\n#SKONTO#TAGE=7#PROZENT=2.00#\n",
    "#SKONTO#TAGE=14#PROZENT=3.00#BASISBETRAG=1000.00#\n#VERZUG#TAGE=30#PROZENT=5.00#\n",
    $ownSource,
    $replaced,
);
check($replaced === 1, 'machine-only terms planted in the source');
$html = (new HtmlRenderer($german))->render($reader->read($machine), ['name' => 'x.xml'], 'light');
check(str_contains($html, '<dt>Skonto</dt><dd>3,00 % bei Zahlung innerhalb von 14 Tagen, auf 1.000,00 EUR</dd>'), 'discount with base amount');
check(str_contains($html, '<dt>Verzugszinsen</dt><dd>5,00 % nach 30 Tagen</dd>'), 'late payment interest line');
check(!str_contains($html, '<dt>Zahlungsbedingungen</dt>'), 'no empty terms text row when only machine lines exist');

// A malformed machine line stays text (the reader does not guess).
$odd = str_replace('#SKONTO#TAGE=7#PROZENT=2.00#', '#SKONTO#TAGE=7#PROZENT=2#', $ownSource);
$html = (new HtmlRenderer($german))->render($reader->read($odd), ['name' => 'x.xml'], 'light');
check(str_contains($html, '#SKONTO#TAGE=7#PROZENT=2#') && !str_contains($html, '<dt>Skonto</dt>'), 'malformed discount line is shown as text');

// The credit note of the same producer renders and references the invoice.
$ownCredit = $reader->read((string)file_get_contents(TESTS_ROOT . '/fixtures/own/GS-2026-10-0007.xml'));
$html = (new HtmlRenderer($german))->render($ownCredit, ['name' => 'GS-2026-10-0007.xml'], 'dark');
$guard->check($html);
check(str_contains($html, '<title>Gutschrift GS-2026-10-0007</title>') && str_contains($html, 'RE-2026-10-0042'), 'own credit note is titled and references the invoice');

// The guard admits no attribute of the data-* family (data-label went with the old narrow layout).
$refused = false;
try {
    $guard->check('<html><body><table><tr><td data-x="1">a</td></tr></table></body></html>');
} catch (\RuntimeException) {
    $refused = true;
}
$refusedLabel = false;
try {
    $guard->check('<html><body><table><tr><td data-label="x">a</td></tr></table></body></html>');
} catch (\RuntimeException) {
    $refusedLabel = true;
}
check($refused && $refusedLabel, 'guard refuses data attributes');

// Terms that occur more than once. The golden files cannot catch these: the
// KoSIT mapping yields every value, the page used to show only the first.
$text = static function (string $html): string {
    $body = preg_replace('~<style.*?</style>~s', '', $html) ?? '';
    $body = preg_replace('~</(p|dt|dd|td|th|h[1-6]|div)>~', "\n", $body) ?? '';
    return html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5);
};
$plant = static function (string $xml, string $search, string $replace): string {
    $pos = strpos($xml, $search);
    if ($pos === false) {
        throw new \RuntimeException("anchor not found in fixture: {$search}");
    }
    return substr_replace($xml, $replace, $pos, strlen($search));
};
$page = static fn (string $xml): string => (new HtmlRenderer($german))->render($reader->read($xml), ['name' => 'x.xml'], 'light');
$cii = (string)file_get_contents(TESTS_ROOT . '/fixtures/cii/01.01a-INVOICE_uncefact.xml');
$ubl = (string)file_get_contents(TESTS_ROOT . '/fixtures/ubl/01.01a-INVOICE_ubl.xml');

$html = $page($plant($cii, '<ram:IBANID>DE79000000001234567890</ram:IBANID>', '<ram:IBANID>DE79000000001234567890</ram:IBANID><ram:ProprietaryID>0202051</ram:ProprietaryID>'));
$guard->check($html);
$shown = $text($html);
check(str_contains($shown, 'DE79000000001234567890') && str_contains($shown, '0202051'), 'CII account with IBAN and proprietary id shows both');
check(strpos($shown, 'DE79000000001234567890') < strpos($shown, '0202051'), 'the IBAN is listed before the proprietary account number');

$html = $page($plant($cii, '<ram:PersonName>nicht vorhanden</ram:PersonName>', '<ram:PersonName>Tim Tester</ram:PersonName><ram:DepartmentName>Einkaufsabteilung</ram:DepartmentName>'));
check(str_contains($text($html), 'Tim Tester, Einkaufsabteilung'), 'CII contact with person and department shows both, the person first');

preg_match('~<cac:PaymentTerms>.*?</cac:PaymentTerms>~s', $ubl, $found);
$twoTerms = '<cac:PaymentTerms><cbc:Note>30 Tage netto</cbc:Note></cac:PaymentTerms>'
    . '<cac:PaymentTerms><cbc:Note>#SKONTO#TAGE=7#PROZENT=2.00#</cbc:Note></cac:PaymentTerms>';
$html = $page(isset($found[0]) ? $plant($ubl, $found[0], $twoTerms) : $plant($ubl, '<cac:TaxTotal>', $twoTerms . '<cac:TaxTotal>'));
$shown = $text($html);
check(str_contains($shown, '30 Tage netto') && str_contains($shown, '2,00 % bei Zahlung innerhalb von 7 Tagen'), 'two UBL payment terms are both shown');

// CII joins several term descriptions with ";": machine lines are taken apart,
// free text with a semicolon is not.
$termsOf = static function (string $terms) use ($german): string {
    $model = new InvoiceModel('cii', new Node('', 'invoice', null, [], [
        new Node('BT-1', 'Invoice_number', 'T1'), new Node('BT-5', 'Invoice_currency_code', 'EUR'),
        new Node('BT-20', 'Payment_terms', $terms),
    ]));
    return (new HtmlRenderer($german))->render($model, ['name' => 't.xml'], 'light');
};
$shown = $text($termsOf('#SKONTO#TAGE=7#PROZENT=2.00#;#VERZUG#TAGE=30#PROZENT=9.00#'));
check(str_contains($shown, '2,00 % bei Zahlung innerhalb von 7 Tagen') && str_contains($shown, '9,00 % nach 30 Tagen') && !str_contains($shown, '#SKONTO#'), 'machine lines joined with ";" are read one by one');
check(str_contains($text($termsOf('Zahlbar sofort; ohne Abzug')), 'Zahlbar sofort; ohne Abzug'), 'free text with a semicolon stays one line');

// The subject code that XRechnung writes in front of a UBL note.
$html = $page($ubl);
$shown = $text($html);
check(!str_contains($shown, '#ADU#') && str_contains($shown, "ADU Hinweis\n") && str_contains($shown, 'Es gelten unsere Allgem. Geschäftsbedingungen'), 'UBL note "#ADU#text" shows the subject code and the text apart');

// The object identifier (type 130) is not a supporting document.
$comprehensive = (string)file_get_contents(TESTS_ROOT . '/fixtures/ubl/01.01_comprehensive_test_ubl.xml');
$html = $page($comprehensive);
preg_match('~<section id="attachments">.*?</section>~s', $html, $section);
check(isset($section[0]) && !str_contains($section[0], 'OK987654321') && substr_count($section[0], '<tr') === 3, 'object identifier is not listed as an attachment (two documents remain)');
check(substr_count($html, 'OK987654321') === 1, 'object identifier is still shown once, as the invoiced object');

// Profiles: MINIMUM and BASIC WL carry no lines, EXTENDED carries more than the page shows.
$noLines = preg_replace('~<ram:IncludedSupplyChainTradeLineItem>.*</ram:IncludedSupplyChainTradeLineItem>~s', '', $cii) ?? '';
$spec = 'urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0';
check(str_contains($cii, $spec), 'fixture carries the specification identifier the profile tests replace');
$shown = $text($page(str_replace($spec, 'urn:factur-x.eu:1p0:minimum', $noLines)));
check(str_contains($shown, 'Diese Rechnung nutzt das Profil MINIMUM.') && !str_contains($shown, 'Die Rechnung hat keine Positionen.'), 'MINIMUM: the page names the profile instead of claiming an invoice without lines');
$shown = $text($page(str_replace($spec, 'urn:factur-x.eu:1p0:basicwl', $noLines)));
check(str_contains($shown, 'Diese Rechnung nutzt das Profil BASIC WL.'), 'BASIC WL: the page names the profile');
check(str_contains($text($page($noLines)), 'Die Rechnung hat keine Positionen.'), 'no lines without such a profile: the plain sentence stays');
$shown = $text($page(str_replace($spec, 'urn:cen.eu:en16931:2017#conformant#urn:factur-x.eu:1p0:extended', $cii)));
check(str_contains($shown, 'Profil EXTENDED: Angaben, die über die europäische Norm EN 16931 hinausgehen, werden nicht angezeigt.'), 'EXTENDED: the page says that it shows the EN 16931 part only');
check(!str_contains($text($page($cii)), 'Profil EXTENDED'), 'no profile notice on an XRechnung');

// Base quantity one, however written, is not repeated behind the unit price.
$line = static fn (string $base): InvoiceModel => new InvoiceModel('cii', new Node('', 'invoice', null, [], [
    new Node('BT-1', 'Invoice_number', 'B1'), new Node('BT-5', 'Invoice_currency_code', 'EUR'),
    new Node('BG-25', 'INVOICE_LINE', null, [], [
        new Node('BT-126', 'Invoice_line_identifier', '1'),
        new Node('BT-129', 'Invoiced_quantity', '3'),
        new Node('BT-130', 'Invoiced_quantity_unit_of_measure_code', 'H87'),
        new Node('BG-29', 'PRICE_DETAILS', null, [], [
            new Node('BT-146', 'Item_net_price', '2.50'),
            new Node('BT-149', 'Item_price_base_quantity', $base),
            new Node('BT-150', 'Item_price_base_quantity_unit_of_measure', 'H87'),
        ]),
    ]),
]));
$shown = $text((new HtmlRenderer($german))->render($line('1.0000'), ['name' => 'b.xml'], 'light'));
check(!str_contains($shown, '/ 1'), 'base quantity "1.0000" is left out');
$shown = $text((new HtmlRenderer($german))->render($line('100'), ['name' => 'b.xml'], 'light'));
check(str_contains($shown, '/ 100 Stück'), 'base quantity 100 is shown');

// Several due dates (CII joins them with ";") are each formatted.
$due = new InvoiceModel('cii', new Node('', 'invoice', null, [], [
    new Node('BT-1', 'Invoice_number', 'D1'), new Node('BT-5', 'Invoice_currency_code', 'EUR'),
    new Node('BT-9', 'Payment_due_date', '2026-11-01;2026-12-01'),
]));
check(str_contains($text((new HtmlRenderer($german))->render($due, ['name' => 'd.xml'], 'light')), '01.11.2026, 01.12.2026'), 'two due dates are both formatted');

// Identifier schemes: known ISO 6523 / EAS codes are named, unknown ones stay
// bare, and item classifications (other code lists) keep the bare code.
$schemes = new InvoiceModel('ubl', new Node('', 'invoice', null, [], [
    new Node('BT-1', 'Invoice_number', 'S1'), new Node('BT-5', 'Invoice_currency_code', 'EUR'),
    new Node('BG-4', 'SELLER', null, [], [
        new Node('BT-27', 'Seller_name', 'Vendeur SARL'),
        new Node('BT-30', 'Seller_legal_registration_identifier', '123456789', ['scheme_identifier' => '0002']),
        new Node('BT-34', 'Seller_electronic_address', 'factures@example.fr', ['scheme_identifier' => 'EM']),
    ]),
    new Node('BG-7', 'BUYER', null, [], [
        new Node('BT-44', 'Buyer_name', 'Käufer GmbH'),
        new Node('BT-47', 'Buyer_legal_registration_identifier', 'X-42', ['scheme_identifier' => '9999']),
    ]),
    new Node('BG-25', 'INVOICE_LINE', null, [], [
        new Node('BT-126', 'Invoice_line_identifier', '1'),
        new Node('BG-31', 'ITEM_INFORMATION', null, [], [
            new Node('BT-153', 'Item_name', 'Schraube'),
            new Node('BT-158', 'Item_classification_identifier', '0088', ['scheme_identifier' => '0088']),
        ]),
    ]),
]));
$shown = $text((new HtmlRenderer($german))->render($schemes, ['name' => 's.xml'], 'light'));
check(str_contains($shown, '123456789 (0002 SIREN)'), 'scheme 0002 is named SIREN');
check(str_contains($shown, 'factures@example.fr (EM)'), 'scheme EM stays a bare code next to an email address');
check(str_contains($shown, 'X-42 (9999)') && !str_contains($shown, '9999 '), 'an unknown scheme stays a bare code');
check(str_contains($shown, '0088 (0088)') && !str_contains($shown, '0088 GLN'), 'item classification codes are not named after the identifier list');

// Units with a plural form: "120 metres", not "120 metre".
$own = $reader->read((string)file_get_contents(TESTS_ROOT . '/fixtures/own/RE-2026-10-0042.xml'));
check(str_contains($text((new HtmlRenderer($english))->render($own, ['name' => 'o.xml'], 'light')), '120 metres'), 'metres take the plural');

// Note subject codes are named like other codes.
$shown = $text($page($plant($cii, '<ram:SubjectCode>ADU</ram:SubjectCode>', '<ram:SubjectCode>REG</ram:SubjectCode>')));
check(str_contains($shown, "REG Rechtliche Angaben\n"), 'note subject REG is named');

// Table columns that are empty in every row are left out.
$ownXml = (string)file_get_contents(TESTS_ROOT . '/fixtures/own/RE-2026-10-0042.xml');
$html = $page($ownXml);
preg_match('~Nachlässe auf Rechnungsebene.*?</table>~s', $html, $allowances);
preg_match('~Aufschlüsselung der Umsatzsteuer.*?</table>~s', $html, $vat);
check(isset($allowances[0], $vat[0]) && !str_contains($allowances[0], 'Grundbetrag') && !str_contains($allowances[0], 'Prozentsatz')
    && str_contains($allowances[0], 'Treuerabatt') && str_contains($allowances[0], '50,00 EUR'), 'allowance table leaves out base amount and percentage when no row has them');
check(isset($vat[0]) && !str_contains($vat[0], 'Befreiungsgrund') && str_contains($vat[0], 'Steuersatz'), 'VAT breakdown leaves out an empty exemption reason column');
$html = $page($plant($ownXml, '<ram:ActualAmount>50.00</ram:ActualAmount>', '<ram:BasisAmount>2500.00</ram:BasisAmount><ram:ActualAmount>50.00</ram:ActualAmount>'));
preg_match('~Nachlässe auf Rechnungsebene.*?</table>~s', $html, $allowances);
check(isset($allowances[0]) && str_contains($allowances[0], 'Grundbetrag') && str_contains($allowances[0], '2.500,00 EUR') && !str_contains($allowances[0], 'Prozentsatz'), 'a column with a value in one row is shown');

// High contrast themes are known and land as the class of the page.
check(HtmlRenderer::isKnownTheme('light-contrast') && HtmlRenderer::isKnownTheme('dark-contrast') && !HtmlRenderer::isKnownTheme('contrast'), 'both high contrast themes are known, nothing else');
$html = (new HtmlRenderer($german))->render($reader->read($cii), ['name' => 'c.xml'], 'dark-contrast');
check(str_contains($html, '<html lang="de" class="dark-contrast">') && str_contains($html, 'html.dark-contrast{'), 'dark-contrast page carries its class and palette');

// The new header (2026-12-18): format names, due date hints, early payment
// discount, credit notes, copy on click.
$label = static function (string $page): string {
    return preg_match('#<span class="format">([^<]*)</span>#', $page, $f) === 1 ? $f[1] : '';
};
$maxUbl = (string)file_get_contents(TESTS_ROOT . '/fixtures/ubl/maxRechnung_ubl.xml');
check($label($peppolPage) === 'Peppol BIS 3.0', 'Peppol BIS is named');
check($label((new HtmlRenderer($german))->render($reader->read(str_replace('#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0', '', $maxUbl)), ['name' => 'x.xml'], 'light')) === 'EN 16931', 'plain EN 16931 is named');
$facturX = (new HtmlRenderer($german))->render($reader->read(str_replace('#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0', '#conformant#urn:factur-x.eu:1p0:extended', $maxUbl)), ['name' => 'r.pdf', 'embedded' => 'factur-x.xml'], 'light');
check($label($facturX) === 'Factur-X EXTENDED', 'Factur-X with its profile, from the attachment name');
check($label((new HtmlRenderer($german))->render($reader->read(str_replace('#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0', '#conformant#urn:factur-x.eu:1p0:extended', $maxUbl)), ['name' => 'r.pdf', 'embedded' => 'zugferd-invoice.xml'], 'light')) === 'ZUGFeRD EXTENDED', 'ZUGFeRD with its profile, from the attachment name');

$hints = static function (string $page): string {
    return preg_match_all('#<span class="pay-hint ([a-z]+)">([^<]*)</span>#', $page, $h, PREG_SET_ORDER) > 0
        // Spec change 2026-12-18 (print study): numbers and units in the hints are
        // joined by no-break spaces; the wording is compared with plain spaces.
        ? str_replace("\u{00A0}", ' ', implode(' | ', array_map(static fn (array $x): string => $x[1] . ':' . $x[2], $h))) : '';
};
$maxModel = $reader->read($maxUbl);
check($hints((new HtmlRenderer($german))->render($maxModel, ['name' => 'x.xml'], 'light')) === '', 'without a date of today no relative hint');
check($hints((new HtmlRenderer($german, '2018-10-25'))->render($maxModel, ['name' => 'x.xml'], 'light')) === 'soon:Fällig in 4 Tagen', 'due in four days');
check($hints((new HtmlRenderer($german, '2018-10-28'))->render($maxModel, ['name' => 'x.xml'], 'light')) === 'soon:Morgen fällig', 'due tomorrow');
check($hints((new HtmlRenderer($german, '2018-10-29'))->render($maxModel, ['name' => 'x.xml'], 'light')) === 'soon:Heute fällig', 'due today');
check($hints((new HtmlRenderer($german, '2018-11-02'))->render($maxModel, ['name' => 'x.xml'], 'light')) === 'overdue:Überfällig seit 29.10.2018', 'overdue');
check($hints((new HtmlRenderer($german, '2018-09-01'))->render($maxModel, ['name' => 'x.xml'], 'light')) === '', 'no hint more than two weeks ahead');

$skonto = $reader->read(str_replace('<cbc:Note>Zahlungsbedingungen gibt es nicht', "<cbc:Note>#SKONTO#TAGE=10#PROZENT=2.00#\nZahlungsbedingungen gibt es nicht", $maxUbl));
check($hints((new HtmlRenderer($german, '2018-10-20'))->render($skonto, ['name' => 'x.xml'], 'light')) === 'soon:Fällig in 9 Tagen | discount:2,00 % Skonto bis 25.10.2018, spart 166,40 EUR', 'the early payment discount runs until the issue date plus its days');
check($hints((new HtmlRenderer($german, '2018-10-26'))->render($skonto, ['name' => 'x.xml'], 'light')) === 'soon:Fällig in 3 Tagen', 'a discount that has run out is not shown');

$creditPage = (new HtmlRenderer($german, '2018-10-25'))->render($reader->read((string)file_get_contents(TESTS_ROOT . '/fixtures/ubl/maxRechnung_creditnote.xml')), ['name' => 'gs.xml'], 'light');
check(str_contains($creditPage, '<details class="pay credit"><summary><span class="pay-label">Gutschriftbetrag</span>'), 'a credit note has its own mark and word');

// Launch fix 2026-12-18: a credit note asks nothing of the reader, so no
// countdown, never overdue, no discount; only the date of the credit.
$creditDue = $reader->read(str_replace('<cbc:InvoiceTypeCode>380</cbc:InvoiceTypeCode>', '<cbc:InvoiceTypeCode>381</cbc:InvoiceTypeCode>', $maxUbl));
check($hints((new HtmlRenderer($german, '2018-11-02'))->render($creditDue, ['name' => 'x.xml'], 'light')) === 'credit:Gutschrift zum 29.10.2018', 'a credit note past its date is not overdue');
check($hints((new HtmlRenderer($german, '2018-10-25'))->render($creditDue, ['name' => 'x.xml'], 'light')) === 'credit:Gutschrift zum 29.10.2018', 'a credit note gets no countdown');
check($hints((new HtmlRenderer($german))->render($creditDue, ['name' => 'x.xml'], 'light')) === 'credit:Gutschrift zum 29.10.2018', 'the date of a credit needs no date of today');
$creditSkonto = $reader->read(str_replace(['<cbc:InvoiceTypeCode>380</cbc:InvoiceTypeCode>', '<cbc:Note>Zahlungsbedingungen gibt es nicht'], ['<cbc:InvoiceTypeCode>381</cbc:InvoiceTypeCode>', "<cbc:Note>#SKONTO#TAGE=10#PROZENT=2.00#\nZahlungsbedingungen gibt es nicht"], $maxUbl));
check($hints((new HtmlRenderer($german, '2018-10-20'))->render($creditSkonto, ['name' => 'x.xml'], 'light')) === 'credit:Gutschrift zum 29.10.2018', 'a credit note offers no early payment discount');
check($hints($creditPage) === '', 'a credit note without a date has no hint');
$creditNoteXml = (string)file_get_contents(TESTS_ROOT . '/fixtures/ubl/maxRechnung_creditnote.xml');
$creditNoteDue = $reader->read(str_replace('<cbc:PaymentID>Verwendungszweck</cbc:PaymentID>', '<cbc:PaymentDueDate>2018-10-29</cbc:PaymentDueDate><cbc:PaymentID>Verwendungszweck</cbc:PaymentID>', $creditNoteXml));
check($hints((new HtmlRenderer($german, '2018-11-02'))->render($creditNoteDue, ['name' => 'gs.xml'], 'light')) === 'credit:Gutschrift zum 29.10.2018', 'a UBL CreditNote with a due date shows the date of the credit');
check($hints((new HtmlRenderer($english, '2018-11-02'))->render($creditDue, ['name' => 'x.xml'], 'light')) === 'credit:Credit as of 2018-10-29', 'the credit hint in English');

$copyPage = (new HtmlRenderer($german))->render($maxModel, ['name' => 'x.xml'], 'light');
check(str_contains($copyPage, '<span class="mono copy"><span class="four">DE') && str_contains($copyPage, '<span class="copy">'), 'IBAN and remittance information are selected with one click');

// Release review 2026-12-17: a staggered discount, the lines in any order.
$staggered = $reader->read(str_replace('<cbc:Note>Zahlungsbedingungen gibt es nicht', "<cbc:Note>#SKONTO#TAGE=20#PROZENT=1.00#\n#SKONTO#TAGE=10#PROZENT=2.00#\nZahlungsbedingungen gibt es nicht", $maxUbl));
check($hints((new HtmlRenderer($german, '2018-10-20'))->render($staggered, ['name' => 'x.xml'], 'light')) === 'soon:Fällig in 9 Tagen | discount:2,00 % Skonto bis 25.10.2018, spart 166,40 EUR', 'the first step of a staggered discount while it runs');
check($hints((new HtmlRenderer($german, '2018-10-26'))->render($staggered, ['name' => 'x.xml'], 'light')) === 'soon:Fällig in 3 Tagen | discount:1,00 % Skonto bis 04.11.2018, spart 83,20 EUR', 'the second step once the first has run out');
check($hints((new HtmlRenderer($german, '2018-11-05'))->render($staggered, ['name' => 'x.xml'], 'light')) === 'overdue:Überfällig seit 29.10.2018', 'no discount once every step has run out');
check(str_contains($hints((new HtmlRenderer($german))->render($staggered, ['name' => 'x.xml'], 'light')), 'discount:2,00 % Skonto bis 25.10.2018'), 'without a date of today the step that runs out first');

// Design for the launch (2026-12-18): the calculation under the amount due.
$calcPage = (new HtmlRenderer($german))->render($maxModel, ['name' => 'x.xml'], 'light');
check(preg_match('#<div class="calcs">.*?<div class="calc final"><span>Zahlbetrag</span><mark class="amount">8.320,00 EUR</mark></div></div>#s', $calcPage) === 1, 'the calculation ends in the amount due with the same mark');
check(str_contains($calcPage, '<span class="pay-show">Berechnung anzeigen</span>') && !str_contains($calcPage, 'Weitere Anpassungen'), 'a calculation that adds up needs no adjustment row');

// Design for the launch (2026-12-18): parties fold to name and place, lines come before the overview.
check(str_contains($html, '<details class="card party"><summary><h3>Verkäufer</h3><span class="name">'), 'a party folds to its name');
check(strpos($html, 'class="cards parties"') < strpos($html, '<nav class="jump"') && strpos($html, 'id="lines"') < strpos($html, 'id="overview"'), 'parties in the head, then lines, then the overview');
check(preg_match('#<details class="fold"><summary><h3>Rechnungsdaten</h3></summary>#', $html) === 1 && preg_match('#<div class="sum" id="totals"><details class="fold" open><summary><h3>Gesamtbeträge#', $html) === 1, 'invoice data starts folded, the totals start open');
check(str_contains($html, '<details class="narrow"><summary><span class="item">') && preg_match('#<span class="mini">[^<]+ × [^<]+ · <span class="nw">USt\. #u', $html) === 1, 'on narrow screens the item opens to quantity, price and VAT');

// Fifth release review 2026-12-18: a negative rounding amount is taken off; the toggle only where there is a calculation.
$roundXml = str_replace('<cbc:PayableAmount currencyID="EUR">336.9</cbc:PayableAmount>', '<cbc:PayableRoundingAmount currencyID="EUR">-0.01</cbc:PayableRoundingAmount><cbc:PayableAmount currencyID="EUR">336.89</cbc:PayableAmount>', (string)file_get_contents(TESTS_ROOT . '/fixtures/ubl/01.01a-INVOICE_ubl.xml'));
$roundPage = (new HtmlRenderer($german))->render($reader->read($roundXml), ['name' => 'x.xml'], 'light');
check(str_contains($roundPage, '<div class="calc"><span>Rundungsbetrag</span><span class="num">&minus; 0,01 EUR</span></div>') && !str_contains($roundPage, 'Weitere Anpassungen'), 'a negative rounding amount is taken off in the calculation');
$emptyToggles = [];
foreach (glob(TESTS_ROOT . '/fixtures/*/*.xml') ?: [] as $fixture) {
    try {
        $fixturePage = (new HtmlRenderer($german))->render($reader->read((string)file_get_contents($fixture)), ['name' => basename($fixture)], 'light');
    } catch (\Throwable) {
        continue;
    }
    if (str_contains($fixturePage, 'class="pay-toggle"') && !str_contains($fixturePage, 'class="calcs"')) {
        $emptyToggles[] = basename($fixture);
    }
}
check($emptyToggles === [], 'the calculation toggle stands only where there is a calculation' . ($emptyToggles === [] ? '' : ': ' . implode(', ', $emptyToggles)));

// Print study 2026-12-18: a number never parts from its unit in the discount hint; a credit note ends in the credit amount.
$skontoPage = (new HtmlRenderer($german, '2018-10-20'))->render($skonto, ['name' => 'x.xml'], 'light');
check(str_contains($skontoPage, "2,00\u{00A0}% Skonto bis 25.10.2018, spart 166,40\u{00A0}EUR"), 'percent and amount stay with their unit at a line break');
check(str_contains($creditPage, '<tr class="due"><th scope="row">Gutschriftbetrag</th>'), 'the totals of a credit note end in the credit amount');
check(str_contains($html, '@bottom-right { content: counter(page)') && str_contains($html, '.head .calcs { display: none; }') && !str_contains($html, 'zirpi-print-source'), 'print: page numbers in the footer, no second calculation in the head, no file name in the style sheet');

// External review 2026-12-18 (P4): white space around an amount is valid
// (xs:decimal collapses it); the calculation keeps the line total instead of
// moving it into "other adjustments".
$spaced = $reader->read(preg_replace('#(<cac:LegalMonetaryTotal>\s*<cbc:LineExtensionAmount currencyID="EUR">)10000.00<#', '$1 10000.00 <', $maxUbl, 1, $spacedCount));
$spacedPage = (new HtmlRenderer($german))->render($spaced, ['name' => 'x.xml'], 'light');
check($spacedCount === 1 && str_contains($spacedPage, '<div class="calc"><span>Summe aller Positionen (netto)</span><span class="num">10.000,00 EUR</span></div>') && !str_contains($spacedPage, 'Weitere Anpassungen'), 'P4: an amount with white space around it counts in the calculation');

// Second external review 2026-12-18 (P2.1): on wide screens only the VAT
// breakdown stands beside the totals; without one, the payment part with the
// GiroCode must not take its place and its table styles (the code was drawn
// 492 by 164 pixels and could not be scanned).
check(preg_match('#<details class="fold vat-breakdown" open><summary><h3>Aufschlüsselung der Umsatzsteuer#u', $calcPage) === 1, 'P2.1: the VAT breakdown fold carries its own class');
check(!str_contains(\OCA\Zirpi\Service\Stylesheet::CSS, '.sum+details.fold') && substr_count(\OCA\Zirpi\Service\Stylesheet::CSS, '.sum+details.vat-breakdown') === 3, 'P2.1: the two column overview places only the VAT breakdown beside the totals');

// P2.2: a rounding amount written ".10" and an amount due written "337." are
// amounts; the calculation names the rounding and needs no other adjustment,
// and the GiroCode pays 337.00.
$shortForms = $reader->read(str_replace('<cbc:PayableAmount currencyID="EUR">336.9</cbc:PayableAmount>', '<cbc:PayableRoundingAmount currencyID="EUR">.10</cbc:PayableRoundingAmount><cbc:PayableAmount currencyID="EUR">337.</cbc:PayableAmount>', (string)file_get_contents(TESTS_ROOT . '/fixtures/ubl/01.01a-INVOICE_ubl.xml')));
$shortPage = (new HtmlRenderer($german))->render($shortForms, ['name' => 'x.xml'], 'light');
check(str_contains($shortPage, '<div class="calc"><span>Rundungsbetrag</span><span class="num">+ 0,10 EUR</span></div>') && !str_contains($shortPage, 'Weitere Anpassungen'), 'P2.2: ".10" counts as the rounding amount in the calculation');
check((\OCA\Zirpi\Payment\GiroCode::fromInvoice($shortForms)['amount'] ?? null) === '337.00', 'P2.2: an amount due written "337." gets its GiroCode');

// Second external review 2026-12-18 (P3.1): on a phone a closed line loses its
// marking even when its details stay open inside it (measured in Chromium:
// open the line, open its details, close the line).
check(str_contains(\OCA\Zirpi\Service\Stylesheet::CSS, 'table.lines tbody tr:has(details.narrow:not([open])):not(:has(:focus-visible)) td:first-child{box-shadow:none'), 'P3.1: a closed line on a phone is not marked');

// Second external review 2026-12-18 (P3.3): the labels of a line's details
// take at most half the width and wrap beyond, so open lines with field ids
// no longer widen the table between 701 and 800 pixels (measured: 28 cases
// at 701 pixels before, none at any width after).
check(str_contains(\OCA\Zirpi\Service\Stylesheet::CSS, 'dl.details{display:grid;grid-template-columns:fit-content(50%) minmax(0,1fr);'), 'P3.3: the label column of line details is bounded');

// Second external review 2026-12-18 (P2.4): print reloads the page, so the
// page can be pinned to the file version that was opened. The version the
// Viewer reports may come with the quotes of a WebDAV etag.
check(\OCA\Zirpi\Service\InvoiceFile::versionChanged('"6584f1a2"', '6584f1a2') === false && \OCA\Zirpi\Service\InvoiceFile::versionChanged('', '6584f1a2') === false, 'P2.4: the same version, or none asked for, is no change');
check(\OCA\Zirpi\Service\InvoiceFile::versionChanged('6584f1a2', '77aa00b1') === true, 'P2.4: another version of the file is a change');

// Tab bar (Chris 2026-12-18, "Ja, Reiter umbauen"): "Summen & Zahlung" and
// "Weitere Angaben" instead of "Übersicht" and "Zusätze"; the attachments tab
// only with attachments, then with their number. The anchors stay.
$tabs = static function (string $page): array {
    preg_match('#<nav class="jump"[^>]*>(.*?)</nav>#s', $page, $nav);
    preg_match_all('#<a href="\#([a-z]+)[^"]*">(.*?)</a>#s', $nav[1] ?? '', $a, PREG_SET_ORDER);
    return array_map(static fn (array $x): string => $x[1] . '=' . html_entity_decode(strip_tags(str_replace('<span class="count">', ' ', $x[2]))), $a);
};
$noAttachments = (new HtmlRenderer($german))->render($reader->read((string)file_get_contents(TESTS_ROOT . '/fixtures/ubl/01.01a-INVOICE_ubl.xml')), ['name' => 'x.xml'], 'light');
check($tabs($noAttachments) === ['lines=Positionen', 'overview=Summen & Zahlung', 'supplements=Weitere Angaben'], 'tabs: new names, no attachments tab without attachments');
check($tabs($calcPage) === ['lines=Positionen', 'overview=Summen & Zahlung', 'supplements=Weitere Angaben', 'attachments=Anlagen 2'], 'tabs: with attachments the tab shows their number');
check(str_contains($calcPage, '<section id="overview"><h2>Summen &amp; Zahlung</h2>') && str_contains($calcPage, '<section id="supplements"><h2>Weitere Angaben</h2>'), 'tabs: the sections carry the same names');
check(str_contains($calcPage, '<a href="#attachments">Anlagen<span class="count">2</span></a>'), 'tabs: the number is a muted count, as in the lines heading');
// Measured in every language at 320 to 480 pixels: four tabs run out of a
// phone's bar in de, en, fr, nl and pl unless a tab may break its name.
check(str_contains(\OCA\Zirpi\Service\Stylesheet::CSS, "@media screen and (max-width:480px){\nbody{--bar:54px}\nnav.jump a{flex:0 1 auto;white-space:normal;"), 'tabs: on a phone a tab name may break onto two lines');

// Third external review 2026-12-18: the probe opens a file only when its
// type can hold an invoice and its size is within the limit of that type
// (a JPEG or ZIP was read for 64 KiB, a file over the limit still opened).
check(\OCA\Zirpi\Service\InvoiceFile::probeable('application/xml', 1024) && \OCA\Zirpi\Service\InvoiceFile::probeable('application/pdf', 50 * 1024 * 1024) && \OCA\Zirpi\Service\InvoiceFile::probeable('application/pkcs7-mime', 4096), 'probe: invoice types within their size limit are opened');
check(!\OCA\Zirpi\Service\InvoiceFile::probeable('image/jpeg', 1024) && !\OCA\Zirpi\Service\InvoiceFile::probeable('application/zip', 1024), 'probe: a type that holds no invoice is not opened');
check(!\OCA\Zirpi\Service\InvoiceFile::probeable('application/xml', 20 * 1024 * 1024 + 1) && !\OCA\Zirpi\Service\InvoiceFile::probeable('application/pdf', 50 * 1024 * 1024 + 1) && !\OCA\Zirpi\Service\InvoiceFile::probeable('application/xml', 0), 'probe: a file over the limit of its type, or an empty one, is not opened');

// On a phone the VAT breakdown, the allowances and charges and the attachments
// are one block per row: as columns, the amounts squeezed the first one to
// single letters. Every cell carries its label for that; tests/layout/check.py
// measures the result in a browser.
$blocksPage = (new HtmlRenderer($german))->render($reader->read($maxUbl), ['name' => 'x.xml'], 'light', true);
preg_match('#<details class="fold vat-breakdown".*?</details>#s', $blocksPage, $vatFold);
check(preg_match('#<table class="stack">.*?<td class="side"><span class="lbl"><span class="txt">Umsatzsteuerkategorie</span> <span class="bt">BT-118</span></span><span class="val"><span class="code">S</span> Normalsatz</span></td><td class="num lead"><span class="lbl"><span class="txt">Steuersatz</span> <span class="bt">BT-119</span></span><span class="val"><span class="num">7,00 %</span></span></td>#s', $vatFold[0] ?? '') === 1, 'phone: category and rate of a VAT row carry their labels and field numbers');
check(preg_match('#<td class="num row"><span class="lbl"><span class="txt">Bemessungsgrundlage</span>.*?</td><td class="num strong"><span class="lbl"><span class="txt">Steuerbetrag</span>#s', $vatFold[0] ?? '') === 1, 'phone: the taxable amount is a row, the VAT amount the strong one');
check(substr_count($blocksPage, '<table class="stack">') === 4, 'phone: VAT, allowances, charges and attachments are the tables that become blocks');
$noRate = (new HtmlRenderer($german))->render($reader->read(preg_replace('#<cbc:ID>E</cbc:ID>\s*<cbc:Percent>0(?:\.0+)?</cbc:Percent>#', '<cbc:ID>O</cbc:ID>', $maxUbl)), ['name' => 'x.xml'], 'light');
check(str_contains($noRate, '<td class="num none"><span class="lbl"><span class="txt">Steuersatz</span></span>'), 'phone: a row without a rate marks the empty cell, so that the category leads the block');
check(preg_match('/^\.narrow,\.lbl[^{]*\{display:none\}$/m', \OCA\Zirpi\Service\Stylesheet::CSS) === 1, 'phone: the labels show on a phone only, not on a desktop or in print');

// What the keyboard reaches stops below the tab bar, also where its tabs take
// two lines: every place that names a scroll margin takes it from the height
// of the bar (measured 48, 44 and up to 53.2 pixels; tests/layout/check.py).
$css = \OCA\Zirpi\Service\Stylesheet::CSS;
check(str_contains($css, 'main :is(summary,a,.scroll){scroll-margin-top:max(calc(var(--bar) + 8px),4em)}') && preg_match('/scroll-margin-top:(?!calc\(var\(--bar\)|max\(calc\(var\(--bar\))/', $css) === 0, 'focus: no control comes to rest under the tab bar, which grows with the text');
check(preg_match('/body\{--measure:1184px;--bar:48px;/', $css) === 1 && str_contains($css, "(max-width:480px){\nbody{--bar:54px}\n"), 'focus: the bar is taller where a tab breaks onto two lines');

// Every class the stylesheet names is one the page can carry: a rule for a
// class that no longer exists does nothing, and nobody notices.
$markup = '';
foreach ([...(glob(APP_ROOT . '/lib/Rendering/*.php') ?: []), APP_ROOT . '/lib/Service/HtmlRenderer.php'] as $file) {
    preg_match_all('/class="([^"]*)"|\'([a-z][a-z -]*)\'/', (string)file_get_contents($file), $written);
    $markup .= ' ' . implode(' ', [...$written[1], ...$written[2]]);
}
preg_match_all('/\.([a-z][a-z0-9-]*)(?=[^{}]*\{)/', preg_replace('#/\*.*?\*/#s', '', $css) ?? '', $named);
$unknown = array_filter(array_unique($named[1]), static fn (string $class): bool => !str_starts_with($class, 'depth') && preg_match('/(?<![\w-])' . preg_quote($class, '/') . '(?![\w-])/', $markup) !== 1);
check($unknown === [], 'stylesheet: every class it names is in the markup, not ' . implode(', ', $unknown));

// Printed pages after the first name the invoice beside the page number. The
// number is foreign text inside a CSS string: whatever it holds, the style
// sheet gets letters, digits, spaces and escapes, and stays the only one.
$numbered = static fn (string $number): string => (new HtmlRenderer($german))->render($reader->read(preg_replace('#(<cbc:CustomizationID>.*?</cbc:CustomizationID>.*?)<cbc:ID>[^<]*</cbc:ID>#s', '$1<cbc:ID>' . addcslashes(htmlspecialchars($number, ENT_XML1 | ENT_QUOTES), '\\$') . '</cbc:ID>', $maxUbl, 1)), ['name' => 'x.xml'], 'light');
$footerOf = static function (string $page): string {
    $style = explode('</style>', explode('<style>', $page, 2)[1] ?? '', 2)[0];
    return substr($style, strlen(\OCA\Zirpi\Service\Stylesheet::CSS));
};
$readable = static fn (string $css): string => preg_replace_callback('/\\\\([0-9A-F]{6}) /', static fn (array $hex): string => mb_chr((int)hexdec($hex[1]), 'UTF-8'), preg_match('/content:"([^"]*)"/', $css, $m) === 1 ? $m[1] : '') ?? '';
$plainFooter = $footerOf($numbered('RE-2026/42'));
check($plainFooter === "\n@page {@bottom-right{content:\"Rechnung RE\\00002D 2026\\00002F 42\" \"   \" \"\\B7\" \"   \" counter(page) \"  /  \" counter(pages)}}\n@page :first{@bottom-right{content:counter(page) \"  /  \" counter(pages)}}\n", 'print: pages after the first name the invoice, the first keeps its footer');
$guard = new \OCA\Zirpi\Service\OutputGuard();
foreach ([
    'quote' => '42"; } } body { display: none } @page { @top-left { content: "x',
    'single quote' => "42'}*{display:none}",
    'backslash' => '42\\',
    'escape' => '42\\22 \\',
    'end of style' => '42</style><script>alert(1)</script>',
    'comment' => '42/*',
    'comment end' => '42*/ @import "//example.org/x.css";',
    'markup' => '42<!-- ]]> {{}}',
] as $what => $hostile) {
    $page = $numbered($hostile);
    $guard->check($page);
    check(preg_match('/^\n@page \{@bottom-right\{content:"[A-Za-z0-9 \\\\]*" "   " "\\\\B7" "   " counter\(page\) "  \/  " counter\(pages\)\}\}\n@page :first\{[^"\\\\<]*"  \/  " counter\(pages\)\}\}\n$/D', $footerOf($page)) === 1 && str_starts_with($readable($footerOf($page)), 'Rechnung 42'), "print: a number with {$what} stays text of the footer");
}
$footerNumber = \OCA\Zirpi\Rendering\PrintFooter::number(...);
check($footerNumber("A\nB\r\tC\u{2028}D\u{202E}E\u{0007}F") === 'A B C D E F', 'print: line breaks, control and direction characters become spaces');
check($footerNumber(str_repeat('9', 40)) === str_repeat('9', 40) && $footerNumber(str_repeat('ä', 5000)) === str_repeat('ä', 39) . "\u{2026}", 'print: a number of 40 characters stays, a longer one is cut');
check($footerNumber("\xC3\x28 7") !== '' && $footerNumber(" \u{200B}\u{00A0}") === '' && $footerNumber(null) === '', 'print: broken text does no harm, nothing visible is no number');
check(\OCA\Zirpi\Rendering\PrintFooter::css(['']) === '', 'print: without a number the footer is the one of before');
check(str_contains($readable($footerOf((new HtmlRenderer($german))->render($reader->read((string)file_get_contents(TESTS_ROOT . '/fixtures/own/GS-2026-10-0007.xml')), ['name' => 'x.xml'], 'light'))), 'Gutschrift GS-2026-10-0007'), 'print: a credit note is called one');
// Several invoices in one file: each names its own number, never the first one's.
$batchFooter = \OCA\Zirpi\Rendering\PrintFooter::css(['Rechnung A', '', 'Rechnung C']);
check(str_contains($batchFooter, '@media print{.invoice:nth-child(3){page:invoice-3}}') && str_contains($batchFooter, '@page invoice-3{@bottom-right{content:"Rechnung C"') && str_contains($batchFooter, '@page invoice-1:first{') && !str_contains($batchFooter, 'invoice-2'), 'print: each invoice of a file has pages of its own');

// With the text enlarged on the phone, label and amount no longer fit side by
// side: the amount moves below its label and stays inside the block.
check(str_contains($css, 'table.stack td{display:flex;flex-wrap:wrap;') && str_contains($css, 'table.stack .val{min-width:0;margin-inline-start:auto;') && str_contains($css, 'table.stack td.num,table.stack .val .num{white-space:normal}'), 'phone: amounts wrap below their label when the text is large');

// With large text the tabs need several rows. The bar then is no longer kept
// at the top, where it covered the focus and a third of a phone, and it wraps
// instead of cutting a tab off. The rule exists for every screen width.
$noStick = 'nav.jump{position:static;flex-wrap:wrap;overflow:visible;';
check(substr_count($css, $noStick) === 4 && preg_match_all('/@container page \(max-width:\d+em\)\{nav\.jump\{position:static/', $css) === 4, 'large text: the tab bar wraps and scrolls away, measured against the size of the text');

// With large text an item of the lines table was left with two letters a line
// beside its amount. The amount then goes below it, with its name, as a total
// goes below its label; wider screens let the table scroll in its box.
check(preg_match('#<td class="num"><span class="lbl">Gesamt \(netto\)</span><span class="val">[\d.,]+ EUR</span></td></tr>#', $calcPage) === 1, 'large text: the amount of a line carries its name, which only shows below the item');
check(str_contains($css, "@container lines (max-width:19em){\ntable.lines,table.lines tbody{display:block}") && str_contains($css, "@container page (max-width:22em){\ntable.totals,table.totals tbody{display:block}") && str_contains($css, "@media screen and (min-width:701px){\ntable.lines{min-width:46em}\n}"), 'large text: lines and totals change by the room the text has, not by the width of the screen alone');
// Attachments: nothing without any, but every document the invoice names
// stays, also one without a file, without a name, or with a file that is empty.
$docsOf = static function (string $reference) use ($reader, $german): string {
    $xml = preg_replace('#<cac:AccountingSupplierParty>#', $reference . '$0', (string)file_get_contents(TESTS_ROOT . '/fixtures/ubl/01.01a-INVOICE_ubl.xml'), 1);
    $page = (new HtmlRenderer($german))->render($reader->read($xml), ['name' => 'x.xml'], 'light');
    return preg_match('#<section id="attachments">.*?</section>#s', $page, $found) === 1 ? html_entity_decode(strip_tags($found[0])) : '';
};
check($docsOf('') === '', 'attachments: none, no section');
check(str_contains($docsOf('<cac:AdditionalDocumentReference><cbc:ID>LV-7</cbc:ID></cac:AdditionalDocumentReference>'), 'LV-7'), 'attachments: a document that is only referred to stays listed');
check(str_contains($docsOf('<cac:AdditionalDocumentReference><cbc:ID>LV-8</cbc:ID><cac:Attachment><cac:ExternalReference><cbc:URI>https://example.org/lv8</cbc:URI></cac:ExternalReference></cac:Attachment></cac:AdditionalDocumentReference>'), 'https://example.org/lv8'), 'attachments: a document at another place stays listed');
check(str_contains($docsOf('<cac:AdditionalDocumentReference><cbc:ID>LV-9</cbc:ID><cac:Attachment><cbc:EmbeddedDocumentBinaryObject mimeCode="application/pdf" filename="leer.pdf"></cbc:EmbeddedDocumentBinaryObject></cac:Attachment></cac:AdditionalDocumentReference>'), 'LV-9'), 'attachments: one whose file is empty stays listed');

// Review 2026-12-21, P2.6: a credit note with two payment instructions and
// a due date each names both, in the header and in the copied summary.
$rtCredit = (string)file_get_contents(TESTS_ROOT . '/fixtures/ubl/maxRechnung_creditnote.xml');
$rtMeans = '<cac:PaymentMeans><cbc:PaymentMeansCode>30</cbc:PaymentMeansCode><cbc:PaymentDueDate>%s</cbc:PaymentDueDate><cac:PayeeFinancialAccount><cbc:ID>DE84600400710561515801</cbc:ID></cac:PayeeFinancialAccount></cac:PaymentMeans>';
$rtTwoDue = (new InvoiceReader())->read((string)preg_replace('#<cac:PaymentMeans>.*?</cac:PaymentMeans>#s', sprintf($rtMeans, '2026-12-24') . sprintf($rtMeans, '2026-12-30'), $rtCredit, 1));
$rtTwoDuePage = (new HtmlRenderer(Translator::english()))->render($rtTwoDue, ['name' => 'x.xml'], 'light');
preg_match('#<dl class="keyfacts">.*?</dl>#s', $rtTwoDuePage, $rtFacts);
check(str_contains($rtFacts[0] ?? '', '2026-12-24, 2026-12-30'), 'P2.6: the header names both due dates of the credit note');
$rtTwoDueText = (new \OCA\Zirpi\Rendering\Summary(Translator::english()))->text([$rtTwoDue]);
check(str_contains($rtTwoDueText, '2026-12-24, 2026-12-30'), 'P2.6: so does the copied summary');

// Review 2026-12-21, P3.10: the scheme of an object identifier on a line
// stands beside it, as for the one of the invoice (BT-18).
$rtLines = (new HtmlRenderer(Translator::english()))->render((new InvoiceReader())->read((string)file_get_contents(TESTS_ROOT . '/fixtures/cii/01.01_comprehensive_test_uncefact.xml')), ['name' => 'x.xml'], 'light');
check(str_contains($rtLines, 'ANG987654321 (ABZ)'), 'P3.10: a line shows its object identifier with the scheme');

// Code review 2026-12-22: names for every type code and unit that the readers
// produce themselves, and the numbers of an item's classification and attributes.
$crNamed = static fn (string $class, string $constant): array => array_values((new \ReflectionClassConstant($class, $constant))->getValue());
foreach (['FatturaPaReader', 'KsefReader', 'EbInterfaceReader'] as $crReader) {
    $crTypes = $crNamed('OCA\\Zirpi\\Reader\\' . $crReader, 'DOCUMENT_TYPES');
    check(array_diff($crTypes, array_map('strval', array_keys(\OCA\Zirpi\Service\CodeLists::INVOICE_TYPES))) === [], "{$crReader}: every type code it gives has a name");
}
check(array_diff($crNamed('OCA\\Zirpi\\Reader\\FacturaeReader', 'UNITS'), array_keys(\OCA\Zirpi\Service\CodeLists::UNITS)) === [], 'FacturaeReader: every unit it gives has a name');
$crNode = static fn (string $id, ?string $value, array $children = [], array $attrs = []): \OCA\Zirpi\Model\Node => new \OCA\Zirpi\Model\Node($id, $id, $value, $attrs, $children);
$crPage = (new \OCA\Zirpi\Service\HtmlRenderer(\OCA\Zirpi\Service\Translator::english()))->render(new \OCA\Zirpi\Model\InvoiceModel('ubl-invoice', $crNode('invoice', null, [
    $crNode('BT-1', 'R-1'),
    $crNode('BG-25', null, [$crNode('BT-126', '1'), $crNode('BG-31', null, [$crNode('BT-153', 'Item'), $crNode('BT-158', '4711', [], ['scheme_identifier' => 'STI']), $crNode('BG-32', null, [$crNode('BT-160', 'Colour'), $crNode('BT-161', 'red')])])]),
])), ['name' => 'x.xml'], 'light', true);
check(str_contains($crPage, '<dt>Classification <span class="bt">BT-158</span>') && str_contains($crPage, '<dt>Colour <span class="bt">BT-160, BT-161</span>'), 'X-ray numbers the classification and the attributes of an item');
