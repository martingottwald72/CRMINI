# Prüfbericht Vollausbau · 16.12.2026

Umfang: `git diff 1217f1c..HEAD -- src templates migrations public tests bin` (Marketing, Vertrieb/Verträge, Service, Workflows, Auswertungen, API/Sync, öffentliche Tokenseiten, Tick).
Geprüfter Stand: Branch `crm-vollausbau`, HEAD `c5eb462` (während der Prüfung von `508f3c2` auf `c5eb462` fortgeschrieben; alle Läufe auf `c5eb462` wiederholt).
Umgebung: PHP 8.3.6, SQLite, MariaDB 10.11.14 lokal. Rolle: Qualität und Release (unabhängig, behebt nichts).

## Ergebnis
**Nicht freigabefähig.** Kein Mandanten-Isolationsfehler gefunden, aber eine bewiesene Rechteausweitung über die API (Kampagnenversand ohne `marketing.send`), zwei bewiesene Verstöße gegen die Werbe-Widerspruchsregeln und eine Lücke in der Testabdeckung für verweigerte Zugriffe (nach Skill `quality-review` Blocker).

## Ausgeführt
| Befehl | Ergebnis |
| --- | --- |
| `php bin/console lint` | 164 Dateien, 0 Fehler |
| `php bin/console test` (SQLite) | 56 bestanden, 0 fehlgeschlagen, 575 Prüfungen |
| `CRMINI_TEST_MYSQL="127.0.0.1;3306;crm;crm-test-pw" php bin/console test` | 56 bestanden, 0 fehlgeschlagen, 575 Prüfungen (je Test eigene MariaDB-Datenbank) |
| `php /tmp/qa/attack.php` (SQLite und MariaDB) | 15 Verdachtsfälle P1–P15, 11 bewiesen (Ergebnisse auf beiden Datenbanken identisch) |
| `php /tmp/qa/iso.php` (SQLite und MariaDB) | Fremdmandant: GET/POST auf Segmente, Vorlagen, Formulare, Workflows, Wissensartikel, Produkte, Kampagnen (+Schritte/Status/Enroll), Verträge (+Kündigung), KB-Vote, Workflow-Vorschau → alle 404, keine Änderung; Inbound mit Alpha-Secret an Beta → 404 |

Die Skripte liegen nur unter `/tmp/qa` (nicht im Repo); sie nutzen `tests/lib.php` (Env, browser(), api()).

## Befunde

| # | Schwere | Ort | Befund | Nachweis | Vorschlag |
| --- | --- | --- | --- | --- | --- |
| 1 | **Blocker** | `src/Sync/Registry.php:88` (campaign.write enthält `status`), `src/Sync/SyncService.php` create/update | Kampagnenstatus per API frei schreibbar: Anlage direkt mit `status=active` oder PATCH `planned→active` (auch `completed→active`) umgeht `marketing.send`, die Statusmaschine und die Schrittprüfung aus `CampaignController::status`. | **Bewiesen** (P1): Berater (ohne `marketing.send`) legt per `POST /api/v1/campaigns` aktive Kampagne an, fügt im Web einen E-Mail-Schritt hinzu, trägt Kontakt mit Einwilligung ein → `tick` versendet 1 Werbe-Mail. PATCH planned→active: HTTP 200. | `status` aus `write` entfernen; Statuswechsel nur über eigene Fachaktion mit `marketing.send` + Übergangstabelle (wie Web). Test „API: Kampagne aktivieren ohne marketing.send → 403“. |
| 2 | **Blocker** (Skill-Regel) | `tests/MarketingServiceTest.php` | Fehlende Tests für verweigerte Zugriffe: Fremdmandant bei Segmenten/Vorlagen/Formularen/Workflows/KB/Produkten (Bearbeiten + POST), Kampagnen-Unteraktionen, Workflow-Vorschau, Tags, Inbound-Secret über Mandanten; Rechteprüfung API-Status (Nr. 1), Import (Nr. 5), API-Zuweisung (Nr. 6). Testaufbau `ms_setup` hat kein Konto mit zwei Mitgliedschaften. | Verhalten selbst korrekt (iso.php, siehe oben), aber nicht durch Repo-Tests abgesichert. | Isolationstest um diese Routen erweitern; Doppelmitgliedschaft in `ms_setup`. |
| 3 | Hoch | `src/Marketing/Messages.php:77` (`dispatch`) | Versand prüft Abmeldung/Einwilligung nur beim Einreihen, nicht beim Versand. Bereits eingereihte Werbe-Mails gehen nach Abmeldung trotzdem hinaus. | **Bewiesen** (P6): 2 Werbe-Mails eingereiht, Abmeldung über `/u/{token}` (POST 200, Einwilligung `revoked`, Sperrliste gesetzt) → `tick` versendet beide. | In `dispatch` bei Marketing-Mails (`member_id`/Kennzeichen) Sperrliste + Einwilligung erneut prüfen; Abmeldung setzt wartende Mails derselben Adresse auf `suppressed`. |
| 4 | Hoch | `src/Marketing/Consent.php:33`, `src/Marketing/Importer.php:149–163` | `Consent::set('granted')` löscht die Sperrliste. Import prüft „widerrufen“ nur am vorhandenen Datensatz derselben Art; ein Lead-Import mit gleicher Adresse (oder neuer Kontakt nach Löschung) hebt eine Abmeldung auf. | **Bewiesen** (P7): Kontakt abgemeldet (Sperrliste 1) → Lead-CSV `Abmelder;…;ja` mit Herkunft „Messe“ → Sperrliste 0, Lead-Einwilligung `granted`. | Import/Formular dürfen Sperrliste nie aufheben; Prüfung gegen `suppressions` vor `Consent::set`; Aufheben nur nach Double-Opt-In. |
| 5 | Hoch | `src/Marketing/Importer.php:107–145`, `src/Web/ImportController.php` | Import ergänzt bestehende Kontakte per E-Mail-Dublette ohne Prüfung des Sichtbereichs/`contact.update`: Felder, Einwilligung, Schlagwörter, Kampagnen-Eintrag. | **Bewiesen** (P8): Rolle mit `import.run`, `contact.read/update=own`; fremder Kontakt (anderes Team) direkt 404 → nach Import Vorname/Telefon überschrieben, Einwilligung `granted`, Tag gesetzt. | Dubletten nur im eigenen `scopeSql('contact','update')` ergänzen, sonst überspringen und melden. |
| 6 | Mittel | `src/Sync/Registry.php:103` (case.write `assignee_user_id`) | API/Sync erlaubt Zuständigkeitswechsel mit `case.update`, Web verlangt `case.assign`. | **Bewiesen** (P13): Rolle `case.read/update=tenant` ohne assign; Web-POST lässt Zuständigkeit unverändert, API-PATCH ändert sie (200). | In `SyncService::update` für `assignee_user_id` `can(res,'assign')` prüfen (auch `activity`). |
| 7 | Mittel | `src/Web/CaseController.php:86`, `templates/service/cases/show.php:44`; ähnlich `ContractController::show` (Firma, Auftrag, Chance) | Ticketdetail lädt Kontakt ohne Sichtbereich → Name, Telefon (E-Mail im Datensatz) eines nicht lesbaren Kontakts sichtbar. | **Bewiesen** (P4): Kontakt direkt 404, Ticketseite zeigt Name + Telefon. | Verknüpfte Datensätze über `authz()->find`/`scopeSql` laden, sonst nur „nicht sichtbar“. |
| 8 | Mittel | `src/Web/CampaignController.php:65` | Teilnehmerliste zeigt Kontakte/Leads unabhängig vom Leserecht. | **Bewiesen** (P3): Berater sieht in Teamkampagne den Namen eines Kontakts, den er direkt nicht öffnen darf (404). E-Mail nicht ausgegeben. | Kontakt-/Lead-Spalten nur bei `can(...,'read')` füllen, sonst neutral. |
| 9 | Mittel | `src/Reports/Reports.php:54` → `Campaigns::stats` | Kampagnenkennzahlen (Leads, Chancen, Pipeline, Gewonnen, ROI) ignorieren den Sichtbereich; widerspricht „Kennzahlen zeigen nie mehr, als die Person sehen darf“. Gilt auch für `/api/v1/campaigns/{uuid}/stats` und Kampagnenliste. | **Bewiesen** (P14): Marketingbericht des Beraters zeigt `won_cents=9 999 900` einer fremden Chance; sein Vertriebsbericht zeigt 0. | `stats()` mit `scopeSql` für lead/opportunity aufrufen oder Werte als „gesamt“ nur mit Tenant-Scope zeigen. |
| 10 | Mittel | `src/Service/Inbound.php:21` | Antwortzuordnung nur über Ticketnummer im Betreff (fortlaufend, ratbar); Absender wird nicht mit Anfragender/Kontakt abgeglichen. Fremde können Nachrichten in beliebige Tickets einschleusen und gelöste Tickets wieder öffnen. | **Bewiesen** (P5): `angreifer@example.net` → Nachricht in T-2026-001 (Anfragende `kunde@example.com`), Status `resolved→open`. | Zufälligen Antwort-Token im Betreff/Reply-To; abweichender Absender → neues Ticket oder Kennzeichnung. |
| 11 | Mittel | `src/Workflow/Engine.php:199` (`set_field`), `Catalog::SETTABLE` | „Feld setzen“ umgeht Statusübergänge (Lead-Transitions, Ticket-Zeitstempel). | **Bewiesen** (P12): Regel `lead.status_changed → status=new`; überführter Lead (`converted`) steht danach auf `new` mit gesetzter Chance. | Status über die Fachdienste (Transitions/`Cases::setStatus`) setzen, `converted`/geschlossene Datensätze ausnehmen. |
| 12 | Mittel | `src/Sync/Registry.php:36` (company.write `website`), `templates/crm/companies/show.php:25` | Web normalisiert `website` auf http(s), API nicht → `javascript:`-URL wird als `href` ausgegeben. CSP (`script-src 'self'`) blockiert die Ausführung im Browser; native App/Exporte nicht geschützt. | **Bewiesen** (P2): API 201, Seite enthält `href="javascript:alert(...)"`. | Gemeinsame Validierung (nur `https?://`) für Web und API; Ausgabe nur bei erlaubtem Schema verlinken. |
| 13 | Niedrig | `src/Sync/SyncService.php:191` | Idempotenz-Tabelle mandantenweit statt je Token/Person: Wiederholung einer fremden `mutation_id` liefert das gespeicherte Ergebnis inkl. Datensatz, den die Person nicht sehen darf. Ausnutzbar nur mit bekannter (zufälliger) UUID. | **Bewiesen** (P9): Berater erhält per Replay Firmendaten inkl. `notes`, Direktabruf 404. | Schlüssel `(tenant_id, token_id, mutation_id)` bzw. Replay nur für denselben Token; Ergebnis neu serialisieren. |
| 14 | Niedrig | `src/Marketing/Messages.php:56` | Klickverfolgung schreibt auch URLs aus Platzhaltern (z. B. `{{first_name}}` aus Webformular/Import) in Weiterleitungen um → `/r/` leitet auf vom Empfängerdatensatz stammende Ziele (Regex nimmt Satzzeichen mit). | **Bewiesen** (P11): Vorname `https://evil.example.net/phish` → `/r/…/0` → 302 dorthin. Nur Ziele aus der eigenen Nachricht; kein freier Redirect. | Links vor dem Einsetzen der Platzhalter ermitteln; Satzzeichen am Ende abschneiden. |
| 15 | Niedrig | `src/Sync/SyncService.php:205` | Ereignisse werden über Referenz gesammelt und auch nach Rollback (409 beim versionierten UPDATE) ausgelöst. | **Nur vermutet** (Code-Analyse; nur bei paralleler Änderung erreichbar, nicht reproduziert). | Ereignisse nur bei `status === 'applied'` auslösen. |
| 16 | Niedrig | `src/Web/PublicController.php` (`/f/confirm`, `/r/`), `src/Web/KbController.php:31` | Zustandsänderung per GET: DOI-Bestätigung (Mail-Scanner können vorab bestätigen), Klickzähler (setzt Teilnehmer auf „geklickt“, löst Workflow aus), KB-Aufrufzähler. Für `/r/` vertretbar; DOI besser mit Bestätigungsknopf (POST). | Code + P11 (Status `clicked` nach GET). | DOI: GET zeigt Knopf, POST bestätigt. |

Weitere Beobachtungen (ohne Einstufung): `Tick::timeTriggers` arbeitet je Lauf dieselben ältesten 500 Datensätze ab (bei >500 alten Leads werden spätere nie ausgelöst); Lock in `Tick::run` nicht atomar (DELETE/INSERT); Sync-Snapshot-Cursor nutzt globales `MAX(seq)` (verrät nur Gesamtvolumen).

## Ohne Befund geprüft
- Mandantenisolation: Sync-Pull/-Push, REST (Liste, Einzelabruf, PATCH, Verweise per UUID), Kampagnen-Enroll (Web/API/Segment), Tags, Benachrichtigungen, Workflow-Speichern mit fremder Kampagne/Vorlage, Workflow-Vorschau, öffentliche Token-Seiten (nur aktive Mandanten), Inbound (Secret je Mandant, `hash_equals`, Rate-Limit) – alles 404/422/ohne Wirkung (P10, iso.php).
- SQL: Spaltennamen nur aus Code (Segments::FIELDS, Catalog::SETTABLE, Registry); Werte parametrisiert; LIMIT-Werte als int.
- CSRF: zentral in `App::handle` für alle Web-POSTs inkl. öffentlicher Seiten; API nur per Bearer-Token.
- XSS: neue Templates und Partials (`fields`, `customer360`, Berichte `$kpi/$exp`) escapen über `e()`; Roh-HTML nur aus Code.
- Testmandant: Einreihen und Versand unterdrückt (Messages::queue + dispatch).
- Optimistische Sperren: Kampagne, Workflow, Ticket-Status/-Update, Sync-Update mit `WHERE version = ?`.
- Portabilität: gesamte Testsuite und Angriffsskripte auf SQLite und MariaDB 10.11 gleich.

