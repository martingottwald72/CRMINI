---
titel: Adressen importieren
gruppe: Marketing
reihenfolge: 240
vorlagen: marketing/import
---
Mit dem Import übernimmst du Adressen aus Excel, Messelisten oder alten Systemen als Kontakte (mit Firma) oder als Leads – auf Wunsch direkt in eine Kampagne. Bereits vorhandene Personen (gleiche E-Mail-Adresse) werden aktualisiert statt doppelt angelegt.

## Felder {#felder}

- `entity` **Anlegen als** – *Kontakte (mit Firma)* legt Unternehmen und Personen an; *Leads (Interessenten)* legt Leads zum Qualifizieren an.
- `campaign_id` **Direkt in Kampagne** – die importierten Personen werden gleich Teilnehmer dieser Kampagne.
- `file` **CSV-Datei** – Excel: *Speichern unter → CSV (Trennzeichen-getrennt)* oder *CSV UTF-8*. Trennzeichen Semikolon oder Komma.
- `csv` **… oder Daten einfügen** – Inhalt direkt einfügen, erste Zeile mit Spaltennamen, z. B. `Vorname;Nachname;E-Mail;Firma;Einwilligung`.
- `consent_source` **Herkunft der Einwilligungen** – z. B. „Messe Kiel 2026, Anmeldeformular mit Unterschrift“. Nur wenn hier eine Herkunft steht, wird „Einwilligung = ja“ übernommen (Nachweispflicht nach DSGVO). Ohne Einwilligung keine Werbe-Mails.

## Erkannte Spalten {#spalten}

| Spalte | Auch erkannt als |
|---|---|
| Vorname | first name, firstname |
| Nachname | Name, last name, lastname, Familienname |
| E-Mail | email, Mail, E-Mail-Adresse, Emailadresse |
| Telefon | phone, tel, Telefonnummer, Mobil |
| Firma | Unternehmen, company, Organisation, Firmenname |
| Position | Funktion, title, job title, Rolle |
| Ort | Stadt, city |
| Branche | industry |
| Quelle | source, Herkunft |
| Einwilligung | consent, opt-in, optin, newsletter (Werte: ja/nein) |
| Tags | Schlagwörter, Schlagworte (kommagetrennt) |
| Notiz | Notizen, Bemerkung, notes |

Groß- und Kleinschreibung der Spaltennamen ist egal. Höchstens 5.000 Zeilen je Import. Nach dem Import zeigt CRMini, wie viele Datensätze angelegt, übersprungen oder fehlerhaft waren; *Letzte Importe* listet frühere Läufe.

> Tipp: Erst mit fünf Zeilen testen, dann die ganze Liste importieren.
