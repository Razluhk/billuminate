<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Billuminate\Rendering;

use OCA\Billuminate\Model\InvoiceModel;
use OCA\Billuminate\Payment\GiroCode;
use OCA\Billuminate\Payment\PaymentTerms;
use OCA\Billuminate\Service\CodeLists;
use OCA\Billuminate\Service\QrCode;

/**
 * The payment block of the overview: means, accounts, terms and the GiroCode.
 * Part of HtmlRenderer, which holds the state these methods share (language,
 * format, currency, field ids, anchors); split by topic to keep each file to
 * one part of the page.
 */
trait PaymentPart {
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
            ];
            // One instruction may name more than one remittance text; each is shown.
            foreach ($this->values($means, 'BT-83') as $reference) {
                $rows[] = [$this->t('Remittance information'), '<span class="copy">' . $this->e($reference) . '</span>', 'BT-83'];
            }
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
        $parsed = PaymentTerms::parse($terms);
        $rows = [];
        if ($parsed->text !== '') {
            $rows[] = [$this->t('Payment terms'), '<span class="ml">' . $this->e($parsed->text) . '</span>', 'BT-20'];
        }
        foreach ($parsed->steps as $step) {
            $percent = $this->format->percent($step['percent']);
            $days = (string)$step['days'];
            $base = $step['base'] === null ? null : $this->format->amount($step['base'], $this->currency);
            if ($step['kind'] === 'SKONTO') {
                $value = $base === null
                    ? $this->t('%1$s if paid within %2$s days', [$percent, $days])
                    : $this->t('%1$s if paid within %2$s days, on %3$s', [$percent, $days, $base]);
                $rows[] = [$this->t('Early payment discount'), $this->e($value), 'BT-20'];
            } else {
                $value = $base === null
                    ? $this->t('%1$s after %2$s days', [$percent, $days])
                    : $this->t('%1$s after %2$s days, on %3$s', [$percent, $days, $base]);
                $rows[] = [$this->t('Late payment interest'), $this->e($value), 'BT-20'];
            }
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
}
