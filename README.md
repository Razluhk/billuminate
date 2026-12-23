<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/logo-dark.svg">
  <img src="docs/logo.svg" alt="Zirpi" width="260" height="85">
</picture>

# Zirpi for Nextcloud

[![CI](https://github.com/Razluhk/zirpi/actions/workflows/ci.yml/badge.svg)](https://github.com/Razluhk/zirpi/actions/workflows/ci.yml)
[![Licence: AGPL-3.0-or-later](https://img.shields.io/badge/licence-AGPL--3.0--or--later-blue)](COPYING)
![Nextcloud 33 to 35](https://img.shields.io/badge/Nextcloud-33%20to%2035-0082c9)
![PHP 8.2 or newer](https://img.shields.io/badge/PHP-8.2%2B-777bb4)

**Click an e-invoice in Nextcloud and simply read it.** Zirpi understands the
common formats from all over Europe and needs no outside service for it.
It shows invoices, it does not validate them.

![An XRechnung in English: the amount due as a marked card with due date, discount and the calculation opened, seller and buyer side by side, then the lines](docs/screenshots/invoice-light.png)

| Country | Format | Read |
|---|---|---|
| Europe (EN 16931) | Peppol BIS Billing 3.0 | UBL 2.1 and UN/CEFACT CII D16B |
| Germany | XRechnung 3.0 | UBL and CII |
| Germany, France | ZUGFeRD 2 / Factur-X | the XML inside the PDF, every profile |
| Italy | FatturaPA 1.2 | also signed as `.xml.p7m`, several invoices per file |
| Poland | KSeF FA(3) | |
| Austria | ebInterface 6.1 | |
| Spain | Facturae 3.2, 3.2.1, 3.2.2 | also signed as `.xsig` |

The interface speaks English, German, French, Dutch, Spanish, Italian and
Polish. App id: `zirpi`. Up to version 1.5.0 the app was called
Billuminate (`billuminate`).

The name comes from the German word "zirpen", to chirp: the icon is an
invoice that became a small bird.

Guide for accounting and administrators: [English](docs/guide.md),
[German](docs/anleitung.md).

<details>
<summary>More screenshots</summary>

| | |
|---|---|
| ![The invoice in French](docs/screenshots/invoice-fr.png) | ![Payment details with a GiroCode](docs/screenshots/invoice-payment.png) |
| ![The same invoice in Nextcloud's dark theme](docs/screenshots/invoice-dark.png) | ![The invoice in German](docs/screenshots/invoice-de.png) |
| ![A Factur-X PDF at the left, the invoice data from inside it at the right](docs/screenshots/invoice-compare.png) | |

</details>

## Why I built it

Europe is switching to e-invoices, whether we like it or not. The EU agreed
on a common standard (EN 16931), and one country after another makes
e-invoices mandatory between businesses, each with its own dates and
exceptions.

Which means: the invoice in my inbox is suddenly an XML file. Open an
XRechnung in a text editor and you get a wall of tags. A ZUGFeRD PDF looks
friendlier, but its readable page is only a copy; the XML inside is the
invoice that counts.

I just wanted to click the file and read it. Right where my files already
are, in Nextcloud, without a subscription and without uploading my invoices
to somebody else's server. So I built that: first for myself, and now for
everyone who is in the same boat. That is Zirpi.

One thing it is not: tax or legal advice. And it does not archive anything,
so keep the original file.

## What it does

- At the top: invoice number with the format ("XRechnung 3.0") and dates, and
  the amount due as a card, marked like a highlighter; a click opens how it
  comes about (lines, allowances, charges, VAT, payments). The card also says
  when the amount is due ("Due in 4 days") and what an early payment discount
  saves until when. Credit notes get a green card. Seller and buyer follow side
  by side and open to address, identifiers and contact, then the lines;
  the section tabs stay in view while scrolling and mark where you are.
- Seller, buyer, invoice data, totals, VAT breakdown, payment details, notes,
  all lines including nested sub lines, supplements and the list of
  attachments. Fields of a national format without an EN 16931 term are
  listed under their own names.
- A GiroCode (EPC QR code) for a SEPA transfer in euro, only when the invoice
  asks for exactly that: no code for credit notes, self-billed invoices,
  instalments, an IBAN with a wrong check digit or a text longer than a
  transfer carries. One click selects the IBAN,
  the remittance information or the amount for copying. On a phone, which
  cannot scan its own screen, these values stand at the top of the payment
  part as large rows to copy, and the code is folded below them.
- "Fill in a transfer" opens payee, IBAN, BIC, amount and remittance
  information beside such an invoice; a click copies one of them, ready for the
  form of your bank. The IBAN comes without spaces, the amount without the
  currency.
- "Export CSV" below the invoice saves its main data as a table: number, dates,
  seller, order number, totals and bank details, ready for a spreadsheet. Select
  three or more invoices in Files and "Export invoice data (CSV)" puts them all
  into one table. A file that cannot be read has a line too, with the reason.
- No icon of its own in the app menu: Zirpi works inside Files. Open the folder
  and click an invoice.
- The action "Show e-invoice" appears only on files that actually contain an
  invoice. Other XML files keep opening as before. On an XML invoice it is the
  default click; a PDF keeps opening as a PDF and offers the invoice view as an
  additional action in the file menu, and the invoice view links back to the
  original PDF.
- Works on public share links, with the password and "hide download" of the
  share respected, in team folders, on external storage and with server-side
  encryption.
- "Compare with PDF" shows a hybrid invoice next to its PDF on a wide screen. The
  two are shown side by side, not checked against each other.
- "Copy summary" puts the invoice into a few lines of plain text for a mail or
  a ticket: kind and number, seller, dates and amount, without bank details.
- Payment terms in the machine form of the German rule BR-DE-18
  (`#SKONTO#TAGE=7#PROZENT=2.00#`) are shown as a readable line.
- Usable on a phone: the line table keeps number, item and net amount; a tap
  on the item opens quantity, unit price and VAT. A typical invoice shows all
  its lines on the first screen.
- Printing has its own A4 layout: title and amount due on one line, the totals
  right under the lines, payment details and GiroCode kept together, page
  numbers in the footer, from the second page on with the invoice number.
- Light, dark and the two high contrast themes follow Nextcloud.
- In English, German, French, Dutch, Spanish, Italian and Polish, with the
  number and date formats of each language.

## What it does not do

- It displays, it does not validate, and it does not verify the signature of a
  signed file. The app does not check an invoice against
  the XRechnung or EN 16931 rules; use the [KoSIT validator](https://github.com/itplr-kosit/validator)
  for that, or the Nextcloud app [INValidator](https://apps.nextcloud.com/apps/inv_validator)
  if you want a check inside Nextcloud.
- ZUGFeRD 1.0 (2014) is recognised and named, but not displayed.
- Attachments are listed, not offered for download.
- It does not write or send invoices.
- From the ZUGFeRD / Factur-X profile EXTENDED it shows the part that EN 16931
  defines; the profiles MINIMUM and BASIC WL carry no lines, and the page says
  so.
- Limits: XML up to 20 MB and 250 000 elements, PDF up to 50 MB, a FatturaPA
  or Facturae file with up to 50 invoices; the page shows up to 5000 lines.
- A file shared without permission to download it is not shown. The action
  is offered on your own files and on public share links (with the link's
  password, if it has one), not in the trash bin.
- Keyboard: once you have clicked into the invoice, Escape no longer closes
  the viewer, because the invoice page runs in a sandboxed frame without
  scripts and cannot pass the key on. Press Tab to leave the frame (the close
  button of the viewer is reachable from there) or click outside the invoice.

## Privacy and record keeping

- The app only reads. It never changes, moves or converts a file, so the
  original invoice stays exactly as it was received.
- It stores no invoice content: no database tables, no settings, no copies.
  It caches only which format a file has (per file version, for 7 days).
  Your browser keeps one choice: whether X-ray is on.
- It sends no invoice data to outside services: no analytics, no network access
  of its own. Who gets to see a file, for example through a public link or on
  external storage, is up to your Nextcloud.
- Errors are logged with the file ID and the kind of error, never with the
  content of the invoice.

**Germany (GoBD and data protection):** Zirpi is a reading aid. Keeping
invoices as the GoBD rules require stays the job of your archive; the app
replaces neither the archive nor a validation. The app itself passes no data
to third parties.

**France (role next to the approved platform):** Zirpi only displays an
e-invoice that you have already received. It does not replace your approved
platform (*plateforme agréée*, PA): it sends no life cycle status, does not
validate the invoice and does not archive it.

## Requirements

- Nextcloud 33 to 35 with the Viewer app enabled (it is part of Nextcloud and
  on by default)
- PHP 8.2 or newer

No Java, no external service, no network access: the invoice is read by PHP
on your own server.

## Installation

From the Nextcloud App Store: in Nextcloud open Apps, search for
"Zirpi", then download and enable it.

Without the App Store: download `zirpi-<version>.tar.gz` from the
[releases](https://github.com/Razluhk/zirpi/releases), unpack it into the
`custom_apps` directory of your Nextcloud and enable the app:

```
occ app:enable zirpi
```

The `zirpi` folder of this repository is the complete app as well,
including the built script, so a copy of it works the same way.

### Coming from Billuminate

Up to version 1.5.0 the app was called Billuminate. For Nextcloud, Zirpi is a
different app, so it does not replace the old one by itself. Remove that first,
or both open your invoices:

```
occ app:remove billuminate
occ app:enable zirpi
```

There is nothing to move: neither of them stores settings or data on the server.

## How it treats untrusted files

An invoice comes from outside, so I treat it as hostile input.

- The XML is parsed without loading external entities; a document with a
  DOCTYPE is refused.
- The page is built on the server. Every value is escaped, the page contains
  no script and loads nothing from the network.
- It is shown in a sandboxed frame without any permission
  (`Content-Security-Policy: sandbox; default-src 'none'`, among other
  directives), so it has no access to your Nextcloud session.
- The embedded invoice is taken out of a PDF by a small reader of this app,
  not by a PDF library. It follows only the path from the document catalog to
  the embedded files and has fixed limits for sizes, nesting and the amount of
  work, so the cost of reading a PDF depends on that path and not on what
  else the file contains. At most 64 MB are ever decompressed per file. A file
  beyond a limit is refused.
- An XML invoice may have at most 250 000 elements; reading is linear in its
  size.

The tests in `tests/php/PdfHostileTest.php` feed the PDF reader files built to
exhaust memory or time, and several hundred damaged copies of real PDFs.

## How the reader is tested

I did not write the field mapping by hand. `scripts/mapping/gen-mapping.py` translates
the templates of the official KoSIT visualization stylesheets into PHP tables
(`zirpi/lib/Reader/Mapping/`). The KoSIT stylesheets themselves need
XSLT 2.0 and Java; they run only at development time, to produce reference
files. The PHP reader then has to return, field by field, the same values as
the KoSIT stylesheets for 106 sample invoices (`tests/golden/`): 100 published
by KoSIT, one by Mustangproject and five generated for this app.

Where the KoSIT mapping itself is unhelpful for a reader (a subject code
written in front of a note, the invoiced object listed again as an
attachment, a field that occurs twice), I correct it in the display;
the tests for that are in `tests/php/RendererTest.php`.

I compared the PDF reader with the library it replaced
(smalot/pdfparser) and with pypdf over 248 public sample PDFs: every invoice
the library found, the reader finds too, with the same bytes apart from one
trailing line break that the library adds. `scripts/pdf-oracle/pdf-oracle-compare.sh`
repeats that comparison; the corpus is not part of this repository.

ZUGFeRD 2.6 / Factur-X 1.10 (valid from 4 January 2027): I ran all example
files of the German package (130 files: 65 invoices as XML and PDF, profiles
MINIMUM to EXTENDED and XRechnung) and of the French package (90 files:
EN 16931 and EXTENDED, including sub-lines, several sellers and netting)
through the app. They are read and displayed without error, with the same
key facts from the XML and the PDF. `scripts/check-sample-package.php` repeats the check against an
unpacked package; the packages are not part of this repository (terms of use
of FeRD and FNFE-MPE).

FatturaPA (Italy): the assignment follows the official table of the Agenzia
delle Entrate (Technical Rules for European Invoicing). I read the six
official example files and compare them with the official stylesheets locally:
every value the reader takes over appears in the text the official
stylesheet makes of the same file (`scripts/check-fatturapa-stylesheet.php`).
Their publisher reserves all rights, so they are not part of this
repository; the tests use invented invoices that are valid against the
official schemas, signed copies included (`tests/fixtures/fatturapa/`).

KSeF (Poland, FA(3)): all 26 example invoices of the Polish Ministry of
Finance are read and displayed; the same script checks them from a folder
named `przyklady`. FA(3) is no syntax of EN 16931 and there is no official
table between the two, so the assignment of fields is my own; it is described
in `zirpi/lib/Reader/KsefReader.php`. The tests use an invented invoice
that is valid against the official schema (`tests/fixtures/ksef/`).

ebInterface 6.1 (Austria) and Facturae 3.2.2 (Spain): no official binding to
EN 16931 exists either; the assignment is described in
`zirpi/lib/Reader/EbInterfaceReader.php` and `FacturaeReader.php`. The
five ebInterface examples of the official repository are read and displayed
(they carry no licence and are not part of this repository); for Facturae no
official examples are published. The tests use invented invoices that are
valid against the official schemas (`tests/fixtures/ebinterface/`,
`tests/fixtures/facturae/`).

## Development

The app is in `zirpi/`, tests and tooling around it.

```
cd zirpi
npm ci
npm test
npm run build
```

The PHP tests need PHP with the extensions `dom`, `xmlreader`, `mbstring` and
`zlib`, but no Nextcloud instance. Run them, like the commands below, from the
root folder of the repository (`cd ..` after the block above):

```
php tests/php/run.php
```

Static analysis (PHPStan level 9, against the Nextcloud 33 API) and lint
(ESLint with the Nextcloud configuration):

```
bash scripts/phpstan-deps.sh
php -d memory_limit=1G tools/phpstan/phpstan.phar analyse
cd zirpi && npm run lint
```

The shell scripts in `scripts/` are my own tooling. They expect a
Nextcloud Docker container named `nextcloud-test-app` (override with
`CONTAINER=...`) and run the PHP tests, a deployment and a smoke test inside
it. `scripts/package_appstore.sh` builds the release archive into `dist/`.

To rebuild the reference files after a new KoSIT release:
`scripts/mapping/fetch-sources.sh`, `scripts/mapping/make-golden.sh`, `scripts/mapping/gen-mapping.py`.
The sample PDFs are generated by `scripts/mapping/make-sample-pdfs.py`. These tools
need Java 11 or newer and Python 3.11 with lxml, pypdf, drafthorse, reportlab
and pikepdf; set `PYTHON` if your interpreter is not `py -3.11`.

## Feedback

If an invoice is displayed wrongly or not at all, please tell me in the
[issue tracker](https://github.com/Razluhk/zirpi/issues). Do not
attach a real invoice: remove names, addresses and bank details first, or
describe which field is affected.

Security problems do not belong in the public tracker; see
[SECURITY.md](SECURITY.md).

## Who is behind it

Just me. I am one developer, and Zirpi is what I do in my free time. I built
it for my own invoices first and put it out here so nobody has to build it
again. It is my first larger open-source project, so tell me what is broken:
questions and problems go to the issue tracker. I answer as time allows and
cannot promise a response time.

I work with AI coding assistants. I review and test what goes into a release,
and the tests in this repository are how you can check that yourself.

## Licence and sources

Copyright 2026 Razluhk. Licensed under the GNU Affero General Public
License v3.0 or later, see [COPYING](COPYING). Contributions come with a
licence grant that also lets me offer the app under other terms;
see [CONTRIBUTING.md](CONTRIBUTING.md#licence).

Third-party material is listed in [zirpi/NOTICE](zirpi/NOTICE):
the field mapping is derived from the KoSIT
[xrechnung-visualization](https://github.com/itplr-kosit/xrechnung-visualization)
(Apache-2.0), and the JavaScript bundle contains libraries of Nextcloud and
others. The sample invoices in `tests/fixtures/` come from the KoSIT
[xrechnung-testsuite](https://github.com/itplr-kosit/xrechnung-testsuite) and
from [Mustangproject](https://github.com/ZUGFeRD/mustangproject), both
Apache-2.0, or are generated for this app; see
[tests/fixtures/README.md](tests/fixtures/README.md).
