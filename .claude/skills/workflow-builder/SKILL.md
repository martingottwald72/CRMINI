---
name: workflow-builder
description: Regeln für den Workflow-Editor (Auslöser → Bedingungen → Aktionen). Verwenden beim Bauen der Workflow-Engine, neuer Bausteine oder Beispielregeln.
---

# Workflow-Builder

**Zweck:** Konfigurierbare, sichere Abläufe ohne Code. Details: `docs/workflows.md`.

**Aktivierung:** Neuer Auslöser, neue Bedingung, neue Aktion, Laufhistorie, Scheduler.

**Verbindliche Regeln**
- Nur Bausteine aus der Positivliste (`App\Workflow\Catalog`), JSON-Schema-validiert. Kein Code/SQL/Shell.
- Ausführungsidentität: Regel läuft mit den Rechten des Veröffentlichers, begrenzt auf den Mandanten; Aktionen prüfen Recht + Status erneut.
- Keine Aktion ändert Rollen, Rechte, Mitgliedschaften oder Sichtbereiche.
- Kettentiefe ≤ 3, max. 20 Aktionen pro Ereignis; Idempotenzschlüssel `(rule_version_id, event_id, action_index)`.
- Gesperrter Mandant → Ausführungen pausiert. Zeitregeln nur bei bestätigtem Scheduler aktiv.

**Eingaben:** Regelentwurf. **Ergebnisse:** Validierte Regel, Testlauf-Vorschau, Laufprotokoll.

**Abnahme**
- [ ] Wiederholung erzeugt keine doppelten Aufgaben
- [ ] Regel aus Mandant A wirkt nie in Mandant B
- [ ] Schleife wird abgebrochen und protokolliert
