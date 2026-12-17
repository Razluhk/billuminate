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
html.light{--bg:#fff;--fg:#1d1d1f;--muted:#5f6368;--line:#dadce0;--head:#f3f4f6;--accent:#00679e;--due:#e8f2fa;--note:#fafafa;--err:#8a2f2f}
html.dark{color-scheme:dark;--bg:#171717;--fg:#ececec;--muted:#a6a6a6;--line:#3a3a3a;--head:#222;--accent:#6cb8ec;--due:#16303f;--note:#1e1e1e;--err:#f0a3a3}html.light-contrast{--bg:#fff;--fg:#000;--muted:#000;--line:#000;--head:#ebebeb;--accent:#00406b;--due:#dcecf8;--note:#f2f2f2;--err:#6b0000}html.dark-contrast{color-scheme:dark;--bg:#000;--fg:#fff;--muted:#fff;--line:#fff;--head:#1f1f1f;--accent:#9fd8ff;--due:#0a2a3d;--note:#141414;--err:#ffc7c7}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--fg);font:14px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;overflow-wrap:break-word}
.invoice+.invoice{border-top:6px solid var(--line)}
header.top{position:sticky;top:0;z-index:2;background:var(--bg);border-bottom:1px solid var(--line);padding:12px 20px 0}
h1{font-size:20px;margin:0 0 4px}
h2{font-size:17px;margin:0 0 12px;padding-top:8px;border-bottom:2px solid var(--accent)}
h3{font-size:14px;margin:18px 0 6px;color:var(--accent)}
main{padding:0 20px 40px;max-width:1200px}
section{padding-top:16px;scroll-margin-top:150px}
dl.keyfacts{display:flex;flex-wrap:wrap;gap:6px 28px;margin:6px 0 8px;line-height:1.3}
dl.keyfacts dt{color:var(--muted);font-size:12px}
dl.keyfacts dd{margin:0;font-weight:600}
dl.keyfacts dd.amount{font-size:16px;font-weight:700;background:var(--due);padding:0 6px;border-radius:4px;margin-left:-6px}
.notice{color:var(--muted);font-size:12px;margin:0 0 8px}
nav.jump{display:flex;gap:4px;flex-wrap:wrap}
nav.jump a{color:var(--fg);text-decoration:none;padding:6px 12px;border-radius:6px 6px 0 0;border:1px solid var(--line);border-bottom:none;background:var(--head)}
nav.jump a:hover,nav.jump a:focus{background:var(--accent);color:var(--bg)}
.cards,.blocks{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(280px,100%),1fr));gap:16px}.blocks{grid-template-columns:repeat(auto-fit,minmax(min(400px,100%),1fr))}
.card,.block{border:1px solid var(--line);border-radius:8px;padding:4px 14px 10px}
.card h3,.block h3{margin-top:10px}
.name{font-weight:600;margin:0 0 4px}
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
table.totals tr.due th,table.totals tr.due td{font-weight:700;color:var(--fg);background:var(--due)}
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
@media (max-width:600px){header.top{padding:10px 12px 0;position:static}section{scroll-margin-top:0}dl.keyfacts{gap:6px 18px}main{padding:0 12px 30px}dl.fields{grid-template-columns:1fr}dl.fields dd{margin-bottom:6px}.cards,.blocks{grid-template-columns:1fr}}
@media (max-width:700px){
table.lines thead{display:none}
table.lines,table.lines tbody,table.lines tr,table.lines td{display:block;width:100%}
table.lines tr{border:1px solid var(--line);border-radius:8px;padding:6px 10px;margin:0 0 10px}
table.lines td{border:none;padding:2px 0;white-space:normal}
table.lines td::before{content:attr(data-label) " ";color:var(--muted);font-size:12px}
table.lines td:nth-child(2)::before{display:block}
table.lines td.num{display:flex;gap:6px;text-align:right}
table.lines td.num::before{margin-right:auto;text-align:left}
tr.depth1 td:nth-child(2),tr.depth2 td:nth-child(2),tr.depth3 td:nth-child(2),tr.depth4 td:nth-child(2),tr.depth5 td:nth-child(2){padding-left:0}
tr.depth1{margin-left:12px}tr.depth2{margin-left:24px}tr.depth3,tr.depth4,tr.depth5{margin-left:36px}
dl.details{grid-template-columns:minmax(90px,max-content) 1fr}
}
@media print{
.scroll{overflow:visible}
html.dark,html.light,html.dark-contrast,html.light-contrast{--bg:#fff;--fg:#000;--muted:#444;--line:#bbb;--head:#eee;--accent:#000;--due:#eee;--note:#fff}
header.top{position:static}
nav.jump{display:none}
main{max-width:none}
section{break-before:auto}
tr{break-inside:avoid}
}
CSS;
}