## Offen / nicht geprüft
- UI-Zustände, Tastatur, 360 px (kein Browserlauf in dieser Prüfung).
- Native App (apple/) und CI-Konfiguration nicht Gegenstand.
- `release:build` nicht ausgeführt (kein Release-Kandidat).

## Nachprüfung nach Behebung (16.12.2026)

Die Implementierung hat alle Befunde behoben; die Angriffsskripte der Prüfung (`/tmp/qa/attack.php`, P1–P15) wurden erneut ausgeführt: **kein Befund mehr reproduzierbar**. Zusätzlich sichern Regressionstests in `tests/ReviewFindingsTest.php` jeden Befund ab, einschließlich der Matrix verweigerter Zugriffe aus fremdem Mandanten (GET und POST auf Zielgruppen, Vorlagen, Formulare, Workflows, Wissensartikel, Produkte, Kampagnen inkl. Unteraktionen, Verträge, Tickets, Tags, Workflow-Vorschau, Inbound-Geheimnis) und einem Konto mit Mitgliedschaften in zwei Mandanten mit unterschiedlichen Rollen.

| Befund | Behebung |
| --- | --- |
| 1 Kampagnenstatus per API | `status` nicht mehr schreibbar; Start nur über `/campaigns/{uuid}/activate` mit `marketing.send`, Statusprüfung und Ablauf |
| 2 Testabdeckung | `ReviewFindingsTest.php` (9 Tests) |
| 3 Versand nach Abmeldung | `outbound_messages.is_marketing`; Prüfung von Sperrliste und Einwilligung unmittelbar vor dem Versand; Abmeldung unterdrückt wartende Werbe-Mails |
| 4 Sperrliste aufgehoben | `Consent::set(…, liftSuppression)`; nur bestätigtes Double-Opt-In hebt eine Abmeldung auf, sonst Protokolleintrag „blocked“ |
| 5 Import ändert fremde Dubletten | Dubletten nur im Änderungs-Sichtbereich (`scopeSql('contact'|'lead','update')`), sonst übersprungen mit Hinweis |
| 6 Zuweisen per API | `case.assign` beim Ändern und bei Anlage mit fremder Zuständigkeit |
| 7 Bezüge auf Detailseiten | `Support::visible()` für Kontakt, Unternehmen, Vertrag, Produkt, Auftrag, Chance |
| 8 Teilnehmerliste | Personen außerhalb des Sichtbereichs maskiert, keine Aktionen |
| 9 Kampagnenkennzahlen | `Campaigns::stats(…, $oppScope)` in Web, Bericht und API |
| 10 Antwort per Ticketnummer | nur vom bekannten Absender (Anfragende oder Kontakt-E-Mail), sonst neues Anliegen |
| 11 Workflow-Status | „Feld setzen“ für Status prüft die Übergänge (Lead, Ticket); Teilnehmerstatus über `setStatus` |
| 12 Website per API | Normalisierung auf https, nur http(s); Anzeige verlinkt nur http(s) |
| 13 mutation_id | Wiederholung nur für dasselbe Gerät |
| 14 Klickzählung | nur URLs aus der Vorlage, nie aus Platzhaltern |
| 15 Ereignisse nach Rollback | gesammelte Ereignisse werden bei Fehlschlag verworfen |
| 16 DOI per GET | Bestätigung per Knopf (POST); GET zeigt nur die Seite. KB-Aufrufzähler per GET bleibt (unkritisch) |

Ergebnis: `php bin/console test` 65 bestanden (645 Prüfungen) auf SQLite **und** MariaDB 10.11.

## Zweite unabhängige Prüfung (Endstand)

Geprüfter Stand: Branch `crm-vollausbau`, HEAD `982ce79` (Behebungen in `74fe651`, danach nur CI/App-Build). Umgebung: PHP 8.3.6, SQLite, MariaDB 10.11 lokal. Rolle: Qualität und Release (unabhängig, behebt nichts). Neue Skripte nur unter `/tmp/qa2` (`attack2.php` Q1–Q6, `attack3.php` Q7–Q8), nicht im Repo.

### Ausgeführt
| Befehl | Ergebnis |
| --- | --- |
| `php bin/console lint` | 166 Dateien, 0 Fehler |
| `php bin/console test` (SQLite) | 65 bestanden, 0 fehlgeschlagen, 645 Prüfungen |
| `CRMINI_TEST_MYSQL="127.0.0.1;3306;crm;crm-test-pw" php bin/console test` | 65 bestanden, 0 fehlgeschlagen, 645 Prüfungen |
| `php /tmp/qa/attack.php` (SQLite und MariaDB) | P1–P15: 15 × „nicht reproduzierbar“, 0 bewiesen (P15 nur Code-Analyse) |
| `php /tmp/qa/iso.php` (SQLite und MariaDB) | alle Fremdmandanten-Zugriffe 404, Inbound fremdes Secret 404, Beta-Daten unverändert |
| `php /tmp/qa2/attack2.php` (SQLite und MariaDB) | Q1–Q4, Q6 bewiesen; Q5 Positivprüfung DOI bestanden |
| `php /tmp/qa2/attack3.php` (SQLite und MariaDB) | Q7, Q8 bewiesen |

Ergebnisse auf beiden Datenbanken identisch.

### Nachprüfung der 16 Behebungen (Code + Skripte)
Alle 16 Befunde sind im geprüften Umfang behoben; P1–P15 nicht mehr reproduzierbar. Im Einzelnen geprüft:
- `Consent::set` (neue Signatur mit `$liftSuppression`, Rückgabe bool): alle Aufrufer geprüft (ContactController, Forms, Importer, Messages::unsubscribe, DemoData). Aufheben der Sperrliste nur bei `Double-Opt-In bestätigt`. Rest: ContactController wertet die Rückgabe nicht aus (Q6).
- `is_marketing`: gesetzt in `Messages::queue` für alle Pfade; Werbe-Pfade (Kampagnenschritt, Workflow `send_email`) laufen über `queueTemplate(…, marketing=true)`; `dispatch` prüft Sperrliste, Einwilligung, `do_not_contact`, Löschung vor dem Versand; Abmeldung unterdrückt wartende Werbe-Mails. DOI-, Ticket- und Umfrage-Mails bleiben bewusst nicht-werblich.
- `Support::visible`: Scope-Prüfung + `scopeSql` mit Mandant; in Ticket- und Vertragsdetail für alle Bezüge genutzt.
- `Campaigns::stats(…, $oppScope)`: alle vier Aufrufer (Kampagnenliste, -detail, Marketingbericht, API-Stats) übergeben den Chancen-Sichtbereich. Leads/Teilnehmerzahlen bleiben kampagnenweit (Kampagne selbst ist sichtbar) – vertretbar.
- Inbound: Absender muss Anfragende oder Kontakt-E-Mail sein, sonst neues Ticket. Restrisiko gefälschter `From`-Header bleibt (nur mit bekannter Adresse + Nummer; vermutet, nicht weiter behandelt).
- DOI per POST: GET zeigt nur Knopf, POST ohne CSRF → 419 ohne Wirkung, POST mit CSRF bestätigt und hebt Sperrliste auf (Q5, bewiesen).
- Kampagnenstatus API: `status` nicht schreibbar; `/activate` verlangt `marketing.send`, Status planned/paused und Schritte.
- Workflow „Feld setzen“ Status: Lead/Ticket über Übergangstabellen, Teilnehmer über `setStatus`.

### Neue Befunde

| # | Schwere | Ort | Befund | Nachweis | Vorschlag |
| --- | --- | --- | --- | --- | --- |
| Q1 | Mittel | `src/Sync/SyncService.php:355` (nur Mandantsprüfung), `:424`; Registry `activity.write` | Gleiche Lücke wie Befund 6, aber für Aufgaben: API/Sync erlaubt `assignee_user_id` bei Anlage und Änderung ohne `activity.assign`. Web (`ActivityController:64`) ignoriert die Zuweisung ohne dieses Recht. Betrifft Standardrollen Marketing und Service. | **Bewiesen**: Marketing (`activity.assign`=0) → `POST /api/v1/activities` mit Chef als Zuständigem 201, Zuständig=Chef; Web-POST gleicher Fall → Zuständig=selbst; `PATCH` → Zuständigkeit auf Service-Nutzer geändert (200). | In `create`/`update` für `activity` wie bei `case` `assign` prüfen (fremde Zuständigkeit nur mit `can('activity','assign')`); Regressionstest. |
| Q2 | Mittel | `src/Reports/Reports.php:251–256` (Kundenbericht „gefährdete Kunden“) | Unterabfragen zählen Tickets, Verträge (`notice_given`) und NPS-Werte der sichtbaren Firmen ohne Sichtbereich von `case`/`contract`/`contact`. Verstößt gegen Regel 2 („Kennzahlen nie mehr, als die Person sehen darf“). | **Bewiesen**: Marketing hat `case.read`=0, Bericht `customers` (API) liefert `at_risk` mit `urgent_cases=1` für ein dringendes Ticket des Chefs. | Unterabfragen mit `scopeSql('case'|'contract','read')` bzw. NPS nur über sichtbare Kontakte; Test mit Rolle ohne `case.read`. |
| Q3 | Mittel | `src/Sync/SyncService.php:113–131` (`changesFor`), Registry `parent` für `case_message`/`campaign_member` | Sync-Delta bei Rechteverlust: Der Elterndatensatz (Ticket) geht als Tombstone hinaus, die Kinddatensätze (Nachrichten) ändern sich nicht und werden nie zurückgezogen. Die App (`apple/CRMini/Data/Repository.swift:160–165`) löscht Kinder bei Eltern-Tombstone nicht → Nachrichtentexte bleiben offline auf dem Gerät. Widerspricht `docs/synchronisation.md` (nicht mehr sichtbare Datensätze → Tombstone). Gilt analog für Kampagnenteilnehmer. | **Bewiesen** (Server): Berater synchronisiert Ticket + Notiz; Ticket an anderes Team/Person → Delta: Ticket-Tombstone 1, Nachrichten-Tombstones 0; Server verweigert die Nachricht direkt (404). Verbleib auf dem Gerät: Code-Analyse der App (nicht ausgeführt). | Bei Tombstone eines Elternteils Tombstones der Kinder mitsenden (oder Client löscht Kinder per `parent`), Test „Sichtverlust Ticket → Nachrichten-Tombstones“. |
| Q4 | Niedrig | `src/Web/CampaignController.php:229–240`, `src/Sync/SyncService.php:504`, Registry `campaign_member` | Befund 8 nur in der Oberfläche behoben: maskierte Teilnehmer lassen sich per Web-POST weiter ändern; API setzt beliebige Teilnehmerstatus (z. B. `converted`, `planned` nach `excluded`), Web nur fünf erlaubte. API-Liste liefert maskierte Teilnehmer (nur UUIDs). | **Bewiesen**: Teilnehmer im Web „nicht in Ihrem Sichtbereich“, Web-POST 303 → `attended`; `PATCH /api/v1/campaign-members/{uuid}` `converted` → 200, Status `converted` (verfälscht Konversionskennzahl). | Gleiche Positivliste wie Web in API; Statusänderung nur bei sichtbarer Person. |
| Q5 | – | `src/Web/PublicController.php`, `templates/public/confirm.php` | DOI per POST (Positivprüfung) | Bestanden (siehe oben). | – |
| Q6 | Niedrig | `src/Crm/ContactController.php:119–121` | Manuelle Einwilligung für abgemeldete Adresse wird korrekt blockiert (Protokoll „blocked“), die Seite meldet aber „Einwilligung erfasst.“ | **Bewiesen**: Einwilligung bleibt `revoked`, Flash „Einwilligung erfasst.“ | Rückgabewert auswerten, Hinweis „Abmeldung liegt vor – nur per Double-Opt-In aufhebbar“. |
| Q7 | Mittel | `src/Sales/Contracts.php:64–80` (`cancel`) | Ordentliche Kündigung nach Ablauf der Kündigungsfrist beendet den Vertrag trotzdem zum laufenden Laufzeitende (Frist wird nicht geprüft, `auto_renew` wird 0). Fachlich müsste die Kündigung erst zum nächsten Laufzeitende wirken (oder abgelehnt/als Sonderkündigung gekennzeichnet werden). Gilt für Web und API (`status=notice_given`). | **Bewiesen**: Vertrag Ende +30 Tage, Frist 90 Tage (bis 17.10.2026 abgelaufen) → Kündigung 303, `notice_given`, Ende unverändert; `daily` am Tag nach Ende → `cancelled`. | Bei abgelaufener Frist Ende auf nächstes Laufzeitende verschieben (mit Hinweis) oder nur mit ausdrücklicher Option „außerordentlich“; Test. |
| Q8 | Mittel | `src/Marketing/Messages.php:81–95` (`dispatch`), `src/Web/CampaignController.php:128ff.` (Status) | Pausieren/Abschließen/Abbrechen einer Kampagne stoppt bereits eingereihte Werbe-Mails nicht. `dispatch` verarbeitet 100 je Lauf, `processDue` reiht bis 500 ein → Rest geht nach dem Pausieren hinaus. | **Bewiesen**: 150 Teilnehmer, 1. tick: 100 versendet, 50 wartend; Pausieren 303 → `paused`; 2. tick: weitere 50 versendet. | Beim Statuswechsel weg von `active` wartende Mails der Kampagne zurückstellen bzw. in `dispatch` Kampagnenstatus prüfen; Test. |

