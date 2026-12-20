# Fields (derived from tests/golden, do not edit by hand)

Generated with `py -3.11 scripts/mapping/field-list.py`. For each field: XR element name, parent group(s), attributes, number of golden files with the field, source paths per syntax (positional predicates removed).

## BG-1 INVOICE_NOTE

- Parents: -; in 77 golden files
- UBL: `/Invoice`
- UBL: `/ns0:CreditNote`
- UBL: `/ns0:Invoice`
- UBL: `/ubl:Invoice`
- CII: `/rsm:CrossIndustryInvoice/rsm:ExchangedDocument/ram:IncludedNote`

## BG-2 PROCESS_CONTROL

- Parents: -; in 106 golden files
- UBL: `/Invoice`
- UBL: `/ns0:CreditNote`
- UBL: `/ns0:Invoice`
- UBL: `/ubl:Invoice`
- CII: `/rsm:CrossIndustryInvoice/rsm:ExchangedDocumentContext`

## BG-3 PRECEDING_INVOICE_REFERENCE

- Parents: -; in 18 golden files
- UBL: `/Invoice/cac:BillingReference/cac:InvoiceDocumentReference`
- UBL: `/ns0:CreditNote/cac:BillingReference/cac:InvoiceDocumentReference`
- UBL: `/ns0:Invoice/cac:BillingReference/cac:InvoiceDocumentReference`
- UBL: `/ubl:Invoice/cac:BillingReference/cac:InvoiceDocumentReference`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:InvoiceReferencedDocument`

## BG-4 SELLER

- Parents: -; in 106 golden files
- UBL: `/Invoice/cac:AccountingSupplierParty`
- UBL: `/ns0:CreditNote/cac:AccountingSupplierParty`
- UBL: `/ns0:Invoice/cac:AccountingSupplierParty`
- UBL: `/ubl:Invoice/cac:AccountingSupplierParty`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTradeParty`

## BG-5 SELLER_POSTAL_ADDRESS

- Parents: BG-4; in 106 golden files
- UBL: `/Invoice/cac:AccountingSupplierParty/cac:Party/cac:PostalAddress`
- UBL: `/ns0:CreditNote/cac:AccountingSupplierParty/cac:Party/cac:PostalAddress`
- UBL: `/ns0:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PostalAddress`
- UBL: `/ubl:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PostalAddress`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTradeParty/ram:PostalTradeAddress`

## BG-6 SELLER_CONTACT

- Parents: BG-4; in 106 golden files
- UBL: `/Invoice/cac:AccountingSupplierParty/cac:Party/cac:Contact`
- UBL: `/ns0:CreditNote/cac:AccountingSupplierParty/cac:Party/cac:Contact`
- UBL: `/ns0:Invoice/cac:AccountingSupplierParty/cac:Party/cac:Contact`
- UBL: `/ubl:Invoice/cac:AccountingSupplierParty/cac:Party/cac:Contact`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTradeParty/ram:DefinedTradeContact`

## BG-7 BUYER

- Parents: -; in 106 golden files
- UBL: `/Invoice/cac:AccountingCustomerParty`
- UBL: `/ns0:CreditNote/cac:AccountingCustomerParty`
- UBL: `/ns0:Invoice/cac:AccountingCustomerParty`
- UBL: `/ubl:Invoice/cac:AccountingCustomerParty`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:BuyerTradeParty`

## BG-8 BUYER_POSTAL_ADDRESS

- Parents: BG-7; in 106 golden files
- UBL: `/Invoice/cac:AccountingCustomerParty/cac:Party/cac:PostalAddress`
- UBL: `/ns0:CreditNote/cac:AccountingCustomerParty/cac:Party/cac:PostalAddress`
- UBL: `/ns0:Invoice/cac:AccountingCustomerParty/cac:Party/cac:PostalAddress`
- UBL: `/ubl:Invoice/cac:AccountingCustomerParty/cac:Party/cac:PostalAddress`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:BuyerTradeParty/ram:PostalTradeAddress`

## BG-9 BUYER_CONTACT

- Parents: BG-7; in 54 golden files
- UBL: `/Invoice/cac:AccountingCustomerParty/cac:Party/cac:Contact`
- UBL: `/ns0:CreditNote/cac:AccountingCustomerParty/cac:Party/cac:Contact`
- UBL: `/ns0:Invoice/cac:AccountingCustomerParty/cac:Party/cac:Contact`
- UBL: `/ubl:Invoice/cac:AccountingCustomerParty/cac:Party/cac:Contact`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:BuyerTradeParty/ram:DefinedTradeContact`

## BG-10 PAYEE

- Parents: -; in 31 golden files
- UBL: `/Invoice/cac:PayeeParty`
- UBL: `/ns0:CreditNote/cac:PayeeParty`
- UBL: `/ns0:Invoice/cac:PayeeParty`
- UBL: `/ubl:Invoice/cac:PayeeParty`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:PayeeTradeParty`

## BG-11 SELLER_TAX_REPRESENTATIVE_PARTY

- Parents: -; in 22 golden files
- UBL: `/Invoice/cac:TaxRepresentativeParty`
- UBL: `/ubl:Invoice/cac:TaxRepresentativeParty`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTaxRepresentativeTradeParty`

## BG-12 SELLER_TAX_REPRESENTATIVE_POSTAL_ADDRESS

- Parents: BG-11; in 22 golden files
- UBL: `/Invoice/cac:TaxRepresentativeParty/cac:PostalAddress`
- UBL: `/ubl:Invoice/cac:TaxRepresentativeParty/cac:PostalAddress`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTaxRepresentativeTradeParty/ram:PostalTradeAddress`

## BG-13 DELIVERY_INFORMATION

- Parents: -; in 53 golden files
- UBL: `/Invoice/cac:Delivery`
- UBL: `/ns0:CreditNote/cac:Delivery`
- UBL: `/ns0:Invoice/cac:Delivery`
- UBL: `/ubl:Invoice/cac:Delivery`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction`

## BG-14 INVOICING_PERIOD

- Parents: -; in 54 golden files
- UBL: `/Invoice/cac:InvoicePeriod`
- UBL: `/ns0:CreditNote/cac:InvoicePeriod`
- UBL: `/ns0:Invoice/cac:InvoicePeriod`
- UBL: `/ubl:Invoice/cac:InvoicePeriod`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:BillingSpecifiedPeriod`

## BG-15 DELIVER_TO_ADDRESS

- Parents: BG-13; in 41 golden files
- UBL: `/Invoice/cac:Delivery/cac:DeliveryLocation/cac:Address`
- UBL: `/ns0:CreditNote/cac:Delivery/cac:DeliveryLocation/cac:Address`
- UBL: `/ns0:Invoice/cac:Delivery/cac:DeliveryLocation/cac:Address`
- UBL: `/ubl:Invoice/cac:Delivery/cac:DeliveryLocation/cac:Address`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeDelivery/ram:ShipToTradeParty/ram:PostalTradeAddress`

## BG-16 PAYMENT_INSTRUCTIONS

- Parents: -; in 105 golden files
- UBL: `/Invoice`
- UBL: `/ns0:CreditNote`
- UBL: `/ns0:Invoice`
- UBL: `/ubl:Invoice`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeSettlementPaymentMeans`

## BG-17 CREDIT_TRANSFER

- Parents: BG-16; in 84 golden files
- UBL: `/Invoice/cac:PaymentMeans/cac:PayeeFinancialAccount`
- UBL: `/ns0:CreditNote/cac:PaymentMeans/cac:PayeeFinancialAccount`
- UBL: `/ns0:Invoice/cac:PaymentMeans/cac:PayeeFinancialAccount`
- UBL: `/ubl:Invoice/cac:PaymentMeans/cac:PayeeFinancialAccount`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeSettlementPaymentMeans/ram:PayeePartyCreditorFinancialAccount`

## BG-18 PAYMENT_CARD_INFORMATION

- Parents: BG-16; in 6 golden files
- UBL: `/Invoice/cac:PaymentMeans/cac:CardAccount`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeSettlementPaymentMeans/ram:ApplicableTradeSettlementFinancialCard`

## BG-19 DIRECT_DEBIT

- Parents: BG-16; in 13 golden files
- UBL: `/Invoice/cac:PaymentMeans/cac:PaymentMandate`
- UBL: `/ns0:CreditNote/cac:PaymentMeans/cac:PaymentMandate`
- UBL: `/ns0:Invoice/cac:PaymentMeans/cac:PaymentMandate`
- UBL: `/ubl:Invoice/cac:PaymentMeans/cac:PaymentMandate`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement`

## BG-20 DOCUMENT_LEVEL_ALLOWANCES

- Parents: -; in 30 golden files
- UBL: `/Invoice/cac:AllowanceCharge`
- UBL: `/ns0:CreditNote/cac:AllowanceCharge`
- UBL: `/ns0:Invoice/cac:AllowanceCharge`
- UBL: `/ubl:Invoice/cac:AllowanceCharge`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeAllowanceCharge`

## BG-21 DOCUMENT_LEVEL_CHARGES

- Parents: -; in 34 golden files
- UBL: `/Invoice/cac:AllowanceCharge`
- UBL: `/ns0:CreditNote/cac:AllowanceCharge`
- UBL: `/ns0:Invoice/cac:AllowanceCharge`
- UBL: `/ubl:Invoice/cac:AllowanceCharge`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeAllowanceCharge`

## BG-22 DOCUMENT_TOTALS

- Parents: -; in 106 golden files
- UBL: `/Invoice/cac:LegalMonetaryTotal`
- UBL: `/ns0:CreditNote/cac:LegalMonetaryTotal`
- UBL: `/ns0:Invoice/cac:LegalMonetaryTotal`
- UBL: `/ubl:Invoice/cac:LegalMonetaryTotal`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeSettlementHeaderMonetarySummation`

## BG-23 VAT_BREAKDOWN

- Parents: -; in 106 golden files
- UBL: `/Invoice/cac:TaxTotal/cac:TaxSubtotal`
- UBL: `/ns0:CreditNote/cac:TaxTotal/cac:TaxSubtotal`
- UBL: `/ns0:Invoice/cac:TaxTotal/cac:TaxSubtotal`
- UBL: `/ubl:Invoice/cac:TaxTotal/cac:TaxSubtotal`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax`

## BG-24 ADDITIONAL_SUPPORTING_DOCUMENTS

- Parents: -; in 40 golden files
- UBL: `/Invoice/cac:AdditionalDocumentReference`
- UBL: `/ns0:CreditNote/cac:AdditionalDocumentReference`
- UBL: `/ns0:Invoice/cac:AdditionalDocumentReference`
- UBL: `/ubl:Invoice/cac:AdditionalDocumentReference`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:AdditionalReferencedDocument`

## BG-25 INVOICE_LINE

- Parents: -; in 106 golden files
- UBL: `/Invoice/cac:InvoiceLine`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine`
- UBL: `/ns0:Invoice/cac:InvoiceLine`
- UBL: `/ubl:Invoice/cac:InvoiceLine`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem`

## BG-26 INVOICE_LINE_PERIOD

- Parents: BG-25; in 41 golden files
- UBL: `/Invoice/cac:InvoiceLine/cac:InvoicePeriod`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cac:InvoicePeriod`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cac:InvoicePeriod`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:InvoicePeriod`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedLineTradeSettlement/ram:BillingSpecifiedPeriod`

## BG-27 INVOICE_LINE_ALLOWANCES

- Parents: BG-25; in 19 golden files
- UBL: `/Invoice/cac:InvoiceLine/cac:AllowanceCharge`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cac:AllowanceCharge`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cac:AllowanceCharge`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedLineTradeSettlement/ram:SpecifiedTradeAllowanceCharge`

## BG-28 INVOICE_LINE_CHARGES

- Parents: BG-25; in 18 golden files
- UBL: `/Invoice/cac:InvoiceLine/cac:AllowanceCharge`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cac:AllowanceCharge`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cac:AllowanceCharge`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedLineTradeSettlement/ram:SpecifiedTradeAllowanceCharge`

## BG-29 PRICE_DETAILS

- Parents: BG-25; in 106 golden files
- UBL: `/Invoice/cac:InvoiceLine/cac:Price`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cac:Price`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cac:Price`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:Price`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedLineTradeAgreement`

## BG-30 LINE_VAT_INFORMATION

- Parents: BG-25; in 106 golden files
- UBL: `/Invoice/cac:InvoiceLine/cac:Item/cac:ClassifiedTaxCategory`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cac:Item/cac:ClassifiedTaxCategory`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cac:Item/cac:ClassifiedTaxCategory`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:Item/cac:ClassifiedTaxCategory`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedLineTradeSettlement/ram:ApplicableTradeTax`

## BG-31 ITEM_INFORMATION

- Parents: BG-25; in 106 golden files
- UBL: `/Invoice/cac:InvoiceLine/cac:Item`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cac:Item`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cac:Item`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:Item`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedTradeProduct`

## BG-32 ITEM_ATTRIBUTES

