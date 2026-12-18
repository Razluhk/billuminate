<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Waxbill\Rendering;

use OCA\Waxbill\Model\InvoiceModel;
use OCA\Waxbill\Model\Node;
use OCA\Waxbill\Service\Detector;

/**
 * The supplements and attachments sections.
 * Part of HtmlRenderer, which holds the state these methods share (language,
 * format, currency, field ids, anchors); split by topic to keep each file to
 * one part of the page.
 */
trait SupplementsPart {
    private function supplements(InvoiceModel $m): string {
        $html = '<section id="supplements' . $this->anchor . '"><h2>' . $this->e($this->t('More information')) . '</h2>';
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

    /**
     * The supporting documents (BG-24) that are attachments. UBL writes the
     * invoiced object identifier (BT-18) as an additional document reference
     * of type 130, and the KoSIT mapping lists every such reference as a
     * supporting document too. A reference that is nothing but that
     * identifier is not an attachment.
     *
     * @return list<Node>
     */
    private function attachmentDocs(InvoiceModel $m): array {
        $objectId = $m->value('BT-18');
        return array_values(array_filter($m->all('BG-24'), static fn (Node $doc): bool => !(
            $objectId !== null && $doc->value('BT-122') === $objectId
            && $doc->child('BT-123') === null && $doc->child('BT-124') === null && $doc->child('BT-125') === null
        )));
    }

    private function attachments(InvoiceModel $m): string {
        $docs = $this->attachmentDocs($m);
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
            [],
            ['lead', 'text', 'text', 'text'],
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
}
