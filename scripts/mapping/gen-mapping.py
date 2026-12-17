#!/usr/bin/env python3
# SPDX-FileCopyrightText: 2026 Razluhk
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Generates the PHP field mapping tables of the readers from the KoSIT
# XRechnung visualization stylesheets (tools/vis/xsl, Apache-2.0):
#
#   ubl-invoice-xr.xsl     -> billuminate/lib/Reader/Mapping/UblInvoiceMap.php
#   ubl-creditnote-xr.xsl  -> billuminate/lib/Reader/Mapping/UblCreditNoteMap.php
#   cii-xr.xsl             -> billuminate/lib/Reader/Mapping/CiiMap.php
#
# The stylesheets are XSLT 2.0 and cannot run in PHP. Almost all of their
# templates follow two fixed shapes, though: a group template (BG-n) that
# applies child modes to relative XPath selects and emits its element when
# any child produced output, and a leaf template (BT-n) that emits one element
# through a named value template (text, identifier, date, ...). This script
# turns those shapes into data. Everything that does not fit the two shapes
# (grouping, distinct values, conditional blocks) becomes a "manual" entry
# that the PHP reader implements by hand; unknown shapes abort the run, so a
# new KoSIT release can never be half-translated silently.
#
# The tables are checked in; the readers are verified against the golden
# files. Usage: py -3.11 scripts/mapping/gen-mapping.py [output-dir]
# (output-dir defaults to the app; scripts/package_appstore.sh passes a
# temporary directory to compare without touching the checked-in tables)
import os, re, sys
import xml.etree.ElementTree as ET
from lxml import etree

ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
XSL_DIR = os.path.join(ROOT, 'tools', 'vis', 'xsl')
OUT_DIR = sys.argv[1] if len(sys.argv) > 1 else os.path.join(ROOT, 'billuminate', 'lib', 'Reader', 'Mapping')
X = '{http://www.w3.org/1999/XSL/Transform}'
XR = '{urn:ce.eu:en16931:2017:xoev-de:kosit:standard:xrechnung-1}'

JOBS = [
    ('ubl-invoice-xr.xsl', 'UblInvoiceMap'),
    ('ubl-creditnote-xr.xsl', 'UblCreditNoteMap'),
    ('cii-xr.xsl', 'CiiMap'),
]

LEAF_CALLS = {'text', 'date', 'identifier', 'identifier-with-scheme', 'code', 'amount', 'percentage',
              'binary_object', 'unit_price_amount', 'quantity', 'document_reference'}

# XPath 2.0 functions that appear in the regular selects, with their XPath 1.0
# equivalent. Anything else from 2.0 aborts.
REWRITES = [(r'\bexists\(', 'boolean('), (r'\bempty\(', 'not(')]
FORBIDDEN = re.compile(r'\b(matches|distinct-values|current-group|string-join|replace|tokenize|xs:|format-number)\b')


CURRENT_NAMESPACES = {}


class Abort(Exception):
    pass


# General comparison against a literal sequence, @a=('x', 'y'), has no XPath
# 1.0 form; it becomes (@a='x' or @a='y').
SEQUENCE_CMP = re.compile(r"([@A-Za-z0-9_:./-]+)\s*=\s*\(\s*('[^']*'(?:\s*,\s*'[^']*')+)\s*\)")


def sequence_cmp(m):
    operand = m.group(1)
    literals = re.findall(r"'[^']*'", m.group(2))
    return '(' + ' or '.join(f'{operand}={lit}' for lit in literals) + ')'


def xpath1(expr, where):
    expr = ' '.join(expr.split())
    for pattern, repl in REWRITES:
        expr = re.sub(pattern, repl, expr)
    expr = SEQUENCE_CMP.sub(sequence_cmp, expr)
    if FORBIDDEN.search(expr):
        raise Abort(f'{where}: XPath 2.0 construct left in {expr!r}')
    # The PHP side runs libxml's XPath 1.0; lxml uses the same engine, so an
    # expression that compiles here compiles there.
    try:
        etree.XPath(expr, namespaces=CURRENT_NAMESPACES)
    except etree.XPathSyntaxError as e:
        raise Abort(f'{where}: not valid XPath 1.0: {expr!r} ({e})')
    return expr


