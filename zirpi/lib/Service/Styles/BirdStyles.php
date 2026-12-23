<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Zirpi\Service\Styles;

/**
 * Zirpi, the bird of the logo: it sits on the card with the amount due, whose
 * lower edge is torn like a receipt, and it stands on an error page. Screen
 * only.
 *
 * It is drawn with clip-path on generated content, body and beak apart: the
 * page may hold neither <svg> nor pictures (OutputGuard), and a decoration
 * has no place in its text. The outlines are those of docs/logo.svg.
 */
final class BirdStyles {
    public const CSS = <<<'CSS'
@media screen{
html{--bird:var(--card);--beak:#e5482d}
html.dark,html.dark-contrast{--bird:#dbe5ec;--beak:#ff6b4f}
.head:has(>.pay)::before,.head:has(>.pay)::after,.error::before,.error::after{content:"";position:absolute;width:64px;height:64px;pointer-events:none}
.head:has(>.pay)::before,.error::before{background:var(--bird);clip-path:path(evenodd,"M9 59V10Q9 4 15 4H31Q49 4 49 23V59L42.3 54L35.7 59L29 54L22.3 59L15.7 54ZM32.2 18.5a3.8 3.8 0 1 0 7.6 0a3.8 3.8 0 1 0 -7.6 0ZM17 29H41V33.5H17ZM17 38H33V42.5H17Z")}
.head:has(>.pay)::after,.error::after{background:var(--beak);clip-path:path("M48 15L62 22L49 29V23Q49 18 48 15Z")}
/* On the card, looking at the invoice. It takes no room of its own: as a positioned child of the grid it hangs on the area of the card. Its body ends level with the upper edge: it sits behind the card. */
.head{position:relative}
.head:has(>.pay)::before,.head:has(>.pay)::after{grid-area:pay;top:-45px;right:20px;z-index:1;transform:scale(-.72,.72)}
.head:has(>.pay)::before{clip-path:path(evenodd,"M9 50.6V10Q9 4 15 4H31Q49 4 49 23V50.6ZM32.2 18.5a3.8 3.8 0 1 0 7.6 0a3.8 3.8 0 1 0 -7.6 0ZM17 29H41V33.5H17ZM17 38H33V42.5H17Z")}
header.top:has(.pay){padding-top:46px}
/* The contrast themes keep the plain card with its frame. The mask is 2px taller than the card: one of the same height leaves a faint line under the teeth where the height is a fraction of a pixel. */
html:is(.light,.dark) .pay{border:0;border-radius:14px 14px 0 0;padding-bottom:28px;mask:conic-gradient(from -45deg at 50% calc(100% - 2px),#0000,#000 1deg 89deg,#0000 90deg) 50% 0/20px calc(100% + 2px) repeat-x}
/* The teeth are 10px tall and would cut a focus ring that lies lower. */
html:is(.light,.dark) a.pay:focus-visible{outline-offset:-12px}
.error{position:relative;max-width:620px;margin-inline:auto;padding-top:clamp(120px,24vh,220px);text-align:center}
.error::before,.error::after{left:calc(50% - 32px);top:calc(clamp(120px,24vh,220px) - 88px);transform:rotate(-7deg) scale(1.5)}
}
/* The card stands below the key facts here: they leave the corner to the bird. */
@media screen and (max-width:760px){
header.top:has(.pay){padding-top:24px}
.head:has(>.pay)>.ident>:last-child{padding-right:62px}
}
@media screen and (max-width:700px){
header.top:has(.pay){padding-top:17px}
html:is(.light,.dark) .pay{border-radius:12px 12px 0 0;padding-bottom:24px}
}
CSS;
}
