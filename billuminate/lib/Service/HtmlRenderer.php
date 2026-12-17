<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Billuminate\Service;

use OCA\Billuminate\Model\InvoiceModel;
use OCA\Billuminate\Model\Node;

/**
 * Turns the EN 16931 model into one self-contained HTML document: overview,
 * lines, supplements, attachments, reachable through a jump bar of anchors.
 *
 * Every value from the invoice is foreign text and leaves this class only
 * through e(); the page has no script, no external resource, and its only
 * style sheet is the embedded one. Multi-line free text keeps its line
 * breaks through CSS (white-space: pre-wrap), not through markup.
 */
final class HtmlRenderer {
    public const THEME_LIGHT = 'light';
    public const THEME_DARK = 'dark';
    /** Nextcloud's high contrast themes, light and dark. */
    public const THEME_LIGHT_CONTRAST = 'light-contrast';
    public const THEME_DARK_CONTRAST = 'dark-contrast';

    /**
     * Lines beyond this count are not rendered; a notice says how many. The
     * limit is per page, across all invoices of a file.
     */
    public const MAX_LINES = 5000;

    /** Lines still to be rendered on this page. */
    private int $lineBudget = self::MAX_LINES;

    private Format $format;
    private string $currency = '';

    /** Whether labels carry the ids of the EN 16931 terms ("BT-1"). */
    private bool $showIds = false;

    /**
     * Appended to the section anchors of the second and later invoice of a
     * file ("-2"), so that every jump link stays within its own invoice.
     */
    private string $anchor = '';

    /**
     * Column labels of the lines table, repeated on every cell as data-label
     * so the narrow layout (cards instead of a table) can show them.
     *
     * @var list<string>
     */
    private array $lineLabels = [];

    /** One line of BT-20 in the machine form XRechnung prescribes (BR-DE-18). */
    private const TERMS_LINE = '/^#(SKONTO|VERZUG)#TAGE=(\d+)#PROZENT=(\d+\.\d{2})(?:#BASISBETRAG=(-?\d+\.\d{2}))?#\s*$/D';

    /**
     * @param ?string $today the reader's date (YYYY-MM-DD) for the due date
     *        hint ("due in 3 days"); null leaves relative hints out
     */
    public function __construct(
        private readonly Translator $tr,
        private readonly ?string $today = null,
    ) {
        $this->format = Format::forLanguage($tr->language);
    }

    public static function isKnownTheme(string $theme): bool {
        return in_array($theme, [self::THEME_LIGHT, self::THEME_DARK, self::THEME_LIGHT_CONTRAST, self::THEME_DARK_CONTRAST], true);
    }

    /**
     * @param array{name: string, embedded?: ?string} $source file name, and the
     *        attachment name when the XML came out of a PDF
     * @param bool $showIds whether labels carry the ids of the terms they show
     */
    public function render(InvoiceModel $model, array $source, string $theme, bool $showIds = false): string {
        return $this->renderAll([$model], $source, $theme, $showIds);
    }

    /**
     * One page for every invoice of a file, one after the other. A FatturaPA
     * may bundle several invoices for the same seller and buyer.
     *
     * @param non-empty-list<InvoiceModel> $models
     * @param array{name: string, embedded?: ?string} $source
     */
    public function renderAll(array $models, array $source, string $theme, bool $showIds = false): string {
        $this->showIds = $showIds;
        $this->lineBudget = self::MAX_LINES;
        $body = '';
        $title = '';
        $count = count($models);
        foreach ($models as $i => $model) {
            $this->anchor = $i === 0 ? '' : '-' . ($i + 1);
            [$heading, $html] = $this->invoice($model, $source, $i + 1, $count);
            $title = $title === '' ? $heading : $title;
            $body .= $count === 1 ? $html : '<div class="invoice">' . $html . '</div>';
        }
        $this->anchor = '';
        return $this->page($title, $body, $theme);
    }

    /**
     * Header and main part of one invoice.
     *
     * @return array{0: string, 1: string} title, HTML
     */
    private function invoice(InvoiceModel $model, array $source, int $position, int $count): array {
        $this->currency = (string)$model->value('BT-5');
        $isCredit = $model->format === Detector::UBL_CREDITNOTE
            || in_array((string)$model->value('BT-3'), CodeLists::CREDIT_TYPES, true);
        $title = $this->t($isCredit ? 'Credit note %s' : 'Invoice %s', [(string)$model->value('BT-1')]);

        $label = $this->formatLabel($model, $source);
        $body = '<header class="top" id="top' . $this->anchor . '">'
            . '<div class="head"><div class="ident">'
            . '<div class="titleline"><h1>' . $this->e($title) . '</h1>'
            . ($label !== '' ? '<span class="format">' . $this->e($label) . '</span>' : '') . '</div>'
            . $this->keyFacts($model)
            . '</div>' . $this->amountDue($model, $isCredit) . '</div>'
            . ($count > 1 ? '<p class="notice">' . $this->e($this->t('Invoice %1$s of %2$s in this file', [(string)$position, (string)$count])) . '</p>' : '')
            . '<details class="source"><summary>' . $this->e($this->t('Display only, not a validation')) . '</summary>'
            . '<p class="notice">' . $this->e($this->notice($model, $source)) . '</p></details>'
            . ($this->profile($model) === 'extended'
                ? '<p class="notice">' . $this->e($this->t('Profile EXTENDED: details beyond the European standard EN 16931 are not shown.')) . '</p>'
                : '')
            . '<nav class="jump" aria-label="' . $this->e($this->t('Sections')) . '">'
            . '<a href="#overview' . $this->anchor . '">' . $this->e($this->t('Overview')) . '</a>'
            . '<a href="#lines' . $this->anchor . '">' . $this->e($this->t('Lines')) . '</a>'
            . '<a href="#supplements' . $this->anchor . '">' . $this->e($this->t('Supplements')) . '</a>'
            . '<a href="#attachments' . $this->anchor . '">' . $this->e($this->t('Attachments')) . '</a>'
            . '</nav></header>'
            . '<main>'
            . $this->overview($model)
            . $this->lines($model)
            . $this->supplements($model)
            . $this->attachments($model)
            . '</main>';

        return [$title, $body];
    }

    /**
     * What a reader looks for first, in one line under the title: invoice
     * date, due date and seller. The amount due stands beside them (see
     * amountDue). The same values stay in the overview below; a value the
     * invoice does not carry is left out.
     */
    private function keyFacts(InvoiceModel $m): string {
        $rows = [
            [$this->t('Invoice date'), $this->format->date($m->value('BT-2')), 'BT-2'],
            [$this->t('Due date'), $this->dates($m->value('BT-9')), 'BT-9'],
            [$this->t('Seller'), (string)$m->find('BG-4')?->value('BT-27'), 'BT-27'],
        ];
        // Each label and value form a group (a div inside dl is valid HTML),
        // so the groups can sit side by side and wrap as a whole.
        $html = '';
        foreach ($rows as [$label, $value, $ids]) {
            if (trim($value) === '') {
                continue;
            }
            $html .= '<div><dt>' . $this->e($label) . $this->bt($ids) . '</dt><dd>' . $this->e($value) . '</dd></div>';
        }
        return $html === '' ? '' : '<dl class="keyfacts">' . $html . '</dl>';
    }

