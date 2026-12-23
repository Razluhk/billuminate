#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2026 Chris Funk
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Runs the PHP test suite inside the Nextcloud test container, with the PHP
# that the app meets there. Copies tests/ and the app's lib/ and l10n/ (plus
# composer/ once it exists) into the container and runs tests/php/run.php there.
#
# Usage (from the repository root, on Windows through WSL):
#   wsl -d Ubuntu -- bash scripts/station/test-in-container.sh [filter]
#
# The last line of the output is the verdict ("all N checks passed" or
# "N of M check(s) failed"); read that, since exit codes that travel back
# through wsl.exe are not reliable.

set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
CONTAINER="${CONTAINER:-nextcloud-test-app}"
# Two runs at the same time need separate directories: set ERL_TEST_DIR to
# give this run its own (used for the copy in WSL and inside the container).
STAGE="${ERL_TEST_DIR:-/tmp/erl-test}"
TARGET="$STAGE"

rm -rf "$STAGE"
mkdir -p "$STAGE/zirpi"
cp -r "$ROOT/tests" "$STAGE/tests"
cp -r "$ROOT/zirpi/lib" "$STAGE/zirpi/lib"
cp -r "$ROOT/zirpi/l10n" "$STAGE/zirpi/l10n"
if [ -d "$ROOT/zirpi/composer" ]; then
    cp -r "$ROOT/zirpi/composer" "$STAGE/zirpi/composer"
fi

docker exec "$CONTAINER" rm -rf "$TARGET"
docker cp "$STAGE" "$CONTAINER:$TARGET" > /dev/null
docker exec -e ERL_GOLDEN_FILTER="${ERL_GOLDEN_FILTER:-}" -e ERL_GOLDEN_VERBOSE="${ERL_GOLDEN_VERBOSE:-}" "$CONTAINER" php "$TARGET/tests/php/run.php" "$@"
