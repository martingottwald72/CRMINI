# Workflows – Konzept (Etappe 4)

**Modell:** Auslöser → Bedingungen (UND/ODER-Gruppen) → Aktionen (geordnet).

| Baustein | Positivliste |
| --- | --- |
| Auslöser | `record.created`, `record.updated(field)`, `stage.changed`, `lead.status_changed`, `date.reached(field, offset)` (nur mit Scheduler) |
| Bedingungen | Feld `=`, `≠`, `enthält`, `leer`, `>`/`<` (Zahl, Datum), Phase in Liste, Verantwortliche ist |
| Aktionen | Aufgabe erzeugen, internen Hinweis senden, Feld setzen (Positivliste je Ressource), zuweisen (nur Mitglieder) |

**Lebenszyklus:** Entwurf → Testlauf (Vorschau ohne Seiteneffekte gegen ausgewählten Datensatz) → Veröffentlichen (neue unveränderliche Version) → Pausieren. Reihenfolge per Priorität.

**Sicherheit:** Ausführung als „Workflow im Namen von <Veröffentlicher>“, Rechte bei jeder Aktion neu geprüft; keine Aktion auf Rollen/Rechte/Mitgliedschaften; Mandant in jeder Regel, jedem Lauf, jeder geplanten Aufgabe; gesperrter Mandant → Läufe pausiert.

**Robustheit:** Kettentiefe ≤ 3; Idempotenzschlüssel `(version_id, event_id, action_index)` UNIQUE; Fehler mit Ursache in `workflow_runs`, gezielte Wiederholung.

**Beispiele (Standard):** Neuer Lead → Aufgabe „Lead qualifizieren“ (+2 Tage). Chance gewonnen → Aufgabe „Projektübergabe vorbereiten“. 30 Tage vor Projektende → Wiedervorlage (pausiert ohne Scheduler).