def xr_id(el):
    """The literal xr:id of an emitted XR element: <xsl:attribute name="xr:id" select="'BT-1'"/>."""
    for a in el.findall(X + 'attribute'):
        if a.get('name') == 'xr:id':
            m = re.fullmatch(r"'([^']+)'", a.get('select', ''))
            if m:
                return m.group(1)
    raise Abort(f'element {el.tag} without literal xr:id')


def first_xr_id(el):
    for a in el.iter(X + 'attribute'):
        if a.get('name') == 'xr:id':
            m = re.fullmatch(r"'([^']+)'", a.get('select', ''))
            if m:
                return m.group(1)
    raise Abort(f'block {el.tag} without any xr:id')


def instructions(parent, owner, where):
    """apply-templates become [mode, select]; anything else becomes ['manual', '<owner>:<id>']."""
    out = []
    for c in parent:
        if c.tag == X + 'apply-templates':
            if len(c):
                raise Abort(f'{where}: apply-templates with children')
            out.append([c.get('mode'), xpath1(c.get('select'), where)])
        elif c.tag in (X + 'variable',) and c.get('name') == 'current-bg':
            continue
        else:
            out.append(['manual', f'{owner}:{first_xr_id(c)}'])
    return out


def parse_template(t, where):
    mode = t.get('mode')
    match = t.get('match')
    var = t.find(X + 'variable')
    if var is not None and var.get('name') == 'bg-contents':
        children = instructions(var, mode, where)
        guard = t.find(X + 'if')
        if guard is None or guard.get('test') != '$bg-contents':
            raise Abort(f'{where}: group without $bg-contents guard')
        emitted = [e for e in guard if not e.tag.startswith(X)]
        if len(emitted) != 1 or emitted[0].find(X + 'sequence') is None:
            raise Abort(f'{where}: group guard does not emit exactly one element with the contents')
        el = emitted[0]
        return {'match': match, 'name': el.tag.replace(XR, ''), 'id': xr_id(el), 'children': children}

    emitted = [e for e in t if not e.tag.startswith(X)]
    if len(emitted) == 1:
        el = emitted[0]
        inner = [c for c in el if c.tag != X + 'attribute']
        if len(inner) == 1 and inner[0].tag == X + 'call-template' and inner[0].get('name') in LEAF_CALLS:
            call = inner[0]
            entry = {'match': match, 'name': el.tag.replace(XR, ''), 'id': xr_id(el), 'call': call.get('name')}
            params = call.findall(X + 'with-param')
            if params:
                if call.get('name') != 'identifier-with-scheme' or len(params) != 1 or params[0].get('name') != 'schemeID':
                    raise Abort(f'{where}: unexpected call parameters')
                entry['param'] = xpath1(params[0].get('select'), where)
            return entry
        raise Abort(f'{where}: leaf of unknown shape')

    # A template that emits no element of its own: it contributes a value to an
    # element a manual block creates (CII BT-9 and BT-20 join with ";").
    calls = [c for c in t if c.tag == X + 'call-template']
    if len(calls) == 1 and calls[0].get('name') in LEAF_CALLS:
        return {'match': match, 'inline': calls[0].get('name')}
    raise Abort(f'{where}: template of unknown shape')


def php(value, indent=0):
    pad = '    ' * indent
    if value is None:
        return 'null'
    if isinstance(value, str):
        return "'" + value.replace('\\', '\\\\').replace("'", "\\'") + "'"
    if isinstance(value, list):
        if all(isinstance(v, str) for v in value):
            return '[' + ', '.join(php(v) for v in value) + ']'
        return '[\n' + ''.join(f'{pad}    {php(v, indent + 1)},\n' for v in value) + f'{pad}]'
    if isinstance(value, dict):
        return '[\n' + ''.join(f'{pad}    {php(k)} => {php(v, indent + 1)},\n' for k, v in value.items()) + f'{pad}]'
    raise TypeError(value)


