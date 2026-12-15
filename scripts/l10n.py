#!/usr/bin/env python3
# SPDX-FileCopyrightText: 2026 Razluhk
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Translation upkeep for the app. The German translation lives in ONE file,
# filestead_invoices/l10n/de.json (English source string => German); this script
#
#   check  lists every source string used in lib/ and src/ that de.json lacks
#          (exit 1 if any), and every de.json entry no code uses any more
#   sync   writes de.js, de_DE.json and de_DE.js from de.json
#
# Source strings are found as t('...') / t("...") calls in PHP and
# t(APP_ID, '...') calls in JavaScript, plus the names in CodeLists.php.
#
# Usage: py -3.11 scripts/l10n.py check|sync
import glob, json, os, re, sys

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
APP = os.path.join(ROOT, 'filestead_invoices')
L10N = os.path.join(APP, 'l10n')

SQ = r"'((?:[^'\\]|\\.)*)'"
DQ = r'"((?:[^"\\]|\\.)*)"'


def unescape_sq(s):
    return s.replace("\\'", "'").replace('\\\\', '\\')


def source_strings():
    found = []
    for path in glob.glob(os.path.join(APP, 'lib', '**', '*.php'), recursive=True):
        text = open(path, encoding='utf-8').read()
        if path.endswith('CodeLists.php'):
            found += [unescape_sq(m) for m in re.findall(r"=> " + SQ, text)]
            continue
        found += [unescape_sq(m) for m in re.findall(r"(?:->t|\bt)\(\s*" + SQ, text)]
        found += [m for m in re.findall(r"(?:->t|\bt)\(\s*" + DQ, text)]
        # $cond ? 'a' : 'b' inside a t() call
        for a, b in re.findall(r"\bt\(\s*\$\w+\s*\?\s*" + SQ + r"\s*:\s*" + SQ, text):
            found += [unescape_sq(a), unescape_sq(b)]
    for path in glob.glob(os.path.join(APP, 'src', '**', '*.js'), recursive=True):
        text = open(path, encoding='utf-8').read()
        found += [unescape_sq(m) for m in re.findall(r"\bt\(\s*APP_ID\s*,\s*" + SQ, text)]
    unique = []
    for s in found:
        if s not in unique:
            unique.append(s)
    return unique


def load():
    with open(os.path.join(L10N, 'de.json'), encoding='utf-8') as f:
        return json.load(f)


def check():
    data = load()['translations']
    used = source_strings()
    missing = [s for s in used if s not in data]
    unused = [s for s in data if s not in used]
    for s in missing:
        print('MISSING', json.dumps(s, ensure_ascii=False))
    for s in unused:
        print('unused ', json.dumps(s, ensure_ascii=False))
    print(f'{len(used)} source strings, {len(missing)} missing, {len(unused)} unused')
    return 1 if missing else 0


def sync():
    data = load()
    translations = data['translations']
    plural = data.get('pluralForm', 'nplurals=2; plural=(n != 1);')
    body = json.dumps(translations, ensure_ascii=False, indent=4)
    js = 'OC.L10N.register(\n    "filestead_invoices",\n    ' + body.replace('\n', '\n    ') + ',\n"' + plural + '");\n'
    with open(os.path.join(L10N, 'de.js'), 'w', encoding='utf-8', newline='\n') as f:
        f.write(js)
    with open(os.path.join(L10N, 'de_DE.js'), 'w', encoding='utf-8', newline='\n') as f:
        f.write(js)
    with open(os.path.join(L10N, 'de_DE.json'), 'w', encoding='utf-8', newline='\n') as f:
        json.dump(data, f, ensure_ascii=False, indent=4)
        f.write('\n')
    print(f'{len(translations)} translations written to de.js, de_DE.json, de_DE.js')
    return 0


if __name__ == '__main__':
    command = sys.argv[1] if len(sys.argv) > 1 else 'check'
    sys.exit({'check': check, 'sync': sync}[command]())
