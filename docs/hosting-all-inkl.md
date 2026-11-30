# Hosting · ALL-INKL PRIVAT

Recherche vom 30.11.2026, Quellen: https://all-inkl.com/webhosting/privat, https://all-inkl.com/index.php?open=faq&sek=wichtig

## Offizielle Angaben

| Merkmal | PRIVAT | Bedeutung fürs CRM |
| --- | --- | --- |
| Preis | 4,95 €/Monat, keine Mindestlaufzeit | – |
| Datenbanken | 5 × MySQL/MariaDB (Version nicht angegeben, „aktuelle Version“) | 1 DB Produktion, 1 DB Prüfumgebung |
| PHP | „viele Module“, Version im KAS je (Sub-)Domain wählbar | Mindestanforderung PHP 8.2 – **im KAS prüfen** |
| SSH | nein | Migration über Ops-Endpunkt (E-007) |
| Cronjobs | nur gegen Aufpreis (1 Job 0,95 €/Monat) | Zeit-Workflows pausiert bis gebucht |
| SSL | Let's Encrypt 0,95 €/Monat für alle Domains | **Pflicht** vor Produktivbetrieb |
| Subdomains | 150, keine Wildcard | Mandant im Pfad (E-004) |
| FTP | zusätzliche FTP-Nutzer möglich; explizites FTPS unterstützt | eigener Unterzugang nur für CRM-Verzeichnis |
| E-Mail | 500 Postfächer; SMTP `<login>.kasserver.com`, Port 587 (STARTTLS) / 465 (SMTPS), Authentifizierung | Einladungen per authentifiziertem SMTP |
| Backups | freiwilliger Dienst, kein Anspruch | eigene verschlüsselte Sicherung nötig |
| `.htaccess` | ja | Zugriffsschutz als zweite Linie |

## Im KAS zu prüfen (offen)

- [ ] PHP-Version der CRM-Subdomain (≥ 8.2) und Module `pdo_mysql`, `sodium`, `intl`, `mbstring`, `openssl`
- [ ] `memory_limit`, `max_execution_time`, `upload_max_filesize`, `post_max_size` (über `phpinfo` in Prüfumgebung, danach löschen)
- [ ] MariaDB-Version
- [ ] Ob das Dokumentenverzeichnis der Subdomain auf einen Unterordner zeigen kann (z. B. `crm/public`) → erlaubt `storage/` außerhalb des Webroots
- [ ] Let's Encrypt gebucht
- [ ] FTP-Unterzugang mit Verzeichnisbeschränkung

## Zielstruktur auf dem Webspace

```
/crm/                     ← FTP-Unterzugang endet hier
  current.txt             ← aktive Version, z. B. "0.1.0"
  public/  (Docroot)      ← index.php lädt ../releases/<current>/…
  releases/0.1.0/…
  config/app.local.php    ← Geheimnisse, einmalig manuell
  storage/{logs,files,ops,backups}
```

Kann der Docroot nicht auf `crm/public` zeigen, liefert `.htaccess` in allen Nicht-public-Verzeichnissen `Require all denied` – das ist nur zweite Wahl.

## Eignung für SaaS-Betrieb

PRIVAT eignet sich für Entwicklung, Prüfung und einen **begrenzten Pilotbetrieb** (eigener Mandant + 1–3 Pilotkunden). Für den Verkauf an mehrere Kunden fehlen: SLA/Verfügbarkeitszusage, Monitoring, zuverlässige Hintergrundjobs, Backups mit Anspruch, Auftragsverarbeitungsvertrag geprüft für SaaS-Weitergabe.

**Messbare Wechselkriterien** (eines reicht):
- > 5 zahlende Mandanten oder > 25 aktive Nutzer
- p95-Antwortzeit > 800 ms über 7 Tage
- Bedarf an Cron im Minutentakt, Mail-Queue oder Volltextsuche
- vertragliche Verfügbarkeitszusage gegenüber Kunden
- Fehlerquote > 1 % 5xx an einem Tag

**Migrationsweg:** gleiche Anwendung auf Managed Server/VPS (PHP-FPM + MariaDB), DB-Dump einspielen, `storage/files` kopieren, DNS umstellen. Mandantengrenzen bleiben erhalten, weil sie im Datenmodell liegen.
