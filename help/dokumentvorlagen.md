---
titel: Dokumentvorlagen
gruppe: Administration
reihenfolge: 515
zielgruppe: admin
vorlagen: admin/doc-templates/index, admin/doc-templates/form, admin/doc-templates/fields, crm/quotes/document-edit, documents/head, documents/foot
---
Mit Dokumentvorlagen gestaltest du, wie Angebote für deine Kundinnen und Kunden aussehen: Logo, Schrift, Farbe und Größe jedes Bereichs, Absender, Einleitung, Bedingungen, Schlusstext und eine Fußzeile mit bis zu drei Spalten. Texte schreibst du formatiert (fett, kursiv, Listen, Links) wie in einem Textprogramm. Die Vorlage gilt für die Druckansicht, das PDF (Drucken → Als PDF sichern) und die Online-Ansicht mit Annahme-Link. Bearbeiten darf, wer das Recht `tenant.admin` hat.

## So gehst du vor {#ablauf}

1. **Verwaltung → Dokumentvorlagen → Neue Vorlage.** Die Felder sind mit deinen Angaben aus *Einstellungen → Angebotsdokumente* vorbelegt.
2. Logo, Farbe, Schrift und Texte einstellen. Rechts siehst du eine **Vorschau mit Beispieldaten** (Musterkunde GmbH), die sich beim Tippen aktualisiert. Ohne JavaScript klickst du auf **Vorschau aktualisieren**.
3. **Speichern.** Die erste Vorlage wird automatisch zur **Standardvorlage**; sie gilt für alle Angebote ohne eigene Auswahl.
4. Mehrere Vorlagen (z. B. „Mit Logo“ und „Neutral für Partner“): im Angebot unter *Bezug → Dokumentvorlage* auswählen. **Kopieren** legt eine Variante an, **Als Standard** wechselt die Standardvorlage, **Löschen** stellt betroffene Angebote auf die Standardvorlage zurück.

5. **Einzelnes Angebot anpassen:** im Angebot **Dokument bearbeiten** – dieselben Felder, mit Vorschau des echten Angebots. Die Änderungen gelten nur für dieses Angebot (*eigene Fassung*); **Auf Vorlage zurücksetzen** verwirft sie. Geht nur, solange das Angebot offen ist (Entwurf oder versendet).
6. **Beim Versand** hält CRMini die Gestaltung am Angebot fest. Spätere Änderungen an der Vorlage verändern ein versendetes Angebot also nicht mehr. Wählst du im Angebot eine andere Vorlage, ersetzt sie die eigene Fassung.

Ohne jede Vorlage sehen Angebote aus wie bisher: Absender, Bedingungen und Fußzeile aus den Einstellungen, Logo des Mandanten oben rechts.

## Felder {#felder}

