#!/usr/bin/env python3
# SPDX-FileCopyrightText: 2026 Chris Funk
# SPDX-License-Identifier: AGPL-3.0-or-later
"""Generates the sample PDFs in tests/fixtures/pdf/ (nothing there is third-party).

Every party, address, number and name below is invented: the companies are
"Musterelektrik GmbH" and "Beispielbaeckerei e.K.", domains are .example, the
IBAN is the documentation example of the IBAN standard.

Files written:
  factur-x-en16931.pdf         invoice, Factur-X profile EN 16931 (classic xref table)
  factur-x-xrechnung.pdf       invoice, profile XRECHNUNG, with an attached PDF
  factur-x-creditnote.pdf      credit note, profile EN 16931
  factur-x-en16931-objstm.pdf  the first one rewritten with object streams and a
                               cross-reference stream, so that catalog, name tree
                               and file specification sit in compressed objects
  factur-x-en16931-update.pdf  the first one plus an incremental update (/Prev)
                               that replaces the embedded XML with a corrected one
  zugferd1.pdf                 a ZUGFeRD 1.0 style PDF (root CrossIndustryDocument,
                               attachment ZUGFeRD-invoice.xml); the app recognises
                               and refuses it as an old format

Needs: drafthorse, pypdf, reportlab, pikepdf, lxml (central Python 3.11:
`py -3.11 -m pip install drafthorse pypdf reportlab pikepdf lxml`).

The generated PDFs and the XML extracted from them (tests/fixtures/cii/pdf_*.xml)
and its golden files belong together: after regenerating run scripts/mapping/make-golden.sh.
The documents are checked against the Factur-X EN 16931 schema while they are
serialised (drafthorse does that); the KoSIT validator is not part of this
repository, so no business-rule validation happens here.
"""
from __future__ import annotations

import base64
import copy
import io
import pathlib
import re
import sys
import zlib
from datetime import date
from decimal import ROUND_HALF_UP, Decimal

import pikepdf
from lxml import etree
from pypdf import PdfReader

from drafthorse.models.accounting import ApplicableTradeTax, CategoryTradeTax, TradeAllowanceCharge
from drafthorse.models.document import Document
from drafthorse.models.note import IncludedNote
from drafthorse.models.party import TaxRegistration
from drafthorse.models.payment import PaymentMeans, PaymentTerms
from drafthorse.models.references import AdditionalReferencedDocument
from drafthorse.models.tradelines import LineItem, TradeAllowanceCharge as LineAllowanceCharge
from drafthorse.pdf import attach_xml

ROOT = pathlib.Path(__file__).resolve().parent.parent.parent
OUT = ROOT / "tests" / "fixtures" / "pdf"

GUIDELINE_EN16931 = "urn:cen.eu:en16931:2017"
GUIDELINE_XRECHNUNG = "urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0"
BUSINESS_PROCESS = "urn:fdc:peppol.eu:2017:poacc:billing:01:1.0"
CENT = Decimal("0.01")


def q(v) -> Decimal:
    return Decimal(v).quantize(CENT, ROUND_HALF_UP)


SELLER = {
    "name": "Musterelektrik GmbH",
    "street": "Musterweg 1",
    "postcode": "12345",
    "city": "Musterstadt",
    "vat_id": "DE123456789",
    "contact": "Max Mustermann",
    "phone": "0123 4567890",
    "email": "rechnung@musterelektrik.example",
    "iban": "DE89370400440532013000",
    "bic": "COBADEFFXXX",
}
BUYER = {
    "name": "Beispielbäckerei e.K.",
    "street": "Beispielstraße 2",
    "postcode": "54321",
    "city": "Beispielstadt",
    "email": "buero@beispielbaeckerei.example",
}

