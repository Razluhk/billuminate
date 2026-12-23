#!/usr/bin/env bash
#
# SPDX-FileCopyrightText: 2026 Chris Funk
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Builds the App Store tarball for the zirpi app.
#
# Packs by include list on purpose: an exclude list would one day forget a new
# development directory, an include list can only ever ship what is named here.
# Runtime needs exactly: app metadata, PHP code, translations, the built
# bundle with its licence file, styles, icon, the changelog and the licence
# texts. Fixtures, golden files, KoSIT sources and Saxon stay out.
#
# Usage: scripts/package_appstore.sh
# Output: dist/zirpi-<version>.tar.gz

set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
APP=zirpi

VERSION=$(sed -n 's/.*<version>\([^<]*\)<\/version>.*/\1/p' "$ROOT/$APP/appinfo/info.xml" | head -n 1)
if [ -z "$VERSION" ]; then
    echo "ERROR: could not read <version> from $APP/appinfo/info.xml" >&2
    exit 1
fi
PKG_VERSION=$(sed -n 's/.*"version": *"\([^"]*\)".*/\1/p' "$ROOT/$APP/package.json" | head -n 1)
if [ "$PKG_VERSION" != "$VERSION" ]; then
    echo "ERROR: package.json says $PKG_VERSION, info.xml says $VERSION" >&2
    exit 1
fi

# A bundle older than the sources would ship yesterday's frontend.
NEWEST_SRC=$(find "$ROOT/$APP/src" -type f -newer "$ROOT/$APP/js/main.js" | head -n 1 || true)
if [ -n "$NEWEST_SRC" ]; then
    echo "ERROR: js/main.js is older than $NEWEST_SRC - run 'npm run build' in $APP/ first" >&2
    exit 1
fi

# The generated mapping tables must not have been edited by hand: regenerate
# into a temporary directory and compare. The checked-in tables are never
# written here, so a hand edit stays in place for inspection.
if [ -d "$ROOT/tools/vis/xsl" ]; then
    TMP=$(mktemp -d)
    (cd "$ROOT" && ${PYTHON:-py -3.11} scripts/mapping/gen-mapping.py "$TMP" > /dev/null)
    if ! diff -r "$TMP" "$ROOT/$APP/lib/Reader/Mapping"; then
        echo "ERROR: lib/Reader/Mapping differs from scripts/mapping/gen-mapping.py output (diff above)" >&2
        rm -rf "$TMP"
        exit 1
    fi
    rm -rf "$TMP"
else
    echo "WARNING: tools/ missing, mapping tables not re-checked (scripts/mapping/fetch-sources.sh)" >&2
fi

# The store refuses a listing without these. Comments are stripped before
# looking: the placeholders in info.xml are commented out, and a plain search
# would find those and report a URL that is not actually declared.
# The placeholder comment spans several lines, so comments are removed as a
# whole, not line by line. Written as bytes: on Windows a plain print fails
# on the Polish letters of the description.
ACTIVE_INFO=$(${PYTHON:-py -3.11} -c "import re,sys; sys.stdout.buffer.write(re.sub(r'<!--.*?-->', '', open(sys.argv[1], encoding='utf-8').read(), flags=re.S).encode('utf-8'))" "$ROOT/$APP/appinfo/info.xml")
MISSING=""
for TAG in bugs repository screenshot; do
    printf '%s' "$ACTIVE_INFO" | grep -q "<$TAG" || MISSING="$MISSING $TAG"
done
if [ -n "$MISSING" ]; then
    echo "WARNING: info.xml declares no$MISSING - the App Store listing needs them" >&2
    echo "         (packing anyway: this build is not a store upload)" >&2
fi

mkdir -p "$ROOT/dist"
OUT="$ROOT/dist/$APP-$VERSION.tar.gz"

# The store shows the changelog section of the version being uploaded.
if ! grep -q "^## $VERSION\b" "$ROOT/$APP/CHANGELOG.md"; then
    echo "ERROR: $APP/CHANGELOG.md has no section for $VERSION" >&2
    exit 1
fi

# The guides name the archive in a command to paste.
for guide in "$ROOT"/docs/guide*.md; do
    if ! grep -q "$APP-$VERSION\.tar\.gz" "$guide"; then
        echo "ERROR: $guide does not name $APP-$VERSION.tar.gz" >&2
        exit 1
    fi
done

# Owner and group are fixed: the archive would otherwise carry the name of
# whoever built it into every installation.
# Reproducible: the same commit always gives the same bytes, so the App Store
# signature made for one build also holds for a rebuild. Order, times, owner,
# mode and the gzip header do not depend on the machine or the moment.
# The time is that of the last commit to the app itself, so a commit to the
# documents around it leaves the archive as it is. The modes are set, not taken
# over: a Windows drive in WSL reports every file as executable.
if [ "$(git -C "$ROOT" rev-parse --is-shallow-repository)" != false ]; then
    echo "ERROR: a shallow clone does not know the last commit to $APP/ - run 'git fetch --unshallow' first" >&2
    exit 1
fi
STAMP=$(git -C "$ROOT" log -1 --format=%ct -- "$APP")
tar --format=gnu --sort=name --mtime="@$STAMP" --owner=0 --group=0 --numeric-owner \
    --mode='a-x,u=rwX,go=rX' -cf - -C "$ROOT" \
    "$APP/appinfo" \
    "$APP/lib" \
    "$APP/l10n" \
    "$APP/js" \
    "$APP/css" \
    "$APP/img" \
    "$APP/LICENSES" \
    "$APP/CHANGELOG.md" \
    "$APP/COPYING" \
    "$APP/NOTICE" \
    | gzip -n -9 > "$OUT"

# What went in, so a stray file is seen at once.
FILES=$(tar -tzf "$OUT" | grep -v '/$' | wc -l)
if tar -tzf "$OUT" | grep -qE '(^|/)(tests|node_modules|src|fixtures|golden)/'; then
    echo "ERROR: development files in the tarball" >&2
    exit 1
fi

if tar -tvzf "$OUT" | grep -vE '^(drwxr-xr-x|-rw-r--r--) ' > /dev/null; then
    echo "ERROR: the modes in the tarball are not 755 for folders and 644 for files" >&2
    exit 1
fi

SIZE=$(du -h "$OUT" | cut -f1)
SHA=$(sha256sum "$OUT" | cut -d' ' -f1)
echo "packed $OUT ($SIZE, $FILES files, sha256 $SHA)"
echo
echo "Next steps (manual, once the certificate exists):"
echo "  openssl dgst -sha512 -sign ~/.nextcloud/certificates/$APP.key $OUT | openssl base64 -A"
echo "  -> paste tarball URL + signature into https://apps.nextcloud.com/developer/apps/releases/new"
