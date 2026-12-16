# CRMini · Projektregeln

Mandantenfähiges CRM für Beratungshäuser. Betreiber: Martin Gottwald. Erster Mandant: sein Beratungshaus. Oberflächensprache Deutsch.

## Verbindliche Regeln

1. **Mandant ist Sicherheitsgrenze.** Jede mandanteneigene Tabelle hat `tenant_id NOT NULL`. Zugriff nur über `App\Tenancy\TenantContext` + `App\Authz\Authorizer`. Fehlt der Kontext → Exception (fail closed). Verknüpfungen nur über zusammengesetzte Fremdschlüssel `(tenant_id, x_id)`. Ein Isolationsfehler ist ein Release-Blocker.
2. **Deny by default.** Jede Route deklariert ihr Recht. Listen, Suche, Kennzahlen, Dateien, Exporte und Workflow-Aktionen nutzen denselben Sichtbereichsfilter (`Authorizer::scopeSql`). UI-Ausblendung ist Komfort, keine Sicherheit.
3. **Keine Abhängigkeiten ohne Entscheidung.** Reines PHP ≥ 8.2, PDO, keine Composer-Pakete zur Laufzeit (E-002). Neue Abhängigkeit nur per Eintrag in `docs/entscheidungen.md`.
4. **SQL nur parametrisiert** über `App\Core\Db`. Kein String-Concat mit Eingaben. Ausgabe nur über `e()` escapen.
5. **Jede POST-Route** prüft CSRF. Zustandsänderung nie per GET.
6. **Geld** als Integer-Cent + ISO-Währung. **Zeit** in UTC speichern (`Y-m-d H:i:s`), Anzeige in Mandanten-Zeitzone (Standard `Europe/Berlin`).
7. **Parallele Änderungen**: Fachtabellen haben `version`; Updates mit `WHERE version = ?`, sonst Konfliktmeldung.
8. **Keine Geheimnisse** im Repo, im Chat, in Logs oder im Release-Artefakt. Konfiguration in `config/app.local.php` (gitignored) bzw. außerhalb des Webroots.
9. **Demo-Daten** nur synthetisch, nur im Testmandanten, Adressen nur `example.com/.org/.net`. Kein Versand an CRM-Kontakte.
10. **Deployment nur mit ausdrücklicher Freigabe** eines konkreten Artefakts (Pfad + SHA-256 + Ziel). Entwicklungsrechte sind keine Release-Freigabe. Siehe `docs/deployment.md`.
11. Gemeinsame Regeln (Architektur, Rechte, Design) ändert nur die Koordination nach Eintrag in `docs/entscheidungen.md` – nicht ein Subagent eigenmächtig.

## Laufzeit & Befehle

| Zweck | Befehl |
| --- | --- |
| Migrationen lokal | `php bin/console migrate` |
| Startmandanten + Demo | `php bin/console seed` |
| Betreiberkonto lokal | `php bin/console operator:create <email>` |
| Entwicklungsserver | `php -S 127.0.0.1:8080 -t public public/index.php` |
| Tests | `php bin/console test` (MariaDB: `CRMINI_TEST_MYSQL="host;port;user;pass"`) |
| Cronjob | `php bin/console tick` (Zeit-Workflows, Kampagnen, SLA, Verträge, Mails) |
| Apple-Projekt erzeugen | `cd apple && python3 tools/make_xcodeproj.py` |
| Syntaxprüfung | `php bin/console lint` |
| Release-Paket | `php bin/console release:build <version>` |

Lokal: SQLite unter `storage/dev.sqlite`, Mails als `.eml` in `storage/mail/` (Mail-Fänger). Produktion: MariaDB, SMTP.

## Dokumentation (pflegen, nicht duplizieren)

- `docs/plan.md` – Etappen, Status, nächste Schritte
- `docs/entscheidungen.md` – Entscheidungslog (E-xxx)
- `docs/architektur.md`, `docs/datenmodell.md`
- `docs/berechtigungsmatrix.md`, `docs/bedrohungsmodell.md`, `docs/datenschutz.md`
- `docs/workflows.md`, `docs/hosting-all-inkl.md`, `docs/deployment.md`
- `docs/fragenkatalog.md` (Abdeckung Marketing/Vertrieb/Service), `docs/synchronisation.md` (API, Sync)
- `apple/README.md` – native App (SwiftUI)
- `DESIGN.md` – Designsystem
- `docs/berechtigungen-claude-code.md` – Rechte für Claude Code

## Rollen (Subagenten in `.claude/agents/`)

produkt-crm · ux-design · architektur-sicherheit · implementierung · qualitaet-release. Skills in `.claude/skills/`. Ablauf: Produkt → Architektur/Sicherheit → UX → Implementierung → Qualität. Qualität prüft unabhängig und darf nicht die eigene Implementierung abnehmen.

## Release & Freigabe (Kurzform)

`test` grün → `release:build` → Vorlage (Pfad, SHA-256, Ziel, Migrations-, Backup-, Rückweg-Plan) → **schriftliche Freigabe Martins** → Prüfsumme erneut prüfen → explizites FTPS (TLS ≥ 1.2, Zertifikat geprüft) → Umschaltung → Migration über Ops-Endpunkt → HTTPS-Smoke-Test → Protokoll.
