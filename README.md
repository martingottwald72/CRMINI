# CRMini

Mandantenfähiges CRM für Beratungshäuser – reines PHP (≥ 8.2), MariaDB/SQLite, keine Laufzeit-Abhängigkeiten. Läuft auf Shared Hosting ohne SSH (Ziel: ALL-INKL).

## Lokal starten

```bash
php bin/console seed --admin-email=ich@example.de     # Schema + Startmandanten + Demo + 2 Einladungen (als .eml in storage/mail)
php -S 127.0.0.1:8080 -t public public/index.php
```

Einladungslinks stehen in `storage/mail/*.eml` (Base64-Text). Optional:

```bash
php bin/console operator:create betrieb@example.de    # Betreiberkonto (Passwort verdeckt oder über CRMINI_PASSWORD)
php bin/console dev:member kollege@example.de tom-kyle-demo consultant
php bin/console test                                   # automatisierte Prüfungen
```

## Dokumentation

Einstieg: [`CLAUDE.md`](CLAUDE.md) · Plan: [`docs/plan.md`](docs/plan.md) · Entscheidungen: [`docs/entscheidungen.md`](docs/entscheidungen.md) · Design: [`DESIGN.md`](DESIGN.md) · Deployment: [`docs/deployment.md`](docs/deployment.md)
