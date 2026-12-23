# Zirpi guide

English · [Deutsch](guide.de.md) · [Français](guide.fr.md) · [Español](guide.es.md) · [Polski](guide.pl.md)

| You want to ... | Go to |
|---|---|
| read, pay or export an invoice | [For accounting and purchasing](#for-accounting-and-purchasing) |
| install or update Zirpi | [Installing Zirpi](#installing-zirpi) |
| fix something | [When something looks wrong](#when-something-looks-wrong) |
| know what Zirpi stores and allows | [For administrators](#for-administrators) |

## For accounting and purchasing

### Opening an invoice

Zirpi has no icon in the app menu. Everything happens in **Files**.

| Your file | How to open it |
|---|---|
| **XML invoice** | Click it. |
| **PDF with an invoice inside** (ZUGFeRD 2, Factur-X) | Three dots, then **Show e-invoice**. A click still opens the PDF. |
| **Public share link** | Open the link. It works without an account, unless the link hides the download. |

Zirpi reads XRechnung, Peppol (also mandatory between businesses in Belgium),
FatturaPA, KSeF, ebInterface and Facturae, and the signed files `.p7m` and
`.xsig`.

### What you see

![A Peppol invoice in Zirpi: the amount due on a dark card at the right, seller and buyer side by side, the lines below](screenshots/invoice-light.png)

- **The card** shows the amount due and the date. Click it to see how the amount
  adds up. The stroke is red when the invoice is overdue and green on a credit
  note.
- **Seller and buyer** open with a click: address, tax numbers, contact.
- **The tabs** lead to the lines, totals and payment, more information and
  attachments. Attachments are listed, not opened.

Below the invoice:

| Button | What it does |
|---|---|
| **Fill in a transfer** | Copies payee, IBAN and amount one by one |
| **Compare with PDF** | Shows the PDF next to the invoice (screens from 1200 pixels). Whether both say the same is for you to check. |
| **Copy summary** | A few lines of text for a mail or a ticket, without bank details |
| **Export CSV** | A table for your spreadsheet |
| **X-ray** | Shows the number each field has in the European standard, such as BT-1 |
| **Print** | A clear A4 version |

### Paying

> [!IMPORTANT]
> Always compare payee, IBAN and amount with the invoice before you pay. Zirpi
> shows what the invoice says. It cannot tell whether it is genuine.

- **At the computer:** click **Fill in a transfer**, then a line to copy it, and
  paste it into your online banking. A check mark shows what is done.
- **With the phone beside it:** scan the GiroCode with your banking app.
- **On the phone itself:** tap and hold a value at the top of the payment
  section and choose **Copy**.

<details>
<summary>Why do I see no GiroCode?</summary>

Zirpi leaves it out rather than fill in something wrong. That is the case when

- it is a credit note or a self-billed invoice,
- nothing is due, or it is unclear how much is left,
- there are instalments or several due dates,
- the currency is not the euro,
- the invoice asks for direct debit, card or another means of payment,
- the IBAN is missing or wrong, or the payee or reference is not clear,
- the reference is too long for a GiroCode. **Fill in a transfer** still works
  then.

</details>

### Taking invoices into a spreadsheet

- **One invoice:** click **Export CSV** below it.
- **Several:** select three or more in Files, then **Export invoice data (CSV)**
  at the top, sometimes behind the three dots. You get one line per invoice.

The table opens in Excel and LibreOffice. It does not replace the invoice: keep
the original.

<details>
<summary>Good to know about the table</summary>

- A file that cannot be read has a line with the reason. Files without an
  invoice are skipped, and a message says how many.
- Credit notes usually state their amounts without a minus sign. Look at the
  column "Invoice type" before you add up.
- With instalments the column "Due date" stays empty. The dates are in the last
  column.
- Bank details are there only where the invoice asks for one clear transfer.
- More than 1,200 files take a few minutes. The export goes on by itself.
- Decimal comma or point follows the language of your Nextcloud; Excel should be
  set to the same one. It drops leading zeros and rounds very long numbers:
  import with **Data > From Text/CSV** and choose text to keep them.
- It is no DATEV format. A program that reads e-invoices should get the original
  file.

</details>

### What Zirpi does not do

- **Check:** whether an invoice follows the rules is a job for the INValidator app
  or the KoSIT validator. Signatures are not verified either.
- **Archive:** Zirpi changes, moves and stores no file.
- **Invent:** the ZUGFeRD profiles MINIMUM and BASIC WL have no lines, and the page
  says so. From EXTENDED it shows the part that EN 16931 defines.

### When something looks wrong

**"Show e-invoice" is missing, or a click opens the text editor?**

- The file holds no e-invoice. Many PDF invoices are just a PDF.
- The format is not supported, or the file is damaged, encrypted or too large.
- The file was shared with you without permission to download it.
- The storage is slow. Wait a minute and reload the page.

**A message instead of the invoice?**

| Message | What to do |
|---|---|
| The file contains no e-invoice in a format the app reads. | Ask the supplier for one of the formats above. |
| This is a ZUGFeRD 1.0 invoice, an old format that is recognised but not displayed. | Ask for ZUGFeRD 2 or Factur-X. |
| The file is damaged or incomplete and cannot be read. | Ask the supplier to send it again. |
| For safety reasons this file is not displayed. | It holds something invoices never need. Give it to your IT. |
| The file exceeds the size limit for display. | See the [limits](#limits). |
| This file was shared without permission to download it. | Ask whoever shared it. |

**An invoice is displayed wrongly?** Please tell me in the
[issue tracker](https://github.com/Razluhk/zirpi/issues), but **never attach a
real invoice**. The name of the field is enough.

## For administrators

### Installing Zirpi

You need Nextcloud 33 to 35 and PHP 8.2 or newer (Nextcloud 35 itself asks for
8.3). The Viewer app has to be enabled; it comes with Nextcloud.

**From the App Store, the same on every Nextcloud:**

1. As an administrator, click your picture at the top right and open **Apps**.
2. Search for "Zirpi" and click **Download and enable**.
3. Open **Files** and click an XML invoice. There is nothing to set up.

<details>
<summary>On the command line</summary>

In the folder of your Nextcloud, here on Debian or Ubuntu:

```
cd /var/www/nextcloud
sudo -E -u www-data php occ app:install zirpi
```

The user is the one your web server runs as: `www-data` on Debian and Ubuntu,
`apache` on Fedora and CentOS, `http` on Arch, `wwwrun` on openSUSE.

</details>

<details>
<summary>By hand, without the App Store</summary>

Download `zirpi-1.7.0.tar.gz` from the
[releases](https://github.com/Razluhk/zirpi/releases) and unpack it into the
folder `apps`:

```
cd /var/www/nextcloud
sudo tar -xzf /tmp/zirpi-1.7.0.tar.gz -C apps
sudo chown -R www-data:www-data apps/zirpi
sudo -E -u www-data php occ app:enable zirpi
```

Do not skip the `chown` line: without it Nextcloud can neither update nor remove
the app. If your `config.php` names a folder of its own for added apps
(`apps_paths`), use that one instead of `apps`.

**No command line,** on rented web space for example? Unpack the archive on your
computer, upload the folder `zirpi` into `apps` and enable Zirpi under **Apps**.

</details>

<details>
<summary>Docker, All-in-One and snap</summary>

| Your Nextcloud | Command |
|---|---|
| Docker image | `docker exec -it --user www-data nextcloud php occ app:install zirpi` |
| All-in-One | `sudo docker exec --user www-data -it nextcloud-aio-nextcloud php occ app:install zirpi` |
| snap | `sudo nextcloud.occ app:install zirpi` |

In the first line `nextcloud` is the name of your container; `docker ps` shows it.
An archive you unpack yourself goes into `custom_apps` in the Docker image.

</details>

### Updating and removing

| | Under **Apps** or with |
|---|---|
| **Update** | `occ app:update zirpi` |
| **Remove** | `occ app:remove zirpi` |

`occ` is short for a line like `sudo -E -u www-data php occ`.

- **Updating by hand:** delete the folder `apps/zirpi`, unpack the new archive and
  run `occ upgrade`.
- **Coming from Billuminate,** the name up to 1.5.0? Remove it first with
  `occ app:remove billuminate`, or both open your invoices.

### What Zirpi stores

| Where | What |
|---|---|
| Database, settings | nothing |
| Cache | the format of a file, for 7 days, without invoice content |
| Log | file ID and kind of error, never invoice content |
| Browser | whether X-ray is on |

Nothing is sent to anyone. Record keeping rules, such as the German GoBD, stay
with your archive. In France, Zirpi does not replace your approved platform
(*plateforme agréée*).

### Access

- Zirpi reads files with the permissions of the user, never more. A file shared
  without download is not shown.
- On public links it checks that the link is valid, the password was entered and
  downloads are allowed.
- There is no entry in the trash bin.

### Limits

| | |
|---|---|
| XML | 20 MB, 250,000 elements |
| PDF | 50 MB |
| FatturaPA, Facturae | 50 invoices per file |
| Lines on the page | 5,000 |
| Format check | 120 requests per minute and user |
| Export of a selection | 60 requests per minute and user, 20 files each |

### Security

- The page is built on the server, without any script, and shown in a sandboxed
  frame without access to the Nextcloud session.
- XML is read without external entities, and a DOCTYPE is refused.
- PDFs are read by Zirpi's own parser with fixed limits.

More in [How it works](how-it-works.md). Please report security problems
privately, see [SECURITY.md](../SECURITY.md).

### Troubleshooting

- **"Show e-invoice" is missing everywhere:** the Viewer app is disabled.
- **It comes and goes:** look for "Probing a file failed" in the log. The storage
  did not answer.
- **Escape does not close the viewer:** press Tab first, or click outside the
  invoice. The sandboxed frame cannot pass the key on.