- Parents: BG-31; in 19 golden files
- UBL: `/Invoice/cac:InvoiceLine/cac:Item/cac:AdditionalItemProperty`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cac:Item/cac:AdditionalItemProperty`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cac:Item/cac:AdditionalItemProperty`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:Item/cac:AdditionalItemProperty`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedTradeProduct/ram:ApplicableProductCharacteristic`

## BT-1 Invoice_number

- Parents: -; in 106 golden files
- UBL: `/Invoice/cbc:ID`
- UBL: `/ns0:CreditNote/cbc:ID`
- UBL: `/ns0:Invoice/cbc:ID`
- UBL: `/ubl:Invoice/cbc:ID`
- CII: `/rsm:CrossIndustryInvoice/rsm:ExchangedDocument/ram:ID`

## BT-2 Invoice_issue_date

- Parents: -; in 106 golden files
- UBL: `/Invoice/cbc:IssueDate`
- UBL: `/ns0:CreditNote/cbc:IssueDate`
- UBL: `/ns0:Invoice/cbc:IssueDate`
- UBL: `/ubl:Invoice/cbc:IssueDate`
- CII: `/rsm:CrossIndustryInvoice/rsm:ExchangedDocument/ram:IssueDateTime/udt:DateTimeString`

## BT-3 Invoice_type_code

- Parents: -; in 106 golden files
- UBL: `/Invoice/cbc:InvoiceTypeCode`
- UBL: `/ns0:CreditNote/cbc:CreditNoteTypeCode`
- UBL: `/ns0:Invoice/cbc:InvoiceTypeCode`
- UBL: `/ubl:Invoice/cbc:InvoiceTypeCode`
- CII: `/rsm:CrossIndustryInvoice/rsm:ExchangedDocument/ram:TypeCode`

## BT-5 Invoice_currency_code

- Parents: -; in 106 golden files
- UBL: `/Invoice/cbc:DocumentCurrencyCode`
- UBL: `/ns0:CreditNote/cbc:DocumentCurrencyCode`
- UBL: `/ns0:Invoice/cbc:DocumentCurrencyCode`
- UBL: `/ubl:Invoice/cbc:DocumentCurrencyCode`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:InvoiceCurrencyCode`

## BT-6 VAT_accounting_currency_code

- Parents: -; in 20 golden files
- UBL: `/Invoice/cbc:TaxCurrencyCode`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:TaxCurrencyCode`

## BT-7 Value_added_tax_point_date

- Parents: -; in 18 golden files
- UBL: `/Invoice/cbc:TaxPointDate`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax/ram:TaxPointDate/udt:DateString`

## BT-8 Value_added_tax_point_date_code

- Parents: -; in 2 golden files
- UBL: `/Invoice/cac:InvoicePeriod/cbc:DescriptionCode`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax/ram:DueDateTypeCode`

## BT-9 Payment_due_date

- Parents: -; in 72 golden files
- UBL: `/Invoice/cbc:DueDate`
- UBL: `/ns0:Invoice/cbc:DueDate`
- UBL: `/ubl:Invoice/cbc:DueDate`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradePaymentTerms/ram:DueDateDateTime`

## BT-10 Buyer_reference

- Parents: -; in 106 golden files
- UBL: `/Invoice/cbc:BuyerReference`
- UBL: `/ns0:CreditNote/cbc:BuyerReference`
- UBL: `/ns0:Invoice/cbc:BuyerReference`
- UBL: `/ubl:Invoice/cbc:BuyerReference`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:BuyerReference`

## BT-11 Project_reference

- Parents: -; in 40 golden files
- UBL: `/Invoice/cac:ProjectReference/cbc:ID`
- UBL: `/ns0:CreditNote/cac:AdditionalDocumentReference/cbc:ID`
- UBL: `/ns0:Invoice/cac:ProjectReference/cbc:ID`
- UBL: `/ubl:Invoice/cac:ProjectReference/cbc:ID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SpecifiedProcuringProject/ram:ID`

## BT-12 Contract_reference

- Parents: -; in 50 golden files
- UBL: `/Invoice/cac:ContractDocumentReference/cbc:ID`
- UBL: `/ns0:CreditNote/cac:ContractDocumentReference/cbc:ID`
- UBL: `/ns0:Invoice/cac:ContractDocumentReference/cbc:ID`
- UBL: `/ubl:Invoice/cac:ContractDocumentReference/cbc:ID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:ContractReferencedDocument/ram:IssuerAssignedID`

## BT-13 Purchase_order_reference

- Parents: -; in 54 golden files
- UBL: `/Invoice/cac:OrderReference/cbc:ID`
- UBL: `/ns0:CreditNote/cac:OrderReference/cbc:ID`
- UBL: `/ns0:Invoice/cac:OrderReference/cbc:ID`
- UBL: `/ubl:Invoice/cac:OrderReference/cbc:ID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:BuyerOrderReferencedDocument/ram:IssuerAssignedID`

## BT-14 Sales_order_reference

- Parents: -; in 43 golden files
- UBL: `/Invoice/cac:OrderReference/cbc:SalesOrderID`
- UBL: `/ns0:CreditNote/cac:OrderReference/cbc:SalesOrderID`
- UBL: `/ns0:Invoice/cac:OrderReference/cbc:SalesOrderID`
- UBL: `/ubl:Invoice/cac:OrderReference/cbc:SalesOrderID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerOrderReferencedDocument/ram:IssuerAssignedID`

## BT-15 Receiving_advice_reference

- Parents: -; in 12 golden files
- UBL: `/Invoice/cac:ReceiptDocumentReference/cbc:ID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeDelivery/ram:ReceivingAdviceReferencedDocument/ram:IssuerAssignedID`

## BT-16 Despatch_advice_reference

- Parents: -; in 12 golden files
- UBL: `/Invoice/cac:DespatchDocumentReference/cbc:ID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeDelivery/ram:DespatchAdviceReferencedDocument/ram:IssuerAssignedID`

## BT-17 Tender_or_lot_reference

- Parents: -; in 28 golden files
- UBL: `/Invoice/cac:OriginatorDocumentReference/cbc:ID`
- UBL: `/ns0:CreditNote/cac:OriginatorDocumentReference/cbc:ID`
- UBL: `/ns0:Invoice/cac:OriginatorDocumentReference/cbc:ID`
- UBL: `/ubl:Invoice/cac:OriginatorDocumentReference/cbc:ID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:AdditionalReferencedDocument/ram:IssuerAssignedID`

## BT-18 Invoiced_object_identifier

- Parents: -; in 12 golden files
- UBL: `/Invoice/cac:AdditionalDocumentReference/cbc:ID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:AdditionalReferencedDocument/ram:IssuerAssignedID`

## BT-19 Buyer_accounting_reference

- Parents: -; in 12 golden files
- UBL: `/Invoice/cbc:AccountingCost`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:ReceivableSpecifiedTradeAccountingAccount/ram:ID`

## BT-20 Payment_terms

- Parents: -; in 90 golden files
- UBL: `/Invoice/cac:PaymentTerms/cbc:Note`
- UBL: `/ns0:CreditNote/cac:PaymentTerms/cbc:Note`
- UBL: `/ns0:Invoice/cac:PaymentTerms/cbc:Note`
- UBL: `/ubl:Invoice/cac:PaymentTerms/cbc:Note`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradePaymentTerms/ram:Description`

## BT-21 Invoice_note_subject_code

- Parents: BG-1; in 31 golden files
- CII: `/rsm:CrossIndustryInvoice/rsm:ExchangedDocument/ram:IncludedNote/ram:SubjectCode`

## BT-22 Invoice_note

- Parents: BG-1; in 77 golden files
- UBL: `/Invoice/cbc:Note`
- UBL: `/ns0:CreditNote/cbc:Note`
- UBL: `/ns0:Invoice/cbc:Note`
- UBL: `/ubl:Invoice/cbc:Note`
- CII: `/rsm:CrossIndustryInvoice/rsm:ExchangedDocument/ram:IncludedNote/ram:Content`

## BT-23 Business_process_type

- Parents: BG-2; in 105 golden files
- UBL: `/Invoice`
- UBL: `/ns0:CreditNote`
- UBL: `/ns0:Invoice`
- UBL: `/ubl:Invoice`
- CII: `/rsm:CrossIndustryInvoice/rsm:ExchangedDocumentContext/ram:BusinessProcessSpecifiedDocumentContextParameter/ram:ID`

## BT-24 Specification_identifier

- Parents: BG-2; in 106 golden files
- UBL: `/Invoice`
- UBL: `/ns0:CreditNote`
- UBL: `/ns0:Invoice`
- UBL: `/ubl:Invoice`
- CII: `/rsm:CrossIndustryInvoice/rsm:ExchangedDocumentContext/ram:GuidelineSpecifiedDocumentContextParameter/ram:ID`

## BT-25 Preceding_Invoice_reference

- Parents: BG-3; in 18 golden files
- UBL: `/Invoice/cac:BillingReference/cac:InvoiceDocumentReference/cbc:ID`
- UBL: `/ns0:CreditNote/cac:BillingReference/cac:InvoiceDocumentReference/cbc:ID`
- UBL: `/ns0:Invoice/cac:BillingReference/cac:InvoiceDocumentReference/cbc:ID`
- UBL: `/ubl:Invoice/cac:BillingReference/cac:InvoiceDocumentReference/cbc:ID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:InvoiceReferencedDocument/ram:IssuerAssignedID`

## BT-26 Preceding_Invoice_issue_date

- Parents: BG-3; in 15 golden files
- UBL: `/Invoice/cac:BillingReference/cac:InvoiceDocumentReference/cbc:IssueDate`
- UBL: `/ns0:CreditNote/cac:BillingReference/cac:InvoiceDocumentReference/cbc:IssueDate`
- UBL: `/ns0:Invoice/cac:BillingReference/cac:InvoiceDocumentReference/cbc:IssueDate`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:InvoiceReferencedDocument/ram:FormattedIssueDateTime/qdt:DateTimeString`

## BT-27 Seller_name

- Parents: BG-4; in 106 golden files
- UBL: `/Invoice/cac:AccountingSupplierParty/cac:Party/cac:PartyLegalEntity/cbc:RegistrationName`
- UBL: `/ns0:CreditNote/cac:AccountingSupplierParty/cac:Party/cac:PartyLegalEntity/cbc:RegistrationName`
- UBL: `/ns0:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PartyLegalEntity/cbc:RegistrationName`
- UBL: `/ubl:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PartyLegalEntity/cbc:RegistrationName`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTradeParty/ram:Name`

## BT-28 Seller_trading_name

- Parents: BG-4; in 70 golden files
- UBL: `/Invoice/cac:AccountingSupplierParty/cac:Party/cac:PartyName/cbc:Name`
- UBL: `/ns0:CreditNote/cac:AccountingSupplierParty/cac:Party/cac:PartyName/cbc:Name`
- UBL: `/ns0:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PartyName/cbc:Name`
- UBL: `/ubl:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PartyName/cbc:Name`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTradeParty/ram:SpecifiedLegalOrganization/ram:TradingBusinessName`

## BT-29 Seller_identifier

- Parents: BG-4; in 41 golden files; attributes: scheme_identifier
- UBL: `/Invoice/cac:AccountingSupplierParty/cac:Party/cac:PartyIdentification/cbc:ID`
- UBL: `/ns0:CreditNote/cac:AccountingSupplierParty/cac:Party/cac:PartyIdentification/cbc:ID`
- UBL: `/ns0:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PartyIdentification/cbc:ID`
- UBL: `/ubl:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PartyIdentification/cbc:ID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTradeParty/ram:GlobalID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTradeParty/ram:ID`

## BT-30 Seller_legal_registration_identifier

- Parents: BG-4; in 71 golden files; attributes: scheme_identifier
- UBL: `/Invoice/cac:AccountingSupplierParty/cac:Party/cac:PartyLegalEntity/cbc:CompanyID`
- UBL: `/ns0:CreditNote/cac:AccountingSupplierParty/cac:Party/cac:PartyLegalEntity/cbc:CompanyID`
- UBL: `/ns0:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PartyLegalEntity/cbc:CompanyID`
- UBL: `/ubl:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PartyLegalEntity/cbc:CompanyID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTradeParty/ram:SpecifiedLegalOrganization/ram:ID`

## BT-31 Seller_VAT_identifier

- Parents: BG-4; in 102 golden files; attributes: scheme_identifier
- UBL: `/Invoice/cac:AccountingSupplierParty/cac:Party/cac:PartyTaxScheme/cbc:CompanyID`
- UBL: `/ns0:CreditNote/cac:AccountingSupplierParty/cac:Party/cac:PartyTaxScheme/cbc:CompanyID`
- UBL: `/ns0:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PartyTaxScheme/cbc:CompanyID`
- UBL: `/ubl:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PartyTaxScheme/cbc:CompanyID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTradeParty/ram:SpecifiedTaxRegistration/ram:ID`

## BT-32 Seller_tax_registration_identifier

- Parents: BG-4; in 42 golden files; attributes: scheme_identifier
- UBL: `/Invoice/cac:AccountingSupplierParty/cac:Party/cac:PartyTaxScheme/cbc:CompanyID`
- UBL: `/ns0:CreditNote/cac:AccountingSupplierParty/cac:Party/cac:PartyTaxScheme/cbc:CompanyID`
- UBL: `/ns0:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PartyTaxScheme/cbc:CompanyID`
- UBL: `/ubl:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PartyTaxScheme/cbc:CompanyID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTradeParty/ram:SpecifiedTaxRegistration/ram:ID`

## BT-33 Seller_additional_legal_information

- Parents: BG-4; in 64 golden files
- UBL: `/Invoice/cac:AccountingSupplierParty/cac:Party/cac:PartyLegalEntity/cbc:CompanyLegalForm`
- UBL: `/ns0:CreditNote/cac:AccountingSupplierParty/cac:Party/cac:PartyLegalEntity/cbc:CompanyLegalForm`
- UBL: `/ns0:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PartyLegalEntity/cbc:CompanyLegalForm`
- UBL: `/ubl:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PartyLegalEntity/cbc:CompanyLegalForm`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTradeParty/ram:Description`

