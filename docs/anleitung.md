# Anleitung für Billuminate

English: [Guide](guide.md)

Diese Anleitung hat zwei Teile: einen für alle, die Rechnungen lesen
(Buchhaltung, Einkauf), und einen für alle, die die Nextcloud betreiben.

## Für Buchhaltung und Einkauf

### Eine Rechnung öffnen

- **XML-Rechnung** (XRechnung, Peppol, FatturaPA, auch signiert als `.p7m`, KSeF, ebInterface, Facturae, auch signiert als `.xsig`):
  in Dateien auf die Datei klicken. Die Rechnung öffnet sich lesbar.
- **PDF mit eingebetteter Rechnung** (ZUGFeRD 2, Factur-X): Ein Klick öffnet
  weiterhin das PDF. Für die Rechnungsansicht das Menü der Datei öffnen (die
  drei Punkte) und **E-Rechnung anzeigen** wählen.
- **Öffentlicher Freigabe-Link:** Wer kein Konto hat (zum Beispiel die
  Steuerberatung), öffnet den Link und klickt die Rechnung an, genau wie
  oben. Links mit „Download verbergen“ zeigen keinen Rechnungsinhalt.
- Der Eintrag erscheint nur bei Dateien, die wirklich eine E-Rechnung
  enthalten. Fehlt er, enthält die Datei keine, oder das Format wird nicht
  unterstützt (siehe „Wenn etwas nicht stimmt“).

### Was Sie sehen

- **Oben:** Rechnungsnummer mit einem Kurznamen des Formats (etwa
  „XRechnung 3.0“), Rechnungsdatum, Fälligkeit und Verkäufer. Rechts steht der
  Zahlbetrag, markiert wie mit einem Textmarker; ein Klick darauf springt zu
  den Gesamtbeträgen, wo dieselbe Markierung zeigt, wie er zustande kommt.
  Unter dem Betrag steht, wann er fällig ist („Fällig in 4 Tagen“,
  „Überfällig seit ...“) und bis wann Skonto gilt. Eine Gutschrift bekommt
  eine grüne Markierung. Dieser Teil bleibt beim Scrollen stehen.
- **„Anzeige, keine Prüfung“:** ein Klick zeigt Datei, Syntax und
  Spezifikation, aus denen die Seite gelesen wurde.
- **Kopieren:** ein Klick markiert die ganze IBAN, den Verwendungszweck oder
  den Zahlbetrag, fertig zum Einfügen ins Banking.
- **Original-PDF:** bei einem PDF mit eingebetteter Rechnung öffnet der Knopf
  unter der Rechnung das PDF selbst im PDF-Betrachter.
- **Übersicht:** Verkäufer und Käufer, Rechnungsdaten, Gesamtbeträge,
  Aufschlüsselung der Umsatzsteuer, Nachlässe und Zuschläge, Zahlung und
  Bemerkungen.
- **Positionen:** jede Rechnungsposition mit Menge, Einzelpreis, USt. und
  Nettobetrag; Beschreibung, Nachlässe und Hinweise einer Position stehen
  darunter.
- **Zusätze:** Kennungen wie Umsatzsteuer-ID, SIREN oder Leitweg-ID,
  elektronische Adressen, Lieferangaben und Referenzen.
- **Anlagen:** Dokumente, auf die die Rechnung verweist oder die sie
  mitbringt. Sie werden aufgelistet, nicht geöffnet.

Codes erscheinen mit ihrer Bedeutung: „380 Rechnung“, „S Normalsatz“,
„0002 SIREN“. Datum und Beträge stehen so da, wie man sie auf Deutsch
schreibt.

### Mit dem GiroCode bezahlen

Bei einer Überweisung in Euro mit IBAN zeigt der Zahlungsabschnitt einen
GiroCode (QR-Code für SEPA-Überweisungen). Mit der Banking-App scannen:
Empfänger, IBAN, Betrag und Verwendungszweck sind ausgefüllt. **Vor dem
Bezahlen immer Empfänger, IBAN und Betrag mit der Rechnung vergleichen.** Die
App zeigt, was in der Rechnung steht; ob die Rechnung echt ist, kann sie
nicht beurteilen.

### Drucken und Feldnummern

- **Drucken** druckt die lesbare Rechnung.
- **Feldnummern** blendet zu jedem Feld die Nummer der europäischen Norm ein
  (BT-1 für die Rechnungsnummer, BG-4 für den Verkäufer, ...). Praktisch, wenn
  Sie mit einem Lieferanten oder der IT über ein bestimmtes Feld sprechen.

### Was die App nicht tut

- Sie prüft eine Rechnung nicht gegen die Regeln. Dafür gibt es die App
  INValidator in Nextcloud oder den KoSIT-Prüfer.
- Sie verändert, verschiebt und archiviert keine Datei. Ihr Archiv führen Sie
  weiter wie bisher.
- Sie öffnet keine Anlagen.

### Wenn etwas nicht stimmt

