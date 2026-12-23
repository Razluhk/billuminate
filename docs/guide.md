# Zirpi guide

[Deutsch](guide.de.md), [Français](guide.fr.md), [Español](guide.es.md),
[Polski](guide.pl.md)

This guide has two parts: one for the people who read invoices (accounting,
purchasing), one for the people who run the Nextcloud.

## For accounting and purchasing

### Opening an invoice

Zirpi has no icon of its own in the app menu. Open **Files** and go to the
folder with the invoice.

- **XML invoice** (XRechnung, Peppol, FatturaPA, also signed as `.p7m`, KSeF, ebInterface, Facturae, also signed as `.xsig`):
  click the file in Files. The invoice opens in readable form. Peppol is also
  the format of the invoices between businesses in Belgium, mandatory there
  since 2026.
- **PDF with an embedded invoice** (ZUGFeRD 2, Factur-X): a click still opens
  the PDF. For the invoice view, open the file's menu (the three dots) and
  choose **Show e-invoice**.
- **Public share link:** someone without an account (your tax adviser, for
  example) opens the link. A link to a single XML invoice shows it right
  away, in a folder one click on it is enough. Links with "hide download"
  show no invoice content.
- The entry appears only on files that really contain an e-invoice. If it is
  missing, see "When something looks wrong".

### What you see

- **At the top:** the short name of the format (such as "XRechnung 3.0"),
  the invoice number, invoice date, due date and purchase order. On the
  right, the amount due as a card, marked with a highlighter stroke; a click
  on it opens how it comes about (lines, allowances, charges, VAT, payments),
  ending in the same stroke, and a second click closes it. The card also says
  when the amount is due ("Due in 4 days", "Overdue since ...") and what an
  early payment discount saves until when. For a credit note it
  only names the date of the credit ("Credit as of ..."): nothing to pay, so
  no countdown and no discount. The colour of the stroke says the same: red for
  overdue, green for a credit note.
- **Seller and buyer:** side by side with their names; a click opens address,
  identifiers and contact.
- **"Display only, not a validation":** next to the format; click it to see
  the file, syntax and specification the page was read from.
- **Tabs:** Lines, Totals & payment, More information and, when the invoice
  carries any, Attachments with their number stay in view while you scroll,
  with the file name on the right. The tab of the section you are reading is
  marked.
- **Copying:** one click selects the whole IBAN, the remittance information or
  the amount due, ready to copy into your banking app.
- **Original PDF:** for a PDF with an embedded invoice, the button below the
  invoice opens the PDF itself in the PDF viewer.
- **Compare with PDF:** on a screen at least 1200 pixels wide, and with
  Nextcloud's PDF viewer enabled, the PDF stands at
  the left and the invoice at the right. This way you see whether both say the
  same; the app does not check that for you. **Invoice only** leads back.
- **Lines:** every invoice line with quantity, unit price, VAT and net amount;
  descriptions, allowances and notes of a line open under it. On a phone the
  table shows number, item and net amount; a tap on the item opens the rest.
- **Totals & payment:** a list of sections that open and close: totals, VAT
  breakdown, payment details and notes start open; invoice data, allowances
  and charges on document level and third party payments start closed.
- **More information:** identifiers such as VAT ID, SIREN or Leitweg-ID, electronic
  addresses, delivery details and references.
- **Attachments:** documents the invoice refers to or carries. They are
  listed, not opened.

Codes appear with their meaning: "380 Commercial invoice", "S Standard rate",
"0002 SIREN". Dates and amounts appear the way your language writes them.

### Paying with the GiroCode

When the invoice asks for one clear credit transfer in euro, the payment
section shows a GiroCode (a QR code for SEPA transfers). Scan it with your
banking app:
payee, IBAN, amount and reference are filled in. **Always compare payee, IBAN
and amount with the invoice before you pay.** The app shows what the invoice
says; it cannot tell whether the invoice is genuine.

**Why do I see no GiroCode?** The app leaves it out rather than fill in
something wrong. It is missing when

- the document is a credit note or a self-billed invoice,
- nothing is to be paid, or it is unclear how much is left,
- the invoice is to be paid in instalments or has several due dates,
- the currency is not the euro,
- the invoice asks for another means of payment, such as direct debit or card,
- the IBAN is missing or its check digits are wrong,
- the payee or the remittance information is not clear,
- the remittance information is longer than a GiroCode allows. In that case
  **Fill in a transfer** is still there.

### Filling in a transfer by hand

Paying in online banking on the same computer? Click **Fill in a transfer**
below the invoice. Payee, IBAN, BIC, amount and remittance information stand
beside the invoice, one line each. A click copies the value, and a check mark
shows what you have already copied. The IBAN is copied without spaces, the
amount without the currency. The button appears only where the invoice asks for
a transfer, not for a credit note or a direct debit, for example. If the browser
does not allow copying (a Nextcloud without HTTPS), the value appears marked
below the invoice, ready to copy yourself.

