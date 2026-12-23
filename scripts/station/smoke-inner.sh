#!/bin/sh
# SPDX-FileCopyrightText: 2026 Chris Funk
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Smoke test of the zirpi app, run INSIDE the Nextcloud container by
# scripts/station/smoke_teststation.sh, which copies this file and the fixtures to
# /tmp/erl-smoke first.
#
# Uploads invoices and non-invoices, requests the invoice page and the probe,
# checks status, headers and bodies, and removes every uploaded file again.

BASE="${SMOKE_BASE:-http://localhost}"
USER="${SMOKE_USER:-admin}"
PASS="${SMOKE_PASS:-admin}"
DIR=/tmp/erl-smoke
REMOTE="erl-smoke"
FAILURES=0

check() {
    if [ "$1" = "0" ]; then
        echo "ok   - $2"
    else
        echo "FAIL - $2"
        FAILURES=$((FAILURES + 1))
    fi
}
has() { printf '%s' "$1" | grep -qiF -- "$2" && echo 0 || echo 1; }
lacks() { printf '%s' "$1" | grep -qiF -- "$2" && echo 1 || echo 0; }
dav() { curl -s -u "$USER:$PASS" "$@"; }

cleanup() {
    dav -X DELETE "$BASE/remote.php/dav/files/$USER/$REMOTE" > /dev/null 2>&1 || true
}
trap cleanup EXIT
cleanup

# Test files: three invoices, one hybrid PDF, one old ZUGFeRD PDF, and things
# that must not be treated as invoices.
cp "$DIR/fixtures/01.01a-INVOICE_ubl.xml" "$DIR/ubl.xml"
cp "$DIR/fixtures/01.01a-INVOICE_uncefact.xml" "$DIR/cii.xml"
cp "$DIR/fixtures/maxRechnung_creditnote.xml" "$DIR/gutschrift.xml"
cp "$DIR/fixtures/factur-x-en16931.pdf" "$DIR/facturx.pdf"
cp "$DIR/fixtures/zugferd1.pdf" "$DIR/zugferd1.pdf"
printf '%s' '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>https://example.org/</loc></url></urlset>' > "$DIR/sitemap.xml"
printf '%s' '<?xml version="1.0"?><!DOCTYPE Invoice [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"><ID xmlns="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">&xxe;</ID></Invoice>' > "$DIR/xxe.xml"
sed 's#<cbc:ID>123456XX</cbc:ID>#<cbc:ID>\&lt;script\&gt;alert(1)\&lt;/script\&gt;</cbc:ID>#' "$DIR/ubl.xml" > "$DIR/hostile.xml"

dav -X MKCOL "$BASE/remote.php/dav/files/$USER/$REMOTE" > /dev/null
for NAME in ubl.xml cii.xml gutschrift.xml facturx.pdf zugferd1.pdf sitemap.xml xxe.xml hostile.xml; do
    dav -f -T "$DIR/$NAME" "$BASE/remote.php/dav/files/$USER/$REMOTE/$NAME" > /dev/null || echo "upload failed: $NAME"
done

fileid() {
    dav -X PROPFIND -H 'Depth: 0' -H 'Content-Type: application/xml' \
        --data '<?xml version="1.0"?><d:propfind xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns"><d:prop><oc:fileid/></d:prop></d:propfind>' \
        "$BASE/remote.php/dav/files/$USER/$REMOTE/$1" | sed -n 's/.*<oc:fileid>\([0-9]*\)<\/oc:fileid>.*/\1/p'
}
ID_UBL=$(fileid ubl.xml); ID_CII=$(fileid cii.xml); ID_GS=$(fileid gutschrift.xml)
ID_PDF=$(fileid facturx.pdf); ID_Z1=$(fileid zugferd1.pdf); ID_MAP=$(fileid sitemap.xml)
ID_XXE=$(fileid xxe.xml); ID_HOST=$(fileid hostile.xml)
check "$([ -n "$ID_UBL" ] && [ -n "$ID_PDF" ] && [ -n "$ID_HOST" ] && echo 0 || echo 1)" "file ids resolved ($ID_UBL $ID_CII $ID_GS $ID_PDF $ID_Z1 $ID_MAP $ID_XXE $ID_HOST)"

page() { curl -s -i -u "$USER:$PASS" "$BASE/apps/zirpi/document/$1?theme=${2:-light}"; }
status() { printf '%s' "$1" | head -n 1 | awk '{print $2}'; }

sandboxed() {
    check "$(has "$1" "content-security-policy: sandbox; default-src 'none'")" "$2: sandbox CSP without any allow token"
    check "$(has "$1" 'x-content-type-options: nosniff')" "$2: nosniff"
    check "$(lacks "$1" '<script')" "$2: no script element"
}