## BT-34 Seller_electronic_address

- Parents: BG-4; in 105 golden files; attributes: scheme_identifier
- UBL: `/Invoice/cac:AccountingSupplierParty/cac:Party/cbc:EndpointID`
- UBL: `/ns0:CreditNote/cac:AccountingSupplierParty/cac:Party/cbc:EndpointID`
- UBL: `/ns0:Invoice/cac:AccountingSupplierParty/cac:Party/cbc:EndpointID`
- UBL: `/ubl:Invoice/cac:AccountingSupplierParty/cac:Party/cbc:EndpointID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTradeParty/ram:URIUniversalCommunication/ram:URIID`

## BT-35 Seller_address_line_1

- Parents: BG-5; in 100 golden files
- UBL: `/Invoice/cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cbc:StreetName`
- UBL: `/ns0:CreditNote/cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cbc:StreetName`
- UBL: `/ns0:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cbc:StreetName`
- UBL: `/ubl:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cbc:StreetName`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTradeParty/ram:PostalTradeAddress/ram:LineOne`

## BT-36 Seller_address_line_2

- Parents: BG-5; in 32 golden files
- UBL: `/Invoice/cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cbc:AdditionalStreetName`
- UBL: `/ns0:CreditNote/cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cbc:AdditionalStreetName`
- UBL: `/ns0:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cbc:AdditionalStreetName`
- UBL: `/ubl:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cbc:AdditionalStreetName`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTradeParty/ram:PostalTradeAddress/ram:LineTwo`

## BT-37 Seller_city

- Parents: BG-5; in 106 golden files
- UBL: `/Invoice/cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cbc:CityName`
- UBL: `/ns0:CreditNote/cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cbc:CityName`
- UBL: `/ns0:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cbc:CityName`
- UBL: `/ubl:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cbc:CityName`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTradeParty/ram:PostalTradeAddress/ram:CityName`

## BT-38 Seller_post_code

- Parents: BG-5; in 106 golden files
- UBL: `/Invoice/cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cbc:PostalZone`
- UBL: `/ns0:CreditNote/cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cbc:PostalZone`
- UBL: `/ns0:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cbc:PostalZone`
- UBL: `/ubl:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cbc:PostalZone`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTradeParty/ram:PostalTradeAddress/ram:PostcodeCode`

## BT-39 Seller_country_subdivision

- Parents: BG-5; in 18 golden files
- UBL: `/Invoice/cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cbc:CountrySubentity`
- UBL: `/ns0:CreditNote/cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cbc:CountrySubentity`
- UBL: `/ns0:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cbc:CountrySubentity`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTradeParty/ram:PostalTradeAddress/ram:CountrySubDivisionName`

## BT-40 Seller_country_code

- Parents: BG-5; in 106 golden files
- UBL: `/Invoice/cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cac:Country/cbc:IdentificationCode`
- UBL: `/ns0:CreditNote/cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cac:Country/cbc:IdentificationCode`
- UBL: `/ns0:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cac:Country/cbc:IdentificationCode`
- UBL: `/ubl:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cac:Country/cbc:IdentificationCode`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTradeParty/ram:PostalTradeAddress/ram:CountryID`

## BT-41 Seller_contact_point

- Parents: BG-6; in 106 golden files
- UBL: `/Invoice/cac:AccountingSupplierParty/cac:Party/cac:Contact/cbc:Name`
- UBL: `/ns0:CreditNote/cac:AccountingSupplierParty/cac:Party/cac:Contact/cbc:Name`
- UBL: `/ns0:Invoice/cac:AccountingSupplierParty/cac:Party/cac:Contact/cbc:Name`
- UBL: `/ubl:Invoice/cac:AccountingSupplierParty/cac:Party/cac:Contact/cbc:Name`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTradeParty/ram:DefinedTradeContact/ram:DepartmentName`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTradeParty/ram:DefinedTradeContact/ram:PersonName`

## BT-42 Seller_contact_telephone_number

- Parents: BG-6; in 106 golden files
- UBL: `/Invoice/cac:AccountingSupplierParty/cac:Party/cac:Contact/cbc:Telephone`
- UBL: `/ns0:CreditNote/cac:AccountingSupplierParty/cac:Party/cac:Contact/cbc:Telephone`
- UBL: `/ns0:Invoice/cac:AccountingSupplierParty/cac:Party/cac:Contact/cbc:Telephone`
- UBL: `/ubl:Invoice/cac:AccountingSupplierParty/cac:Party/cac:Contact/cbc:Telephone`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTradeParty/ram:DefinedTradeContact/ram:TelephoneUniversalCommunication/ram:CompleteNumber`

## BT-43 Seller_contact_email_address

- Parents: BG-6; in 106 golden files
- UBL: `/Invoice/cac:AccountingSupplierParty/cac:Party/cac:Contact/cbc:ElectronicMail`
- UBL: `/ns0:CreditNote/cac:AccountingSupplierParty/cac:Party/cac:Contact/cbc:ElectronicMail`
- UBL: `/ns0:Invoice/cac:AccountingSupplierParty/cac:Party/cac:Contact/cbc:ElectronicMail`
- UBL: `/ubl:Invoice/cac:AccountingSupplierParty/cac:Party/cac:Contact/cbc:ElectronicMail`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTradeParty/ram:DefinedTradeContact/ram:EmailURIUniversalCommunication/ram:URIID`

## BT-44 Buyer_name

- Parents: BG-7; in 106 golden files
- UBL: `/Invoice/cac:AccountingCustomerParty/cac:Party/cac:PartyLegalEntity/cbc:RegistrationName`
- UBL: `/ns0:CreditNote/cac:AccountingCustomerParty/cac:Party/cac:PartyLegalEntity/cbc:RegistrationName`
- UBL: `/ns0:Invoice/cac:AccountingCustomerParty/cac:Party/cac:PartyLegalEntity/cbc:RegistrationName`
- UBL: `/ubl:Invoice/cac:AccountingCustomerParty/cac:Party/cac:PartyLegalEntity/cbc:RegistrationName`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:BuyerTradeParty/ram:Name`

## BT-45 Buyer_trading_name

- Parents: BG-7; in 40 golden files
- UBL: `/Invoice/cac:AccountingCustomerParty/cac:Party/cac:PartyName/cbc:Name`
- UBL: `/ns0:CreditNote/cac:AccountingCustomerParty/cac:Party/cac:PartyName/cbc:Name`
- UBL: `/ns0:Invoice/cac:AccountingCustomerParty/cac:Party/cac:PartyName/cbc:Name`
- UBL: `/ubl:Invoice/cac:AccountingCustomerParty/cac:Party/cac:PartyName/cbc:Name`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:BuyerTradeParty/ram:SpecifiedLegalOrganization/ram:TradingBusinessName`

## BT-46 Buyer_identifier

- Parents: BG-7; in 70 golden files; attributes: scheme_identifier
- UBL: `/Invoice/cac:AccountingCustomerParty/cac:Party/cac:PartyIdentification/cbc:ID`
- UBL: `/ns0:CreditNote/cac:AccountingCustomerParty/cac:Party/cac:PartyIdentification/cbc:ID`
- UBL: `/ns0:Invoice/cac:AccountingCustomerParty/cac:Party/cac:PartyIdentification/cbc:ID`
- UBL: `/ubl:Invoice/cac:AccountingCustomerParty/cac:Party/cac:PartyIdentification/cbc:ID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:BuyerTradeParty/ram:GlobalID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:BuyerTradeParty/ram:ID`

## BT-47 Buyer_legal_registration_identifier

- Parents: BG-7; in 32 golden files; attributes: scheme_identifier
- UBL: `/Invoice/cac:AccountingCustomerParty/cac:Party/cac:PartyLegalEntity/cbc:CompanyID`
- UBL: `/ns0:CreditNote/cac:AccountingCustomerParty/cac:Party/cac:PartyLegalEntity/cbc:CompanyID`
- UBL: `/ns0:Invoice/cac:AccountingCustomerParty/cac:Party/cac:PartyLegalEntity/cbc:CompanyID`
- UBL: `/ubl:Invoice/cac:AccountingCustomerParty/cac:Party/cac:PartyLegalEntity/cbc:CompanyID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:BuyerTradeParty/ram:SpecifiedLegalOrganization/ram:ID`

## BT-48 Buyer_VAT_identifier

- Parents: BG-7; in 38 golden files; attributes: scheme_identifier
- UBL: `/Invoice/cac:AccountingCustomerParty/cac:Party/cac:PartyTaxScheme/cbc:CompanyID`
- UBL: `/ns0:CreditNote/cac:AccountingCustomerParty/cac:Party/cac:PartyTaxScheme/cbc:CompanyID`
- UBL: `/ns0:Invoice/cac:AccountingCustomerParty/cac:Party/cac:PartyTaxScheme/cbc:CompanyID`
- UBL: `/ubl:Invoice/cac:AccountingCustomerParty/cac:Party/cac:PartyTaxScheme/cbc:CompanyID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:BuyerTradeParty/ram:SpecifiedTaxRegistration/ram:ID`

## BT-49 Buyer_electronic_address

- Parents: BG-7; in 105 golden files; attributes: scheme_identifier
- UBL: `/Invoice/cac:AccountingCustomerParty/cac:Party/cbc:EndpointID`
- UBL: `/ns0:CreditNote/cac:AccountingCustomerParty/cac:Party/cbc:EndpointID`
- UBL: `/ns0:Invoice/cac:AccountingCustomerParty/cac:Party/cbc:EndpointID`
- UBL: `/ubl:Invoice/cac:AccountingCustomerParty/cac:Party/cbc:EndpointID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:BuyerTradeParty/ram:URIUniversalCommunication/ram:URIID`

## BT-50 Buyer_address_line_1

- Parents: BG-8; in 100 golden files
- UBL: `/Invoice/cac:AccountingCustomerParty/cac:Party/cac:PostalAddress/cbc:StreetName`
- UBL: `/ns0:CreditNote/cac:AccountingCustomerParty/cac:Party/cac:PostalAddress/cbc:StreetName`
- UBL: `/ns0:Invoice/cac:AccountingCustomerParty/cac:Party/cac:PostalAddress/cbc:StreetName`
- UBL: `/ubl:Invoice/cac:AccountingCustomerParty/cac:Party/cac:PostalAddress/cbc:StreetName`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:BuyerTradeParty/ram:PostalTradeAddress/ram:LineOne`

## BT-51 Buyer_address_line_2

- Parents: BG-8; in 34 golden files
- UBL: `/Invoice/cac:AccountingCustomerParty/cac:Party/cac:PostalAddress/cbc:AdditionalStreetName`
- UBL: `/ns0:CreditNote/cac:AccountingCustomerParty/cac:Party/cac:PostalAddress/cbc:AdditionalStreetName`
- UBL: `/ns0:Invoice/cac:AccountingCustomerParty/cac:Party/cac:PostalAddress/cbc:AdditionalStreetName`
- UBL: `/ubl:Invoice/cac:AccountingCustomerParty/cac:Party/cac:PostalAddress/cbc:AdditionalStreetName`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:BuyerTradeParty/ram:PostalTradeAddress/ram:LineTwo`

## BT-52 Buyer_city

