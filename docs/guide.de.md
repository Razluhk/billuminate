# Anleitung für Zirpi

[English](guide.md), [Français](guide.fr.md), [Español](guide.es.md),
[Polski](guide.pl.md)

Diese Anleitung hat zwei Teile: einen für alle, die Rechnungen lesen
(Buchhaltung, Einkauf), und einen für alle, die die Nextcloud betreiben.

## Für Buchhaltung und Einkauf

### Eine Rechnung öffnen

Zirpi hat kein eigenes Symbol im App-Menü. Öffnen Sie **Dateien** und dort den
Ordner mit der Rechnung.

- **XML-Rechnung** (XRechnung, Peppol, FatturaPA, auch signiert als `.p7m`, KSeF, ebInterface, Facturae, auch signiert als `.xsig`):
  in Dateien auf die Datei klicken. Die Rechnung öffnet sich lesbar. Peppol ist
  auch das Format der Rechnungen zwischen Unternehmen in Belgien, dort seit
  2026 Pflicht.
- **PDF mit eingebetteter Rechnung** (ZUGFeRD 2, Factur-X): Ein Klick öffnet
  weiterhin das PDF. Für die Rechnungsansicht das Menü der Datei öffnen (die
  drei Punkte) und **E-Rechnung anzeigen** wählen.
- **Öffentlicher Freigabe-Link:** Wer kein Konto hat (zum Beispiel die
  Steuerberatung), öffnet den Link. Ein Link auf eine einzelne XML-Rechnung
  zeigt sie sofort, in einem Ordner genügt ein Klick darauf. Links mit „Download verbergen“ zeigen keinen Rechnungsinhalt.
- Der Eintrag erscheint nur bei Dateien, die wirklich eine E-Rechnung
  enthalten. Fehlt er, hilft „Wenn etwas nicht stimmt“ weiter.

### Was Sie sehen

- **Oben:** der Kurzname des Formats (etwa „XRechnung 3.0“), Rechnungsnummer,
  Rechnungsdatum, Fälligkeit und Bestellnummer. Rechts steht der Zahlbetrag
  als Karte mit einem Textmarker-Strich; ein Klick darauf zeigt, wie er
  zustande kommt (Positionen, Nachlässe, Zuschläge, Umsatzsteuer, Zahlungen),
  ein zweiter Klick schließt die Berechnung. Auf der Karte steht auch, wann
  der Betrag fällig ist („Fällig in 4 Tagen“, „Überfällig seit ...“) und was
  Skonto bis wann spart. Bei einer Gutschrift steht dort nur ihr
  Datum („Gutschrift zum ...“): Es ist nichts zu zahlen. Die Farbe des Strichs
  sagt dasselbe: Rot heißt überfällig, Grün heißt Gutschrift.
- **Verkäufer und Käufer:** nebeneinander mit Namen; ein Klick öffnet
  Anschrift, Kennungen und Ansprechpartner.
- **„Anzeige, keine Prüfung“:** steht neben dem Format; ein Klick zeigt Datei,
  Syntax und Spezifikation, aus denen die Seite gelesen wurde.
- **Reiter:** Positionen, Summen & Zahlung, Weitere Angaben und, wenn die
  Rechnung welche mitbringt, Anlagen mit ihrer Anzahl bleiben beim Scrollen
  im Blick, rechts daneben steht der Dateiname. Der Reiter des Abschnitts, den
  Sie gerade lesen, ist markiert.
- **Kopieren:** ein Klick markiert die ganze IBAN, den Verwendungszweck oder
  den Zahlbetrag, fertig zum Einfügen ins Banking.
- **Original-PDF:** bei einem PDF mit eingebetteter Rechnung öffnet der Knopf
  unter der Rechnung das PDF selbst im PDF-Betrachter.
- **Mit PDF vergleichen:** Ist der Bildschirm mindestens 1200 Pixel breit und
  der PDF-Betrachter von Nextcloud eingeschaltet, steht
  links das PDF und rechts die Rechnung. So sehen Sie, ob beide dasselbe sagen;
  die App prüft das nicht. **Nur Rechnung** führt zurück.
- **Positionen:** jede Rechnungsposition mit Menge, Einzelpreis, USt. und
  Nettobetrag; Beschreibung, Nachlässe und Hinweise einer Position öffnen sich
  darunter. Auf dem Handy zeigt die Tabelle Nummer, Artikel und Nettobetrag;
  ein Tippen auf den Artikel öffnet den Rest.