INVOICE_EN16931 = {
    "number": "MU-2026-0001",
    "type_code": "380",
    "guideline": GUIDELINE_EN16931,
    "issue_date": date(2026, 10, 20),
    "period_start": date(2026, 10, 13),
    "period_end": date(2026, 10, 15),
    "delivery_date": date(2026, 10, 15),
    "due_date": date(2026, 11, 3),
    "buyer_reference": "KUNDE-0001",
    "order_reference": "B-2026-001",
    "notes": [
        "Vielen Dank für Ihren Auftrag. Gewährleistung 24 Monate ab Abnahme.",
        "Musterelektrik GmbH, Sitz Musterstadt, Amtsgericht Musterstadt HRB 12345, Geschäftsführer Max Mustermann.",
    ],
    "payment_terms": "Zahlbar bis 03.11.2026 ohne Abzug.",
    "lines": [
        {"line_id": "1", "name": "Elektroinstallation Backstube, Monteurstunden",
         "description": "Einsatz 13. bis 15.10.2026, zwei Monteure",
         "quantity": Decimal("12.5"), "unit_code": "HUR", "unit_price": Decimal("68.00"), "vat_rate": Decimal("19.00")},
        {"line_id": "2", "name": "Kabel NYM-J 5x2,5 mm²",
         "description": "Mantelleitung grau, Ring 100 m angebrochen",
         "quantity": Decimal("120"), "unit_code": "MTR", "unit_price": Decimal("1.85"), "vat_rate": Decimal("19.00")},
        {"line_id": "3", "name": "Fachbuch Elektroinstallation (gedruckt)",
         "description": "Fachliteratur, ermäßigter Steuersatz",
         "quantity": Decimal("2"), "unit_code": "C62", "unit_price": Decimal("39.90"), "vat_rate": Decimal("7.00")},
    ],
    "charge": {"amount": Decimal("35.00"), "reason": "Anfahrtspauschale", "vat_rate": Decimal("19.00")},
}

# The corrected version that the incremental update puts in place of the first one.
INVOICE_EN16931_CORRECTED = copy.deepcopy(INVOICE_EN16931)
INVOICE_EN16931_CORRECTED["notes"] = INVOICE_EN16931["notes"] + [
    "Korrigierte Fassung: die Anfahrtspauschale wurde ergänzt.",
]

INVOICE_XRECHNUNG = {
    "number": "MU-2026-0002",
    "type_code": "380",
    "guideline": GUIDELINE_XRECHNUNG,
    "issue_date": date(2026, 10, 21),
    "period_start": date(2026, 10, 19),
    "period_end": date(2026, 10, 20),
    "delivery_date": date(2026, 10, 20),
    "due_date": date(2026, 11, 4),
    "buyer_reference": "04011000-12345-34",
    "order_reference": "B-2026-002",
    "notes": [
        "Vielen Dank für Ihren Auftrag.",
        "Musterelektrik GmbH, Sitz Musterstadt, Amtsgericht Musterstadt HRB 12345, Geschäftsführer Max Mustermann.",
    ],
    "payment_terms": "Zahlbar bis 04.11.2026. Bei Zahlung innerhalb von 7 Tagen 2 % Skonto.\n#SKONTO#TAGE=7#PROZENT=2.00#\n",
    "lines": [
        {"line_id": "1", "name": "Schaltschrank Typ SK-400, geliefert und montiert",
         "description": "inkl. FI/LS-Kombinationen, Hauptschalter, Beschriftung",
         "quantity": Decimal("1"), "unit_code": "C62", "unit_price": Decimal("1240.00"), "vat_rate": Decimal("19.00"),
         "note": "Stundennachweis liegt als Anlage bei."},
        {"line_id": "2", "name": "Leitungsschutzschalter B16",
         "description": "Einbaugerät, einpolig",
         "quantity": Decimal("10"), "unit_code": "C62", "unit_price": Decimal("6.50"), "vat_rate": Decimal("19.00"),
         "allowance": {"amount": Decimal("6.50"), "reason": "Mengenrabatt 10 %"}},
    ],
    "allowance": {"amount": Decimal("50.00"), "reason": "Treuerabatt", "vat_rate": Decimal("19.00")},
}