- Parents: BG-8; in 106 golden files
- UBL: `/Invoice/cac:AccountingCustomerParty/cac:Party/cac:PostalAddress/cbc:CityName`
- UBL: `/ns0:CreditNote/cac:AccountingCustomerParty/cac:Party/cac:PostalAddress/cbc:CityName`
- UBL: `/ns0:Invoice/cac:AccountingCustomerParty/cac:Party/cac:PostalAddress/cbc:CityName`
- UBL: `/ubl:Invoice/cac:AccountingCustomerParty/cac:Party/cac:PostalAddress/cbc:CityName`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:BuyerTradeParty/ram:PostalTradeAddress/ram:CityName`

## BT-53 Buyer_post_code

- Parents: BG-8; in 106 golden files
- UBL: `/Invoice/cac:AccountingCustomerParty/cac:Party/cac:PostalAddress/cbc:PostalZone`
- UBL: `/ns0:CreditNote/cac:AccountingCustomerParty/cac:Party/cac:PostalAddress/cbc:PostalZone`
- UBL: `/ns0:Invoice/cac:AccountingCustomerParty/cac:Party/cac:PostalAddress/cbc:PostalZone`
- UBL: `/ubl:Invoice/cac:AccountingCustomerParty/cac:Party/cac:PostalAddress/cbc:PostalZone`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:BuyerTradeParty/ram:PostalTradeAddress/ram:PostcodeCode`

## BT-54 Buyer_country_subdivision

- Parents: BG-8; in 18 golden files
- UBL: `/Invoice/cac:AccountingCustomerParty/cac:Party/cac:PostalAddress/cbc:CountrySubentity`
- UBL: `/ns0:CreditNote/cac:AccountingCustomerParty/cac:Party/cac:PostalAddress/cbc:CountrySubentity`
- UBL: `/ns0:Invoice/cac:AccountingCustomerParty/cac:Party/cac:PostalAddress/cbc:CountrySubentity`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:BuyerTradeParty/ram:PostalTradeAddress/ram:CountrySubDivisionName`

## BT-55 Buyer_country_code

- Parents: BG-8; in 106 golden files
- UBL: `/Invoice/cac:AccountingCustomerParty/cac:Party/cac:PostalAddress/cac:Country/cbc:IdentificationCode`
- UBL: `/ns0:CreditNote/cac:AccountingCustomerParty/cac:Party/cac:PostalAddress/cac:Country/cbc:IdentificationCode`
- UBL: `/ns0:Invoice/cac:AccountingCustomerParty/cac:Party/cac:PostalAddress/cac:Country/cbc:IdentificationCode`
- UBL: `/ubl:Invoice/cac:AccountingCustomerParty/cac:Party/cac:PostalAddress/cac:Country/cbc:IdentificationCode`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:BuyerTradeParty/ram:PostalTradeAddress/ram:CountryID`

## BT-56 Buyer_contact_point

- Parents: BG-9; in 54 golden files
- UBL: `/Invoice/cac:AccountingCustomerParty/cac:Party/cac:Contact/cbc:Name`
- UBL: `/ns0:CreditNote/cac:AccountingCustomerParty/cac:Party/cac:Contact/cbc:Name`
- UBL: `/ns0:Invoice/cac:AccountingCustomerParty/cac:Party/cac:Contact/cbc:Name`
- UBL: `/ubl:Invoice/cac:AccountingCustomerParty/cac:Party/cac:Contact/cbc:Name`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:BuyerTradeParty/ram:DefinedTradeContact/ram:DepartmentName`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:BuyerTradeParty/ram:DefinedTradeContact/ram:PersonName`

## BT-57 Buyer_contact_telephone_number

- Parents: BG-9; in 32 golden files
- UBL: `/Invoice/cac:AccountingCustomerParty/cac:Party/cac:Contact/cbc:Telephone`
- UBL: `/ns0:CreditNote/cac:AccountingCustomerParty/cac:Party/cac:Contact/cbc:Telephone`
- UBL: `/ns0:Invoice/cac:AccountingCustomerParty/cac:Party/cac:Contact/cbc:Telephone`
- UBL: `/ubl:Invoice/cac:AccountingCustomerParty/cac:Party/cac:Contact/cbc:Telephone`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:BuyerTradeParty/ram:DefinedTradeContact/ram:TelephoneUniversalCommunication/ram:CompleteNumber`

## BT-58 Buyer_contact_email_address

- Parents: BG-9; in 40 golden files
- UBL: `/Invoice/cac:AccountingCustomerParty/cac:Party/cac:Contact/cbc:ElectronicMail`
- UBL: `/ns0:CreditNote/cac:AccountingCustomerParty/cac:Party/cac:Contact/cbc:ElectronicMail`
- UBL: `/ns0:Invoice/cac:AccountingCustomerParty/cac:Party/cac:Contact/cbc:ElectronicMail`
- UBL: `/ubl:Invoice/cac:AccountingCustomerParty/cac:Party/cac:Contact/cbc:ElectronicMail`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:BuyerTradeParty/ram:DefinedTradeContact/ram:EmailURIUniversalCommunication/ram:URIID`

## BT-59 Payee_name

- Parents: BG-10; in 31 golden files
- UBL: `/Invoice/cac:PayeeParty/cac:PartyName/cbc:Name`
- UBL: `/ns0:CreditNote/cac:PayeeParty/cac:PartyName/cbc:Name`
- UBL: `/ns0:Invoice/cac:PayeeParty/cac:PartyName/cbc:Name`
- UBL: `/ubl:Invoice/cac:PayeeParty/cac:PartyName/cbc:Name`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:PayeeTradeParty/ram:Name`

## BT-60 Payee_identifier

- Parents: BG-10; in 29 golden files; attributes: scheme_identifier
- UBL: `/Invoice/cac:PayeeParty/cac:PartyIdentification/cbc:ID`
- UBL: `/ns0:CreditNote/cac:PayeeParty/cac:PartyIdentification/cbc:ID`
- UBL: `/ns0:Invoice/cac:PayeeParty/cac:PartyIdentification/cbc:ID`
- UBL: `/ubl:Invoice/cac:PayeeParty/cac:PartyIdentification/cbc:ID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:PayeeTradeParty/ram:GlobalID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:PayeeTradeParty/ram:ID`

## BT-61 Payee_legal_registration_identifier

- Parents: BG-10; in 12 golden files; attributes: scheme_identifier
- UBL: `/ns0:CreditNote/cac:PayeeParty/cac:PartyLegalEntity/cbc:CompanyID`
- UBL: `/ns0:Invoice/cac:PayeeParty/cac:PartyLegalEntity/cbc:CompanyID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:PayeeTradeParty/ram:SpecifiedLegalOrganization/ram:ID`

## BT-62 Seller_tax_representative_name

- Parents: BG-11; in 22 golden files
- UBL: `/Invoice/cac:TaxRepresentativeParty/cac:PartyName/cbc:Name`
- UBL: `/ubl:Invoice/cac:TaxRepresentativeParty/cac:PartyName/cbc:Name`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTaxRepresentativeTradeParty/ram:Name`

## BT-63 Seller_tax_representative_VAT_identifier

- Parents: BG-11; in 22 golden files; attributes: scheme_identifier
- UBL: `/Invoice/cac:TaxRepresentativeParty/cac:PartyTaxScheme/cbc:CompanyID`
- UBL: `/ubl:Invoice/cac:TaxRepresentativeParty/cac:PartyTaxScheme/cbc:CompanyID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTaxRepresentativeTradeParty/ram:SpecifiedTaxRegistration/ram:ID`

## BT-64 Tax_representative_address_line_1

- Parents: BG-12; in 12 golden files
- UBL: `/Invoice/cac:TaxRepresentativeParty/cac:PostalAddress/cbc:StreetName`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTaxRepresentativeTradeParty/ram:PostalTradeAddress/ram:LineOne`

## BT-65 Tax_representative_address_line_2

- Parents: BG-12; in 12 golden files
- UBL: `/Invoice/cac:TaxRepresentativeParty/cac:PostalAddress/cbc:AdditionalStreetName`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTaxRepresentativeTradeParty/ram:PostalTradeAddress/ram:LineTwo`

## BT-66 Tax_representative_city

- Parents: BG-12; in 12 golden files
- UBL: `/Invoice/cac:TaxRepresentativeParty/cac:PostalAddress/cbc:CityName`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTaxRepresentativeTradeParty/ram:PostalTradeAddress/ram:CityName`

## BT-67 Tax_representative_post_code

- Parents: BG-12; in 12 golden files
- UBL: `/Invoice/cac:TaxRepresentativeParty/cac:PostalAddress/cbc:PostalZone`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTaxRepresentativeTradeParty/ram:PostalTradeAddress/ram:PostcodeCode`

## BT-68 Tax_representative_country_subdivision

- Parents: BG-12; in 12 golden files
- UBL: `/Invoice/cac:TaxRepresentativeParty/cac:PostalAddress/cbc:CountrySubentity`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTaxRepresentativeTradeParty/ram:PostalTradeAddress/ram:CountrySubDivisionName`

## BT-69 Tax_representative_country_code

- Parents: BG-12; in 22 golden files
- UBL: `/Invoice/cac:TaxRepresentativeParty/cac:PostalAddress/cac:Country/cbc:IdentificationCode`
- UBL: `/ubl:Invoice/cac:TaxRepresentativeParty/cac:PostalAddress/cac:Country/cbc:IdentificationCode`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTaxRepresentativeTradeParty/ram:PostalTradeAddress/ram:CountryID`

## BT-70 Deliver_to_party_name

- Parents: BG-13; in 41 golden files
- UBL: `/Invoice/cac:Delivery/cac:DeliveryParty/cac:PartyName/cbc:Name`
- UBL: `/ns0:CreditNote/cac:Delivery/cac:DeliveryParty/cac:PartyName/cbc:Name`
- UBL: `/ns0:Invoice/cac:Delivery/cac:DeliveryParty/cac:PartyName/cbc:Name`
- UBL: `/ubl:Invoice/cac:Delivery/cac:DeliveryParty/cac:PartyName/cbc:Name`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeDelivery/ram:ShipToTradeParty/ram:Name`

## BT-71 Deliver_to_location_identifier

- Parents: BG-13; in 28 golden files; attributes: scheme_identifier
- UBL: `/Invoice/cac:Delivery/cac:DeliveryLocation/cbc:ID`
- UBL: `/ns0:CreditNote/cac:Delivery/cac:DeliveryLocation/cbc:ID`
- UBL: `/ns0:Invoice/cac:Delivery/cac:DeliveryLocation/cbc:ID`
- UBL: `/ubl:Invoice/cac:Delivery/cac:DeliveryLocation/cbc:ID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeDelivery/ram:ShipToTradeParty/ram:GlobalID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeDelivery/ram:ShipToTradeParty/ram:ID`

## BT-72 Actual_delivery_date

- Parents: BG-13; in 43 golden files
- UBL: `/Invoice/cac:Delivery/cbc:ActualDeliveryDate`
- UBL: `/ns0:CreditNote/cac:Delivery/cbc:ActualDeliveryDate`
- UBL: `/ns0:Invoice/cac:Delivery/cbc:ActualDeliveryDate`
- UBL: `/ubl:Invoice/cac:Delivery/cbc:ActualDeliveryDate`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeDelivery/ram:ActualDeliverySupplyChainEvent/ram:OccurrenceDateTime/udt:DateTimeString`

## BT-73 Invoicing_period_start_date

- Parents: BG-14; in 54 golden files
- UBL: `/Invoice/cac:InvoicePeriod/cbc:StartDate`
- UBL: `/ns0:CreditNote/cac:InvoicePeriod/cbc:StartDate`
- UBL: `/ns0:Invoice/cac:InvoicePeriod/cbc:StartDate`
- UBL: `/ubl:Invoice/cac:InvoicePeriod/cbc:StartDate`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:BillingSpecifiedPeriod/ram:StartDateTime/udt:DateTimeString`

## BT-74 Invoicing_period_end_date

- Parents: BG-14; in 54 golden files
- UBL: `/Invoice/cac:InvoicePeriod/cbc:EndDate`
- UBL: `/ns0:CreditNote/cac:InvoicePeriod/cbc:EndDate`
- UBL: `/ns0:Invoice/cac:InvoicePeriod/cbc:EndDate`
- UBL: `/ubl:Invoice/cac:InvoicePeriod/cbc:EndDate`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:BillingSpecifiedPeriod/ram:EndDateTime/udt:DateTimeString`

## BT-75 Deliver_to_address_line_1

- Parents: BG-15; in 35 golden files
- UBL: `/Invoice/cac:Delivery/cac:DeliveryLocation/cac:Address/cbc:StreetName`
- UBL: `/ns0:CreditNote/cac:Delivery/cac:DeliveryLocation/cac:Address/cbc:StreetName`
- UBL: `/ns0:Invoice/cac:Delivery/cac:DeliveryLocation/cac:Address/cbc:StreetName`
- UBL: `/ubl:Invoice/cac:Delivery/cac:DeliveryLocation/cac:Address/cbc:StreetName`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeDelivery/ram:ShipToTradeParty/ram:PostalTradeAddress/ram:LineOne`

## BT-76 Deliver_to_address_line_2

- Parents: BG-15; in 28 golden files
- UBL: `/Invoice/cac:Delivery/cac:DeliveryLocation/cac:Address/cbc:AdditionalStreetName`
- UBL: `/ns0:CreditNote/cac:Delivery/cac:DeliveryLocation/cac:Address/cbc:AdditionalStreetName`
- UBL: `/ns0:Invoice/cac:Delivery/cac:DeliveryLocation/cac:Address/cbc:AdditionalStreetName`
- UBL: `/ubl:Invoice/cac:Delivery/cac:DeliveryLocation/cac:Address/cbc:AdditionalStreetName`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeDelivery/ram:ShipToTradeParty/ram:PostalTradeAddress/ram:LineTwo`

