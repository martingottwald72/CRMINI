---
titel: Zielgruppen (Segmente)
gruppe: Marketing
reihenfolge: 210
vorlagen: marketing/segments/index, marketing/segments/form
---
Eine Zielgruppe ist eine gespeicherte Filterregel über Kontakte oder Leads, z. B. „Kontakte in Kiel mit Einwilligung und Lebenszyklus Kunde“. Sie ist immer aktuell: Wer die Regeln erfüllt, gehört dazu. Zielgruppen speisen Kampagnen und NPS-Umfragen.

## Felder {#felder}

- `name` **Name** – z. B. „Kapitäne mit Einwilligung“.
- `entity` **Datensätze** – *Kontakte* oder *Leads*.
- `description` **Beschreibung** – wofür die Zielgruppe gedacht ist.
- `match_mode` **Verknüpfung** – *alle Regeln* (UND) oder *mindestens eine Regel* (ODER).
- `rules[field]` **Feld** einer Regel – bei Kontakten: Vorname, Nachname, E-Mail, Position, Ort (Kontakt), Quelle, Lebenszyklus, Punktzahl, Einwilligung, Firma, Branche, Ort (Firma), Kundenstatus, Mitarbeitende, Schlagwort sowie eigene Felder; bei Leads: Titel, Status, Quelle, Priorität, Punktzahl, Einwilligung, Firma, E-Mail, Schlagwort und eigene Felder.
- `rules[op]` **Bedingung** – *ist*, *ist nicht*, *enthält*, *ist leer*, *ist nicht leer*, *größer als*, *kleiner als*, *ist einer von* (Werte kommagetrennt).
- `rules[value]` **Wert** – Vergleichswert, z. B. `granted` für erteilte Einwilligung, `customer` für Kunde, `50` für Punktzahl.

**Speichern & Vorschau** zeigt sofort, wie viele und welche Datensätze passen.

## Kundenzufriedenheit (NPS) abfragen {#nps}

Bei Kontakt-Zielgruppen sendet **Umfrage senden** eine NPS-Frage („Wie wahrscheinlich ist es, dass Sie uns weiterempfehlen?“, 0–10). Sie geht nur an Kontakte mit Werbeeinwilligung, nie an gesperrte Adressen und höchstens alle 90 Tage je Person. Ergebnisse erscheinen in den Auswertungen und in der Kundensicht; der Auslöser „Umfrage beantwortet (NPS/CSAT)“ kann z. B. bei Werten unter 7 einen Rückruf planen.
