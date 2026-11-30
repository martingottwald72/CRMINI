# Plan und Status

| Etappe | Inhalt | Status |
| --- | --- | --- |
| 1 Bestandsaufnahme | Umgebung, Rechte, Hosting-Recherche | ✅ 30.11.2026 |
| 2 Projektgerüst | CLAUDE.md, Agenten, Skills, Doku, Entscheidungen | ✅ 30.11.2026 |
| 3 Erste nutzbare Version | Mandanten, Anmeldung, Einladungen, Mandantenwechsel, Rechte, Unternehmen, Kontakte, Leads, Aufgaben, Pipeline, Startmandanten + Demo | ✅ 30.11.2026 lokal (SQLite), siehe `docs/pruefberichte/2026-11-30-etappe-3.md` |
| 4 Ausbau | Angebote, Aufträge, Projekte, Kundenpflege, Workflows, freie Felder, Mandanten-CSS, Import/Export, Auswertungen, Dateien | 🟡 Teil 1 (Angebote, Aufträge, Projekte, Kundenpflege) ✅ 30.11.2026 |
| 5 Abnahme & Betrieb | MariaDB-Testlauf, MFA, Ops-Endpunkte, `release:deploy`, Backups, erstes freigegebenes Deployment | ⏳ |

## Nächste Schritte (Etappe 4, Reihenfolge)

1. ~~Angebote, Aufträge, Projekte, Kundenpflege~~ ✅ (Anforderung: `docs/anforderungen/angebote-auftraege-projekte.md`)
2. Workflow-Engine (ereignisbasiert) + Editor + Beispielregeln, Beispielworkflow im Testmandanten
3. Tags, freie Felder, gespeicherte Ansichten, Dublettenerkennung + Zusammenführung
4. CSV-Import/Export (Formelschutz, eigenes Recht), Auswertungen
5. Dateien (außerhalb Webroot), Mandanten-CSS mit Versionen

## Offene Entscheidungen (Martin)

0. Nummernkreis `A-JJJJ-NNN`/`AU-JJJJ-NNN` ok? Soll Angebotsannahme die Chance automatisch gewinnen?

1. Anzeigename des Beratungshauses, Admin-E-Mail, Absenderadresse/SMTP-Konto
2. Ziel-Subdomain und ob deren Docroot auf `crm/public` zeigen kann
3. PHP- und MariaDB-Version im KAS
4. Cronjob buchen (0,95 €/Monat) für Zeit-Workflows und Erinnerungen?
5. Datenschutzpunkte in `docs/datenschutz.md`
6. GitHub-Repo-Zugriff für diese Arbeitsumgebung

## Annahmen

- Erste Version läuft ohne externe Dienste; Mails lokal als Datei.
- Mandantenanlage nur durch Betreiber; Self-Service-Onboarding und öffentliche Produktseite sind getrennte spätere Ausbaustufe.
- Buchhaltung/Zahlung außerhalb des Umfangs. Tarife sind als Feld vorbereitet, Limits werden später unabhängig von Rollen geprüft.

## Ausbauoptionen (Schnittstellen)

| Option | Voraussetzung |
| --- | --- |
| Kalender (CalDAV/ICS-Export) | ICS-Export read-only zuerst; CalDAV braucht Zugangsdaten je Nutzer |
| E-Mail-Eingang (IMAP-Abruf in Leads) | Cronjob, Postfach je Mandant, Parser, Spam-Schutz |
| Buchhaltung (z. B. sevDesk/lexoffice API) | Auftragsmodul, API-Schlüssel je Mandant, Webhooks |
| Zahlungsanbieter für Tarife | Firmierung, AGB, Webhook-Endpunkt, Tarifgrenzen |
