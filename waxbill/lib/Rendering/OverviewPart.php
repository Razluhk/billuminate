<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Waxbill\Rendering;

use OCA\Waxbill\Model\InvoiceModel;
use OCA\Waxbill\Model\Node;
use OCA\Waxbill\Service\CodeLists;

/**
 * The overview section: parties, invoice data, totals, VAT, allowances and charges, third parties, notes.
 * Part of HtmlRenderer, which holds the state these methods share (language,
 * format, currency, field ids, anchors); split by topic to keep each file to
 * one part of the page.
 */
trait OverviewPart {
    /**
     * Seller and buyer, folded to name and place so that the lines come
     * early; a click opens address, identifiers and contact.
     */
    private function parties(InvoiceModel $m): string {
        $cards = $this->partyCard($this->t('Seller'), $m->find('BG-4'), 'BG-5', 'BG-6', ['BT-27', 'BT-28', 'BT-31', 'BT-32'], ['BT-41', 'BT-42', 'BT-43'])
            . $this->partyCard($this->t('Buyer'), $m->find('BG-7'), 'BG-8', 'BG-9', ['BT-44', 'BT-45', 'BT-48', null], ['BT-56', 'BT-57', 'BT-58']);
        return $cards === '' ? '' : '<div class="cards parties">' . $cards . '</div>';
    }

    private function overview(InvoiceModel $m): string {
        $html = '<section id="overview' . $this->anchor . '"><h2>' . $this->e($this->t('Totals & payment')) . '</h2>';

        $type = (string)$m->value('BT-3');
        $rows = [
            [$this->t('Invoice number'), $this->e($m->value('BT-1')), 'BT-1'],
            [$this->t('Invoice date'), $this->e($this->format->date($m->value('BT-2'))), 'BT-2'],
            [$this->t('Invoice type'), $this->code($type, CodeLists::INVOICE_TYPES), 'BT-3'],
            [$this->t('Currency'), $this->e($m->value('BT-5')), 'BT-5'],
            [$this->dueLabel(), $this->e($this->dueDates()), 'BT-9'],
            [$this->t('Buyer reference'), $this->e($m->value('BT-10')), 'BT-10'],
            [$this->t('Purchase order reference'), $this->e($m->value('BT-13')), 'BT-13'],
            [$this->t('Sales order reference'), $this->e($m->value('BT-14')), 'BT-14'],
            [$this->t('Contract reference'), $this->e($m->value('BT-12')), 'BT-12'],
            [$this->t('Project reference'), $this->e($m->value('BT-11')), 'BT-11'],
            [$this->t('VAT point date'), $this->e($this->dates($m->value('BT-7'))), 'BT-7'],
            [$this->t('Delivery date'), $this->e($this->format->date($m->value('BG-13/BT-72'))), 'BT-72'],
            [$this->t('Invoicing period'), $this->e($this->period($m->find('BG-14'), 'BT-73', 'BT-74')), 'BT-73, BT-74'],
        ];
        $data = '<h3>' . $this->e($this->t('Invoice data')) . '</h3>' . $this->dl($rows);

        $preceding = $m->all('BG-3');
        if ($preceding !== []) {
            $data .= $this->h3($this->t('Preceding invoices'), 'BG-3')
                . $this->table(
                    [[$this->t('Invoice number'), 'BT-25'], [$this->t('Invoice date'), 'BT-26']],
                    array_map(fn (Node $p): array => [$this->e($p->value('BT-25')), $this->e($this->format->date($p->value('BT-26')))], $preceding),
                );
        }

        // Totals, VAT, payment and notes start open; the rest is a click away.
        $html .= $this->totals($m);
        // The VAT breakdown has its own class: on wide screens it, and only it, stands beside the totals.
        $html .= $this->foldPart($this->vatBreakdown($m), true, 'vat-breakdown');
        $html .= $this->foldPart($this->payment($m), true);
        $html .= $this->foldPart($this->notes($m), true);
        $html .= $this->foldPart($data, false);
        $html .= $this->foldPart($this->allowancesCharges($m->all('BG-20'), $this->t('Allowances on document level'), ['BT-92', 'BT-93', 'BT-94', 'BT-95', 'BT-96', 'BT-97', 'BT-98']), false);
        $html .= $this->foldPart($this->allowancesCharges($m->all('BG-21'), $this->t('Charges on document level'), ['BT-99', 'BT-100', 'BT-101', 'BT-102', 'BT-103', 'BT-104', 'BT-105']), false);
        $html .= $this->foldPart($this->thirdParty($m), false);

        return $html . '</section>';
    }

