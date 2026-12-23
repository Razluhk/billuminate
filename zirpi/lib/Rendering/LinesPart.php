<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Zirpi\Rendering;

use OCA\Zirpi\Model\InvoiceModel;
use OCA\Zirpi\Model\Node;

/**
 * The lines section: invoice lines with their sub-lines and details.
 * Part of HtmlRenderer, which holds the state these methods share (language,
 * format, currency, field ids, anchors); split by topic to keep each file to
 * one part of the page.
 */
trait LinesPart {
    private function lines(InvoiceModel $m): string {
        $lines = $m->all('BG-25');
        $total = $this->countLines($lines);
        $html = '<section id="lines' . $this->anchor . '"><h2>' . $this->e($this->t('Lines')) . $this->bt('BG-25')
            . ($total > 0 ? '<span class="count">' . $total . '</span>' : '') . '</h2>';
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
            $unitPrice .= ' / ' . $this->format->number($base) . ' ' . $this->unit((string)$price->value('BT-150'), $base);
        }

        $details = $this->lineDetails($line, $item, $price, $sub);
        $lVat = $this->lineLabels[4];
        $vatCell = $this->code((string)$vat?->value('BT-151'), []) . ' ' . $this->e($this->format->percent($vat?->value('BT-152')));
        $name = $this->e($item?->value('BT-153'));
        // Narrow screens hide the quantity, price and VAT columns; the item
        // folds open to them in one line, and to the details below it.
        $mini = implode(' · ', array_filter([
            trim($quantity) !== '' && trim($unitPrice) !== '' ? $this->e($quantity) . ' × ' . $this->e($unitPrice) : $this->e(trim($quantity . ' ' . $unitPrice)),
            trim(strip_tags($vatCell)) !== '' ? '<span class="nw">' . $this->e($lVat) . ' ' . $vatCell . '</span>' : '',
        ], static fn (string $part): bool => $part !== ''));
        $html = '<tr class="line depth' . min($depth, 5) . '">'
            . $this->cell($this->e($line->value('BT-126')))
            . $this->cell('<span class="item wide">' . $name . '</span>'
                . '<details class="narrow"><summary><span class="item">' . $name . '</span></summary><span class="mini">' . $mini . '</span></details>'
                . $details)
            . $this->cell($this->e($quantity), true)
            . $this->cell($this->e($unitPrice), true)
            . $this->cell($vatCell, true)
            . $this->cell('<span class="lbl">' . $this->e($this->lineLabels[5]) . '</span><span class="val">' . $this->e($this->format->amount($line->value('BT-131'), $this->currency)) . '</span>', true)
            . '</tr>';
        foreach ($line->childrenOf('BG-DEX-01') as $child) {
            $html .= $this->lineRows($child, $depth + 1, $count);
        }
        return $html;
    }

    private function lineDetails(Node $line, ?Node $item, ?Node $price, bool $sub): string {
        $rows = [];
        $description = trim((string)$item?->value('BT-154'));
        if ($item !== null) {
            // The scheme of a seller's number is the seller's own word for it (FatturaPA CodiceTipo).
            $rows[] = [$this->t("Seller's item number"), $this->e($this->withSchemes($item->childrenOf('BT-155'), false)), 'BT-155'];
            $rows[] = [$this->t("Buyer's item number"), $this->e($this->withSchemes($item->childrenOf('BT-156'), false)), 'BT-156'];
            $rows[] = [$this->t('Standard identifier'), $this->e($this->withSchemes($item->childrenOf('BT-157'))), 'BT-157'];
            $rows[] = [$this->t('Classification'), $this->e($this->withSchemes($item->childrenOf('BT-158'), false)), 'BT-158'];
            $rows[] = [$this->t('Country of origin'), $this->e($this->country($item->value('BT-159'))), 'BT-159'];
            foreach ($item->childrenOf($sub ? 'BG-DEX-08' : 'BG-32') as $attr) {
                $rows[] = [(string)$attr->value('BT-160'), $this->e($attr->value('BT-161')), 'BT-160, BT-161'];
            }
        }
        $rows[] = [$this->t('Note'), '<span class="ml">' . $this->e(implode("\n", $this->values($line, 'BT-127'))) . '</span>', 'BT-127'];
        // The scheme belongs to the identifier, as for the one of the invoice (BT-18).
        $rows[] = [$this->t('Object identifier'), $this->e($this->withScheme($line->child('BT-128'))), 'BT-128'];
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
        // The description and the rest fold under the item: closed, the
        // description shows its first two lines; open, all of it and the rest.
        $more = $this->dl($rows, 'details');
        $desc = $description !== '' ? '<span class="ml desc">' . $this->e($description) . $this->bt('BT-154') . '</span>' : '';
        if ($more === '') {
            return $desc;
        }
        return '<details class="more"><summary>' . ($desc !== '' ? $desc : '<span>' . $this->e($this->t('Details')) . '</span>') . '</summary>' . $more . '</details>';
    }

    /** @param list<string> $ids amount, base, percentage, reason, reason code */
    private function allowanceText(Node $n, array $ids): string {
        [$amount, $base, $pct, $reason, $code] = $ids;
        $parts = [$this->format->amount($n->value($amount), $this->currency)];
        if ($n->value($pct) !== null) {
            $percent = $this->format->percent($n->value($pct));
            // The base amount is optional.
            $parts[] = $n->value($base) === null ? $percent : $this->t('%1$s of %2$s', [$percent, $this->format->amount($n->value($base), $this->currency)]);
        }
        $parts[] = $this->join([$n->value($code), $n->value($reason)]);
        return $this->join($parts);
    }
}
