---
titel: Workflows (Automatisierung)
gruppe: Administration
reihenfolge: 500
zielgruppe: admin
vorlagen: automation/index, automation/form
---
Workflows erledigen Routine automatisch nach dem Muster **Wenn (Auslöser) → falls (Bedingungen) → dann (Aktionen)**. Beispiel: *Wenn* ein Ticket angelegt wird, *falls* die Priorität „dringend“ ist, *dann* die zuständige Person benachrichtigen. Nötig ist das Recht `workflow.admin`.

## Workflow anlegen – Felder {#felder}

- `name` **Name** – sagt, was passiert, z. B. „Neuer Lead → qualifizieren“.
- `trigger_event` **Wenn … (Auslöser)** – das Ereignis, siehe Liste unten. Nach einem Wechsel des Auslösers einmal speichern, dann passen die Bedingungsfelder.
- `match_mode` **Bedingungen** – *alle zutreffen* (UND) oder *mindestens eine* (ODER). Ohne Bedingungen läuft der Workflow bei jedem Auslöser.
- `conditions[field]` **Feld** der Bedingung – Felder des auslösenden Datensatzes (z. B. bei Leads Status, Priorität, Quelle, Punktzahl).
- `conditions[op]` **Vergleich** – *ist gleich, ist ungleich, enthält, ist leer, ist nicht leer, größer als, kleiner als, ist einer von (kommagetrennt)*.
- `conditions[value]` **Wert** – Vergleichswert, z. B. `urgent` oder `7`.
- `actions[type]` **Aktion** – was passieren soll, siehe Liste unten.
- `actions[text]` **Text / Betreff / Titel / Schlagwort** – je nach Aktion; Platzhalter aus dem Datensatz erlaubt, z. B. „Rückruf: {{title}}“.
- `actions[person]` **Person** – *Verantwortliche des Datensatzes*, *Zuständige (z. B. Ticket)* oder eine bestimmte Person.
- `actions[days]` **fällig nach (Tagen)** – bei *Aufgabe anlegen*.
- `actions[delay_days]` **Verzögerung (Tage)** – Aktion erst nach X Tagen ausführen (0 = sofort). Der Cronjob holt sie nach.
- `actions[priority]` **Priorität** – für Aufgaben und Tickets.
- `actions[field]` **Feld** – bei *Feld setzen*: welches Feld. Setzbar sind nur freigegebene Felder, z. B. Lead-Status, Lead-Priorität, Ticket-Priorität und -Status, Kundenstatus, Lebenszyklus, Teilnehmerstatus.
- `actions[value]` **Wert / Betrag / Stufe** – der neue Feldwert bei *Feld setzen*, der Betrag bei *Verkaufschance anlegen* oder die Stufe bei *Lebenszyklus des Kontakts setzen*.
- `actions[template_id]` **E-Mail-Vorlage** – bei *E-Mail aus Vorlage senden*.
- `actions[campaign_id]` **Kampagne** – bei *Zu Kampagne hinzufügen*.
- `is_active` **Aktiv** – nur aktive Workflows laufen.
- `priority` **Reihenfolge (kleiner = früher)** – wenn mehrere Workflows auf denselben Auslöser reagieren.
- `record_id` **ID des Datensatzes** – für den **Testlauf (ohne Ausführung)**: zeigt, ob die Bedingungen für diesen Datensatz zutreffen und was passieren würde, ohne etwas zu tun.

## Auslöser {#ausloeser}

| Bereich | Auslöser |
|---|---|
| Leads | Lead angelegt · Lead-Status geändert · Lead seit 3 Tagen unbearbeitet · Webformular bestätigt (neuer Lead) |
| Kontakte & Unternehmen | Kontakt angelegt · Newsletter-Anmeldung bestätigt (Mail-Catcher) · Lebenszyklus des Kontakts geändert (z. B. Marketing-qualifiziert) · Unternehmen angelegt · Kunde seit X Tagen ohne Kontakt (Kundenpflege) |
| Vertrieb | Verkaufschance angelegt · Phase der Chance geändert · Chance gewonnen · Chance verloren · Chance seit 14 Tagen ohne Aktivität · Angebot angenommen · Angebot abgelehnt · Auftrag angelegt · Projekt abgeschlossen |
| Verträge | Vertrag angelegt · Vertragsverlängerung steht an · Vertrag gekündigt |
| Service | Ticket angelegt · Ticket-Status geändert · Ticket-SLA überschritten · Umfrage beantwortet (NPS/CSAT) |
| Marketing | Kampagnenteilnehmer hat reagiert · Kampagnenteilnehmer hat geklickt |
| Aufgaben | Aufgabe überfällig |

Zeitgesteuerte Auslöser (unbearbeitet, ohne Kontakt, ohne Aktivität, Verlängerung, SLA, überfällig) prüft der Cronjob alle 10 Minuten.

## Aktionen {#aktionen}

| Aktion | Wirkung |
|---|---|
| Aufgabe anlegen | Aufgabe mit Betreff, Fälligkeit, Priorität für die gewählte Person |
| Interne Benachrichtigung | Hinweis an die gewählte Person (Glocke) |
| Feld setzen | setzt ein freigegebenes Feld, z. B. Lead-Status |
| Zuständigkeit setzen | macht eine Person verantwortlich bzw. zuständig |
| Schlagwort hinzufügen | markiert den Datensatz |
| E-Mail aus Vorlage senden (nur mit Einwilligung) | verschickt eine Vorlage, nur mit Werbeeinwilligung |
| Zu Kampagne hinzufügen | nimmt die Person in eine Kampagne auf |
| Ticket anlegen | eröffnet ein Ticket mit Betreff und Priorität |
| Verkaufschance anlegen | eröffnet eine Chance mit Titel und Betrag |
| Umfrage senden (NPS) | schickt eine Zufriedenheitsumfrage |
| Lebenszyklus des Kontakts setzen | z. B. auf Kunde oder Abgewandert |

> Sicherheit: Aktionen ändern nie Rechte oder Mitgliedschaften. Löst ein Workflow einen weiteren aus, ist bei drei Stufen Schluss – Endlosschleifen sind ausgeschlossen. Jeder Lauf steht unter *Letzte Läufe* bzw. *Läufe dieses Workflows*.

Platzhalter in Texten: jedes Feld des Datensatzes als `{{feldname}}`, z. B. `{{title}}`, `{{subject}}`, `{{number}}`, `{{score}}`; `{{name}}` ist der Personenname bzw. Titel. Siehe [Platzhalter](/anleitung/platzhalter#workflows).
