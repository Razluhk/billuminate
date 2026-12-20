<!--
SPDX-FileCopyrightText: 2026 Razluhk
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# Scripts

Run them from the repository root.

## For everyone working on the app

| Script | What it does |
|---|---|
| `package_appstore.sh` | Builds the App Store archive into `dist/` from an include list, reproducibly. |
| `l10n.py` | `check` lists missing or unused translations, `sync` writes the `.js` files. |
| `phpstan-deps.sh` | Fetches PHPStan, the Nextcloud API (OCP) and the PSR interfaces into `tools/phpstan`. |
| `check-fatturapa-stylesheet.php` | Compares the FatturaPA reader with the official stylesheets of the Agenzia delle Entrate on a local folder (needs ext-xsl; the stylesheets are not in the repository). |
| `check-sample-package.php` | Reads every invoice of an official sample package (ZUGFeRD, Factur-X, KSeF, ...) and reports type, amounts, lines and GiroCode. |

`tests/layout/check.py` looks at the rendered page in a browser: words broken
by a squeezed column, sideways scrolling, and controls the tab bar covers, in
every language and at phone and tablet widths. It needs Playwright; its head
says how to run it. Run it after a change to the stylesheet or the markup.

## `mapping/`: the reference of the KoSIT

Rebuild the field mapping and the golden files after a new XRechnung
release. Need Java 11 or newer and Python 3.11 with lxml, pypdf, drafthorse
and reportlab.

| Script | What it does |
|---|---|
| `fetch-sources.sh` | Downloads the KoSIT visualization and test suite into `tools/`. |
| `gen-mapping.py` | Generates `waxbill/lib/Reader/Mapping/*.php` from the KoSIT stylesheets. |
| `make-golden.sh` | Generates `tests/golden/` with the KoSIT stylesheets. |
| `make-sample-pdfs.py` | Generates the hybrid sample PDFs in `tests/fixtures/`. |
| `field-list.py` | Writes `docs/fields.md`, the list of every field the golden files carry. |

## `pdf-oracle/`: the PDF reader against a library

Development only: compares the app's own PDF reader with an established
library on a corpus of PDFs. `pdf-oracle-setup.sh` first, then
`pdf-oracle-compare.sh`.

## `station/`: the author's test station

Deploy, package install and smoke test against a local Nextcloud test
container (`nextcloud-test-app`, override with `CONTAINER=...`). Written for
the author's setup; useful as an example of what is checked before a release.
