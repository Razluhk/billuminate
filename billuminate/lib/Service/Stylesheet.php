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
body{margin:0;background:var(--bg);color:var(--fg);font:14px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;overflow-wrap:break-word}
.invoice+.invoice{border-top:6px solid var(--line)}
header.top{position:sticky;top:0;z-index:2;background:var(--bg);border-bottom:1px solid var(--line);padding:18px 24px 0}
header.top>*{max-width:1152px}
.head{display:flex;flex-wrap:wrap;align-items:flex-start;justify-content:space-between;gap:10px 32px}
.ident{flex:1 1 320px;min-width:0}
.titleline{display:flex;flex-wrap:wrap;align-items:baseline;gap:4px 12px;margin:0 0 8px}
h1{font-size:22px;font-weight:650;letter-spacing:-.01em;line-height:1.25;margin:0}
.format{font-size:12px;color:var(--muted);border:1px solid var(--line);border-radius:999px;padding:1px 9px;white-space:nowrap}
h2{font-size:18px;font-weight:650;margin:0 0 14px;padding:8px 0 6px;border-bottom:1px solid var(--line)}
h3{font-size:12px;font-weight:650;text-transform:uppercase;letter-spacing:.05em;margin:24px 0 8px;color:var(--muted)}
main{padding:0 24px 48px;max-width:1200px}
section{padding-top:28px;scroll-margin-top:200px}
dl.keyfacts{display:flex;flex-wrap:wrap;gap:6px 32px;margin:0 0 12px;line-height:1.3}
dl.keyfacts dt{color:var(--muted);font-size:12px}
dl.keyfacts dd{margin:0;font-weight:600}
a.pay{display:flex;flex-direction:column;align-items:flex-end;gap:3px;color:var(--fg);text-decoration:none;text-align:right;padding:0 0 12px}
.pay-label{font-size:12px;color:var(--muted)}
mark.amount{--stroke:var(--mark);position:relative;isolation:isolate;color:var(--fg);background:none;padding:0 2px;font-variant-numeric:tabular-nums;white-space:nowrap}
mark.amount::before{content:"";position:absolute;inset:55% -5px 0 -5px;z-index:-1;background:var(--stroke);clip-path:polygon(2% 25%,100% 0,97.5% 78%,0 100%);transition:top .15s ease-out;-webkit-print-color-adjust:exact;print-color-adjust:exact}
a.pay{padding-right:24px}
a.pay mark.amount{font-size:24px;font-weight:700;letter-spacing:-.02em;line-height:1.2}
a.pay mark.amount::after{content:"\2193";position:absolute;left:100%;bottom:.12em;margin-left:9px;color:var(--accent);font-size:18px;font-weight:600;line-height:1}
a.pay:hover mark.amount,a.pay:focus-visible mark.amount,.sum:target mark.amount{--stroke:var(--mark-hi)}
a.pay:hover mark.amount::before,a.pay:focus-visible mark.amount::before,.sum:target mark.amount::before{top:15%}
a.pay:focus-visible{outline:2px solid var(--accent);outline-offset:4px;border-radius:6px}
a.pay.credit mark.amount{--stroke:var(--credit)}
a.pay.credit:hover mark.amount,a.pay.credit:focus-visible mark.amount{--stroke:var(--credit-hi)}
@media (prefers-reduced-motion:reduce){mark.amount::before{transition:none}}
.pay-none{font-size:18px;font-weight:700;line-height:1.3}
details.pay{padding:0 0 12px;max-width:100%}
details.pay summary{list-style:none;cursor:pointer;display:flex;flex-direction:column;align-items:flex-end;gap:3px;text-align:right;padding-right:24px;border-radius:6px}
details.pay summary::-webkit-details-marker{display:none}
details.pay summary mark.amount{font-size:24px;font-weight:700;letter-spacing:-.02em;line-height:1.2}
details.pay summary mark.amount::after{content:"\2193";position:absolute;left:100%;bottom:.12em;margin-left:9px;color:var(--accent);font-size:18px;font-weight:600;line-height:1}
details.pay[open] summary mark.amount::after{content:"\2191"}
details.pay summary:hover mark.amount,details.pay summary:focus-visible mark.amount,details.pay[open] summary mark.amount{--stroke:var(--mark-hi)}
details.pay summary:hover mark.amount::before,details.pay summary:focus-visible mark.amount::before{top:15%}
details.pay summary:focus-visible{outline:2px solid var(--accent);outline-offset:4px}
details.pay.credit mark.amount{--stroke:var(--credit)}
details.pay.credit summary:hover mark.amount,details.pay.credit[open] summary mark.amount{--stroke:var(--credit-hi)}
.pay-toggle{font-size:12px;color:var(--accent);padding:2px 0}
.pay-hide,details.pay[open] .pay-show{display:none}
details.pay[open] .pay-hide{display:inline}
.calcs{border-top:1px dashed var(--line);margin:10px 24px 0 0;padding-top:8px;min-width:min(300px,100%)}
.calc{display:flex;justify-content:space-between;gap:24px;font-size:13px;margin:4px 0}
.calc .num{white-space:nowrap}
.calc.final{border-top:1px solid var(--line);padding-top:8px;font-size:15px;font-weight:700}
.pay-hint{font-size:12px;color:var(--muted)}
.pay-hint.soon{color:var(--fg);font-weight:600}
.pay-hint.overdue{color:var(--warn);font-weight:600}
.notice{color:var(--muted);font-size:12px;margin:0 0 8px}
details.source{font-size:12px;color:var(--muted);margin:0 0 6px}
details.source summary{cursor:pointer;width:max-content;max-width:100%;padding:3px 0}
details.source summary:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
details.source .notice{margin:2px 0 6px}
nav.jump{display:flex;flex-wrap:wrap;gap:0 24px}
nav.jump a{color:var(--muted);text-decoration:none;padding:8px 0;border-bottom:2px solid transparent;margin-bottom:-1px}
nav.jump a:hover{color:var(--fg);border-bottom-color:var(--line)}
nav.jump a:focus-visible{outline:2px solid var(--accent);outline-offset:2px;color:var(--fg)}
header.top:not(:has(+main section:target)) nav.jump a:first-child,header.top:has(+main section[id^="overview"]:target) nav.jump a[href^="#overview"],header.top:has(+main section[id^="lines"]:target) nav.jump a[href^="#lines"],header.top:has(+main section[id^="supplements"]:target) nav.jump a[href^="#supplements"],header.top:has(+main section[id^="attachments"]:target) nav.jump a[href^="#attachments"]{color:var(--fg);border-bottom-color:var(--accent)}
.copy{-webkit-user-select:all;user-select:all}
.sum{scroll-margin-top:200px}
.back{font-size:12px;margin:0 0 8px}
.back a{color:var(--accent)}
.back a::before{content:"\2191  "}
.cards,.blocks{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(280px,100%),1fr));gap:16px}.blocks{grid-template-columns:repeat(auto-fit,minmax(min(400px,100%),1fr))}
.card,.block{border:1px solid var(--line);border-radius:10px;padding:6px 16px 12px}
.card h3,.block h3{margin-top:12px}
.name{font-weight:600;margin:0 0 4px}
.parties{margin:16px 0 4px;align-items:start}
details.party>summary,details.more>summary{list-style:none;cursor:pointer}
details.party>summary::-webkit-details-marker,details.more>summary::-webkit-details-marker{display:none}
details.party>summary{position:relative;padding:0 30px 0 0;border-radius:6px}
details.party>summary::after{content:"+";position:absolute;right:0;top:50%;transform:translateY(-50%);font-size:22px;line-height:1;color:var(--accent)}
details.party[open]>summary::after{content:"\2212"}
details.party>summary h3{margin:6px 0 2px;font-size:12px;color:var(--muted)}
details.party>summary .name{display:block;margin:0}
details.party>summary .place{display:block;color:var(--muted);font-size:13px}
details.party[open]>summary{margin-bottom:8px}
details.party>summary:focus-visible,details.more>summary:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
details.more{margin:2px 0 0}
details.more>summary{display:flex;gap:4px;align-items:baseline;font-size:12px;color:var(--muted)}
details.more>summary::before{content:"+";color:var(--accent);font-weight:700;flex:none}
details.more[open]>summary::before{content:"\2212"}
details.more:not([open])>summary .desc{display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.desc{display:block;font-size:12px;color:var(--muted)}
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
thead th{background:var(--head);font-weight:600}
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
.item{font-weight:600}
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
@media (max-width:600px){header.top{padding:12px 12px 0;position:static}section,.sum{scroll-margin-top:0}a.pay{align-items:flex-start;text-align:left}a.pay mark.amount{font-size:22px}details.pay summary{align-items:flex-start;text-align:left}details.pay summary mark.amount{font-size:22px}.calcs{margin-right:0}dl.keyfacts>div.seller{display:none}section{padding-top:20px}.parties{gap:8px;margin-top:10px}.parties .card{padding:4px 12px 8px}dl.keyfacts{gap:6px 18px}main{padding:0 12px 30px}dl.fields{grid-template-columns:1fr}dl.fields dd{margin-bottom:6px}.cards,.blocks{grid-template-columns:1fr}}
@media (max-width:700px){
table.lines thead{display:none}
table.lines,table.lines tbody,table.lines tr,table.lines td{display:block;width:100%}
table.lines tr{display:flex;flex-wrap:wrap;align-items:baseline;column-gap:8px;border:1px solid var(--line);border-radius:8px;padding:6px 10px;margin:0 0 8px}
table.lines td{width:auto;border:none;padding:1px 0;white-space:normal}
table.lines td:nth-child(1){color:var(--muted);font-size:12px}
table.lines td:nth-child(2){order:1;flex:1 1 0;min-width:0}
table.lines td:nth-child(6){order:2;font-weight:600}
table.lines tr::after{content:"";order:3;flex-basis:100%}
table.lines td:nth-child(3),table.lines td:nth-child(4),table.lines td:nth-child(5){order:4;font-size:12px;color:var(--muted)}
table.lines td:nth-child(4)::before{content:"\00d7  "}
table.lines td:nth-child(5)::before{content:"\00b7  "}
tr.depth1 td:nth-child(2),tr.depth2 td:nth-child(2),tr.depth3 td:nth-child(2),tr.depth4 td:nth-child(2),tr.depth5 td:nth-child(2){padding-left:0}
tr.depth1{margin-left:12px}tr.depth2{margin-left:24px}tr.depth3,tr.depth4,tr.depth5{margin-left:36px}
dl.details{grid-template-columns:minmax(90px,max-content) 1fr}
}
@media print{
.scroll{overflow:visible}
html.dark,html.light,html.dark-contrast,html.light-contrast{--bg:#fff;--fg:#000;--muted:#444;--line:#bbb;--head:#eee;--accent:#000;--note:#fff}
header.top{position:static}
nav.jump,.back,.pay-hint.soon,.pay-hint.overdue,a.pay mark.amount::after,details.pay summary mark.amount::after,.pay-toggle{display:none}
html.dark,html.dark-contrast{--mark:#b6d4e7;--credit:#bfe6cb}
main{max-width:none}
section{break-before:auto}
tr{break-inside:avoid}
}
CSS;
}
