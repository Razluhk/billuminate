#!/usr/bin/env python3
# SPDX-FileCopyrightText: 2026 Chris Funk
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Derives the field table (BT/BG id, XR element name, source XPath per syntax)
# from the golden XR files and writes docs/fields.md. The golden files carry
# xr:id and xr:src on every element, so this is the mapping the KoSIT
# stylesheets implement, without reading the stylesheets.
#
# Usage: py -3.11 scripts/mapping/field-list.py
import glob, os, re, collections
import xml.etree.ElementTree as ET

ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
XR = '{urn:ce.eu:en16931:2017:xoev-de:kosit:standard:xrechnung-1}'

def norm(src):
    # Strip positional predicates ([1], [2]) so the same field maps to one path.
    return re.sub(r'\[\d+\]', '', src or '')

fields = collections.OrderedDict()   # id -> {'name', 'parent', 'src': {syntax: set}, 'files': set, 'attrs': set}
order = []

def walk(el, parent_id, syntax, fname):
    for child in el:
        cid = child.get(XR + 'id')
        name = child.tag.replace(XR, '')
        f = fields.get(cid)
        if f is None:
            f = fields[cid] = {'name': name, 'parents': set(), 'src': collections.defaultdict(set), 'files': set(), 'attrs': set()}
        f['parents'].add(parent_id or '-')
        f['src'][syntax].add(norm(child.get(XR + 'src')))
        f['files'].add(fname)
        for a in child.attrib:
            if not a.startswith(XR):
                f['attrs'].add(a)
        walk(child, cid, syntax, fname)

for path in sorted(glob.glob(os.path.join(ROOT, 'tests', 'golden', '*.xr.xml'))):
    fname = os.path.basename(path)
    syntax = 'cii' if ('uncefact' in fname or fname.startswith('pdf_')) else 'ubl'
    walk(ET.parse(path).getroot(), None, syntax, fname)

def key(i):
    m = re.match(r'(B[GT])-(DEX-)?(\d+)', i)
    return (m.group(2) or '', 0 if m.group(1) == 'BG' else 1, int(m.group(3))) if m else ('z', 9, 0)

out = ['# Fields (derived from tests/golden, do not edit by hand)', '',
       'Generated with `py -3.11 scripts/mapping/field-list.py`. For each field: XR element name, parent group(s), attributes, number of golden files with the field, source paths per syntax (positional predicates removed).', '']
for fid in sorted(fields, key=key):
    f = fields[fid]
    out.append(f"## {fid} {f['name']}")
    out.append('')
    out.append(f"- Parents: {', '.join(sorted(f['parents'], key=key))}; in {len(f['files'])} golden files" + (f"; attributes: {', '.join(sorted(f['attrs']))}" if f['attrs'] else ''))
    for syntax in ('ubl', 'cii'):
        for s in sorted(f['src'].get(syntax, ())):
            out.append(f"- {syntax.upper()}: `{s}`")
    out.append('')
open(os.path.join(ROOT, 'docs', 'fields.md'), 'w', encoding='utf-8', newline='\n').write('\n'.join(out))
print(len(fields), 'fields written to docs/fields.md')