- **Summen & Zahlung:** Abschnitte zum Auf- und Zuklappen. Gesamtbeträge,
  Aufschlüsselung der Umsatzsteuer, Zahlung und Bemerkungen sind offen,
  Rechnungsdaten, Nachlässe und Zuschläge auf Rechnungsebene und Zahlungen
  Dritter zugeklappt.
- **Weitere Angaben:** Kennungen wie Umsatzsteuer-ID, SIREN oder Leitweg-ID,
  elektronische Adressen, Lieferangaben und Referenzen.
- **Anlagen:** Dokumente, auf die die Rechnung verweist oder die sie
  mitbringt. Sie werden aufgelistet, nicht geöffnet.

Codes erscheinen mit ihrer Bedeutung: „380 Rechnung“, „S Normalsatz“,
„0002 SIREN“. Datum und Beträge stehen so da, wie man sie auf Deutsch
schreibt.

### Mit dem GiroCode bezahlen

Verlangt die Rechnung eine eindeutige Überweisung in Euro, zeigt der
Zahlungsabschnitt einen GiroCode (QR-Code für SEPA-Überweisungen). Mit der
Banking-App scannen:
Empfänger, IBAN, Betrag und Verwendungszweck sind ausgefüllt. **Vor dem
Bezahlen immer Empfänger, IBAN und Betrag mit der Rechnung vergleichen.** Die
App zeigt, was in der Rechnung steht; ob die Rechnung echt ist, kann sie
nicht beurteilen.

**Warum sehe ich keinen GiroCode?** Die App lässt ihn lieber weg, als etwas
Falsches einzutragen. Er fehlt, wenn

- es eine Gutschrift oder eine Selbstabrechnung ist,
- nichts zu zahlen ist oder unklar bleibt, wie viel noch offen ist,
- in Raten gezahlt wird oder es mehrere Fälligkeiten gibt,
- die Währung nicht Euro ist,
- eine andere Zahlungsart verlangt wird, etwa Lastschrift oder Karte,
- die IBAN fehlt oder ihre Prüfziffer nicht stimmt,
- Empfänger oder Verwendungszweck nicht eindeutig sind,
- der Verwendungszweck länger ist, als ein GiroCode erlaubt. **Überweisung
  ausfüllen** gibt es dann trotzdem.

### Eine Überweisung von Hand ausfüllen

Sie bezahlen am selben Rechner im Online-Banking? Klicken Sie unter der
Rechnung auf **Überweisung ausfüllen**. Empfänger, IBAN, BIC, Betrag und
Verwendungszweck stehen dann neben der Rechnung, jeder Wert in einer Zeile. Ein
Klick kopiert den Wert, ein Haken zeigt, was Sie schon kopiert haben. Die IBAN
wird ohne Leerzeichen kopiert, der Betrag ohne Währung. Den Knopf gibt es nur,
wenn die Rechnung eine Überweisung verlangt, also zum Beispiel nicht bei einer
Gutschrift oder einer Lastschrift. Erlaubt der Browser das Kopieren nicht
(Nextcloud ohne HTTPS), steht der Wert markiert unter der Rechnung, zum
Selbstkopieren.

Sie lesen die Rechnung auf dem Handy, mit dem Sie auch bezahlen? Dort stehen
Empfänger, IBAN, Betrag und Verwendungszweck als große Zeilen oben im
Zahlungsabschnitt. Einen Wert gedrückt halten, **Kopieren** wählen und in der
Banking-App einfügen; die IBAN wird ohne Leerzeichen kopiert. Der GiroCode ist
darunter zugeklappt, zum Scannen mit einem anderen Gerät.

### Drucken und Röntgenblick

- **Drucken** druckt die lesbare Rechnung. Ab der zweiten Seite steht die
  Rechnungsnummer unten neben der Seitenzahl.
- **Zusammenfassung kopieren** kopiert Art und Nummer, Verkäufer, Datum,
  Fälligkeit und Betrag als reinen Text, etwa für eine Mail oder ein Ticket.
  Bankdaten sind nicht dabei. Auf dem Handy heißt der Knopf **Kopieren**.
