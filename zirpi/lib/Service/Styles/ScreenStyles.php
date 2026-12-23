<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Zirpi\Service\Styles;

/**
 * The invoice page as it is on a wide screen: colours of the four themes, head
 * with the amount due, section tabs, tables, payment. The other two build on it.
 */
final class ScreenStyles {
    public const CSS = <<<'CSS'
:root{color-scheme:light}
html.light{--bg:#fff;--fg:#142b3c;--muted:#56636f;--line:#e2dbcf;--head:#f6f2ea;--accent:#00699b;--note:#f9f6f0;--err:#8a2f2f;--mark:#98d9fc;--mark-hi:#72c9fc;--credit:#abe7d3;--credit-hi:#88dfc5;--credit-ink:#087058;--warn:#a34011;--tint:#f7f2e8;--tint-line:#e4d9c4}
html.dark{color-scheme:dark;--bg:#171717;--fg:#ececec;--muted:#b2b8be;--line:#3d3833;--head:#24211d;--accent:#83d1ff;--note:#1f1c19;--err:#f0a3a3;--mark:#12517a;--mark-hi:#126290;--credit:#175844;--credit-hi:#126a50;--credit-ink:#87dfc6;--warn:#ffb689;--tint:#2a2620;--tint-line:#4a4237}
html.light-contrast{--bg:#fff;--fg:#000;--muted:#1f3647;--line:#6b5e4c;--head:#efe8db;--accent:#004a70;--note:#f5f0e6;--err:#6b0000;--mark:#7fcaf5;--mark-hi:#5cbcf0;--credit:#8ad8bb;--credit-hi:#66cca6;--credit-ink:#005040;--warn:#7a1f00;--tint:#f4eddf;--tint-line:#7a6440}
html.dark-contrast{color-scheme:dark;--bg:#000;--fg:#fff;--muted:#e6e6e6;--line:#a39a8c;--head:#1a1814;--accent:#a3dcff;--note:#12100d;--err:#ffc7c7;--mark:#155a87;--mark-hi:#1a6da2;--credit:#166650;--credit-hi:#1b7a60;--credit-ink:#a6f0d8;--warn:#ffc7a8;--tint:#1a1610;--tint-line:#b9a37c}
html{--card:#14324a;--card-ink:#9bdcff;--card-mark:#2478ae;--card-mark-hi:#2f8cc8;--card-warn:#ffc29c;--card-credit:#0e4034;--card-credit-ink:#9fe8d2;--card-credit-mark:#1b7a60;--card-credit-mark-hi:#23917a}
html.dark{--card:#173650;--card-credit:#104a3c}
html.light-contrast,html.dark-contrast{--card:#0a2438;--card-ink:#c4e8ff;--card-mark:#1c6696;--card-mark-hi:#2478ae;--card-warn:#ffd3b8;--card-credit:#07342a;--card-credit-ink:#b8f2e0;--card-credit-mark:#166650;--card-credit-mark-hi:#1b7a60}
*{box-sizing:border-box}
body{--measure:1184px;--bar:48px;--pad:clamp(20px,3vw,40px);margin:0;background:var(--bg);color:var(--fg);font:15px/1.45 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;overflow-wrap:anywhere}
.invoice,body:has(>header.top){--ink:var(--accent);--swash:var(--mark)}
.invoice:has(>header .credit),body:has(>header .credit){--ink:var(--credit-ink);--swash:var(--credit)}
.invoice+.invoice{border-top:6px solid var(--line)}
header.top,nav.jump,main{margin-inline:auto;max-width:var(--measure);padding-inline:var(--pad)}
header.top{background:var(--bg);padding-block:clamp(24px,3vw,40px) 15px}
header.top>*{max-width:1152px}
.head{display:grid;grid-template-columns:minmax(0,1fr) minmax(318px,33%);grid-template-areas:"ident pay" "parties pay";grid-template-rows:auto 1fr;gap:0 clamp(24px,4vw,58px);align-items:start}
.head:not(:has(>.pay)){grid-template-columns:minmax(0,1fr);grid-template-areas:"ident" "parties"}
.ident{grid-area:ident;min-width:0}
.head>.pay{grid-area:pay}
.head>.parties{grid-area:parties}
h1{font-size:clamp(27px,2.4vw,36px);font-weight:650;letter-spacing:-.036em;line-height:1.18;margin:9px 0 17px}
h2{font-size:21px;font-weight:650;letter-spacing:-.025em;margin:0 0 10px;padding:4px 0}
h2 .count{color:var(--muted);font-size:14px;font-weight:400;letter-spacing:0;margin-left:8px;font-variant-numeric:tabular-nums}
h3{font-size:12px;font-weight:650;text-transform:uppercase;letter-spacing:.05em;margin:24px 0 8px;color:var(--muted)}
main{padding-block:0 48px}
section{padding-top:23px;scroll-margin-top:calc(var(--bar) + 6px)}
/* The tab bar stays at the top (--bar is its height): what a jump or the keyboard brings into view stops below it. */
main :is(summary,a,.scroll){scroll-margin-top:max(calc(var(--bar) + 8px),4em)}
dl.keyfacts{display:flex;flex-wrap:wrap;gap:7px clamp(18px,3vw,43px);margin:0;line-height:1.35}
dl.keyfacts dt{color:var(--muted);font-size:13px}
dl.keyfacts dd{margin:3px 0 0;font-weight:600;font-size:15px}
details.pay,div.pay,a.pay{display:block;background:var(--tint);border:1px solid var(--tint-line);border-radius:14px;padding:20px 22px 18px;min-width:0;max-width:100%;color:var(--fg);text-decoration:none}
details.pay>summary{list-style:none;cursor:pointer;display:block;position:relative;border-radius:8px}
details.pay>summary::-webkit-details-marker{display:none}
details.pay>summary::before{content:"";position:absolute;right:0;top:0;width:32px;height:32px;border-radius:50%;background:var(--bg)}
details.pay>summary::after{content:"";position:absolute;right:12px;top:10px;width:7px;height:7px;border-right:2px solid var(--ink);border-bottom:2px solid var(--ink);transform:rotate(45deg);transition:transform .15s ease-out,top .15s ease-out}
details.pay[open]>summary::after{top:13px;transform:rotate(-135deg)}
details.pay>summary:focus-visible,a.pay:focus-visible{outline:2px solid var(--ink);outline-offset:4px}
.pay-label{display:block;font-size:14px;font-weight:600;color:var(--ink);padding-right:34px}
mark.amount{--stroke:var(--mark);position:relative;isolation:isolate;color:var(--fg);background:none;padding:0 2px;font-variant-numeric:tabular-nums;white-space:nowrap}
/* The stroke of a highlighter. It grows upwards only: its left, right and lower edge lie on the same lines in both states. */
mark.amount::before{content:"";position:absolute;inset:15% -7px 0 -5px;z-index:-1;background:var(--stroke);clip-path:polygon(.9% 60.3%,98.7% 47%,97.5% 88.3%,0 100%);transition:clip-path .15s ease-out;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.pay mark.amount{white-space:normal;overflow-wrap:anywhere}
details.pay>summary mark.amount,div.pay mark.amount{display:inline-block;font-size:clamp(29px,2.6vw,36px);font-weight:700;letter-spacing:-.035em;line-height:1.24;margin:3px 0 5px}
details.pay>summary:hover mark.amount,details.pay>summary:focus-visible mark.amount,details.pay[open]>summary mark.amount,.sum:target mark.amount{--stroke:var(--mark-hi)}
details.pay>summary:hover mark.amount::before,details.pay>summary:focus-visible mark.amount::before,details.pay:has(.calc.final:hover)>summary mark.amount::before,.sum:target mark.amount::before{clip-path:polygon(2% 13.3%,100% 0,97.5% 88.3%,0 100%)}
.credit mark.amount{--stroke:var(--credit)}
details.pay.credit>summary:hover mark.amount,details.pay.credit[open]>summary mark.amount{--stroke:var(--credit-hi)}
/* The amount card is ink on every theme: the same dark block in light and
   dark. Inside it the page's variables are set anew, so that every part
   (hints, figures, field ids) reads on the dark ground. On paper the card
   stays plain, hence screen only. */
@media screen{
.pay{--tint:var(--card);--fg:#fff;--ink:var(--card-ink);--accent:var(--card-ink);--mark:var(--card-mark);--mark-hi:var(--card-mark-hi);--warn:var(--card-warn);--bg:color-mix(in srgb,#fff 12%,var(--tint));--tint-line:color-mix(in srgb,#fff 24%,var(--tint));--muted:color-mix(in srgb,#fff 80%,var(--tint));--line:var(--tint-line);--head:var(--bg);--note:var(--bg)}
.pay.credit{--tint:var(--card-credit);--ink:var(--card-credit-ink);--accent:var(--card-credit-ink);--credit:var(--card-credit-mark);--credit-hi:var(--card-credit-mark-hi)}
html.light-contrast .pay,html.dark-contrast .pay{--tint-line:color-mix(in srgb,#fff 62%,var(--tint))}
a.pay:focus-visible{outline-offset:-5px}
}
@media (prefers-reduced-motion:reduce){mark.amount::before,details.pay>summary::after{transition:none}}
.pay-toggle{display:block;font-size:14px;font-weight:600;color:var(--ink)}
.pay-hide,details.pay[open] .pay-show{display:none}
details.pay[open] .pay-hide{display:inline}
.pay-hints{display:block;border-top:1px solid var(--tint-line);margin-top:14px;padding-top:11px}
.pay-hint{display:block;font-size:13px;color:var(--fg)}
.pay-hint+.pay-hint{margin-top:2px}
.pay-hint.soon{color:var(--fg);font-weight:600;font-size:14px}
.pay-hint.overdue{color:var(--warn);font-weight:650;font-size:14px}
.pay-none{display:block;font-size:20px;font-weight:700;line-height:1.3;margin-top:4px}
.calcs{border-top:1px dashed var(--tint-line);margin:14px 0 0;padding-top:8px}
.calc{display:flex;justify-content:space-between;align-items:baseline;gap:9px;font-size:14px;margin:0 -6px;padding:4px 6px;border-radius:4px}
.calc:hover{background:var(--bg)}
.calc .num{white-space:normal}
.calc.final{border-top:1px solid var(--tint-line);margin-top:6px;padding-top:11px;font-size:16px;font-weight:700}
.calc.final .amount{text-align:right}
.calc-note{border-top:1px solid var(--tint-line);margin:6px 0 0;padding-top:9px;font-size:14px;font-weight:600}
.notice{color:var(--muted);font-size:12px;margin:0 0 8px}
details.source{font-size:13px;color:var(--muted)}
details.source>summary{list-style:none;cursor:pointer;display:flex;flex-wrap:wrap;align-items:center;gap:6px 10px;min-height:24px;width:max-content;max-width:100%;border-radius:4px}
details.source>summary::-webkit-details-marker{display:none}
details.source>summary::before{content:"";flex:none;width:13px;height:16px;border:1.5px solid currentColor;border-radius:3px;color:var(--ink);background:linear-gradient(var(--accent),var(--accent)) 2px 5px/6px 1.5px no-repeat,linear-gradient(var(--accent),var(--accent)) 2px 9px/4px 1.5px no-repeat}
details.source>summary:focus-visible{outline:2px solid var(--ink);outline-offset:2px}
.format{font-size:13px;font-weight:650;color:var(--ink);white-space:nowrap}
.format+.srcnote{border-left:1px solid var(--line);padding-left:10px}
.srcnote::after{content:"\203A";display:inline-block;margin-left:6px;transition:transform .15s ease-out}
details.source[open] .srcnote::after{transform:rotate(90deg)}
details.source .notice{margin:6px 0 0;max-width:70ch;font-size:13px}
nav.jump{position:sticky;top:0;z-index:2;background:var(--bg);border-bottom:1px solid var(--line);box-shadow:0 2px 0 -1px var(--bg);display:flex;align-items:center;gap:24px;min-height:48px;font-size:14px}
nav.jump a{display:flex;align-items:center;flex:none;min-height:45px;white-space:nowrap;color:var(--muted);text-decoration:none;padding:12px 0;border-bottom:2px solid transparent;margin-bottom:-1px}
nav.jump a:hover{color:var(--fg);border-bottom-color:var(--line)}
nav.jump a:focus-visible{outline:2px solid var(--ink);outline-offset:-2px;color:var(--fg)}
nav.jump .count{margin-left:6px;color:var(--muted);font-weight:400;font-variant-numeric:tabular-nums}
.meta{margin-left:auto;font-size:12px;letter-spacing:.01em;color:var(--muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:40%}
/* The tab of the section under the bar is marked while the page scrolls, without a script: each section is a timeline that runs while it crosses a line just below the bar.
   Before the first section the first tab has the mark. At the end of the page, where a short last section cannot reach that line, the tab that was clicked has it unless its section is already past, else the last one.
   A browser without scroll timelines marks none rather than a wrong one. */
/* Each has names of its own: Chrome 159 keeps the timeline of an animation that moves to another place in the list. */
@keyframes here{from,to{color:var(--accent);font-weight:600;border-bottom-color:var(--accent)}}
@keyframes chosen{from,to{color:var(--accent);font-weight:600;border-bottom-color:var(--accent)}}
@keyframes away{from,to{color:var(--muted);font-weight:400;border-bottom-color:transparent}}
@keyframes past{from,to{color:var(--muted);font-weight:400;border-bottom-color:transparent}}
@supports (timeline-scope:--lines){
body:has(>nav.jump),.invoice{timeline-scope:--lines,--overview,--supplements,--attachments}
main>section{view-timeline-inset:calc(var(--bar) + 8px) calc(100% - var(--bar) - 9px)}
section[id^="lines"]{view-timeline-name:--lines}
section[id^="overview"]{view-timeline-name:--overview}
section[id^="supplements"]{view-timeline-name:--supplements}
section[id^="attachments"]{view-timeline-name:--attachments}
nav.jump a{--tab:--lines;--end:away;--past:none;animation:here linear,var(--end) linear forwards,var(--past) linear forwards;animation-timeline:var(--tab),scroll(root),var(--tab);animation-range:normal,calc(100% - 2px) 100%,calc(100% - 1px) 100%}
nav.jump a:first-child{animation-fill-mode:backwards,forwards,forwards}
/* A file of several invoices: the last tab keeps its mark until its bar has left the screen, also after a click on it. */
nav.jump a:last-of-type{--past:none!important;animation-fill-mode:forwards}
nav.jump a:only-of-type{animation-fill-mode:both,forwards,forwards}
nav.jump a[href^="#overview"]{--tab:--overview}
nav.jump a[href^="#supplements"]{--tab:--supplements}
nav.jump a[href^="#attachments"]{--tab:--attachments}
nav.jump:not(:has(+main section:is([id^="overview"],[id^="supplements"]):target)) a:last-of-type{--end:chosen}
nav.jump:has(+main section[id^="overview"]:target) a:not(:first-child),nav.jump:has(+main section[id^="supplements"]:target) a[href^="#attachments"]{--end:none}
nav.jump:has(+main section[id^="overview"]:target) a[href^="#overview"],nav.jump:has(+main section[id^="supplements"]:target) a[href^="#supplements"]{--end:chosen;--past:past}
}
.copy{-webkit-user-select:all;user-select:all}
.sum{scroll-margin-top:calc(var(--bar) + 8px)}
.sum mark.amount{--stroke:var(--swash)}
.back{font-size:12px;margin:0 0 8px}
.back a{color:var(--accent)}
.back a::before{content:"\2191  "}
section[id^="overview"] .sum .back{margin:10px 0}
.cards,.blocks{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(280px,100%),1fr));gap:16px}.blocks{grid-template-columns:repeat(auto-fit,minmax(min(400px,100%),1fr))}
.card,.block{border:1px solid var(--line);border-radius:10px;padding:6px 16px 12px}
.card h3,.block h3{margin-top:12px}
.name{font-weight:600;margin:0 0 4px}
.parties{grid-template-columns:repeat(auto-fit,minmax(min(220px,100%),1fr));gap:0;margin:21px 0 0;align-items:start;border-block:1px solid var(--line);padding-block:11px}
.parties .card{position:relative;min-width:0;border:none;border-radius:0;padding:0 16px 0 0}
.parties .card+.card{border-left:1px solid var(--line);padding:0 0 0 18px}
details.party>summary,details.more>summary,details.fold>summary{list-style:none;cursor:pointer}
details.party>summary::-webkit-details-marker,details.more>summary::-webkit-details-marker,details.fold>summary::-webkit-details-marker{display:none}
details.party>summary{position:relative;padding:2px 30px 2px 0;min-height:44px;border-radius:6px}
details.party>summary::after{content:"+";position:absolute;right:0;top:50%;transform:translateY(-50%);width:24px;font-size:20px;line-height:1;text-align:center;color:var(--ink)}
details.party[open]>summary::after{content:"\2212"}
details.party>summary h3{margin:0 0 2px;font-size:13px;font-weight:400;letter-spacing:0;text-transform:none;color:var(--muted)}
details.party>summary .name{display:block;margin:0;font-size:15px}
details.party[open]>summary{margin-bottom:10px;color:var(--ink)}
details.party[open] .fields{grid-template-columns:minmax(0,1fr);gap:1px}
details.party[open] .fields dd{margin-bottom:5px}
details.party>summary:focus-visible,details.more>summary:focus-visible,details.fold>summary:focus-visible{outline:2px solid var(--ink);outline-offset:2px}
details.more{margin:2px 0 0}
details.more>summary{display:flex;gap:4px;align-items:baseline;font-size:13px;color:var(--ink)}
details.more>summary::before{content:"+";color:var(--accent);font-weight:700;flex:none}
details.more[open]>summary::before{content:"\2212"}
details.more:not([open])>summary .desc{display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
details.more[open]>summary .desc{color:var(--ink)}
details.more[open] dl.details{padding-left:10px;border-left:2px solid var(--swash)}
.desc{display:block;font-size:13px;line-height:1.4;margin-top:1px;color:var(--muted)}
details.fold{border-top:1px solid var(--line)}
details.fold>summary{display:flex;align-items:center;justify-content:space-between;gap:12px;min-height:46px;border-radius:4px}
details.fold>summary h3{margin:12px 0;font-size:16px;font-weight:600;letter-spacing:0;text-transform:none;color:var(--fg)}
details.fold>summary::after{content:"+";padding:4px;font-size:20px;line-height:1;text-align:center;color:var(--ink)}
details.fold[open]>summary::after{content:"\2212"}
details.fold[open]>summary{color:var(--ink)}
details.fold[open]{padding-bottom:14px}
section>details.fold:last-child,section>.sum:last-child{border-bottom:1px solid var(--line)}
.narrow,.lbl,.transfer{display:none}
/* Drawn, not written: a copied IBAN or amount has no gaps and no thousands marks. */
.four{display:inline-block}
.four:not(:last-child){margin-right:.4em}
.thousands::before{content:"."}
:lang(en) .thousands::before{content:","}
:lang(fr) .thousands::before{content:"\202F"}
:lang(pl) .thousands::before{content:"\A0"}
.nw{white-space:nowrap}
table.lines{font-size:14px}
table.lines td{padding-block:11px}
table.lines .item{font-size:15px;font-weight:600}
table.lines thead th:first-child{overflow-wrap:normal;min-width:4.7ch}
table.lines thead th .bt{display:block;width:max-content;max-width:110px;white-space:normal;margin:4px 0 0}
table.lines thead th.num .bt{margin-left:auto}
table.lines td:first-child{white-space:nowrap;color:var(--muted);font-variant-numeric:tabular-nums}
table.lines td:last-child{font-size:15px;font-weight:600}
table.lines tbody tr:hover td,table.totals tr:hover th,table.totals tr:hover td,.vat-breakdown tbody tr:hover td{background:var(--head)}
/* Following the item across a wide table also marks its amount; focus and the open state give the same cue without a pointer. */
table.lines tbody tr:is(:focus-within,:has(details[open])) td{background:var(--head)}
table.lines tbody tr:is(:focus-within,:has(details[open])) td:first-child{box-shadow:inset 3px 0 var(--ink);color:var(--ink)}
table.lines tbody tr:is(:focus-within,:has(details[open])) td:last-child{text-decoration:underline var(--swash) 4px;text-underline-offset:3px;text-decoration-skip-ink:none}
.address{margin:0 0 8px}
p{margin:0 0 6px}
dl.fields{display:grid;grid-template-columns:minmax(140px,max-content) 1fr;gap:2px 14px;margin:6px 0}
dl.fields dt{color:var(--muted)}
dl.fields dd{margin:0;overflow-wrap:anywhere}
dl.pairs>div{display:contents}
/* The label column of a line's details takes at most half the width and wraps beyond: long labels with field numbers must not widen the table. */
dl.details{display:grid;grid-template-columns:fit-content(50%) minmax(0,1fr);gap:0 10px;margin:4px 0 0;font-size:13px}
dl.details dt{color:var(--muted)}
dl.details dd{margin:0;overflow-wrap:anywhere}
.scroll{overflow-x:auto;margin:6px 0 0}
table{border-collapse:collapse;width:100%}
th,td{text-align:left;vertical-align:top;padding:9px 12px;border-bottom:1px solid var(--line)}
thead th{background:var(--head);font-weight:600;font-size:13px;color:var(--muted)}
.num{text-align:right;white-space:nowrap}
.num,table.totals td,dl.keyfacts dd,.mono{font-variant-numeric:tabular-nums}
td.num,th.num{text-align:right}
table.totals{width:100%;min-width:0;margin:6px 0 10px}
table.totals :is(th,td){padding:6px 12px 6px 0;font-size:14px}
table.totals th{font-weight:normal;color:var(--muted)}
table.totals tr.due :is(th,td){border-top:2px solid var(--fg);border-bottom:none;padding-top:11px;font-size:17px;font-weight:650;color:var(--fg)}
tr.depth1 td:nth-child(2){padding-left:28px}
tr.depth2 td:nth-child(2){padding-left:48px}
tr.depth3 td:nth-child(2){padding-left:68px}
tr.depth4 td:nth-child(2),tr.depth5 td:nth-child(2){padding-left:88px}
tr.depth1,tr.depth2,tr.depth3,tr.depth4,tr.depth5{font-size:13px}
.item{font-weight:500}
.ml{white-space:pre-wrap}
.mono{font-family:ui-monospace,SFMono-Regular,Consolas,monospace}
.code{font-family:ui-monospace,SFMono-Regular,Consolas,monospace;color:var(--muted)}
.bt{font:500 11px/1 ui-monospace,SFMono-Regular,Consolas,monospace;color:var(--muted);background:var(--head);border:1px solid var(--line);border-radius:3px;padding:1px 3px;margin-left:4px;white-space:normal;overflow-wrap:anywhere;vertical-align:1px}
.note{background:var(--note);border-left:3px solid var(--accent);padding:6px 10px;margin:6px 0}
.subject{font-weight:600;font-size:12px;color:var(--muted)}
.empty{color:var(--muted)}
.girocode{display:flex;flex-wrap:wrap;align-items:center;gap:8px 18px;margin:10px 0}
.girocode .notice{max-width:420px;margin:0;font-size:13px}
.qr{background:#fff;padding:16px;border:1px solid var(--line);border-radius:6px;line-height:0;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.qr table{border-collapse:collapse;width:auto}
.qr td{width:4px;height:4px;padding:0;border:0;background:#fff}
.qr td.k{background:#000}
@media screen and (max-width:360px){.qr.large{padding:12px}.qr.large td{width:3px;height:3px}}
.error{padding-top:30px}
.error h1{color:var(--err)}
@media screen and (hover:hover){
table.lines tbody tr:hover td:first-child{box-shadow:inset 3px 0 var(--ink);color:var(--ink)}
table.lines tbody tr:hover td:last-child{text-decoration:underline var(--swash) 4px;text-underline-offset:3px;text-decoration-skip-ink:none}
details.party>summary:hover .name,details.fold>summary:hover h3{color:var(--ink)}
}
/* Payment is a card like the one with the amount: the label above its value as in the head, the GiroCode at the right in its fixed size. In the dark it takes the blue of that card, the paper tone looks muddy there. */
html.dark .payment{--tint:#1a2730;--tint-line:#2f4351}
@media screen and (min-width:701px){
.payment{display:grid;grid-template-columns:minmax(0,1fr) max-content;gap:16px 34px;margin:4px 0 6px;padding:22px 24px;background:var(--tint);border:1px solid var(--tint-line);border-radius:14px}
.pay-data{min-width:0}
.pay-data:last-child,.payment>.notice{grid-column:1 / -1}
.payment dl.pairs{grid-template-columns:minmax(0,1.25fr) minmax(0,1fr);gap:15px 28px;margin:0}
.payment dl.pairs+dl.pairs{margin-top:17px;padding-top:15px;border-top:1px solid var(--tint-line)}
.payment dl.pairs>div{display:block;min-width:0}
.payment dl.pairs>div:only-child{grid-column:1 / -1}
.payment dl.pairs dt{font-size:13px}
.payment dl.pairs dd{margin-top:2px;font-weight:600}
.payment dl.pairs .mono{font-family:inherit;letter-spacing:.015em}
.payment dl.pairs .code{font-weight:400}
.payment .girocode{display:contents}
.payment .qr{grid-column:2;grid-row:1 / span 2;align-self:start}
.payment .qr td{min-width:4px}
.payment .girocode .notice{align-self:end;max-width:none;font-size:13px;color:var(--muted)}
}
/* With large text the code goes below the data, and the values below each other. */
@media screen and (min-width:701px){@container page (max-width:46em){.payment{grid-template-columns:minmax(0,1fr)}.payment .qr{grid-column:1;grid-row:auto;justify-self:start}.payment dl.pairs{grid-template-columns:minmax(0,1fr)}}}
/* With large text six columns need more room than there is: the table then scrolls in its box instead of breaking every word. At the usual size it is wider than this anyway. */
@media screen and (min-width:701px){
table.lines{min-width:46em}
}
@media screen and (min-width:1020px){
section[id^="overview"]:has(>.sum){display:grid;grid-template-columns:minmax(0,1fr) minmax(0,40%);column-gap:44px;align-items:start}
section[id^="overview"]>*{grid-column:1 / -1;min-width:0}
section[id^="overview"]>.sum{grid-column:2;grid-row:2}
section[id^="overview"]>.sum+details.vat-breakdown{grid-column:1;grid-row:2}
section[id^="overview"]>.sum+details.vat-breakdown table{font-size:14px}
section[id^="overview"]>.sum+details.vat-breakdown table :is(th,td){padding-inline:6px;white-space:normal}
}
CSS;
}