## BT-77 Deliver_to_city

- Parents: BG-15; in 41 golden files
- UBL: `/Invoice/cac:Delivery/cac:DeliveryLocation/cac:Address/cbc:CityName`
- UBL: `/ns0:CreditNote/cac:Delivery/cac:DeliveryLocation/cac:Address/cbc:CityName`
- UBL: `/ns0:Invoice/cac:Delivery/cac:DeliveryLocation/cac:Address/cbc:CityName`
- UBL: `/ubl:Invoice/cac:Delivery/cac:DeliveryLocation/cac:Address/cbc:CityName`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeDelivery/ram:ShipToTradeParty/ram:PostalTradeAddress/ram:CityName`

## BT-78 Deliver_to_post_code

- Parents: BG-15; in 41 golden files
- UBL: `/Invoice/cac:Delivery/cac:DeliveryLocation/cac:Address/cbc:PostalZone`
- UBL: `/ns0:CreditNote/cac:Delivery/cac:DeliveryLocation/cac:Address/cbc:PostalZone`
- UBL: `/ns0:Invoice/cac:Delivery/cac:DeliveryLocation/cac:Address/cbc:PostalZone`
- UBL: `/ubl:Invoice/cac:Delivery/cac:DeliveryLocation/cac:Address/cbc:PostalZone`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeDelivery/ram:ShipToTradeParty/ram:PostalTradeAddress/ram:PostcodeCode`

## BT-79 Deliver_to_country_subdivision

- Parents: BG-15; in 28 golden files
- UBL: `/Invoice/cac:Delivery/cac:DeliveryLocation/cac:Address/cbc:CountrySubentity`
- UBL: `/ns0:CreditNote/cac:Delivery/cac:DeliveryLocation/cac:Address/cbc:CountrySubentity`
- UBL: `/ns0:Invoice/cac:Delivery/cac:DeliveryLocation/cac:Address/cbc:CountrySubentity`
- UBL: `/ubl:Invoice/cac:Delivery/cac:DeliveryLocation/cac:Address/cbc:CountrySubentity`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeDelivery/ram:ShipToTradeParty/ram:PostalTradeAddress/ram:CountrySubDivisionName`

## BT-80 Deliver_to_country_code

- Parents: BG-15; in 41 golden files
- UBL: `/Invoice/cac:Delivery/cac:DeliveryLocation/cac:Address/cac:Country/cbc:IdentificationCode`
- UBL: `/ns0:CreditNote/cac:Delivery/cac:DeliveryLocation/cac:Address/cac:Country/cbc:IdentificationCode`
- UBL: `/ns0:Invoice/cac:Delivery/cac:DeliveryLocation/cac:Address/cac:Country/cbc:IdentificationCode`
- UBL: `/ubl:Invoice/cac:Delivery/cac:DeliveryLocation/cac:Address/cac:Country/cbc:IdentificationCode`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeDelivery/ram:ShipToTradeParty/ram:PostalTradeAddress/ram:CountryID`

## BT-81 Payment_means_type_code

- Parents: BG-16; in 105 golden files
- UBL: `/Invoice/cac:PaymentMeans/cbc:PaymentMeansCode`
- UBL: `/ns0:CreditNote/cac:PaymentMeans/cbc:PaymentMeansCode`
- UBL: `/ns0:Invoice/cac:PaymentMeans/cbc:PaymentMeansCode`
- UBL: `/ubl:Invoice/cac:PaymentMeans/cbc:PaymentMeansCode`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeSettlementPaymentMeans/ram:TypeCode`

## BT-82 Payment_means_text

- Parents: BG-16; in 25 golden files
- UBL: `/Invoice/cac:PaymentMeans/cbc:PaymentMeansCode/@name`
- UBL: `/ns0:CreditNote/cac:PaymentMeans/cbc:PaymentMeansCode/@name`
- UBL: `/ns0:Invoice/cac:PaymentMeans/cbc:PaymentMeansCode/@name`
- UBL: `/ubl:Invoice/cac:PaymentMeans/cbc:PaymentMeansCode/@name`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeSettlementPaymentMeans/ram:Information`

## BT-83 Remittance_information

- Parents: BG-16; in 39 golden files
- UBL: `/Invoice/cac:PaymentMeans/cbc:PaymentID`
- UBL: `/ns0:CreditNote/cac:PaymentMeans/cbc:PaymentID`
- UBL: `/ns0:Invoice/cac:PaymentMeans/cbc:PaymentID`
- UBL: `/ubl:Invoice/cac:PaymentMeans/cbc:PaymentID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:PaymentReference`

## BT-84 Payment_account_identifier

- Parents: BG-17; in 84 golden files
- UBL: `/Invoice/cac:PaymentMeans/cac:PayeeFinancialAccount/cbc:ID`
- UBL: `/ns0:CreditNote/cac:PaymentMeans/cac:PayeeFinancialAccount/cbc:ID`
- UBL: `/ns0:Invoice/cac:PaymentMeans/cac:PayeeFinancialAccount/cbc:ID`
- UBL: `/ubl:Invoice/cac:PaymentMeans/cac:PayeeFinancialAccount/cbc:ID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeSettlementPaymentMeans/ram:PayeePartyCreditorFinancialAccount/ram:IBANID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeSettlementPaymentMeans/ram:PayeePartyCreditorFinancialAccount/ram:ProprietaryID`

## BT-85 Payment_account_name

- Parents: BG-17; in 37 golden files
- UBL: `/Invoice/cac:PaymentMeans/cac:PayeeFinancialAccount/cbc:Name`
- UBL: `/ns0:CreditNote/cac:PaymentMeans/cac:PayeeFinancialAccount/cbc:Name`
- UBL: `/ns0:Invoice/cac:PaymentMeans/cac:PayeeFinancialAccount/cbc:Name`
- UBL: `/ubl:Invoice/cac:PaymentMeans/cac:PayeeFinancialAccount/cbc:Name`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeSettlementPaymentMeans/ram:PayeePartyCreditorFinancialAccount/ram:AccountName`

## BT-86 Payment_service_provider_identifier

- Parents: BG-17; in 35 golden files
- UBL: `/Invoice/cac:PaymentMeans/cac:PayeeFinancialAccount/cac:FinancialInstitutionBranch/cbc:ID`
- UBL: `/ns0:CreditNote/cac:PaymentMeans/cac:PayeeFinancialAccount/cac:FinancialInstitutionBranch/cbc:ID`
- UBL: `/ns0:Invoice/cac:PaymentMeans/cac:PayeeFinancialAccount/cac:FinancialInstitutionBranch/cbc:ID`
- UBL: `/ubl:Invoice/cac:PaymentMeans/cac:PayeeFinancialAccount/cac:FinancialInstitutionBranch/cbc:ID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeSettlementPaymentMeans/ram:PayeeSpecifiedCreditorFinancialInstitution/ram:BICID`

## BT-87 Payment_card_primary_account_number

- Parents: BG-18; in 6 golden files
- UBL: `/Invoice/cac:PaymentMeans/cac:CardAccount/cbc:PrimaryAccountNumberID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeSettlementPaymentMeans/ram:ApplicableTradeSettlementFinancialCard/ram:ID`

## BT-88 Payment_card_holder_name

- Parents: BG-18; in 6 golden files
- UBL: `/Invoice/cac:PaymentMeans/cac:CardAccount/cbc:HolderName`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeSettlementPaymentMeans/ram:ApplicableTradeSettlementFinancialCard/ram:CardholderName`

## BT-89 Mandate_reference_identifier

- Parents: BG-19; in 13 golden files
- UBL: `/Invoice/cac:PaymentMeans/cac:PaymentMandate/cbc:ID`
- UBL: `/ns0:CreditNote/cac:PaymentMeans/cac:PaymentMandate/cbc:ID`
- UBL: `/ns0:Invoice/cac:PaymentMeans/cac:PaymentMandate/cbc:ID`
- UBL: `/ubl:Invoice/cac:PaymentMeans/cac:PaymentMandate/cbc:ID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradePaymentTerms/ram:DirectDebitMandateID`

## BT-90 Bank_assigned_creditor_identifier

- Parents: BG-19; in 13 golden files; attributes: scheme_identifier
- UBL: `/Invoice/cac:AccountingSupplierParty/cac:Party/cac:PartyIdentification/cbc:ID`
- UBL: `/ns0:CreditNote/cac:AccountingSupplierParty/cac:Party/cac:PartyIdentification/cbc:ID`
- UBL: `/ns0:CreditNote/cac:PayeeParty/cac:PartyIdentification/cbc:ID`
- UBL: `/ns0:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PartyIdentification/cbc:ID`
- UBL: `/ns0:Invoice/cac:PayeeParty/cac:PartyIdentification/cbc:ID`
- UBL: `/ubl:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PartyIdentification/cbc:ID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:CreditorReferenceID`

## BT-91 Debited_account_identifier

- Parents: BG-19; in 13 golden files
- UBL: `/Invoice/cac:PaymentMeans/cac:PaymentMandate/cac:PayerFinancialAccount/cbc:ID`
- UBL: `/ns0:CreditNote/cac:PaymentMeans/cac:PaymentMandate/cac:PayerFinancialAccount/cbc:ID`
- UBL: `/ns0:Invoice/cac:PaymentMeans/cac:PaymentMandate/cac:PayerFinancialAccount/cbc:ID`
- UBL: `/ubl:Invoice/cac:PaymentMeans/cac:PaymentMandate/cac:PayerFinancialAccount/cbc:ID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeSettlementPaymentMeans/ram:PayerPartyDebtorFinancialAccount/ram:IBANID`

## BT-92 Document_level_allowance_amount

- Parents: BG-20; in 30 golden files
- UBL: `/Invoice/cac:AllowanceCharge/cbc:Amount`
- UBL: `/ns0:CreditNote/cac:AllowanceCharge/cbc:Amount`
- UBL: `/ns0:Invoice/cac:AllowanceCharge/cbc:Amount`
- UBL: `/ubl:Invoice/cac:AllowanceCharge/cbc:Amount`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeAllowanceCharge/ram:ActualAmount`

## BT-93 Document_level_allowance_base_amount

- Parents: BG-20; in 29 golden files
- UBL: `/Invoice/cac:AllowanceCharge/cbc:BaseAmount`
- UBL: `/ns0:CreditNote/cac:AllowanceCharge/cbc:BaseAmount`
- UBL: `/ns0:Invoice/cac:AllowanceCharge/cbc:BaseAmount`
- UBL: `/ubl:Invoice/cac:AllowanceCharge/cbc:BaseAmount`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeAllowanceCharge/ram:BasisAmount`

## BT-94 Document_level_allowance_percentage

- Parents: BG-20; in 29 golden files
- UBL: `/Invoice/cac:AllowanceCharge/cbc:MultiplierFactorNumeric`
- UBL: `/ns0:CreditNote/cac:AllowanceCharge/cbc:MultiplierFactorNumeric`
- UBL: `/ns0:Invoice/cac:AllowanceCharge/cbc:MultiplierFactorNumeric`
- UBL: `/ubl:Invoice/cac:AllowanceCharge/cbc:MultiplierFactorNumeric`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeAllowanceCharge/ram:CalculationPercent`

## BT-95 Document_level_allowance_VAT_category_code

- Parents: BG-20; in 30 golden files
- UBL: `/Invoice/cac:AllowanceCharge/cac:TaxCategory/cbc:ID`
- UBL: `/ns0:CreditNote/cac:AllowanceCharge/cac:TaxCategory/cbc:ID`
- UBL: `/ns0:Invoice/cac:AllowanceCharge/cac:TaxCategory/cbc:ID`
- UBL: `/ubl:Invoice/cac:AllowanceCharge/cac:TaxCategory/cbc:ID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeAllowanceCharge/ram:CategoryTradeTax/ram:CategoryCode`

## BT-96 Document_level_allowance_VAT_rate

- Parents: BG-20; in 30 golden files
- UBL: `/Invoice/cac:AllowanceCharge/cac:TaxCategory/cbc:Percent`
- UBL: `/ns0:CreditNote/cac:AllowanceCharge/cac:TaxCategory/cbc:Percent`
- UBL: `/ns0:Invoice/cac:AllowanceCharge/cac:TaxCategory/cbc:Percent`
- UBL: `/ubl:Invoice/cac:AllowanceCharge/cac:TaxCategory/cbc:Percent`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeAllowanceCharge/ram:CategoryTradeTax/ram:RateApplicablePercent`

## BT-97 Document_level_allowance_reason

