<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/readme/banner-dark.png">
  <img src="docs/readme/banner-light.png" alt="Zirpi: e-invoices you can actually read, right in your Nextcloud. A bird pulls a readable slip with the amount due out of an XML file">
</picture>

[![CI](https://github.com/Razluhk/zirpi/actions/workflows/ci.yml/badge.svg)](https://github.com/Razluhk/zirpi/actions/workflows/ci.yml)
[![Licence: AGPL-3.0-or-later](https://img.shields.io/badge/licence-AGPL--3.0--or--later-blue)](COPYING)
![Nextcloud 33 to 35](https://img.shields.io/badge/Nextcloud-33%20to%2035-0082c9)
![PHP 8.2 or newer](https://img.shields.io/badge/PHP-8.2%2B-777bb4)

**Your invoice is an XML file now? Click it in Nextcloud and just read it.**
Zirpi knows the common e-invoice formats from all over Europe and needs no
outside service for it. It's made for reading, not for validating.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/readme/invoice-dark.png">
  <img src="docs/readme/invoice-light.png" alt="A Peppol invoice in Zirpi: the amount due on a card at the right, seller and buyer side by side, then the lines">
</picture>

## Open it, read it, pay it

<table>
<tr>
<td width="33%" valign="top">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/readme/amount-dark.png">
  <img src="docs/readme/amount-light.png" alt="The card with the amount due, the due date and the calculation">
</picture>

**How much, and until when?**<br>The amount due sits right at the top, with what you save by paying early. One click shows how it adds up.

</td>
<td width="33%" valign="top">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/readme/pay-dark.png">
  <img src="docs/readme/pay-light.png" alt="Payee, IBAN, BIC and amount, each marked as copied">
</picture>

**Time to pay?**<br>Click a line, paste it into your banking app. Or just scan the GiroCode.

</td>
<td width="33%" valign="top">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/readme/pdf-dark.png">
  <img src="docs/readme/pdf-light.png" alt="A PDF invoice at the left and the same invoice in Zirpi at the right">
</picture>

**Got a PDF with an invoice inside?**<br>See both side by side.

</td>
</tr>
</table>

- **An invoice you can actually read:** seller, buyer, lines, VAT and payment
  details, with the codes explained.
- **Need it in a spreadsheet?** Export one invoice as CSV, or select three or
  more in Files and get them all in one table.
- **Works where you are:** on your phone, on public share links, in dark mode
  and on paper.

## Invoices from all over Europe

| Country | Format |
|---|---|
| Belgium, and everywhere Peppol is used | Peppol BIS Billing 3.0 |
| Europe | other invoices after the standard EN 16931 (UBL, CII) |
| Germany | XRechnung 3.0 |
| Germany, France | ZUGFeRD 2 and Factur-X, the PDF with the invoice inside |
| Italy | FatturaPA 1.2, also signed (`.xml.p7m`) |
| Poland | KSeF FA(3) |
| Austria | ebInterface 6.1 |
| Spain | Facturae 3.2 to 3.2.2, also signed (`.xsig`) |

Yours is missing? [Tell me which one](https://github.com/Razluhk/zirpi/issues/new/choose).

Zirpi speaks seven languages: English, German, French, Dutch, Spanish,
Italian and Polish. And the name? "Zirpen" is German for "to chirp". The icon
is an invoice that turned into a little bird.

## Install Zirpi

1. Open **Apps** in Nextcloud as an administrator.
2. Search for **Zirpi** and hit **Download and enable**.
3. Go to **Files** and click an XML invoice. That's it, nothing to set up.

Invoice inside a PDF? Pick "Show e-invoice" in the menu of the file.

You need Nextcloud 33 to 35 and PHP 8.2 or newer (Nextcloud 35 itself wants
8.3).

Rather by hand, on the command line or with Docker? Or still on Billuminate,
as Zirpi was called up to 1.5.0? The guide walks you through it, in
[English](docs/guide.md#installing-zirpi),
[German](docs/guide.de.md#zirpi-installieren),
[French](docs/guide.fr.md#installer-zirpi),
[Spanish](docs/guide.es.md#instalar-zirpi) and
[Polish](docs/guide.pl.md#instalacja-zirpi).

## What Zirpi won't do

- **It only reads.** Your file stays exactly as you got it. Zirpi doesn't store
  what's in your invoices and doesn't send it to outside services.
- **It doesn't check.** Want to know if an invoice follows the rules? That's a
  job for the [KoSIT validator](https://github.com/itplr-kosit/validator) or the
  Nextcloud app [INValidator](https://apps.nextcloud.com/apps/inv_validator).
  Signatures aren't verified either.
- **It's no archive**, and no tax or legal advice. Keep the original file.

Limits, troubleshooting and all the rest are in the [guide](docs/guide.md).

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

## Something off?

An invoice looks wrong, or doesn't show up at all?
[Tell me](https://github.com/Razluhk/zirpi/issues/new/choose), but please never
attach a real one. Found a security hole? That goes into a private report, see
[SECURITY.md](SECURITY.md).

Curious what's inside, or want to help? [How it works](docs/how-it-works.md)
shows how Zirpi treats files it can't trust and how I test it,
[CONTRIBUTING.md](CONTRIBUTING.md) how to build it. I work with AI coding
assistants. I review and test what goes into a release, and the tests are how
you can check that yourself.

## Licence

Copyright 2026 Chris Funk (Razluhk), [AGPL-3.0-or-later](COPYING). The field
mapping comes from the KoSIT
[xrechnung-visualization](https://github.com/itplr-kosit/xrechnung-visualization)
(Apache-2.0); [zirpi/NOTICE](zirpi/NOTICE) lists all third-party material.
