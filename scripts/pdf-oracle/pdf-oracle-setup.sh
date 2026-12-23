#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2026 Chris Funk
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Development-time oracle for the PDF reader: installs smalot/pdfparser 2.12.5
# (the library the app used before it got its own bounded reader) into
# tools/pdf-oracle/vendor, with Composer run inside the Nextcloud test
# container (neither Windows nor WSL have a PHP with the needed extensions).
# The library is never part of the app; scripts/pdf-oracle/pdf-oracle-compare.sh runs it
# next to the app's reader over the corpus in tools/pdf-corpus.
#
# Usage:
#   wsl -d Ubuntu -- bash scripts/pdf-oracle/pdf-oracle-setup.sh
#
# The directory tools/pdf-oracle/old/ holds the app's former PdfExtractor
# (renamed namespace) and is kept as it is; this script only fills vendor/.

set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
ORACLE="$ROOT/tools/pdf-oracle"
CONTAINER="${CONTAINER:-nextcloud-test-app}"
# Own directories, so that this does not collide with scripts/composer-in-container.sh
# or with parallel runs; override ERL_ORACLE_DIR for a second copy.
WORK="${ERL_ORACLE_DIR:-/tmp/erl-pdf-oracle-composer}"
STAGE="${ERL_ORACLE_STAGE:-/tmp/erl-pdf-oracle-out}"

mkdir -p "$ORACLE"
docker exec "$CONTAINER" sh -c "test -f $WORK.phar || curl -fsSL -o $WORK.phar https://getcomposer.org/download/latest-stable/composer.phar"
docker exec "$CONTAINER" rm -rf "$WORK"
docker exec "$CONTAINER" mkdir -p "$WORK"
docker exec -w "$WORK" "$CONTAINER" php "$WORK.phar" --no-interaction require smalot/pdfparser:2.12.5 --no-progress

rm -rf "$STAGE"
mkdir -p "$STAGE"
docker cp "$CONTAINER:$WORK/vendor" "$STAGE/vendor" > /dev/null
rm -rf "$ORACLE/vendor"
cp -r "$STAGE/vendor" "$ORACLE/vendor"
echo "smalot/pdfparser installed in $ORACLE/vendor"