- Parents: BG-20; in 30 golden files
- UBL: `/Invoice/cac:AllowanceCharge/cbc:AllowanceChargeReason`
- UBL: `/ns0:CreditNote/cac:AllowanceCharge/cbc:AllowanceChargeReason`
- UBL: `/ns0:Invoice/cac:AllowanceCharge/cbc:AllowanceChargeReason`
- UBL: `/ubl:Invoice/cac:AllowanceCharge/cbc:AllowanceChargeReason`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeAllowanceCharge/ram:Reason`

## BT-98 Document_level_allowance_reason_code

- Parents: BG-20; in 23 golden files
- UBL: `/Invoice/cac:AllowanceCharge/cbc:AllowanceChargeReasonCode`
- UBL: `/ubl:Invoice/cac:AllowanceCharge/cbc:AllowanceChargeReasonCode`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeAllowanceCharge/ram:ReasonCode`

## BT-99 Document_level_charge_amount

- Parents: BG-21; in 34 golden files
- UBL: `/Invoice/cac:AllowanceCharge/cbc:Amount`
- UBL: `/ns0:CreditNote/cac:AllowanceCharge/cbc:Amount`
- UBL: `/ns0:Invoice/cac:AllowanceCharge/cbc:Amount`
- UBL: `/ubl:Invoice/cac:AllowanceCharge/cbc:Amount`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeAllowanceCharge/ram:ActualAmount`

## BT-100 Document_level_charge_base_amount

- Parents: BG-21; in 28 golden files
- UBL: `/Invoice/cac:AllowanceCharge/cbc:BaseAmount`
- UBL: `/ns0:CreditNote/cac:AllowanceCharge/cbc:BaseAmount`
- UBL: `/ns0:Invoice/cac:AllowanceCharge/cbc:BaseAmount`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeAllowanceCharge/ram:BasisAmount`

## BT-101 Document_level_charge_percentage

- Parents: BG-21; in 28 golden files
- UBL: `/Invoice/cac:AllowanceCharge/cbc:MultiplierFactorNumeric`
- UBL: `/ns0:CreditNote/cac:AllowanceCharge/cbc:MultiplierFactorNumeric`
- UBL: `/ns0:Invoice/cac:AllowanceCharge/cbc:MultiplierFactorNumeric`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeAllowanceCharge/ram:CalculationPercent`

## BT-102 Document_level_charge_VAT_category_code

- Parents: BG-21; in 34 golden files
- UBL: `/Invoice/cac:AllowanceCharge/cac:TaxCategory/cbc:ID`
- UBL: `/ns0:CreditNote/cac:AllowanceCharge/cac:TaxCategory/cbc:ID`
- UBL: `/ns0:Invoice/cac:AllowanceCharge/cac:TaxCategory/cbc:ID`
- UBL: `/ubl:Invoice/cac:AllowanceCharge/cac:TaxCategory/cbc:ID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeAllowanceCharge/ram:CategoryTradeTax/ram:CategoryCode`

## BT-103 Document_level_charge_VAT_rate

- Parents: BG-21; in 34 golden files
- UBL: `/Invoice/cac:AllowanceCharge/cac:TaxCategory/cbc:Percent`
- UBL: `/ns0:CreditNote/cac:AllowanceCharge/cac:TaxCategory/cbc:Percent`
- UBL: `/ns0:Invoice/cac:AllowanceCharge/cac:TaxCategory/cbc:Percent`
- UBL: `/ubl:Invoice/cac:AllowanceCharge/cac:TaxCategory/cbc:Percent`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeAllowanceCharge/ram:CategoryTradeTax/ram:RateApplicablePercent`

## BT-104 Document_level_charge_reason

- Parents: BG-21; in 34 golden files
- UBL: `/Invoice/cac:AllowanceCharge/cbc:AllowanceChargeReason`
- UBL: `/ns0:CreditNote/cac:AllowanceCharge/cbc:AllowanceChargeReason`
- UBL: `/ns0:Invoice/cac:AllowanceCharge/cbc:AllowanceChargeReason`
- UBL: `/ubl:Invoice/cac:AllowanceCharge/cbc:AllowanceChargeReason`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeAllowanceCharge/ram:Reason`

## BT-105 Document_level_charge_reason_code

- Parents: BG-21; in 20 golden files
- UBL: `/Invoice/cac:AllowanceCharge/cbc:AllowanceChargeReasonCode`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeAllowanceCharge/ram:ReasonCode`

## BT-106 Sum_of_Invoice_line_net_amount

- Parents: BG-22; in 106 golden files
- UBL: `/Invoice/cac:LegalMonetaryTotal/cbc:LineExtensionAmount`
- UBL: `/ns0:CreditNote/cac:LegalMonetaryTotal/cbc:LineExtensionAmount`
- UBL: `/ns0:Invoice/cac:LegalMonetaryTotal/cbc:LineExtensionAmount`
- UBL: `/ubl:Invoice/cac:LegalMonetaryTotal/cbc:LineExtensionAmount`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:LineTotalAmount`

## BT-107 Sum_of_allowances_on_document_level

- Parents: BG-22; in 37 golden files
- UBL: `/Invoice/cac:LegalMonetaryTotal/cbc:AllowanceTotalAmount`
- UBL: `/ns0:CreditNote/cac:LegalMonetaryTotal/cbc:AllowanceTotalAmount`
- UBL: `/ns0:Invoice/cac:LegalMonetaryTotal/cbc:AllowanceTotalAmount`
- UBL: `/ubl:Invoice/cac:LegalMonetaryTotal/cbc:AllowanceTotalAmount`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:AllowanceTotalAmount`

## BT-108 Sum_of_charges_on_document_level

- Parents: BG-22; in 37 golden files
- UBL: `/Invoice/cac:LegalMonetaryTotal/cbc:ChargeTotalAmount`
- UBL: `/ns0:CreditNote/cac:LegalMonetaryTotal/cbc:ChargeTotalAmount`
- UBL: `/ns0:Invoice/cac:LegalMonetaryTotal/cbc:ChargeTotalAmount`
- UBL: `/ubl:Invoice/cac:LegalMonetaryTotal/cbc:ChargeTotalAmount`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:ChargeTotalAmount`

## BT-109 Invoice_total_amount_without_VAT

- Parents: BG-22; in 106 golden files
- UBL: `/Invoice/cac:LegalMonetaryTotal/cbc:TaxExclusiveAmount`
- UBL: `/ns0:CreditNote/cac:LegalMonetaryTotal/cbc:TaxExclusiveAmount`
- UBL: `/ns0:Invoice/cac:LegalMonetaryTotal/cbc:TaxExclusiveAmount`
- UBL: `/ubl:Invoice/cac:LegalMonetaryTotal/cbc:TaxExclusiveAmount`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:TaxBasisTotalAmount`

## BT-110 Invoice_total_VAT_amount

- Parents: BG-22; in 105 golden files
- UBL: `/Invoice/cac:TaxTotal/cbc:TaxAmount`
- UBL: `/ns0:CreditNote/cac:TaxTotal/cbc:TaxAmount`
- UBL: `/ns0:Invoice/cac:TaxTotal/cbc:TaxAmount`
- UBL: `/ubl:Invoice/cac:TaxTotal/cbc:TaxAmount`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:TaxTotalAmount`

## BT-111 Invoice_total_VAT_amount_in_accounting_currency

- Parents: BG-22; in 20 golden files
- UBL: `/Invoice/cac:TaxTotal/cbc:TaxAmount`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:TaxTotalAmount`

## BT-112 Invoice_total_amount_with_VAT

- Parents: BG-22; in 106 golden files
- UBL: `/Invoice/cac:LegalMonetaryTotal/cbc:TaxInclusiveAmount`
- UBL: `/ns0:CreditNote/cac:LegalMonetaryTotal/cbc:TaxInclusiveAmount`
- UBL: `/ns0:Invoice/cac:LegalMonetaryTotal/cbc:TaxInclusiveAmount`
- UBL: `/ubl:Invoice/cac:LegalMonetaryTotal/cbc:TaxInclusiveAmount`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:GrandTotalAmount`

## BT-113 Paid_amount

- Parents: BG-22; in 35 golden files
- UBL: `/Invoice/cac:LegalMonetaryTotal/cbc:PrepaidAmount`
- UBL: `/ns0:CreditNote/cac:LegalMonetaryTotal/cbc:PrepaidAmount`
- UBL: `/ns0:Invoice/cac:LegalMonetaryTotal/cbc:PrepaidAmount`
- UBL: `/ubl:Invoice/cac:LegalMonetaryTotal/cbc:PrepaidAmount`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:TotalPrepaidAmount`

## BT-114 Rounding_amount

- Parents: BG-22; in 18 golden files
- UBL: `/ns0:CreditNote/cac:LegalMonetaryTotal/cbc:PayableRoundingAmount`
- UBL: `/ns0:Invoice/cac:LegalMonetaryTotal/cbc:PayableRoundingAmount`
- UBL: `/ubl:Invoice/cac:LegalMonetaryTotal/cbc:PayableRoundingAmount`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:RoundingAmount`

## BT-115 Amount_due_for_payment

- Parents: BG-22; in 106 golden files
- UBL: `/Invoice/cac:LegalMonetaryTotal/cbc:PayableAmount`
- UBL: `/ns0:CreditNote/cac:LegalMonetaryTotal/cbc:PayableAmount`
- UBL: `/ns0:Invoice/cac:LegalMonetaryTotal/cbc:PayableAmount`
- UBL: `/ubl:Invoice/cac:LegalMonetaryTotal/cbc:PayableAmount`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:DuePayableAmount`

## BT-116 VAT_category_taxable_amount

- Parents: BG-23; in 106 golden files
- UBL: `/Invoice/cac:TaxTotal/cac:TaxSubtotal/cbc:TaxableAmount`
- UBL: `/ns0:CreditNote/cac:TaxTotal/cac:TaxSubtotal/cbc:TaxableAmount`
- UBL: `/ns0:Invoice/cac:TaxTotal/cac:TaxSubtotal/cbc:TaxableAmount`
- UBL: `/ubl:Invoice/cac:TaxTotal/cac:TaxSubtotal/cbc:TaxableAmount`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax/ram:BasisAmount`

## BT-117 VAT_category_tax_amount

- Parents: BG-23; in 106 golden files
- UBL: `/Invoice/cac:TaxTotal/cac:TaxSubtotal/cbc:TaxAmount`
- UBL: `/ns0:CreditNote/cac:TaxTotal/cac:TaxSubtotal/cbc:TaxAmount`
- UBL: `/ns0:Invoice/cac:TaxTotal/cac:TaxSubtotal/cbc:TaxAmount`
- UBL: `/ubl:Invoice/cac:TaxTotal/cac:TaxSubtotal/cbc:TaxAmount`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax/ram:CalculatedAmount`

## BT-118 VAT_category_code

- Parents: BG-23; in 106 golden files
- UBL: `/Invoice/cac:TaxTotal/cac:TaxSubtotal/cac:TaxCategory/cbc:ID`
- UBL: `/ns0:CreditNote/cac:TaxTotal/cac:TaxSubtotal/cac:TaxCategory/cbc:ID`
- UBL: `/ns0:Invoice/cac:TaxTotal/cac:TaxSubtotal/cac:TaxCategory/cbc:ID`
- UBL: `/ubl:Invoice/cac:TaxTotal/cac:TaxSubtotal/cac:TaxCategory/cbc:ID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax/ram:CategoryCode`

## BT-119 VAT_category_rate

- Parents: BG-23; in 106 golden files
- UBL: `/Invoice/cac:TaxTotal/cac:TaxSubtotal/cac:TaxCategory/cbc:Percent`
- UBL: `/ns0:CreditNote/cac:TaxTotal/cac:TaxSubtotal/cac:TaxCategory/cbc:Percent`
- UBL: `/ns0:Invoice/cac:TaxTotal/cac:TaxSubtotal/cac:TaxCategory/cbc:Percent`
- UBL: `/ubl:Invoice/cac:TaxTotal/cac:TaxSubtotal/cac:TaxCategory/cbc:Percent`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax/ram:RateApplicablePercent`

## BT-120 VAT_exemption_reason_text

- Parents: BG-23; in 23 golden files
- UBL: `/Invoice/cac:TaxTotal/cac:TaxSubtotal/cac:TaxCategory/cbc:TaxExemptionReason`
- UBL: `/ns0:CreditNote/cac:TaxTotal/cac:TaxSubtotal/cac:TaxCategory/cbc:TaxExemptionReason`
- UBL: `/ns0:Invoice/cac:TaxTotal/cac:TaxSubtotal/cac:TaxCategory/cbc:TaxExemptionReason`
- UBL: `/ubl:Invoice/cac:TaxTotal/cac:TaxSubtotal/cac:TaxCategory/cbc:TaxExemptionReason`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax/ram:ExemptionReason`

## BT-121 VAT_exemption_reason_code

