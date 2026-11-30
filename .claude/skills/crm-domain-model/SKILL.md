---
name: crm-domain-model
description: Fachmodell des CRM (Kundenweg Erstkontakt → Lead → Chance → Angebot → Auftrag → Projekt → Kundenpflege). Verwenden beim Entwurf oder Ändern von Tabellen, Statusübergängen und Konvertierungen.
---

# CRM-Fachmodell

**Zweck:** Einheitliche Begriffe, Felder und Übergänge.

**Aktivierung:** Neue Fachtabelle, neues Feld, Statusänderung, Konvertierung (Lead→Chance, Chance→Auftrag), Zusammenführung.

**Verbindliche Regeln**
- Begriffe: Unternehmen, Kontakt, Lead, Verkaufschance, Angebot (versioniert), Auftrag, Beratungsprojekt, Aktivität (Aufgabe, Anruf, Meeting, E-Mail, Notiz).
- Jede Fachtabelle: `id, tenant_id, owner_user_id, team_id, version, created_at, updated_at, deleted_at`.
- Konvertierungen in einer Transaktion; Idempotenz über eindeutigen Schlüssel (`leads.converted_opportunity_id`, `orders.opportunity_id` UNIQUE).
- Geld: `*_cents BIGINT` + `currency CHAR(3)`. Wahrscheinlichkeit 0–100 Integer.
- Statusübergänge nur über Service-Methoden, nie direkt per Formularfeld.
- Jede Statusänderung erzeugt einen Historieneintrag (`activities` Typ `system`).

**Eingaben:** Anforderung, `docs/datenmodell.md`.
**Ergebnisse:** Migration, Service, aktualisiertes `docs/datenmodell.md`.

**Abnahme**
- [ ] `tenant_id` + zusammengesetzte FKs vorhanden
- [ ] Übergänge dokumentiert und getestet
- [ ] Wiederholte Konvertierung erzeugt kein Duplikat
- [ ] `docs/datenmodell.md` aktualisiert