- **Röntgenblick** blendet zu jedem Feld die Nummer der europäischen Norm ein
  (BT-1 für die Rechnungsnummer, BG-4 für den Verkäufer, ...). Praktisch, wenn
  Sie mit einem Lieferanten oder der IT über ein bestimmtes Feld sprechen.

### Rechnungen in eine Tabelle übernehmen

Klicken Sie unter einer geöffneten Rechnung auf **CSV exportieren**. Der Browser
speichert eine Tabelle mit Dateiname, Rechnungsart, Rechnungsnummer, Rechnungs-
und Fälligkeitsdatum, Verkäufer mit Umsatzsteuer-ID, Käufer, Bestellnummer und
weiteren Referenzen, Währung, Summen, Zahlbetrag und Bankverbindung.

Für mehrere Rechnungen in einer Tabelle markieren Sie sie in Dateien. Ab drei
Rechnungen erscheint oben über der Liste **Rechnungsdaten exportieren (CSV)**,
manchmal hinter den drei Punkten dort. Die Tabelle hat eine Zeile je Rechnung.

- XML-Rechnungen und PDFs mit Rechnungsdaten dürfen gemischt sein. Dateien ohne
  Rechnung bleiben weg. Eine Datei, die sich nicht lesen lässt, leer oder zu groß
  ist, bekommt eine Zeile mit ihrem Namen und dem Grund in der letzten Spalte.
  Eine Meldung nennt, wie viele Rechnungen und Dateien es waren.
- Mehr als 1.200 Dateien dauern einige Minuten: Nextcloud legt dann Pausen ein,
  und der Export läuft von selbst weiter. Eine Meldung zeigt, wie weit er ist.
- Die Tabelle öffnet sich per Doppelklick in Excel oder LibreOffice, wenn dort
  dieselbe Sprache eingestellt ist wie in Nextcloud: auf Deutsch mit
  Dezimalkomma und Semikolon. Daten stehen in jeder Sprache als 2026-12-22 da.
- Die Beträge sind die der Rechnung. Eine Gutschrift nennt sie meist ohne
  Minuszeichen; achten Sie beim Summieren auf die Spalte „Rechnungsart“.
- Die Bankverbindung steht nur da, wo die Rechnung eine eindeutige Überweisung
  verlangt, wie beim GiroCode.
- Bei Ratenzahlung bleibt die Spalte „Fälligkeitsdatum“ leer, damit kein Programm
  den ganzen Betrag zur ersten Rate zahlt. Die Termine stehen in der letzten
  Spalte.
- Excel streicht beim Öffnen führende Nullen, etwa bei der Nummer 00042, und
  rundet Nummern mit mehr als 15 Ziffern; in der Datei stehen sie vollständig.
  Über **Daten > Aus Text/CSV** als Text eingelesen bleiben sie erhalten. Ein
  Text, der wie eine Formel beginnt, bekommt ein Hochkomma davor.
- Das ist kein DATEV-Format und kein Ersatz für das Original: Ein
  Buchhaltungsprogramm, das E-Rechnungen liest, bekommt am besten die XML- oder
  PDF-Datei selbst.

### Was die App nicht tut

- Sie prüft eine Rechnung nicht gegen die Regeln. Dafür gibt es die App
  INValidator in Nextcloud oder den KoSIT-Prüfer.
- Sie prüft nicht die Signatur einer signierten Datei (`.p7m`, `.xsig`).
- Sie verändert, verschiebt und archiviert keine Datei. Ihr Archiv führen Sie
  weiter wie bisher.
- Sie öffnet keine Anlagen.
- Die ZUGFeRD-/Factur-X-Profile MINIMUM und BASIC WL enthalten keine Positionen,
  die Seite sagt das dazu. Vom Profil EXTENDED zeigt sie den Teil, den EN 16931
  festlegt.

### Wenn etwas nicht stimmt

**„E-Rechnung anzeigen“ fehlt, oder ein Klick auf die XML-Datei öffnet den
Texteditor?** Dann ist es einer dieser Gründe:

- Die Datei enthält keine E-Rechnung. Viele PDF-Rechnungen sind einfach nur ein
  PDF, ohne die Daten darin.
- Das Format wird nicht unterstützt, die Datei ist beschädigt oder ein
  verschlüsseltes PDF.
- Die Datei ist zu groß: XML über 20 MB oder PDF über 50 MB.
- Die Datei wurde ohne Download-Recht mit Ihnen geteilt.
- Die Prüfung ist noch nicht durch, weil der Speicher langsam ist oder gerade ein
  sehr großer Ordner geöffnet wurde. Eine Minute warten und die Seite neu laden.

