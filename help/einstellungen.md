---
titel: Einstellungen des Mandanten
gruppe: Administration
reihenfolge: 510
zielgruppe: admin
vorlagen: admin/settings
---
Unter *Einstellungen* legt die Administration fest, wie CRMini in deinem Mandanten arbeitet: Bereiche und E-Mail-Eingang, Service-Level, Textbausteine, Lead-Scoring, Vertriebsziele, Angebotsdokumente, Logo, Farbset und Mail-Messung. Welche Abschnitte du siehst, hängt von deinen Rechten ab (`tenant.admin`, `service.admin`, `marketing.admin`).

## Bereiche (Anfragekategorien) {#bereiche}

Eingehende Anfragen (E-Mail, Formular, Ticket) werden über Empfängeradresse oder Schlüsselwörter einem Bereich zugeordnet. Vertriebsbereiche erzeugen Leads, Servicebereiche Tickets.

- `name` **Name** – z. B. „Vertrieb Beratung“ oder „Support Software“.
- `kind` **Art** – *Vertrieb (→ Lead)*, *Service (→ Ticket)* oder *beides*.
- `email_alias` **Empfängeradresse** – z. B. vertrieb@deine-firma.de; Mails an diese Adresse landen in diesem Bereich.
- `default_assignee_user_id` **Standard-Zuständig** – wer neue Eingänge bekommt.
- `default_team_id` **Standard-Team** – Team der neuen Eingänge.
- `round_robin` **Neue Leads reihum verteilen** – wer im Standard-Team am wenigsten offene Leads hat, bekommt den nächsten.
- `keywords` **Schlüsselwörter (kommagetrennt)** – z. B. „Rechnung, Login, Passwort“; passen sie im Betreff oder Text, landet die Anfrage hier.

## Service-Level (SLA) und Kundenpflege {#sla}

- `first` **Erstreaktion (Minuten)** – je Priorität, bis wann die erste Antwort kommen muss.
- `resolution` **Lösung (Minuten)** – je Priorität, bis wann das Ticket gelöst sein muss.
- `business_hours` **Geschäftszeiten** – z. B. `1-5 08:00-17:00` (1 = Montag … 7 = Sonntag) in der Zeitzone des Mandanten. Leer: Fristen laufen rund um die Uhr. Gilt für neue Tickets und Prioritätswechsel.
- `care_days` **Kundenpflege: Hinweis nach Tagen ohne Kontakt** – löst „Kunde seit X Tagen ohne Kontakt“ aus (höchstens einmal im Monat je Kunde).

## Textbausteine für Ticketantworten {#textbausteine}

- `title` **Titel** – Name des Bausteins in der Auswahl, z. B. „Passwort zurückgesetzt“.
- `body` **Text** – die Antwort mit Platzhaltern `{{name}}` (Kunde), `{{ticket}}` (Ticketnummer), `{{agent}}` (dein Name).

## Lead-Scoring {#scoring}

Punkte aus Regeln plus Interaktion: Klick +5, Anmeldung +15, Webformular +15, Reaktion +20, Teilnahme +25. Ab der MQL-Schwelle wird ein Kontakt „Marketing-qualifiziert“.

- `entity` **Art** – Regel für *Lead* oder *Kontakt*.
- `field` **Feld** – Lead: E-Mail, Telefon, Priorität, Quelle, Firma, Status, Bereich; Kontakt: E-Mail, Telefon, Position, Ort, Quelle, Lebenszyklus, Unternehmen.
- `op` **Bedingung** – wie bei Workflows (ist gleich, enthält, ist nicht leer …).
- `value` **Wert** – z. B. „Empfehlung“ bei Quelle.
- `points` **Punkte** – −100 bis 100; negative Punkte senken die Wertung.

## Vertriebsziele {#ziele}

- `user_id` **Person** – Ziel für eine Person oder das gesamte Team.
- `period` **Monat** – z. B. 2027-01.
- `amount` **Ziel (€)** – Umsatzziel; die Auswertungen vergleichen es mit dem gewonnenen Umsatz.

## Angebotsdokumente {#dokumente}

- `doc_sender` **Absender** – Anschrift, Telefon, E-Mail oben im Angebot.
- `quote_terms` **Bedingungen** – Zahlungsziel, Leistungszeitraum, Annahme.
- `doc_footer` **Fußzeile** – Bankverbindung, USt-IdNr., Registergericht.

## Eigenes Logo {#logo}

- `logo` **Logodatei** – SVG, PNG, JPG, GIF oder WebP, höchstens 1 MB. Erscheint oben links auf allen Seiten des Mandanten, auch auf Fehlerseiten, öffentlichen Webformularen, im Kundenportal, in der öffentlichen Hilfe und oben rechts auf Angebotsdokumenten. Am besten mit transparentem Hintergrund im Querformat; angezeigt wird es höchstens 56 Pixel hoch auf heller Fläche. SVG-Dateien mit Skripten oder Verweisen auf andere Dateien werden abgelehnt – dann als reines Bild exportieren oder PNG nehmen. **Logo entfernen** zeigt wieder den Schriftzug „CRMini“. In eingebetteten Formularen (iframe auf deiner Website) erscheint kein Logo.

## Farbset der Oberfläche {#farbset}

- `color_set` **Farbset** – eines von 15 Farbsets für Seitenleiste, Buttons, Links und Hervorhebungen, z. B. *Hafenblau* (Standard), *Petrol*, *Leuchtturm* oder *Graphit*. Gilt sofort für alle Personen im Mandanten. Alle Sets erfüllen die Kontrastanforderungen. Details im Kapitel [Design und CSS-Style-Guide](/anleitung/design-css#farbsets).

## Allgemein & E-Mail-Eingang {#allgemein}

- `click_tracking` **Klicks in Werbe-Mails zählen** – Links laufen über einen Zähllink; Grundlage der Klickrate.
- `open_tracking` **Öffnungen von Werbe-Mails messen (Zählpixel)** – standardmäßig aus. Nur einschalten, wenn dein Einwilligungstext die Messung nennt. Service-Mails werden nie gemessen; die Öffnungsrate ist ein Näherungswert.
- `survey_after_resolve` **Nach gelöstem Ticket Zufriedenheitsumfrage senden** – CSAT 1–5.
- `inbound_default` **Nicht zuordenbare E-Mails werden** – *Tickets* oder *Leads*.
- `mql_threshold` **MQL-Schwelle (Punkte)** – ab dieser Punktzahl gilt ein Kontakt als Marketing-qualifiziert (Standard 50).
- `renewal_lead_days` **Verlängerungs-Vorlauf (Tage)** – so viele Tage vor Vertragsende entsteht die Verlängerungs-Chance (Standard 30).
- `rotate_inbound` **Adresse erzeugen / neu erzeugen** – Webhook-Adresse für den E-Mail-Eingang. Ein Weiterleitungsdienst schickt Mails als JSON (from, to, subject, text) dorthin; Antworten mit [T-…] im Betreff landen im passenden Ticket. Neu erzeugen macht die alte Adresse ungültig.

Von hier aus erreichst du auch [Pipelines & Phasen und Eigene Felder](/anleitung/felder-pipelines).