CREDIT_NOTE = {
    "number": "MU-2026-0003",
    "type_code": "381",
    "guideline": GUIDELINE_EN16931,
    "issue_date": date(2026, 10, 22),
    "period_start": date(2026, 10, 15),
    "period_end": date(2026, 10, 15),
    "delivery_date": date(2026, 10, 15),
    "due_date": date(2026, 11, 3),
    "buyer_reference": "KUNDE-0001",
    "order_reference": "B-2026-001",
    "preceding_invoice": ("MU-2026-0001", date(2026, 10, 20)),
    "notes": ["Gutschrift zur Rechnung MU-2026-0001: Rücknahme von 20 m Kabelrest."],
    "payment_terms": "Der Betrag wird mit der nächsten Rechnung verrechnet.",
    "lines": [
        {"line_id": "1", "name": "Rücknahme Kabel NYM-J 5x2,5 mm²",
         "description": "Restlänge aus Position 2 der Rechnung MU-2026-0001",
         "quantity": Decimal("20"), "unit_code": "MTR", "unit_price": Decimal("1.85"), "vat_rate": Decimal("19.00")},
    ],
}


def small_pdf(title: str, lines: list[str]) -> bytes:
    """One simple page, the visible side of the invoice."""
    from reportlab.lib.pagesizes import A4
    from reportlab.lib.units import mm
    from reportlab.pdfgen import canvas

    buf = io.BytesIO()
    c = canvas.Canvas(buf, pagesize=A4, invariant=True)
    c.setTitle(title)
    y = A4[1] - 25 * mm
    c.setFont("Helvetica-Bold", 14)
    c.drawString(20 * mm, y, title)
    c.setFont("Helvetica", 10)
    for line in lines:
        y -= 6 * mm
        c.drawString(20 * mm, y, line)
    c.showPage()
    c.save()
    return buf.getvalue()


def party(p, target, with_contact: bool):
    target.name = p["name"]
    target.address.line_one = p["street"]
    target.address.postcode = p["postcode"]
    target.address.city_name = p["city"]
    target.address.country_id = "DE"
    target.electronic_address.uri_ID = ("EM", p["email"])
    if with_contact:
        target.contact.person_name = p["contact"]
        target.contact.telephone.number = p["phone"]
        target.contact.email.address = p["email"]
        reg = TaxRegistration()
        reg.id = ("VA", p["vat_id"])
        target.tax_registrations.add(reg)


