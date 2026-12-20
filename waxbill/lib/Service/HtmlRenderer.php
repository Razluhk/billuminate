<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Waxbill\Service;

use OCA\Waxbill\Model\InvoiceModel;
use OCA\Waxbill\Payment\PaymentSummary;
use OCA\Waxbill\Rendering\HeaderPart;
use OCA\Waxbill\Rendering\HtmlParts;
use OCA\Waxbill\Rendering\LinesPart;
use OCA\Waxbill\Rendering\OverviewPart;
use OCA\Waxbill\Rendering\PaymentPart;
use OCA\Waxbill\Rendering\PrintFooter;
use OCA\Waxbill\Rendering\SupplementsPart;

/**
 * Turns the EN 16931 model into one self-contained HTML document: overview,
 * lines, supplements, attachments, reachable through a jump bar of anchors.
 *
 * Every value from the invoice is foreign text and leaves this class only
 * through e(), or as a CSS string through PrintFooter; the page has no
 * script, no external resource, and its only style sheet is the embedded one. Multi-line free text keeps its line
 * breaks through CSS (white-space: pre-wrap), not through markup.
 */
final class HtmlRenderer {
    use HeaderPart;
    use OverviewPart;
    use PaymentPart;
    use LinesPart;
    use SupplementsPart;
    use HtmlParts;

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

    /** What the invoice being written says about paying it, decided once for all its parts. */
    private PaymentSummary $payment;

    /** Whether labels carry the ids of the EN 16931 terms ("BT-1"). */
    private bool $showIds = false;

    /**
     * Appended to the section anchors of the second and later invoice of a
     * file ("-2"), so that every jump link stays within its own invoice.
     */
    private string $anchor = '';

    /**
     * Column labels of the lines table: its head, and the VAT label of the
     * line that narrow screens open under the item.
     *
     * @var list<string>
     */
    private array $lineLabels = [];

    /**
     * @param ?string $today the reader's date (YYYY-MM-DD) for the due date
     *        hint ("due in 3 days"); null leaves relative hints out
     */
    public function __construct(
        private readonly Translator $tr,
        private readonly ?string $today = null,
    ) {
        $this->format = Format::forLanguage($tr->language, $tr);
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
        $footers = [];
        $count = count($models);
        foreach ($models as $i => $model) {
            $this->anchor = $i === 0 ? '' : '-' . ($i + 1);
            $this->payment = PaymentSummary::of($model);
            [$heading, $html] = $this->invoice($model, $source, $i + 1, $count);
            $title = $title === '' ? $heading : $title;
            $footers[] = $this->footer($model);
            $body .= $count === 1 ? $html : '<div class="invoice">' . $html . '</div>';
        }
        $this->anchor = '';
        return $this->page($title, $body, $theme, PrintFooter::css($footers));
    }

    /** What the printed pages after the first call this invoice; empty without a number. */
    private function footer(InvoiceModel $model): string {
        $number = PrintFooter::number($model->value('BT-1'));
        return $number === '' ? '' : $this->t($this->payment->credit ? 'Credit note %s' : 'Invoice %s', [$number]);
    }

    /**
     * Header and main part of one invoice.
     *
     * @return array{0: string, 1: string} title, HTML
     * @param array{name: string, embedded?: ?string} $source
     */
    private function invoice(InvoiceModel $model, array $source, int $position, int $count): array {
        $this->currency = (string)$model->value('BT-5');
        // A plain variable: scripts/l10n.py finds both texts in this form.
        $isCredit = $this->payment->credit;
        $title = $this->t($isCredit ? 'Credit note %s' : 'Invoice %s', [(string)$model->value('BT-1')]);

        $label = $this->formatLabel($model, $source);
        // The head: one caption line (format, and the source behind "display
        // only"), the title, the key facts; beside them the amount due as a
        // card, under them seller and buyer. The tab bar follows and stays
        // in view while the page scrolls.
        $attachments = count($this->attachmentDocs($model));
        $body = '<header class="top" id="top' . $this->anchor . '">'
            . '<div class="head"><div class="ident">'
            . '<details class="source"><summary>'
            . ($label !== '' ? '<span class="format">' . $this->e($label) . '</span>' : '')
            . '<span class="srcnote">' . $this->e($this->t('Display only, not a validation')) . '</span></summary>'
            . '<p class="notice">' . $this->e($this->notice($model, $source)) . '</p></details>'
            . '<h1>' . $this->e($title) . '</h1>'
            . $this->keyFacts($model)
            . '</div>' . $this->amountDue($this->payment, $model->find('BG-22')) . $this->parties($model) . '</div>'
            . ($count > 1 ? '<p class="notice">' . $this->e($this->t('Invoice %1$s of %2$s in this file', [(string)$position, (string)$count])) . '</p>' : '')
            . ($this->profile($model) === 'extended'
                ? '<p class="notice">' . $this->e($this->t('Profile EXTENDED: details beyond the European standard EN 16931 are not shown.')) . '</p>'
                : '')
            . '</header>'
            . '<nav class="jump" aria-label="' . $this->e($this->t('Sections')) . '">'
            . '<a href="#lines' . $this->anchor . '">' . $this->e($this->t('Lines')) . '</a>'
            . '<a href="#overview' . $this->anchor . '">' . $this->e($this->t('Totals & payment')) . '</a>'
            . '<a href="#supplements' . $this->anchor . '">' . $this->e($this->t('More information')) . '</a>'
            // The attachments tab only when there are attachments, with their number.
            . ($attachments > 0 ? '<a href="#attachments' . $this->anchor . '">' . $this->e($this->t('Attachments')) . '<span class="count">' . $attachments . '</span></a>' : '')
            . '<span class="meta">' . $this->e($source['name']) . '</span>'
            . '</nav>'
            . '<main>'
            . $this->lines($model)
            . $this->overview($model)
            . $this->supplements($model)
            . $this->attachments($model)
            . '</main>';

        return [$title, $body];
    }

    /** An error page in the same frame and style, for refusals and failures. */
    public function renderError(string $heading, string $message, string $theme): string {
        $body = '<main><section class="error"><h1>' . $this->e($heading) . '</h1>'
            . '<p>' . $this->e($message) . '</p></section></main>';
        return $this->page($heading, $body, $theme);
    }

    private function page(string $title, string $body, string $theme, string $css = ''): string {
        $primary = strtolower(substr($this->tr->language, 0, 2));
        $lang = in_array($primary, ['de', 'fr', 'nl', 'es', 'it', 'pl'], true) ? $primary : 'en';
        $theme = self::isKnownTheme($theme) ? $theme : self::THEME_LIGHT;
        return '<!DOCTYPE html><html lang="' . $lang . '" class="' . $theme . '"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . $this->e($title) . '</title>'
            . '<style>' . Stylesheet::CSS . $css . '</style></head><body>'
            . $body . '</body></html>';
    }
}
