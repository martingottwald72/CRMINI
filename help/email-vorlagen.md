---
titel: E-Mail-Vorlagen
gruppe: Marketing
reihenfolge: 220
vorlagen: marketing/templates/index, marketing/templates/form
---
E-Mail-Vorlagen sind die Texte für Kampagnen und Workflows. Platzhalter werden beim Versand für jede Person ersetzt; ein Abmeldelink wird bei Werbe-Mails automatisch angehängt.

## Felder {#felder}

- `name` **Name (intern)** – nur für dich sichtbar, z. B. „Webinar-Einladung Q1“.
- `subject` **Betreff** – darf Platzhalter enthalten, z. B. „Einladung für {{first_name}}“.
- `body` **Text** – nur Text, keine Formatierung. Links (https://…) werden bei eingeschalteter Klickzählung über einen Zähllink geleitet.

## Platzhalter in E-Mail-Vorlagen {#platzhalter}

| Platzhalter | Wird ersetzt durch |
|---|---|
| `{{first_name}}` | Vorname der Person |
| `{{last_name}}` | Nachname der Person |
| `{{email}}` | E-Mail-Adresse der Person |
| `{{company}}` | Firma der Person |
| `{{tenant}}` | Name deines Mandanten (z. B. dein Beratungshaus) |

Unbekannte Platzhalter werden leer ersetzt. Eine Übersicht aller Platzhalter in CRMini steht im Kapitel [Platzhalter](/anleitung/platzhalter).

> Beispiel: „Guten Tag {{first_name}} {{last_name}}, wir laden Sie herzlich zu unserem Info-Webinar ein. Viele Grüße {{tenant}}“
