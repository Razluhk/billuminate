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

## What you get

- **The amount due at a glance**, with the due date and what an early payment
  saves. One click shows how it adds up.
- **An invoice you can read:** seller, buyer, lines, VAT and payment details,
  with the codes explained.
- **Quick to pay:** scan the GiroCode with your banking app, or copy IBAN,
  amount and reference with one click each.
- **Invoice and PDF side by side**, for PDFs with an invoice inside.
- **Into a spreadsheet:** export one invoice as CSV, or select three or more
  in Files and get them all in one table.
- **Wherever you need it:** on your phone, on public share links, in dark mode
  and on paper.

**Compare with the PDF:** what people see at the left, what the file says at the
right.

![The PDF of an invoice at the left, the invoice data from inside it at the right](docs/screenshots/invoice-compare.png)

**Pay:** scan the code, or copy the values.

<img src="docs/screenshots/invoice-payment.png" alt="Payment details with a GiroCode" width="720">

## Which invoices it reads

| Country | Format |
|---|---|
| Europe | Peppol BIS Billing 3.0 and other EN 16931 invoices (UBL, CII) |
| Germany | XRechnung 3.0 |
| Germany, France | ZUGFeRD 2 and Factur-X, the PDF with the invoice inside |
| Italy | FatturaPA 1.2, also signed (`.xml.p7m`) |
| Poland | KSeF FA(3) |
| Austria | ebInterface 6.1 |
| Spain | Facturae 3.2 to 3.2.2, also signed (`.xsig`) |

Zirpi speaks seven languages: English, German, French, Dutch, Spanish,
Italian and Polish. The name comes from the German word "zirpen", to chirp:
the icon is an invoice that became a small bird.

## Install it

You need Nextcloud 33 to 35 and PHP 8.2 or newer. In Nextcloud open Apps,
search for "Zirpi" and enable it. There is nothing to set up.

Then open Files and click an XML invoice. For a PDF with an invoice inside,
choose "Show e-invoice" in the menu of the file.

<details>
<summary>Without the App Store, or coming from Billuminate</summary>

Download `zirpi-<version>.tar.gz` from the
[releases](https://github.com/Razluhk/zirpi/releases), unpack it into the
`custom_apps` directory of your Nextcloud and enable the app:

```
occ app:enable zirpi
```

Up to version 1.5.0 the app was called Billuminate. Remove that one first, or
both open your invoices. There are no settings or data to move:

```
occ app:remove billuminate
```

</details>

## Good to know

- **It only reads.** Your file stays exactly as it was received. Zirpi stores
  no invoice content and sends none to outside services.
- **It does not check.** Whether an invoice follows the rules is a job for the
  [KoSIT validator](https://github.com/itplr-kosit/validator) or the Nextcloud
  app [INValidator](https://apps.nextcloud.com/apps/inv_validator). Signatures
  are not verified either.
- **It is no archive**, and no tax or legal advice. Keep the original file.

Everything else, from limits to troubleshooting, is in the guide:
[English](docs/guide.md), [German](docs/anleitung.md).

## Why I built it

Europe is switching to e-invoices, whether we like it or not. Which means: the
invoice in my inbox is suddenly an XML file. Open it in a text editor and you
get a wall of tags.

I just wanted to click the file and read it. Right where my files already
are, in Nextcloud, without a subscription and without uploading my invoices
to somebody else's server. So I built that: first for myself, and now for
everyone who is in the same boat.

It is just me: one developer, and Zirpi is what I do in my free time. It is my
first larger open-source project, so tell me what is broken. I answer as time
allows.

## Feedback and code

Is an invoice displayed wrongly or not at all? Please tell me in the
[issue tracker](https://github.com/Razluhk/zirpi/issues), but never attach a
real invoice. Security problems go to a private report, see
[SECURITY.md](SECURITY.md).

Want to look inside or help? [How it works](docs/how-it-works.md) explains how
Zirpi treats untrusted files and how I test it, and
[CONTRIBUTING.md](CONTRIBUTING.md) how to build it. I work with AI coding
assistants; I review and test what goes into a release, and the tests are how
you can check that yourself.

## Licence

Copyright 2026 Razluhk, [AGPL-3.0-or-later](COPYING). The field mapping comes
from the KoSIT
[xrechnung-visualization](https://github.com/itplr-kosit/xrechnung-visualization)
(Apache-2.0); [zirpi/NOTICE](zirpi/NOTICE) lists all third-party material.