R=$(page "$ID_UBL")
check "$([ "$(status "$R")" = 200 ] && echo 0 || echo 1)" "UBL invoice: 200 ($(status "$R"))"
sandboxed "$R" "UBL invoice"
check "$(has "$R" '123456XX')" "UBL invoice: invoice number shown"
check "$(has "$R" 'id="lines"')" "UBL invoice: lines section"
check "$(lacks "$R" ' src=')" "UBL invoice: nothing is loaded (no src attribute)"
check "$(lacks "$R" 'href="http')" "UBL invoice: no link out of the page"
ETAG=$(printf '%s' "$R" | sed -n 's/^[Ee][Tt][Aa][Gg]: *\(.*\)\r*$/\1/p' | tr -d '\r')
R304=$(curl -s -i -u "$USER:$PASS" -H "If-None-Match: $ETAG" "$BASE/apps/zirpi/document/$ID_UBL?theme=light")
check "$([ "$(status "$R304")" = 304 ] && echo 0 || echo 1)" "unchanged file answers 304 ($(status "$R304"))"

R=$(page "$ID_CII" dark)
check "$([ "$(status "$R")" = 200 ] && echo 0 || echo 1)" "CII invoice: 200"
check "$(has "$R" 'class="dark"')" "CII invoice: dark theme"
sandboxed "$R" "CII invoice"

R=$(page "$ID_GS")
check "$([ "$(status "$R")" = 200 ] && echo 0 || echo 1)" "UBL credit note: 200"

R=$(page "$ID_PDF")
check "$([ "$(status "$R")" = 200 ] && echo 0 || echo 1)" "Factur-X PDF: 200 ($(status "$R"))"
check "$(has "$R" 'factur-x.xml')" "Factur-X PDF: banner names the attachment"
sandboxed "$R" "Factur-X PDF"

for CASE in "$ID_Z1:old_format:ZUGFeRD 1.0 PDF" "$ID_MAP:not_invoice:sitemap" "$ID_XXE:doctype:DOCTYPE"; do
    ID=${CASE%%:*}; REST=${CASE#*:}; REASON=${REST%%:*}; LABEL=${REST#*:}
    R=$(page "$ID")
    check "$([ "$(status "$R")" = 200 ] && echo 0 || echo 1)" "$LABEL: refusal page answers 200 ($(status "$R"))"
    check "$(has "$R" "x-erechnung-refusal: $REASON")" "$LABEL: refusal reason $REASON in the header"
    sandboxed "$R" "$LABEL"
    check "$(lacks "$R" 'root:')" "$LABEL: no file content leaked"
done

R=$(page "$ID_HOST")
check "$([ "$(status "$R")" = 200 ] && echo 0 || echo 1)" "hostile invoice number: 200"
check "$(has "$R" '&lt;script&gt;alert(1)&lt;/script&gt;')" "hostile invoice number shown as text"
sandboxed "$R" "hostile invoice"

R=$(page 999999999)
check "$([ "$(status "$R")" = 404 ] && echo 0 || echo 1)" "unknown file id: 404 ($(status "$R"))"
sandboxed "$R" "unknown file id"
R=$(curl -s -i "$BASE/apps/zirpi/document/$ID_UBL")
check "$([ "$(status "$R")" != 200 ] && echo 0 || echo 1)" "without login: no page ($(status "$R"))"

P=$(curl -s -u "$USER:$PASS" -H 'Accept: application/json' -H 'OCS-APIRequest: true' "$BASE/apps/zirpi/probe?ids=$ID_UBL,$ID_CII,$ID_GS,$ID_PDF,$ID_Z1,$ID_MAP,$ID_XXE,999999999")
echo "probe: $P"
check "$(has "$P" "\"$ID_UBL\":\"ubl-invoice\"")" "probe: UBL invoice"
check "$(has "$P" "\"$ID_CII\":\"cii\"")" "probe: CII"
check "$(has "$P" "\"$ID_GS\":\"ubl-creditnote\"")" "probe: credit note"
check "$(has "$P" "\"$ID_PDF\":\"cii\"")" "probe: Factur-X PDF"
check "$(has "$P" "\"$ID_Z1\":\"zugferd1\"")" "probe: ZUGFeRD 1.0 PDF"
check "$(has "$P" "\"$ID_MAP\":\"none\"")" "probe: sitemap is none"
check "$(has "$P" "\"$ID_XXE\":\"none\"")" "probe: DOCTYPE is none"
check "$(lacks "$P" '999999999')" "probe: unknown id left out"
P=$(curl -s -u "$USER:$PASS" -H "Accept: application/json" "$BASE/apps/zirpi/probe?ids=$ID_UBL")
check "$(has "$P" "CSRF check failed")" "probe: keeps its CSRF check for requests without token"