Reading the invoice on the phone you pay with? There the payee, IBAN, amount
and remittance information stand as large rows at the top of the payment
section. Tap and hold a value, choose **Copy** and paste it into your banking
app; the IBAN is copied without spaces. The GiroCode is folded below, for
scanning with another device.

### Printing and X-ray

- **Print** prints the invoice on A4 with everything opened: title and amount
  due on one line, the totals right under the lines, payment details and
  GiroCode together, page numbers in the footer, from the second page on with
  the invoice number.
- **Copy summary** copies kind and number, seller, dates and amount as plain
  text, for a mail or a ticket. Bank details are left out. On a phone the button
  is called **Copy**.
- **X-ray** adds the numbers of the European standard to every field
  (BT-1 for the invoice number, BG-4 for the seller, ...). Useful when you
  talk to a supplier or to IT about one particular field.

### Taking invoices into a spreadsheet

Click **Export CSV** below an open invoice. Your browser saves a table with the
file, type, number, dates, seller with VAT ID, buyer, order number and other
references, currency, totals, amount due and the bank details.

For several invoices in one table, select them in Files. From three invoices on,
**Export invoice data (CSV)** appears at the top of the list, sometimes behind
the three dots there. The table has one line per invoice.

- XML invoices and PDFs with an invoice inside can be mixed. Files that hold no
  invoice are left out. A file that cannot be read, is empty or is too large has
  a line with its name and the reason in the last column. A message says how many
  invoices and files that were.
- More than 1,200 files take a few minutes: Nextcloud then pauses in between, and
  the export goes on by itself. A message shows how far it is.
- The table opens in Excel or LibreOffice with a double click when they are set
  to the same language as Nextcloud: decimal comma and semicolon, or decimal
  point and comma. Dates are written 2026-12-22 in every language.
- Amounts are those the invoice states. A credit note usually states them
  without a minus sign, so look at the column "Invoice type" before you add up.
- Bank details are given only where the invoice asks for one clear transfer, as
  with the GiroCode.
- With instalments the column "Due date" stays empty, so that no program pays the
  whole amount with the first one. Their dates are in the last column.
- Excel drops the leading zeros of a number like 00042 when it opens a table,
  and rounds numbers of more than 15 digits; the file has them in full. Import
  it as text with **Data > From Text/CSV** to keep them. A text that starts
  like a formula has an apostrophe in front.
- This is no DATEV format and no replacement for the original: an accounting
  program that reads e-invoices should get the XML or PDF file itself.

### What the app does not do

- It does not check an invoice against the rules. For that, use the
  INValidator app in Nextcloud or the KoSIT validator.
- It does not verify the signature of a signed file (`.p7m`, `.xsig`).
- It does not change, move or archive any file. Keep your archive as before.
- It does not open attachments.
- The ZUGFeRD / Factur-X profiles MINIMUM and BASIC WL carry no lines, and the
  page says so. From the profile EXTENDED it shows the part that EN 16931
  defines.

### When something looks wrong

**"Show e-invoice" is missing, or a click on the XML file opens the text
editor?** One of these is the reason:

- The file holds no e-invoice. Many PDF invoices are just a PDF, without the
  data inside.
- The format is not supported, or the file is damaged or an encrypted PDF.
- The file is too large: XML over 20 MB or PDF over 50 MB.
- The file was shared with you without permission to download it.
- The check has not got through yet, because the storage is slow or a very large
  folder was just opened. Wait a minute and reload the page.

If the invoice opens with a message instead:

| Message | What it means |
|---|---|
| The file contains no e-invoice in a format the app reads. | The file is not an e-invoice, or a format the app does not read. |
| This is a ZUGFeRD 1.0 invoice, an old format that is recognised but not displayed. | The old format from 2014. Ask the supplier for ZUGFeRD 2 or Factur-X. |
| The file is damaged or incomplete and cannot be read. | The file is broken. Ask the supplier to send it again. |
| For safety reasons this file is not displayed. | The file contains something e-invoices never need. Give it to your IT. |
| The file exceeds the size limit for display. | XML over 20 MB, PDF over 50 MB, or more than 50 invoices in one FatturaPA or Facturae file. |
| This file was shared without permission to download it. | Whoever shared it did not allow downloads, so the content is not shown. |

