#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2026 Razluhk
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Runs the app's own PDF reader and the library it replaced (smalot/pdfparser,
# wrapped as the app used it) over every PDF in tools/pdf-corpus and prints,
# per file, whether both found the same attachments with the same bytes.
# Development-time only: needs scripts/pdf-oracle/pdf-oracle-setup.sh run before, and a
# corpus in tools/pdf-corpus (git-ignored, never committed; see
# tests/fixtures/README.md for where its files come from).
#
# Usage (from Windows):
#   wsl -d Ubuntu -- bash scripts/pdf-oracle/pdf-oracle-compare.sh [name-filter]
#
# Statuses: IDENTICAL (same attachments, same invoice bytes), SAME-NO-INVOICE
# (both read it, neither finds an invoice), SAME-INVOICE-OTHER-LIST (same
# invoice, attachment lists differ), EQUAL-EXCEPT-TRAILING-WS (identical but for
# trailing whitespace, which the library keeps from before "endstream"), DIFFERENT, BOTH-REFUSED, OLD-REFUSED,
# NEW-REFUSED. The last lines are the counts.

set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
CONTAINER="${CONTAINER:-nextcloud-test-app}"
# Own directory in WSL and in the container, so that parallel runs do not collide.
STAGE="${ERL_PDF_COMPARE_DIR:-/tmp/erl-pdf-compare}"
FILTER="${1:-}"

for need in "$ROOT/tools/pdf-oracle/vendor/autoload.php" "$ROOT/tools/pdf-oracle/old/PdfExtractor.php" "$ROOT/tools/pdf-corpus"; do
    [ -e "$need" ] || { echo "missing $need (run scripts/pdf-oracle/pdf-oracle-setup.sh first, and fill tools/pdf-corpus)" >&2; exit 1; }
done

rm -rf "$STAGE"
mkdir -p "$STAGE/billuminate" "$STAGE/oracle"
cp -r "$ROOT/billuminate/lib" "$STAGE/billuminate/lib"
cp -r "$ROOT/tools/pdf-oracle/vendor" "$ROOT/tools/pdf-oracle/old" "$STAGE/oracle/"
cp "$ROOT/scripts/pdf-oracle/pdf-oracle-compare.php" "$STAGE/compare.php"
cp -r "$ROOT/tools/pdf-corpus" "$STAGE/corpus"

docker exec "$CONTAINER" rm -rf "$STAGE"
docker cp "$STAGE" "$CONTAINER:$STAGE" > /dev/null

# One PHP process per file: a fatal error in the library must not end the run.
docker exec -e FILTER="$FILTER" "$CONTAINER" bash -c '
    cd "'"$STAGE"'"
    find corpus -type f -iname "*.pdf" | sort | while read -r f; do
        case "$f" in *"$FILTER"*) ;; *) continue ;; esac
        out=$(php compare.php "'"$STAGE"'" "'"$STAGE"'/$f" 2>&1) || out=$(printf "CRASH\t%s\t%s" "$f" "$(echo "$out" | head -c 300 | tr "\n" " ")")
        printf "%s\n" "$out"
    done
' | tee "$STAGE/result.txt"

echo
echo "files:                  $(grep -c . "$STAGE/result.txt")"
for s in IDENTICAL SAME-NO-INVOICE SAME-INVOICE-OTHER-LIST EQUAL-EXCEPT-TRAILING-WS DIFFERENT BOTH-REFUSED OLD-REFUSED NEW-REFUSED CRASH; do
    echo "$(printf '%-24s' "$s:") $(grep -c "^$s	" "$STAGE/result.txt" || true)"
done
