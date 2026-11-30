# Architektur

## Überblick

```
public/index.php ─► App\Core\App (Bootstrap, Fehler, Header)
                    ├─ Router  (Route → Handler, Recht, CSRF)
                    ├─ Session (Cookie Secure/HttpOnly/SameSite=Lax, Rotation, Epoch)
                    ├─ Auth    (Login, Ratenbegrenzung, Sperre)
                    ├─ TenantContext (Slug → Mandant → aktive Mitgliedschaft; fail closed)
                    ├─ Authorizer (Rechte + Sichtbereich own/team/shared/tenant)
                    └─ Module: Crm\*, Admin\*, Platform\*, Invitations
Db (PDO, nur Prepared Statements) ─► SQLite (dev) / MariaDB (prod)
Mailer: LogTransport (dev, .eml) | SmtpTransport (prod, STARTTLS + AUTH)
```

## Verzeichnisse

| Pfad | Inhalt |
| --- | --- |
| `public/` | einziger Webroot: `index.php`, `assets/` |
| `src/Core` | Kern (keine Fachlogik) |
| `src/Tenancy`, `src/Authz` | Mandantenkontext, Rechte – gemeinsame Sicherheitsregeln |
| `src/Crm` | Fachmodule (Unternehmen, Kontakte, Leads, Chancen, Aktivitäten) |
| `src/Admin` | Mandantenadministration (Nutzer, Einladungen, Rollen, Teams) |
| `src/Platform` | Betreiberbereich (Mandanten, Status) |
| `src/Seed` | Startmandanten, Demo-Daten (idempotent) |
| `templates/` | PHP-Templates, `partials/` = Komponenten |
| `migrations/` | versionierte Schemaänderungen |
| `config/` | `app.php` (Defaults), `app.local.php` (gitignored, Geheimnisse) |
| `storage/` | Datenbank (dev), Mails (dev), Logs, Dateien – nie im Webroot |
| `bin/console` | CLI |
| `tests/` | Testläufer + Tests |

## Anfrageablauf

1. Header setzen (CSP, X-Frame-Options über `frame-ancestors`, HSTS in Prod, `Referrer-Policy`, `X-Content-Type-Options`).
2. Session starten; Benutzer laden; `session_epoch` und Status prüfen → bei Abweichung abmelden.
3. Route auflösen. Bei `/t/{slug}`: Mandant laden, Status prüfen (gesperrt → nur Hinweisseite), Mitgliedschaft aktiv? sonst 404 (kein Hinweis auf Existenz).
4. Routenrecht prüfen (`perm`). POST: CSRF.
5. Handler nutzt `Authorizer` für Objekt- und Listenfilter.

## Zeit, Geld, Konflikte

UTC in der DB, Anzeige in Mandanten-Zeitzone. Geld in Cent. Optimistische Sperre über `version`.

## Hintergrundaufgaben

Kein Worker. Ereignis-Workflows laufen synchron nach Commit. Zeitgesteuertes über optionalen ALL-INKL-Cronjob (`/_ops/tick` mit Signatur) – bis dahin deaktiviert und in der Oberfläche als pausiert markiert.
