<!--
SPDX-FileCopyrightText: 2026 Razluhk
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# FatturaPA examples

Invented invoices, written for this repository and valid against the official
schemas (`Schema_VFPR12_v1.2.4.xsd`, `Schema_VFPA12_v1.2.4.xsd`). All names,
numbers and addresses are made up; the IBAN is the documentation example for
Italy.

| File | What it covers |
|---|---|
| `IT-FPR-2026-0042.xml` | Between businesses (FPR12): order, delivery note and time, VAT at 22 % and 10 %, credit transfer (MP05) |
| `IT-FPA-2026-0043.xml` | To a public administration (FPA12): office code, commessa, CUP and CIG, split payment (EsigibilitaIVA S) |
| `IT-FPR-2026-0044.xml` | Two invoices in one file, a person under the flat-rate scheme (RF19, Natura N2.2) as seller, cash (MP01), two instalments (MP05 and MP12) |

`signed/` holds `IT-FPR-2026-0042.xml` signed with a throwaway certificate
(`openssl cms -sign -binary -nodetach`): DER, DER with `-stream` (BER with
indefinite lengths, `-ber`), PEM (`-pem`) and plain base64 (`-base64`). The
key was deleted after signing; the app does not check signatures.

The six official examples and the stylesheets of the Agenzia delle Entrate
(fatturapa.gov.it) are not part of this repository: their publisher reserves
all rights. Keep them in a local folder and compare the reader with them:

    php scripts/check-fatturapa-stylesheet.php billuminate <folder>
