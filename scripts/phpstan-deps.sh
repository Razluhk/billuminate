#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2026 Chris Funk
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Fetches what phpstan.neon needs into tools/phpstan (ignored by git):
# PHPStan itself, the Nextcloud public API (OCP) of the oldest supported
# Nextcloud and the PSR interfaces it uses. Fixed versions and a checksum,
# so a run here and in CI analyse against the same code.
#
#   bash scripts/phpstan-deps.sh
#   php tools/phpstan/phpstan.phar analyse
set -euo pipefail

PHPSTAN_VERSION=2.4.0
PHPSTAN_SHA256=1c11abdb3f030d51decea6c533be6d1f7145c672a06bb1213e466857c2a57b76
# nextcloud-deps/ocp, branch stable33 at the time of writing.
OCP_COMMIT=39d7eba9b2814e130d02f88915ce5336d7217ed0

cd "$(dirname "$0")/.."
dir=tools/phpstan
mkdir -p "$dir/psr"

if [ ! -f "$dir/phpstan.phar" ] || ! echo "$PHPSTAN_SHA256  $dir/phpstan.phar" | sha256sum -c --status; then
    curl -fsSL -o "$dir/phpstan.phar" "https://github.com/phpstan/phpstan/releases/download/$PHPSTAN_VERSION/phpstan.phar"
    echo "$PHPSTAN_SHA256  $dir/phpstan.phar" | sha256sum -c --status
fi

fetch() { # url, target folder name, archive top folder
    if [ ! -d "$2" ]; then
        tmp=$(mktemp -d)
        curl -fsSL -o "$tmp/a.zip" "$1"
        unzip -q "$tmp/a.zip" -d "$tmp"
        mv "$tmp/$3" "$2"
        rm -rf "$tmp"
    fi
}
# phpstan.neon names the folder without the commit, so the commit is kept in it.
if [ "$(cat "$dir/ocp-stable33/.commit" 2>/dev/null)" != "$OCP_COMMIT" ]; then
    rm -rf "$dir/ocp-stable33"
fi
fetch "https://github.com/nextcloud-deps/ocp/archive/$OCP_COMMIT.zip" "$dir/ocp-stable33" "ocp-$OCP_COMMIT"
echo "$OCP_COMMIT" > "$dir/ocp-stable33/.commit"
for pkg in log:3.0.2 container:2.0.2 event-dispatcher:1.0.0 clock:1.0.0; do
    name=${pkg%%:*}
    version=${pkg##*:}
    fetch "https://github.com/php-fig/$name/archive/refs/tags/$version.zip" "$dir/psr/$name-$version" "$name-$version"
done
echo "PHPStan $PHPSTAN_VERSION, OCP $OCP_COMMIT and PSR interfaces in $dir"
