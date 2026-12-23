<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Zirpi\Service\Styles;

/**
 * What changes where there is less room: tablets, phones, the page beside the
 * PDF, and large text (the rules in em).
 */
final class NarrowStyles {
    public const CSS = <<<'CSS'
@media screen and (max-width:1019px){
.head{gap:0 24px}
.head .parties{grid-template-columns:minmax(0,1fr);margin-top:13px;padding:0}
.parties .card,.parties .card+.card{padding:0;border:0}
.parties .card+.card{border-top:1px solid var(--line)}
details.party>summary{display:grid;grid-template-columns:24% minmax(0,1fr);align-items:center;gap:8px;padding:6px 24px 6px 0}
details.party>summary h3{margin:0}
table.lines td,table.lines th{padding-inline:6px}
details.pay>summary mark.amount,div.pay mark.amount{font-size:29px}
table.stack{overflow-wrap:break-word}
}
@media screen and (max-width:760px){
body{--pad:18px}
.head{grid-template-columns:minmax(0,1fr);grid-template-areas:"ident" "pay" "parties";grid-template-rows:none;row-gap:14px}
.head:not(:has(>.pay)){grid-template-areas:"ident" "parties"}
.head .parties{margin:0}
details.pay,div.pay,a.pay{padding:15px 18px}
.meta{display:none}
nav.jump{gap:20px;flex-wrap:wrap}
}
@media screen and (max-width:600px){dl.keyfacts>div.order{display:none}main{padding-bottom:30px}dl.fields{grid-template-columns:1fr}dl.fields dd{margin-bottom:6px}.cards,.blocks{grid-template-columns:1fr}}
@media screen and (max-width:700px){
body{--pad:clamp(12px,4vw,20px);--bar:44px;font-size:14px}
header.top{padding-block:17px 0}
h1{font-size:clamp(20px,5.75vw,26px);margin:7px 0 12px}
dl.keyfacts{gap:5px 25px}
dl.keyfacts dd{margin-top:1px}
nav.jump{font-size:13px;gap:0 clamp(12px,4vw,20px);min-height:44px;flex-wrap:nowrap;overflow-x:auto;scrollbar-width:thin}
nav.jump a{padding-block:10px;min-height:44px}
section{padding-top:15px}
h2{font-size:19px;margin:0 0 7px}
details.pay,div.pay,a.pay{padding:14px 16px;border-radius:12px}
details.pay>summary mark.amount,div.pay mark.amount{font-size:28px;margin:1px 0 3px}
.pay-toggle{font-size:13px}
.pay-hints{padding-top:8px;margin-top:9px}
.calc{font-size:13px}
.calc.final{font-size:15px}
details.party>summary .name{font-size:14px}
table.lines th:nth-child(3),table.lines td:nth-child(3),table.lines th:nth-child(4),table.lines td:nth-child(4),table.lines th:nth-child(5),table.lines td:nth-child(5){display:none}
table.lines th,table.lines td,table.lines td:last-child,table.lines .item{font-size:13px}
table.lines td{padding:0 5px;vertical-align:top}
table.lines td:first-child,table.lines td:last-child{padding-block:13px}
table.lines td:first-child{padding-left:7px}
table.lines th{font-size:12px;padding-block:8px}
.wide{display:none}
details.narrow{display:block}
details.narrow:not([open])~*{display:none}
details.narrow>summary{list-style:none;cursor:pointer;display:flex;gap:6px;align-items:baseline;min-height:44px;padding:12px 0;line-height:1.42;border-radius:4px}
details.narrow>summary::-webkit-details-marker{display:none}
details.narrow>summary::before{content:"+";color:var(--accent);font-weight:700;flex:none}
details.narrow[open]>summary::before{content:"\2212"}
details.narrow[open]>summary{padding-bottom:3px;min-height:36px;color:var(--ink)}
details.narrow>summary:focus-visible{outline:2px solid var(--ink);outline-offset:2px}
.mini{display:block;font-weight:400;font-size:12px;color:var(--muted);margin:3px 0 0 14px}
details.narrow[open] .mini{margin:0 0 10px 14px}
details.narrow~*{margin-left:14px}
details.narrow[open]~*{margin-bottom:11px}
details.narrow[open]~details.more>summary{padding-block:5px}
/* Paying on the phone that shows the invoice: the values to copy come first, the code for another device is folded. */
.transfer{display:block;margin:2px 0 12px}
.transfer dl{margin:0 0 6px;padding:2px 14px;background:var(--tint);border:1px solid var(--tint-line);border-radius:12px}
.transfer dl>div{padding:9px 0}
.transfer dl>div+div{border-top:1px solid var(--tint-line)}
.transfer dt{font-size:13px;color:var(--muted)}
.transfer dd{margin:1px 0 0;font-size:17px;font-weight:600;line-height:1.4;font-variant-numeric:tabular-nums}
.transfer dd .mono{font-weight:500}
.transfer .limit{display:block;margin-top:4px;font-size:13px;font-weight:400;color:var(--muted)}
.fields .again{display:none}
.payment>details.narrow>summary{color:var(--ink);font-weight:600}
.payment>details.narrow~.girocode{margin:4px 0 0}
/* A table of several amounts is one block per row here: side by side, the amounts would squeeze the first column to single letters. */
.scroll:has(>table.stack){overflow:visible;margin:0}
table.stack,table.stack tbody{display:block}
table.stack thead,table.stack td.none{display:none}
.vat-breakdown tbody tr:hover td{background:none}
table.stack tr{display:flex;flex-wrap:wrap;align-items:baseline;gap:5px 12px;padding:11px 0}
table.stack tr+tr{border-top:1px solid var(--line)}
table.stack td{display:flex;flex-wrap:wrap;flex:1 0 100%;order:2;justify-content:space-between;align-items:baseline;gap:0 14px;min-width:0;padding:0;border:0;text-align:right}
table.stack .lbl .bt{display:inline-block;white-space:nowrap}
/* With large text a value moves below its label, and breaks only when a line of its own is too short for it. */
table.stack .val{min-width:0;margin-inline-start:auto;text-wrap:balance;overflow-wrap:anywhere}
table.stack :is(td.lead,td.text) .val{margin-inline-start:0}
table.stack td.num,table.stack .val .num{white-space:normal}
table.stack .lbl{display:block;color:var(--muted);font-weight:400;text-align:left;white-space:normal;overflow-wrap:normal}
table.stack td.lead{flex:0 1 auto;order:0;font-size:16px;font-weight:650;color:var(--ink);text-align:left}
table.stack td.side{flex:1 1 9em;order:1;justify-content:flex-end;color:var(--muted)}
table.stack tr:not(:has(>td.lead:not(.none)))>td.side .val{margin-inline-start:0}
table.stack tr:not(:has(>td.lead:not(.none)))>td.side{justify-content:flex-start;text-align:left;font-weight:650;color:var(--ink)}
table.stack td:is(.lead,.side){gap:0}
table.stack td:is(.lead,.side) .lbl{order:1}
table.stack td:is(.lead,.side) .txt{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap}
table.stack td.strong{order:3;font-weight:700}
table.stack td.text{order:4;display:block;text-align:left}
tr.depth1 td:nth-child(2){padding-left:16px}tr.depth2 td:nth-child(2){padding-left:26px}tr.depth3 td:nth-child(2),tr.depth4 td:nth-child(2),tr.depth5 td:nth-child(2){padding-left:36px}
dl.details{grid-template-columns:minmax(90px,max-content) 1fr}
details.more[open] dl.details{grid-template-columns:minmax(0,1fr);gap:1px}
details.more[open] dl.details dd{margin-bottom:5px}
table.totals .num{white-space:normal}
table.totals :is(th,td){padding-right:5px;font-size:13px}
table.totals tr.due :is(th,td){font-size:15px}
/* A closed line is not marked: its details may still be open, only hidden with it. */
table.lines tbody tr:has(details.narrow:not([open])):not(:has(:focus-visible)) td{background:none}
table.lines tbody tr:has(details.narrow:not([open])):not(:has(:focus-visible)) td:first-child{box-shadow:none;color:var(--muted)}
table.lines tbody tr:has(details.narrow:not([open])):not(:has(:focus-visible)) td:last-child{text-decoration:none}
}
@media screen and (max-width:700px) and (hover:hover){
table.lines tbody tr:has(details.narrow:not([open])):hover td{background:var(--head)}
table.lines tbody tr:has(details.narrow:not([open])):hover td:first-child{box-shadow:inset 3px 0 var(--ink);color:var(--ink)}
table.lines tbody tr:has(details.narrow:not([open])):hover td:last-child{text-decoration:underline var(--swash) 4px;text-underline-offset:3px;text-decoration-skip-ink:none}
}
/* Four tabs in a long language do not fit a phone in one line each: a tab may break its name onto two lines, the bar stays one row. */
@media screen and (max-width:480px){
body{--bar:54px}
nav.jump a{flex:0 1 auto;white-space:normal;text-align:center;line-height:1.2;overflow-wrap:normal}
nav.jump .count{white-space:nowrap}
}
@media screen and (max-width:360px){
nav.jump{gap:0 10px;font-size:12px}
details.pay,div.pay,a.pay{padding-inline:12px}
details.pay>summary mark.amount,div.pay mark.amount{font-size:26px}
details.party>summary{grid-template-columns:minmax(min-content,21%) minmax(0,1fr)}
details.party>summary h3{font-size:12px;overflow-wrap:normal}
table.totals :is(th,td){font-size:12.5px}
table.lines th,table.lines td{padding-inline:4px}
}
/* Large text. The widths in the container rules are in em, so they compare the room with the size the text really has. None of them applies at the usual size. */
@media screen{
html{background:var(--bg)}
body{container:page/inline-size}
.scroll:has(>table.lines){container:lines/inline-size}
}
/* A bar whose tabs need several rows would cover what the keyboard reaches and take a third of the screen: it scrolls away with the page then, and no tab is cut off. How much room the tabs need differs with their size and gaps at each width. */
@media screen and (max-width:360px){@container page (max-width:22em){nav.jump{position:static;flex-wrap:wrap;overflow:visible;gap:0 1.2em}nav.jump a{flex:none;max-width:100%}}}
@media screen and (min-width:361px) and (max-width:480px){@container page (max-width:25em){nav.jump{position:static;flex-wrap:wrap;overflow:visible;gap:0 1.2em}nav.jump a{flex:none;max-width:100%}}}
@media screen and (min-width:481px) and (max-width:700px){@container page (max-width:32em){nav.jump{position:static;flex-wrap:wrap;overflow:visible;gap:0 1.2em}nav.jump a{flex:none;max-width:100%}}}
@media screen and (min-width:701px){@container page (max-width:40em){nav.jump{position:static;flex-wrap:wrap;overflow:visible;gap:0 1.2em}nav.jump a{flex:none;max-width:100%}}}
/* A total that does not fit beside its label goes below it. */
@media screen{@container page (max-width:22em){
table.totals,table.totals tbody{display:block}
table.totals tr{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:baseline;gap:0 12px;border-bottom:1px solid var(--line)}
table.totals tr.due{border-top:2px solid var(--fg);border-bottom:0}
table.totals tr :is(th,td){border:0;padding-right:0}
table.totals th{overflow-wrap:normal}
table.totals td{margin-inline-start:auto}
}}
/* Long amounts and field numbers may not take the room of the item either. */
@media screen and (min-width:701px) and (max-width:1019px){@container lines (max-width:43em){table.lines td:nth-child(2){min-width:17em}}}
@media screen and (min-width:1020px){@container lines (max-width:56em){table.lines td:nth-child(2){min-width:17em}}}
/* Totals and VAT breakdown stand side by side only while both have room. */
@media screen and (min-width:1020px){@container page (max-width:48em){section[id^="overview"]:has(>.sum){display:block}}}
@media screen and (max-width:700px){
/* Number and item in one line, the amount below them with its name: beside it, the item would be left with a few letters. */
@container lines (max-width:19em){
table.lines,table.lines tbody{display:block}
table.lines thead{display:none}
table.lines tr{display:grid;grid-template-columns:fit-content(30%) minmax(0,1fr);border-bottom:1px solid var(--line)}
table.lines td{border:0}
table.lines td:first-child{white-space:normal;overflow-wrap:anywhere}
table.lines td:last-child{grid-column:1/-1;display:flex;flex-wrap:wrap;justify-content:space-between;align-items:baseline;gap:0 12px;padding-block:0 13px;white-space:normal}
table.lines tbody tr td:last-child{text-decoration:none}
table.lines td:last-child .lbl{display:block;font-weight:400;font-size:12px;color:var(--muted);text-align:left}
table.lines td:last-child .val{margin-inline-start:auto}
}
}
CSS;
}