T=$(curl -s -u "$USER:$PASS" -H 'Accept: application/json' -H 'OCS-APIRequest: true' "$BASE/apps/zirpi/document/$ID_UBL/summary")
check "$(has "$T" '"table":')" "summary: brings the table of the one invoice"
T=$(curl -s -u "$USER:$PASS" -H 'Accept: application/json' -H 'OCS-APIRequest: true' "$BASE/apps/zirpi/table?ids=$ID_UBL,$ID_GS,$ID_PDF,$ID_Z1,$ID_MAP,$ID_XXE")
check "$(has "$T" '123456XX')" "table: UBL invoice"
check "$(has "$T" 'gutschrift.xml')" "table: credit note"
check "$(has "$T" 'facturx.pdf')" "table: Factur-X PDF"
check "$(has "$T" 'zugferd1.pdf')" "table: an old format has a line with the reason"
check "$(lacks "$T" 'sitemap.xml')" "table: a file without an invoice is left out"
check "$(has "$T" '"skipped":1')" "table: and counted"
check "$(lacks "$T" 'root:')" "table: no entity is resolved"
T=$(curl -s -u "$USER:$PASS" -H "Accept: application/json" "$BASE/apps/zirpi/table?ids=$ID_UBL")
check "$(has "$T" "CSRF check failed")" "table: keeps its CSRF check for requests without token"
T=$(curl -s -o /dev/null -w '%{http_code}' -H 'OCS-APIRequest: true' -H 'Accept: application/json' "$BASE/apps/zirpi/table?ids=$ID_UBL")
check "$([ "$T" = 401 ] && echo 0 || echo 1)" "table: nothing without login ($T)"

# PDFs built to exhaust memory or time must come back as an ordinary answer.
# (An 8 KB cross-reference stream that inflates to 8 MB and 4000 nested arrays
# in an object stream each killed the PHP process with the PDF library this
# app used before it had its own reader.)
php -r '
$z = gzcompress(str_repeat("\0", 8 * 1048576), 9);
$p = "%PDF-1.7\n1 0 obj\n<< /Type /XRef /W [1 1 1] /Size 2 /Root 2 0 R /Filter /FlateDecode /Length " . strlen($z) . " >>\nstream\n" . $z . "\nendstream\nendobj\n2 0 obj << /Type /Catalog /Names << /EmbeddedFiles 3 0 R >> >> endobj\nstartxref\n9\n%%EOF\n";
file_put_contents($argv[1] . "/bomb-xref.pdf", $p);
$inner = gzcompress("1 0 " . str_repeat("[", 4000) . str_repeat("]", 4000), 9);
$head = "%PDF-1.7\n";
$o4 = "4 0 obj\n<< /Type /ObjStm /N 1 /First 4 /Filter /FlateDecode /Length " . strlen($inner) . " >>\nstream\n" . $inner . "\nendstream\nendobj\n";
$x = "5 0 obj\n<< /Type /XRef /W [1 2 1] /Size 6 /Index [1 1 4 2] /Root 1 0 R /Length 12 >>\nstream\n" . pack("CnC", 2, 4, 0) . pack("CnC", 1, strlen($head), 0) . pack("CnC", 1, strlen($head . $o4), 0) . "\nendstream\nendobj\n";
file_put_contents($argv[1] . "/bomb-nesting.pdf", $head . $o4 . $x . "startxref\n" . strlen($head . $o4) . "\n%%EOF\n");
' "$DIR"
for NAME in bomb-xref.pdf bomb-nesting.pdf; do
    dav -f -T "$DIR/$NAME" "$BASE/remote.php/dav/files/$USER/$REMOTE/$NAME" > /dev/null || echo "upload failed: $NAME"
done
ID_B1=$(fileid bomb-xref.pdf); ID_B2=$(fileid bomb-nesting.pdf)
P=$(curl -s -m 20 -w ' HTTP%{http_code} %{time_total}s' -u "$USER:$PASS" -H 'Accept: application/json' -H 'OCS-APIRequest: true' "$BASE/apps/zirpi/probe?ids=$ID_B1,$ID_B2,$ID_UBL")
echo "probe (hostile PDFs): $P"
check "$(has "$P" 'HTTP200')" "hostile PDFs: the probe answers"
check "$(has "$P" "\"$ID_B1\":\"none\"")" "hostile PDFs: inflated cross-reference stream is no invoice"
check "$(has "$P" "\"$ID_B2\":\"none\"")" "hostile PDFs: deeply nested object stream is no invoice"
check "$(has "$P" "\"$ID_UBL\":\"ubl-invoice\"")" "hostile PDFs: the invoice in the same request is still found"
for ID in "$ID_B1" "$ID_B2"; do
    R=$(page "$ID")
    check "$([ "$(status "$R")" = 200 ] && echo 0 || echo 1)" "hostile PDF $ID: the page is a refusal, not a server error ($(status "$R"))"
    check "$(has "$R" 'x-erechnung-refusal:')" "hostile PDF $ID: refusal header present"