def build(inv: dict, attachment: tuple[str, bytes] | None) -> tuple[Document, dict]:
    doc = Document()
    doc.context.business_parameter.id = BUSINESS_PROCESS
    doc.context.guideline_parameter.id = inv["guideline"]
    doc.header.id = inv["number"]
    doc.header.type_code = inv["type_code"]
    doc.header.issue_date_time = inv["issue_date"]
    for text in inv["notes"]:
        n = IncludedNote()
        n.content = text
        doc.header.notes.add(n)

    party(SELLER, doc.trade.agreement.seller, True)
    party(BUYER, doc.trade.agreement.buyer, False)
    doc.trade.agreement.buyer_reference = inv["buyer_reference"]
    doc.trade.agreement.buyer_order.issuer_assigned_id = inv["order_reference"]
    if attachment:
        name, data = attachment
        ref = AdditionalReferencedDocument()
        ref.issuer_assigned_id = name
        ref.type_code = "916"
        ref.name = "Stundennachweis Oktober 2026"
        ref.attached_object = ("application/pdf", name, base64.b64encode(data).decode("ascii"))
        doc.trade.agreement.additional_references.add(ref)

    doc.trade.delivery.event.occurrence = inv["delivery_date"]

    st = doc.trade.settlement
    st.currency_code = "EUR"
    st.payment_reference = inv["number"]
    st.period.start = inv["period_start"]
    st.period.end = inv["period_end"]
    if "preceding_invoice" in inv:
        st.invoice_referenced_document.issuer_assigned_id = inv["preceding_invoice"][0]
        st.invoice_referenced_document.issue_date_time = inv["preceding_invoice"][1]

    means = PaymentMeans()
    means.type_code = "58"
    means.information.add("SEPA-Überweisung")
    means.payee_account.iban = SELLER["iban"]
    means.payee_account.account_name = SELLER["name"]
    means.payee_institution.bic = SELLER["bic"]
    st.payment_means.add(means)

    terms = PaymentTerms()
    terms.description = inv["payment_terms"]
    terms.due = inv["due_date"]
    st.terms.add(terms)

    basis: dict[Decimal, Decimal] = {}
    line_total = Decimal("0.00")
    for p in inv["lines"]:
        li = LineItem()
        li.document.line_id = p["line_id"]
        if p.get("note"):
            n = IncludedNote()
            n.content = p["note"]
            li.document.notes.add(n)
        li.product.name = p["name"]
        li.product.description = p["description"]
        li.agreement.net.amount = p["unit_price"]
        li.agreement.net.basis_quantity = (Decimal("1"), p["unit_code"])
        li.delivery.billed_quantity = (p["quantity"], p["unit_code"])
        li.settlement.trade_tax.type_code = "VAT"
        li.settlement.trade_tax.category_code = "S"
        li.settlement.trade_tax.rate_applicable_percent = p["vat_rate"]
        line_net = q(p["quantity"] * p["unit_price"])
        if p.get("allowance"):
            ac = LineAllowanceCharge()
            ac.indicator = False
            ac.actual_amount = p["allowance"]["amount"]
            ac.reason = p["allowance"]["reason"]
            li.settlement.allowance_charge.add(ac)
            line_net = q(line_net - p["allowance"]["amount"])
        li.settlement.monetary_summation.total_amount = line_net
        doc.trade.items.add(li)
        line_total += line_net
        basis[p["vat_rate"]] = basis.get(p["vat_rate"], Decimal("0.00")) + line_net

    allowance_total = Decimal("0.00")
    charge_total = Decimal("0.00")
    for key, is_charge in (("allowance", False), ("charge", True)):
        if key in inv:
            ac = TradeAllowanceCharge()
            ac.indicator = is_charge
            ac.actual_amount = inv[key]["amount"]
            ac.reason = inv[key]["reason"]
            ctt = CategoryTradeTax()
            ctt.type_code = "VAT"
            ctt.category_code = "S"
            ctt.rate_applicable_percent = inv[key]["vat_rate"]
            ac.trade_tax.add(ctt)
            st.allowance_charge.add(ac)
            if is_charge:
                charge_total += inv[key]["amount"]
                basis[inv[key]["vat_rate"]] += inv[key]["amount"]
            else:
                allowance_total += inv[key]["amount"]
                basis[inv[key]["vat_rate"]] -= inv[key]["amount"]

    tax_total = Decimal("0.00")
    for rate, b in sorted(basis.items(), reverse=True):
        tt = ApplicableTradeTax()
        tt.type_code = "VAT"
        tt.category_code = "S"
        tt.rate_applicable_percent = rate
        tt.basis_amount = b
        amount = q(b * rate / Decimal(100))
        tt.calculated_amount = amount
        st.trade_tax.add(tt)
        tax_total += amount

    tax_basis = line_total - allowance_total + charge_total
    ms = st.monetary_summation
    ms.line_total = line_total
    ms.charge_total = charge_total
    ms.allowance_total = allowance_total
    ms.tax_basis_total = tax_basis
    ms.tax_total = (tax_total, "EUR")
    ms.grand_total = tax_basis + tax_total
    ms.due_amount = tax_basis + tax_total

    summary = {"net": f"{tax_basis:.2f}", "tax": f"{tax_total:.2f}", "gross": f"{tax_basis + tax_total:.2f}"}
    return doc, summary


def invoice_pdf(inv: dict, attachment: tuple[str, bytes] | None, level: str) -> tuple[bytes, bytes]:
    """The hybrid PDF and the XML inside it."""
    doc, s = build(inv, attachment)
    xml = doc.serialize(schema="FACTUR-X_EN16931")
    etree.fromstring(xml)  # well-formed, beyond what the schema check did
    title = ("Rechnung " if inv["type_code"] == "380" else "Gutschrift ") + inv["number"]
    page = small_pdf(title, [
        f"{SELLER['name']}, {SELLER['street']}, {SELLER['postcode']} {SELLER['city']}",
        f"an {BUYER['name']}, {BUYER['street']}, {BUYER['postcode']} {BUYER['city']}",
        f"Datum {inv['issue_date']:%d.%m.%Y}, Kundenreferenz {inv['buyer_reference']}",
        f"Netto {s['net']} EUR, USt {s['tax']} EUR, Gesamt {s['gross']} EUR",
        "Diese PDF enthält die Rechnung als strukturiertes XML (Factur-X / ZUGFeRD).",
    ])
    return attach_xml(page, xml, level=level), xml


