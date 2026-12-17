---
titel: Kontakte
gruppe: Vertrieb
reihenfolge: 110
vorlagen: crm/contacts/index, crm/contacts/form, crm/contacts/show
---
Kontakte sind Personen – bei Kunden, Interessenten oder Partnern. Zu jedem Kontakt siehst du Verlauf, Kundensicht (Einwilligung, Kampagnen, Tickets, Verträge), Dateien und Datenschutz-Aktionen.

## Kontaktliste {#liste}

- `q` **Kontakte durchsuchen** – sucht in Vor- und Nachname sowie E-Mail.
- **Kontakt anlegen** oben rechts; **CSV-Export** für Excel (mit Exportrecht).

## Felder {#felder}

- `first_name` **Vorname** – optional.
- `last_name` **Nachname** – Pflichtfeld. Bei Funktionsadressen (z. B. „Buchhaltung“) einfach dort eintragen.
- `company_id` **Unternehmen** – zu welcher Firma die Person gehört. Erst das Unternehmen anlegen, dann den Kontakt; auf der Unternehmensseite geht das mit *Kontakt hinzufügen*.
- `email` **E-Mail** – CRMini warnt, wenn es diese Adresse schon gibt (Dublette).
- `phone` **Telefon** – beliebiges Format.
- `position` **Position** – z. B. „Leitung Einkauf“.
- `contact_role` **Rolle im Kaufprozess** – *Entscheider*, *Beeinflusser*, *Anwender*, *Einkauf*, *Assistenz/Gatekeeper* oder *Fürsprecher*. Hilft zu sehen, ob alle Beteiligten einer Entscheidung bekannt sind.
- `city` **Ort** – für Zielgruppen und Auswertungen.
- `lifecycle_stage` **Lebenszyklus** – wo die Person im Kundenweg steht: *Abonnent*, *Interessent*, *Marketing-qualifiziert* (MQL), *Vertriebs-qualifiziert* (SQL), *In Verhandlung*, *Kunde*, *Empfehler*, *Abgewandert*. Ab der MQL-Schwelle setzt das Lead-Scoring automatisch auf *Marketing-qualifiziert*. Eine manuelle Änderung löst den Workflow-Auslöser „Lebenszyklus des Kontakts geändert“ aus.
- `source` **Quelle** – woher der Kontakt stammt, z. B. „Import Messe 2026“.
- `do_not_contact` **Nicht für Werbung kontaktieren (Sperrvermerk)** – die Person bekommt keine Werbe-Mails und ist von Kampagnen ausgeschlossen; auch *E-Mail schreiben* ist dann gesperrt. Für Personen, die keinen Kontakt wünschen.
- `allow_duplicate` **Trotzdem neu anlegen** – erscheint nur, wenn CRMini eine mögliche Dublette (gleiche E-Mail oder gleicher Name) gefunden hat. Ankreuzen, wenn es wirklich eine andere Person ist.

## Kontaktseite {#detail}

- **Kontaktdaten** und **Weitere Angaben** (eigene Felder).
- **Kundensicht** mit Schlagwörtern, Punktzahl, Einwilligung und Einwilligungsprotokoll, Kampagnen, E-Mails, Tickets, Verträgen und Bewertungen – siehe [Bedienung und gemeinsame Bausteine](/anleitung/gemeinsame-bausteine#kundensicht).
- **E-Mail schreiben**, **Verlauf & nächste Schritte**, **Dateien** und **Datenschutz**.