    /**
     * The amount due, marked like a highlighter, in the corner of the header.
     * It links to the totals, where the same mark shows how the amount comes
     * about; below it, when they apply, when it is due and until when an
     * early payment discount runs. A credit note gets its own colour and word.
     */
    private function amountDue(InvoiceModel $m, bool $isCredit): string {
        $raw = $m->find('BG-22')?->value('BT-115');
        $amount = $this->format->amount($raw, $this->currency);
        if (trim($amount) === '') {
            return '';
        }
        $hints = '';
        foreach ($this->dueHints($m, (string)$raw) as [$class, $text]) {
            $hints .= '<span class="pay-hint ' . $class . '">' . $this->e($text) . '</span>';
        }
        return '<a class="pay' . ($isCredit ? ' credit' : '') . '" href="#totals' . $this->anchor . '">'
            . '<span class="pay-label">' . $this->e($this->t($isCredit ? 'Credit amount' : 'Amount due for payment')) . $this->bt('BT-115') . '</span>'
            . '<mark class="amount">' . $this->e($amount) . '</mark>' . $hints . '</a>';
    }

    /**
     * Short hints under the amount due: how far off the due date is (only
     * with a date of today, and only within two weeks or when it has passed)
     * and the last day of an early payment discount from the XRechnung terms
     * while it still runs. Nothing when nothing is to be paid.
     *
     * @return list<array{0: string, 1: string}> class, text
     */
    private function dueHints(InvoiceModel $m, string $raw): array {
        if (!is_numeric($raw) || (float)$raw <= 0) {
            return [];
        }
        $hints = [];
        $today = $this->day($this->today);
        $due = $this->day((string)$m->value('BT-9'));
        if ($today !== null && $due !== null) {
            $days = (int)$today->diff($due)->format('%r%a');
            $text = match (true) {
                $days < 0 => $this->t('Overdue since %s', [$this->format->date($due->format('Y-m-d'))]),
                $days === 0 => $this->t('Due today'),
                $days === 1 => $this->t('Due tomorrow'),
                $days <= 14 => $this->t('Due in %s days', [(string)$days]),
                default => '',
            };
            if ($text !== '') {
                $hints[] = [$days < 0 ? 'overdue' : 'soon', $text];
            }
        }
        // XRechnung may stagger the discount (2 % for 7 days, 1 % for 14);
        // the header names the step that runs out first among those still
        // running, in whatever order the lines stand.
        $issued = $this->day((string)$m->value('BT-2'));
        $steps = [];
        foreach ($this->values($m->root, 'BT-20') as $terms) {
            foreach (preg_split('/\r?\n|;/', $terms) ?: [] as $line) {
                if ($issued !== null && preg_match(self::TERMS_LINE, trim($line), $t) === 1 && $t[1] === 'SKONTO') {
                    $until = $issued->modify('+' . (int)$t[2] . ' days');
                    if ($today === null || $today <= $until) {
                        $steps[] = [$until, $t[3]];
                    }
                }
            }
        }
        usort($steps, static fn (array $a, array $b): int => $a[0] <=> $b[0] ?: (float)$b[1] <=> (float)$a[1]);
        if ($steps !== []) {
            [$until, $percent] = $steps[0];
            $hints[] = ['discount', $this->t('%1$s early payment discount until %2$s', [$this->format->percent($percent), $this->format->date($until->format('Y-m-d'))])];
        }
        return $hints;
    }