def generate(xsl_name, class_name):
    path = os.path.join(XSL_DIR, xsl_name)
    source = open(path, encoding='utf-8').read()
    namespaces = dict(re.findall(r'xmlns:([A-Za-z0-9_-]+)="([^"]+)"', source))
    for unused in ('xsl', 'xs', 'xd', 'xlink', 'xr', 'saxon'):
        namespaces.pop(unused, None)
    CURRENT_NAMESPACES.clear()
    CURRENT_NAMESPACES.update(namespaces)
    tree = ET.parse(path).getroot()

    root_template = None
    templates = {}
    for t in tree.findall(X + 'template'):
        if t.get('name'):
            continue  # named helpers (distinct-bt-7, ...) are covered by the manual code
        if not t.get('mode'):
            if root_template is not None:
                raise Abort(f'{xsl_name}: second root template')
            root_template = t
            continue
        where = f"{xsl_name} mode {t.get('mode')}"
        templates.setdefault(t.get('mode'), []).append(parse_template(t, where))

    if root_template is None:
        raise Abort(f'{xsl_name}: no root template')
    out_el = [e for e in root_template if not e.tag.startswith(X)]
    if len(out_el) != 1 or out_el[0].tag != XR + 'invoice':
        raise Abort(f'{xsl_name}: root template does not emit xr:invoice')
    root = instructions(out_el[0], 'root', f'{xsl_name} root')

    # Every applied mode must exist, every manual entry is listed for the reader.
    manual = []
    def check(instrs, where):
        for ins in instrs:
            if ins[0] == 'manual':
                manual.append(ins[1])
            elif ins[0] not in templates:
                raise Abort(f'{where}: mode {ins[0]} has no template')
    check(root, 'root')
    for mode, entries in templates.items():
        for e in entries:
            check(e.get('children', []), mode)
            if e.get('match') is not None:
                e['match'] = xpath1(e['match'], f'{xsl_name} match {mode}')
                if '|' in e['match']:
                    raise Abort(f'{xsl_name} match {mode}: union patterns are not supported')

    root_match = root_template.get('match')
    # The header of the generated file, not of this one.
    # REUSE-IgnoreStart
    body = [
        '<?php',
        '',
        '/**',
        ' * SPDX-FileCopyrightText: 2026 Razluhk',
        ' * SPDX-FileCopyrightText: KoSIT Bremen (xrechnung-visualization, Apache-2.0)',
        ' * SPDX-License-Identifier: AGPL-3.0-or-later AND Apache-2.0',
        ' *',
        f' * GENERATED by scripts/mapping/gen-mapping.py from tools/vis/xsl/{xsl_name}.',
        ' * Do not edit by hand; regenerate and run the golden comparison.',
        ' */',
        '',
        'declare(strict_types=1);',
        '',
        'namespace OCA\\Billuminate\\Reader\\Mapping;',
        '',
        f'final class {class_name} {{',
        f'    public const ROOT_MATCH = {php(root_match)};',
        '',
        f'    public const NAMESPACES = {php(namespaces, 1)};',
        '',
        '    /** Instructions under xr:invoice: [mode, select] or [\'manual\', key]. */',
        f'    public const ROOT = {php(root, 1)};',
        '',
        '    /** Implemented by hand in the reader. */',
        f'    public const MANUAL = {php(manual, 1)};',
        '',
        '    /** mode => list of templates (several when the match pattern decides). */',
        f'    public const TEMPLATES = {php(templates, 1)};',
        '}',
        '',
    ]
    # REUSE-IgnoreEnd
    os.makedirs(OUT_DIR, exist_ok=True)
    out = os.path.join(OUT_DIR, class_name + '.php')
    open(out, 'w', encoding='utf-8', newline='\n').write('\n'.join(body))
    print(f'{class_name}: {len(templates)} modes, {len(root)} root instructions, manual: {", ".join(manual)}')


try:
    for xsl_name, class_name in JOBS:
        generate(xsl_name, class_name)
except Abort as e:
    print('ABORT:', e, file=sys.stderr)
    sys.exit(1)
