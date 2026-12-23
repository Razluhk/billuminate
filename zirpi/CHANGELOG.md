# Changelog

All notable changes to this app are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## 1.7.0 - 2026-12-23

### Added

- "Compare with PDF" shows a hybrid invoice (ZUGFeRD, Factur-X) next to its PDF:
  the PDF at the left, the invoice at the right. On screens from 1200 pixels, and
  where Nextcloud's PDF viewer is enabled. Zirpi shows both side by side; it
  does not check them against each other.
- "Copy summary" below the invoice copies it as a few lines of plain text, for a
  mail or a ticket: kind and number, seller, invoice date, due date and the
  amount due or the credit amount, in your language. Bank details stay out.
- "Fill in a transfer" opens payee, IBAN, BIC, amount and remittance information
  beside the invoice. A click copies one of them, ready for the form of your
  bank, and a check mark stays. The button is there only where the invoice asks
  for a transfer. Zirpi nods when everything is copied.
- "Export CSV" below the invoice saves its main data as a table: file, type,
  number, dates, seller, buyer, references, totals and bank details. For three
  or more invoices selected in Files, "Export invoice data (CSV)" makes one
  table with a line for each; a file that cannot be read, is empty or is too
  large has a line with the reason. A message says how many invoices and files
  that were, and how far a long export is.
- The guide covers installing step by step, first on an ordinary server, then on
  Docker, All-in-One and snap. New in short form: French, Spanish and Polish.

### Changed

- Up to 1.5.0 the app was called Billuminate (`billuminate`); see 1.6.0 below. If
  you installed Billuminate by hand, remove it (`occ app:remove billuminate`)
  before you enable Zirpi.
- An invoice without attachments no longer carries an empty attachments section,
  on the page and on paper.
- Beside the PDF the bar names both sides, "Original PDF and invoice data", and
  its print button says "Print invoice data": the PDF viewer prints too.
- The card with the amount due is a dark ink blue block, the same in light and
  dark. Its lower edge is torn like a receipt, and Zirpi, the bird of the logo,
  sits on it.
- Fewer colours, in all four themes and on paper: one dark ink blue and a grey
  mixed from it. On screen the highlighter stroke under the amount and the line
  with the date say how things stand: red for overdue, green for a credit note.
- The payment part is a card: every label stands above its value, the IBAN reads
  in groups of four and is still copied without gaps, and the GiroCode has its
  place at the right. On paper it stays as it was.
- The button that shows the numbers of the standard is called "X-ray"
  ("Röntgenblick" in German) instead of "Field numbers"; its tooltip says what it
  shows.
- A new icon: the invoice with the beak now has a torn edge at the bottom and is
  easier to make out at the size of the file menu.

### Fixed

- The section tabs mark the section you are reading. Until now the mark only
  followed clicks and stayed on the first tab while you scrolled.
- The highlighter stroke behind the amount due grows upwards only when the mouse
  is on the card; its lower edge jumped along.
- A KSeF invoice whose part payments do not fit their state (no state, one the
  schema does not know, a part below zero, or paid in part without any part)
  no longer offers the full sum or more to pay. The card says "Remaining amount
  unclear" and opens the figures the invoice gives; there is no GiroCode and
  no row to copy. The same for a FatturaPA instalment without its amount.
- On paper a large GiroCode no longer covers a long remittance text: its column
  is as wide as the code.
- An empty remittance text before the real one no longer puts the invoice number
  into the GiroCode.
- Printing a file that gets a new version while the print is loading no longer
  opens the version before in the print dialog.
- With large text on a small phone, the text to copy by hand no longer pushes the
  invoice out of the viewer: the bar scrolls, and the text has its own "Close".
- A UBL document with a due date per payment instruction, or with payment terms
  that have a date or an amount of their own, names every date, not only the
  first, and offers no transfer over all of it.
- Italian documents that a buyer or seller issues to itself (TD16 to TD23, TD27
  to TD29) are called self-billed invoices and are no longer shown as overdue.
- The file list no longer gets an outdated answer back for a file that changed
  while the viewer was open.
