<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Zirpi\Rendering;

use OCA\Zirpi\Model\InvoiceModel;
use OCA\Zirpi\Payment\GiroCode;
use OCA\Zirpi\Payment\PaymentTerms;
use OCA\Zirpi\Payment\Transfer;
use OCA\Zirpi\Service\CodeLists;
use OCA\Zirpi\Service\QrCode;

/**
 * The payment block of the overview: means, accounts, terms and the GiroCode.
 * Part of HtmlRenderer, which holds the state these methods share (language,
 * format, currency, field ids, anchors); split by topic to keep each file to
 * one part of the page.
 */
trait PaymentPart {
    /**
     * Modules per side above which a GiroCode does not fit the narrowest
     * phones (320 px) with modules of 4 px; it gets 3 px there (stylesheet,
     * .qr.large), so that every module stays square.
     */
    private const LARGE_CODE = 57;

    private function payment(InvoiceModel $m): string {
        $html = '';
        $transfer = $this->payment->transfer;
        $payload = $transfer === null ? null : GiroCode::payload($transfer);
        foreach ($m->all('BG-16') as $instruction => $means) {
            // What the transfer rows of a phone show already, it hides here.
            $shown = $transfer !== null && $transfer->instruction === $instruction ? [$transfer->iban, $transfer->remittance] : [];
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
                $rows[] = [$this->t('Remittance information'), '<span class="copy">' . $this->e($reference) . '</span>', 'BT-83', in_array(trim($reference), $shown, true)];
            }
            foreach ($means->childrenOf('BG-17') as $account) {
                // CII can name the same account twice, as IBAN and as a
                // proprietary account number; both are shown, the IBAN first.
                $ids = $this->values($account, 'BT-84');
                usort($ids, fn (string $a, string $b): int => (int)$this->looksLikeIban($b) <=> (int)$this->looksLikeIban($a));
                foreach ($ids as $id) {
                    $rows[] = [$this->t('IBAN / account'), '<span class="mono copy">' . $this->account($id) . '</span>', 'BT-84', in_array(strtoupper(preg_replace('/\s+/', '', $id) ?? ''), $shown, true)];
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
                $rows[] = [$this->t('Debited account'), '<span class="mono">' . $this->account((string)$debit->value('BT-91')) . '</span>', 'BT-91'];
            }
            $html .= $this->dl($rows, 'fields pairs', true);
        }
        // UBL may repeat the payment terms; every one of them is shown.
        foreach ($this->values($m->root, 'BT-20') as $terms) {
            $html .= $this->dl($this->paymentTerms($terms), 'fields pairs', true);
        }
        return $html === '' ? '' : $this->h3($this->t('Payment'), 'BG-16')
            . '<div class="payment"><div class="pay-data">' . ($transfer === null ? '' : $this->transfer($transfer, $payload)) . $html . '</div>'
            . ($transfer === null ? '' : $this->giroCode($transfer, $payload)) . '</div>';
    }

    /**
     * An account number; an IBAN in groups of four. The gaps are drawn by the
     * stylesheet and are no text, so a copy has none.
     */
    private function account(string $id): string {
        return $this->looksLikeIban($id)
            ? implode('', array_map(fn (string $four): string => '<span class="four">' . $this->e($four) . '</span>', str_split(preg_replace('/\s+/', '', $id) ?? '', 4)))
            : $this->e($id);
    }

    /**
     * Payee, IBAN, amount and remittance information as large rows, for
     * paying on the phone that shows the invoice: it cannot scan its own
     * screen. Only a phone shows them. They come from the same place as the
     * GiroCode: an invoice that asks for no transfer has neither, and the
     * account and the reference always belong together. Unlike the code they
     * are always the full values of the invoice; where the code has no room
     * for them, the row says so.
     *
     * What is copied fits a form field: the gaps in the IBAN and the marks
     * between the thousands are drawn by the stylesheet and are no text.
     *
     * @param ?string $payload that of its GiroCode, null when it has no room
     */
    private function transfer(Transfer $transfer, ?string $payload): string {
        $amount = implode('<span class="thousands"></span>', array_map($this->e(...), explode($this->format->groupSeparator(), $this->format->amount($transfer->amount))));
        $rows = '';
        foreach ([
            [$this->t('Payee'), $transfer->payeeTerm, '<span class="copy">' . $this->e($transfer->payee) . '</span>'],
            ['IBAN', 'BT-84', '<span class="mono copy">' . $this->account($transfer->iban) . '</span>'],
            [$this->t('Amount'), 'BT-115', '<span class="copy">' . $amount . '</span> EUR'],
            [$this->t('Remittance information'), $transfer->remittanceTerm, '<span class="copy">' . $this->e($transfer->remittance) . '</span>'
                . ($payload === null ? '<span class="limit">' . $this->e($this->noRoom($transfer->remittance)) . '</span>' : '')],
        ] as [$label, $id, $value]) {
            $rows .= '<div><dt>' . $this->e($label) . $this->bt($id) . '</dt><dd>' . $value . '</dd></div>';
        }
        return '<div class="transfer"><dl>' . $rows . '</dl><p class="notice">' . $this->e($this->t('To copy a value, tap and hold it.')) . '</p></div>';
    }

    /** Why a transfer that the invoice asks for has no GiroCode. */
    private function noRoom(string $remittance): string {
        $length = mb_strlen($remittance, 'UTF-8');
        return $length > GiroCode::MAX_REMITTANCE
            ? $this->t('A transfer holds at most %1$s characters of remittance information, this one has %2$s. That is why there is no GiroCode.', [(string)GiroCode::MAX_REMITTANCE, (string)$length])
            : $this->t('Payee and remittance information are too long for a GiroCode.');
    }

    /**
     * The GiroCode for paying with a banking app, drawn as a table of
     * modules because the page holds no image. Black on white in either
     * theme, with the quiet zone of four modules the EPC guideline asks for.
     * Hidden from screen readers; the text below it says what it holds.
     * On a phone it is folded behind its own heading, which nothing else shows.
     * Where it has no room for the transfer, the reason takes its place; a
     * phone has that beside the row to copy.
     *
     * @param ?string $payload null when the code has no room for the transfer
     */
    private function giroCode(Transfer $transfer, ?string $payload): string {
        if ($payload === null) {
            return '<p class="notice wide">' . $this->e($this->noRoom($transfer->remittance)) . '</p>';
        }
        $rows = '';
        $modules = QrCode::encode($payload)['modules'];
        foreach ($modules as $row) {
            $rows .= '<tr>' . strtr($row, ['1' => '<td class="k"></td>', '0' => '<td></td>']) . '</tr>';
        }
        $text = $this->t('GiroCode: scan it with a banking app to fill in the transfer of %1$s to %2$s. Check payee, IBAN and amount against the invoice before you pay.', [
            $this->format->amount($transfer->amount, 'EUR'),
            GiroCode::name($transfer),
        ]);
        return '<details class="narrow"><summary>' . $this->e($this->t('GiroCode to scan with another device')) . '</summary></details>'
            . '<div class="girocode"><div class="' . (count($modules) > self::LARGE_CODE ? 'qr large' : 'qr') . '" aria-hidden="true"><table><tbody>' . $rows . '</tbody></table></div>'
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