If an invoice is displayed wrongly, please report it in the
[issue tracker](https://github.com/Razluhk/zirpi/issues). **Do not
attach a real invoice:** describe which field is affected, or remove names,
addresses and bank details first.

## For administrators

### Installing Zirpi

You need Nextcloud 33 to 35, PHP 8.2 or newer (Nextcloud 35 itself asks for 8.3)
and the Viewer app, which comes with Nextcloud and is on by default. No database changes, no Java, no helper
programs, no cron job.

**From the App Store.** This way is the same on every Nextcloud:

1. Sign in as an administrator, click your picture at the top right and open
   **Apps**.
2. Search for "Zirpi" and click **Download and enable**.
3. Open **Files** and click an XML invoice. That is all, there is nothing to
   set up.

**On the command line.** In the folder of your Nextcloud, here on Debian or
Ubuntu:

```
cd /var/www/nextcloud
sudo -E -u www-data php occ app:install zirpi
```

The user is the one your web server runs as: `www-data` on Debian and Ubuntu,
`apache` on Fedora and CentOS, `http` on Arch, `wwwrun` on openSUSE.

**Without the App Store,** for a server that cannot reach it: download
`zirpi-1.7.0.tar.gz` from the
[releases](https://github.com/Razluhk/zirpi/releases) and unpack it into the
folder `apps`:

```
cd /var/www/nextcloud
sudo tar -xzf /tmp/zirpi-1.7.0.tar.gz -C apps
sudo chown -R www-data:www-data apps/zirpi
sudo -E -u www-data php occ app:enable zirpi
```

Do not skip the `chown` line: without it Nextcloud can neither update nor
remove the app later. If your `config.php` names a folder of its own for added
apps (`apps_paths`), use that one instead of `apps`.

**Without a command line,** on rented web space for example: unpack the archive
on your computer, upload the folder `zirpi` into the folder `apps` of your
Nextcloud, then enable Zirpi in Nextcloud under **Apps**.

<details>
<summary>Docker, All-in-One and snap</summary>

The App Store works there as well. If you prefer the command line:

| Your Nextcloud | Command |
|---|---|
| Docker image | `docker exec -it --user www-data nextcloud php occ app:install zirpi` |
| All-in-One | `sudo docker exec --user www-data -it nextcloud-aio-nextcloud php occ app:install zirpi` |
| snap | `sudo nextcloud.occ app:install zirpi` |

In the first line `nextcloud` is the name of your container; `docker ps` shows it.
An archive you unpack yourself goes into `custom_apps` in the Docker image, not
into `apps`.

</details>

### Updating and removing

- **Update:** under **Apps**, like every other app, or with
  `occ app:update zirpi`. Unpacked by hand? Delete the folder `apps/zirpi`,
  unpack the new archive as above and run `occ upgrade`.
- **Remove:** under **Apps**, or with `occ app:remove zirpi`. Your invoices stay
  as they are.
- **Coming from Billuminate,** the name of this app up to version 1.5.0? Remove
  that one first with `occ app:remove billuminate`, or both open your invoices.
  It kept no settings or data.

`occ` stands for the long form above, such as
`sudo -E -u www-data php occ`.

### What the app stores

- No database tables, no app settings, no copies of invoices.
- A cache entry per file version that says which format the file has (for
  the "Show e-invoice" entry), kept for 7 days. It holds no invoice content.
- Log entries on errors carry the file ID and the kind of error, never the
  invoice content.
- The browser keeps one choice for the app: whether X-ray is on.
- Uninstalling leaves nothing behind on the server but cache entries, which
  expire.

### Access and limits

- The app reads files only through the user's own Files, with the user's
  permissions. A file shared without permission to download it is not shown.
- The action is offered on the user's own files and on public share links,
  not in the trash bin. On a share link the app checks the link (sharing by
  link switched on, not expired, password entered in this browser), that the
  file lies inside what was shared, and that the link allows downloads; a
  link with "hide download" shows no invoice content.
- Limits: XML up to 20 MB and 250 000 elements, PDF up to 50 MB, a FatturaPA
  or Facturae file with up to 50 invoices; the page shows up to 5000 lines.
- The format check behind the menu entry is rate limited (120 requests per
  minute per user).
- The export in Files reads 20 files per request and is rate limited to 60
  requests per minute and user. This is the export of a selection, offered on
  the user's own files, not on public links.

### Security

- The invoice page is built on the server, contains no script and is shown
  in a sandboxed frame with a strict Content Security Policy. It has no
  access to the Nextcloud session.
- XML is parsed without external entities; a DOCTYPE is refused.
- PDFs are read by the app's own parser with fixed limits; no external tools
  are called.
- Signed FatturaPA files (`.p7m`) are unpacked; the signature itself is not
  verified.
- Report security problems privately, see [SECURITY.md](../SECURITY.md).

### Record keeping and privacy

The app only reads. It changes no file, stores no invoice content and sends
nothing to anyone. Record keeping rules (such as the German GoBD) stay with
your archive; the app is a reading aid, not an archive and not a validator.

In France, Zirpi does not replace your approved platform (*plateforme agréée*,
PA): it only displays an invoice you have already received and sends no life
cycle status.

### Troubleshooting

- **"Show e-invoice" is missing, or a click on an XML file opens the text
  editor:** the usual reasons are listed under "When something looks wrong".
  If it affects every file, the Viewer app is disabled. If it comes and goes,
  look for "Probing a file failed" in the log (the storage did not answer) and
  mind the rate limit above.
- **Escape does not close the viewer after clicking into the invoice:** the
  sandboxed frame cannot pass the key on. Press Tab to leave the frame, or
  click outside the invoice.
