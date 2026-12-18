---
titel: Aufträge und Beratungsprojekte
gruppe: Vertrieb
reihenfolge: 160
vorlagen: crm/orders/index, crm/orders/show, crm/projects/index, crm/projects/form, crm/projects/show
---
Aus einer gewonnenen Verkaufschance entstehen mit einem Klick ein **Auftrag** (was verkauft wurde, mit Wert aus dem angenommenen Angebot) und ein **Beratungsprojekt** (die Durchführung mit Meilensteinen). Nach dem Projekt folgt die Kundenpflege: Feedback, Wiedervorlage und Folgegeschäft. Aus dem Auftrag erstellen Sie auch die Rechnungen – siehe [Rechnungen und E-Rechnung](/anleitung/rechnungen).

## Aufträge {#auftraege}

- Ein Auftrag hat eine laufende Nummer, den Wert des angenommenen Angebots (oder der Chance) und den Status *Offen → In Durchführung → Abgeschlossen* oder *Storniert*. Die Knöpfe **Durchführung starten**, **Auftrag abschließen** und **Stornieren** setzen ihn.
- **Vertrag anlegen** übernimmt Kunde und Wert für eine wiederkehrende Leistung (z. B. Wartung, Retainer). Siehe [Verträge](/anleitung/vertraege).
- **Rechnung erstellen** legt einen Rechnungsentwurf an; der Abschnitt *Rechnungen* zeigt, wie viel vom Auftragswert schon berechnet ist.
- Workflow-Auslöser: „Auftrag angelegt“.

## Projekt anlegen und bearbeiten {#felder}

- `title` **Titel** – Name des Projekts; im Projektbereich auch **Titel des Meilensteins** bzw. der **Folgechance**.
- `start_date` **Start** – geplanter Projektbeginn.
- `end_date` **Ende** – geplantes Projektende. Projekte, die bald enden und keine Wiedervorlage haben, erscheinen auf der Startseite.
- `status` **Status** – *Geplant*, *Aktiv*, *Pausiert*, *Abgeschlossen*, *Abgebrochen*. *Abgeschlossen* löst den Workflow-Auslöser „Projekt abgeschlossen“ aus.
- `scope_text` **Leistungsumfang** – was im Projekt geliefert wird (aus dem Angebot übernommen, anpassbar).

## Meilensteine {#meilensteine}

- `due_date` **Fälligkeit** eines Meilensteins, z. B. „Workshop durchgeführt“ bis 15.03. Mit **Erreicht** abhaken; überfällige sind markiert.

## Abschluss & Kundenpflege {#abschluss}

- **Abschlussgespräch** und **Wiedervorlage** planen – z. B. in 90 Tagen „Bedarf prüfen“. Die Aufgabe erscheint in *Aufgaben* und auf der Startseite.
- `feedback_score` **Kundenfeedback** – Zufriedenheit von 1 (schlecht) bis 5 (sehr gut).
- `feedback_text` **Rückmeldung** – was der Kunde gesagt hat, Lob und Kritik.
- **Folgechance anlegen** – eröffnet eine neue Verkaufschance beim selben Kunden (Verlängerung, Anschlussprojekt). Wert und nächsten Schritt danach ergänzen.