Weitere Beobachtungen (ohne Einstufung, nicht bewiesen): Kampagnenschritt „Lead-Status setzen“ (`Campaigns.php:177`) umgeht die Lead-Übergangstabelle (nur `converted` ausgenommen); `formConfirmShow` prüft Mandantenstatus und 14-Tage-Ablauf nicht (POST lehnt Ablauf ab); DOI-Mails gehen auch an Adressen auf der Sperrliste (nutzerausgelöst, nicht werblich); Vertriebsbericht zeigt Ziele anderer Personen, sobald eine ihrer Chancen sichtbar ist; offene Punkte aus der ersten Prüfung (Tick-Lock nicht atomar, `timeTriggers` LIMIT 500, globaler Snapshot-Cursor) unverändert.

### Ohne neuen Befund geprüft
- REST `list/get/write` für alle 16 Ressourcen: Liste/Einzelabruf über `visibleWhere` (Eltern-Sichtbereich für Kinder), Schreiben nur Registry-Positivliste, Verweise nur sichtbare UUIDs, Lead-/Ticket-/Phasen-/Vertragsstatus über Fachlogik, `case_message` nur mit `case.update`, Fachaktionen (`reply`, `enroll`, `activate`, `stats`, `convert`) mit Lese- und Aktionsrecht.
- Kampagnenablauf `processDue` nur für `active` (pausiert/abgeschlossen: keine neuen Schritte), Teilnehmer in Endstatus übersprungen.
- Verträge: Auto-Verlängerung nur `active` + `auto_renew`, Ablauf/Kündigung idempotent; Vertragsbericht über `scopeSql('contract')`.
- Templates: Roh-Ausgaben (`sub`/`actions` der Seitenköpfe, Partials, Layout) setzen Nutzerdaten durchgehend über `e()` zusammen; keine ungeprüfte Ausgabe gefunden.

### Freigabeempfehlung
**Aus Qualitätssicht noch nicht freigabefähig.** Kein Blocker, kein Mandanten-Isolationsfehler, alle 16 ursprünglichen Befunde behoben. Es bleiben aber drei bewiesene Rechte- und Sichtbereichslücken (Q1–Q3, gleiche Klasse wie die behobenen Befunde 6, 9 und die Sync-Zusage) sowie zwei fachliche Fehler mit Außenwirkung (Q7 Vertragsende, Q8 Versand nach Pausieren). Empfehlung: Q1–Q3, Q7, Q8 mit Regressionstests beheben, danach erneute kurze Nachprüfung; Q4 und Q6 können folgen. UI-Zustände/Tastatur/360 px, native App und `release:build` wurden auch in dieser Prüfung nicht geprüft.

## Behebung der zweiten Prüfung (16.12.2026)

| # | Behebung | Regressionstest |
| --- | --- | --- |
| Q1 | `SyncService::create/update`: Zuständigkeit für Aufgaben nur mit `activity.assign` (sonst 403) | `ReviewFindings2Test` Q1 |
| Q2 | Kundenbericht „gefährdete Kunden“: Tickets, Verträge und NPS nur im Sichtbereich (`scopeSql`) | Q2 |
| Q3 | Delta: Löschvermerk des Elterndatensatzes erzeugt Löschvermerke für abhängige Datensätze (Ticketnachrichten, Kampagnenteilnehmer) | Q3 |
| Q4 | `Campaigns::MANUAL_STATUS` gilt für Web und API; Teilnehmer außerhalb des Sichtbereichs → 404 (auch bei „In Chance umwandeln“) | Q4 |
| Q6 | Kontakt-Einwilligung: Rückgabewert von `Consent::set` ausgewertet, klare Fehlermeldung bei Abmeldung | Q6 |
| Q7 | `Contracts::effectiveEnd`: verspätete ordentliche Kündigung endet zum nächsten Laufzeitende; Meldung nennt das Ende | Q7 |
| Q8 | `Messages::dispatch`: Werbe-Mails pausierter Kampagnen bleiben in der Warteschlange, bei abgeschlossener/abgebrochener Kampagne verworfen | Q8 |

Vermutete Punkte: Vertriebsbericht hängt Ziele nur an Personen, deren Chancen ohnehin sichtbar sind – kein Leck. Bestätigungsmail an gesperrte Adresse ist gewollt (Person fordert selbst per Formular an). Offen und als niedrig eingestuft: gefälschte `From`-Adresse bei Inbound (Ticketnummer + Absender nötig), Kampagnenschritt „Lead-Status setzen“ ohne Übergangstabelle, Frist/Mandantenstatus auf der Bestätigungsseite (nur Anzeige; Bestätigen prüft beides).

Nachweis: Skripte der Prüfung (`attack2.php`, `attack3.php`) – Q1–Q4, Q6–Q8 nicht mehr reproduzierbar. `php bin/console test`: 72 bestanden, 674 Prüfungen auf SQLite und MariaDB 10.11.

## Nachprüfung nach Behebung der zweiten Prüfung (16.12.2026)

Geprüfter Stand: Branch `crm-vollausbau`, HEAD `fdf9c27` (Behebungen in `f229da4`). Umgebung: PHP 8.3, SQLite, MariaDB 10.11.14 lokal. Rolle: Qualität und Release (unabhängig, hat die Behebung nicht geschrieben, behebt nichts). Neue Angriffe nur unter `/tmp/qa3/attack4.php` (R1–R9), nicht im Repo.

### Ausgeführt
| Befehl | Ergebnis |
| --- | --- |
| `php bin/console lint` | 167 Dateien, 0 Fehler |
| `php bin/console test` (SQLite) | 72 bestanden, 0 fehlgeschlagen, 674 Prüfungen |
| `CRMINI_TEST_MYSQL="127.0.0.1;3306;crm;crm-test-pw" php bin/console test` | 72 bestanden, 0 fehlgeschlagen, 674 Prüfungen |
| `php /tmp/qa/attack.php` (SQLite und MariaDB) | P1–P15 nicht reproduzierbar (P15 nur Code-Analyse) |
| `php /tmp/qa2/attack2.php` (SQLite und MariaDB) | Q1, Q2, Q3, Q4, Q6 nicht reproduzierbar; Q5 Positivprüfung bestanden |
| `php /tmp/qa2/attack3.php` (SQLite und MariaDB) | Q7 (Ende 2028-01-15 statt 2027-01-15), Q8 (nach Pausieren 0 weitere Mails) nicht reproduzierbar |
| `php /tmp/qa3/attack4.php` (SQLite und MariaDB) | R1, R3, R5, R6, R8 nicht reproduzierbar; R2, R4, R9 bewiesen; R7 Grenzfall (siehe unten) |

Ergebnisse auf beiden Datenbanken identisch.

### Nachprüfung der Behebungen Q1–Q8 (Code + gezielte Umgehungsversuche)
- Q1: Sync-Push (`POST /api/v1/sync`) statt REST – Anlage mit fremder Zuständigkeit und Umhängen der eigenen Aufgabe werden abgelehnt (R1); Variante `"5.0"` ebenfalls abgelehnt. Web hat keinen Änderungsweg für Zuständigkeit von Aufgaben. Workflow „Aufgabe anlegen“ weist nur per Admin-Konfiguration zu (gewollt). Behoben.
- Q2: Unterabfragen mit `scopeSql` für Ticket, Vertrag, Kontakt; Parameterreihenfolge geprüft. Behoben.
- Q3: Ticket- und Kampagnen-Sichtverlust erzeugt Löschvermerke für Nachrichten bzw. Teilnehmer (R3). Behoben – aber mit Folgefehler R2 (siehe unten).
- Q4: API und Push lehnen Systemstatus (`converted`, `unsubscribed`, `sent`, `clicked`, `planned`) mit 422 ab; Teilnehmer mit unsichtbarem Lead → 404 (PATCH, Push, Web-Umwandlung) (R6). `memberVisible` lädt über `Authorizer::can` aus der Datenbank (keine Teilzeilen-Schwäche). Rest: API-Liste liefert weiter Teilnehmer unsichtbarer Personen mit UUID-Verweis (bekannt, kein Personenbezug).
- Q6: Rückgabewert ausgewertet, Fehlermeldung statt „Einwilligung erfasst.“. Behoben.
- Q7: Web und API (`status=notice_given`, R8) nutzen `effectiveEnd`; Frist am Stichtag selbst bleibt fristgerecht, ein Tag zu spät → nächstes Laufzeitende; ohne `auto_renew` unverändert; Frist länger als Laufzeit wird korrekt über mehrere Laufzeiten fortgeschrieben (R7). Behoben.
- Q8: Pausiert → bleibt wartend, danach abgebrochen → 50 verworfen, 0 versendet (R5). Filter in der WHERE-Klausel, daher kein Aushungern anderer Mails durch pausierte. Behoben – Umgehung über Löschen siehe R4.

### Neue Befunde
| # | Schwere | Ort | Befund | Nachweis | Vorschlag |
| --- | --- | --- | --- | --- | --- |
| R4 | Mittel | `src/Marketing/Messages.php:85–95` (`dispatch`), `src/Sync/Registry.php:91` (`campaign` mit `delete`) | Umgehung von Q8: Eine aktive Kampagne, die per API gelöscht wird (`deleted_at` gesetzt, Status bleibt `active`), versendet bereits eingereihte Werbe-Mails weiter. `processDue` beachtet `deleted_at`, `dispatch` nicht. Gelöschte pausierte Kampagne: Mails bleiben dauerhaft wartend. | **Bewiesen** (SQLite + MariaDB): 150 Teilnehmer, 1. tick 100 versendet / 50 wartend; `DELETE /api/v1/campaigns/{uuid}` 200; 2. tick → 150 versendet. | In `dispatch` `c.deleted_at IS NOT NULL` wie `completed/cancelled` behandeln (verwerfen); Regressionstest. |
| R2 | Mittel (Datenkonsistenz App, kein Leck) | `src/Sync/SyncService.php:112–143` (`changesFor`) | Folgefehler der Q3-Behebung: Wird ein Ticket nach Sichtverlust wieder sichtbar, liefert das Delta nur das Ticket, nicht die per Löschvermerk entfernten Nachrichten. Vor der Behebung blieben sie (unberechtigt) auf dem Gerät, jetzt fehlen sie (berechtigt) bis zu einem vollständigen Neuabgleich. Die App liest Nachrichten nur aus dem lokalen Speicher (`apple/CRMini/Views/RecordDetailView.swift:260`). | **Bewiesen** (Server): Erstabgleich Nachricht ja → Abgabe: Löschvermerk ja → Rückgabe: Delta Ticket ja, Nachricht nein; REST liefert die Nachricht (200). App-Wirkung: Code-Analyse, nicht ausgeführt. | Wird ein Elterndatensatz im Delta (wieder) sichtbar ausgeliefert, seine sichtbaren Kinder mitsenden (gilt für `case_message` und `campaign_member`); Test „Sichtverlust und Rückgabe“. |
| R9 | Mittel (vorbestehend, gleiche Ursache wie R2) | `src/Sync/SyncService.php:112–143` | Ein Ticket, das neu sichtbar wird (z. B. Übernahme von Kollegin), kommt im Delta ohne seinen bisherigen Verlauf; gleiches gilt für Teilnehmer einer neu sichtbaren Kampagne. Mitarbeitende antworten in der App ohne Gesprächsverlauf. | **Bewiesen** (Server): fremdes Ticket mit Notiz, Übernahme → Delta Ticket ja, Nachricht nein; REST 200. | Gemeinsam mit R2 beheben. |
| R7 | Niedrig / Hinweis | `src/Sales/Contracts.php:75–76`, gleiche Rechnung in `:129` (`daily`) | (a) Schleifenobergrenze 600: bei Enddatum Jahrzehnte in der Vergangenheit (nur bei unplausiblen Daten) liefert `effectiveEnd` ein Ende vor heute → Vertrag endet beim nächsten `tick`. (b) `+N months` vom 29.–31.: 31.01.2027 + 1 Monat = 03.03.2027 (Februar übersprungen); vorbestehend und konsistent mit der Auto-Verlängerung in `daily`. | Bewiesen per Funktionsaufruf (R7), fachliche Wirkung gering. | Optional: Monatsende-sichere Datumsrechnung zentral für `daily` und `effectiveEnd`; Enddatum-Plausibilitätsprüfung. |

Weitere Beobachtungen (nicht eingestuft): Vertrag per API mit `end_date = null` änderbar (R8), Kündigung bleibt dann dauerhaft `notice_given` (vorbestehend, `daily` überspringt Verträge ohne Ende). Kampagnenschritt bzw. Workflow „Status setzen“ für Teilnehmer (`Workflow/Engine.php:211`) setzt weiterhin beliebige Status – nur per Admin-Konfiguration. Sync-Delta bei Rechteverlust ohne Datensatzänderung (Team-/Rollenwechsel) erzeugt weiterhin keine Löschvermerke (vorbestehend, globaler Cursor). Im Arbeitsverzeichnis liegt eine nicht versionierte Datei `apple/APPLE-PRUEFUNG-UNABHAENGIG.md` (nicht von dieser Prüfung).

### Freigabeempfehlung
**Freigabefähig: nein (noch nicht).** Kein Mandanten-Isolationsfehler, kein Blocker im Sinne der Regel 1; Q1–Q4, Q6–Q8 sind behoben und nicht mehr reproduzierbar, Tests grün auf SQLite und MariaDB. Es bleibt jedoch R4 als direkte Umgehung von Q8 (Werbe-Mails nach Löschen der Kampagne) – gleiche Klasse und Schwere wie Q8, das als Voraussetzung für die Freigabe galt; Behebung ist klein (eine Bedingung in `dispatch` + Test). R2/R9 betreffen nur die native App (Sync-Delta) und sind kein Sicherheitsleck: beheben oder von Martin ausdrücklich als bekannte Einschränkung für dieses Release akzeptieren (Umgehung: vollständiger Neuabgleich). Die vorliegende Freigabevorlage (`fdf9c27`) ist nach einer Behebung mit neuem Artefakt und neuer SHA-256 zu ersetzen. Danach kurze Nachprüfung von R4 (und ggf. R2/R9). Nicht geprüft: `release:build`/Artefakt, UI-Zustände/Tastatur/360 px, native App zur Laufzeit.

