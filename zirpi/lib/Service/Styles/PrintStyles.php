<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Zirpi\Service\Styles;

/**
 * What changes on paper (A4): no controls, light colours, page numbers, and
 * the breaks between pages.
 */
final class PrintStyles {
    public const CSS = <<<'CSS'
@media print{
.scroll{overflow:visible}
html.dark,html.light,html.dark-contrast,html.light-contrast{--bg:#fff;--fg:#000;--muted:#444;--line:#bbb;--head:#eee;--accent:#000;--note:#fff}
html.dark,html.dark-contrast{--mark:#b6d4e7;--credit:#bfe6cb}
body{font-size:10pt}
header.top{padding:0 0 12px}
.head{grid-template-columns:minmax(0,1fr) 300px;grid-template-areas:"ident pay" "parties parties";grid-template-rows:auto auto;column-gap:28px}
.parties{grid-template-columns:1fr 1fr;margin-top:16px}
nav.jump,.back,.pay-hint.soon,.pay-hint.overdue,.pay-toggle,.srcnote::after{display:none}
details.pay>summary::before,details.pay>summary::after,details.party>summary::after,details.fold>summary::after,details.more>summary::before{display:none}
details.pay,div.pay,a.pay{background:none;border-color:var(--line)}
main{max-width:none;padding:0}
section{break-before:auto;padding-top:16px}
h2,h3,summary{break-after:avoid}
tr,.card,details.pay,.calc,.girocode{break-inside:avoid}
table.lines tbody tr:hover td,table.totals tr:hover th,table.totals tr:hover td,.vat-breakdown tbody tr:hover td{background:none}
}
/* Print layout for A4: title and amount due on one line, parties side by side without cards, totals under the lines, payment and GiroCode kept together, page numbers in the footer. The calculation in the head is left out: the totals carry the same amounts. */
@page {
  size: A4;
  margin: 15mm 15mm 17mm;
  @bottom-left { content: "Zirpi"; font: 8pt system-ui,-apple-system,"Segoe UI",Roboto,sans-serif; color: #485e70; }
  @bottom-right { content: counter(page) "  /  " counter(pages); font: 8pt system-ui,-apple-system,"Segoe UI",Roboto,sans-serif; color: #485e70; }
}
@media print {
  html[class] { --line: #c4cfd5; --muted: #435568; --fg: #13293a; --accent: #046594; --head: #f0f5f7; color-scheme: light; }
  body { font: 9pt/1.32 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif; font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
  .invoice + .invoice { break-before: page; border: 0; }
  header.top { padding: 0; border-top: 2pt solid var(--accent); }
  .head { grid-template-columns: minmax(0, 1fr) 32%; gap: 12pt 12pt; padding-top: 10pt; }
  .head:not(:has(>.pay)) { grid-template-areas: "ident" "parties"; }
  h1 { font-size: 18pt; margin: 5pt 0 9pt; }
  h2 { font-size: 12pt; padding: 0; margin: 0 0 6pt; }
  h2 .count { font-size: 9pt; }
  h3, details.fold>summary h3 { font-weight: 650; font-size: 10pt; margin: 6pt 0 4pt; }
  section { padding-top: 12pt; }
  .ident { display: flex; flex-direction: column; }
  .ident h1 { order: -1; margin: 0 0 4pt; }
  .ident dl.keyfacts { order: 0; gap: 5pt 16pt; }
  dl.keyfacts dt, .pay-label, .pay-hint, details.source, .notice { font-size: 8pt; }
  dl.keyfacts dd { font-size: 9pt; margin: 1pt 0 0; }
  .ident .source { order: 1; margin-top: 6pt; }
  details.source .notice { margin: 2pt 0 0; font-size: 7.5pt; max-width: none; }
  details.source>summary::before { display: none; }
  details.pay, div.pay, a.pay { text-align: right; border: none; padding: 1pt 0; background: none; }
  details.pay>summary mark.amount, div.pay mark.amount { font-size: 17pt; margin: 3pt 0; white-space: normal; }
  .pay-hints { margin-top: 5pt; padding-top: 4pt; border: 0; }
  /* The full totals table contains the underlying amounts. */
  .head .calcs { display: none; }
  .parties { margin: 0; gap: 18pt; border-top: .6pt solid var(--line); padding-top: 8pt; }
  .card, .block, .parties .card { border: none; border-radius: 0; padding: 0; }
  details.party[open]>summary { margin: 0 0 2pt; padding: 0; }
  details.party>summary h3,.block h3 { font-size: 8pt; color: var(--accent); letter-spacing: .03em; text-transform: uppercase; margin: 0 0 2pt; font-weight: 600; }
  details.party>summary .name { font-size: 10pt; }
  .address { margin: 0 0 4pt; }
  dl.fields { display: grid; grid-template-columns: minmax(0, 27%) minmax(0, 1fr); gap: 1pt 7pt; font-size: 8.5pt; margin: 3pt 0; }
  .card dl.fields { grid-template-columns: minmax(0, 34%) minmax(0, 1fr); font-size: 8pt; }
  .scroll { margin: 3pt 0 5pt; }
  table:not(.qr table) :is(td,th) { padding: 3pt 4pt; font-size: 8.5pt; }
  table:not(.qr table) :is(td,th):first-child { padding-left: 0; }
  table:not(.qr table) :is(td,th):last-child { padding-right: 0; }
  table:not(.qr table) thead th { font-size: 8pt; color: var(--muted); border-bottom: 1pt solid #53697a; background: transparent; }
  thead { display: table-header-group; }
  .item { font-weight: 600; }
  .desc, details.more>summary, dl.details { font-size: 8pt; }
  dl.details { margin: 2pt 0 0; gap: 0 4pt; }
  details.fold, section>details.fold:last-child,section>.sum:last-child { border: 0; }
  details.fold[open] { padding-bottom: 3pt; }
  section[id^="overview"]>h2:has(+.sum) { display:none; }
  .sum { break-inside: avoid; }
  table.totals { width: 61%; margin: 0 0 0 auto; min-width: 0; }
  table.totals tbody tr :is(td,th) { border: none; padding-block: 1.5pt; }
  table.totals tbody tr.due :is(th,td) { border-top: 1pt solid var(--fg); padding-top: 4pt; font-size: 11pt; }
  .sum mark.amount { padding: 0; }
  .sum mark.amount::before { inset-inline: -2pt; }
  details.fold:has(.girocode), .block, .note, details.fold:has(>.scroll) { break-inside: avoid; }
  details.fold:has(.girocode) { border-top: .8pt solid var(--line); }
  .girocode { flex-wrap: nowrap; gap: 12pt; margin: 6pt 0; }
  .girocode .notice { font-size: 8pt; max-width: 78mm; }
  .qr { border: 0; padding: 12px; }
  .qr td { width: 3px; height: 3px; min-width: 3px; padding: 0; }
  .note { margin: 3pt 0; border-left: 1.5pt solid var(--line); padding: 2pt 7pt; }
  .note p { margin: 0; }
  .blocks { display: block; }
  .block { margin-bottom: 6pt; }
  section[id^="attachments"], section[id^="supplements"] { margin-top: 7pt; border-top: .7pt solid var(--line); padding-top: 7pt; }
  .bt { white-space: normal; font-size: 7pt; }
  /* Pair related secondary records when there is room on paper. */
  .blocks:has(>.block:nth-child(2))>.block:nth-child(-n+2) {
    display:inline-block; vertical-align:top; width:49.5%; padding-right:8pt;
  }
  .blocks:has(>.block:nth-child(2))>.block:nth-child(-n+2) dl.fields { display:block; }
  .blocks:has(>.block:nth-child(2))>.block:nth-child(-n+2) dd { margin-bottom:2pt; }
  details.fold:has(.girocode)::details-content {
    display:grid; grid-template-columns:minmax(0,1fr) max-content; column-gap:14pt; align-items:start;
  }
  details.fold:has(.girocode) dl.fields { grid-column:1; grid-template-columns:31% minmax(0,1fr); }
  .girocode { display:contents; }
  .girocode .qr { grid-column:2; grid-row:1 / span 2; justify-self:end; }
  .girocode .notice { grid-column:1 / -1; max-width:none; margin:4pt 0 0; }
  .block:last-child { margin-bottom:0; }
  .blocks .block:only-child dl.fields { grid-template-columns:27% minmax(0,1fr); }
  section[id^="overview"]>details.fold:has(>.scroll table thead th:nth-child(3):last-child):not(:has(tbody tr:nth-child(3))) {
    display:inline-block; width:49.5%; vertical-align:top; padding-right:9pt;
  }
  section[id^="overview"]>details.fold:has(>.scroll table thead th:nth-child(3):last-child) th { white-space:normal; }
  .sum>details.fold>summary { justify-content:flex-start; margin-left:39%; }
  .sum>details.fold>summary h3 { font-size:9pt; color:var(--accent); margin:0 0 4pt; }
  section[id^="overview"]>details.fold:has(>.scroll) td { white-space:normal; }

  body:has(>header .pay.credit) .sum mark.amount,
  .invoice:has(.pay.credit) .sum mark.amount { --stroke: var(--credit); }
  table.totals tbody tr.due :is(th,td) { break-before: avoid; }
  .payment, .pay-data { display: contents; }
  details.fold:has(>dl.fields), details.fold:has(.payment) { break-inside: avoid; }
  .scroll td { overflow-wrap: anywhere; }
  /* Column heads break between words only; the number column keeps "Pos." whole. */
  thead th { overflow-wrap: normal; }
  table.lines th:first-child { white-space: nowrap; }
}
/* The screen design changes rules that print shares; print keeps its A4 look. Highlights are the light ones in every theme, also where the details are open. */
@media print {
  html[class] { --mark: #b6d4e7; --mark-hi: #9cc5df; --credit: #bfe6cb; --credit-hi: #a3dab4; }
  h1 { letter-spacing: -.03em; line-height: 1.25; }
  h2 { letter-spacing: -.02em; }
  details.source>summary { gap: 4px 12px; min-height: 0; }
  .format { font-size: inherit; font-weight: 600; color: var(--fg); }
  .format+.srcnote { padding-left: 12px; }
  .pay-label { color: var(--muted); font-weight: 400; padding-right: 0; }
  details.pay>summary mark.amount, div.pay mark.amount { letter-spacing: -.025em; line-height: 1.2; }
  .pay-hint { color: var(--muted); }
  .parties { border-bottom: 0; padding-bottom: 0; }
  .parties .card+.card { border-left: 0; padding: 0; }
  details.party>summary, details.fold>summary { min-height: 0; }
  details.party[open]>summary, details.fold[open]>summary { color: inherit; }
  details.party[open] .fields { grid-template-columns: minmax(0, 34%) minmax(0, 1fr); gap: 1pt 7pt; }
  details.party[open] .fields dd { margin-bottom: 0; }
  table.lines { font-size: inherit; }
  table.lines .item { font-size: inherit; }
  table.lines thead th:first-child { min-width: 0; }
  table.lines thead th .bt { display: inline; width: auto; max-width: none; margin: 0 0 0 4px; }
  table.lines thead th.num .bt { margin-left: 4px; }
  .bt { overflow-wrap: inherit; }
  table.lines td:first-child { color: inherit; }
  table.lines td:last-child { font-size: 8.5pt; }
  table.lines tbody tr:is(:focus-within,:has(details[open])) td { background: none; }
  table.lines tbody tr:is(:focus-within,:has(details[open])) td:first-child { box-shadow: none; color: inherit; }
  table.lines tbody tr:is(:focus-within,:has(details[open])) td:last-child { text-decoration: none; }
  details.more>summary, details.more[open]>summary .desc { color: var(--muted); }
  details.more[open] dl.details { padding-left: 0; border-left: 0; }
  dl.details { grid-template-columns: max-content 1fr; }
  .desc { line-height: inherit; margin-top: 0; }
  table.totals tr.due :is(th,td) { font-weight: 700; }
}
CSS;
}
