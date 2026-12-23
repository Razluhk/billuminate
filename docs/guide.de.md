# Anleitung zu Zirpi

[English](guide.md) · Deutsch · [Français](guide.fr.md) · [Español](guide.es.md) · [Polski](guide.pl.md)

| Sie möchten ... | Hier steht es |
|---|---|
| eine Rechnung lesen, bezahlen oder exportieren | [Für Buchhaltung und Einkauf](#für-buchhaltung-und-einkauf) |
| Zirpi installieren oder aktualisieren | [Zirpi installieren](#zirpi-installieren) |
| ein Problem lösen | [Wenn etwas nicht stimmt](#wenn-etwas-nicht-stimmt) |
| wissen, was Zirpi speichert und darf | [Für Administratoren](#für-administratoren) |

## Für Buchhaltung und Einkauf

### Eine Rechnung öffnen

Zirpi hat kein Symbol im App-Menü. Alles passiert in **Dateien**.

| Ihre Datei | So öffnen Sie sie |
|---|---|
| **XML-Rechnung** | Anklicken. |
| **PDF mit Rechnung darin** (ZUGFeRD 2, Factur-X) | Drei Punkte, dann **E-Rechnung anzeigen**. Ein Klick öffnet weiter das PDF. |
| **Öffentlicher Link** | Den Link öffnen. Das geht ohne Konto, außer der Link verbirgt den Download. |

Zirpi liest XRechnung, Peppol (in Belgien zwischen Unternehmen Pflicht),
FatturaPA, KSeF, ebInterface und Facturae, auch die signierten Dateien `.p7m` und
`.xsig`.

### Was Sie sehen

![Eine deutsche Rechnung in Zirpi: rechts der Zahlbetrag auf einer dunklen Karte, Verkäufer und Käufer nebeneinander, darunter die Positionen](screenshots/invoice-de.png)

- **Die Karte** zeigt den Zahlbetrag und das Datum. Ein Klick zeigt, wie er sich
  zusammensetzt. Der Strich ist rot, wenn die Rechnung überfällig ist, und grün
  bei einer Gutschrift.
- **Verkäufer und Käufer** klappen mit einem Klick auf: Anschrift, Steuernummern,
  Kontakt.
- **Die Reiter** führen zu Positionen, Summen und Zahlung, weiteren Angaben und
  Anlagen. Anlagen werden aufgelistet, nicht geöffnet.

Unter der Rechnung:

| Knopf | Was er macht |
|---|---|
| **Überweisung ausfüllen** | Kopiert Empfänger, IBAN und Betrag einzeln |
| **Mit PDF vergleichen** | Zeigt das PDF neben der Rechnung (Bildschirme ab 1200 Pixel). Ob beide dasselbe sagen, prüfen Sie. |
| **Zusammenfassung kopieren** | Ein paar Zeilen Text für eine Mail oder ein Ticket, ohne Bankdaten |
| **CSV exportieren** | Eine Tabelle für Excel und Co. |
| **Röntgenblick** | Zeigt die Nummer jedes Feldes in der europäischen Norm, etwa BT-1 |
| **Drucken** | Eine klare Fassung auf A4 |

### Bezahlen

> [!IMPORTANT]
> Vergleichen Sie vor dem Bezahlen immer Empfänger, IBAN und Betrag mit der
> Rechnung. Zirpi zeigt, was in der Rechnung steht. Ob sie echt ist, kann es nicht
> wissen.

- **Am Computer:** auf **Überweisung ausfüllen** klicken, dann auf eine Zeile, um
  sie zu kopieren, und im Online-Banking einfügen. Ein Haken zeigt, was erledigt
  ist.
- **Mit dem Handy daneben:** den GiroCode mit der Banking-App scannen.
- **Auf dem Handy selbst:** oben im Zahlungsabschnitt einen Wert gedrückt halten
  und **Kopieren** wählen.

<details>
<summary>Warum sehe ich keinen GiroCode?</summary>

Zirpi lässt ihn lieber weg, als etwas Falsches einzutragen. Das ist so, wenn

- es eine Gutschrift oder eine selbst ausgestellte Rechnung ist,
- nichts zu zahlen ist oder unklar ist, wie viel noch offen ist,
- es Raten oder mehrere Fälligkeiten gibt,
- die Währung nicht der Euro ist,
- die Rechnung Lastschrift, Karte oder ein anderes Zahlungsmittel nennt,
- die IBAN fehlt oder falsch ist oder Empfänger oder Verwendungszweck nicht
  eindeutig sind,
- der Verwendungszweck für einen GiroCode zu lang ist. **Überweisung ausfüllen**
  geht dann trotzdem.

</details>

### Rechnungen in eine Tabelle übernehmen

- **Eine Rechnung:** darunter auf **CSV exportieren** klicken.
- **Mehrere:** in Dateien mindestens drei markieren, dann oben
  **Rechnungsdaten exportieren (CSV)**, manchmal hinter den drei Punkten. Sie
  bekommen eine Zeile je Rechnung.

Die Tabelle öffnet sich in Excel und LibreOffice. Sie ersetzt die Rechnung nicht:
Bewahren Sie das Original auf.

<details>
<summary>Gut zu wissen zur Tabelle</summary>

- Eine Datei, die sich nicht lesen lässt, bekommt eine Zeile mit dem Grund.
  Dateien ohne Rechnung werden übersprungen, eine Meldung nennt die Anzahl.
- Gutschriften nennen ihre Beträge meist ohne Minus. Sehen Sie vor dem Addieren in
  die Spalte „Rechnungsart“.
- Bei Raten bleibt die Spalte „Fälligkeitsdatum“ leer. Die Termine stehen in der
  letzten Spalte.
- Bankdaten stehen nur dort, wo die Rechnung eine eindeutige Überweisung verlangt.
- Mehr als 1.200 Dateien dauern ein paar Minuten. Der Export läuft von selbst
  weiter.
- Komma oder Punkt richtet sich nach der Sprache Ihrer Nextcloud; Excel sollte auf
  dieselbe eingestellt sein. Excel streicht führende Nullen und rundet sehr lange
  Nummern: mit **Daten > Aus Text/CSV** als Text einlesen, dann bleiben sie.
- Es ist kein DATEV-Format. Ein Programm, das E-Rechnungen liest, sollte die
  Originaldatei bekommen.

</details>

### Was Zirpi nicht macht

- **Prüfen:** Ob eine Rechnung den Regeln folgt, sagen die App INValidator oder der
  KoSIT-Prüfer. Auch Signaturen werden nicht geprüft.
- **Archivieren:** Zirpi ändert, verschiebt und speichert keine Datei.
- **Ergänzen:** Die ZUGFeRD-Profile MINIMUM und BASIC WL haben keine Positionen, und
  die Seite sagt das. Von EXTENDED zeigt sie den Teil, den EN 16931 festlegt.

### Wenn etwas nicht stimmt

**„E-Rechnung anzeigen“ fehlt, oder ein Klick öffnet den Texteditor?**

- Die Datei enthält keine E-Rechnung. Viele PDF-Rechnungen sind nur ein PDF.
- Das Format wird nicht unterstützt, oder die Datei ist beschädigt, verschlüsselt
  oder zu groß.
- Die Datei wurde ohne Erlaubnis zum Herunterladen mit Ihnen geteilt.
- Der Speicher ist langsam. Eine Minute warten und die Seite neu laden.

**Eine Meldung statt der Rechnung?**

| Meldung | Was tun |
|---|---|
| Die Datei enthält keine E-Rechnung in einem Format, das die App liest. | Den Lieferanten um eines der Formate oben bitten. |
| Dies ist eine Rechnung im Format ZUGFeRD 1.0, einem alten Format, das erkannt, aber nicht angezeigt wird. | Um ZUGFeRD 2 oder Factur-X bitten. |
| Die Datei ist beschädigt oder unvollständig und kann nicht gelesen werden. | Den Lieferanten bitten, sie erneut zu schicken. |
| Aus Sicherheitsgründen wird diese Datei nicht angezeigt. | Sie enthält etwas, das Rechnungen nie brauchen. An die IT geben. |
| Die Datei ist größer als die Grenze für die Anzeige. | Siehe [Grenzen](#grenzen). |
| Diese Datei wurde ohne Download-Recht geteilt. | Wer sie geteilt hat, muss den Download erlauben. |

**Eine Rechnung wird falsch angezeigt?** Bitte sagen Sie es mir im
[Issue-Tracker](https://github.com/Razluhk/zirpi/issues), aber **hängen Sie nie
eine echte Rechnung an**. Der Name des Feldes genügt.

## Für Administratoren

### Zirpi installieren

Sie brauchen Nextcloud 33 bis 35 und PHP 8.2 oder neuer (Nextcloud 35 selbst
verlangt 8.3). Die Viewer-App muss aktiviert sein; sie gehört zu Nextcloud.

**Aus dem App Store, auf jeder Nextcloud gleich:**

1. Als Administrator oben rechts auf das eigene Bild klicken und **Apps** öffnen.
2. Nach „Zirpi“ suchen und auf **Herunterladen und aktivieren** klicken.
3. **Dateien** öffnen und eine XML-Rechnung anklicken. Einzurichten gibt es nichts.

<details>
<summary>Auf der Kommandozeile</summary>

Im Ordner Ihrer Nextcloud, hier unter Debian oder Ubuntu:

```
cd /var/www/nextcloud
sudo -E -u www-data php occ app:install zirpi
```

Der Benutzer ist der, unter dem Ihr Webserver läuft: `www-data` bei Debian und
Ubuntu, `apache` bei Fedora und CentOS, `http` bei Arch, `wwwrun` bei openSUSE.

</details>

<details>
<summary>Von Hand, ohne App Store</summary>

`zirpi-1.7.0.tar.gz` von den
[Releases](https://github.com/Razluhk/zirpi/releases) herunterladen und in den
Ordner `apps` entpacken:

```
cd /var/www/nextcloud
sudo tar -xzf /tmp/zirpi-1.7.0.tar.gz -C apps
sudo chown -R www-data:www-data apps/zirpi
sudo -E -u www-data php occ app:enable zirpi
```

Die Zeile mit `chown` bitte nicht auslassen: Ohne sie kann Nextcloud die App weder
aktualisieren noch entfernen. Nennt Ihre `config.php` einen eigenen Ordner für
zusätzliche Apps (`apps_paths`), nehmen Sie diesen statt `apps`.

**Keine Kommandozeile,** etwa auf gemietetem Webspace? Das Archiv auf dem eigenen
Rechner entpacken, den Ordner `zirpi` nach `apps` hochladen und Zirpi unter
**Apps** aktivieren.

</details>

<details>
<summary>Docker, All-in-One und Snap</summary>

| Ihre Nextcloud | Befehl |
|---|---|
| Docker-Image | `docker exec -it --user www-data nextcloud php occ app:install zirpi` |
| All-in-One | `sudo docker exec --user www-data -it nextcloud-aio-nextcloud php occ app:install zirpi` |
| Snap | `sudo nextcloud.occ app:install zirpi` |

In der ersten Zeile ist `nextcloud` der Name Ihres Containers; `docker ps` zeigt
ihn. Ein selbst entpacktes Archiv gehört im Docker-Image nach `custom_apps`.

</details>

### Aktualisieren und entfernen

| | Unter **Apps** oder mit |
|---|---|
| **Aktualisieren** | `occ app:update zirpi` |
| **Entfernen** | `occ app:remove zirpi` |

`occ` steht kurz für eine Zeile wie `sudo -E -u www-data php occ`.

- **Von Hand aktualisieren:** den Ordner `apps/zirpi` löschen, das neue Archiv
  entpacken und `occ upgrade` ausführen.
- **Sie kommen von Billuminate,** dem Namen bis 1.5.0? Zuerst mit
  `occ app:remove billuminate` entfernen, sonst öffnen beide Ihre Rechnungen.

### Was Zirpi speichert

| Wo | Was |
|---|---|
| Datenbank, Einstellungen | nichts |
| Cache | das Format einer Datei, 7 Tage lang, ohne Rechnungsinhalt |
| Protokoll | Datei-ID und Art des Fehlers, nie Rechnungsinhalt |
| Browser | ob der Röntgenblick an ist |

Es wird nichts an andere gesendet. Aufbewahrungspflichten wie die GoBD bleiben
Sache Ihres Archivs.

### Zugriff

- Zirpi liest Dateien mit den Rechten des Benutzers, nie mit mehr. Eine Datei, die
  ohne Download geteilt wurde, wird nicht angezeigt.
- Bei öffentlichen Links prüft es, ob der Link gültig ist, das Passwort eingegeben
  wurde und der Download erlaubt ist.
- Im Papierkorb gibt es keinen Eintrag.

### Grenzen

| | |
|---|---|
| XML | 20 MB, 250.000 Elemente |
| PDF | 50 MB |
| FatturaPA, Facturae | 50 Rechnungen je Datei |
| Positionen auf der Seite | 5.000 |
| Formatprüfung | 120 Anfragen je Minute und Benutzer |
| Export einer Auswahl | 60 Anfragen je Minute und Benutzer, je 20 Dateien |

### Sicherheit

- Die Seite entsteht auf dem Server, ganz ohne Skripte, und läuft in einem
  abgeschotteten Rahmen ohne Zugriff auf die Nextcloud-Sitzung.
- XML wird ohne externe Verweise gelesen, ein DOCTYPE wird abgelehnt.
- PDFs liest Zirpi mit einem eigenen Parser und festen Grenzen.

Mehr dazu in [How it works](how-it-works.md) (englisch). Sicherheitsprobleme bitte
vertraulich melden, siehe [SECURITY.md](../SECURITY.md).

### Fehlersuche

- **„E-Rechnung anzeigen“ fehlt überall:** Die Viewer-App ist deaktiviert.
- **Es fehlt nur manchmal:** im Protokoll nach „Probing a file failed“ suchen. Der
  Speicher hat nicht geantwortet.
- **Escape schließt die Ansicht nicht:** zuerst Tab drücken oder neben die Rechnung
  klicken. Der abgeschottete Rahmen gibt die Taste nicht weiter.
