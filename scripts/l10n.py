#!/usr/bin/env python3
# SPDX-FileCopyrightText: 2026 Chris Funk
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Translation upkeep for the app. Each translation lives in ONE file,
# zirpi/l10n/<lang>.json for each of LANGUAGES (English source string =>
# translation); this script
#
#   check  lists, per language, every source string used in lib/ and src/ that
#          the file lacks (exit 1 if any), and every entry no code uses any more
#   sync   writes <lang>.js for each language, and de_DE.json and de_DE.js
#          (formal German) from de.json
#
# Source strings are found as t('...') / t("...") calls in PHP and
# t(APP_ID, '...') calls in JavaScript, plus the names in CodeLists.php.
#
# Usage: py -3.11 scripts/l10n.py check|sync
import glob, json, os, re, sys

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
APP = os.path.join(ROOT, 'zirpi')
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


LANGUAGES = ['de', 'fr', 'nl', 'es', 'it', 'pl']


def load(language='de'):
    with open(os.path.join(L10N, language + '.json'), encoding='utf-8') as f:
        return json.load(f)


# A placeholder as vsprintf reads it: %s, %d, %1$s; %% is a literal percent sign.
PLACEHOLDER = re.compile(r'%(?:%|(\d+)\$[sd]|[sd])')
LONE_PERCENT = re.compile(r'%(?!%|\d+\$[sd]|[sd])')


def arguments(text):
    """How many arguments vsprintf needs for the text."""
    count = 0
    for match in PLACEHOLDER.finditer(text):
        if match.group(0) == '%%':
            continue
        count = max(count, int(match.group(1))) if match.group(1) else count + 1
    return count


def format_errors(source, translation):
    """What makes vsprintf fail on a translation, as Nextcloud's IL10N::t() runs every one through it."""
    errors = []
    if LONE_PERCENT.search(translation.replace('%%', '')):
        errors.append('unescaped % (write %%)')
    if arguments(translation) > arguments(source):
        errors.append(f'needs {arguments(translation)} arguments, the source gives {arguments(source)}')
    return errors


def check():
    used = source_strings()
    failed = 0
    for language in LANGUAGES:
        data = load(language)['translations']
        missing = [s for s in used if s not in data]
        unused = [s for s in data if s not in used]
        broken = [(s, e) for s in used if s in data for e in format_errors(s, data[s] if isinstance(data[s], str) else ' '.join(data[s]))]
        for s in missing:
            print(language, 'MISSING', json.dumps(s, ensure_ascii=False))
        for s in unused:
            print(language, 'unused ', json.dumps(s, ensure_ascii=False))
        for s, error in broken:
            print(language, 'BROKEN ', json.dumps(s, ensure_ascii=False), error)
        print(f'{language}: {len(used)} source strings, {len(missing)} missing, {len(unused)} unused, {len(broken)} broken')
        failed = failed or bool(missing) or bool(unused) or bool(broken)
    return 1 if failed else 0


def javascript(data):
    plural = data.get('pluralForm', 'nplurals=2; plural=(n != 1);')
    body = json.dumps(data['translations'], ensure_ascii=False, indent=4)
    return 'OC.L10N.register(\n    "zirpi",\n    ' + body.replace('\n', '\n    ') + ',\n"' + plural + '");\n'


def sync():
    for language in LANGUAGES:
        data = load(language)
        with open(os.path.join(L10N, language + '.js'), 'w', encoding='utf-8', newline='\n') as f:
            f.write(javascript(data))
        print(f'{len(data["translations"])} translations written to {language}.js')
    data = load('de')
    with open(os.path.join(L10N, 'de_DE.js'), 'w', encoding='utf-8', newline='\n') as f:
        f.write(javascript(data))
    with open(os.path.join(L10N, 'de_DE.json'), 'w', encoding='utf-8', newline='\n') as f:
        json.dump(data, f, ensure_ascii=False, indent=4)
        f.write('\n')
    print('de_DE.json and de_DE.js written from de.json')
    return 0


if __name__ == '__main__':
    command = sys.argv[1] if len(sys.argv) > 1 else 'check'
    sys.exit({'check': check, 'sync': sync}[command]())
