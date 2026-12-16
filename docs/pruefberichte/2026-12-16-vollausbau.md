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