    /**
     * @param array{0: string, 1: string, 2: string, 3: ?string} $ids name, trading name, VAT id, tax number (none for the buyer)
     * @param list<string> $contactIds contact point, phone, email
     */
    private function partyCard(string $heading, ?Node $party, string $addressId, string $contactId, array $ids, array $contactIds): string {
        if ($party === null) {
            return '';
        }
        [$name, $trading, $vat, $tax] = $ids;
        $html = '<details class="card party"><summary>' . $this->h3($heading, $party->id)
            . '<span class="name">' . $this->e($party->value($name)) . '</span></summary>';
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
        return $html . $this->dl($rows) . '</details>';
    }

    /**
     * One part of the overview as a fold: its heading opens and closes it.
     * Folds that a reader checks first start open; print opens all of them.
     */
    private function foldPart(string $block, bool $open, string $class = ''): string {
        $end = strpos($block, '</h3>');
        if (!str_starts_with($block, '<h3>') || $end === false) {
            return $block;
        }
        return '<details class="fold' . ($class === '' ? '' : ' ' . $class) . '"' . ($open ? ' open' : '') . '><summary>' . substr($block, 0, $end + 5) . '</summary>'
            . substr($block, $end + 5) . '</details>';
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
            // A credit note ends in the credit amount, as its header says.
            ['BT-115', $this->payment->credit ? $this->t('Credit amount') : $this->t('Amount due for payment'), $this->currency],
        ];
        $html = $this->h3($this->t('Totals'), 'BG-22') . '<table class="totals"><tbody>';
        foreach ($rows as [$id, $label, $currency]) {
            $value = $t->value($id);
            if ($id === 'BT-115' && $this->payment->dueUnclear) {
                // Where the amount due would stand, why there is none.
                $html .= '<tr class="due"><th scope="row">' . $this->e($label) . $this->bt($id) . '</th><td class="num">' . $this->e($this->t('Remaining amount unclear')) . '</td></tr>';
                continue;
            }
            if ($value === null) {
                continue;
            }
            $amount = $this->e($this->format->amount($value, $currency));
            $html .= $id === 'BT-115' && !$m->noPayment
                ? '<tr class="due"><th scope="row">' . $this->e($label) . $this->bt($id) . '</th><td class="num"><mark class="amount copy">' . $amount . '</mark></td></tr>'
                : '<tr><th scope="row">' . $this->e($label) . $this->bt($id) . '</th><td class="num">' . $amount . '</td></tr>';
        }
        // NoPayment: the amount stays as the file states it, unmarked, and
        // the reason stands under it.
        $html .= '</tbody></table>'
            . ($m->noPayment ? '<p class="notice">' . $this->e($this->t('No payment required')) . '</p>' : '')
            . '<p class="back"><a href="#top' . $this->anchor . '">' . $this->e($this->t('Back to top')) . '</a></p>';
        return '<div class="sum" id="totals' . $this->anchor . '">' . $this->foldPart($html, true) . '</div>';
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
            ['side', 'lead', 'row', 'strong', 'text'],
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
            ['lead', 'row', 'row', 'strong', 'row'],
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
            . $this->table([[$this->t('Type'), 'BT-DEX-001'], [$this->t('Description'), 'BT-DEX-003'], [$this->t('Amount'), 'BT-DEX-002']], $rows, [2], ['row', 'lead', 'strong']);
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
}