- A storage that fails while an invoice is opened or summed up gives the page
  that says the file could not be read.
- A time or time zone that cannot be (25:00, +25:00) makes a date unreadable
  instead of counting days to it.
- The object identifier of a line is shown with its scheme.
- A large GiroCode keeps square modules on phones of 320 pixels.
- Attached documents of a Facturae and the attachment of a KSeF invoice are
  listed; the page said that there were none.
- A date that cannot be read is said to be one in KSeF, Facturae, FatturaPA and
  ebInterface too; 30 February was shown like any other day there.
- A PDF whose cross-reference stream has more rows than it declares opens; it was
  refused as unreadable.
- FatturaPA: a discount or surcharge on the whole invoice is shown, every order,
  contract and delivery note is named instead of the first, CUP and CIG are found
  in an order too, and a rounding amount no longer opens a calculation that
  explains nothing.
- KSeF: an advance invoice lists the goods ordered and the value of the order; it
  said that the invoice has no lines. A settlement names the advance invoices it
  settles, and a correction of several invoices gives the KSeF number of each.
- ebInterface: the heading and closing text of a group of lines are shown.
- Every identifier of the buyer and every article code of an item is shown, with
  the kind of code; only the first one was.
- A line discount in percent without a base amount no longer ends in "of".
- Debit notes and prepayment invoices, and centimetres, millimetres, centilitres,
  seconds and watts have names instead of bare codes.
- X-ray numbers the classification and the attributes of an item as well.
- "Fill in a transfer" comes back when the page is loaded again after a request
  that failed.
- An invoice behind a very long comment at the start of its file is offered as one
  in the file list.
- On a public link a storage that fails no longer reads as "File not found."

## 1.6.0 - not published

Prepared for 2026-12-20 and replaced by 1.7.0 before publication: every change
below ships with 1.7.0.

### Changed

- The app is now called Zirpi, app id `zirpi`; up to 1.5.0 it was called
  Billuminate (`billuminate`). It works as before. The server keeps nothing
  under the app id, so there is nothing to migrate; a browser forgets whether
  field numbers were shown. Nextcloud sees a new app: if you installed
  Billuminate by hand, remove it (`occ app:remove billuminate`) before you
  enable Zirpi.
- The description says in its first sentence that the app is a viewer for
  e-invoices.
- A new icon, in the app list and in the file menu: the invoice is a small
  bird, with an eye and a beak.

### Added

- Paying on the phone that shows the invoice: payee, IBAN, amount and remittance
  information stand as large rows at the top of the payment part. Tap and hold a
  value to copy it, without gaps in the IBAN. The GiroCode is folded below them
  there, for scanning with another device. A document that asks for no transfer,
  such as a credit note, shows no such rows.
- On paper, every page after the first names the invoice beside the page number,
  in browsers that print page footers.

### Fixed

- A GiroCode no longer cuts a long remittance text at 140 characters: the number
  at its end was lost without a word. There is no code then, and the page says
  why; the row to copy on a phone holds the full text. The same goes for texts
  with more bytes than the code holds.
- On a phone the VAT breakdown, allowances, charges, third party payments and
  attachments are one block per entry instead of a table: the amounts had
  squeezed the first column until its words broke letter by letter. With large
  text an amount moves below its label. "Seller" and "Buyer" stay whole on very
  small phones, too.
- An invoice that is paid to somebody else without naming them, such as one
  assigned to a factor, offers no transfer: the GiroCode and the rows to copy
  had put the seller's name to the factor's account.
- The due date of an instalment is called that. Beside the whole amount due it read
  as the date for all of it. A Facturae with one instalment below the amount due
  also lists that instalment with its amount.
- A ZUGFeRD or Factur-X invoice of the profile EXTENDED that gives its due date only
  a part of the amount no longer offers a transfer over all of it.
- A remittance text that only looks like a creditor reference ("RF00 ...") goes into
  the GiroCode as it stands; its check digits decide.
- A date with a typing error, such as 2026-12-310, is shown as what it is, not as a
  day that nobody wrote, and counts no days to the due date. The page says that it
  cannot be read in its own language; the message was English everywhere.