    /** A plain date (YYYY-MM-DD) as a day, or null for anything else. */
    private function day(?string $iso): ?\DateTimeImmutable {
        if ($iso === null || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $iso) !== 1) {
            return null;
        }
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $iso, new \DateTimeZone('UTC'));
        return $day !== false && $day->format('Y-m-d') === $iso ? $day : null;
    }

    /**
     * A short name of the format and its version for the title line, such
     * as "XRechnung 3.0", "Factur-X EN 16931" or "KSeF FA (3)". Empty when
     * the specification identifier names nothing known.
     */
    private function formatLabel(InvoiceModel $model, array $source): string {
        $spec = trim((string)$model->value('BG-2/BT-24'));
        $lower = strtolower($spec);
        switch ($model->format) {
            case Detector::FATTURAPA:
                return preg_match('/^FP[AR](\d)(\d)$/D', $spec, $v) === 1 ? "FatturaPA {$v[1]}.{$v[2]}" : 'FatturaPA';
            case Detector::KSEF:
                return preg_match('/^(FA\s*\(\d+\))/', $spec, $v) === 1 ? 'KSeF ' . $v[1] : 'KSeF';
            case Detector::EBINTERFACE:
            case Detector::FACTURAE:
                return $spec;
        }
        if (preg_match('/xrechnung_(\d+\.\d+)/', $lower, $v) === 1) {
            return 'XRechnung ' . $v[1];
        }
        if (str_contains($lower, 'peppol.eu:2017:poacc:billing:3.0')) {
            return 'Peppol BIS 3.0';
        }
        $profile = match (true) {
            str_ends_with($lower, ':minimum') => 'MINIMUM',
            str_ends_with($lower, ':basicwl') => 'BASIC WL',
            str_ends_with($lower, ':basic') => 'BASIC',
            str_ends_with($lower, ':extended') => 'EXTENDED',
            $lower === 'urn:cen.eu:en16931:2017' => 'EN 16931',
            default => '',
        };
        if ($profile === '') {
            return '';
        }
        $embedded = strtolower((string)($source['embedded'] ?? ''));
        $family = match (true) {
            str_starts_with($embedded, 'zugferd') => 'ZUGFeRD',
            $embedded !== '' || str_contains($lower, 'factur-x') => 'Factur-X',
            default => '',
        };
        return trim($family . ' ' . $profile);
    }

    /** An error page in the same frame and style, for refusals and failures. */
    public function renderError(string $heading, string $message, string $theme): string {
        $body = '<main><section class="error"><h1>' . $this->e($heading) . '</h1>'
            . '<p>' . $this->e($message) . '</p></section></main>';
        return $this->page($heading, $body, $theme);
    }

    private function notice(InvoiceModel $model, array $source): string {
        $syntax = match ($model->format) {
            Detector::UBL_INVOICE => 'UBL Invoice',
            Detector::UBL_CREDITNOTE => 'UBL CreditNote',
            Detector::FATTURAPA => 'FatturaPA',
            Detector::KSEF => 'KSeF',
            Detector::EBINTERFACE => 'ebInterface',
            Detector::FACTURAE => 'Facturae',
            default => 'UN/CEFACT CII',
        };
        $file = ($source['embedded'] ?? null) !== null
            ? $this->t('%1$s embedded in %2$s', [(string)$source['embedded'], $source['name']])
            : $source['name'];
        $spec = (string)$model->value('BG-2/BT-24');
        return $this->t('Source: %1$s, %2$s, %3$s', [$file, $syntax, $spec]);
    }

    /**
     * The ZUGFeRD / Factur-X profile when it is one the page has to say
     * something about: "minimum" and "basicwl" carry no lines at all, and
     * "extended" carries fields beyond EN 16931 that the KoSIT mapping, and
     * with it this page, does not know. Empty for every other document.
     */
    private function profile(InvoiceModel $model): string {
        $spec = strtolower(trim((string)$model->value('BG-2/BT-24')));
        return preg_match('/:(?:1p0|2p0):(minimum|basicwl|extended)$/D', $spec, $m) === 1 ? $m[1] : '';
    }

    /**
     * Every value a term has below a node. EN 16931 allows most terms once,
     * but both syntaxes can carry more (two source elements mapped to the same
     * term, or a repeatable element); the page must not drop the second one.
     *
     * @return list<string>
     */
    private function values(?Node $node, string $id): array {
        $values = [];
        foreach ($node?->childrenOf($id) ?? [] as $child) {
            if ($child->value !== null && $child->value !== '') {
                $values[] = $child->value;
            }
        }
        return $values;
    }

    // ---------------------------------------------------------------- overview

    private function overview(InvoiceModel $m): string {
        $html = '<section id="overview' . $this->anchor . '"><h2>' . $this->e($this->t('Overview')) . '</h2>';

        $html .= '<div class="cards">'
            . $this->partyCard($this->t('Seller'), $m->find('BG-4'), 'BG-5', 'BG-6', ['BT-27', 'BT-28', 'BT-31', 'BT-32'], ['BT-41', 'BT-42', 'BT-43'])
            . $this->partyCard($this->t('Buyer'), $m->find('BG-7'), 'BG-8', 'BG-9', ['BT-44', 'BT-45', 'BT-48', null], ['BT-56', 'BT-57', 'BT-58'])
            . '</div>';

        $type = (string)$m->value('BT-3');
        $rows = [
            [$this->t('Invoice number'), $this->e($m->value('BT-1')), 'BT-1'],
            [$this->t('Invoice date'), $this->e($this->format->date($m->value('BT-2'))), 'BT-2'],
            [$this->t('Invoice type'), $this->code($type, CodeLists::INVOICE_TYPES), 'BT-3'],
            [$this->t('Currency'), $this->e($m->value('BT-5')), 'BT-5'],
            [$this->t('Due date'), $this->e($this->dates($m->value('BT-9'))), 'BT-9'],
            [$this->t('Buyer reference'), $this->e($m->value('BT-10')), 'BT-10'],
            [$this->t('Purchase order reference'), $this->e($m->value('BT-13')), 'BT-13'],
            [$this->t('Sales order reference'), $this->e($m->value('BT-14')), 'BT-14'],
            [$this->t('Contract reference'), $this->e($m->value('BT-12')), 'BT-12'],
            [$this->t('Project reference'), $this->e($m->value('BT-11')), 'BT-11'],
            [$this->t('VAT point date'), $this->e($this->dates($m->value('BT-7'))), 'BT-7'],
            [$this->t('Delivery date'), $this->e($this->format->date($m->value('BG-13/BT-72'))), 'BT-72'],
            [$this->t('Invoicing period'), $this->e($this->period($m->find('BG-14'), 'BT-73', 'BT-74')), 'BT-73, BT-74'],
        ];
        $html .= '<h3>' . $this->e($this->t('Invoice data')) . '</h3>' . $this->dl($rows);

        $preceding = $m->all('BG-3');
        if ($preceding !== []) {
            $html .= $this->h3($this->t('Preceding invoices'), 'BG-3')
                . $this->table(
                    [[$this->t('Invoice number'), 'BT-25'], [$this->t('Invoice date'), 'BT-26']],
                    array_map(fn (Node $p): array => [$this->e($p->value('BT-25')), $this->e($this->format->date($p->value('BT-26')))], $preceding),
                );
        }

        $html .= $this->totals($m);
        $html .= $this->vatBreakdown($m);
        $html .= $this->allowancesCharges($m->all('BG-20'), $this->t('Allowances on document level'), ['BT-92', 'BT-93', 'BT-94', 'BT-95', 'BT-96', 'BT-97', 'BT-98']);
        $html .= $this->allowancesCharges($m->all('BG-21'), $this->t('Charges on document level'), ['BT-99', 'BT-100', 'BT-101', 'BT-102', 'BT-103', 'BT-104', 'BT-105']);
        $html .= $this->thirdParty($m);
        $html .= $this->payment($m);
        $html .= $this->notes($m);

        return $html . '</section>';
    }

    /**
     * @param list<?string> $ids name, trading name, VAT id, tax number
     * @param list<string> $contactIds contact point, phone, email
     */
    private function partyCard(string $heading, ?Node $party, string $addressId, string $contactId, array $ids, array $contactIds): string {
        if ($party === null) {
            return '';
        }
        [$name, $trading, $vat, $tax] = $ids;
        $html = '<div class="card">' . $this->h3($heading, $party->id)
            . '<p class="name">' . $this->e($party->value($name)) . '</p>';
        if ($party->value($trading) !== null && $party->value($trading) !== $party->value($name)) {
            $html .= '<p>' . $this->e($party->value($trading)) . '</p>';
        }
        $html .= $this->address($party->child($addressId));

        $contact = $party->child($contactId);
        // CII maps both the department and the person to the contact point,
        // department first; the person is what a reader looks for, so it leads.
        $contactPoint = implode(', ', array_reverse($this->values($contact, $contactIds[0])));
        $rows = [
            [$this->t('VAT identifier'), $this->e($party->value($vat)), (string)$vat],
            [$this->t('Tax number'), $tax !== null ? $this->e($party->value($tax)) : '', (string)$tax],
            [$this->t('Contact'), $this->e($contactPoint), $contactIds[0]],
            [$this->t('Phone'), $this->e($contact?->value($contactIds[1])), $contactIds[1]],
            [$this->t('Email'), $this->e($contact?->value($contactIds[2])), $contactIds[2]],
        ];
        return $html . $this->dl($rows) . '</div>';
    }

    /** Address group: lines, post code and city, subdivision, country. */
    private function address(?Node $address): string {
        if ($address === null) {
            return '';
        }
        // Each party has its own ids for the same address terms; the lists
        // below name them in the order seller, buyer, tax representative,
        // deliver-to.
        $get = static function (array $candidates) use ($address): ?string {
            foreach ($candidates as $id) {
                $v = $address->value($id);
                if ($v !== null) {
                    return $v;
                }
            }
            return null;
        };
        $line1 = $get(['BT-35', 'BT-50', 'BT-64', 'BT-75']);
        $line2 = $get(['BT-36', 'BT-51', 'BT-65', 'BT-76']);
        $line3 = $get(['BT-162', 'BT-163', 'BT-164', 'BT-165']);
        $city = $get(['BT-37', 'BT-52', 'BT-66', 'BT-77']);
        $zip = $get(['BT-38', 'BT-53', 'BT-67', 'BT-78']);
        $sub = $get(['BT-39', 'BT-54', 'BT-68', 'BT-79']);
        $country = $this->country($get(['BT-40', 'BT-55', 'BT-69', 'BT-80']));
        $lines = array_filter([$line1, $line2, $line3, trim(($zip ?? '') . ' ' . ($city ?? '')), $sub, $country], static fn ($l) => $l !== null && $l !== '');
        if ($lines === []) {
            return '';
        }
        return '<p class="address">' . implode('<br>', array_map(fn (string $l): string => $this->e($l), $lines)) . '</p>';
    }

    private function totals(InvoiceModel $m): string {
        $t = $m->find('BG-22');
        if ($t === null) {
            return '';
        }
        $accounting = (string)$m->value('BT-6');
        $rows = [
            ['BT-106', $this->t('Sum of line net amounts'), $this->currency],
            ['BT-107', $this->t('Sum of allowances'), $this->currency],
            ['BT-108', $this->t('Sum of charges'), $this->currency],
            ['BT-109', $this->t('Total without VAT'), $this->currency],
            ['BT-110', $this->t('Total VAT'), $this->currency],
            ['BT-111', $this->t('Total VAT in accounting currency'), $accounting],
            ['BT-112', $this->t('Total with VAT'), $this->currency],
            ['BT-113', $this->t('Paid amount'), $this->currency],
            ['BT-114', $this->t('Rounding amount'), $this->currency],
            ['BT-115', $this->t('Amount due for payment'), $this->currency],
        ];
        $html = '<div class="sum" id="totals' . $this->anchor . '">' . $this->h3($this->t('Totals'), 'BG-22') . '<table class="totals"><tbody>';
        foreach ($rows as [$id, $label, $currency]) {
            $value = $t->value($id);
            if ($value === null) {
                continue;
            }
            $amount = $this->e($this->format->amount($value, $currency));
            $html .= $id === 'BT-115'
                ? '<tr class="due"><th scope="row">' . $this->e($label) . $this->bt($id) . '</th><td class="num"><mark class="amount copy">' . $amount . '</mark></td></tr>'
                : '<tr><th scope="row">' . $this->e($label) . $this->bt($id) . '</th><td class="num">' . $amount . '</td></tr>';
        }
        return $html . '</tbody></table><p class="back"><a href="#top' . $this->anchor . '">' . $this->e($this->t('Back to top')) . '</a></p></div>';
    }

    private function vatBreakdown(InvoiceModel $m): string {
        $groups = $m->all('BG-23');
        if ($groups === []) {
            return '';
        }
        $rows = array_map(fn (Node $g): array => [
            $this->code((string)$g->value('BT-118'), CodeLists::VAT_CATEGORIES),
            '<span class="num">' . $this->e($this->format->percent($g->value('BT-119'))) . '</span>',
            '<span class="num">' . $this->e($this->format->amount($g->value('BT-116'), $this->currency)) . '</span>',
            '<span class="num">' . $this->e($this->format->amount($g->value('BT-117'), $this->currency)) . '</span>',
            $this->e($this->join([$g->value('BT-121'), $g->value('BT-120')])),
        ], $groups);
        return $this->h3($this->t('VAT breakdown'), 'BG-23') . $this->table(
            [[$this->t('VAT category'), 'BT-118'], [$this->t('VAT rate'), 'BT-119'], [$this->t('Taxable amount'), 'BT-116'], [$this->t('VAT amount'), 'BT-117'], [$this->t('Exemption reason'), 'BT-121, BT-120']],
            $rows,
            [1, 2, 3],
        );
    }

    /**
     * Document level allowances (BG-20) or charges (BG-21).
     *
     * @param list<Node> $groups
     * @param list<string> $ids amount, base, percentage, VAT category, VAT rate, reason, reason code
     */
    private function allowancesCharges(array $groups, string $heading, array $ids): string {
        if ($groups === []) {
            return '';
        }
        [$amount, $base, $pct, $cat, $rate, $reason, $code] = $ids;
        $rows = array_map(fn (Node $g): array => [
            $this->e($this->join([$g->value($code), $g->value($reason)])),
            '<span class="num">' . $this->e($this->format->amount($g->value($base), $this->currency)) . '</span>',
            '<span class="num">' . $this->e($this->format->percent($g->value($pct))) . '</span>',
            '<span class="num">' . $this->e($this->format->amount($g->value($amount), $this->currency)) . '</span>',
            $this->code((string)$g->value($cat), CodeLists::VAT_CATEGORIES)
                . ($g->value($rate) !== null ? ' ' . $this->e($this->format->percent($g->value($rate))) : ''),
        ], $groups);
        return $this->h3($heading, $amount === 'BT-92' ? 'BG-20' : 'BG-21') . $this->table(
            [[$this->t('Reason'), "{$code}, {$reason}"], [$this->t('Base amount'), $base], [$this->t('Percentage'), $pct], [$this->t('Amount'), $amount], [$this->t('VAT'), "{$cat}, {$rate}"]],
            $rows,
            [1, 2, 3],
        );
    }

    /** XRechnung extension: third party payments (BG-DEX-09). */
    private function thirdParty(InvoiceModel $m): string {
        $groups = $m->all('BG-DEX-09');
        if ($groups === []) {
            return '';
        }
        $rows = array_map(fn (Node $g): array => [
            $this->e($g->value('BT-DEX-001')),
            $this->e($g->value('BT-DEX-003')),
            '<span class="num">' . $this->e($this->format->amount($g->value('BT-DEX-002'), $this->currency)) . '</span>',
        ], $groups);
        return $this->h3($this->t('Third party payments'), 'BG-DEX-09')
            . $this->table([[$this->t('Type'), 'BT-DEX-001'], [$this->t('Description'), 'BT-DEX-003'], [$this->t('Amount'), 'BT-DEX-002']], $rows, [2]);
    }

    private function payment(InvoiceModel $m): string {
        $html = '';
        foreach ($m->all('BG-16') as $means) {
            $code = (string)$means->value('BT-81');
            $text = $means->value('BT-82');
            // The free text (BT-82) often just repeats the name of the code;
            // then it says nothing and is left out.
            $repeats = $text !== null && isset(CodeLists::PAYMENT_MEANS[$code])
                && in_array($this->fold($text), [$this->fold(CodeLists::PAYMENT_MEANS[$code]), $this->fold($this->t(CodeLists::PAYMENT_MEANS[$code]))], true);
            $rows = [
                [$this->t('Payment means'), $this->code($code, CodeLists::PAYMENT_MEANS)
                    . ($text !== null && !$repeats ? ' ' . $this->e('(' . $text . ')') : ''), 'BT-81, BT-82'],
                [$this->t('Remittance information'), '<span class="copy">' . $this->e($means->value('BT-83')) . '</span>', 'BT-83'],
            ];
            foreach ($means->childrenOf('BG-17') as $account) {
                // CII can name the same account twice, as IBAN and as a
                // proprietary account number; both are shown, the IBAN first.
                $ids = $this->values($account, 'BT-84');
                usort($ids, fn (string $a, string $b): int => (int)$this->looksLikeIban($b) <=> (int)$this->looksLikeIban($a));
                foreach ($ids as $id) {
                    $rows[] = [$this->t('IBAN / account'), '<span class="mono copy">' . $this->e($id) . '</span>', 'BT-84'];
                }
                $rows[] = [$this->t('Account name'), $this->e($account->value('BT-85')), 'BT-85'];
                $rows[] = [$this->t('BIC'), '<span class="mono">' . $this->e($account->value('BT-86')) . '</span>', 'BT-86'];
            }
            foreach ($means->childrenOf('BG-18') as $card) {
                $rows[] = [$this->t('Card'), '<span class="mono">' . $this->e($this->maskCard($card->value('BT-87'))) . '</span>', 'BT-87'];
                $rows[] = [$this->t('Card holder'), $this->e($card->value('BT-88')), 'BT-88'];
            }
            foreach ($means->childrenOf('BG-19') as $debit) {
                $rows[] = [$this->t('Mandate reference'), $this->e($debit->value('BT-89')), 'BT-89'];
                $rows[] = [$this->t('Creditor identifier'), $this->e($debit->value('BT-90')), 'BT-90'];
                $rows[] = [$this->t('Debited account'), '<span class="mono">' . $this->e($debit->value('BT-91')) . '</span>', 'BT-91'];
            }
            $html .= $this->dl($rows);
        }
        // UBL may repeat the payment terms; every one of them is shown.
        foreach ($this->values($m->root, 'BT-20') as $terms) {
            $html .= $this->dl($this->paymentTerms($terms));
        }
        return $html === '' ? '' : $this->h3($this->t('Payment'), 'BG-16') . $html . $this->giroCode($m);
    }

    /**
     * The GiroCode for paying with a banking app, drawn as a table of
     * modules because the page holds no image. Black on white in either
     * theme, with the quiet zone of four modules the EPC guideline asks for.
     * Hidden from screen readers; the text below it says what it holds.
     */
    private function giroCode(InvoiceModel $m): string {
        $code = GiroCode::fromInvoice($m);
        if ($code === null) {
            return '';
        }
        $rows = '';
        foreach (QrCode::encode($code['payload'])['modules'] as $row) {
            $rows .= '<tr>' . strtr($row, ['1' => '<td class="k"></td>', '0' => '<td></td>']) . '</tr>';
        }
        $text = $this->t('GiroCode: scan it with a banking app to fill in the transfer of %1$s to %2$s. Check payee, IBAN and amount against the invoice before you pay.', [
            $this->format->amount($code['amount'], 'EUR'),
            $code['name'],
        ]);
        return '<div class="girocode"><div class="qr" aria-hidden="true"><table><tbody>' . $rows . '</tbody></table></div>'
            . '<p class="notice">' . $this->e($text) . '</p></div>';
    }

    /** Two letters, two digits, then 11 to 30 letters or digits (spaces ignored). */
    private function looksLikeIban(string $value): bool {
        return preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/D', strtoupper(preg_replace('/\s+/', '', $value) ?? '')) === 1;
    }

    /**
     * Payment terms (BT-20): the free text, plus one readable row for every
     * discount or late payment line that XRechnung writes in machine form
     * ("#SKONTO#TAGE=7#PROZENT=2.00#", BR-DE-18). The machine lines are not
     * repeated as text; what remains of the text is shown as it is.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function paymentTerms(string $terms): array {
        $text = [];
        $rows = [];
        $lines = [];
        foreach (preg_split('/\r?\n/', $terms) ?: [] as $line) {
            // The CII reader joins several term descriptions with ";". Such a
            // line is taken apart only when every part is a machine line, so
            // free text with a semicolon stays one line.
            $parts = array_values(array_filter(array_map('trim', explode(';', $line)), static fn (string $p): bool => $p !== ''));
            $allMachine = count($parts) > 1 && array_filter($parts, static fn (string $p): bool => preg_match(self::TERMS_LINE, $p) !== 1) === [];
            array_push($lines, ...($allMachine ? $parts : [$line]));
        }
        foreach ($lines as $line) {
            if (!preg_match(self::TERMS_LINE, $line, $m)) {
                $text[] = $line;
                continue;
            }
            [, $kind, $days, $percent] = $m;
            $base = $m[4] ?? '';
            $percent = $this->format->percent($percent);
            if ($kind === 'SKONTO') {
                $value = $base === ''
                    ? $this->t('%1$s if paid within %2$s days', [$percent, $days])
                    : $this->t('%1$s if paid within %2$s days, on %3$s', [$percent, $days, $this->format->amount($base, $this->currency)]);
                $rows[] = [$this->t('Early payment discount'), $this->e($value), 'BT-20'];
            } else {
                $value = $base === ''
                    ? $this->t('%1$s after %2$s days', [$percent, $days])
                    : $this->t('%1$s after %2$s days, on %3$s', [$percent, $days, $this->format->amount($base, $this->currency)]);
                $rows[] = [$this->t('Late payment interest'), $this->e($value), 'BT-20'];
            }
        }
        $remaining = trim(implode("\n", $text));
        if ($remaining !== '') {
            array_unshift($rows, [$this->t('Payment terms'), '<span class="ml">' . $this->e($remaining) . '</span>', 'BT-20']);
        }
        return $rows;
    }

    /** Only the last four characters of a card number are ever shown. */
    private function maskCard(?string $number): string {
        if ($number === null || $number === '') {
            return '';
        }
        $clean = preg_replace('/\s+/', '', $number) ?? '';
        return '•••• ' . (strlen($clean) > 4 ? substr($clean, -4) : $clean);
    }

    private function notes(InvoiceModel $m): string {
        $notes = $m->all('BG-1');
        if ($notes === []) {
            return '';
        }
        $html = $this->h3($this->t('Notes'), 'BG-1');
        foreach ($notes as $note) {
            $subject = $note->value('BT-21');
            $texts = $this->values($note, 'BT-22');
            // XRechnung in UBL has no element for the subject code and writes
            // it in front of the text ("#ADU#text"); the KoSIT mapping keeps
            // that as text. Shown the way a CII note with a subject code is.
            if ($subject === null && $texts !== [] && preg_match('/^#([A-Z]{3})#(.*)$/Ds', $texts[0], $match) === 1) {
                $subject = $match[1];
                $texts[0] = ltrim($match[2]);
            }
            $html .= '<div class="note">';
            if ($subject !== null) {
                $html .= '<p class="subject">' . $this->code($subject, CodeLists::NOTE_SUBJECTS) . '</p>';
            }
            foreach ($texts === [] ? [''] : $texts as $text) {
                $html .= '<p class="ml">' . $this->e($text) . '</p>';
            }
            $html .= '</div>';
        }
        return $html;
    }

    // ------------------------------------------------------------------- lines

    private function lines(InvoiceModel $m): string {
        $lines = $m->all('BG-25');
        $html = '<section id="lines' . $this->anchor . '"><h2>' . $this->e($this->t('Lines')) . $this->bt('BG-25') . '</h2>';
        if ($lines === []) {
            // The profiles MINIMUM and BASIC WL carry no lines by design; "the
            // invoice has no lines" would be wrong about the invoice itself.
            $profile = $this->profile($m);
            $text = in_array($profile, ['minimum', 'basicwl'], true)
                ? $this->t('This invoice uses the profile %s. It carries no lines; they are only on the visible PDF page.', [$profile === 'minimum' ? 'MINIMUM' : 'BASIC WL'])
                : $this->t('The invoice has no lines.');
            return $html . '<p class="empty">' . $this->e($text) . '</p></section>';
        }
        $this->lineLabels = [$this->t('Line'), $this->t('Item'), $this->t('Quantity'), $this->t('Unit price (net)'), $this->t('VAT'), $this->t('Net amount')];
        $lineIds = ['BT-126', 'BT-153', 'BT-129', 'BT-146', 'BT-151, BT-152', 'BT-131'];
        $html .= '<div class="scroll"><table class="lines"><thead><tr>';
        foreach ($this->lineLabels as $i => $label) {
            $html .= '<th scope="col"' . ($i >= 2 ? ' class="num"' : '') . '>' . $this->e($label) . $this->bt($lineIds[$i]) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        $count = 0;
        $total = $this->countLines($lines);
        foreach ($lines as $line) {
            $html .= $this->lineRows($line, 0, $count);
            if ($count >= $this->lineBudget) {
                break;
            }
        }
        $html .= '</tbody></table></div>';
        $this->lineBudget -= $count;
        if ($total > $count) {
            $html .= '<p class="notice">' . $this->e($this->t('Only the first %1$s of %2$s lines are shown.', [(string)$count, (string)$total])) . '</p>';
        }
        return $html . '</section>';
    }

    /** @param list<Node> $lines */
    private function countLines(array $lines): int {
        $n = 0;
        foreach ($lines as $line) {
            $n += 1 + $this->countLines($line->childrenOf('BG-DEX-01'));
        }
        return $n;
    }

    /**
     * One invoice line (BG-25) or XRechnung sub line (BG-DEX-01) and, below
     * it, its sub lines, indented by depth. Both use the same terms, only the
     * group ids differ.
     */
    private function lineRows(Node $line, int $depth, int &$count): string {
        if ($count >= $this->lineBudget) {
            return '';
        }
        $count++;
        $sub = $line->id === 'BG-DEX-01';
        $g = static fn (string $main, string $dex): string => $sub ? $dex : $main;
        $price = $line->child($g('BG-29', 'BG-DEX-07'));
        $vat = $line->child($g('BG-30', 'BG-DEX-06'));
        $item = $line->child($g('BG-31', 'BG-DEX-02'));

        $unit = (string)$line->value('BT-130');
        $quantity = $this->format->number($line->value('BT-129')) . ($unit !== '' ? ' ' . $this->unit($unit, $line->value('BT-129')) : '');

        $unitPrice = $this->format->amount($price?->value('BT-146'), $this->currency);
        $base = $price?->value('BT-149');
        // A base quantity of one says nothing, however it is written ("1", "1.0000").
        if ($base !== null && $base !== '' && preg_match('/^\s*\+?0*1(?:\.0*)?\s*$/D', $base) !== 1) {
            $unitPrice .= ' / ' . $this->format->number($base) . ' ' . $this->unit((string)$price?->value('BT-150'), $base);
        }

        $details = $this->lineDetails($line, $item, $price, $sub);
        [$lLine, $lItem, $lQuantity, $lPrice, $lVat, $lNet] = $this->lineLabels;
        $html = '<tr class="line depth' . min($depth, 5) . '">'
            . $this->cell($lLine, $this->e($line->value('BT-126')))
            . $this->cell($lItem, '<span class="item">' . $this->e($item?->value('BT-153')) . '</span>' . $details)
            . $this->cell($lQuantity, $this->e($quantity), true)
            . $this->cell($lPrice, $this->e($unitPrice), true)
            . $this->cell($lVat, $this->code((string)$vat?->value('BT-151'), []) . ' ' . $this->e($this->format->percent($vat?->value('BT-152'))), true)
            . $this->cell($lNet, $this->e($this->format->amount($line->value('BT-131'), $this->currency)), true)
            . '</tr>';
        foreach ($line->childrenOf('BG-DEX-01') as $child) {
            $html .= $this->lineRows($child, $depth + 1, $count);
        }
        return $html;
    }

    private function lineDetails(Node $line, ?Node $item, ?Node $price, bool $sub): string {
        $rows = [];
        if ($item !== null) {
            $rows[] = [$this->t('Description'), '<span class="ml">' . $this->e($item->value('BT-154')) . '</span>', 'BT-154'];
            $rows[] = [$this->t("Seller's item number"), $this->e($item->value('BT-155')), 'BT-155'];
            $rows[] = [$this->t("Buyer's item number"), $this->e($item->value('BT-156')), 'BT-156'];
            $rows[] = [$this->t('Standard identifier'), $this->e($this->withScheme($item->child('BT-157'))), 'BT-157'];
            $classes = array_map(fn (Node $c): string => $this->withScheme($c, false), $item->childrenOf('BT-158'));
            $rows[] = [$this->t('Classification'), $this->e(implode(', ', $classes))];
            $rows[] = [$this->t('Country of origin'), $this->e($this->country($item->value('BT-159'))), 'BT-159'];
            foreach ($item->childrenOf($sub ? 'BG-DEX-08' : 'BG-32') as $attr) {
                $rows[] = [(string)$attr->value('BT-160'), $this->e($attr->value('BT-161'))];
            }
        }
        $rows[] = [$this->t('Note'), '<span class="ml">' . $this->e(implode("\n", $this->values($line, 'BT-127'))) . '</span>', 'BT-127'];
        $rows[] = [$this->t('Object identifier'), $this->e($line->value('BT-128')), 'BT-128'];
        $rows[] = [$this->t('Order line reference'), $this->e($line->value('BT-132')), 'BT-132'];
        $rows[] = [$this->t('Buyer accounting reference'), $this->e($line->value('BT-133')), 'BT-133'];
        $rows[] = [$this->t('Period'), $this->e($this->period($line->child($sub ? 'BG-DEX-05' : 'BG-26'), 'BT-134', 'BT-135')), 'BT-134, BT-135'];
        if ($price !== null && $price->value('BT-148') !== null) {
            $rows[] = [$this->t('Gross price'), $this->e($this->format->amount($price->value('BT-148'), $this->currency)), 'BT-148'];
            $rows[] = [$this->t('Price discount'), $this->e($this->format->amount($price->value('BT-147'), $this->currency)), 'BT-147'];
        }
        foreach ($line->childrenOf($sub ? 'BG-DEX-03' : 'BG-27') as $a) {
            $rows[] = [$this->t('Allowance'), $this->e($this->allowanceText($a, ['BT-136', 'BT-137', 'BT-138', 'BT-139', 'BT-140'])), $sub ? 'BG-DEX-03' : 'BG-27'];
        }
        foreach ($line->childrenOf($sub ? 'BG-DEX-04' : 'BG-28') as $c) {
            $rows[] = [$this->t('Charge'), $this->e($this->allowanceText($c, ['BT-141', 'BT-142', 'BT-143', 'BT-144', 'BT-145'])), $sub ? 'BG-DEX-04' : 'BG-28'];
        }
        return $this->dl($rows, 'details');
    }

    /** @param list<string> $ids amount, base, percentage, reason, reason code */
    private function allowanceText(Node $n, array $ids): string {
        [$amount, $base, $pct, $reason, $code] = $ids;
        $parts = [$this->format->amount($n->value($amount), $this->currency)];
        if ($n->value($pct) !== null) {
            $parts[] = $this->t('%1$s of %2$s', [$this->format->percent($n->value($pct)), $this->format->amount($n->value($base), $this->currency)]);
        }
        $parts[] = $this->join([$n->value($code), $n->value($reason)]);
        return $this->join($parts);
    }

    // -------------------------------------------------------------- supplements

    private function supplements(InvoiceModel $m): string {
        $html = '<section id="supplements' . $this->anchor . '"><h2>' . $this->e($this->t('Supplements')) . '</h2>';
        $blocks = '';

        $seller = $m->find('BG-4');
        if ($seller !== null) {
            $blocks .= $this->block($this->t('Seller'), [
                [$this->t('Seller identifier'), $this->e(implode(', ', array_map(fn (Node $n): string => $this->withScheme($n), $seller->childrenOf('BT-29')))), 'BT-29'],
                [$this->t('Legal registration identifier'), $this->e($this->withScheme($seller->child('BT-30'))), 'BT-30'],
                [$this->t('Additional legal information'), '<span class="ml">' . $this->e($seller->value('BT-33')) . '</span>', 'BT-33'],
                [$this->t('Electronic address'), $this->e($this->withScheme($seller->child('BT-34'))), 'BT-34'],
            ], 'BG-4');
        }

        $rep = $m->find('BG-11');
        if ($rep !== null) {
            $blocks .= '<div class="block">' . $this->h3($this->t('Seller tax representative'), 'BG-11')
                . '<p class="name">' . $this->e($rep->value('BT-62')) . '</p>'
                . $this->address($rep->child('BG-12'))
                . $this->dl([[$this->t('VAT identifier'), $this->e($rep->value('BT-63')), 'BT-63']]) . '</div>';
        }

        $buyer = $m->find('BG-7');
        if ($buyer !== null) {
            $blocks .= $this->block($this->t('Buyer'), [
                [$this->t('Buyer identifier'), $this->e($this->withScheme($buyer->child('BT-46'))), 'BT-46'],
                [$this->t('Legal registration identifier'), $this->e($this->withScheme($buyer->child('BT-47'))), 'BT-47'],
                [$this->t('Electronic address'), $this->e($this->withScheme($buyer->child('BT-49'))), 'BT-49'],
            ], 'BG-7');
        }

        $payee = $m->find('BG-10');
        if ($payee !== null) {
            $blocks .= $this->block($this->t('Payee (different from the seller)'), [
                [$this->t('Name'), $this->e($payee->value('BT-59')), 'BT-59'],
                [$this->t('Payee identifier'), $this->e($this->withScheme($payee->child('BT-60'))), 'BT-60'],
                [$this->t('Legal registration identifier'), $this->e($this->withScheme($payee->child('BT-61'))), 'BT-61'],
            ], 'BG-10');
        }

        $delivery = $m->find('BG-13');
        if ($delivery !== null) {
            $blocks .= '<div class="block">' . $this->h3($this->t('Delivery'), 'BG-13')
                . ($delivery->value('BT-70') !== null ? '<p class="name">' . $this->e($delivery->value('BT-70')) . '</p>' : '')
                . $this->address($delivery->child('BG-15'))
                . $this->dl([
                    [$this->t('Delivery location identifier'), $this->e($this->withScheme($delivery->child('BT-71'))), 'BT-71'],
                    [$this->t('Delivery date'), $this->e($this->format->date($delivery->value('BT-72'))), 'BT-72'],
                ]) . '</div>';
        }

        $national = $m->find('NAT');
        if ($national !== null) {
            $blocks .= $this->block(match ($m->format) {
                Detector::KSEF => 'KSeF',
                Detector::EBINTERFACE => 'ebInterface',
                Detector::FACTURAE => 'Facturae',
                default => 'FatturaPA',
            }, array_map(
                fn (Node $row): array => [$row->name, $this->e($row->value)],
                $national->childrenOf('NAT-ROW'),
            ));
        }

        $blocks .= $this->block($this->t('References'), [
            [$this->t('Receiving advice reference'), $this->e($m->value('BT-15')), 'BT-15'],
            [$this->t('Despatch advice reference'), $this->e($m->value('BT-16')), 'BT-16'],
            [$this->t('Tender or lot reference'), $this->e($m->value('BT-17')), 'BT-17'],
            [$this->t('Invoiced object identifier'), $this->e($this->withScheme($m->find('BT-18'))), 'BT-18'],
            [$this->t('Buyer accounting reference'), $this->e($m->value('BT-19')), 'BT-19'],
            [$this->t('VAT accounting currency'), $this->e($m->value('BT-6')), 'BT-6'],
            [$this->t('VAT point date code'), $this->e($m->value('BT-8')), 'BT-8'],
            [$this->t('Business process'), $this->e($m->value('BG-2/BT-23')), 'BT-23'],
            [$this->t('Specification identifier'), $this->e($m->value('BG-2/BT-24')), 'BT-24'],
        ]);

        return $html . ($blocks === '' ? '<p class="empty">' . $this->e($this->t('No supplements.')) . '</p>' : '<div class="blocks">' . $blocks . '</div>') . '</section>';
    }

    /** @param list<array{0: string, 1: string, 2?: string}> $rows */
    private function block(string $heading, array $rows, string $ids = ''): string {
        $dl = $this->dl($rows);
        return $dl === '' ? '' : '<div class="block">' . $this->h3($heading, $ids) . $dl . '</div>';
    }

    // -------------------------------------------------------------- attachments

    private function attachments(InvoiceModel $m): string {
        // UBL writes the invoiced object identifier (BT-18) as an additional
        // document reference of type 130, and the KoSIT mapping lists every
        // such reference as a supporting document too. A reference that is
        // nothing but that identifier is not an attachment.
        $objectId = $m->value('BT-18');
        $docs = array_values(array_filter($m->all('BG-24'), static fn (Node $doc): bool => !(
            $objectId !== null && $doc->value('BT-122') === $objectId
            && $doc->child('BT-123') === null && $doc->child('BT-124') === null && $doc->child('BT-125') === null
        )));
        $html = '<section id="attachments' . $this->anchor . '"><h2>' . $this->e($this->t('Attachments')) . $this->bt('BG-24') . '</h2>';
        if ($docs === []) {
            return $html . '<p class="empty">' . $this->e($this->t('The invoice lists no supporting documents.')) . '</p></section>';
        }
        $rows = [];
        foreach ($docs as $doc) {
            $embedded = $doc->child('BT-125');
            $file = '';
            if ($embedded !== null) {
                $file = $this->join([
                    $embedded->attrs['filename'] ?? null,
                    $embedded->attrs['mime_code'] ?? null,
                    $this->size($this->base64Size((string)$embedded->value)),
                ]);
            }
            $rows[] = [
                $this->e($doc->value('BT-122')),
                '<span class="ml">' . $this->e($doc->value('BT-123')) . '</span>',
                $this->e($file),
                // Shown as text on purpose: the page links to nothing outside itself.
                '<span class="mono">' . $this->e($doc->value('BT-124')) . '</span>',
            ];
        }
        return $html . $this->table(
            [[$this->t('Reference'), 'BT-122'], [$this->t('Description'), 'BT-123'], [$this->t('Embedded file'), 'BT-125'], [$this->t('External location'), 'BT-124']],
            $rows,
        ) . '<p class="notice">' . $this->e($this->t('Embedded files are listed, not opened.')) . '</p></section>';
    }

    /** Decoded size of a base64 payload, computed from its length alone. */
    private function base64Size(string $b64): int {
        $clean = preg_replace('/[^A-Za-z0-9+\/=]/', '', $b64) ?? '';
        $padding = str_ends_with($clean, '==') ? 2 : (str_ends_with($clean, '=') ? 1 : 0);
        return max(0, intdiv(strlen($clean), 4) * 3 - $padding);
    }

    private function size(int $bytes): string {
        if ($bytes <= 0) {
            return '';
        }
        if ($bytes < 1024) {
            return $this->t('%s bytes', [(string)$bytes]);
        }
        $kb = $bytes / 1024;
        if ($kb < 1024) {
            return $this->format->number(number_format($kb, 1, '.', '')) . ' KB';
        }
        return $this->format->number(number_format($kb / 1024, 1, '.', '')) . ' MB';
    }

    // ------------------------------------------------------------------ helpers

    /**
     * The ids of the terms behind a label, when they were asked for: "BT-1",
     * or several ("BT-73, BT-74"). Empty otherwise.
     */
    private function bt(string $ids): string {
        return $this->showIds && $ids !== '' ? ' <span class="bt">' . $this->e($ids) . '</span>' : '';
    }

    /** A heading with the id of the group it shows. */
    private function h3(string $text, string $ids = ''): string {
        return '<h3>' . $this->e($text) . $this->bt($ids) . '</h3>';
    }

    private function t(string $text, array $params = []): string {
        return $this->tr->t($text, $params);
    }

    private function e(?string $value): string {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    /** "S (Standard rate)" when the code is known, the bare code otherwise. */
    private function code(string $code, array $names): string {
        if ($code === '') {
            return '';
        }
        $name = $names[$code] ?? null;
        return $name === null
            ? '<span class="code">' . $this->e($code) . '</span>'
            : '<span class="code">' . $this->e($code) . '</span> ' . $this->e($this->t($name));
    }

    /**
     * The unit's name in the number of the quantity ("1 hour", "12.5 hours");
     * a unit without a plural form or an unknown code is shown as it is.
     */
    private function unit(string $code, ?string $quantity): string {
        $one = $quantity !== null && preg_match('/^\s*\+?0*1(?:\.0*)?\s*$/D', $quantity) === 1;
        $name = $one ? (CodeLists::UNITS[$code] ?? null) : (CodeLists::UNITS_PLURAL[$code] ?? CodeLists::UNITS[$code] ?? null);
        return $name === null ? $code : $this->t($name);
    }

    /** The country's name when the ISO code is known, else the code itself. */
    private function country(?string $code): ?string {
        if ($code === null || $code === '') {
            return $code;
        }
        $name = CodeLists::COUNTRIES[strtoupper(trim($code))] ?? null;
        return $name === null ? $code : $this->t($name);
    }

    /** Text compare for "says the same thing": trimmed, case-folded. */
    private function fold(string $text): string {
        return mb_strtolower(trim($text));
    }

    /** A cell of the lines table; the label travels with it for the narrow layout. */
    private function cell(string $label, string $html, bool $numeric = false): string {
        return '<td' . ($numeric ? ' class="num"' : '') . ' data-label="' . $this->e($label) . '">' . $html . '</td>';
    }

    /**
     * "123456789 (0002 SIREN)" when the scheme is known, "value (code)" when
     * not. Item classifications (BT-158) use other code lists, so they pass
     * $named = false and keep the bare code.
     */
    private function withScheme(?Node $node, bool $named = true): string {
        if ($node === null || $node->value === null) {
            return '';
        }
        $scheme = $node->attrs['scheme_identifier'] ?? null;
        if ($scheme === null) {
            return $node->value;
        }
        $name = $named ? (CodeLists::IDENTIFIER_SCHEMES[strtoupper(trim($scheme))] ?? null) : null;
        return $name !== null
            ? "{$node->value} ({$scheme} {$this->t($name)})"
            : "{$node->value} ({$scheme})";
    }

    /** CII may carry several tax point dates, joined with ";". */
    private function dates(?string $value): string {
        if ($value === null) {
            return '';
        }
        return implode(', ', array_map(fn (string $d): string => $this->format->date($d), explode(';', $value)));
    }

    private function period(?Node $period, string $start, string $end): string {
        if ($period === null) {
            return '';
        }
        $from = $this->format->date($period->value($start));
        $to = $this->format->date($period->value($end));
        if ($from !== '' && $to !== '') {
            return "{$from} - {$to}";
        }
        return $from !== '' ? $this->t('from %s', [$from]) : ($to !== '' ? $this->t('until %s', [$to]) : '');
    }

    /** @param list<?string> $parts */
    private function join(array $parts): string {
        return implode(', ', array_filter($parts, static fn ($p) => $p !== null && $p !== ''));
    }

    /**
     * A definition list; rows whose value is empty are left out, and an
     * all-empty list renders as nothing.
     *
     * @param list<array{0: string, 1: string, 2?: string}> $rows label (plain),
     *        value (HTML), ids of the terms (plain, optional)
     */
    private function dl(array $rows, string $class = 'fields'): string {
        $html = '';
        foreach ($rows as $row) {
            [$label, $value] = $row;
            if (trim(strip_tags($value)) === '') {
                continue;
            }
            $html .= '<dt>' . $this->e($label) . $this->bt($row[2] ?? '') . '</dt><dd>' . $value . '</dd>';
        }
        return $html === '' ? '' : '<dl class="' . $class . '">' . $html . '</dl>';
    }

    /**
     * @param list<string|array{0: string, 1: string}> $head plain labels, or
     *        label and ids of the terms
     * @param list<list<string>> $rows HTML cells
     * @param list<int> $numeric column indexes aligned right
     */
    private function table(array $head, array $rows, array $numeric = []): string {
        // Wide tables scroll inside their own box; the page itself never
        // scrolls sideways on a phone.
        // A column that is empty in every row says nothing and only pushes the
        // others apart, so it is left out. The first column always stays.
        $keep = [];
        foreach (array_keys($head) as $i) {
            foreach ($rows as $row) {
                if ($i === 0 || trim(strip_tags($row[$i] ?? '')) !== '') {
                    $keep[] = $i;
                    break;
                }
            }
        }
        $html = '<div class="scroll"><table><thead><tr>';
        foreach ($keep as $i) {
            $class = in_array($i, $numeric, true) ? ' class="num"' : '';
            [$text, $ids] = is_array($head[$i]) ? $head[$i] : [$head[$i], ''];
            $html .= "<th scope=\"col\"{$class}>" . $this->e($text) . $this->bt($ids) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $html .= '<tr>';
            foreach ($keep as $i) {
                $class = in_array($i, $numeric, true) ? ' class="num"' : '';
                $html .= "<td{$class}>" . ($row[$i] ?? '') . '</td>';
            }
            $html .= '</tr>';
        }
        return $html . '</tbody></table></div>';
    }

    private function page(string $title, string $body, string $theme): string {
        $primary = strtolower(substr($this->tr->language, 0, 2));
        $lang = in_array($primary, ['de', 'fr', 'nl', 'es', 'it', 'pl'], true) ? $primary : 'en';
        $theme = self::isKnownTheme($theme) ? $theme : self::THEME_LIGHT;
        return '<!DOCTYPE html><html lang="' . $lang . '" class="' . $theme . '"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . $this->e($title) . '</title>'
            . '<style>' . Stylesheet::CSS . '</style></head><body>'
            . $body . '</body></html>';
    }
}
