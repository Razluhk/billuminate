#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2026 Chris Funk
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Build the golden XR intermediate files with Saxon (XSLT 2.0) from the KoSIT
# stylesheets. The PHP reader is tested field by field against these files.
#
# Requires: java 11+ on PATH, Python 3.11 with pypdf and lxml (set PYTHON to
# the interpreter command, default "py -3.11"), and scripts/mapping/fetch-sources.sh
# run before (it fills tools/ with Saxon and the KoSIT stylesheets).
set -euo pipefail
PYTHON="${PYTHON:-py -3.11}"
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
T="$ROOT/tools"; F="$ROOT/tests/fixtures"; G="$ROOT/tests/golden"; mkdir -p "$G"
SAXON="$T/saxon.jar"; XSL="$T/vis/xsl"
ok=0; fail=0
run() { # $1 source xml, $2 stylesheet, $3 golden name
  if java -jar "$SAXON" -s:"$1" -xsl:"$2" -o:"$G/$3.xr.xml" 2>"$G/$3.err"; then rm -f "$G/$3.err"; ok=$((ok+1)); else fail=$((fail+1)); echo "FAILED $3"; fi
}
# Factur-X first: extract the embedded CII XML from the sample PDFs into the CII
# fixtures (dev-time only, Python pypdf), so the CII loop below covers them too.
# pypdf is the reference extractor here: it is independent of the PHP reader
# that the tests compare against these files.
# shellcheck disable=SC2086
$PYTHON - "$F/pdf" "$F/cii" <<'PY'
import sys, glob, os, pypdf
src, dst = sys.argv[1], sys.argv[2]
for p in sorted(glob.glob(os.path.join(src, '*.pdf'))):
    try:
        att = pypdf.PdfReader(p).attachments
    except Exception as e:
        print("PDF unreadable", os.path.basename(p), e); continue
    for name, parts in att.items():
        data = parts[0]
        if b'CrossIndustryInvoice' in data:
            out = os.path.join(dst, 'pdf_' + os.path.basename(p)[:-4] + '.xml')
            open(out, 'wb').write(data); print("extracted", os.path.basename(out))
        else:
            print("skipped (no EN 16931 CII):", os.path.basename(p), name)
PY
for x in "$F"/ubl/*.xml; do
  b=$(basename "$x" .xml)
  if grep -q '<CreditNote\|:CreditNote' "$x"; then run "$x" "$XSL/ubl-creditnote-xr.xsl" "$b"; else run "$x" "$XSL/ubl-invoice-xr.xsl" "$b"; fi
done
for x in "$F"/cii/*.xml; do run "$x" "$XSL/cii-xr.xsl" "$(basename "$x" .xml)"; done
echo "golden: $ok ok, $fail failed, folder $G"
