#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2026 Chris Funk
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Smoke test against the test station (:8082). Copies the inner script and
# the fixtures it needs into the container and runs it there.
#
# Usage (from Windows; never run two smokes at the same time):
#   wsl -d Ubuntu -- bash scripts/station/smoke_teststation.sh   (from the repository root)
#
# The last line is the verdict ("smoke: all checks passed"); read that, exit
# codes that travel back through wsl.exe are not reliable.

set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
CONTAINER="${CONTAINER:-nextcloud-test-app}"
STAGE=/tmp/erl-smoke

rm -rf "$STAGE"
mkdir -p "$STAGE/fixtures"
cp "$ROOT/scripts/station/smoke-inner.sh" "$STAGE/smoke-inner.sh"
cp "$ROOT/tests/fixtures/ubl/01.01a-INVOICE_ubl.xml" \
   "$ROOT/tests/fixtures/ubl/maxRechnung_creditnote.xml" \
   "$ROOT/tests/fixtures/cii/01.01a-INVOICE_uncefact.xml" \
   "$ROOT/tests/fixtures/pdf/factur-x-en16931.pdf" \
   "$ROOT/tests/fixtures/pdf/zugferd1.pdf" \
   "$STAGE/fixtures/"

docker exec "$CONTAINER" rm -rf "$STAGE"
docker cp "$STAGE" "$CONTAINER:$STAGE" > /dev/null
docker exec "$CONTAINER" sh "$STAGE/smoke-inner.sh"
docker exec "$CONTAINER" rm -rf "$STAGE"