- Charges and allowances marked with 1 and 0 instead of true and false, as UBL and
  CII allow, are shown; they were missing from the page.
- The scheme of an object identifier in a CII invoice is read where the standard puts
  it.
- One file the storage cannot look up no longer keeps "Show e-invoice" away from the
  other files of a folder, nor does a cache that fails.
- The release archive comes out the same from any checkout. Built on a Windows
  drive, it had marked every file as executable.
- With large text the names of the items no longer fall apart into pieces of a few
  letters: on a phone the amount goes below the item, on a wider screen the table
  scrolls in its own box.
- With large text the tab bar no longer covers what the Tab key reaches: once its
  tabs need more than one row it scrolls away with the page, and every tab can be
  read in full.
- A signed invoice renamed to another type (`.xsig`, `.p7m`) and back within a
  moment keeps its "Show e-invoice" action; an answer about the other type is no
  longer taken for it.
- A PDF opened right after its folder could lose its toolbar settings: Nextcloud's
  viewer mixed it up with an invoice the app had just found in the same folder.
- Going through the page with the Tab key no longer stops at a heading or link
  that is hidden behind the tab bar.
- A row of the VAT breakdown follows the pointer, as the rows of the lines and
  the totals do.

## 1.5.0 - 2026-12-18

### Changed

- A new screen design for the invoice page: a calmer blue palette in light;
  dark keeps the grey of Nextcloud, with blue only in the amount card and
  the highlighter. A larger amount card, seller and
  buyer side by side between thin lines, a wider reading measure, and on wide
  screens the totals beside the VAT breakdown. A line of the table follows
  the pointer, the keyboard focus and its open details, and marks its amount.
- On a phone the lines start higher (all four lines of a typical invoice on
  the first screen at 390 pixels). The table of lines needs no scrolling
  sideways at any width, closed or with every line and its details open, also
  with the field IDs shown; the VAT breakdown, with its many columns, still
  scrolls within its frame on a phone.
- The high contrast themes get palettes of their own in the same design:
  text at least 4.5:1, edges and the focus ring at least 3:1.
- The page keeps the font of Nextcloud; printing keeps its A4 layout.
- The tabs say what they hold: "Totals & payment" and "More information"
  instead of "Overview" and "Supplements". The attachments tab appears only
  when the invoice carries attachments, with their number. On a phone a long
  tab name breaks onto two lines instead of running out of the bar.

### Fixed

- Printing from a dark theme marked the amount due in the header with the
  dark highlighter; it now uses the light one, as the totals do.
- On wide screens an invoice without a VAT breakdown kept its GiroCode
  square and scannable; only the VAT breakdown stands beside the totals.
- Every decimal form of XML counts as an amount (".50", "1."): a rounding
  amount written like that is named in the calculation, and the GiroCode
  takes such an amount due.
- The bar under the invoice wraps on a narrow screen instead of cutting off
  its buttons, with the print notice on a line above them.
- On a phone a line is no longer marked once it is closed again.
- Printing prints the version of the file that was opened; when the file
  has changed since, the bar says so instead of printing the new content.
  A print notice, or a late answer, no longer stays with the next file, and
  opening another file or closing the viewer while a print is loading opens
  no print dialog any more.
- A public link to a single XML invoice opens the invoice view right away;
  it opened the XML in the Text app before, because the share page opens the
  file before the app could tell that it holds an invoice. The server now
  gives that answer with the page (never on the password page of a
  protected link). Other XML files keep opening in the Text app, a hybrid
  PDF keeps opening as a PDF.
- Asking whether a file holds an invoice no longer opens files that cannot
  hold one, or files over the size limit.

## 1.4.0 - not published

Prepared for 2026-12-20 and replaced by 1.5.0 before publication: every change
below ships with 1.5.0.

### Added

- Polish KSeF invoices (logical structure FA(3), in force since February
  2026) are read and shown like the other formats. Polish fields without an
  EN 16931 term are listed under their Polish names in a KSeF block. All 26
  official examples of the Polish Ministry of Finance are read.
