<?php

/**
 * SPDX-FileCopyrightText: 2026 Razluhk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Billuminate\Service;

/**
 * The only style sheet of the invoice page, embedded in it.
 *
 * The page runs in an opaque origin and cannot see Nextcloud's theme
 * variables, so light and dark come in as a class on <html> that the viewer
 * component chose (theme=light|dark in the URL). Print always uses the light
 * palette and shows every section one after the other.
 */
final class Stylesheet {
    public const CSS = <<<'CSS'
:root{color-scheme:light}
html.light{--bg:#fff;--fg:#1d1d1f;--muted:#5f6368;--line:#dadce0;--head:#f3f4f6;--accent:#00679e;--note:#fafafa;--err:#8a2f2f;--mark:#b6d4e7;--mark-hi:#9cc5df;--credit:#bfe6cb;--credit-hi:#a3dab4;--warn:#a1360f}
html.dark{color-scheme:dark;--bg:#171717;--fg:#ececec;--muted:#a6a6a6;--line:#3a3a3a;--head:#222;--accent:#6cb8ec;--note:#1e1e1e;--err:#f0a3a3;--mark:#30495b;--mark-hi:#3b5a70;--credit:#24462f;--credit-hi:#2c5a3a;--warn:#ffb38a}html.light-contrast{--bg:#fff;--fg:#000;--muted:#000;--line:#000;--head:#ebebeb;--accent:#00406b;--note:#f2f2f2;--err:#6b0000;--mark:#a9c6da;--mark-hi:#8fb5cf;--credit:#a8dcb6;--credit-hi:#8fd0a2;--warn:#7a1f00}html.dark-contrast{color-scheme:dark;--bg:#000;--fg:#fff;--muted:#fff;--line:#fff;--head:#1f1f1f;--accent:#9fd8ff;--note:#141414;--err:#ffc7c7;--mark:#2c4c63;--mark-hi:#36607d;--credit:#1d5030;--credit-hi:#256a3f;--warn:#ffc7a8}
*{box-sizing:border-box}
html{--tint:color-mix(in srgb,var(--accent) 7%,var(--bg));--tint-line:color-mix(in srgb,var(--accent) 24%,var(--bg))}
body{margin:0;background:var(--bg);color:var(--fg);font:14px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;overflow-wrap:break-word}
.invoice+.invoice{border-top:6px solid var(--line)}
header.top{background:var(--bg);padding:24px 24px 20px}
header.top>*{max-width:1152px}
.head{display:grid;grid-template-columns:minmax(0,1fr) minmax(260px,340px);grid-template-areas:"ident pay" "parties pay";grid-template-rows:auto 1fr;gap:0 44px;align-items:start}
.head:not(:has(>.pay)){grid-template-columns:minmax(0,1fr)}
.ident{grid-area:ident;min-width:0}
.head>.pay{grid-area:pay}
.head>.parties{grid-area:parties}
h1{font-size:clamp(22px,2.3vw,32px);font-weight:650;letter-spacing:-.03em;line-height:1.25;margin:10px 0 14px}
h2{font-size:20px;font-weight:650;letter-spacing:-.02em;margin:0 0 12px;padding:4px 0}
h2 .count{color:var(--muted);font-size:15px;font-weight:400;letter-spacing:0;margin-left:8px}
h3{font-size:12px;font-weight:650;text-transform:uppercase;letter-spacing:.05em;margin:24px 0 8px;color:var(--muted)}
main{padding:0 24px 48px;max-width:1200px}
section{padding-top:28px;scroll-margin-top:56px}
dl.keyfacts{display:flex;flex-wrap:wrap;gap:8px 40px;margin:0;line-height:1.35}
dl.keyfacts dt{color:var(--muted);font-size:13px}
dl.keyfacts dd{margin:2px 0 0;font-weight:600;font-size:15px}
details.pay,div.pay,a.pay{display:block;background:var(--tint);border:1px solid var(--tint-line);border-radius:12px;padding:16px 20px 14px;color:var(--fg);text-decoration:none}
details.pay>summary{list-style:none;cursor:pointer;display:block;position:relative;border-radius:8px}
details.pay>summary::-webkit-details-marker{display:none}
details.pay>summary::before{content:"";position:absolute;right:0;top:0;width:28px;height:28px;border-radius:50%;background:var(--bg)}
details.pay>summary::after{content:"";position:absolute;right:10px;top:8px;width:7px;height:7px;border-right:2px solid var(--accent);border-bottom:2px solid var(--accent);transform:rotate(45deg);transition:transform .15s ease-out,top .15s ease-out}
details.pay[open]>summary::after{top:12px;transform:rotate(-135deg)}
details.pay>summary:focus-visible,a.pay:focus-visible{outline:2px solid var(--accent);outline-offset:4px}
.pay-label{display:block;font-size:13px;color:var(--muted)}
mark.amount{--stroke:var(--mark);position:relative;isolation:isolate;color:var(--fg);background:none;padding:0 2px;font-variant-numeric:tabular-nums;white-space:nowrap}
mark.amount::before{content:"";position:absolute;inset:55% -5px 0 -5px;z-index:-1;background:var(--stroke);clip-path:polygon(2% 25%,100% 0,97.5% 78%,0 100%);transition:top .15s ease-out;-webkit-print-color-adjust:exact;print-color-adjust:exact}
details.pay>summary mark.amount,div.pay mark.amount{display:inline-block;font-size:30px;font-weight:700;letter-spacing:-.025em;line-height:1.2;margin:4px 0 6px}
details.pay>summary:hover mark.amount,details.pay>summary:focus-visible mark.amount,details.pay[open]>summary mark.amount,.sum:target mark.amount{--stroke:var(--mark-hi)}
details.pay>summary:hover mark.amount::before,details.pay>summary:focus-visible mark.amount::before,details.pay:has(.calc.final:hover)>summary mark.amount::before,.sum:target mark.amount::before{top:15%}
.credit mark.amount{--stroke:var(--credit)}
details.pay.credit>summary:hover mark.amount,details.pay.credit[open]>summary mark.amount{--stroke:var(--credit-hi)}
.pay.credit{--tint:color-mix(in srgb,var(--credit) 30%,var(--bg));--tint-line:color-mix(in srgb,var(--credit) 90%,var(--bg))}
@media (prefers-reduced-motion:reduce){mark.amount::before,details.pay>summary::after{transition:none}}
.pay-toggle{display:block;font-size:13px;font-weight:600;color:var(--accent)}
.pay-hide,details.pay[open] .pay-show{display:none}
details.pay[open] .pay-hide{display:inline}
.pay-hints{display:block;border-top:1px solid var(--tint-line);margin-top:12px;padding-top:10px}
.pay-hint{display:block;font-size:13px;color:var(--muted)}
.pay-hint+.pay-hint{margin-top:2px}
.pay-hint.soon{color:var(--fg);font-weight:600}
.pay-hint.overdue{color:var(--warn);font-weight:600}
.pay-none{display:block;font-size:20px;font-weight:700;line-height:1.3;margin-top:4px}
.calcs{border-top:1px dashed var(--tint-line);margin:14px 0 0;padding-top:8px}
.calc{display:flex;justify-content:space-between;gap:20px;font-size:13px;margin:0 -6px;padding:3px 6px;border-radius:4px}
.calc:hover{background:var(--bg)}
.calc .num{white-space:nowrap}
.calc.final{border-top:1px solid var(--tint-line);margin-top:6px;padding-top:8px;font-size:15px;font-weight:700}
.notice{color:var(--muted);font-size:12px;margin:0 0 8px}
details.source{font-size:13px;color:var(--muted)}
details.source>summary{list-style:none;cursor:pointer;display:flex;flex-wrap:wrap;align-items:center;gap:4px 12px;width:max-content;max-width:100%;border-radius:4px}
details.source>summary::-webkit-details-marker{display:none}
details.source>summary::before{content:"";flex:none;width:13px;height:16px;border:1.5px solid var(--accent);border-radius:2px;background:linear-gradient(var(--accent),var(--accent)) 2px 5px/6px 1.5px no-repeat,linear-gradient(var(--accent),var(--accent)) 2px 9px/4px 1.5px no-repeat}
details.source>summary:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
.format{font-weight:600;color:var(--fg);white-space:nowrap}
.format+.srcnote{border-left:1px solid var(--line);padding-left:12px}
.srcnote::after{content:"\203A";display:inline-block;margin-left:6px;transition:transform .15s ease-out}
details.source[open] .srcnote::after{transform:rotate(90deg)}
details.source .notice{margin:6px 0 0;max-width:70ch}
nav.jump{position:sticky;top:0;z-index:2;background:var(--bg);border-bottom:1px solid var(--line);display:flex;align-items:center;gap:0 28px;padding:0 24px;max-width:1200px}
nav.jump a{color:var(--muted);text-decoration:none;padding:12px 0;border-bottom:2px solid transparent;margin-bottom:-1px}
nav.jump a:hover{color:var(--fg);border-bottom-color:var(--line)}
nav.jump a:focus-visible{outline:2px solid var(--accent);outline-offset:2px;color:var(--fg)}
.meta{margin-left:auto;font-size:12px;color:var(--muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:40%}
nav.jump:not(:has(+main section:target)) a:first-child,nav.jump:has(+main section[id^="overview"]:target) a[href^="#overview"],nav.jump:has(+main section[id^="lines"]:target) a[href^="#lines"],nav.jump:has(+main section[id^="supplements"]:target) a[href^="#supplements"],nav.jump:has(+main section[id^="attachments"]:target) a[href^="#attachments"]{color:var(--accent);font-weight:600;border-bottom-color:var(--accent)}
.copy{-webkit-user-select:all;user-select:all}
.sum{scroll-margin-top:56px}
.back{font-size:12px;margin:0 0 8px}
.back a{color:var(--accent)}
.back a::before{content:"\2191  "}
.cards,.blocks{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(280px,100%),1fr));gap:16px}.blocks{grid-template-columns:repeat(auto-fit,minmax(min(400px,100%),1fr))}
.card,.block{border:1px solid var(--line);border-radius:10px;padding:6px 16px 12px}
.card h3,.block h3{margin-top:12px}
.name{font-weight:600;margin:0 0 4px}
.parties{grid-template-columns:repeat(auto-fit,minmax(min(220px,100%),1fr));gap:12px;margin:20px 0 0;align-items:start}
.parties .card{padding:12px 16px}
details.party>summary,details.more>summary,details.fold>summary{list-style:none;cursor:pointer}
details.party>summary::-webkit-details-marker,details.more>summary::-webkit-details-marker,details.fold>summary::-webkit-details-marker{display:none}
details.party>summary{position:relative;padding-right:28px;border-radius:6px}
details.party>summary::after{content:"+";position:absolute;right:0;top:50%;transform:translateY(-50%);font-size:22px;line-height:1;color:var(--accent)}
details.party[open]>summary::after{content:"\2212"}
details.party>summary h3{margin:0 0 2px;font-size:13px;font-weight:400;letter-spacing:0;text-transform:none;color:var(--muted)}
details.party>summary .name{display:block;margin:0;font-size:15px}
details.party[open]>summary{margin-bottom:10px}
details.party>summary:focus-visible,details.more>summary:focus-visible,details.fold>summary:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
details.more{margin:2px 0 0}
details.more>summary{display:flex;gap:4px;align-items:baseline;font-size:12px;color:var(--muted)}
details.more>summary::before{content:"+";color:var(--accent);font-weight:700;flex:none}
details.more[open]>summary::before{content:"\2212"}
details.more:not([open])>summary .desc{display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.desc{display:block;font-size:12px;color:var(--muted)}
details.fold{border-top:1px solid var(--line)}
details.fold>summary{display:flex;align-items:center;justify-content:space-between;gap:12px;border-radius:4px}
details.fold>summary h3{margin:12px 0;font-size:15px;font-weight:600;letter-spacing:0;text-transform:none;color:var(--fg)}
details.fold>summary::after{content:"+";font-size:22px;line-height:1;color:var(--accent)}
details.fold[open]>summary::after{content:"\2212"}
details.fold[open]{padding-bottom:14px}
section>details.fold:last-child,section>.sum:last-child{border-bottom:1px solid var(--line)}
.narrow{display:none}
.nw{white-space:nowrap}
table.lines td:last-child{font-weight:600}
table.lines tbody tr:hover td,table.totals tr:hover th,table.totals tr:hover td,table.vat tbody tr:hover td{background:var(--head)}
.address{margin:0 0 8px}
p{margin:0 0 6px}
dl.fields{display:grid;grid-template-columns:minmax(140px,max-content) 1fr;gap:2px 14px;margin:6px 0}
dl.fields dt{color:var(--muted)}
dl.fields dd{margin:0;overflow-wrap:anywhere}
dl.details{display:grid;grid-template-columns:max-content 1fr;gap:0 10px;margin:4px 0 0;font-size:12px}
dl.details dt{color:var(--muted)}
dl.details dd{margin:0;overflow-wrap:anywhere}
.scroll{overflow-x:auto;margin:6px 0 10px}
table{border-collapse:collapse;width:100%}
th,td{text-align:left;vertical-align:top;padding:5px 8px;border-bottom:1px solid var(--line)}
thead th{background:var(--head);font-weight:600;font-size:13px;color:var(--muted)}
.num{text-align:right;white-space:nowrap}
.num,table.totals td,dl.keyfacts dd,.mono{font-variant-numeric:tabular-nums}
td.num,th.num{text-align:right}
table.totals{width:auto;min-width:min(360px,100%);margin:6px 0 10px}
table.totals th{font-weight:normal;color:var(--muted)}
table.totals tr.due th,table.totals tr.due td{font-weight:700;color:var(--fg)}
table.lines td:first-child{white-space:nowrap}
tr.depth1 td:nth-child(2){padding-left:28px}
tr.depth2 td:nth-child(2){padding-left:48px}
tr.depth3 td:nth-child(2){padding-left:68px}
tr.depth4 td:nth-child(2),tr.depth5 td:nth-child(2){padding-left:88px}
tr.depth1,tr.depth2,tr.depth3,tr.depth4,tr.depth5{font-size:13px}
.item{font-weight:500}
.ml{white-space:pre-wrap}
.mono{font-family:ui-monospace,SFMono-Regular,Consolas,monospace}
.code{font-family:ui-monospace,SFMono-Regular,Consolas,monospace;color:var(--muted)}
.bt{font:500 11px/1 ui-monospace,SFMono-Regular,Consolas,monospace;color:var(--muted);background:var(--head);border:1px solid var(--line);border-radius:3px;padding:1px 3px;margin-left:4px;white-space:nowrap;vertical-align:1px}
.note{background:var(--note);border-left:3px solid var(--accent);padding:6px 10px;margin:6px 0}
.subject{font-weight:600;font-size:12px;color:var(--muted)}
.empty{color:var(--muted)}
.girocode{display:flex;flex-wrap:wrap;align-items:center;gap:8px 18px;margin:10px 0}
.girocode .notice{max-width:420px;margin:0}
.qr{background:#fff;padding:16px;border:1px solid var(--line);border-radius:6px;line-height:0;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.qr table{border-collapse:collapse;width:auto}
.qr td{width:4px;height:4px;padding:0;border:0;background:#fff}
.qr td.k{background:#000}
.error{padding-top:30px}
.error h1{color:var(--err)}
@media screen and (max-width:760px){.head{grid-template-columns:minmax(0,1fr);grid-template-areas:"ident" "pay" "parties";grid-template-rows:none;row-gap:14px}.parties{margin:0}}
@media screen and (max-width:600px){header.top{padding:16px 12px 14px}nav.jump{padding:0 12px;gap:0 20px}.meta{display:none}section,.sum{scroll-margin-top:48px}dl.keyfacts{gap:6px 28px}dl.keyfacts>div.order{display:none}details.pay,div.pay,a.pay{padding:14px 16px 12px}details.pay>summary mark.amount,div.pay mark.amount{font-size:26px}section{padding-top:20px}.parties{grid-template-columns:minmax(0,1fr);gap:8px}.parties .card{padding:10px 14px}main{padding:0 12px 30px}dl.fields{grid-template-columns:1fr}dl.fields dd{margin-bottom:6px}.cards,.blocks{grid-template-columns:1fr}}
@media screen and (max-width:700px){
table.lines th:nth-child(3),table.lines td:nth-child(3),table.lines th:nth-child(4),table.lines td:nth-child(4),table.lines th:nth-child(5),table.lines td:nth-child(5){display:none}
table.lines th,table.lines td{padding:9px 6px}
table.lines td:first-child{color:var(--muted)}
.wide{display:none}
details.narrow{display:block}
details.narrow .item{font-weight:400}
details.narrow:not([open])~*{display:none}
details.narrow>summary{list-style:none;cursor:pointer;display:flex;gap:6px;align-items:baseline;border-radius:4px}
details.narrow>summary::-webkit-details-marker{display:none}
details.narrow>summary::before{content:"+";color:var(--accent);font-weight:700;flex:none}
details.narrow[open]>summary::before{content:"\2212"}
details.narrow>summary:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
.mini{display:block;font-weight:400;font-size:12px;color:var(--muted);margin:3px 0 0 14px}
details.narrow~*{margin-left:14px}
tr.depth1 td:nth-child(2){padding-left:16px}tr.depth2 td:nth-child(2){padding-left:26px}tr.depth3 td:nth-child(2),tr.depth4 td:nth-child(2),tr.depth5 td:nth-child(2){padding-left:36px}
dl.details{grid-template-columns:minmax(90px,max-content) 1fr}
}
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
table.lines tbody tr:hover td,table.totals tr:hover th,table.totals tr:hover td{background:none}
}
/* Print layout for A4: title and amount due on one line, parties side by side without cards, totals under the lines, payment and GiroCode kept together, page numbers in the footer. The calculation in the head is left out: the totals carry the same amounts. */
@page {
  size: A4;
  margin: 15mm 15mm 17mm;
  @bottom-left { content: "Billuminate"; font: 8pt system-ui,-apple-system,"Segoe UI",Roboto,sans-serif; color: #485e70; }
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
    display:grid; grid-template-columns:minmax(0,1fr) 108pt; column-gap:14pt; align-items:start;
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
  details.fold:has(>dl.fields) { break-inside: avoid; }
  .scroll td { overflow-wrap: anywhere; }
  /* Column heads break between words only; the number column keeps "Pos." whole. */
  thead th { overflow-wrap: normal; }
  table.lines th:first-child { white-space: nowrap; }
}
CSS;
}