| Meldung | Bedeutung |
|---|---|
| Die Datei enthält keine E-Rechnung in einem Format, das die App liest. | Die Datei ist keine E-Rechnung oder in einem Format, das die App nicht liest. |
| Dies ist eine Rechnung im Format ZUGFeRD 1.0, einem alten Format, das erkannt, aber nicht angezeigt wird. | Das alte Format von 2014. Den Lieferanten um ZUGFeRD 2 oder Factur-X bitten. |
| Die Datei ist beschädigt oder unvollständig und kann nicht gelesen werden. | Die Datei ist kaputt. Den Lieferanten bitten, sie erneut zu schicken. |
| Aus Sicherheitsgründen wird diese Datei nicht angezeigt. | Die Datei enthält etwas, das E-Rechnungen nie brauchen. An die IT geben. |
| Die Datei ist größer als die Grenze für die Anzeige. | XML über 20 MB oder PDF über 50 MB. |
| Diese Datei wurde ohne Download-Recht geteilt. | Wer sie geteilt hat, hat keinen Download erlaubt, deshalb wird der Inhalt nicht gezeigt. |

Wird eine Rechnung falsch angezeigt, melden Sie das bitte im
[Issue-Tracker](https://github.com/Razluhk/billuminate/issues). **Hängen Sie
keine echte Rechnung an:** Beschreiben Sie, welches Feld betroffen ist, oder
entfernen Sie vorher Namen, Adressen und Bankdaten.

## Für Administratoren

### Voraussetzungen und Installation

- Nextcloud 33 bis 35, PHP 8.2 oder neuer, die Viewer-App aktiviert (sie
  gehört zu Nextcloud und ist von Haus aus an).
- Aus dem App Store installieren, oder das Release-Archiv nach `custom_apps`
  entpacken und `occ app:enable billuminate` ausführen.
- Kein Java, keine Hilfsprogramme, kein Cron-Job, keine Einstellungsseite. Es
  gibt nichts einzurichten.

### Was die App speichert

- Keine Datenbanktabellen, keine App-Einstellungen, keine Kopien von
  Rechnungen.
- Je Dateiversion einen Cache-Eintrag, welches Format die Datei hat (für den
  Eintrag „E-Rechnung anzeigen“), 7 Tage lang. Er enthält keine
  Rechnungsinhalte.
- Fehler werden mit der Datei-ID und der Art des Fehlers geloggt, nie mit dem
  Inhalt der Rechnung.
- Nach dem Deinstallieren bleiben nur Cache-Einträge, die von selbst
  ablaufen.

### Zugriff und Grenzen

- Die App liest Dateien nur über die Dateien der jeweiligen Person, mit deren
  Rechten. Eine ohne Download-Recht geteilte Datei wird nicht angezeigt.
- Die Aktion gibt es bei den eigenen Dateien und auf öffentlichen
  Freigabe-Links, nicht im Papierkorb. Bei einem Link prüft die App den Link
  (Teilen per Link eingeschaltet, nicht abgelaufen, Passwort in diesem
  Browser eingegeben), dass die Datei im Geteilten liegt und dass der Link
  Downloads erlaubt; ein Link mit „Download verbergen“ zeigt keinen
  Rechnungsinhalt.
- Grenzen: XML bis 20 MB und 250 000 Elemente, PDF bis 50 MB; die Seite zeigt
  bis zu 5000 Positionen.
- Die Formatprüfung hinter dem Menüeintrag ist begrenzt (120 Anfragen pro
  Minute und Person).

### Sicherheit

- Die Rechnungsseite entsteht auf dem Server, enthält kein Skript und wird in
  einem abgeschotteten Rahmen mit strenger Content Security Policy gezeigt.
  Sie hat keinen Zugriff auf die Nextcloud-Sitzung.
- XML wird ohne externe Entitäten gelesen; eine DOCTYPE-Deklaration wird
  abgelehnt.
- PDFs liest ein eigener Parser der App mit festen Grenzen; externe Programme
  werden nicht aufgerufen.
- Signierte FatturaPA-Dateien (`.p7m`) werden entpackt; die Signatur selbst
  wird nicht geprüft.
- Sicherheitsprobleme bitte vertraulich melden, siehe
  [SECURITY.md](../SECURITY.md).

### Aufbewahrung und Datenschutz

Die App liest nur. Sie verändert keine Datei, speichert keine
Rechnungsinhalte und überträgt nichts an Dritte. Die Aufbewahrung nach GoBD
regelt weiterhin Ihr Archiv; die App ist eine Lesehilfe, kein Archiv und kein
Prüfwerkzeug.

### Wenn etwas hakt

- **„E-Rechnung anzeigen“ fehlt bei einem PDF:** Das PDF enthält keine
  eingebettete Rechnung, oder eine alte nach ZUGFeRD 1.0.
- **Ein Klick auf eine XML-Datei öffnet den Texteditor:** Die Datei ist keine
  E-Rechnung in einem unterstützten Format, oder die Viewer-App ist
  abgeschaltet.
- **Escape schließt den Viewer nicht mehr, nachdem in die Rechnung geklickt
  wurde:** Der abgeschottete Rahmen kann die Taste nicht weitergeben. Mit Tab
  den Rahmen verlassen oder neben die Rechnung klicken.