- Austrian ebInterface 6.1 and Spanish Facturae (3.2, 3.2.1, 3.2.2, also
  signed as .xsig) are read and shown like the other formats; withholdings,
  equivalence surcharge and other national fields are listed under their own
  names.
- Polish user interface, with Polish number and date formats, and a Polish
  summary in the App Store.
- The invoice view works on public share links: people without an account
  open a shared invoice the same way. The link's password, expiry and "hide
  download" setting are respected, and only files inside the shared folder
  are shown.
- Nextcloud's high contrast themes (light and dark) get high contrast
  palettes in the invoice page.

### Fixed

- The totals of a credit note end in "Credit amount", as its header says.
- A credit note shows the date of the credit under its amount instead of a
  countdown: it is never shown as overdue and offers no early payment
  discount, since the reader has nothing to pay.
- In the discount hint a number never parts from its unit at a line break.
- UBL: two payment instructions with their own remittance information keep
  it; the payment code no longer pairs one instruction's IBAN with the other
  one's reference, every reference is shown, and an instruction that names
  two references for its account gets no payment code.
- A document that binds one of the reader's namespace prefixes to another
  namespace is still read completely (invoice number, amount due).
- Amounts with white space around them (valid in XML) count in the
  calculation; a sum with an amount that cannot be read is left unknown
  instead of being shown without it; sums stay exact for any size.
- FatturaPA: an instalment without a readable amount leaves the amount due
  unknown, and several instalments are listed with date, amount and
  payment means in the Italian block.
- The viewer opens in a browser that refuses local storage, and printing a
  file the server refuses no longer prints the refusal page.
- KSeF: a part payment written with a plus sign ("+500.00") is taken off
  like one without; a part that cannot be read leaves the rest unknown, so no
  payment code over the full sum is offered. An invoice paid in full after
  deductions shows the amount that was to pay as paid, not the gross total.
- Facturae: an instalment whose amount is not the amount due (a factor paid a
  part) gets no payment code over the amount due; the amounts of several
  instalments are listed in the Spanish block.
- The calculation under the amount due takes a negative rounding amount off
  instead of adding it, starts at the net total where a format gives no line
  sum (ebInterface, KSeF), and only appears where there are totals to show.
- Files: a file renamed to another type within one batch is asked about
  once, for its new type; on public share links a file that could not be
  looked up for a moment is asked about again later instead of being taken
  for "no invoice".
- The bundled libraries carry their security fixes: DOMPurify 3.5.1 (used by
  the Nextcloud translation library) and semver 7.8.6.
- No payment code for self-billed invoices issued by the buyer in KSeF
  (P_17) and Facturae (issuer type RE), also when they are corrections; the
  model carries self-billing apart from the document type.
- KSeF: payments in part (ZnacznikZaplatyCzesciowej) reduce the amount due;
  an invoice paid in full in parts or overpaid is due nothing. When part
  payments and deductions come together, no amount is given as due.
- Facturae: an invoice assigned to a factor is paid to the factor's account
  and on its date; with several invoices in the file, no account and no code
  per invoice. A corrected invoice is dated by its issue date, not by the
  start of the tax period.
- A staggered early payment discount shows the step still running.
- No payment code for Italian invoices the buyer issued (SoggettoEmittente
  CC) or self-invoices and integrations (TipoDocumento TD16 to TD23, TD27
  to TD29).
- Instalments and several payment terms, also terms without a date (KSeF
  TerminOpis), never get a payment code over the whole sum, and the header
  no longer calls the whole sum overdue after the first instalment; a
  FatturaPA invoice lists every due date.
- KSeF: an invoice that names a factor is paid to the factor's account only;
  the seller's account is never offered under the factor's name.
- An account owner or beneficiary other than the seller (ebInterface,
  FatturaPA) is the payee the payment code names.
- Polish: two translations with a percent sign broke the page for every
  invoice with a zero rate or a percent unit; every translation is now
  checked the way Nextcloud formats it.
- ebInterface and FatturaPA: with several accounts, the payment code names
  the owner of the account it fills in; an invoice that says no payment is
  required (ebInterface NoPayment) shows no due date hint.