## Behebung der Nachprüfung (16.12.2026)

| # | Behebung | Regressionstest |
| --- | --- | --- |
| R4 | `Messages::dispatch`: Werbe-Mails gelöschter Kampagnen werden verworfen (wie abgeschlossen/abgebrochen) | `ReviewFindings2Test` R4 |
| R2/R9 | Delta: sichtbar ausgelieferter Elterndatensatz bringt seine sichtbaren Kinder mit (Ticketverlauf, Kampagnenteilnehmer) | R2/R9 |
| R7 | `Contracts::addMonths` ohne Überlauf am Monatsende (Kündigung und automatische Verlängerung); Obergrenze der Schleife erhöht | R7 |

Prüfskript `attack4.php`: R1–R9 nicht reproduzierbar. Offen, niedrig: Vertrag per API ohne Enddatum gekündigt bleibt `notice_given` (bestand vorher, fachlich ein unbefristeter Vertrag ohne Ende); Workflow „Status setzen“ für Teilnehmer nur per Admin-Konfiguration.

## Abschließende Nachprüfung (Commit 22071d5)

Geprüfter Stand: Branch `crm-vollausbau`, HEAD `22071d5`, Arbeitsverzeichnis sauber. Umgebung: PHP 8.3.6, SQLite, MariaDB 10.11.14 lokal. Rolle: Qualität und Release (unabhängig, hat die Behebung nicht geschrieben, behebt nichts). Neue Angriffe nur unter `/tmp/qa4/attack5.php` (S1–S9), nicht im Repo.

### Ausgeführt
| Befehl | Ergebnis |
| --- | --- |
| `php bin/console lint` | 168 Dateien, 0 Fehler |
| `php bin/console test` (SQLite) | 76 bestanden, 0 fehlgeschlagen, 684 Prüfungen |
| `CRMINI_TEST_MYSQL="127.0.0.1;3306;crm;crm-test-pw" php bin/console test` | 76 bestanden, 0 fehlgeschlagen, 684 Prüfungen |
| `php /tmp/qa/attack.php` (SQLite und MariaDB) | P1–P15 nicht reproduzierbar (P15 nur Code-Analyse) |
| `php /tmp/qa2/attack2.php` (SQLite und MariaDB) | Q1–Q4, Q6 nicht reproduzierbar; Q5 Positivprüfung bestanden |
| `php /tmp/qa2/attack3.php` (SQLite und MariaDB) | Q7, Q8 nicht reproduzierbar |
| `php /tmp/qa3/attack4.php` und `… attack4.php R9` (SQLite und MariaDB) | R1–R9 nicht reproduzierbar (R2/R9: Nachricht kommt im Delta mit; R4: nach Löschen 0 weitere Mails; R7: 31.01. + 1 Monat = 28.02.) |
| `php /tmp/qa4/attack5.php` (SQLite und MariaDB) | S1, S2, S3, S7 nicht reproduzierbar; S4 bewiesen; S5, S6, S8, S9 Messwerte (siehe unten) |

Ergebnisse auf beiden Datenbanken identisch.

### Gezielte Prüfungen
- **Mitsenden der Kinder – Datenleck (S1, S2, Code):** Kinder werden über `visibleWhere($child)` gefiltert (`src/Sync/SyncService.php:122–131`), also mit derselben Bedingung wie im Erstabgleich (`c.tenant_id = ?` und Elterndatensatz per `scopeSql` inkl. `deleted_at IS NULL`). S1: Delta nach Änderung an eigenem, fremdem und Beta-Ticket enthält nur die eigene Nachricht; Text des fremden Tickets und des Beta-Tickets sowie Beta-UUIDs nicht enthalten; fremde Nachricht nur als Löschvermerk. S2 (Berater, Kampagne sichtbar, Lead unsichtbar, Lead direkt 404): Delta nach Kampagnenänderung liefert dieselben 3 Teilnehmer wie Erstabgleich und REST-Liste, Lead nur als UUID-Verweis, kein Leadtitel; Weboberfläche zeigt den Lead ebenfalls nicht. Das Mitsenden erweitert den Sichtbereich nicht gegenüber Erstabgleich/REST; der UUID-Verweis auf unsichtbare Personen ist der bekannte Rest aus Q4 (kein Personenbezug). Kein Leck.
- **Mandantentrennung der Kinder:** Filter `c.tenant_id = ?` plus Elternprüfung `p.tenant_id = ?` (aus `scopeSql`); Kind-Löschvermerke ebenfalls `tenant_id = ?` (`:143–151`). S1 ohne Beta-Daten. IDs sind tabellenweit eindeutig, eine ID-Kollision über Mandanten ist nicht herstellbar (Code-Analyse). Kein Isolationsfehler.
- **Gelöschtes Ticket (S3):** Delta liefert 0 Nachrichten-Upserts und 1 Löschvermerk (Elterndatensatz fällt wegen `deleted_at IS NULL` in den Löschvermerk-Zweig).
- **`/datenschutz` (S6):** Weiterleitung nur aus Betreiberkonfiguration und nur bei `https://`-Präfix (`src/Web/PublicController.php:28`); Anfrageparameter (`url`, `next`, `redirect`) ohne Wirkung; `javascript:`, `//host`, `http://`, führendes Leerzeichen, `HTTPS://` → keine Weiterleitung, Seite 200. `controller`/`contact` mit `<script>` werden escaped, CSP gesetzt; `contact = javascript:…` landet als `mailto:javascript:…` (harmlos). POST → 405. Fehlende Schlüssel → 200. Keine offene Weiterleitung, kein XSS aus Anfragen. Hinweis: CRLF in `privacy.url` würde ungefiltert an `Location` übergeben – nur über Betreiberkonfiguration erreichbar, nicht eingestuft.
- **R4 bei pausiert + gelöscht (S7):** 1. tick 100 versendet / 50 wartend → Pausieren (paused) → `DELETE /api/v1/campaigns/{uuid}` 200 → 2. tick: 0 weitere versendet, 50 verworfen, 0 wartend; Transaktionsmail daneben versendet; Fortsetzen der gelöschten Kampagne im Web 404; 3. tick 0 weitere. Behoben (`src/Marketing/Messages.php:88`, `:93`).
- **`addMonths` (S8):** 31.01.+1 → 28.02.; 31.01.2028+1 → 29.02.2028; 29.02.2028+12 → 28.02.2029; 31.12.+2 → 29.02.; +0 unverändert; +1200 korrekt; Datum mit Uhrzeit korrekt. Randfälle siehe T2/T3.

### Neue Befunde
| # | Schwere | Ort | Befund | Nachweis | Vorschlag |
| --- | --- | --- | --- | --- | --- |
| T1 | Niedrig (Vollständigkeit App, kein Leck) | `src/Sync/SyncService.php:128` (`LIMIT 5000`), `:122–131` | Rest von R2/R9 bei großen Kampagnen: Das Mitsenden ist auf 5000 Kinder je Delta-Gruppe begrenzt, ohne Fortsetzung. Eine neu sichtbare Kampagne mit 5200 Teilnehmern kommt mit 5000 Teilnehmern, `has_more=false` – 200 fehlen bis zum vollständigen Neuabgleich. Die Grenze gilt gemeinsam für alle Eltern der Gruppe. Zudem wird der Seitenparameter `limit` überschritten (limit=1 → 5001 Änderungen, 1,9 MB). | **Bewiesen** (S4, SQLite + MariaDB). | Kinder über den Cursor paginieren (z. B. Kind-IDs als eigene Delta-Einträge einreihen) oder bei Erreichen der Grenze `mode=reset` für diesen Client; Test mit > Grenze. |
| T2 | Niedrig / Hinweis | `src/Sales/Contracts.php:59–63`, Verwendung in `:84` und `daily` | Monatsende-Drift bei Kettenverlängerung: Da jeweils vom zuletzt gespeicherten (gekürzten) Ende weitergerechnet wird, verliert ein Vertrag mit Ende 31.01. und Monatslaufzeit den Monatsletzten dauerhaft (28.02. → 28.03. → 28.04. statt 31.03./30.04.); gleiches in `effectiveEnd` (31.01.2027, heute 15.04.2027 → 28.04.2027). Deutlich besser als vorher (Überlauf in den Folgemonat), fachlich aber nicht „Monatsende bleibt Monatsende“. | Bewiesen per Funktionsaufruf (S8). | Vom ursprünglichen Ankertag (z. B. `start_date`) aus rechnen oder Monatsletzten erhalten; fachlich mit Martin klären. |
| T3 | Niedrig (vorbestehend) | `src/Sync/SyncService.php` (Update `contract`, keine Bereichsprüfung), `src/Sales/Contracts.php:62` | `renewal_term_months` per API-PATCH ungeprüft (0, −3, 500 werden gespeichert; Anlage und Web begrenzen auf 1–120). Laufzeit 0: Vertrag bleibt nach Ende `active`, Ende unverändert, `version` steigt bei jedem `tick` (Sync-Last, „verlängert“ täglich gezählt). Negative Werte: `addMonths` rechnet `"+-3 months"` als +3 (2027-03-31 −1 → 2027-04-30). | Bewiesen (S9, S8; SQLite + MariaDB). | Beim Update wie bei der Anlage auf 1–120 begrenzen bzw. 422; `addMonths` mit `sprintf('%+d months')`. |
| T4 | Hinweis (vorbestehend seit Q3-Behebung) | `src/Sync/SyncService.php:143–151` | Ändert sich ein Ticket, das die Person nie sehen durfte, erhält sie Löschvermerke mit den UUIDs aller seiner Nachrichten (kein Inhalt). Zusätzlich sendet jede neue Nachricht (`src/Service/Cases.php:89` aktualisiert das Ticket) den gesamten Verlauf erneut; jede Kampagnenänderung alle Teilnehmer (S5: je Änderung 1001 Einträge bei 1000 Teilnehmern). | S1, S5 gemessen. | Optional: Löschvermerke nur für zuvor ausgelieferte Datensätze; Last beobachten. |

Weiter offen aus früheren Prüfungen (unverändert, niedrig): `end_date = null` per API bei gekündigtem Vertrag; Workflow „Status setzen“ für Teilnehmer (nur Admin-Konfiguration); kein Löschvermerk bei Rechteverlust ohne Datensatzänderung; `effectiveEnd` mit unplausiblem Enddatum (Jahr 0001) liefert weiterhin ein Ende in der Vergangenheit (0201-01-28).

### Freigabeempfehlung
**Freigabefähig für Merge nach `main`: ja.** Kein Mandanten-Isolationsfehler, kein neues Datenleck durch das Mitsenden der Kinder (Sichtbereich identisch mit Erstabgleich und REST), R4 auch für „pausiert + gelöscht“ behoben, R2/R9 für übliche Größen behoben, `/datenschutz` ohne offene Weiterleitung und ohne XSS; Lint und Tests grün auf SQLite und MariaDB; alle früheren Prüfskripte ohne Reproduktion. T1–T4 sind niedrig und blockieren den Merge nicht; T1 und T3 als Folgeaufgabe empfohlen. Für ein Deployment gilt weiterhin: Die Freigabevorlage aus `fdf9c27` ist veraltet – neues Artefakt per `release:build` aus dem gemergten Stand, neue SHA-256, neue Vorlage, schriftliche Freigabe Martins. Nicht geprüft: `release:build`/Artefakt für diesen Stand, UI-Zustände/Tastatur/360 px, native App zur Laufzeit (Apple-Änderungen in `22071d5` nicht Gegenstand dieser Prüfung).

### Nachtrag zur abschließenden Nachprüfung
- **T3 behoben:** Die API prüft `renewal_term_months` (1–120), `notice_period_days` (0–730) und `probability` (0–100) wie das Web. Regressionstest T3.
- **Folgeaufgaben (niedrig, nicht blockierend):**
  - **T1:** Mitgesendete Kinddatensätze in Seiten aufteilen statt bei 5000 abzuschneiden.
  - **T2:** Fachlich mit Martin klären, ob Monatsverträge zum Monatsletzten verlängert werden sollen.
  - **T4:** Lässt sich erst nach T1 umsetzen. Dann den Verlauf nur bei Sichtwechsel mitsenden.

## Prüfung Lückenschluss (crm-luecken)

