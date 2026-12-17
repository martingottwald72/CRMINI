# Client-Server und Synchronisation (Web ↔ Apple-App)

## Architektur

```
             ┌─────────────────────────── Server (PHP, MariaDB) ───────────────────────────┐
 Browser ───►│ Web-Oberfläche (Sitzung, CSRF)  ─┐                                          │
             │                                  ├─► Fachlogik (Cases, Campaigns, Contracts, │
 Apple-App ─►│ JSON-API v1 (Geräte-Token)     ──┘    Workflows …) ─► Tabellen + Trigger ─► change_log
 (offline)   │   /api/v1/sync  GET = Pull, POST = Push                                     │
             └──────────────────────────────────────────────────────────────────────────────┘
```

- **Eine Quelle der Wahrheit:** der Server. Die Web-Oberfläche arbeitet direkt darauf; die App hält eine lokale Kopie (SwiftData) und arbeitet offline.
- **Gleiche Regeln überall:** Push-Änderungen der App laufen durch dieselben Rechte (`Authorizer`), Statusregeln und Ereignisse (Workflows) wie Web-Eingaben.

## Identität & Anmeldung

- `POST /api/v1/auth/token` mit E-Mail, Passwort, Mandant, Gerätename → Geräte-Token `crm_…` (180 Tage), gespeichert im **Schlüsselbund** (nur dieses Gerät).
- Serverseitig nur als SHA-256 gespeichert, an **eine Mitgliedschaft** gebunden; Rechte werden je Anfrage neu berechnet (Rechteentzug wirkt sofort).
- Web: „Apps & Geräte“ zeigt Geräte, einzeln abmeldbar. Gesperrtes Konto/Mitgliedschaft → 401 in der App → lokale Daten werden gelöscht.

## Kennungen

Jeder synchronisierte Datensatz hat eine **UUID** (zusätzlich zur internen ID). Die App erzeugt UUIDs offline; Verweise (z. B. `company_id`) gehen in der API immer als UUID hin und her und werden serverseitig im Mandanten und Sichtbereich aufgelöst.

## Pull (Server → App)

1. Jede Schreiboperation auf synchronisierten Tabellen erzeugt per **Datenbank-Trigger** einen Eintrag in `change_log(seq, tenant_id, resource, record_id)` – unabhängig davon, ob sie aus Web, API, Workflow, Import oder Cronjob stammt.
2. `GET /api/v1/sync?cursor=N` liefert die seit `N` geänderten Datensätze (je Datensatz nur der neueste Stand) und den neuen Cursor.
3. Jeder Datensatz wird **mit dem Sichtbereich der Person** geprüft. Gelöscht oder nicht (mehr) sichtbar → **Tombstone** (`deleted: true`, ohne Inhalt) → die App entfernt ihn lokal. So verschwinden Daten auch bei Team- oder Rollenwechsel.
4. Erstabgleich (`cursor=0`): Snapshot aller sichtbaren Datensätze in Seiten (`snap`-Marke), Cursor = Stand bei Beginn – parallele Änderungen kommen danach als Delta.
5. Ältere Protokolleinträge (> 90 Tage) werden aufgeräumt; ein zu alter Cursor erhält `mode: reset` → vollständiger Neuabgleich, lokale ausstehende Änderungen bleiben erhalten.

## Push (App → Server)

- `POST /api/v1/sync` mit bis zu 200 Mutationen `{mutation_id, resource, op: create|update|delete, id, base_version, data}`.
- **Idempotenz:** Ergebnisse werden je `mutation_id` gespeichert (30 Tage). Wiederholung nach Netzabbruch liefert dasselbe Ergebnis, nie eine Dublette.
- **Optimistische Sperre:** `base_version` ≠ Serverversion → `conflict` mit aktuellem Serverstand. Die App zeigt den Konflikt; die Person wählt „Meine Änderung behalten“ (erneut senden auf neuer Basis) oder „Serverstand übernehmen“.
- **Positivliste:** nur Felder aus `App\Sync\Registry` sind schreibbar; `tenant_id`, `owner_user_id`, Nummern, Punkte usw. werden ignoriert. Aufzählungen, Datumsformate, E-Mails und Verweise werden geprüft.
- **Fachlogik:** Statuswechsel (Lead, Ticket, Vertrag), Phasenwechsel (Wahrscheinlichkeit, gewonnen/verloren, Verlustgrund), Ticket-Antworten (Erstreaktion, Versand), Vertragskündigung laufen über dieselben Dienste wie im Web und lösen Workflows aus.
- Ergebnis `rejected` (z. B. fehlendes Recht) → App verwirft die lokale Änderung und zeigt den Grund.

## Ressourcen

| Ressource | Pull | Push |
| --- | --- | --- |
| company, contact, lead, opportunity, activity, campaign, case, contract, product, kb | ✓ | anlegen, ändern, löschen (Rechte!) |
| case_message | ✓ (über Ticket-Sichtbarkeit) | anlegen (Antwort/Notiz) |
| campaign_member | ✓ (über Kampagnen-Sichtbarkeit) | Status setzen |
| notification | ✓ (nur eigene) | gelesen markieren |
| quote, order, project | ✓ | nur Web (Versionierung, Nummernkreise, Übergabe) |

Online-Funktionen der App (benötigen Verbindung): Auswertungen, Kampagnenkennzahlen, Lead-Überführung, Kampagnenstart, Dateien.

**Verlauf** in der App = Aktivitäten mit Verweis auf den Datensatz (`company_id`, `contact_id`, `lead_id`, `opportunity_id`, `project_id`), inkl. Systemeinträgen (Statuswechsel); kommt über den normalen Abgleich und ist offline sichtbar.

**Dateien** (Anhänge, nur lesen; Hochladen bleibt im Web):
- `GET /api/v1/records/{resource}/{uuid}/files` → `{items: [{id, filename, mime, size_bytes, created_at, uploader}], can_upload}`; `resource` aus `Attachments::RESOURCES`, Sichtbarkeit über den Elterndatensatz (`Authorizer::find`, sonst 404).
- `GET /api/v1/files/{id}` → Dateiinhalt mit denselben Kopfzeilen wie im Web (`attachment`, `nosniff`, CSP `sandbox`, `no-store`); fremder Mandant oder unsichtbarer Elterndatensatz → 404.
- Die App lädt Inhalte nur auf Abruf in ihren temporären Ordner (Dateischutz „complete“), öffnet sie in Quick Look und löscht den Ordner beim Abmelden.

## Prüfungen

- `tests/ApiSyncTest.php`: Token, Mandantenwahl, Erstabgleich nur sichtbar, Delta aus Web-Änderung, Tombstone bei Zuständigkeitswechsel, keine fremden Mandanten, Offline-Anlage idempotent, Konflikt + Auflösung, Rechte/Positivliste, Fachlogik, REST mit If-Match, Lead-Verlauf im Abgleich, Dateiliste/Download nur im Sichtbereich.
- `apple/CRMiniKit/Tests`: Seitenweiser Erstabgleich, Delta/Tombstone, Wiederholung nach Netzfehler, Konflikt, 401.