def with_object_streams(pdf: bytes) -> bytes:
    """Rewrites the PDF with object streams and a cross-reference stream (PDF 1.5)."""
    out = io.BytesIO()
    with pikepdf.open(io.BytesIO(pdf)) as p:
        p.save(out, object_stream_mode=pikepdf.ObjectStreamMode.generate, compress_streams=True,
               deterministic_id=True)
    result = out.getvalue()
    # What the test relies on: the catalog and the name tree are not readable as text.
    if b"/EmbeddedFiles" in result or b"/ObjStm" not in result or b"/XRef" not in result:
        raise SystemExit("object stream variant is not what the tests expect")
    return result


def with_incremental_update(pdf: bytes, new_xml: bytes) -> bytes:
    """Appends an update section (with /Prev) that replaces the embedded XML stream."""
    reader = PdfReader(io.BytesIO(pdf))
    root = reader.trailer["/Root"]
    spec = root["/Names"]["/EmbeddedFiles"]["/Names"][1].get_object()
    file_ref = spec["/EF"]["/F"].indirect_reference
    num = file_ref.idnum

    prev = int(re.findall(rb"startxref\s+(\d+)", pdf[-2048:])[-1])
    size = int(reader.trailer["/Size"])
    packed = zlib.compress(new_xml, 9)
    body = (
        f"{num} 0 obj\n<< /Type /EmbeddedFile /Subtype /text#2Fxml /Filter /FlateDecode "
        f"/Length {len(packed)} /Params << /Size {len(new_xml)} >> >>\nstream\n"
    ).encode("ascii") + packed + b"\nendstream\nendobj\n"

    update = bytearray(pdf)
    if not update.endswith(b"\n"):
        update += b"\n"
    offset = len(update)
    update += body
    xref_pos = len(update)
    trailer = f"<< /Size {size} /Root {root.indirect_reference.idnum} 0 R /Prev {prev}"
    if "/Info" in reader.trailer and reader.trailer.raw_get("/Info").idnum:
        trailer += f" /Info {reader.trailer.raw_get('/Info').idnum} 0 R"
    trailer += " >>"
    update += f"xref\n{num} 1\n{offset:010d} 00000 n \ntrailer\n{trailer}\nstartxref\n{xref_pos}\n%%EOF\n".encode("ascii")
    return bytes(update)