- KSeF: a factor named only by its tax number gets no payment code under
  the seller's name. Facturae: under factoring, the factor's single
  instalment decides, not the invoice's own instalment plan.
- An invoice that needs no payment (ebInterface NoPayment) says so in the
  header instead of marking its amount as due.
- Facturae position numbers keep their value (10 and 100 no longer both
  read as 1). KSeF "np II" is reverse charge (AE) on the line as in the VAT
  summary. A CII discount line next to free text in the payment terms counts.
- A file renamed to another type (.p7m to .xsig) is recognised again, and
  the page shows its new name.
- National payment codes without a European counterpart keep their own
  name instead of reading as a different code: Facturae 10 is a promissory
  note, not cash; 12 and 13 are no cheques; 11, 14 and 16 are now mapped.
  The same for KSeF and FatturaPA; ebInterface names NoPayment.

- No GiroCode on a credit note or a self-billed invoice: the code filled in a
  transfer to the seller where no payment, or one in the other direction, is
  due. Same for an Italian invoice with several instalments, where the code
  covered the sum of all of them; the instalments stay listed.
- No GiroCode for an IBAN whose check digits are wrong.
- A file below a view-only share that is mounted inside another shared folder
  was shown; now every share on the file's path is checked.

### Changed

- New invoice page. The amount due stands as a card beside the title,
  marked with a highlighter stroke; a click opens the calculation right under
  it (line amounts, allowances, charges, VAT, paid amount, and a row for
  anything the totals leave out, such as a withholding), ending in the same
  stroke; the card also says when the amount is due and what an early payment
  discount saves. Seller and buyer stand under the key facts as cards folded
  to their names; the tab bar stays in view while scrolling and names the
  file. The overview is a list of folds (totals, VAT, payment and notes
  open). A caption line above the title names the format in short
  ("XRechnung 3.0", "Factur-X EXTENDED", "KSeF FA (3)") and opens the source
  from "Display only, not a validation". Credit notes get a green card and
  the word "Credit amount". Section tabs are underlined, the active one
  marked; calmer headings and more white space.
- The lines come right after the head. On narrow screens they show number,
  item and net amount; quantity, unit price and VAT open under the item, as do
  a line's description and further details. All four lines of a typical
  invoice fit on the first phone screen.
- Printing has its own A4 layout: title and amount due on one line, seller
  and buyer side by side without cards, the totals right under the lines,
  payment details and GiroCode kept together, page numbers in the footer;
  every folded part is printed. Over all 114 test invoices this takes 276
  pages instead of 460.
- One click selects the whole IBAN, remittance information or amount due.
- Italian invoices list split payment and deferred VAT (EsigibilitaIVA S or
  D) among their Italian details, which explains an amount due below the
  total.
- A hybrid PDF can be switched to the original PDF from the invoice view.
- Identifiers name their scheme: "123456789 (0002 SIREN)" instead of
  "123456789 (0002)", for SIREN, SIRET, GLN, DUNS, GTIN, Leitweg-ID,
  VAT IDs and other common ISO 6523 and Peppol EAS codes. Unknown
  codes are shown as before.
- Note subject codes are named: "REG Regulatory information", "PMT Payment
  information" and other common codes.
- Supplement blocks are laid out two per row, so long values such as email
  addresses no longer break after a few characters.
- Tables leave out columns that are empty in every row, for example the base
  amount and percentage of a document allowance or an empty exemption reason.
- Quantities in metres, kilograms, litres and other measures take the plural
  form ("150 mètres" instead of "150 mètre").
- The messages for a damaged file and for a file with a DOCTYPE declaration
  say first what happened in plain words, then the technical reason for IT.
- French: clearer terms for the standard VAT rate, the legal identifier, the
  tax number, the SEPA creditor identifier, the invoice type 380, the delivery
  date and the cash discount base.
- Tested against the example files of ZUGFeRD 2.6 / Factur-X 1.10, valid
  from 4 January 2027: all 130 of the German and all 90 of the French
  package are read and displayed, PDF and XML alike
  (scripts/check-sample-package.php).
