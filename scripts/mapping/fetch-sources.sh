#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2026 Chris Funk
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Download the development-time sources (not part of the app): KoSIT visualization
# and test suite, Saxon-HE, and the Mustangproject sample PDF the tests keep.
# Idempotent. The other sample PDFs in tests/fixtures/pdf are generated, not
# downloaded: scripts/mapping/make-sample-pdfs.py.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
T="$ROOT/tools"; mkdir -p "$T"
VIS_VER="2026-08-31"; XR_VER="3.0.2"
curl -fsSL -o "$T/vis.zip" "https://github.com/itplr-kosit/xrechnung-visualization/releases/download/v$VIS_VER/xrechnung-$XR_VER-visualization-$VIS_VER.zip"
curl -fsSL -o "$T/ts.zip"  "https://github.com/itplr-kosit/xrechnung-testsuite/releases/download/v$VIS_VER/xrechnung-$XR_VER-testsuite-$VIS_VER.zip"
curl -fsSL -o "$T/saxon.jar" "https://repo1.maven.org/maven2/net/sf/saxon/Saxon-HE/10.9/Saxon-HE-10.9.jar"
rm -rf "$T/vis" "$T/ts"; mkdir -p "$T/vis" "$T/ts"
(cd "$T/vis" && unzip -qo ../vis.zip); (cd "$T/ts" && unzip -qo ../ts.zip)
F="$ROOT/tests/fixtures"; mkdir -p "$F/ubl" "$F/cii" "$F/pdf"
# KoSIT instances: sort by root element, not by file name
# plus the visualization's own edge cases (UBL credit notes, wrong dates,
# nested sub invoice lines, embedded documents with whitespace).
for x in $(find "$T/ts/instances" "$T/vis/test/instances" -name "*.xml"); do
  if grep -q 'CrossIndustryInvoice' "$x"; then cp "$x" "$F/cii/"; else cp "$x" "$F/ubl/"; fi
done
# Pinned to a commit of Mustangproject, so that the download is reproducible
# (this file is Mustangproject's own sample, Apache-2.0).
MUSTANG_REV="ca392054e5f85d3b2120d4e30e082a6dc5de3c13"
curl -fsSL -o "$F/pdf/MustangBeispiel20221026.pdf" "https://raw.githubusercontent.com/ZUGFeRD/mustangproject/$MUSTANG_REV/library/src/test/resources/MustangBeispiel20221026.pdf"
echo "sources ready in $T and $F"
