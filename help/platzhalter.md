---
titel: Platzhalter-Übersicht
gruppe: Nachschlagen
reihenfolge: 600
---
Platzhalter in doppelten geschweiften Klammern werden beim Versand oder Anlegen durch echte Werte ersetzt. Welche Platzhalter gelten, hängt davon ab, wo du schreibst. Unbekannte Platzhalter bleiben leer.

## E-Mail-Vorlagen (Kampagnen, Workflows) {#vorlagen}

| Platzhalter | Wert |
|---|---|
| `{{first_name}}` | Vorname der Person |
| `{{last_name}}` | Nachname der Person |
| `{{email}}` | E-Mail-Adresse der Person |
| `{{company}}` | Firma der Person |
| `{{tenant}}` | Name deines Mandanten |

## Textbausteine {#textbausteine}

| Platzhalter | Wert |
|---|---|
| `{{name}}` | Name des Kunden (Kontakt, Lead oder Absender); in Ticketantworten sonst „Kundin, Kunde“ |
| `{{first_name}}`, `{{last_name}}` | Vor- und Nachname der Person |
| `{{company}}` | Firma der Person |
| `{{tenant}}` | Name deines Mandanten |
| `{{ticket}}` | Ticketnummer, z. B. T-2026-001 (nur bei Tickets) |
| `{{agent}}` | beim Einfügen: dein Name; beim automatischen Anhängen: die zuständige Person des Tickets |
| `{{date}}` | heutiges Datum |

## Aufgaben im Kampagnen-Ablauf {#kampagnen}

| Platzhalter | Wert |
|---|---|
| `{{name}}` | Name des Teilnehmers |
| `{{campaign}}` | Name der Kampagne |

## Workflows (Aufgaben, Benachrichtigungen, Tickets, Chancen) {#workflows}

Jedes Feld des auslösenden Datensatzes ist als `{{feldname}}` verfügbar (gekürzt auf 120 Zeichen). Häufig genutzt:

| Platzhalter | Wert |
|---|---|
| `{{name}}` | Personenname; sonst Ansprechperson, Name, Titel oder Betreff des Datensatzes |
| `{{title}}` | Titel (Lead, Chance, Angebot, Projekt, Vertrag) |
| `{{subject}}` | Betreff (Ticket, Aufgabe) |
| `{{number}}` | Nummer (Ticket, Angebot, Auftrag) |
| `{{score}}` | Punktzahl bzw. Bewertung (Umfrage) |
| `{{status}}`, `{{priority}}`, `{{source}}`, `{{email}}` | Status, Priorität, Quelle, E-Mail des Datensatzes |