Öffnet sich die Rechnung mit einer Meldung:

| Meldung | Bedeutung |
|---|---|
| Die Datei enthält keine E-Rechnung in einem Format, das die App liest. | Die Datei ist keine E-Rechnung oder in einem Format, das die App nicht liest. |
| Dies ist eine Rechnung im Format ZUGFeRD 1.0, einem alten Format, das erkannt, aber nicht angezeigt wird. | Das alte Format von 2014. Den Lieferanten um ZUGFeRD 2 oder Factur-X bitten. |
| Die Datei ist beschädigt oder unvollständig und kann nicht gelesen werden. | Die Datei ist kaputt. Den Lieferanten bitten, sie erneut zu schicken. |
| Aus Sicherheitsgründen wird diese Datei nicht angezeigt. | Die Datei enthält etwas, das E-Rechnungen nie brauchen. An die IT geben. |
| Die Datei ist größer als die Grenze für die Anzeige. | XML über 20 MB, PDF über 50 MB oder mehr als 50 Rechnungen in einer FatturaPA- oder Facturae-Datei. |
| Diese Datei wurde ohne Download-Recht geteilt. | Wer sie geteilt hat, hat keinen Download erlaubt, deshalb wird der Inhalt nicht gezeigt. |

Wird eine Rechnung falsch angezeigt, melden Sie das bitte im
[Issue-Tracker](https://github.com/Razluhk/zirpi/issues). **Hängen Sie
keine echte Rechnung an:** Beschreiben Sie, welches Feld betroffen ist, oder
entfernen Sie vorher Namen, Adressen und Bankdaten.

## Für Administratoren

### Zirpi installieren

Sie brauchen Nextcloud 33 bis 35, PHP 8.2 oder neuer (Nextcloud 35 selbst
verlangt 8.3) und die Viewer-App, die zu Nextcloud gehört und von Haus aus an ist. Keine Änderung an der Datenbank, kein
Java, keine Hilfsprogramme, kein Cron-Job.

**Aus dem App Store.** Dieser Weg ist auf jeder Nextcloud gleich:

1. Als Administrator anmelden, oben rechts auf das eigene Bild klicken und
   **Apps** öffnen.
2. Nach „Zirpi“ suchen und auf **Herunterladen und aktivieren** klicken.
3. **Dateien** öffnen und eine XML-Rechnung anklicken. Das war es, es gibt
   nichts einzurichten.

**Auf der Kommandozeile.** Im Ordner Ihrer Nextcloud, hier unter Debian oder
Ubuntu:

```
cd /var/www/nextcloud
sudo -E -u www-data php occ app:install zirpi
```

Der Benutzer ist der, unter dem Ihr Webserver läuft: `www-data` bei Debian und
Ubuntu, `apache` bei Fedora und CentOS, `http` bei Arch, `wwwrun` bei openSUSE.

**Ohne App Store,** wenn der Server ihn nicht erreicht: `zirpi-1.7.0.tar.gz`
von den [Releases](https://github.com/Razluhk/zirpi/releases) herunterladen und
in den Ordner `apps` entpacken:

```
cd /var/www/nextcloud
sudo tar -xzf /tmp/zirpi-1.7.0.tar.gz -C apps
sudo chown -R www-data:www-data apps/zirpi
sudo -E -u www-data php occ app:enable zirpi
```

Die Zeile mit `chown` bitte nicht auslassen: Ohne sie kann Nextcloud die App
später weder aktualisieren noch entfernen. Nennt Ihre `config.php` einen eigenen
Ordner für zusätzliche Apps (`apps_paths`), nehmen Sie diesen statt `apps`.

**Ohne Kommandozeile,** etwa auf gemietetem Webspace: das Archiv auf dem eigenen
Rechner entpacken, den Ordner `zirpi` in den Ordner `apps` Ihrer Nextcloud
hochladen und Zirpi in Nextcloud unter **Apps** aktivieren.

<details>
<summary>Docker, All-in-One und Snap</summary>

Der App Store funktioniert dort genauso. Wer lieber die Kommandozeile nimmt:

| Ihre Nextcloud | Befehl |
|---|---|
| Docker-Image | `docker exec -it --user www-data nextcloud php occ app:install zirpi` |
| All-in-One | `sudo docker exec --user www-data -it nextcloud-aio-nextcloud php occ app:install zirpi` |
| Snap | `sudo nextcloud.occ app:install zirpi` |

In der ersten Zeile ist `nextcloud` der Name Ihres Containers; `docker ps` zeigt
ihn. Ein selbst entpacktes Archiv gehört im Docker-Image nach `custom_apps`, nicht
nach `apps`.

</details>

### Aktualisieren und entfernen

- **Aktualisieren:** unter **Apps** wie jede andere App, oder mit
  `occ app:update zirpi`. Von Hand entpackt? Den Ordner `apps/zirpi` löschen,
  das neue Archiv wie oben entpacken und `occ upgrade` ausführen.
- **Entfernen:** unter **Apps** oder mit `occ app:remove zirpi`. Ihre Rechnungen
  bleiben, wie sie sind.
- **Bisher Billuminate benutzt,** so hieß diese App bis Version 1.5.0? Zuerst
  mit `occ app:remove billuminate` entfernen, sonst öffnen beide Ihre
  Rechnungen. Einstellungen oder Daten hatte sie keine.

`occ` steht für die lange Form von oben, etwa `sudo -E -u www-data php occ`.

### Was die App speichert

- Keine Datenbanktabellen, keine App-Einstellungen, keine Kopien von
  Rechnungen.
- Je Dateiversion einen Cache-Eintrag, welches Format die Datei hat (für den
  Eintrag „E-Rechnung anzeigen“), 7 Tage lang. Er enthält keine
  Rechnungsinhalte.
- Fehler werden mit der Datei-ID und der Art des Fehlers geloggt, nie mit dem
  Inhalt der Rechnung.
- Im Browser merkt sich die App eine einzige Sache: ob der Röntgenblick
  eingeschaltet ist.
- Nach dem Deinstallieren bleiben auf dem Server nur Cache-Einträge, die von
  selbst ablaufen.

### Zugriff und Grenzen

- Die App liest Dateien nur über die Dateien der jeweiligen Person, mit deren
  Rechten. Eine ohne Download-Recht geteilte Datei wird nicht angezeigt.
- Die Aktion gibt es bei den eigenen Dateien und auf öffentlichen
  Freigabe-Links, nicht im Papierkorb. Bei einem Link prüft die App den Link
  (Teilen per Link eingeschaltet, nicht abgelaufen, Passwort in diesem
  Browser eingegeben), dass die Datei im Geteilten liegt und dass der Link
  Downloads erlaubt; ein Link mit „Download verbergen“ zeigt keinen
  Rechnungsinhalt.
- Grenzen: XML bis 20 MB und 250 000 Elemente, PDF bis 50 MB, bis zu 50
  Rechnungen in einer FatturaPA- oder Facturae-Datei; die Seite zeigt bis zu
  5000 Positionen.
- Die Formatprüfung hinter dem Menüeintrag ist begrenzt (120 Anfragen pro
  Minute und Person).
- Der Export in Dateien liest 20 Dateien je Anfrage und ist auf 60 Anfragen
  pro Minute und Person begrenzt. Es gibt ihn für markierte eigene Dateien,
  nicht auf öffentlichen Links.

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
Rechnungsinhalte und überträgt selbst nichts an Dritte. Wer eine Datei sehen
kann, etwa über einen öffentlichen Link oder auf externem Speicher, bestimmt
Ihre Nextcloud. Die Aufbewahrung nach GoBD regelt weiterhin
Ihr Archiv; die App ist eine Lesehilfe, kein Archiv und kein Prüfwerkzeug.

### Wenn etwas hakt

- **„E-Rechnung anzeigen“ fehlt, oder ein Klick auf eine XML-Datei öffnet den
  Texteditor:** Die üblichen Gründe stehen unter „Wenn etwas nicht stimmt“.
  Betrifft es alle Dateien, ist die Viewer-App abgeschaltet. Kommt und geht es,
  im Protokoll nach „Probing a file failed“ suchen (der Speicher hat nicht
  geantwortet) und an die Begrenzung der Anfragen oben denken.
- **Escape schließt den Viewer nicht mehr, nachdem in die Rechnung geklickt
  wurde:** Der abgeschottete Rahmen kann die Taste nicht weitergeben. Mit Tab
  den Rahmen verlassen oder neben die Rechnung klicken.