done

# A file shared without permission to download it is neither offered nor shown
# to the recipient; the owner still sees it. Needs occ, so it only runs where
# the script may become the web server user.
GUEST="erl-smoke-guest"
# Random per run and never stored; the suffix satisfies password policies that
# ask for mixed character classes.
GUEST_PASS="$(head -c 18 /dev/urandom | base64 | tr -d '/+=')-aB3"
occ() { su -s /bin/sh www-data -c "cd /var/www/html && OC_PASS='$GUEST_PASS' php occ $*"; }
occ user:delete "$GUEST" > /dev/null 2>&1 || true
ADDED=$(occ user:add --password-from-env "$GUEST" 2>&1)
if printf '%s' "$ADDED" | grep -q 'created successfully'; then
    trap 'cleanup; occ user:delete "$GUEST" > /dev/null 2>&1 || true' EXIT
    share() {
        curl -s -u "$USER:$PASS" -H 'OCS-APIRequest: true' -X POST "$BASE/ocs/v2.php/apps/files_sharing/api/v1/shares?format=json" \
            --data-urlencode "path=/$REMOTE/$1" --data-urlencode 'shareType=0' --data-urlencode "shareWith=$GUEST" --data-urlencode 'permissions=1' "$@"
    }
    S1=$(share cii.xml --data-urlencode 'attributes=[{"scope":"permissions","key":"download","value":false}]')
    S2=$(share ubl.xml)
    check "$(has "$S1" '"statuscode":200')" "share without download permission created"
    check "$(has "$S2" '"statuscode":200')" "ordinary share created"
    guest() { curl -s -i -u "$GUEST:$GUEST_PASS" "$@"; }
    R=$(guest "$BASE/apps/zirpi/document/$ID_CII")
    check "$([ "$(status "$R")" = 403 ] && echo 0 || echo 1)" "no download permission: the recipient gets no page ($(status "$R"))"
    check "$(lacks "$R" '123456XX')" "no download permission: the invoice number is not in the answer"
    sandboxed "$R" "no download permission"
    R=$(guest "$BASE/apps/zirpi/document/$ID_UBL")
    check "$([ "$(status "$R")" = 200 ] && echo 0 || echo 1)" "ordinary share: the recipient sees the invoice ($(status "$R"))"
    P=$(curl -s -u "$GUEST:$GUEST_PASS" -H 'Accept: application/json' -H 'OCS-APIRequest: true' "$BASE/apps/zirpi/probe?ids=$ID_CII,$ID_UBL")
    echo "probe (recipient): $P"
    check "$(has "$P" "\"$ID_CII\":\"none\"")" "no download permission: the probe offers nothing to the recipient"
    check "$(has "$P" "\"$ID_UBL\":\"ubl-invoice\"")" "ordinary share: the probe offers the invoice to the recipient"
    P=$(curl -s -u "$USER:$PASS" -H 'Accept: application/json' -H 'OCS-APIRequest: true' "$BASE/apps/zirpi/probe?ids=$ID_CII")
    check "$(has "$P" "\"$ID_CII\":\"cii\"")" "no download permission: the owner is still offered the invoice"
else
    echo "skip - share checks (could not create the test account: $(printf '%s' "$ADDED" | tail -n 1))"
fi

# The script is loaded where the Viewer is loaded, not on every page. (Which
# pages load the Viewer depends on the other apps of the instance, so the rule
# checked is "never without the Viewer", plus the two fixed cases.)
R=$(curl -s "$BASE/login")
check "$(lacks "$R" 'zirpi/js/main')" "login page does not load the app script"
R=$(curl -s -u "$USER:$PASS" "$BASE/apps/files/")
check "$(has "$R" 'zirpi/js/main')" "Files loads the app script"
for PAGE in /settings/user /settings/user/security /apps/dashboard/; do
    R=$(curl -s -L -u "$USER:$PASS" "$BASE$PAGE")
    WITHOUT_VIEWER=$([ "$(has "$R" 'zirpi/js/main')" = 0 ] && [ "$(lacks "$R" 'viewer/js/viewer-main')" = 0 ] && echo 1 || echo 0)
    check "$WITHOUT_VIEWER" "$PAGE: the app script is not loaded without the Viewer"
done

echo
if [ "$FAILURES" = 0 ]; then echo "smoke: all checks passed"; else echo "smoke: $FAILURES check(s) failed"; fi