- `name` **Name der Vorlage** – nur intern sichtbar, z. B. „Standard mit Logo“. Je Dokumentart eindeutig.
- `is_default` **Als Standardvorlage verwenden** – es gibt höchstens eine Standardvorlage je Dokumentart.
- `logo_mode` **Logo auf dem Dokument** – *Logo des Mandanten* (aus *Einstellungen → Eigenes Logo*), *Eigenes Logo nur für Dokumente* (z. B. eine hochauflösende Druckversion) oder *Kein Logo*.
- `doc_logo` **Eigenes Dokumentlogo** – SVG, PNG, JPG, GIF oder WebP bis 1 MB, gleiche Prüfung wie das Mandantenlogo (keine Skripte in SVG). Für den Druck am besten SVG oder PNG ab 600 Pixel Breite.
- `remove_logo` **Eigenes Dokumentlogo entfernen** – löscht die Datei beim Speichern.
- **Logo-Vorschau:** Mandantenlogo und eigenes Dokumentlogo erscheinen mit feinem Rahmen in ihrer echten Fläche, dazu Dateiname, Typ, Dateigröße, Abmessung in Pixeln und die Druckauflösung bei der eingestellten Breite (gut ab 300 dpi). Eine neu ausgewählte Datei zeigt CRMini schon vor dem Speichern.
- `logo_position` **Position** – links, mittig oder rechts über dem Anschriftenfeld.
- `logo_width` **Breite (mm)** – 20 bis 90 mm; die Höhe ergibt sich aus dem Seitenverhältnis (höchstens 40 mm).
- `font` **Schrift** – serifenlos, mit Serifen oder modern. Es werden nur Schriften genutzt, die auf dem Rechner vorhanden sind; es werden keine Schriften aus dem Internet geladen.
- `font_size` **Grundschrift (pt)** – 9 bis 12 pt; Ausgangswert für Anschrift, Texte und Bedingungen.
- `accent` **Linienfarbe** – Linie unter dem Tabellenkopf, Summenlinie und Fußzeilenlinie. Neue Vorlagen übernehmen sie auch als Farbe der Überschrift, wenn sie auf Weiß gut lesbar ist (Kontrast ab 4,5 : 1).
- `style_color` **Farbe je Bereich** – Überschrift, Datum und Version, Absender, Rücksendezeile, Anschrift, Texte, Tabellenkopf, Positionen, Summen, Bedingungen, Fußzeile.
- `style_size` **Größe je Bereich (pt)** – 6 bis 28 pt, halbe Punkte erlaubt (z. B. 7,5). Für gute Lesbarkeit Fließtext nicht unter 9 pt und dunkle Textfarben.
- `heading` **Überschrift** – steht vor der Nummer, z. B. „Angebot“ oder „Kostenvoranschlag“.
- `return_line` **Rücksendezeile** – kleine Absenderzeile über der Empfängeranschrift für Fensterumschläge.
- `sender` **Absender** – Anschrift, Telefon, E-Mail rechts oben; der Name des Mandanten steht automatisch darüber. Formatierbar.
- `intro` **Einleitung** – Text vor der Leistungsbeschreibung, z. B. Anrede und Dank für die Anfrage. Wie alle Textblöcke mit Werkzeugleiste: fett, kursiv, unterstrichen, Listen, Links, Platzhalter einfügen. Ohne JavaScript bleibt ein normales Textfeld.
- `terms` **Bedingungen** – Leistungszeitraum, Gültigkeit; mit `{{zahlungsbedingung}}` die Zahlungsbedingung des Kunden aus dem Unternehmensstamm.
- `closing` **Schlusstext** – Text nach den Bedingungen, z. B. Grußformel.
- `show_discount` **Spalte „Rabatt“ zeigen** – ausblenden, wenn du keine Rabatte gibst.
- `show_tax` **Spalte „USt“ zeigen** – die Umsatzsteuer-Summen je Satz stehen immer unter der Tabelle.
- `footer_1`, `footer_2`, `footer_3` **Fußzeile, Spalten 1 bis 3** – z. B. Anschrift und Geschäftsführung · Bankverbindung · USt-IdNr. und Registergericht. Leere Spalten fallen weg.

## Platzhalter in Dokumentvorlagen {#platzhalter}

In Einleitung, Bedingungen, Schlusstext, Absender, Rücksendezeile und Fußzeile kannst du Platzhalter verwenden (im Editor über **Platzhalter** in der Werkzeugleiste). Unbekannte Platzhalter bleiben leer.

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
| `{{zahlungsbedingung}}` | Text der Zahlungsbedingung des Kunden (sonst die Standardbedingung) |
| `{{zahlungsziel}}` | Zahlungsziel dieser Bedingung in Tagen |

Beispiel für eine Einleitung: „Sehr geehrte Damen und Herren, vielen Dank für Ihre Anfrage. Gern bieten wir der {{firma}} an:“

## Gut zu wissen {#hinweise}

- Eine Vorlage ändert das **Aussehen**, nicht den Inhalt: Positionen, Beträge und Leistungsbeschreibung kommen aus der Angebotsversion. Der Nachweis einer Online-Annahme (Prüfsumme) bezieht sich auf den Inhalt.
- Änderst du eine Vorlage, ändern sich nur Angebote, die noch nicht versendet wurden und keine eigene Fassung haben. Das eigene Dokumentlogo kommt immer aus der Vorlage.
- Die Gestaltung wird nur aus geprüften Werten erzeugt (Farbcodes, Zahlen, Auswahllisten). Formatierte Texte werden beim Speichern und bei der Ausgabe bereinigt: erlaubt sind Absätze, Überschriften, fett, kursiv, unterstrichen, durchgestrichen, Listen, Zitat, Trennlinie und Links (https, mailto); eigenes CSS, Skripte oder Bilder im Text sind nicht möglich.
