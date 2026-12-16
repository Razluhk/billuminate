# FatturaPA examples

The six example invoices published by the Agenzia delle Entrate on
fatturapa.gov.it (page "Formato FatturaPA", files `v1.2/IT01234567890_FPA01.xml`
to `FPA03.xml` and `FPR01.xml` to `FPR03.xml`), unchanged. FPA = invoice to a
public administration, FPR = invoice between businesses; the files ending in
03 bundle two invoices.

`../../golden/fatturapa/*.txt` holds the text of each invoice as the official
stylesheets of the same page show it (`Foglio_di_stile_fatturaPA_v1.2.4.xsl`,
`Foglio_di_stile_fattura_ordinaria_ver1.2.4.xsl`, XSLT 1.0, run with lxml).
The tests check that every value the reader shows also appears there.
