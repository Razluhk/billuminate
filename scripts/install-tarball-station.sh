#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2026 Razluhk
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Installs the app on the test station FROM THE STORE TARBALL, the way an
# administrator would: the previous installation is removed completely
# (occ app:remove drops code and app config), the tarball is unpacked into
# custom_apps, and the app is enabled again. Proves that the package carries
# everything it needs and nothing of the development tree.
#
# Usage (from Windows):
#   wsl -d Ubuntu -- bash /mnt/f/Programme/filestead-invoices/scripts/install-tarball-station.sh [dist/filestead_invoices-<version>.tar.gz]

set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
APP=filestead_invoices
CONTAINER="${CONTAINER:-nextcloud-test-app}"
VERSION=$(sed -n 's/.*<version>\([^<]*\)<\/version>.*/\1/p' "$ROOT/$APP/appinfo/info.xml" | head -n 1)
TARBALL="${1:-$ROOT/dist/$APP-$VERSION.tar.gz}"
case "$TARBALL" in /*) ;; *) TARBALL="$ROOT/$TARBALL" ;; esac

occ() {
    docker exec -u www-data "$CONTAINER" php occ "$@"
}

[ -f "$TARBALL" ] || { echo "ERROR: $TARBALL not found (scripts/package_appstore.sh)" >&2; exit 1; }

occ app:remove "$APP" || true
docker exec "$CONTAINER" test ! -e "/var/www/html/custom_apps/$APP" || { echo "ERROR: app directory still present after app:remove" >&2; exit 1; }

docker cp "$TARBALL" "$CONTAINER:/tmp/$APP.tar.gz" > /dev/null
docker exec "$CONTAINER" tar -xzf "/tmp/$APP.tar.gz" -C /var/www/html/custom_apps
docker exec "$CONTAINER" rm -f "/tmp/$APP.tar.gz"
docker exec "$CONTAINER" chown -R www-data:www-data "/var/www/html/custom_apps/$APP"

occ app:enable "$APP"
if occ status --output=json | grep -q '"needsDbUpgrade":true'; then
    occ upgrade
fi
if occ status --output=json | grep -q '"maintenance":true'; then
    echo "ERROR: instance is in maintenance mode after the install" >&2
    exit 1
fi
docker exec "$CONTAINER" apachectl -k graceful

GOT=$(occ app:list --enabled --output=json | grep -o "\"$APP\":\"[^\"]*\"" | cut -d'"' -f4 || true)
echo "installed $APP from $(basename "$TARBALL"): enabled $GOT"
[ "$GOT" = "$VERSION" ] || { echo "ERROR: enabled version $GOT, expected $VERSION" >&2; exit 1; }