- Parents: BG-23; in 24 golden files
- UBL: `/Invoice/cac:TaxTotal/cac:TaxSubtotal/cac:TaxCategory/cbc:TaxExemptionReasonCode`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax/ram:ExemptionReasonCode`

## BT-122 Supporting_document_reference

- Parents: BG-24; in 40 golden files
- UBL: `/Invoice/cac:AdditionalDocumentReference/cbc:ID`
- UBL: `/ns0:CreditNote/cac:AdditionalDocumentReference/cbc:ID`
- UBL: `/ns0:Invoice/cac:AdditionalDocumentReference/cbc:ID`
- UBL: `/ubl:Invoice/cac:AdditionalDocumentReference/cbc:ID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:AdditionalReferencedDocument/ram:IssuerAssignedID`

## BT-123 Supporting_document_description

- Parents: BG-24; in 39 golden files
- UBL: `/Invoice/cac:AdditionalDocumentReference/cbc:DocumentDescription`
- UBL: `/ns0:CreditNote/cac:AdditionalDocumentReference/cbc:DocumentDescription`
- UBL: `/ns0:Invoice/cac:AdditionalDocumentReference/cbc:DocumentDescription`
- UBL: `/ubl:Invoice/cac:AdditionalDocumentReference/cbc:DocumentDescription`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:AdditionalReferencedDocument/ram:Name`

## BT-124 External_document_location

- Parents: BG-24; in 12 golden files
- UBL: `/Invoice/cac:AdditionalDocumentReference/cac:Attachment/cac:ExternalReference/cbc:URI`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:AdditionalReferencedDocument/ram:URIID`

## BT-125 Attached_document

- Parents: BG-24; in 35 golden files; attributes: filename, mime_code
- UBL: `/Invoice/cac:AdditionalDocumentReference/cac:Attachment/cbc:EmbeddedDocumentBinaryObject`
- UBL: `/ubl:Invoice/cac:AdditionalDocumentReference/cac:Attachment/cbc:EmbeddedDocumentBinaryObject`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:AdditionalReferencedDocument/ram:AttachmentBinaryObject`

## BT-126 Invoice_line_identifier

- Parents: BG-25, BG-DEX-01; in 106 golden files
- UBL: `/Invoice/cac:InvoiceLine/cbc:ID`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cbc:ID`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cbc:ID`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cbc:ID`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cbc:ID`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cbc:ID`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cbc:ID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:AssociatedDocumentLineDocument/ram:LineID`

## BT-127 Invoice_line_note

- Parents: BG-25, BG-DEX-01; in 38 golden files
- UBL: `/Invoice/cac:InvoiceLine/cbc:Note`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cbc:Note`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cbc:Note`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cbc:Note`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cbc:Note`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:AssociatedDocumentLineDocument/ram:IncludedNote/ram:Content`

## BT-128 Invoice_line_object_identifier

- Parents: BG-25, BG-DEX-01; in 19 golden files; attributes: scheme_identifier
- UBL: `/Invoice/cac:InvoiceLine/cac:DocumentReference/cbc:ID`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cac:DocumentReference/cbc:ID`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cac:DocumentReference/cbc:ID`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:DocumentReference/cbc:ID`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:DocumentReference/cbc:ID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedLineTradeSettlement/ram:AdditionalReferencedDocument/ram:IssuerAssignedID`

## BT-129 Invoiced_quantity

- Parents: BG-25, BG-DEX-01; in 106 golden files
- UBL: `/Invoice/cac:InvoiceLine/cbc:InvoicedQuantity`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cbc:CreditedQuantity`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cbc:InvoicedQuantity`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cbc:InvoicedQuantity`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cbc:InvoicedQuantity`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cbc:InvoicedQuantity`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cbc:InvoicedQuantity`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedLineTradeDelivery/ram:BilledQuantity`

## BT-130 Invoiced_quantity_unit_of_measure_code

- Parents: BG-25, BG-DEX-01; in 106 golden files
- UBL: `/Invoice/cac:InvoiceLine/cbc:InvoicedQuantity/@unitCode`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cbc:CreditedQuantity/@unitCode`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cbc:InvoicedQuantity/@unitCode`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cbc:InvoicedQuantity/@unitCode`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cbc:InvoicedQuantity/@unitCode`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cbc:InvoicedQuantity/@unitCode`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cbc:InvoicedQuantity/@unitCode`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedLineTradeDelivery/ram:BilledQuantity/@unitCode`

## BT-131 Invoice_line_net_amount

- Parents: BG-25, BG-DEX-01; in 106 golden files
- UBL: `/Invoice/cac:InvoiceLine/cbc:LineExtensionAmount`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cbc:LineExtensionAmount`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cbc:LineExtensionAmount`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cbc:LineExtensionAmount`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cbc:LineExtensionAmount`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cbc:LineExtensionAmount`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cbc:LineExtensionAmount`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedLineTradeSettlement/ram:SpecifiedTradeSettlementLineMonetarySummation/ram:LineTotalAmount`

## BT-132 Referenced_purchase_order_line_reference

- Parents: BG-25, BG-DEX-01; in 36 golden files
- UBL: `/Invoice/cac:InvoiceLine/cac:OrderLineReference/cbc:LineID`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cac:OrderLineReference/cbc:LineID`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cac:OrderLineReference/cbc:LineID`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:OrderLineReference/cbc:LineID`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:OrderLineReference/cbc:LineID`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:OrderLineReference/cbc:LineID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedLineTradeAgreement/ram:BuyerOrderReferencedDocument/ram:LineID`

## BT-133 Invoice_line_Buyer_accounting_reference

- Parents: BG-25, BG-DEX-01; in 19 golden files
- UBL: `/Invoice/cac:InvoiceLine/cbc:AccountingCost`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cbc:AccountingCost`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cbc:AccountingCost`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cbc:AccountingCost`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cbc:AccountingCost`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedLineTradeSettlement/ram:ReceivableSpecifiedTradeAccountingAccount/ram:ID`

## BT-134 Invoice_line_period_start_date

- Parents: BG-26, BG-DEX-05; in 43 golden files
- UBL: `/Invoice/cac:InvoiceLine/cac:InvoicePeriod/cbc:StartDate`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cac:InvoicePeriod/cbc:StartDate`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cac:InvoicePeriod/cbc:StartDate`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:InvoicePeriod/cbc:StartDate`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:InvoicePeriod/cbc:StartDate`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:InvoicePeriod/cbc:StartDate`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:InvoicePeriod/cbc:StartDate`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedLineTradeSettlement/ram:BillingSpecifiedPeriod/ram:StartDateTime/udt:DateTimeString`

## BT-135 Invoice_line_period_end_date

- Parents: BG-26, BG-DEX-05; in 43 golden files
- UBL: `/Invoice/cac:InvoiceLine/cac:InvoicePeriod/cbc:EndDate`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cac:InvoicePeriod/cbc:EndDate`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cac:InvoicePeriod/cbc:EndDate`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:InvoicePeriod/cbc:EndDate`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:InvoicePeriod/cbc:EndDate`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:InvoicePeriod/cbc:EndDate`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:InvoicePeriod/cbc:EndDate`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedLineTradeSettlement/ram:BillingSpecifiedPeriod/ram:EndDateTime/udt:DateTimeString`

## BT-136 Invoice_line_allowance_amount

- Parents: BG-27, BG-DEX-03; in 21 golden files
- UBL: `/Invoice/cac:InvoiceLine/cac:AllowanceCharge/cbc:Amount`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cac:AllowanceCharge/cbc:Amount`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cac:AllowanceCharge/cbc:Amount`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge/cbc:Amount`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge/cbc:Amount`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge/cbc:Amount`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedLineTradeSettlement/ram:SpecifiedTradeAllowanceCharge/ram:ActualAmount`

## BT-137 Invoice_line_allowance_base_amount

- Parents: BG-27, BG-DEX-03; in 20 golden files
- UBL: `/Invoice/cac:InvoiceLine/cac:AllowanceCharge/cbc:BaseAmount`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cac:AllowanceCharge/cbc:BaseAmount`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cac:AllowanceCharge/cbc:BaseAmount`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge/cbc:BaseAmount`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge/cbc:BaseAmount`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge/cbc:BaseAmount`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedLineTradeSettlement/ram:SpecifiedTradeAllowanceCharge/ram:BasisAmount`

## BT-138 Invoice_line_allowance_percentage

- Parents: BG-27, BG-DEX-03; in 20 golden files
- UBL: `/Invoice/cac:InvoiceLine/cac:AllowanceCharge/cbc:MultiplierFactorNumeric`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cac:AllowanceCharge/cbc:MultiplierFactorNumeric`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cac:AllowanceCharge/cbc:MultiplierFactorNumeric`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge/cbc:MultiplierFactorNumeric`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge/cbc:MultiplierFactorNumeric`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge/cbc:MultiplierFactorNumeric`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedLineTradeSettlement/ram:SpecifiedTradeAllowanceCharge/ram:CalculationPercent`

## BT-139 Invoice_line_allowance_reason

- Parents: BG-27, BG-DEX-03; in 21 golden files
- UBL: `/Invoice/cac:InvoiceLine/cac:AllowanceCharge/cbc:AllowanceChargeReason`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cac:AllowanceCharge/cbc:AllowanceChargeReason`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cac:AllowanceCharge/cbc:AllowanceChargeReason`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge/cbc:AllowanceChargeReason`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge/cbc:AllowanceChargeReason`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge/cbc:AllowanceChargeReason`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedLineTradeSettlement/ram:SpecifiedTradeAllowanceCharge/ram:Reason`

## BT-140 Invoice_line_allowance_reason_code

- Parents: BG-27, BG-DEX-03; in 14 golden files
- UBL: `/Invoice/cac:InvoiceLine/cac:AllowanceCharge/cbc:AllowanceChargeReasonCode`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge/cbc:AllowanceChargeReasonCode`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge/cbc:AllowanceChargeReasonCode`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge/cbc:AllowanceChargeReasonCode`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedLineTradeSettlement/ram:SpecifiedTradeAllowanceCharge/ram:ReasonCode`

## BT-141 Invoice_line_charge_amount

- Parents: BG-28, BG-DEX-04; in 20 golden files
- UBL: `/Invoice/cac:InvoiceLine/cac:AllowanceCharge/cbc:Amount`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cac:AllowanceCharge/cbc:Amount`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cac:AllowanceCharge/cbc:Amount`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge/cbc:Amount`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge/cbc:Amount`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge/cbc:Amount`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedLineTradeSettlement/ram:SpecifiedTradeAllowanceCharge/ram:ActualAmount`

## BT-142 Invoice_line_charge_base_amount

- Parents: BG-28, BG-DEX-04; in 20 golden files
- UBL: `/Invoice/cac:InvoiceLine/cac:AllowanceCharge/cbc:BaseAmount`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cac:AllowanceCharge/cbc:BaseAmount`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cac:AllowanceCharge/cbc:BaseAmount`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge/cbc:BaseAmount`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge/cbc:BaseAmount`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge/cbc:BaseAmount`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedLineTradeSettlement/ram:SpecifiedTradeAllowanceCharge/ram:BasisAmount`

## BT-143 Invoice_line_charge_percentage

- Parents: BG-28, BG-DEX-04; in 20 golden files
- UBL: `/Invoice/cac:InvoiceLine/cac:AllowanceCharge/cbc:MultiplierFactorNumeric`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cac:AllowanceCharge/cbc:MultiplierFactorNumeric`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cac:AllowanceCharge/cbc:MultiplierFactorNumeric`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge/cbc:MultiplierFactorNumeric`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge/cbc:MultiplierFactorNumeric`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge/cbc:MultiplierFactorNumeric`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedLineTradeSettlement/ram:SpecifiedTradeAllowanceCharge/ram:CalculationPercent`

## BT-144 Invoice_line_charge_reason

- Parents: BG-28, BG-DEX-04; in 20 golden files
- UBL: `/Invoice/cac:InvoiceLine/cac:AllowanceCharge/cbc:AllowanceChargeReason`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cac:AllowanceCharge/cbc:AllowanceChargeReason`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cac:AllowanceCharge/cbc:AllowanceChargeReason`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge/cbc:AllowanceChargeReason`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge/cbc:AllowanceChargeReason`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge/cbc:AllowanceChargeReason`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedLineTradeSettlement/ram:SpecifiedTradeAllowanceCharge/ram:Reason`

## BT-145 Invoice_line_charge_reason_code

- Parents: BG-28, BG-DEX-04; in 14 golden files
- UBL: `/Invoice/cac:InvoiceLine/cac:AllowanceCharge/cbc:AllowanceChargeReasonCode`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge/cbc:AllowanceChargeReasonCode`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge/cbc:AllowanceChargeReasonCode`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge/cbc:AllowanceChargeReasonCode`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedLineTradeSettlement/ram:SpecifiedTradeAllowanceCharge/ram:ReasonCode`

## BT-146 Item_net_price

