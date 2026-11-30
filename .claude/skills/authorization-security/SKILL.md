---
name: authorization-security
description: Mandantenisolation, Rollen/Rechte, Sichtbereiche und Sicherheitsregeln. Verwenden bei jeder Route mit Datenzugriff, Schemaänderung, Import/Export, Datei-Download und Workflow-Aktion.
---

# Zugriffskontrolle und Sicherheit

**Zweck:** Kein Zugriff ohne Mitgliedschaft und Recht; keine Daten über Mandantengrenzen.

**Aktivierung:** Neue Route, neue Abfrage, neuer Export/Report, neue Tabelle.

**Verbindliche Regeln**
- Route: `$app->route(..., perm: 'lead.read')`; Kontext kommt aus URL `/t/{slug}`, wird gegen aktive Mitgliedschaft geprüft (`TenantContext::require()`).
- Lesen von Listen: `Authorizer::scopeSql($resource, 'read', alias)` in jede Abfrage. Einzelobjekt: `Authorizer::assertCan($resource, $action, $row)`.
- Fremd-IDs aus Formularen immer im aktiven Mandanten nachladen (`findInTenant`) – nie blind übernehmen.
- Plattformbetrieb ≠ Mandantenzugriff. `is_operator` öffnet keine CRM-Daten.
- Letzte Mandantenadministration darf nicht entfernt werden.
- Audit über `Audit::log()` ohne Inhaltsdaten und ohne Tokens.

**Eingaben:** Route, Ressource, Aktion. **Ergebnisse:** Code + Test „erlaubt“ und „verweigert (fremder Mandant/fehlendes Recht)“.

**Abnahme**
- [ ] Test für fremden Mandanten (404/403) vorhanden
- [ ] Liste, Suche, Zählung, Export nutzen denselben Scope
- [ ] CSRF auf POST, Escaping in Templates
- [ ] `docs/berechtigungsmatrix.md` aktuell
