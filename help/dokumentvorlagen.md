---
titel: Dokumentvorlagen
gruppe: Administration
reihenfolge: 515
zielgruppe: admin
vorlagen: admin/doc-templates/index, admin/doc-templates/form, documents/head, documents/foot
---
Mit Dokumentvorlagen gestaltest du, wie Angebote für deine Kundinnen und Kunden aussehen: Logo, Farbe, Schrift, Absender, Einleitung, Bedingungen, Schlusstext und eine Fußzeile mit bis zu drei Spalten. Die Vorlage gilt für die Druckansicht, das PDF (Drucken → Als PDF sichern) und die Online-Ansicht mit Annahme-Link. Rechnungen sollen später dieselben Vorlagen nutzen. Bearbeiten darf, wer das Recht `tenant.admin` hat.

## So gehst du vor {#ablauf}

1. **Verwaltung → Dokumentvorlagen → Neue Vorlage.** Die Felder sind mit deinen Angaben aus *Einstellungen → Angebotsdokumente* vorbelegt.
2. Logo, Farbe, Schrift und Texte einstellen. Rechts siehst du eine **Vorschau mit Beispieldaten** (Musterkunde GmbH), die sich beim Tippen aktualisiert. Ohne JavaScript klickst du auf **Vorschau aktualisieren**.
3. **Speichern.** Die erste Vorlage wird automatisch zur **Standardvorlage**; sie gilt für alle Angebote ohne eigene Auswahl.
4. Mehrere Vorlagen (z. B. „Mit Logo“ und „Neutral für Partner“): im Angebot unter *Bezug → Dokumentvorlage* auswählen. **Kopieren** legt eine Variante an, **Als Standard** wechselt die Standardvorlage, **Löschen** stellt betroffene Angebote auf die Standardvorlage zurück.

Ohne jede Vorlage sehen Angebote aus wie bisher: Absender, Bedingungen und Fußzeile aus den Einstellungen, Logo des Mandanten oben rechts.

## Felder {#felder}

- `name` **Name der Vorlage** – nur intern sichtbar, z. B. „Standard mit Logo“. Je Dokumentart eindeutig.
- `is_default` **Als Standardvorlage verwenden** – es gibt höchstens eine Standardvorlage je Dokumentart.
- `logo_mode` **Logo auf dem Dokument** – *Logo des Mandanten* (aus *Einstellungen → Eigenes Logo*), *Eigenes Logo nur für Dokumente* (z. B. eine hochauflösende Druckversion) oder *Kein Logo*.
- `doc_logo` **Eigenes Dokumentlogo** – SVG, PNG, JPG, GIF oder WebP bis 1 MB, gleiche Prüfung wie das Mandantenlogo (keine Skripte in SVG). Für den Druck am besten SVG oder PNG ab 600 Pixel Breite.
- `remove_logo` **Eigenes Dokumentlogo entfernen** – löscht die Datei beim Speichern.
- `logo_position` **Position** – links, mittig oder rechts über dem Anschriftenfeld.
- `logo_width` **Breite (mm)** – 20 bis 90 mm; die Höhe ergibt sich aus dem Seitenverhältnis (höchstens 40 mm).
- `font` **Schrift** – serifenlos, mit Serifen oder modern. Es werden nur Schriften genutzt, die auf dem Rechner vorhanden sind; es werden keine Schriften aus dem Internet geladen.
- `font_size` **Schriftgröße (pt)** – 9 bis 12 pt für den Fließtext.
- `accent` **Akzentfarbe** – für Überschriften, die Linie unter dem Tabellenkopf, die Summenlinie und die Fußzeilenlinie. Ist die Farbe auf Weiß schlecht lesbar (Kontrast unter 4,5 : 1), bleiben Überschriften schwarz und nur die Linien werden farbig.
- `heading` **Überschrift** – steht vor der Nummer, z. B. „Angebot“ oder „Kostenvoranschlag“.
- `return_line` **Rücksendezeile** – kleine Absenderzeile über der Empfängeranschrift für Fensterumschläge.
- `sender` **Absender** – Anschrift, Telefon, E-Mail rechts oben; der Name des Mandanten steht automatisch darüber.
- `intro` **Einleitung** – Text vor der Leistungsbeschreibung, z. B. Anrede und Dank für die Anfrage.
- `terms` **Bedingungen** – Zahlungsziel, Leistungszeitraum, Gültigkeit.
- `closing` **Schlusstext** – Text nach den Bedingungen, z. B. Grußformel.
- `show_discount` **Spalte „Rabatt“ zeigen** – ausblenden, wenn du keine Rabatte gibst.
- `show_tax` **Spalte „USt“ zeigen** – die Umsatzsteuer-Summen je Satz stehen immer unter der Tabelle.
- `footer_1`, `footer_2`, `footer_3` **Fußzeile, Spalten 1 bis 3** – z. B. Anschrift und Geschäftsführung · Bankverbindung · USt-IdNr. und Registergericht. Leere Spalten fallen weg.

## Platzhalter in Dokumentvorlagen {#platzhalter}

In Einleitung, Bedingungen, Schlusstext, Absender, Rücksendezeile und Fußzeile kannst du Platzhalter verwenden. Unbekannte Platzhalter bleiben leer.

| Platzhalter | Wert |
|---|---|
| `{{firma}}` | Name des Kundenunternehmens |
| `{{ansprechpartner}}` | Vor- und Nachname der Ansprechperson aus der Verkaufschance |
| `{{nummer}}` | Angebotsnummer, z. B. A-2026-001 |
| `{{titel}}` | Titel des Angebots |
| `{{version}}` | Versionsnummer |
| `{{datum}}` | Datum der Version |
| `{{gueltig_bis}}` | Gültig bis |
| `{{summe_netto}}` | Nettobetrag |
| `{{summe_brutto}}` | Bruttobetrag (nur bei Positionen) |
| `{{mandant}}` | Name deines Unternehmens |

Beispiel für eine Einleitung: „Sehr geehrte Damen und Herren, vielen Dank für Ihre Anfrage. Gern bieten wir der {{firma}} an:“

## Gut zu wissen {#hinweise}

- Eine Vorlage ändert das **Aussehen**, nicht den Inhalt: Positionen, Beträge und Leistungsbeschreibung kommen aus der Angebotsversion. Der Nachweis einer Online-Annahme (Prüfsumme) bezieht sich auf den Inhalt.
- Änderst du eine Vorlage, sehen auch bereits versendete Angebote beim nächsten Öffnen so aus. Für einen dauerhaft festen Stand sichere das Angebot als PDF.
- Die Gestaltung wird nur aus geprüften Werten erzeugt (Farbcode, Zahlen, Auswahllisten); eigenes CSS oder HTML ist in Vorlagen nicht möglich.
