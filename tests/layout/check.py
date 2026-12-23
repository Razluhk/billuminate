# SPDX-FileCopyrightText: 2026 Chris Funk
# SPDX-License-Identifier: AGPL-3.0-or-later
"""Layout of the invoice page in a real browser: what no unit test can see.

    php tests/layout/render.php <dir>
    python tests/layout/check.py <dir> [--only TEXT] [--workers 4] [--browser chromium]

On every page, at phone and tablet widths, with every part open:
  words    no label is broken inside a word (a column squeezed to one letter),
           and no cell breaks a short word;
  sideways neither the page nor a stacked table scrolls sideways;
  text     the same with larger text, as a reader sets it on the phone: no value
           runs out of its row, the name of an item does not fall apart into
           pieces of a few letters, and every tab can be read;
and on a few pages with every kind of control:
  focus    no control the keyboard reaches, forwards or backwards, lies under
           the tab bar that stays at the top, also with larger text;
  tabs     exactly one tab is marked wherever the page is scrolled to, that of
           a section on the screen, or the last one while the bar leaves with
           its invoice, and a click marks the tab that was clicked.

Larger text is imitated by multiplying every font size. That is how Firefox's
"Zoom Text Only" works, too; what a phone does with its own setting differs
and is not covered.

Needs Playwright (pip install playwright; playwright install chromium).
Exit code 1 when something is found.
"""
import argparse
import sys
from concurrent.futures import ProcessPoolExecutor
from pathlib import Path

WIDTHS = [320, 390, 600, 700, 768]
FOCUS_WIDTHS = [320, 390, 600, 768, 1024, 1400]
TEXT_WIDTHS = [320, 390, 600, 768, 1024]
TEXT_FOCUS_WIDTHS = [320, 390, 600, 1024]
TAB_WIDTHS = [390, 1024]
TEXT_SCALES = [1.3, 1.45, 2]
FOCUS_PAGES = ('ubl__maxRechnung_ubl-', 'own__RE-2026-10-0042-', 'own__GS-2026-10-0007-', 'fatturapa__IT-FPR-2026-0044-')

WORDS = r'''() => {
  const bad = new Set();
  const seen = e => { const s = getComputedStyle(e); return s.display !== 'none' && s.visibility !== 'hidden' && e.getClientRects().length > 0; };
  for (const el of document.querySelectorAll('th,td,dt,h2,h3,nav a,summary')) {
    if (el.closest('.qr') || !seen(el)) continue;
    const walk = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
    for (let n; (n = walk.nextNode());) {
      const own = n.parentElement;
      // Free text of the invoice may break anywhere; labels and codes may not.
      if (own.closest('.bt,.mono,.ml,.desc,.name,.item') || !seen(own)) continue;
      if (el.matches('td') && own.closest('dl')) continue; // seen again as dt
      const label = !el.matches('td') || own.closest('.lbl');
      for (const m of n.data.matchAll(/\p{L}{2,}/gu)) {
        if (!label && m[0].length > 14) continue;
        const r = document.createRange();
        r.setStart(n, m.index);
        r.setEnd(n, m.index + m[0].length);
        const lines = new Set([...r.getClientRects()].filter(x => x.width > 0).map(x => Math.round(x.top)));
        // Half of the item column is little room for "Standaardidentificatie":
        // there a word may break, but not into pieces of a few letters.
        const most = el.matches('dl.details dt') ? Math.max(2, Math.ceil(m[0].length / 7)) : 1;
        if (lines.size > most) bad.add(`${el.tagName.toLowerCase()} "${m[0]}" on ${lines.size} lines`);
      }
    }
  }
  return [...bad];
}'''

SIDEWAYS = r'''() => {
  const bad = [];
  const root = document.scrollingElement;
  if (root.scrollWidth > root.clientWidth) bad.push(`the page is ${root.scrollWidth - root.clientWidth} px too wide`);
  for (const box of document.querySelectorAll('.scroll:has(table.stack)')) {
    if (innerWidth <= 700 && box.scrollWidth > box.clientWidth) {
      // The attachments stand in a section of their own, the other tables in a fold.
      const part = box.closest('details,section').querySelector('h2,h3').textContent;
      bad.push(`"${part}" is ${box.scrollWidth - box.clientWidth} px too wide`);
    }
  }
  return bad;
}'''

ENLARGE = r'''scale => {
  const all = [...document.querySelectorAll('body, body *')].filter(e => !e.closest('.qr'));
  // Measured afresh every time: the sizes differ from width to width.
  all.forEach(e => { e.style.fontSize = ''; });
  const sizes = all.map(e => parseFloat(getComputedStyle(e).fontSize));
  all.forEach((e, i) => { e.style.fontSize = `${sizes[i] * scale}px`; });
}'''