**Prüfgegenstand:** Branch `crm-luecken`, Commit `9c38b5a` (PR #5), Vergleich `git diff main..crm-luecken` (104 Dateien, +3191/−123). Die Prüfung erfolgte unabhängig von der Implementierung. Die Prüfskripte liegen in `/tmp/qa5/` und nicht im Repository. Am Code wurde nichts geändert, es gibt keinen Commit.
**Hinweis zum Arbeitsstand:** Ab 20:18:58 UTC ist der Arbeitsbaum während der Prüfung von anderer Seite verändert worden. Die Änderungen sind nicht committet und betreffen 11 Dateien, u. a. eine neue öffentliche Route `POST /q/{token}/accept` sowie Änderungen an `QuoteController`, `SyncService` und `ActivityController`. Diese Änderungen sind **nicht** Gegenstand dieser Prüfung. Lint, beide Testläufe, die Migration und die Skripte a1–a4 liefen vorher auf dem sauberen Stand `9c38b5a`. Danach liefen nur noch die Wiederholung von a1 und a5/a6 (MariaDB). Deren Ergebnisse sind identisch, und die betroffenen Funktionen wurden nicht verändert.

### Ausgeführte Befehle und Ergebnisse
| Befehl | Ergebnis |
| --- | --- |
| `php bin/console lint` | 194 Dateien, 0 Fehler |
| `php bin/console test` (SQLite) | 90 bestanden, 0 fehlgeschlagen, 836 Prüfungen (2:01 min) |
| `CRMINI_TEST_MYSQL="127.0.0.1;3306;crm;crm-test-pw" php bin/console test`, 3 vollständige Läufe | jeweils 90 bestanden, 0 fehlgeschlagen, 836 Prüfungen |
| `php tests/run.php "Auftrag: nur aus gewonnener"` auf MariaDB: 40-mal nacheinander, dazu 48-mal in 6 parallelen Schleifen | 88 von 88 bestanden |
| `php /tmp/qa5/a1_rechte_isolation.php` (SQLite + MariaDB) | 75 Prüfungen, auffällig: C12, H1 |
| `php /tmp/qa5/a2_dsgvo.php` (SQLite + MariaDB) | Volltextsuche über **alle** Tabellen nach Anonymisierung: Klartext in 12 Tabellen/Spalten (siehe L1) |
| `php /tmp/qa5/a3_fachlich.php` (SQLite + MariaDB) | 56 Prüfungen, auffällig: U-rtl, Q-tokmsg, R1, R5, MC2, MC3, MCo1, MCo2, W2, W3, AE1 |
| `CRMINI_TEST_MYSQL=… php /tmp/qa5/a4_race.php 5` (MariaDB, `pcntl_fork`, 24 gleichzeitige Anmeldungen, Kapazität 5) | bis zu **24 von 5** Plätzen vergeben (5 Runden: 16/22/16/24/20) |
| `php /tmp/qa5/a5_form_consent.php` (SQLite + MariaDB) | FC1 bewiesen (siehe L2) |
| `php /tmp/qa5/a6_redirect.php` (SQLite) | keine offene Weiterleitung, Hinweis zu CRLF (siehe unten) |
| Migration auf Bestandsdaten: `git archive main` → `/tmp/qa5/main-src`, dort `migrate` + `StartTenants` (Start- und Demodaten) + `tick`; danach `migrate` mit `crm-luecken` (`/tmp/qa5/mig_phase.php`, SQLite und MariaDB) | 0004 läuft durch (0,03 s bzw. 0,07 s), keine Zeilen verloren, 4 neue Tabellen. `privacy.admin` für die Admin-Rolle beider Mandanten gesetzt, `product.read`/`kb.read` für Beratung/Teamleitung auf `tenant`. Ein zweiter Lauf ist idempotent. 44 Seiten auf Bestandsdaten ohne Fehler, u. a. Detailseiten, Angebotsdokument, Baukasten, Export, Audit und `/hilfe`. `tick` danach fehlerfrei. |

Nicht ausgeführt: `release:build` (nicht beauftragt, Prüfung vor dem Merge), UI-Prüfung im Browser, native App.

### Ohne Befund (bewiesen durch Angriff)
- **Mandantentrennung:** Für Dateien (Download, Löschen, Upload an Beta-Datensatz), Zusammenführen, Datenschutz-Auskunft und -Anonymisierung, Export, eigene Felder (Feld-IDs aus Beta oder aus anderer Ressource werden ignoriert), Pipeline/Phasen (alle 5 Aktionen mit Beta-IDs → 404), Baukasten, Änderungsprotokoll (auch mit `?user=<Alpha-ID>`) und Ticket-Zusammenführung (gleiche Ticketnummer in Beta) wurde kein Übergriff gefunden.
- **Sichtbereich:** Dateien an Datensätzen fremder Teams liefern 404. Teamleitung kann Kontakte fremder Teams weder zusammenführen noch in der Dublettenliste sehen. Der Export berücksichtigt den Scope von `export`. Der Baukasten summiert nur über das eigene Team. Ein Zielticket eines fremden Teams wird nicht gefunden.
- **Rechte:** Getestet mit reader, consultant, marketing, service und teamlead. Datenschutz, Pipeline, eigene Felder und Audit liefern für alle 403. Export und Baukasten-CSV ohne `export` liefern 403. Upload und Löschen durch reader liefern 403. `case.merge` liefert für die Beratung 403. CSRF wird bei Upload und allen neuen POST-Routen geprüft (419).
- **Upload:** Abgelehnt werden SVG, HTML, PHP, `.pdf.php`, `.htaccess`, Nullbyte-Namen, `....` sowie PDF/JPG/DOCX/WEBP mit falschem Dateikopf. Pfadanteile werden entfernt, im Webroot landet nichts, gespeichert wird unter einem Zufallsschlüssel. `Content-Disposition` enthält keinen Zeilenumbruch. Inline-Auslieferung gibt es nur für PDF und Bilder, mit `sandbox`-CSP und `nosniff`, `.eml` nie inline.
- **XSS:** Dateiname, Label/Optionen/Werte eigener Felder, Angebotsdokument (Firma, Kontakt, Titel, Leistung, Positionen, Einheit, Absender, Fußzeile, Bedingungen; intern und öffentlich), Textbausteine (`data-text` escaped, JS setzt `textarea.value`), öffentliche Hilfe und Audit-Meta werden escaped.
- **SQL-Injektion im Baukasten:** `group`, `measure`, `field`, `source`, `from` arbeiten nur mit Positivlisten bzw. regulären Ausdrücken. Injektionsversuche liefern 422 bzw. den Standard.
- **`/q/{token}`:** Der Token hat 256 Bit und wird nur als SHA-256 gespeichert. Rate-Limit: nach 30 Fehlversuchen 429. Nach einer neuen Version ist der alte Link ungültig. Die Seite zeigt keine internen Daten. `Referrer-Policy: same-origin`.
- **Offene Weiterleitung:** Alle neuen Redirects bilden interne Pfade. `back` (Aufgaben) weist `https://…`, `//…`, `/\…`, `javascript:` und fremde Mandanten ab. `after_login` mit `//evil` wird zu `/`.
- **A/B-Verteilung:** 101 Teilnehmer mit eingeschobenen Fremd-IDs ergeben A 51 / B 50.
- **Sync nach Zusammenführen:** Die Dublette kommt als Tombstone, der Hauptkontakt und die umgehängten Teilnehmer kommen im Delta.
- **Steuer je Satz und Überlauf:** `lineTotal(100 000 000, 10^10, 0)` läuft ohne Überlauf.

### Befunde
| # | Schwere | Ort | Befund | Nachweis | Vorschlag |
| --- | --- | --- | --- | --- | --- |
| L1 | **Hoch** (Datenschutz, widerspricht E-021 und `docs/datenschutz.md:16`) | `src/Support/Privacy.php:75–127` (Umfang), `src/Crm/QuoteController.php:311–312`, `src/Web/AttachmentController.php:62`, `src/Marketing/Forms.php:93`, `src/Service/Inbound.php:48`, `src/Support/Privacy.php:18–30` | Die Anonymisierung ist unvollständig. Danach stehen noch im Klartext: `cases.subject`/`description`/`csat_comment` (der Freitext der Person; in `survey_responses` wird der Kommentar geleert, die Kopie im Ticket bleibt), `case_messages.body` (eingehende Mails mit Name und Telefon), `activities.subject` „Angebot … an zq@… versendet“ (Verlaufseintrag zur Chance, bleibt wegen `opportunity_id`), `audit_log.meta` (`quote.sent` → `to`, `attachment.removed` → Dateiname), `notifications.text` („Erneute Anfrage zu Lead: Vorname Nachname“), `attachments.filename` (zuvor entfernte Anhänge werden nicht umbenannt; Ticketanhänge bleiben), `sync_mutations.result` (vollständiger Datensatz inkl. E-Mail und Telefon, bis zu 30 Tage). Außerdem bleiben **Leads mit `contact_id` der Person, aber anderer Adresse** unangetastet (`title`, `contact_name`), weil `subject()` nur über die E-Mail sucht. | **Bewiesen** (a2, SQLite + MariaDB, Suche über alle Tabellen). | Personenbezogene Spalten zentral auflisten und vollständig behandeln: Ticket-Freitexte der Person schwärzen, `csat_comment` leeren, Verlaufs- und Audittexte ohne Adresse/Dateinamen schreiben bzw. anonymisieren, Benachrichtigungen löschen, `sync_mutations` der Person löschen, entfernte Anhänge umbenennen, Leads/Kontakte zusätzlich über `contact_id`/`lead.contact_id` einbeziehen. Regressionstest als Volltextsuche über alle Tabellen. Bis dahin Text im UI und in E-021 korrigieren. |
| L2 | Mittel (Einwilligung/UWG) | `src/Marketing/Forms.php:105–108` | Ein Webformular **ohne Double-Opt-In** setzt die Werbeeinwilligung eines **bestehenden Kontakts** auf `granted`. Es genügt, dass ein Dritter dessen Adresse einträgt. Zusätzlich hängt der Lead mit fremdem Nachrichtentext am Bestandskontakt. Das Verhalten ist neu in diesem Branch, vorher entstand nur ein neuer Lead. | **Bewiesen** (a5: `unknown` → `granted`, `consent_log` „Webformular … – Formular“). | Einwilligung auf einen vorhandenen Kontakt nur nach bestätigtem Double-Opt-In übertragen. Sonst nur am Lead vermerken bzw. als „pending“. |
| L3 | Mittel (Sichtbereich, Regel 2) | `src/Marketing/Campaigns.php:76` | `autoEnroll` ruft `Segments::ids()` **ohne Scope** auf. Die manuelle Aufnahme (`CampaignController::enroll`) filtert dagegen nach dem Sichtbereich. Eine Teamleitung (`campaign.update` team, `marketing.send`) kann so Kontakte fremder Teams in ihre Kampagne aufnehmen und anschreiben lassen. | **Bewiesen** (a3 AE1: manuell 0, automatisch 1 fremder Kontakt). | Scope der Kampagnenverantwortlichen (bzw. der Person, die `auto_enroll` gesetzt hat) speichern und anwenden. Alternativ `auto_enroll` nur mit `marketing.admin`. |
| L4 | Mittel (fachlich) | `src/Marketing/Campaigns.php:249–256`, `:246` | Bei der Warteliste ist Zählen und Setzen nicht atomar. Gleichzeitige Anmeldungen überbuchen. Ein manuelles „Angemeldet“ ignoriert die Kapazität. Nach einer Absage rückt niemand von der Warteliste nach. | **Bewiesen** (a4 MariaDB: bis 24 von 5 Plätzen; a3 W2, W3). | Anmeldung unter Sperre (`SELECT … FOR UPDATE` auf der Kampagne bzw. bedingtes `UPDATE … WHERE (SELECT COUNT…) < capacity`). Kapazität auch für manuelle Statuswechsel prüfen. Nachrücken fachlich klären. |
| L5 | Niedrig | `src/Sales/QuoteItems.php:27`, `:82–83` | (a) Ab Zeile 56 werden Positionen **stillschweigend verworfen**: 10 Leerzeilen + 50 Positionen ergeben 45 übernommene Positionen ohne Fehlermeldung, der Angebotsbetrag ist dann falsch. (b) Doppelte Rundung (erst Menge×Preis, dann Rabatt) weicht in 24 908 von 200 000 Zufallsfällen um 1 Cent von der einmaligen Rundung ab (Beispiel: 18,621 × 519,25 € − 47 % → 5 124,54 statt 5 124,55). | **Bewiesen** (a3 R5, R1). | (a) Alle Zeilen auswerten und ab 51 nichtleeren Positionen 422. (b) `intdiv(qty*price*(100−d) + 50000, 100000)` mit einmaliger Rundung (die Überlaufgrenze passt). |
| L6 | Niedrig | `src/Crm/Duplicates.php:80–82`, `:121`/`:124–127`; `src/Sync/SyncService.php:508–512` | Beim Zusammenführen bleiben Teilnehmer an der gelöschten Dublette hängen, wenn der Hauptkontakt schon Teilnehmer ist. Ihr Status (z. B. `unsubscribed`) wird nicht übertragen, und in der Statistik zählt die Person doppelt. Wird eine Mutter mit ihrer Tochter zusammengeführt, zeigt `parent_company_id` des Hauptdatensatzes auf die gelöschte Dublette. Die API erlaubt Zyklen Mutter↔Tochter, das Web verhindert sie. | **Bewiesen** (a3 MC2, MC3, MCo1, MCo2). | Teilnahmen zusammenführen (höherer Rang/`unsubscribed` gewinnt, Dublette entfernen). Eigenen Verweis auf die Dublette auf NULL setzen. Nachkommenprüfung auch im Sync. |
| L7 | Niedrig | `src/Web/PublicController.php:52`, `:58` | `/hilfe/{slug}` antwortet für **jeden** aktiven Mandanten mit 200 und dessen Namen, auch ohne öffentliche Artikel. Damit lassen sich die Kunden des Cloud-Dienstes aufzählen. Zudem ändert GET den Zähler `views` (Regel 5, geringfügig). | **Bewiesen** (a1 H1). | Hilfe je Mandant ausdrücklich aktivieren, sonst 404. Zähler optional per POST/Beacon. |
| L8 | Niedrig | `src/Support/CustomFields.php:233–239` | Zahlfeld: `1e999` wird als `INF` gespeichert. | **Bewiesen** (a1 C12). | `is_finite` prüfen und Bereich begrenzen. |
| L9 | Niedrig | `src/Support/Attachments.php:89` | Unicode-Steuerzeichen für die Schreibrichtung (U+202E u. ä.) bleiben im Dateinamen. „Rechnung‮fdp.exe.txt“ wird so irreführend angezeigt. | **Bewiesen** (a3 U-rtl). | `\p{Cf}` (Format-Zeichen) entfernen. |
| L10 | Niedrig / Hinweis | `src/Crm/QuoteController.php:309`; `src/routes.php` (Routen `files`, `export`, `custom`, `duplicates` ohne `perm`) | Der Angebotslink steht im Klartext in `outbound_messages.body` und ist für alle lesbar, die Mails einsehen, bis zum Ablauf. Vier neue Routen deklarieren kein Recht (Regel 2). Die Prüfung im Controller hält im Test zwar stand, die Regel ist formal aber verletzt. | Code + a3 Q-tokmsg. | Token erst beim Versand einsetzen bzw. im gespeicherten Text maskieren. `perm` oder einen Kommentar „Recht über Elterndatensatz“ samt Eintrag in der Berechtigungsmatrix. |
| L11 | Niedrig (vermutet) | `src/Support/Attachments.php:42–84` | Es gibt keine Speicherquote je Mandant. Jedes Mitglied mit Änderungsrecht kann beliebig viele Dateien à 10 MB ablegen, was auf dem begrenzten Webspace bei all-inkl kritisch ist. | Nur Code-Analyse. | Quote je Mandant (Summe `size_bytes`) plus Hinweis im Betreiberbereich. |
| L12 | Hinweis | `migrations/2026_12_17_0004_luecken.php:19–37`, `:78–87`, `:100–101` | `attachments.record_id` und `custom_values.record_id` sind polymorph und haben keinen zusammengesetzten FK. Das ist eine Abweichung von Regel 1; die Trennung erfolgt nur im Code (geprüft, kein Leck). Die Datenkorrektur setzt `product.read`/`kb.read` der Systemrollen in **allen** Mandanten auf `tenant` und überschreibt damit eine bewusste Einschränkung durch Mandanten-Admins. | Code, Migrationstest. | Abweichung in `docs/entscheidungen.md` festhalten. Datenkorrektur nur anwenden, wo der Wert der alten Vorlage entspricht. |

Weitere Hinweise ohne Einstufung: Ein CRLF in `back` gelangt bis an `Location` (vorbestehend, `src/Crm/ActivityController.php:104–108`). PHPs `header()` verwirft das, eine Injektion ist also nicht möglich. `Tick` setzt Ereignisnamen und Datumskonstanten per Interpolation in SQL (`src/Ops/Tick.php`); das sind keine Eingaben, stilistisch weicht es aber von Regel 4 ab. Bei eigenen Feldern und Phasen fehlt die Versionsprüfung (Regel 7, letzte Änderung gewinnt).

### Flackernder Test „Auftrag: nur aus gewonnener Chance …“
Der Fehler war **nicht reproduzierbar**: 88 gezielte Läufe auf MariaDB, davon 48 unter sechsfacher Parallellast, und 3 vollständige Läufe bestanden alle. Die Code-Analyse von Test und `OrderController::fromOpportunity` ergab keine Abhängigkeit von Reihenfolge oder Uhrzeit, die die Assertions kippen könnte. Das ungeordnete `LIMIT 1` bei der Zuständigen ist unkritisch, weil beide Übergabeaufgaben dieselbe Zuständige haben. Die Ursache ist **vermutet** und nicht bewiesen: eine Umgebungsstörung auf der gemeinsam genutzten MariaDB. `fromOpportunity` (`src/Crm/OrderController.php:62–72`) fängt nur Unique-Verletzungen ab, andere PDO-Fehler (Deadlock 1213, Lock-Wait 1205, Verbindungsabbruch) führen zu 500, und dann scheitert die Prüfung auf 303. Vorschlag: Beim nächsten Auftreten die vollständige Ausgabe (Assertion und Meldung) sichern. Der Test ist kein Merge-Blocker.

### Freigabeempfehlung für den Merge
**Noch nicht freigeben.** Es gibt keinen Mandanten-Isolationsfehler. Lint und Tests sind grün auf SQLite und MariaDB, und die Migration auf Bestandsdaten läuft sauber. Drei Befunde widersprechen aber zugesicherten Eigenschaften:
- L1: Die DSGVO-Löschung hinterlässt Klartext.
- L2: Ein Formular ohne Double-Opt-In erteilt die Einwilligung für Bestandskontakte.
- L3: `autoEnroll` umgeht den Sichtbereich (Regel 2).

Merge nach Behebung von L1–L3 mit Regressionstests (L1 als Volltextsuche über alle Tabellen) und kurzer Nachprüfung. L4 vor einem produktiven Einsatz von Veranstaltungen mit Kapazität beheben. L5–L12 sind Folgeaufgaben. Die von anderer Seite begonnenen, nicht committeten Änderungen (u. a. `POST /q/{token}/accept`) brauchen eine eigene Prüfung. Für ein Deployment gilt weiterhin: neues Artefakt per `release:build` aus dem gemergten Stand, SHA-256, Vorlage und schriftliche Freigabe Martins.

## Nachprüfung Fixes (crm-luecken, nach 9c38b5a)

**Prüfgegenstand:** Branch `crm-luecken`, HEAD `0a1dfa7` (Commits `83cfaac`, `0a1dfa7`), Vergleich `git diff 9c38b5a..HEAD` (25 Dateien, +749/−35). Die Prüfung erfolgte unabhängig von der Implementierung. Die Prüfskripte liegen in `/tmp/qa5/` (a1–a6 wiederholt; `a3b_fachlich.php` = a3 mit angepasster R5-Erwartung, weil `QuoteItems::parse` jetzt mit 422 abbricht; neu `a4b_race_rc.php`, `a4c_seq.php`, `a7_neu.php`). Am Produktivcode wurde nichts geändert, es gibt keinen Commit. Kein `release:build`, kein Deployment.

### Ausgeführte Befehle und Ergebnisse
| Befehl | Ergebnis |
| --- | --- |
| `php bin/console lint` | 194 Dateien, 0 Fehler |
| `php bin/console test` (SQLite) | 92 bestanden, 0 fehlgeschlagen, 878 Prüfungen (2:14 min) |
| `CRMINI_TEST_MYSQL="127.0.0.1;3306;crm;crm-test-pw" php bin/console test` | 92 bestanden, 0 fehlgeschlagen, 878 Prüfungen (3:33 min) |
| a1 (SQLite + MariaDB) | 75 Prüfungen, 0 auffällig (C12 = L8 und H1 = L7 behoben) |
| a2 (SQLite + MariaDB) | Volltextsuche über alle Tabellen: Rest nur noch in **einem** Verlaufseintrag an der Chance („Telefonat mit Quirinus“ / „Geheimwunsch besprochen“), dazu die `.eml` im Mail-Fänger (nur Entwicklung). Siehe N4. |
| a3b (SQLite + MariaDB) | 57 Prüfungen, auffällig: Q-tokmsg (L10), R1 (L5b), MC2/MC3/MCo1/MCo2 (L6) – alle als Folgeaufgaben in E-024 –, W2 (siehe N5). U-rtl (L9), R5 (L5a), W3 und AE1 (L3) bestanden. |
| `a4_race.php 5` (MariaDB, `pcntl_fork`, 24 gleichzeitige Anmeldungen, Kapazität 5) | **24 von 5** Plätzen in allen 5 Runden (siehe N2) |
| `a4_race.php 2` (SQLite) | keine Überbuchung, aber 22 von 24 Anmeldungen je Runde scheitern mit „database is locked“ (siehe N6) |
| `QA_RC=1 a4b_race_rc.php 3` (MariaDB, Verbindung auf READ COMMITTED) / `a4c_seq.php` (nacheinander) | 5 von 5 bzw. 5 von 5 – belegt die Ursache von N2 |
| a5 (SQLite + MariaDB) | FC1 bestanden (L2 behoben) |
| a6 (SQLite) | unverändert, nur der vorbestehende CRLF-Hinweis (OR3) |
| `a7_neu.php` (SQLite + MariaDB) | 27 Prüfungen (MariaDB inkl. Gleichzeitigkeit), auffällig: B2, B3, B4d, B5, C2, C2b |

### Ohne Befund (bewiesen durch Angriff, beide Datenbanken)
- **`POST /q/{token}/accept`:** Ein zufälliger Token liefert 404. Ein Beta-Angebot wirkt nur in Beta, Alpha-Daten bleiben bytegleich. Abgelaufen, abgelehnt, Entwurf, bereits angenommen und `expired` liefern jeweils 404, das Formular ist nicht sichtbar. Ein gesperrter Mandant liefert 404 für GET und POST. Leerer Name, `confirm[]` als Array und fehlende Bestätigung liefern 422, ohne CSRF 419. Eine zweite Annahme liefert 404, es gibt genau einen Protokolleintrag. Bei 10 gleichzeitigen Annahmen auf MariaDB (3 Runden) gibt es genau einen Verlaufseintrag, einen Protokolleintrag und eine Benachrichtigung, 9 × 409. Ratenbegrenzung: nach 10 Anfragen 429. Eine verlorene Chance bleibt verloren, ihr Wert bleibt unverändert.
- **XSS über den Namen:** `<script>…`/`<img onerror>` wird auf Chance (Verlauf), Unternehmen, Benachrichtigungen, Startseite, Angebot, Aufgaben und Audit nur escaped ausgegeben. Die Bestätigungsseite enthält ihn nicht.
- **Anonymisierung, Mandantentrennung:** Jede Anweisung in `Privacy::anonymize` (`src/Support/Privacy.php:105–173`) ist auf `tenant_id = ?` beschränkt, auch REPLACE, LIKE und DELETE. Nachweis: Eine identische Person (Name und Adresse) samt Verlauf, Benachrichtigung, Audit und Sync-Antwort in Beta bleibt nach der Anonymisierung in Alpha bytegleich (B1).
- **LIKE-Escaping:** Namen und Adressen mit `%`, `_` und `!` werden exakt ersetzt. Ähnliche Texte („AnnaXMaria 100ZZSicher!!“) und Sync-Antworten bleiben unberührt (B4a/b). Umlaut-Namen werden im Audit-JSON sowohl `ü`-escaped als auch roh ersetzt, und das JSON bleibt gültig (B4c).
- **Auto-Aufnahme:** Ist die Teamleitung selbst verantwortlich, wird nur das eigene Team aufgenommen (C1, AE1). Ist die verantwortliche Person gesperrt, wird niemand aufgenommen (C3).
- **Weitere L-Fixes:** L2, L5a, L7, L8 und L9 sind behoben (siehe Tabelle). Die Änderungen an `ActivityController::store`, `Engine::render` und der Punkteneuberechnung (Web und Sync) sind parametrisiert und auf `tenant_id` beschränkt. Neue POST-Routen prüfen CSRF über `App.php:64–68`. Die Ausgabe erfolgt über `e()`.

### Befunde
| # | Schwere | Ort | Befund | Nachweis | Vorschlag |
| --- | --- | --- | --- | --- | --- |
| N1 | **Hoch** (Integrität, Datenverlust; von außen auslösbar) | `src/Support/Privacy.php:162–170` (Ersetzung), `:38–47` (Begriffe) | Die Freitext-Bereinigung ersetzt Name und Adresse der Person **mandantenweit als Teilstring** in **allen** Verlaufseinträgen, Benachrichtigungen und Audit-Einträgen. Außerdem **löscht** sie alle Sync-Antworten des Mandanten, die den Begriff enthalten. Dadurch werden (a) Einträge von **Namensvettern** geändert (B2: „Vertrag mit Anna Schmidt (Andere Firma)“ → „[anonymisiert]“, obwohl es eine andere Person mit anderer Adresse ist). (b) Den Namen kann ein Dritter über das öffentliche Webformular **frei wählen** (Mindestlänge 5). Mit Name „Angebot“ und anschließendem Löschantrag nach Art. 17 wurden 7 (SQLite) bzw. 16 (MariaDB) fremde Verlaufseinträge, fremde Benachrichtigungen und fremde Audit-Einträge umgeschrieben („[anonymisiert] Q-2026-0042 … versendet“), und eine fremde Sync-Antwort wurde gelöscht (B3). Das Änderungsprotokoll wird so von außen steuerbar verfälscht, und der Vorgang lässt sich nicht rückgängig machen. Keine Wirkung über Mandantengrenzen (B1). | **Bewiesen** (a7 B2, B3; SQLite + MariaDB). | Nur Datensätze mit Bezug zur Person bearbeiten: Verlauf über `contact_id`/`lead_id`, Benachrichtigungen und Audit über `resource`/`record_id` bzw. gezielt geschriebene Felder. Die Begriffssuche höchstens zusätzlich innerhalb dieser Menge, Sync-Antworten über die betroffenen Datensatz-IDs/UUIDs. Keine Teilstring-Ersetzung ohne Wortgrenze. Regressionstest mit Namensvetter und Allerweltsnamen. |
| N2 | **Mittel** (fachlich; L4 **nicht** behoben, E-024 trifft nicht zu) | `src/Marketing/Campaigns.php:258–262` | Auf MariaDB (InnoDB, Standard REPEATABLE READ) legt das erste `SELECT campaign_id` in der Transaktion den Lesestand fest. `lock()` wartet zwar per `FOR UPDATE`, aber das anschließende `COUNT(*)` liest den **alten Stand** und sieht keine inzwischen bestätigten Anmeldungen. Ergebnis: 24 von 5 Plätzen in 5 von 5 Runden, also schlechter als vor dem Fix (16–24). Betroffen ist auch der öffentliche Weg über `Forms.php:117`. Die Tests laufen nur nacheinander und decken das nicht ab. | **Bewiesen** (a4 MariaDB 24/5). Gegenprobe: mit READ COMMITTED (a4b) 5/5, nacheinander (a4c) 5/5. | Sperre als **erste** Anweisung der Transaktion (Kampagne über Join/Unterabfrage ermitteln) oder Zählung als sperrendes Lesen (`… FOR UPDATE`/`LOCK IN SHARE MODE`) bzw. READ COMMITTED für die Verbindung. Gleichzeitigkeitstest gegen MariaDB in die Suite aufnehmen. |
| N3 | **Mittel** (Sichtbereich, Regel 2; L3 umgehbar) | `src/Crm/Support.php:91–99` mit `:29–39`; `src/Marketing/Campaigns.php:77–82` | Die Auto-Aufnahme nutzt jetzt den Sichtbereich der **Verantwortlichen**. Eine Teamleitung (`campaign.assign` = team) kann beim Anlegen aber **jede** aktive Person des Mandanten als Verantwortliche eintragen, denn `Support::member` prüft nur die Mitgliedschaft und nicht den Assign-Scope. Mit Admin oder Marketing als Verantwortlicher und dem eigenen Team (die Kampagne bleibt so für die Teamleitung bearbeitbar) werden Kontakte fremder Teams aufgenommen **und angeschrieben**. In der Teilnehmerliste der Teamleitung erscheinen sie nicht. | **Bewiesen** (a7 C2, C2b: `outbound_messages` an Kontakt des Teams „Projekte“, Status `sent`, für Admin und Marketing als Verantwortliche). | Bei `auto_enroll` den Sichtbereich der **anlegenden bzw. ändernden** Person speichern und den engeren der beiden anwenden. Alternativ `auto_enroll` nur mit `marketing.admin`. Unabhängig davon prüfen, dass `owner_user_id` bei Team-Scope nur auf Mitglieder des eigenen Teams gesetzt werden kann (betrifft alle Ressourcen mit `Support::ownership`). |
| N4 | Mittel (Datenschutz, Rest von L1; E-024 verspricht „Freitexte (Verlauf …)“) | `src/Support/Privacy.php:127–128`, `:38–47` | Verlaufseinträge an Geschäftsunterlagen (Chance, Projekt, Ticket) mit `contact_id` der Person bleiben stehen und behalten den Verweis. Ersetzt werden nur der volle Name und die Adresse in exakter oder klein geschriebener Form. Erhalten bleiben: Nachname allein („Telefonat mit Frau Pfeilstrecker“), Telefonnummer und Wohnort im Text, Großschreibung („JÜRGEN MÜLLER-LÜDENSCHEIDT“) sowie der Freitext der Notiz. | **Bewiesen** (a2 Rest; a7 B5, B4d). | Bei Verlaufseinträgen mit `contact_id`/`lead_id` der Person Betreff/Notiz neutralisieren („Aktivität (Person gelöscht)“) und den Verweis lösen. Alternativ die Grenze in E-021/E-024 und `docs/datenschutz.md` ehrlich beschreiben. |
| N5 | Niedrig (Rest von L4) | `src/Marketing/Campaigns.php:212–213`, `src/Workflow/Engine.php:213–214`, `src/Marketing/Messages.php:178` | Kampagnenschritt `set_status` und Workflow-Aktion setzen „registered“ mit `force` und **ohne** Kapazitätsprüfung. Bei Abmeldung, Schritt oder Workflow rückt niemand nach, nur Web und API rücken nach (a3 W2 auf Bibliotheksebene). | Code-Analyse + a3 W2. | Statuswechsel nach/von `registered` zentral über `register`/`promoteWaitlist` führen. |
| N6 | Niedrig / Hinweis (nur Entwicklung) | `src/Marketing/Campaigns.php:270–275`, `src/Core/Db.php:93–97` | SQLite: Bei gleichzeitigen Anmeldungen bricht die Mehrzahl mit „database is locked“ ab (22/24). Ursache ist das Aufwerten der verzögerten Transaktion; eine Überbuchung tritt nicht auf. | **Bewiesen** (a4 SQLite). | Für SQLite `BEGIN IMMEDIATE` bei Schreibtransaktionen. |
| N7 | Hinweis (fachlich) | `src/Crm/QuoteController.php:223–266` | Die Online-Annahme speichert als Nachweis nur den eingegebenen Namen. IP, User-Agent und ein Prüfwert des angenommenen Dokuments fehlen, die Version steht nur im Verlaufstext. Jede Person mit dem Link kann annehmen (laut E-023 gewollt). | Code. | Nachweisdaten (Zeit, Version, Dokument-Hash, ggf. gekürzte IP) im Audit-Meta ablegen; Datenschutzhinweis entsprechend. |

Unverändert offen (Folgeaufgaben laut E-024): L5b (R1), L6 (MC2, MC3, MCo1, MCo2), L10 (Q-tokmsg, Routen ohne `perm`), L11, L12 sowie der CRLF-Hinweis (OR3). Hinweis zu L5a: `QuoteItems::parse` lehnt jetzt ab 56 **Roh**zeilen ab, auch wenn höchstens 50 davon gefüllt sind. Über die Oberfläche (höchstens 55 Zeilen) ist das nicht erreichbar.

### Empfehlung zum Merge
**Noch nicht mergen.** Es gibt keinen Mandanten-Isolationsfehler. Lint und beide Testläufe sind grün, und die neue Online-Annahme hält allen Angriffen stand. Gegen den Merge sprechen:
- N1: Die Anonymisierung verändert Fremddaten und das Änderungsprotokoll, auslösbar von außen.
- N3: L3 lässt sich über die Verantwortliche umgehen (Regel 2), mit tatsächlichem Versand an Kontakte fremder Teams.
- N2: L4 gilt in E-024 als behoben, überbucht auf MariaDB aber vollständig.

Merge nach Behebung von N1–N3 mit Regressionstests (Namensvetter/Allerweltsname, Teamleitung mit fremder Verantwortlicher, Gleichzeitigkeit gegen MariaDB) und kurzer Nachprüfung. N4 beheben oder die Zusage in E-021/E-024 und `docs/datenschutz.md` korrigieren. N5–N7 sind Folgeaufgaben. Für ein Deployment gilt weiterhin: neues Artefakt per `release:build` aus dem gemergten Stand, SHA-256, Vorlage und schriftliche Freigabe Martins.

## Nachprüfung N1–N5 (HEAD a7324f7)

**Prüfgegenstand:** Branch `crm-luecken`, HEAD `a7324f7` (Fixes `6270927`, dazu neue Funktionen aus `0854067`/`7bdf509`). Die Prüfung erfolgte unabhängig von der Implementierung. Prüfskripte und Protokolle liegen in `/tmp/qa6/`: `a7b.php` ist a7 mit Anpassung an `auto_enroll_user_id` und den Zusatzprüfungen B4e und C4–C7, `a8_neu.php` deckt die neuen Funktionen ab, `a9_n5.php` die Kapazität, `a10_owner.php` die Zuweisung. Die Skripte a1–a6 laufen unverändert aus `/tmp/qa5/`. Am Produktivcode wurde nichts geändert, es gibt keinen Commit. Kein `release:build`, kein Deployment.

### Ausgeführte Befehle und Ergebnisse
| Befehl | Ergebnis |
| --- | --- |
| `php bin/console lint` | 196 Dateien, 0 Fehler |
| `php bin/console test` (SQLite) | 94 bestanden, 0 fehlgeschlagen, 913 Prüfungen (152 s) |
| `CRMINI_TEST_MYSQL=… php bin/console test` (MariaDB) | 94 bestanden, 0 fehlgeschlagen, 915 Prüfungen (200 s) |
| `a7b.php` (SQLite / MariaDB) | 31 bzw. 32 Prüfungen. **B2, B3, B5, B4e, C1–C7 bestanden.** Auffällig nur B4a, B4c und B4d: Name in Einträgen **ohne** Bezug zur Person bleibt stehen. Das ist die gewollte Folge des N1-Fixes und in E-024 und `docs/datenschutz.md` so beschrieben. E-Mail-Adressen werden weiterhin mandantenweit geschwärzt (B4a-Text). |
| `a4_race.php 5` (MariaDB, 24 gleichzeitig, Kapazität 5) | **5 von 5** in allen 5 Runden, Warteliste 19 – N2 behoben |
| `a4_race.php 2` (SQLite) | keine Überbuchung; 43 von 48 Anmeldungen enden mit „database is locked“ (N6, unverändert offen, nur Entwicklung) |
| `a9_n5.php` (beide DB) | 6/6: Absage über `changeStatus`, Web und Abmeldelink lässt die Warteliste nachrücken; „Angemeldet“ über Ablauf, Workflow und Web bei voller Kapazität ergibt „Warteliste“ – N5 behoben |
| `a2_dsgvo.php` (beide DB) | Volltextrest nur noch in den `.eml`-Dateien des Mail-Fängers (nur Entwicklung); der Verlaufsrest aus N4 ist weg |
| `a3b_fachlich.php` (SQLite) | wie zuvor: Q-tokmsg, R1, MC2, MC3, MCo1, MCo2 (Folgeaufgaben laut E-024). W2 ruft noch das alte `setStatus` auf und ist durch a9 ersetzt. |
| `a1`, `a5`, `a6` (beide DB) | 75/75, 2/2, 6/7 (nur der bekannte CRLF-Hinweis OR3) |
| `a8_neu.php` (beide DB) | 35/35, Details unten |
| `a10_owner.php` (SQLite) | O1 auffällig (siehe P1) |

### Ohne Befund (bewiesen durch Angriff, beide Datenbanken)
- **N1/N4:** Ein Namensvetter mit anderer Adresse bleibt unverändert, ebenso ein Teilstring („Schmidtke“) und dessen Sync-Antwort (B2). Ein Webformular-Lead mit dem Namen „Angebot“ verändert nach der Anonymisierung keinen fremden Verlauf, keine fremde Benachrichtigung, kein fremdes Audit und keine fremde Sync-Antwort (B3: 0 Einträge geändert). Verlauf an einer Chance mit Personenbezug: Notiz entfernt, Name geschwärzt, auch in Großschreibung (B5, B4e). Beta bleibt bytegleich (B1).
- **N3:** Teamleitung mit Marketing als Verantwortlicher bzw. mit fremdem Team → 422. Mit Admin (Mitglied im eigenen Team) als Verantwortlichem wird nur das eigene Team aufgenommen, weil `auto_enroll_user_id` = Teamleitung gilt. Kein Versand an das fremde Team (C2b). Gesperrte Person, Person mit nur noch Leserecht und Altbestand ohne `auto_enroll_user_id` → keine Aufnahme (C3, C5, C6). Speichert die Teamleitung eine Admin-Kampagne, gilt danach ihr engerer Sichtbereich (C7). Über Sync/API lassen sich `owner_user_id`/`team_id` nicht schreiben; der Import nutzt `Support::ownership`.
- **Einzelmail `POST /mail/{kind}/{id}`:** Sperrvermerk → kein Versand (M2). Kontakt bzw. Lead außerhalb des Sichtbereichs → 404 (M3, M4). Fremder Mandant → 404 (M5). Ohne CSRF → 419, GET → 405, Leserolle → 403, Service auf Lead → 404 (M6–M9). XSS in Betreff/Text wird im Verlauf escaped (M10). CRLF im Betreff erzeugt keine zusätzliche Kopfzeile (M11). Versand ohne Werbekennzeichen (`is_marketing = 0`).
- **Exporte `quotes`/`orders`:** Admin sieht alles im eigenen Mandanten, nichts aus Beta. Teamleitung (`export` = team) sieht nur ihr Team. Beratung und Service ohne Exportrecht → 403. Ein Alpha-Admin auf dem Beta-Pfad → 404. Formel-Zellen werden neutralisiert.
- **Firmenseite:** Die Beratung sieht nur Angebote, Aufträge und Projekte ihres Teams. Auch die Kennzahlen (gewonnene Chancen, Vertragsumsatz, MRR, Kundenwert) enthalten nur Sichtbares (1.511 € gegenüber 31.510 € beim Admin). Service ohne `quote.read` sieht keine Angebote. Fremder Mandant → 404. XSS im Titel wird escaped.
- **Dublettenwarnung:** Warnt nur bei sichtbaren Kontakten, auch bei abweichender Großschreibung. Der Name in der Warnung wird escaped. Ein Kontakt im fremden Team, in Beta oder ein gelöschter Kontakt löst keine Warnung aus und verrät keinen Namen. „Trotzdem neu anlegen“ funktioniert, ohne CSRF → 419.

### Befunde
| # | Schwere | Ort | Befund | Nachweis | Vorschlag |
| --- | --- | --- | --- | --- | --- |
| P1 | **Mittel** (fachlich, Regression durch den N3-Fix) | `src/Crm/Support.php:100–112` | Die neue Teamprüfung greift auch, wenn Verantwortliche und Team **unverändert** zurückgeschickt werden. Eine Teamleitung kann dann keinen Datensatz ihres Teams mehr speichern, dessen verantwortliche Person nicht in ihren Teams ist (z. B. Marketing, Webformular-Owner, Person aus anderem Team). Antwort: 422 „Verantwortlich kann nur eine Person aus den eigenen Teams sein.“ Betroffen sind alle Ressourcen mit `Support::ownership`. | **Bewiesen** (a10 O1: Kontakt Team Vertrieb, verantwortlich Marketing → 422; ohne Owner-Feld 303). | Nur prüfen, wenn `owner`/`team` vom Bestand abweichen (bei `$existing`). Regressionstest ergänzen. |
| P2 | Niedrig (Datenschutz/Erwartung) | `src/Crm/ActivityController.php:104–124`, `templates/partials/mail-form.php:3` | Laut Docblock werden „Sperrvermerk und Widerruf beachtet“. Tatsächlich geprüft wird nur `do_not_contact` (gibt es nur bei Kontakten). Widerrufene Werbeeinwilligung, ein Eintrag in der Unterdrückungsliste (auch Grund `loeschung`) und Leads mit Widerruf werden angeschrieben (`queue(..., false)` überspringt die Prüfungen). Die Marketing-Rolle kann so jeden Kontakt des Mandanten ohne Einwilligung anschreiben, und es gibt keine Mengenbegrenzung (30 Mails hintereinander → 30 in der Warteschlange). | **Bewiesen** (a8 INFO-Zeilen: Status `queued` für Widerruf, Unterdrückung und Lead mit Widerruf). | Mindestens Unterdrückungsliste prüfen und Docblock/Hinweis korrigieren. Fachlich entscheiden, ob Widerruf/Marketingrolle ausgeschlossen werden; ggf. Ratenbegrenzung je Nutzer. |
| P3 | Hinweis | `src/Support/Privacy.php:48` | Teile des Lead-Namens ab 3 Zeichen („von“, „der“) werden in den eigenen Einträgen der Person als Teilstring geschwärzt. Das kann Wörter und JSON-Schlüssel im Audit-Meta der Person verstümmeln. Wirkt nur auf Einträge der Person. | Code-Analyse | Wortgrenzen (`\b`) bzw. Mindestlänge 4 für Einzelteile. |
| N6 | Niedrig / Hinweis (nur Entwicklung) | unverändert | SQLite „database is locked“ bei gleichzeitigen Anmeldungen | a4 SQLite | wie zuvor |
| N7 | Hinweis | unverändert | Nachweisdaten der Online-Annahme (Folgeaufgabe laut E-024) | – | wie zuvor |

N1, N2, N3, N4 und N5 sind behoben und auf beiden Datenbanken nachgewiesen. Die verbleibende Grenze von N4 ist dokumentiert: Namen in Einträgen ohne Bezug zur Person bleiben stehen (B4a/c/d).

### Empfehlung zum Merge
**Mergen nach Behebung von P1** (kleine Änderung plus Regressionstest; danach reicht ein kurzer Nachtest mit `a10_owner.php` und der Suite). Es gibt keinen Mandanten-Isolationsfehler, und die Rechte-, CSRF- und XSS-Prüfungen der neuen Funktionen sind ohne Befund. Lint und beide Testläufe sind grün. P2 sollte vor dem produktiven Einsatz der Einzelmail mindestens beim Docblock und bei der Unterdrückungsliste korrigiert werden. Ist P1 aus Sicht der Koordination tragbar (Workaround: Verantwortliche ändern), ist ein Merge auch sofort vertretbar; P1 und P2 dann als Folgeaufgaben in E-024. Für ein Deployment gilt weiterhin: neues Artefakt per `release:build` aus dem gemergten Stand, SHA-256, Vorlage und schriftliche Freigabe Martins.

## Prüfung neue Funktionen (HEAD 34dce5a)

**Prüfgegenstand:** Branch `crm-luecken`, Änderungen `c146f7a..34dce5a`: Online-Annahme mit Nachweis (N7), Prognose ab Angebotsversand, Kosten je Lead, manueller MQL-Workflow, Ticket-Zuweisung im Team, Auftragssuche, Service-Fristen, Angebote in der DSGVO-Auskunft, API-Mandantenname, eigene Felder in Zielgruppen und Export, Namensdubletten, Rundum-Verteilung (Migration 0006), Kundenwert ohne Doppelzählung, **neu öffentlich:** Kundenportal `/ticket/{token}` und Kalender-Abo `/cal/{token}.ics` (Migration 0007). Geprüft in einem eigenen Worktree (`/tmp/qa7`, detached `34dce5a`), unabhängig von der Implementierung. Die Angriffsskripte liegen unter `/tmp/qa7s/` (`AttackTest.php`, `run.php`, Protokolle `sqlite.log`/`mariadb.log`). Am Produktivcode wurde nichts geändert, es gibt keinen Commit, kein `release:build` und kein Deployment.

### Ausgeführte Befehle und Ergebnisse
| Befehl | Ergebnis |
| --- | --- |
| `php bin/console lint` | 200 Dateien, 0 Fehler |
| `php bin/console test` (SQLite) | 97 bestanden, 0 fehlgeschlagen, 956 Prüfungen |
| `CRMINI_TEST_MYSQL=… php bin/console test` (MariaDB) | 97 bestanden, 0 fehlgeschlagen, 958 Prüfungen |
| `php /tmp/qa7s/run.php` (SQLite und MariaDB) | 11/11 Szenarien laufen durch. Auffällig sind A3, A4, A8 und A9, siehe Befunde. |

### Ohne Befund (durch Angriff belegt, beide Datenbanken)
- **ICS-Injection (A1):** Betreff `A\nATTENDEE:mailto:…;B,C\D\rE` und Firmenname mit `\r\nEND:VEVENT\r\nBEGIN:VEVENT…` ergeben genau ein `BEGIN:VEVENT` am Zeilenanfang. Jede Zeile beginnt mit einer Eigenschaft, es wird kein ATTENDEE eingeschleust, `;` `,` `\` sind maskiert und CR/LF werden zu `\n` bzw. entfernt.
- **ICS-Mandantengrenze (A2):** Eine Person in Alpha und Beta sieht über den Alpha-Link nur Alpha-Termine. Fremde Termine im eigenen Mandanten erscheinen nicht (Suite). Gesperrter Mandant und gesperrte Person → 404. Link erzeugen ohne CSRF → 419. Ratenbegrenzung → 429. Das Token hat 256 Bit und wird nur als SHA-256 gespeichert, der Link wird einmal angezeigt.
- **Ticketportal (A5, A6, Suite):** Interne Notizen (`note`) werden nicht angezeigt. XSS über Kundenantwort, Betreff, Agentenantwort und Mandantenname wird im Portal und in der Agentenansicht escaped. CSP, `Referrer-Policy: same-origin` und `Cache-Control: no-store` sind gesetzt. Ohne CSRF → 419. Ratenbegrenzung POST: 8 Antworten gehen durch, danach 429. Das Token hat 256 Bit (43 Zeichen) und läuft nach 90 Tagen ab. Ein geschlossenes Ticket bleibt lesbar, hat aber kein Formular und eine Antwort ergibt 422. Ein gelöschtes Ticket → 404. Ein Beta-Token zeigt kein Alpha-Ticket. Nach der Anonymisierung → 404, und eine spätere Antwort erzeugt keinen neuen Token.
- **Segmente `cf.` (A7):** `cf.x' OR 1=1 --`, Großbuchstaben, Leerzeichen, `)`, leerer Schlüssel und Länge 41 → 422. Der Schlüssel wird als Parameter gebunden, die Ressource kommt aus dem Code. Ein gleichnamiges Feld und Werte in Beta (auch mit kollidierender `record_id`) liefern in Alpha keinen Treffer. Die Reihenfolge der Parameter stimmt für alle Operatoren (`empty`/`not_empty` mit doppeltem Unterausdruck).
- **Export, Werte:** Formelwerte in eigenen Feldern werden durch `csv_safe` neutralisiert (`'=1+cmd|calc`).
- **Rundum-Verteilung:** Eine deaktivierte Mitgliedschaft bekommt keinen Lead. Ein fremdes Team in `areas` liefert niemanden. Ein fremdes Team in den Einstellungen wird nicht gespeichert (`Support::team`).
- **Ticket-Zuweisung (A10):** Beratung → Person aus fremdem Team bzw. aus Beta → 422.
- **Namensdubletten (A11):** Keine Warnung zu einem Kontakt außerhalb des Sichtbereichs.
- Durchgesehen: Prognose (`can('opportunity','update')`), Auftragssuche (Sichtbereich `order`), Service-Fristen, API-Mandantenname (`u.name AS user_name`), Angebote in der Auskunft und Nachweis der Online-Annahme (IP gekürzt, Ausgabe escaped).

### Befunde
| # | Schwere | Ort | Befund | Nachweis | Vorschlag |
| --- | --- | --- | --- | --- | --- |
| Q1 | **Mittel** (Datenschutz, Offenlegung an Externe) | `src/Web/CaseController.php:216–224`, `src/Web/PublicController.php:113` | Beim Zusammenführen wandern alle Nachrichten des Quelltickets ins Zielticket. Ob die Anfragenden übereinstimmen, wird nicht geprüft. Das Portal des Zieltickets zeigt danach auch die Kundennachrichten und Antworten einer **anderen Person** (Mandant gleich, Anfragende verschieden). | **Bewiesen** (A4: Ticket B von bert@… in A von anna@… zusammengeführt → Portal A zeigt „BERT-PRIVAT…“). | Im Portal nur Nachrichten zeigen, die ursprünglich zu diesem Ticket bzw. derselben Anfrageadresse gehören (z. B. `origin_case_id`), oder beim Zusammenführen mit abweichender Anfrageadresse warnen und Portal-Links beider Tickets neu ausstellen. Regressionstest ergänzen. |
| Q2 | **Mittel** (Datenqualität Export) | `src/Web/ExportController.php:71` | Kollisionsprüfung mit `isset()`: Ist der Grundwert NULL (z. B. Telefon leer) und heißt ein eigenes Feld genauso („Telefon“), überschreibt der Feldwert in dieser Zeile die Grundspalte. Der Zeile fehlt dann eine Spalte, und alle Werte rechts davon verrutschen gegenüber der Kopfzeile (aus Zeile 1). | **Bewiesen** (A8: Spaltenzahl je Zeile `[13,13,12]`, „CF-TEL-B“ steht in der Spalte Telefon). | `array_key_exists` statt `isset`, Spaltennamen einmal vorab bestimmen (auch für zwei gleichnamige eigene Felder). |
| Q3 | Niedrig (CSV-Injection) | `src/Web/ExportController.php:88` | Die Kopfzeile läuft nicht durch `csv_safe`. Seit diesem Stand enthält sie frei wählbare Bezeichnungen eigener Felder, z. B. `=HYPERLINK(...)`. Voraussetzung: Mandantenadmin legt das Feld an. | **Bewiesen** (A8: Kopf enthält `"=HYPERLINK(""http://evil.example.com"",""x"")"`). | `array_map('csv_safe', array_keys(...))` auch für den Kopf. |
| Q4 | Niedrig (Offboarding) | `src/Admin/MembersController.php:100`, `src/Tenancy/Invitations.php:127`, `src/Web/PublicController.php:149` | Der Kalender-Token bleibt beim Sperren der Mitgliedschaft gespeichert. Nach Reaktivierung oder erneuter Einladung (gleiche Zeile) gilt der **alte** Link wieder. Es gibt keinen Ablauf und keine Kopplung an Passwortwechsel oder `session_epoch`. | **Bewiesen** (A3: gesperrt → 404, Hash bleibt gesetzt, reaktiviert → 200 mit altem Link). | Beim Sperren `calendar_token_hash = NULL`, ebenso bei „alle Geräte abmelden“. Optional Ablauf bzw. Hinweis in der Oberfläche. |
| Q5 | Niedrig (fachlich) | `src/Crm/LeadRouting.php:20–23` | Die Rundum-Verteilung prüft nur `memberships.status`. Ein Konto mit `users.status = 'locked'` bekommt weiter Leads. Ob die Person Leads überhaupt sehen darf (z. B. Service-Rolle im Standard-Team), wird ebenfalls nicht geprüft. | **Bewiesen** (A9: gesperrte Person mit wenigsten offenen Leads erhält den Lead). | `JOIN users u … AND u.status = 'active'` und nur Mitglieder mit `lead.read`/`lead.update`. |
| Q6 | Hinweis | `src/Web/PublicController.php:157–166` | ICS-Zeilen über 75 Oktette werden nicht gefaltet (RFC 5545 §3.1). `URL` wird wie TEXT maskiert; das ist derzeit unschädlich, weil der Slug nur `[a-z0-9-]` enthält. | A1: 1 Zeile > 75 Oktette | Zeilen falten, URL nicht als TEXT maskieren. |
| Q7 | Hinweis (Regel 2) | `src/Web/PublicController.php:151–154` | Das ICS nutzt nicht den Sichtbereichsfilter (`Authorizer::scopeSql('activity','read')`), sondern `assignee_user_id = ?`. Wirkt heute gleich, weil alle Standardrollen `activity.read` haben und „own“ die Zuständigkeit einschließt. Der Firmenname wird ohne Unternehmens-Sichtbereich angezeigt, wie in der Aufgabenliste. | Code-Analyse | Über `Authorizer` mit dem Mitgliedschaftskontext filtern, damit spätere Rollen gleich wirken. |
| Q8 | Hinweis (Betrieb) | `src/Web/PublicController.php:145` | Die Ratenbegrenzung des ICS liegt bei 120 Abrufen je IP in 10 Minuten. Kalenderdienste (Google, Microsoft) rufen aus gemeinsamen IP-Bereichen ab und können bei vielen Abonnenten gedrosselt werden. | Analyse | Begrenzung je Token statt je IP oder höherer Wert. |
| Q9 | Hinweis | `src/Service/Cases.php:148–153` | Der Portal-Token steht 90 Tage im Klartext in `outbound_messages.body` (und lokal in `.eml`). Die Hash-Speicherung in `cases` wird dadurch relativiert, wie schon beim Angebotslink. Jede Antwort entwertet den vorherigen Link. Antwortet ein Kunde auf ein Ticket ohne Zuständige, wird niemand benachrichtigt. | Code-Analyse, Suite | Body nach Versand kürzen bzw. Token schwärzen. Ohne Zuständige: Team bzw. Bereich benachrichtigen. |
| Q10 | Hinweis (fachlich) | `src/Sales/Contracts.php:27–29` | „Erste Laufzeit im Auftragswert enthalten“ nutzt `renewal_term_months` als Erstlaufzeit und nimmt an, dass der Auftragswert genau diese Laufzeit abdeckt. Deckt der Auftrag nur eine Einrichtung, wird der Kundenwert unterschätzt. | Code-Analyse | Fachlich bestätigen lassen (Produkt) oder an Auftragspositionen koppeln. |
| Q11 | Hinweis (DSGVO) | `src/Support/Privacy.php:102`, `src/Crm/QuoteController.php:249,276` | Die Nachweisdaten der Online-Annahme (Name, IP-Präfix, Browserkennung) stehen in Verlauf und Audit, aber nicht in der Auskunft. | Code-Analyse | In die Auskunft „angebote“ aufnehmen (Aufbewahrung als Nachweis bleibt). |

Kein Mandanten-Isolationsfehler, keine SQL-Injection, kein XSS, keine CSRF-Lücke. Lint und beide Testläufe sind grün.

### Empfehlung zum Merge
**Mergen nach Behebung von Q1 und Q2**, jeweils mit Regressionstest. Danach reicht ein kurzer Nachtest mit `/tmp/qa7s/run.php A4` und `A8` sowie der Suite. Q1 betrifft eine öffentliche Seite und legt Daten an Externe offen, deshalb nicht in die Produktion ohne Fix. Q3–Q5 sind kleine Änderungen und sollten im selben Zug mitgehen. Q6–Q11 sind Folgeaufgaben. Für ein Deployment gilt weiterhin: neues Artefakt per `release:build` aus dem gemergten Stand, SHA-256, Vorlage und schriftliche Freigabe Martins.
