#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2026 Razluhk
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Deploys the filestead_invoices app to the local test station (:8082).
#
# Usage (from Windows):
#   wsl -d Ubuntu -- bash /mnt/f/Programme/filestead-invoices/scripts/deploy-station.sh
#
# Copies the runtime parts of the app (include list, as in the store package)
# to custom_apps, enables it, runs the upgrade when the version changed and
# reloads Apache. The graceful reload is not optional: after docker cp, Apache
# keeps serving opcached files for up to 60 s, and a request in that window
# freezes the old route list for an hour. Raise <version> in info.xml before
# deploying a new route, Nextcloud caches routes per app version.

set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
APP=filestead_invoices
CONTAINER="${CONTAINER:-nextcloud-test-app}"
STAGE=/tmp/erl-deploy
TARGET=/var/www/html/custom_apps/$APP

occ() {
    docker exec -u www-data "$CONTAINER" php occ "$@"
}

rm -rf "$STAGE"
mkdir -p "$STAGE/$APP"
for PART in appinfo lib l10n js css img; do
    if [ -e "$ROOT/$APP/$PART" ]; then
        cp -r "$ROOT/$APP/$PART" "$STAGE/$APP/$PART"
    fi
done

docker exec "$CONTAINER" rm -rf "$TARGET"
docker cp "$STAGE/$APP" "$CONTAINER:$TARGET" > /dev/null
docker exec "$CONTAINER" chown -R www-data:www-data "$TARGET"

# docker cp from /mnt/f has lost files silently before (tar readdirent errors
# after a wsl --shutdown); the app would then run half-copied.
WANT_FILES=$(find "$STAGE/$APP" -type f | wc -l)
GOT_FILES=$(docker exec "$CONTAINER" sh -c "find $TARGET -type f | wc -l")
if [ "$WANT_FILES" != "$GOT_FILES" ]; then
    echo "ERROR: copied $GOT_FILES of $WANT_FILES files, deploy again" >&2
    exit 1
fi

occ app:enable "$APP"
if occ status --output=json | grep -q '"needsDbUpgrade":true'; then
    occ upgrade
fi
if occ status --output=json | grep -q '"maintenance":true'; then
    echo "ERROR: instance is in maintenance mode after the deploy" >&2
    exit 1
fi

docker exec "$CONTAINER" apachectl -k graceful

WANT=$(sed -n 's/.*<version>\([^<]*\)<\/version>.*/\1/p' "$ROOT/$APP/appinfo/info.xml" | head -n 1)
GOT=$(occ app:list --enabled --output=json | grep -o "\"$APP\":\"[^\"]*\"" | cut -d'"' -f4 || true)
echo "deployed $APP: info.xml $WANT, enabled $GOT"
if [ "$WANT" != "$GOT" ]; then
    echo "ERROR: enabled version differs from info.xml" >&2
    exit 1
fi