OUT_OF_ROW = r'''() => {
  const bad = new Set();
  const phone = innerWidth <= 700;
  for (const part of document.querySelectorAll(phone ? 'table.stack :is(.val,.lbl), table.lines td > *, .transfer dd > *' : 'none')) {
    const row = part.closest('tr,.transfer dl > div').getBoundingClientRect();
    const box = part.getBoundingClientRect();
    const over = Math.max(box.right - row.right, row.left - box.left, part.scrollWidth - part.clientWidth > 1 && part.clientWidth ? part.scrollWidth - part.clientWidth : 0);
    if (box.width > 1 && over > 1) bad.add(`"${part.textContent.trim().slice(0, 30)}" runs ${Math.round(over)} px out of its row`);
  }
  for (const item of document.querySelectorAll('table.lines :is(.item,th), table.totals th')) {
    const walk = document.createTreeWalker(item, NodeFilter.SHOW_TEXT);
    for (let n; (n = walk.nextNode());) {
      for (const m of n.data.matchAll(/\p{L}{2,}/gu)) {
        const r = document.createRange();
        r.setStart(n, m.index);
        r.setEnd(n, m.index + m[0].length);
        const lines = new Set([...r.getClientRects()].filter(x => x.width > 0).map(x => Math.round(x.top)));
        if (lines.size > Math.ceil(m[0].length / 7)) bad.add(`word "${m[0]}" on ${lines.size} lines`);
      }
    }
  }
  for (const tab of document.querySelectorAll('nav.jump a')) {
    const box = tab.getBoundingClientRect();
    if (box.right > innerWidth + 1 || box.left < -1) bad.add(`tab "${tab.textContent}" is cut off by ${Math.round(Math.max(box.right - innerWidth, -box.left))} px`);
  }
  return [...bad];
}'''

FOCUS = r'''() => {
  const e = document.activeElement;
  if (!e || e === document.body || e === document.documentElement) return null;
  const r = e.getBoundingClientRect();
  let under = 0;
  if (!e.closest('nav.jump')) {
    for (const nav of document.querySelectorAll('nav.jump')) {
      const b = nav.getBoundingClientRect();
      under = Math.max(under, Math.min(b.bottom, r.bottom) - Math.max(b.top, r.top));
    }
  }
  return {
    under: Math.round(under * 10) / 10,
    off: r.bottom <= 0 || r.top >= innerHeight,
    what: `${e.tagName.toLowerCase()} "${e.textContent.trim().slice(0, 30)}"`,
  };
}'''

TO_THE_END = r'''() => {
  const all = [...document.querySelectorAll('summary,a')].filter(e => e.getClientRects().length > 0);
  all[all.length - 1].focus();
  scrollTo(0, document.scrollingElement.scrollHeight);
}'''


TABS = r'''async () => {
  const bad = [];
  const nav = document.querySelector('nav.jump'), root = document.scrollingElement;
  const tabs = [...nav.querySelectorAll('a')];
  const parts = tabs.map(tab => document.querySelector(tab.getAttribute('href')));
  const drawn = () => new Promise(done => requestAnimationFrame(() => requestAnimationFrame(() => requestAnimationFrame(done))));
  const marked = () => tabs.filter(tab => getComputedStyle(tab).borderBottomColor !== 'rgba(0, 0, 0, 0)');
  const look = (when, wanted) => {
    const bar = nav.getBoundingClientRect().bottom;
    if (bar <= 0) return; // the next invoice of the file has its own tabs
    const on = marked();
    const seen = on.length === 1 && (box => box.top < innerHeight && box.bottom > bar)(parts[tabs.indexOf(on[0])].getBoundingClientRect());
    // Above the first section the first tab has the mark, even before that section is on the screen.
    const above = on.length === 1 && on[0] === tabs[0] && parts[0].getBoundingClientRect().top >= bar;
    // Below the last section of an invoice its last tab keeps the mark while the bar leaves the screen.
    const below = on.length === 1 && on[0] === tabs.at(-1) && parts.at(-1).getBoundingClientRect().bottom <= bar;
    if (wanted ? on.length !== 1 || on[0] !== wanted : !seen && !above && !below) bad.push(`${when}: ${on.map(tab => tab.textContent).join(', ') || 'no tab'} marked`);
  };
  const end = root.scrollHeight - innerHeight;
  for (const clicked of [null, ...tabs]) {
    if (clicked) { clicked.click(); await drawn(); look(`click on ${clicked.textContent}`, clicked); }
    for (let step = 0; step <= 10; step++) {
      scrollTo(0, end * step / 10);
      await drawn();
      look(`${clicked ? `after a click on ${clicked.textContent}, ` : ''}scrolled to ${step * 10} %`);
    }
  }
  return end > 0 ? bad : [];
}'''


