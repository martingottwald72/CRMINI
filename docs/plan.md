# Plan und Status

| Etappe | Inhalt | Status |
| --- | --- | --- |
| 1 Bestandsaufnahme | Umgebung, Rechte, Hosting-Recherche | ✅ 30.11.2026 |
| 2 Projektgerüst | CLAUDE.md, Agenten, Skills, Doku, Entscheidungen | ✅ 30.11.2026 |
| 3 Erste nutzbare Version | Mandanten, Anmeldung, Einladungen, Mandantenwechsel, Rechte, Unternehmen, Kontakte, Leads, Aufgaben, Pipeline, Startmandanten + Demo | ✅ 30.11.2026 lokal (SQLite), siehe `docs/pruefberichte/2026-11-30-etappe-3.md` |
| 4 Ausbau | Angebote, Aufträge, Projekte, Kundenpflege | ✅ 30.11.2026 (PR #1); offen: freie Felder, Mandanten-CSS, Dateien |
| V Vollausbau (`crm-vollausbau`) | Kampagnen inkl. Ablauf-Designer, Zielgruppen, Import, Webformulare (Double-Opt-In), Einwilligungen, Scoring; Produkte, Verträge, Verlängerungen, Ziele; Tickets, SLA, E-Mail-Eingang, Wissensdatenbank, CSAT/NPS; Workflow-Engine + Editor; Auswertungen + CSV; JSON-API + Synchronisation; native Apple-App (macOS/iOS/iPadOS) | ✅ 16.12.2026 – Tests grün auf SQLite **und MariaDB 10.11**; Nachweis: `docs/fragenkatalog.md` |
| A Agenten-API | Agenten-Schlüssel, Leads/Unternehmen/Kontakte, Notizen/Aufgaben, OpenAPI (E-030, `docs/synchronisation.md`) | ✅ 17.12.2026 lokal (SQLite) |
| S Servicedesk | Eingangspostfach per IMAP, Antworten mit Postfach als Absender, Wiedereröffnung, Rückfragen/Lösung, Kennzahlen, KI-Export (E-035) | ✅ 17.12.2026 lokal (SQLite) |
| M Mail-Editor | Formatierter Text und Dateianhänge beim Schreiben von Mails (Einzelmail, Ticketantwort, Angebotsversand), gemeinsame Komponente für den Newsletter (E-038) | ✅ 18.12.2026 lokal (SQLite) |
| D Dokumentvorlagen | Vorlagen-Editor für Angebote mit Logo, Farbe, Schrift, Texten, Fußspalten, Live-Vorschau; vorbereitet für Rechnungen (E-040) | ✅ 17.12.2026 lokal (SQLite) |
| D2 Dokumente ausbauen | Zahlungsbedingungen (Einstellungen, Unternehmensstamm, Angebot, Rechnung), formatierte Textblöcke, Farbe/Größe je Bereich, Angebotsdokument bearbeiten und beim Versand einfrieren, Logo-Angaben (E-041) | ✅ 18.12.2026 lokal (SQLite) |
| T Textbausteine | Gültigkeit, Bereich, Einsatzbereich, automatisch an Mails anhängen, eigene Verwaltungsseite (E-036) | ✅ 17.12.2026 lokal (SQLite) |
| R Rechnungen | Rechnung aus Auftrag, ZUGFeRD/XRechnung, Festschreiben (GoBD), Storno, Versand, Zahlungsstatus (E-039) | ✅ 18.12.2026 lokal (SQLite), E-Rechnungen mit Mustang/veraPDF geprüft |
| F Formulardesigner | Eigene Felder, Bereiche, Trennlinien, Seitenumbrüche, Umfragen und Tests mit Punkten, Ergebnisse je Frage und CSV-Export; Mail-Catcher mit Double-Opt-In und Themenwahl als Ablauf Kategorie → Anmeldung → Newsletter (E-042) | ✅ 19.12.2026 lokal (SQLite) |
| 5 Abnahme & Betrieb | ~~MariaDB-Testlauf~~ (✅ lokal + CI), Trigger-Recht im KAS prüfen, Cronjob `tick`, MFA, Ops-Endpunkte, `release:deploy`, Backups, App-Signierung (Apple-Entwicklerkonto), erstes freigegebenes Deployment | ⏳ |

## Nächste Schritte nach dem Vollausbau

1. Abnahme durch Martin (Web: Testmandant; App: Xcode öffnen, `apple/README.md`)
2. KAS prüfen: MariaDB-Version, `CREATE TRIGGER` erlaubt? Cronjob für `php bin/console tick` (alle 10 Min.) buchen
3. Apple-Entwicklerkonto: Team-ID und Bundle-ID festlegen, App-Store-Connect-Eintrag, Datenschutzangaben (siehe Privacy Manifest)
4. SMTP-Zugang je Mandant und E-Mail-Weiterleitung für den Eingang (info@/vertrieb@ → Webhook)
5. Danach Etappe 5 (MFA, Ops-Endpunkte, Deployment)
6. Newsletter (E-037) gebaut: Verteiler, Editor, Anhänge, Planung, Abmeldung. Geplanter Versand braucht den Cronjob aus Punkt 2. Offen: Bounce-Verarbeitung, Impressum im Mailfuß. Double-Opt-In-Anmeldung über Mail-Catcher seit E-042

## Ehemals nächste Schritte (Etappe 4) – erledigt im Vollausbau

1. ~~Angebote, Aufträge, Projekte, Kundenpflege~~ ✅ (Anforderung: `docs/anforderungen/angebote-auftraege-projekte.md`)
2. Workflow-Engine (ereignisbasiert) + Editor + Beispielregeln, Beispielworkflow im Testmandanten
3. Tags, freie Felder, gespeicherte Ansichten, Dublettenerkennung + Zusammenführung
4. CSV-Import/Export (Formelschutz, eigenes Recht), Auswertungen
5. Dateien (außerhalb Webroot), Mandanten-CSS mit Versionen

## Offene Entscheidungen (Martin)


1. Anzeigename des Beratungshauses, Admin-E-Mail, Absenderadresse/SMTP-Konto
2. Ziel-Subdomain und ob deren Docroot auf `crm/public` zeigen kann
3. PHP- und MariaDB-Version im KAS
4. Cronjob buchen (0,95 €/Monat) für Zeit-Workflows und Erinnerungen?
5. Datenschutzpunkte in `docs/datenschutz.md`
6. GitHub-Repo-Zugriff für diese Arbeitsumgebung

## Annahmen

- Erste Version läuft ohne externe Dienste; Mails lokal als Datei.
- Mandantenanlage nur durch Betreiber; Self-Service-Onboarding und öffentliche Produktseite sind getrennte spätere Ausbaustufe.
- Rechnungen mit E-Rechnung (ZUGFeRD/XRechnung) und Zahlungsstatus im CRM (E-039); Buchhaltung (Mahnwesen, DATEV-Export) außerhalb des Umfangs. Tarife sind als Feld vorbereitet, Limits werden später unabhängig von Rollen geprüft.

## Ausbauoptionen (Schnittstellen)

| Option | Voraussetzung |
| --- | --- |
| Kalender (CalDAV/ICS-Export) | ICS-Export read-only zuerst; CalDAV braucht Zugangsdaten je Nutzer |
| E-Mail-Eingang (IMAP-Abruf in Leads) | Cronjob, Postfach je Mandant, Parser, Spam-Schutz |
| Buchhaltung (z. B. sevDesk/lexoffice API) | Auftragsmodul, API-Schlüssel je Mandant, Webhooks |
| Zahlungsanbieter für Tarife | Firmierung, AGB, Webhook-Endpunkt, Tarifgrenzen |