ZUGFERD1_XML = """<?xml version="1.0" encoding="UTF-8"?>
<rsm:CrossIndustryDocument xmlns:rsm="urn:ferd:CrossIndustryDocument:invoice:1p0"
    xmlns:ram="urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:12"
    xmlns:udt="urn:un:unece:uncefact:data:standard:UnqualifiedDataType:15"
    xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
  <rsm:SpecifiedExchangedDocumentContext>
    <ram:TestIndicator><udt:Indicator>true</udt:Indicator></ram:TestIndicator>
    <ram:GuidelineSpecifiedDocumentContextParameter>
      <ram:ID>urn:ferd:CrossIndustryDocument:invoice:1p0:basic</ram:ID>
    </ram:GuidelineSpecifiedDocumentContextParameter>
  </rsm:SpecifiedExchangedDocumentContext>
  <rsm:HeaderExchangedDocument>
    <ram:ID>MU-2026-0100</ram:ID>
    <ram:Name>RECHNUNG</ram:Name>
    <ram:TypeCode>380</ram:TypeCode>
    <ram:IssueDateTime><udt:DateTimeString format="102">20261020</udt:DateTimeString></ram:IssueDateTime>
    <ram:IncludedNote><ram:Content>Beispieldokument im Format ZUGFeRD 1.0, frei erfunden.</ram:Content></ram:IncludedNote>
  </rsm:HeaderExchangedDocument>
  <rsm:SpecifiedSupplyChainTradeTransaction>
    <ram:ApplicableSupplyChainTradeAgreement>
      <ram:BuyerReference>KUNDE-0001</ram:BuyerReference>
      <ram:SellerTradeParty>
        <ram:Name>Musterelektrik GmbH</ram:Name>
        <ram:PostalTradeAddress>
          <ram:PostcodeCode>12345</ram:PostcodeCode>
          <ram:LineOne>Musterweg 1</ram:LineOne>
          <ram:CityName>Musterstadt</ram:CityName>
          <ram:CountryID>DE</ram:CountryID>
        </ram:PostalTradeAddress>
        <ram:SpecifiedTaxRegistration><ram:ID schemeID="VA">DE123456789</ram:ID></ram:SpecifiedTaxRegistration>
      </ram:SellerTradeParty>
      <ram:BuyerTradeParty>
        <ram:Name>Beispielbäckerei e.K.</ram:Name>
        <ram:PostalTradeAddress>
          <ram:PostcodeCode>54321</ram:PostcodeCode>
          <ram:LineOne>Beispielstraße 2</ram:LineOne>
          <ram:CityName>Beispielstadt</ram:CityName>
          <ram:CountryID>DE</ram:CountryID>
        </ram:PostalTradeAddress>
      </ram:BuyerTradeParty>
    </ram:ApplicableSupplyChainTradeAgreement>
    <ram:ApplicableSupplyChainTradeDelivery>
      <ram:ActualDeliverySupplyChainEvent>
        <ram:OccurrenceDateTime><udt:DateTimeString format="102">20261015</udt:DateTimeString></ram:OccurrenceDateTime>
      </ram:ActualDeliverySupplyChainEvent>
    </ram:ApplicableSupplyChainTradeDelivery>
    <ram:ApplicableSupplyChainTradeSettlement>
      <ram:PaymentReference>MU-2026-0100</ram:PaymentReference>
      <ram:InvoiceCurrencyCode>EUR</ram:InvoiceCurrencyCode>
      <ram:SpecifiedTradeSettlementPaymentMeans>
        <ram:TypeCode>31</ram:TypeCode>
        <ram:PayeePartyCreditorFinancialAccount><ram:IBANID>DE89370400440532013000</ram:IBANID></ram:PayeePartyCreditorFinancialAccount>
        <ram:PayeeSpecifiedCreditorFinancialInstitution><ram:BICID>COBADEFFXXX</ram:BICID></ram:PayeeSpecifiedCreditorFinancialInstitution>
      </ram:SpecifiedTradeSettlementPaymentMeans>
      <ram:ApplicableTradeTax>
        <ram:CalculatedAmount currencyID="EUR">19.00</ram:CalculatedAmount>
        <ram:TypeCode>VAT</ram:TypeCode>
        <ram:BasisAmount currencyID="EUR">100.00</ram:BasisAmount>
        <ram:ApplicablePercent>19.00</ram:ApplicablePercent>
      </ram:ApplicableTradeTax>
      <ram:SpecifiedTradePaymentTerms>
        <ram:Description>Zahlbar bis 03.11.2026 ohne Abzug.</ram:Description>
      </ram:SpecifiedTradePaymentTerms>
      <ram:SpecifiedTradeSettlementMonetarySummation>
        <ram:LineTotalAmount currencyID="EUR">100.00</ram:LineTotalAmount>
        <ram:ChargeTotalAmount currencyID="EUR">0.00</ram:ChargeTotalAmount>
        <ram:AllowanceTotalAmount currencyID="EUR">0.00</ram:AllowanceTotalAmount>
        <ram:TaxBasisTotalAmount currencyID="EUR">100.00</ram:TaxBasisTotalAmount>
        <ram:TaxTotalAmount currencyID="EUR">19.00</ram:TaxTotalAmount>
        <ram:GrandTotalAmount currencyID="EUR">119.00</ram:GrandTotalAmount>
        <ram:DuePayableAmount currencyID="EUR">119.00</ram:DuePayableAmount>
      </ram:SpecifiedTradeSettlementMonetarySummation>
    </ram:ApplicableSupplyChainTradeSettlement>
    <ram:IncludedSupplyChainTradeLineItem>
      <ram:AssociatedDocumentLineDocument><ram:LineID>1</ram:LineID></ram:AssociatedDocumentLineDocument>
      <ram:SpecifiedSupplyChainTradeAgreement>
        <ram:NetPriceProductTradePrice>
          <ram:ChargeAmount currencyID="EUR">50.00</ram:ChargeAmount>
          <ram:BasisQuantity unitCode="C62">1</ram:BasisQuantity>
        </ram:NetPriceProductTradePrice>
      </ram:SpecifiedSupplyChainTradeAgreement>
      <ram:SpecifiedSupplyChainTradeDelivery>
        <ram:BilledQuantity unitCode="C62">2</ram:BilledQuantity>
      </ram:SpecifiedSupplyChainTradeDelivery>
      <ram:SpecifiedSupplyChainTradeSettlement>
        <ram:ApplicableTradeTax>
          <ram:TypeCode>VAT</ram:TypeCode>
          <ram:ApplicablePercent>19.00</ram:ApplicablePercent>
        </ram:ApplicableTradeTax>
        <ram:SpecifiedTradeSettlementMonetarySummation>
          <ram:LineTotalAmount currencyID="EUR">100.00</ram:LineTotalAmount>
        </ram:SpecifiedTradeSettlementMonetarySummation>
      </ram:SpecifiedSupplyChainTradeSettlement>
      <ram:SpecifiedTradeProduct><ram:Name>Beispielartikel</ram:Name></ram:SpecifiedTradeProduct>
    </ram:IncludedSupplyChainTradeLineItem>
  </rsm:SpecifiedSupplyChainTradeTransaction>
</rsm:CrossIndustryDocument>
"""