- Parents: BG-29, BG-DEX-07; in 106 golden files
- UBL: `/Invoice/cac:InvoiceLine/cac:Price/cbc:PriceAmount`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cac:Price/cbc:PriceAmount`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cac:Price/cbc:PriceAmount`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:Price/cbc:PriceAmount`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:Price/cbc:PriceAmount`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:Price/cbc:PriceAmount`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:Price/cbc:PriceAmount`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedLineTradeAgreement/ram:NetPriceProductTradePrice/ram:ChargeAmount`

## BT-147 Item_price_discount

- Parents: BG-29, BG-DEX-07; in 19 golden files
- UBL: `/Invoice/cac:InvoiceLine/cac:Price/cac:AllowanceCharge/cbc:Amount`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:Price/cac:AllowanceCharge/cbc:Amount`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:Price/cac:AllowanceCharge/cbc:Amount`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:Price/cac:AllowanceCharge/cbc:Amount`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedLineTradeAgreement/ram:GrossPriceProductTradePrice/ram:AppliedTradeAllowanceCharge/ram:ActualAmount`

## BT-148 Item_gross_price

- Parents: BG-29, BG-DEX-07; in 20 golden files
- UBL: `/Invoice/cac:InvoiceLine/cac:Price/cac:AllowanceCharge/cbc:BaseAmount`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:Price/cac:AllowanceCharge/cbc:BaseAmount`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:Price/cac:AllowanceCharge/cbc:BaseAmount`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:Price/cac:AllowanceCharge/cbc:BaseAmount`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedLineTradeAgreement/ram:GrossPriceProductTradePrice/ram:ChargeAmount`

## BT-149 Item_price_base_quantity

- Parents: BG-29, BG-DEX-07; in 26 golden files
- UBL: `/Invoice/cac:InvoiceLine/cac:Price/cbc:BaseQuantity`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:Price/cbc:BaseQuantity`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:Price/cbc:BaseQuantity`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:Price/cbc:BaseQuantity`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:Price/cbc:BaseQuantity`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedLineTradeAgreement/ram:GrossPriceProductTradePrice/ram:BasisQuantity | /rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedLineTradeAgreement/ram:NetPriceProductTradePrice/ram:BasisQuantity`

## BT-150 Item_price_base_quantity_unit_of_measure

- Parents: BG-29, BG-DEX-07; in 26 golden files
- UBL: `/Invoice/cac:InvoiceLine/cac:Price/cbc:BaseQuantity/@unitCode`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:Price/cbc:BaseQuantity/@unitCode`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:Price/cbc:BaseQuantity/@unitCode`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:Price/cbc:BaseQuantity/@unitCode`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:Price/cbc:BaseQuantity/@unitCode`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedLineTradeAgreement/ram:GrossPriceProductTradePrice/ram:BasisQuantity/@unitCode | /rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedLineTradeAgreement/ram:NetPriceProductTradePrice/ram:BasisQuantity/@unitCode`

## BT-151 Invoiced_item_VAT_category_code

- Parents: BG-30, BG-DEX-06; in 106 golden files
- UBL: `/Invoice/cac:InvoiceLine/cac:Item/cac:ClassifiedTaxCategory/cbc:ID`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cac:Item/cac:ClassifiedTaxCategory/cbc:ID`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cac:Item/cac:ClassifiedTaxCategory/cbc:ID`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:Item/cac:ClassifiedTaxCategory/cbc:ID`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:Item/cac:ClassifiedTaxCategory/cbc:ID`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:Item/cac:ClassifiedTaxCategory/cbc:ID`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:Item/cac:ClassifiedTaxCategory/cbc:ID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedLineTradeSettlement/ram:ApplicableTradeTax/ram:CategoryCode`

## BT-152 Invoiced_item_VAT_rate

- Parents: BG-30, BG-DEX-06; in 102 golden files
- UBL: `/Invoice/cac:InvoiceLine/cac:Item/cac:ClassifiedTaxCategory/cbc:Percent`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cac:Item/cac:ClassifiedTaxCategory/cbc:Percent`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cac:Item/cac:ClassifiedTaxCategory/cbc:Percent`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:Item/cac:ClassifiedTaxCategory/cbc:Percent`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:Item/cac:ClassifiedTaxCategory/cbc:Percent`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:Item/cac:ClassifiedTaxCategory/cbc:Percent`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:Item/cac:ClassifiedTaxCategory/cbc:Percent`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedLineTradeSettlement/ram:ApplicableTradeTax/ram:RateApplicablePercent`

## BT-153 Item_name

- Parents: BG-31, BG-DEX-02; in 106 golden files
- UBL: `/Invoice/cac:InvoiceLine/cac:Item/cbc:Name`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cac:Item/cbc:Name`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cac:Item/cbc:Name`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:Item/cbc:Name`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:Item/cbc:Name`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:Item/cbc:Name`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:Item/cbc:Name`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedTradeProduct/ram:Name`

## BT-154 Item_description

- Parents: BG-31, BG-DEX-02; in 62 golden files
- UBL: `/Invoice/cac:InvoiceLine/cac:Item/cbc:Description`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cac:Item/cbc:Description`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cac:Item/cbc:Description`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:Item/cbc:Description`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:Item/cbc:Description`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:Item/cbc:Description`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:Item/cbc:Description`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedTradeProduct/ram:Description`

## BT-155 Item_Sellers_identifier

- Parents: BG-31, BG-DEX-02; in 61 golden files
- UBL: `/Invoice/cac:InvoiceLine/cac:Item/cac:SellersItemIdentification/cbc:ID`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cac:Item/cac:SellersItemIdentification/cbc:ID`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cac:Item/cac:SellersItemIdentification/cbc:ID`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:Item/cac:SellersItemIdentification/cbc:ID`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:Item/cac:SellersItemIdentification/cbc:ID`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:Item/cac:SellersItemIdentification/cbc:ID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedTradeProduct/ram:SellerAssignedID`

## BT-156 Item_Buyers_identifier

- Parents: BG-31, BG-DEX-02; in 20 golden files
- UBL: `/Invoice/cac:InvoiceLine/cac:Item/cac:BuyersItemIdentification/cbc:ID`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cac:Item/cac:BuyersItemIdentification/cbc:ID`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cac:Item/cac:BuyersItemIdentification/cbc:ID`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:Item/cac:BuyersItemIdentification/cbc:ID`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:Item/cac:BuyersItemIdentification/cbc:ID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedTradeProduct/ram:BuyerAssignedID`

## BT-157 Item_standard_identifier

- Parents: BG-31, BG-DEX-02; in 20 golden files; attributes: scheme_identifier
- UBL: `/Invoice/cac:InvoiceLine/cac:Item/cac:StandardItemIdentification/cbc:ID`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cac:Item/cac:StandardItemIdentification/cbc:ID`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cac:Item/cac:StandardItemIdentification/cbc:ID`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:Item/cac:StandardItemIdentification/cbc:ID`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:Item/cac:StandardItemIdentification/cbc:ID`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedTradeProduct/ram:GlobalID`

## BT-158 Item_classification_identifier

- Parents: BG-31, BG-DEX-02; in 34 golden files; attributes: scheme_identifier, scheme_version_identifier
- UBL: `/Invoice/cac:InvoiceLine/cac:Item/cac:CommodityClassification/cbc:ItemClassificationCode`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cac:Item/cac:CommodityClassification/cbc:ItemClassificationCode`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cac:Item/cac:CommodityClassification/cbc:ItemClassificationCode`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:Item/cac:CommodityClassification/cbc:ItemClassificationCode`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:Item/cac:CommodityClassification/cbc:ItemClassificationCode`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:Item/cac:CommodityClassification/cbc:ItemClassificationCode`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedTradeProduct/ram:DesignatedProductClassification/ram:ClassCode`

## BT-159 Item_country_of_origin

- Parents: BG-31, BG-DEX-02; in 9 golden files
- UBL: `/Invoice/cac:InvoiceLine/cac:Item/cac:OriginCountry/cbc:IdentificationCode`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:Item/cac:OriginCountry/cbc:IdentificationCode`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:Item/cac:OriginCountry/cbc:IdentificationCode`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedTradeProduct/ram:OriginTradeCountry/ram:ID`

## BT-160 Item_attribute_name

- Parents: BG-32, BG-DEX-08; in 20 golden files
- UBL: `/Invoice/cac:InvoiceLine/cac:Item/cac:AdditionalItemProperty/cbc:Name`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cac:Item/cac:AdditionalItemProperty/cbc:Name`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cac:Item/cac:AdditionalItemProperty/cbc:Name`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:Item/cac:AdditionalItemProperty/cbc:Name`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:Item/cac:AdditionalItemProperty/cbc:Name`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:Item/cac:AdditionalItemProperty/cbc:Name`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedTradeProduct/ram:ApplicableProductCharacteristic/ram:Description`

## BT-161 Item_attribute_value

- Parents: BG-32, BG-DEX-08; in 20 golden files
- UBL: `/Invoice/cac:InvoiceLine/cac:Item/cac:AdditionalItemProperty/cbc:Value`
- UBL: `/ns0:CreditNote/cac:CreditNoteLine/cac:Item/cac:AdditionalItemProperty/cbc:Value`
- UBL: `/ns0:Invoice/cac:InvoiceLine/cac:Item/cac:AdditionalItemProperty/cbc:Value`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:Item/cac:AdditionalItemProperty/cbc:Value`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:Item/cac:AdditionalItemProperty/cbc:Value`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:Item/cac:AdditionalItemProperty/cbc:Value`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem/ram:SpecifiedTradeProduct/ram:ApplicableProductCharacteristic/ram:Value`

## BT-162 Seller_address_line_3

- Parents: BG-5; in 12 golden files
- UBL: `/Invoice/cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cac:AddressLine/cbc:Line`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTradeParty/ram:PostalTradeAddress/ram:LineThree`

## BT-163 Buyer_address_line_3

- Parents: BG-8; in 26 golden files
- UBL: `/Invoice/cac:AccountingCustomerParty/cac:Party/cac:PostalAddress/cac:AddressLine/cbc:Line`
- UBL: `/ubl:Invoice/cac:AccountingCustomerParty/cac:Party/cac:PostalAddress/cac:AddressLine/cbc:Line`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:BuyerTradeParty/ram:PostalTradeAddress/ram:LineThree`

## BT-164 Tax_representative_address_line_3

- Parents: BG-12; in 12 golden files
- UBL: `/Invoice/cac:TaxRepresentativeParty/cac:PostalAddress/cac:AddressLine/cbc:Line`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTaxRepresentativeTradeParty/ram:PostalTradeAddress/ram:LineThree`

## BT-165 Deliver_to_address_line_3

- Parents: BG-15; in 12 golden files
- UBL: `/Invoice/cac:Delivery/cac:DeliveryLocation/cac:Address/cac:AddressLine/cbc:Line`
- CII: `/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeDelivery/ram:ShipToTradeParty/ram:PostalTradeAddress/ram:LineThree`

## BG-DEX-01 SUB_INVOICE_LINE

- Parents: BG-25, BG-DEX-01; in 6 golden files
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine`

## BG-DEX-02 ITEM_INFORMATION

- Parents: BG-DEX-01; in 6 golden files
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:Item`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:Item`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:Item`

## BG-DEX-03 INVOICE_LINE_ALLOWANCES

- Parents: BG-DEX-01; in 2 golden files
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge`

## BG-DEX-04 INVOICE_LINE_CHARGES

- Parents: BG-DEX-01; in 2 golden files
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:AllowanceCharge`

## BG-DEX-05 INVOICE_LINE_PERIOD

- Parents: BG-DEX-01; in 2 golden files
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:InvoicePeriod`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:InvoicePeriod`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:InvoicePeriod`

## BG-DEX-06 LINE_VAT_INFORMATION

- Parents: BG-DEX-01; in 6 golden files
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:Item/cac:ClassifiedTaxCategory`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:Item/cac:ClassifiedTaxCategory`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:Item/cac:ClassifiedTaxCategory`

## BG-DEX-07 PRICE_DETAILS

- Parents: BG-DEX-01; in 6 golden files
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:Price`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:Price`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:Price`

## BG-DEX-08 ITEM_ATTRIBUTES

- Parents: BG-DEX-02; in 1 golden files
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:Item/cac:AdditionalItemProperty`
- UBL: `/ubl:Invoice/cac:InvoiceLine/cac:SubInvoiceLine/cac:SubInvoiceLine/cac:Item/cac:AdditionalItemProperty`

## BG-DEX-09 THIRD_PARTY_PAYMENT

- Parents: -; in 1 golden files
- UBL: `/ubl:Invoice/cac:PrepaidPayment`

## BT-DEX-001 Third_party_payment_type

- Parents: BG-DEX-09; in 1 golden files
- UBL: `/ubl:Invoice/cac:PrepaidPayment/cbc:ID`

## BT-DEX-002 Third_party_payment_amount

- Parents: BG-DEX-09; in 1 golden files
- UBL: `/ubl:Invoice/cac:PrepaidPayment/cbc:PaidAmount`

## BT-DEX-003 Third_party_payment_description

- Parents: BG-DEX-09; in 1 golden files
- UBL: `/ubl:Invoice/cac:PrepaidPayment/cbc:InstructionID`
