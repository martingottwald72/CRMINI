# Berechtigungen für Claude Code

Stand: 30.11.2026 · geprüft gegen https://code.claude.com/docs/en/settings und /permissions (Claude Code 2.1.332)

## Befund der Bestandsaufnahme (Cloud-Sitzung)

| Bereich | Befund |
| --- | --- |
| Claude Code | 2.1.332, Linux-Cloud-Arbeitsbereich (Ubuntu 24.04), Arbeitsordner `/home/claude/crmini` |
| Verwaltete Einstellungen | Richtlinie aktiv: keine Connector-Datei-Up-/Downloads; sonst keine Einschränkungen sichtbar |
| Repository | `martingottwald72/CRMINI` existiert laut Projektnotiz, Anbindung an diese Sitzung wurde **abgelehnt** → Arbeit in lokalem Git-Repo, Übergabe als ZIP |
| PHP | 8.3.6 CLI mit `pdo_mysql`, `pdo_sqlite`, `sodium`, `openssl`, `intl`, `mbstring`, `zip`, `ftp` |
| Composer / npm | installiert, aber **kein Paketabruf** (Netzwerk für Bash gesperrt: Packagist 403, npm DNS-Fehler) |
| Datenbank lokal | kein MariaDB-Server, SQLite über PDO verfügbar |
| Prüfwerkzeuge | `php -l`, eingebauter PHP-Webserver, `sha256sum`, `zip`, `git` |
| Web-Doku | lesend über WebFetch/WebSearch möglich |
| FTPS-Client | `curl` mit OpenSSL (FTPS möglich), kein `lftp`; ausgehende Verbindungen zu ALL-INKL aus dieser Umgebung derzeit gesperrt |

## Liste der Rechte

### Bereits vorhanden

| Recht | Zweck | Geltungsbereich |
| --- | --- | --- |
| Lesen/Schreiben im Projektordner | Code, Doku | `/home/claude/crmini` |
| `php`, `git`, `zip`, `sha256sum` | Prüfen, Tests, Release-Paket | lokal |
| WebFetch/WebSearch | offizielle Doku lesen | lesend |

### Jetzt nötig

| Recht | Zweck | Engster Bereich | Wo freigeben |
| --- | --- | --- | --- |
| GitHub-Repo `martingottwald72/CRMINI` (push) | im vorhandenen Projektordner arbeiten, Verlauf sichern | nur dieses Repo, Branches ≠ `main` | claude.ai → Einstellungen → Connectors → GitHub (Repo-Freigabe), alternativ Ordner per „Add folder“ in der Desktop-App verbinden |
| Paketabruf Packagist/npm | optional: Framework/PHPUnit | `repo.packagist.org`, `registry.npmjs.org` | Netzwerkeinstellungen der Cloud-Umgebung (claude.ai → Code → Umgebung → Netzwerkzugriff „Paketregistries“) |

Ohne Paketabruf ist das CRM bewusst abhängigkeitsfrei gebaut (siehe `docs/entscheidungen.md`, E-002). Der Paketabruf ist daher kein Blocker.

### Erst später nötig (immer mit ausdrücklicher Freigabe je Release)

| Recht | Zweck | Engster Bereich |
| --- | --- | --- |
| Netzwerk zu `*.kasserver.com` Port 21 (explizites FTPS) | Deployment eines freigegebenen Artefakts | nur der CRM-FTP-Unterzugang, nur Zielverzeichnis |
| Netzwerk zu `<login>.kasserver.com` Port 587/465 | SMTP-Test bei Erstinstallation | nur der Absender-Account |
| HTTPS zur Ziel-URL | Smoke-Test nach Deployment | nur CRM-Subdomain |

## Projektlokale Einstellung (`.claude/settings.json`, im Repo)

```json
{
  "$schema": "https://json.schemastore.org/claude-code-settings.json",
  "permissions": {
    "allow": [
      "Bash(php -l *)",
      "Bash(php bin/console test *)",
      "Bash(php bin/console migrate *)",
      "Bash(php bin/console seed *)",
      "Bash(php bin/console release:build *)",
      "Bash(php -S 127.0.0.1:8080 -t public *)",
      "Bash(git status *)", "Bash(git diff *)", "Bash(git add *)", "Bash(git commit *)", "Bash(git log *)",
      "Bash(sha256sum *)", "Bash(unzip -l *)",
      "WebFetch(domain:code.claude.com)",
      "WebFetch(domain:all-inkl.com)",
      "WebFetch(domain:www.php.net)",
      "WebFetch(domain:cheatsheetseries.owasp.org)",
      "WebFetch(domain:developer.apple.com)",
      "WebFetch(domain:www.w3.org)"
    ],
    "ask": [
      "Bash(php bin/console release:deploy *)",
      "Bash(curl *)",
      "Bash(git push *)",
      "Bash(composer *)",
      "Bash(npm *)"
    ],
    "deny": [
      "Read(./config/*.local.php)",
      "Read(./.env)", "Read(./.env.*)",
      "Read(./storage/secrets/**)",
      "Edit(./storage/secrets/**)",
      "Bash(git push --force *)",
      "Bash(rm -rf *)"
    ]
  }
}
```

Regeln werden in der Reihenfolge deny → ask → allow geprüft. `allow`-Regeln aus der Projektdatei greifen erst, wenn der Ordner als vertrauenswürdig bestätigt ist. `bypassPermissions` und `auto` lassen sich nicht aus Projektdateien setzen – das ist gewollt. Persönliche Abweichungen gehören in `.claude/settings.local.json` (nicht eingecheckt). In Cloud-Sitzungen mit einem Repo liest Claude Code nur die eingecheckte `.claude/settings.json`.

**Grundsatz:** Entwicklungsrechte sind nie eine Release-Freigabe. `release:deploy` steht absichtlich unter `ask` und prüft zusätzlich selbst eine Freigabedatei mit Prüfsumme (siehe `docs/deployment.md`).