def focus(page, html, width, key, scale=1):
    """Every stop of the Tab key through the page, and what hides it."""
    page.set_viewport_size({'width': width, 'height': 640})
    page.set_content(html)
    if scale != 1:
        page.evaluate(ENLARGE, scale)
    if key == 'Shift+Tab':
        page.evaluate(TO_THE_END)
    for _ in range(150):
        page.keyboard.press(key)
        hit = page.evaluate(FOCUS)
        if hit is None:
            return
        if hit['off']:
            yield f"{key}: {hit['what']} off the screen"
        elif hit['under'] > 0.5:
            yield f"{key}: {hit['what']} {hit['under']} px under the tab bar"


def measure(browser, file):
    """All findings of one file, in a page of its own."""
    name, html = Path(file).stem, Path(file).read_text(encoding='utf-8')
    found, layouts = [], 0
    page = browser.new_page(reduced_motion='reduce')
    page.set_content(html)
    page.evaluate("document.querySelectorAll('details').forEach(d => { d.open = true })")
    for width in WIDTHS:
        page.set_viewport_size({'width': width, 'height': 800})
        layouts += 1
        found += [('words', name, width, x) for x in page.evaluate(WORDS)]
        found += [('sideways', name, width, x) for x in page.evaluate(SIDEWAYS)]
    for width in TEXT_WIDTHS:
        page.set_viewport_size({'width': width, 'height': 800})
        for scale in TEXT_SCALES:
            page.evaluate(ENLARGE, scale)
            layouts += 1
            found += [('text', name, width, f'text x{scale}: {x}') for x in page.evaluate(OUT_OF_ROW)]
            found += [('text', name, width, f'text x{scale}: {x}') for x in page.evaluate(SIDEWAYS)]
    if name.startswith(FOCUS_PAGES):
        for width in TAB_WIDTHS:
            page.set_viewport_size({'width': width, 'height': 800})
            page.set_content(html)
            found += [('tabs', name, width, x) for x in page.evaluate(TABS)]
        for width in FOCUS_WIDTHS:
            for key in ('Tab', 'Shift+Tab'):
                found += [('focus', name, width, x) for x in focus(page, html, width, key)]
        for width in TEXT_FOCUS_WIDTHS if name.endswith('-0') else []:
            for scale in TEXT_SCALES:
                for key in ('Tab', 'Shift+Tab'):
                    found += [('focus', name, width, f'text x{scale}: {x}') for x in focus(page, html, width, key, scale)]
    page.close()
    return found, layouts


def check(job):
    from playwright.sync_api import Error, sync_playwright
    files, engine = job
    results = []
    with sync_playwright() as pw:
        browser = getattr(pw, engine).launch()
        for file in files:
            try:
                results.append(measure(browser, file))
            except Error as error:
                # Several browsers at once may run a tab out of memory. The file
                # is measured again from the start; a second crash ends the run.
                if 'crashed' not in str(error):
                    raise
                print(f'{Path(file).stem}: the tab crashed, once more in a fresh browser', file=sys.stderr)
                browser.close()
                browser = getattr(pw, engine).launch()
                results.append(measure(browser, file))
        browser.close()
    return [x for r in results for x in r[0]], sum(r[1] for r in results)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('dir')
    ap.add_argument('--only', default='', help='part of the file name, for example --only=-de-')
    ap.add_argument('--workers', type=int, default=4)
    ap.add_argument('--browser', default='chromium', choices=['chromium', 'firefox', 'webkit'])
    ap.add_argument('--show', type=int, default=25)
    args = ap.parse_args()
    files = [str(f) for f in sorted(Path(args.dir).glob('*.html')) if args.only in f.name]
    if not files:
        sys.exit('no pages here: run tests/layout/render.php first')
    jobs = [(files[i::args.workers], args.browser) for i in range(args.workers) if files[i::args.workers]]
    with ProcessPoolExecutor(len(jobs)) as pool:
        results = list(pool.map(check, jobs))
    found = sorted(x for r in results for x in r[0])
    for kind, name, width, text in found[:args.show]:
        print(f'{kind:8} {width:5} {name}: {text}')
    for kind in ('words', 'sideways', 'text', 'focus', 'tabs'):
        hits = [x for x in found if x[0] == kind]
        per_width = {w: sum(x[2] == w for x in hits) for w in sorted({x[2] for x in hits})}
        print(f'{kind}: {len(hits)} findings on {len({x[1] for x in hits})} pages', per_width or '')
    print(f'{len(files)} pages, {sum(r[1] for r in results)} layouts, {args.browser}:', 'FAILED' if found else 'ok')
    sys.exit(1 if found else 0)


if __name__ == '__main__':
    main()