def zugferd1_pdf() -> bytes:
    """A PDF with a ZUGFeRD 1.0 attachment, built the way such files are: one page, one attached XML."""
    xml = ZUGFERD1_XML.encode("utf-8")
    etree.fromstring(xml)
    page = small_pdf("Rechnung MU-2026-0100", [
        f"{SELLER['name']}, {SELLER['street']}, {SELLER['postcode']} {SELLER['city']}",
        f"an {BUYER['name']}, {BUYER['street']}, {BUYER['postcode']} {BUYER['city']}",
        "Diese PDF enthält die Rechnung als ZUGFeRD 1.0 (nur zum Testen der Erkennung).",
    ])
    out = io.BytesIO()
    with pikepdf.open(io.BytesIO(page)) as p:
        spec = pikepdf.AttachedFileSpec(p, xml, mime_type="text/xml", description="ZUGFeRD 1.0 invoice data",
                                        relationship=pikepdf.Name.Alternative)
        spec.filename = "ZUGFeRD-invoice.xml"
        p.attachments["ZUGFeRD-invoice.xml"] = spec
        p.save(out, deterministic_id=True)
    return out.getvalue()


def main() -> int:
    OUT.mkdir(parents=True, exist_ok=True)
    timesheet = small_pdf("Stundennachweis Oktober 2026", [
        "19.10.2026  2 Monteure  je 4,0 h", "20.10.2026  2 Monteure  je 4,5 h", "Summe 17,0 h"])

    en16931, xml = invoice_pdf(INVOICE_EN16931, None, "EN 16931")
    xrechnung, _ = invoice_pdf(INVOICE_XRECHNUNG, ("Stundennachweis_Oktober_2026.pdf", timesheet), "XRECHNUNG")
    credit, _ = invoice_pdf(CREDIT_NOTE, None, "EN 16931")

    corrected_doc, _ = build(INVOICE_EN16931_CORRECTED, None)
    corrected_xml = corrected_doc.serialize(schema="FACTUR-X_EN16931")

    files = {
        "factur-x-en16931.pdf": en16931,
        "factur-x-xrechnung.pdf": xrechnung,
        "factur-x-creditnote.pdf": credit,
        "factur-x-en16931-objstm.pdf": with_object_streams(en16931),
        "factur-x-en16931-update.pdf": with_incremental_update(en16931, corrected_xml),
        "zugferd1.pdf": zugferd1_pdf(),
    }
    for name, data in files.items():
        (OUT / name).write_bytes(data)
        print(f"{name}: {len(data)} bytes")
    return 0


if __name__ == "__main__":
    sys.exit(main())