- Store screenshots in German and French (invented sample invoices).
- A guide for accounting and administrators in English and German
  (docs/guide.md, docs/anleitung.md), linked from the App Store.
- The App Store description names the tests behind the app, what it stores
  and the codes it explains, in all six languages.
- README: sections on privacy and record keeping (with German and French
  notes), on validation (KoSIT validator, INValidator) and on support.

## 1.3.1 - 2026-12-17

### Fixed

- The messages for a refused file name every supported format: XRechnung,
  Peppol BIS, ZUGFeRD 2, Factur-X and FatturaPA, and a signed file (.p7m) that
  could not be read. Before, they only named XRechnung, ZUGFeRD 2 and Factur-X.
- Printing after the session ran out no longer prints the login page; the
  print is refused instead.

### Changed

- The release archive is reproducible: the same commit always gives the same
  bytes, so a rebuild keeps the App Store signature valid.

## 1.3.0 - 2026-12-16

### Added

- The Italian FatturaPA (ordinary invoice, schema 1.2.x, to businesses and to
  public administrations). Its fields are shown under the terms of EN 16931,
  following the official table of the Agenzia delle Entrate, so key facts,
  GiroCode, print and field numbers work as for XRechnung. Fields without an
  EN 16931 term are listed under their Italian names in a FatturaPA block.
- A FatturaPA with several invoices shows them one after the other on one
  page, up to 50 per file.
- Signed invoices (.xml.p7m, CAdES) open as well. The app takes the invoice
  out of the envelope; it does not check the signature.

### Changed

- Peppol BIS Billing 3.0 is named in the description; the app has read it
  all along, as it is UBL under EN 16931.
- The limit of 5000 lines now applies to a page, across all its invoices.

## 1.2.0 - 2026-12-16

### Changed

- The app is now called Billuminate, app id `billuminate`. Nothing is stored
  under the app id, so there is nothing to migrate.

### Added

- A line of key facts under the title: invoice date, due date, seller and the
  amount due. On a wide screen it stays in view while the page scrolls; on a
  phone the header scrolls away with the page.
- A "Print" button below the invoice. It prints the invoice page in the light
  palette with all sections one after the other, from a hidden frame in which
  no script can run.
- A "Field numbers" button below the invoice. It shows the ids of the
  EN 16931 terms (BT-1, BG-4, ...) next to labels, headings and columns, also
  in print; the choice is kept in the browser.
- A GiroCode (EPC QR code) in the payment section for invoices that ask for a
  credit transfer in euro to an IBAN: a banking app scans it and fills in
  payee, IBAN, amount and reference. Encoded by the app itself, no library and
  no image; black on white in either theme and in print.
- French and Dutch, with their number and date formats (1 402,72 EUR and
  03/11/2026 in French, 1.402,72 EUR and 03-11-2026 in Dutch).
- Spanish and Italian, with their number and date formats.
- Amounts and quantities use digits of equal width, so columns line up.

## 1.1.0 - 2026-11-13

First public release. Versions 1.0.0 to 1.0.2 were internal builds.

### What the app does

- Shows received e-invoices in Nextcloud Files: XRechnung in UBL 2.1 (invoice
  and credit note) and UN/CEFACT CII D16B, and PDFs with an embedded
  ZUGFeRD 2 or Factur-X invoice.
- "Show e-invoice" appears only on files that contain an invoice. An XML
  invoice opens with a click; a PDF keeps opening as a PDF and offers the
  invoice view in its menu.
- The page shows seller and buyer, invoice data, totals, VAT breakdown,
  payment details, notes, lines with sub lines, supplements and the list of
  attachments, in German or English, in the light and the dark theme, and as
  stacked cards on a phone.
- Display only: no validation, no change to any file.

### How it treats the files

- XML is parsed without external entities; a DOCTYPE is refused.
- The embedded invoice is taken out of a PDF by a small reader of this app
  that follows only the path to the embedded files and has fixed limits for
  size, depth and work. No PDF library is bundled.
- The page is built on the server without any script and shown in a sandboxed
  frame without permissions.
- A file shared without permission to download it is not shown.
