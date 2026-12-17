# CRMini

Mandantenfähiges CRM für Beratungshäuser – von der Kampagne über den Vertragsabschluss bis zur Kundenpflege und zum Service.
Server: reines PHP (≥ 8.2), MariaDB/SQLite, keine Laufzeit-Abhängigkeiten, läuft auf Shared Hosting ohne SSH (Ziel: ALL-INKL).
Clients: Web-Oberfläche und native App für Mac, iPhone und iPad (SwiftUI, offline-fähig, synchronisiert über die JSON-API).

| Bereich | Funktionen |
| --- | --- |
| Marketing | Kampagnen mit Ablauf-Designer, Zielgruppen, E-Mail-Vorlagen, Adressimport, Webformulare mit Double-Opt-In, Einwilligungen, Lead-Scoring, Kampagnen-ROI |
| Vertrieb | Leads, Pipeline, Prognose, Angebote mit Versionen, Aufträge, Projekte, Produkte, Verträge mit Verlängerung, Vertriebsziele |
| Service | Tickets mit SLA, E-Mail-Eingang mit Bereichszuordnung, Wissensdatenbank, Zufriedenheit (CSAT/NPS) |
| Steuerung | Workflows, Auswertungen + CSV, Benachrichtigungen, Rollen/Sichtbereiche, Mandanten |

Nachweis aller Fragestellungen: [`docs/fragenkatalog.md`](docs/fragenkatalog.md) · Synchronisation: [`docs/synchronisation.md`](docs/synchronisation.md) · App: [`apple/README.md`](apple/README.md)

## Lokal starten

Am einfachsten auf dem Mac (PHP ≥ 8.2, z. B. `brew install php`):

```bash
./bin/start-lokal.sh deine@adresse.de   # erster Start: Datenbank, Demodaten, eigenes Konto (Passwortabfrage); danach ohne Adresse
```

Das Skript startet Webserver (http://127.0.0.1:8080) und Hintergrundjobs; E-Mails landen als `.eml` in `storage/mail/`. Die Mac-/iPhone-App verbindet sich mit derselben Adresse.

Manuell:

```bash
php bin/console seed --admin-email=ich@example.de     # Schema + Startmandanten + Demo + 2 Einladungen (als .eml in storage/mail)
php -S 127.0.0.1:8080 -t public public/index.php
```

Einladungslinks stehen in `storage/mail/*.eml` (Base64-Text). Optional:

```bash
php bin/console operator:create betrieb@example.de    # Betreiberkonto (Passwort verdeckt oder über CRMINI_PASSWORD)
# ohne SSH (Shared Hosting): /_ops/operator im Browser, mit Betriebsschlüssel – nur für bestehende Konten (E-031)
php bin/console dev:member kollege@example.de tom-kyle-demo consultant
php bin/console test                                   # automatisierte Prüfungen (SQLite)
CRMINI_TEST_MYSQL="127.0.0.1;3306;user;pass" php bin/console test   # dieselben Prüfungen gegen MariaDB
php bin/console tick                                   # Cronjob: Workflows, Kampagnen, SLA, Verträge, Mailversand
```

## Dokumentation

Einstieg: [`CLAUDE.md`](CLAUDE.md) · Plan: [`docs/plan.md`](docs/plan.md) · Entscheidungen: [`docs/entscheidungen.md`](docs/entscheidungen.md) · Design: [`DESIGN.md`](DESIGN.md) · Deployment: [`docs/deployment.md`](docs/deployment.md)
