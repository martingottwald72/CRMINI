# Entscheidungslog

Format: E-Nummer · Datum · Status · Entscheidung · Begründung · Folgen. Änderungen an gemeinsamen Regeln nur hier.

## E-001 · 30.11.2026 · angenommen · Modularer PHP-Monolith, serverseitiges HTML
Ein Deployment-Artefakt, kein Node/Redis/Worker zur Laufzeit. Passt zu Shared Hosting ohne SSH. JavaScript nur gezielt (progressive Verbesserung).

## E-002 · 30.11.2026 · angenommen · Kein Framework, keine Laufzeit-Abhängigkeiten
**Kontext:** Paketabruf (Packagist/npm) ist in der Entwicklungsumgebung gesperrt. Ohne Composer auf dem Server müssten Abhängigkeiten ohnehin lokal gebündelt und bei jedem Sicherheitsupdate neu ausgerollt werden.
**Entscheidung:** Schlanker eigener Kern (`src/Core`: Router, Request/Response, Db, Session, Csrf, View, Mailer, Migrator) auf PHP-Standardfunktionen (`password_hash`, `random_bytes`, `hash_equals`, `session_*`, PDO).
**Abwägung:** Ein gepflegtes Framework (Laravel/Symfony) brächte geprüfte Bausteine, aber ~10–40 MB Vendor-Code, Update-Druck ohne Shell und Abhängigkeit von Netzzugriff beim Build. Der eigene Kern ist klein (<1.500 Zeilen), vollständig testbar und auditierbar.
**Folgen:** Sicherheitskritische Teile eng an OWASP Cheat Sheets ausrichten und testen. Wiedervorlage, sobald Paketabruf verfügbar ist: Wechsel der Testbasis auf PHPUnit, ggf. `symfony/mailer` für SMTP.

## E-003 · 30.11.2026 · angenommen · Gemeinsame Datenbank mit `tenant_id`
| Kriterium | Gemeinsame DB + `tenant_id` | DB je Mandant |
| --- | --- | --- |
| Isolation | logisch; durch zusammengesetzte FKs, zentralen Scope und Tests abgesichert | physisch, stärker |
| Hostinggrenze PRIVAT | 1 DB von 5 | max. 5 Mandanten insgesamt – K.-o. |
| Migrationen | einmal | je Mandant, ohne SSH fehleranfällig |
| Export/Wiederherstellung je Mandant | per Exportverfahren (gefiltert) | Dump je DB einfach |
| Betriebsaufwand | gering | hoch |
**Entscheidung:** gemeinsame MariaDB. Pflicht: `tenant_id NOT NULL`, `UNIQUE(tenant_id, id)` auf jeder Mandantentabelle, Fremdschlüssel `(tenant_id, x_id) → x(tenant_id, id)`, mandantenbezogene Eindeutigkeit, zentrale Scope-Abfragen, fail closed.

## E-004 · 30.11.2026 · angenommen · Mandant im URL-Pfad `/t/{slug}/…`
Keine Wildcard-Subdomains im Tarif. Pfad hält Tabs und Links eindeutig. Der Pfad benennt nur den Wunschkontext; Zugriff entsteht erst durch serverseitige Prüfung der aktiven Mitgliedschaft je Anfrage.

## E-005 · 30.11.2026 · angenommen · Lokal SQLite, produktiv MariaDB
Keine lokale MariaDB verfügbar. SQL wird portabel gehalten (Migrationen mit kleinen Dialektweichen). Vor Release: Testlauf gegen MariaDB auf Prüfumgebung (offener Punkt).

## E-006 · 30.11.2026 · angenommen · Atomare Umschaltung ohne SSH
Releases in `releases/<version>/`, Webroot enthält nur einen Bootstrap, der `current.txt` liest. Umschalten = neue `current.txt` hochladen und per FTP-RENAME ersetzen. Rückweg = alte Version eintragen.

## E-007 · 30.11.2026 · angenommen · Migration ohne SSH über Ops-Endpunkt
`POST /_ops/migrate` nur aktiv, wenn `storage/ops/enabled` mit Ablaufzeit existiert, und nur mit HMAC-signiertem Einmal-Request (Schlüssel außerhalb Webroot). Deploy-Skript legt die Datei an und entfernt sie danach. Keine dauerhafte öffentliche Installationsroute.

## E-008 · 30.11.2026 · angenommen · Workflows erst ereignisbasiert
Ereignisregeln laufen synchron nach der auslösenden Transaktion (kein Cron nötig). Zeitregeln bleiben pausiert, bis ein Cronjob gebucht und bestätigt ist (Heartbeat sichtbar im Betreiberbereich).

## E-009 · 30.11.2026 · angenommen · Nachträgliche Fremdschlüssel nur in MariaDB
SQLite kann zusammengesetzte Fremdschlüssel nicht per `ALTER TABLE` ergänzen. Neue Spalten an bestehenden Tabellen (`activities.project_id`, `opportunities.source_project_id`) erhalten den FK `(tenant_id, x_id)` daher nur in MariaDB (Produktion); in SQLite (nur Entwicklung) sichert `Support::ref` die Zugehörigkeit, Tests prüfen die Ablehnung fremder IDs. Neue Tabellen haben ihre FKs in beiden Datenbanken. Der Migrator unterstützt dafür dialektspezifische Anweisungen und PHP-Datenmigrationen.

## E-010 · 30.11.2026 · angenommen · Auftrag erzeugt Projekt automatisch
Jeder Auftrag ist in diesem CRM ein Beratungsauftrag. Auftrag, Projekt und Übergabeaufgaben entstehen deshalb in einer Transaktion; das spart einen Schritt und verhindert Aufträge ohne Projekt. Die Annahme eines Angebots setzt die Chance automatisch auf „Gewonnen“ (Entscheidung Martin, 30.11.2026) – in derselben Transaktion, nur wenn die Chance offen ist und die Person sie ändern darf; verlorene Chancen bleiben unverändert. Nummernkreise `A-JJJJ-NNN` (Angebote) und `AU-JJJJ-NNN` (Aufträge) sind bestätigt.

## E-011 · 16.12.2026 · angenommen · Vollausbau auf Branch `crm-vollausbau`
Auftrag Martin: CRMini wird zum vollständigen CRM (Kampagne → Vertragsabschluss → Kundenpflege) mit Web- und Apple-App. Entwicklung auf eigenem Branch auf Basis von Etappe 4.1 (PR #1). `main` bleibt bis zur Abnahme unverändert.

## E-012 · 16.12.2026 · angenommen · Ereignisbus + Workflow-Engine
Fachereignisse (`lead.created`, `opportunity.won`, `case.sla_breached` …) aus Web, API, Import, Formular und Cronjob laufen über `App\Workflow\Events`. Reihenfolge: eingebaute Reaktionen (Scoring, Lebenszyklus, Kampagnen-Konversion) → konfigurierbare Regeln. Positivliste `App\Workflow\Catalog`, Idempotenz über `workflow_runs(rule, event_key)` und `workflow_queue(rule, event_key, action_index)`, Kettentiefe ≤ 3, max. 20 Aktionen. Verzögerte und zeitgesteuerte Aktionen über `bin/console tick` (Cronjob). Ersetzt die Versionsverwaltung aus dem Konzept durch Version + Laufprotokoll je Regel (einfacher, gleiche Nachvollziehbarkeit).

## E-013 · 16.12.2026 · angenommen · Synchronisation über Änderungsprotokoll per Trigger
| Kriterium | Trigger → `change_log` | `updated_at`-Cursor | Ereignisse im Code |
| --- | --- | --- | --- |
| Vollständigkeit | jede Schreiboperation, auch Roh-SQL/Workflows | Lücken bei gleicher Sekunde, Löschungen unsichtbar | nur wo daran gedacht wurde |
| Löschungen/Rechteentzug | Tombstone über Sichtbarkeitsprüfung | nein | teilweise |
| Aufwand | eine Migration | gering | hoch, fehleranfällig |
**Entscheidung:** Trigger (SQLite + MariaDB), Pull mit Sichtbarkeitsprüfung je Datensatz, Push mit Client-UUID, `mutation_id`-Idempotenz und optimistischer Sperre (`base_version`). Konflikte entscheidet die Person (kein stilles Überschreiben). **Risiko:** ALL-INKL-MariaDB muss `CREATE TRIGGER` erlauben (bei aktivem Binlog ggf. `log_bin_trust_function_creators`) → Prüfpunkt vor Release; Rückfallebene: Protokolleintrag in `Db::insert/update` (dokumentiert, nicht umgesetzt).

## E-014 · 16.12.2026 · angenommen · Geräte-Token für die App
Bearer-Token je Gerät und Mitgliedschaft (SHA-256 gespeichert, 180 Tage, widerrufbar unter „Apps & Geräte“), Ratenbegrenzung über bestehende Anmeldeprüfung. Keine Sitzungscookies für `/api/`, daher keine CSRF-Prüfung dort. Rechte werden je Anfrage aus der Mitgliedschaft berechnet.

## E-015 · 16.12.2026 · angenommen · Native Apple-App mit SwiftUI + SwiftData, ohne Fremdabhängigkeiten
Eine Multiplattform-App (iOS 17, iPadOS 17, macOS 14) nach Human Interface Guidelines: NavigationSplitView, SF Symbols, Systemfarben/Dark Mode, Dynamic Type, VoiceOver-Beschriftungen, Tastaturkurzbefehle, Kontextmenüs, Wischaktionen, Einstellungen-Fenster (macOS), Schlüsselbund, App Sandbox (macOS), Privacy Manifest, App Transport Security (nur HTTPS, lokale Netze für Entwicklung). Kernlogik im Swift-Paket `CRMiniKit` (testbar ohne UI). Xcode-Projekt per Generator (`apple/tools/make_xcodeproj.py`), Build und Tests in GitHub Actions auf macOS.

## E-016 · 16.12.2026 · angenommen · Werbe-E-Mails nur mit nachweisbarer Einwilligung
Versand über Warteschlange (`outbound_messages`). Werbung nur bei `email_consent = granted` und ohne Sperrvermerk; Abmeldung (Sperrliste + Widerruf) über Link in jeder Werbe-Mail (Bestätigung per POST, nicht per GET). Einwilligungen aus Import nur mit angegebener Herkunft; Webformulare mit Double-Opt-In; jede Änderung im `consent_log`. Service-Mails (Ticket-Antworten, Umfragen, Opt-In-Bestätigungen) sind transaktional. Testmandant versendet nie.

## E-017 · 16.12.2026 · abgelöst durch E-026 · Kein Öffnungs-Tracking
Kein Zählpixel. Gemessen werden Klicks (Weiterleitung nur auf Links aus der jeweiligen Nachricht – kein offener Redirect; je Mandant abschaltbar) und Reaktionen. Begründung: Datenschutz (Einwilligungspflicht für Tracking), geringe Aussagekraft durch Mail-Privatsphäre-Funktionen.

## E-018 · 16.12.2026 · angenommen · Neue Rollen „Marketing“ und „Kundenservice“, Rechte für neue Ressourcen
Ressourcen `campaign`, `case`, `contract`, `product`, `kb` nutzen das bestehende Scope-Modell (own/team/tenant); bei Tickets zählt „eigen“ auch für die zuständige Person. Fachadministration getrennt: `marketing.admin`, `marketing.send`, `import.run`, `service.admin`, `workflow.admin`, `reports.read`. Auswertungen und Synchronisation verwenden denselben Sichtbereich. Bestehende Mandanten erhalten Rechte und Rollen per Migration (nur Systemrollen).

## E-019 · 17.12.2026 · angenommen · Dateien außerhalb des Webroots, Zugriff nur über den Datensatz
Anhänge liegen unter `storage/files/<Mandant>/<Zufallsschlüssel>`, nie unter dem Originalnamen. Rechte ergeben sich aus dem Elterndatensatz (Lesen → Download, Ändern → Hochladen/Entfernen); nicht sichtbar → 404. Erlaubt sind nur Typen aus einer Positivliste. Formate mit festem Kopf werden zusätzlich am Dateikopf geprüft. HTML, SVG und Skripte sind nicht erlaubt. Download immer mit `Content-Disposition`, `nosniff` und eigener CSP (`sandbox`). Höchstgröße 10 MB.

## E-020 · 17.12.2026 · angenommen · Angebotsdokument ohne PDF-Bibliothek
Positionen werden als Integer-Cent gerechnet: Steuer je Satz auf die Summe, kaufmännisch gerundet. Das Dokument ist eine druckfähige HTML-Seite (Browser: Drucken → PDF). Grund: keine Laufzeitabhängigkeiten (E-002). Der Versand erzeugt einen persönlichen, zeitlich begrenzten Link (`/q/{token}`, gespeichert nur als SHA-256). Die Seite zeigt nur den Angebotsinhalt und keine internen Daten.

## E-021 · 17.12.2026 · angenommen · Datenschutz: Anonymisierung statt Löschung von Geschäftsunterlagen
Auskunft und Löschung beziehen sich auf die Person samt aller Kontakte und Leads mit derselben E-Mail-Adresse. Personenbezogene Daten werden entfernt; Chancen, Verträge und Tickets bleiben ohne Personenbezug. Gründe dafür sind Aufbewahrungspflichten und Kennzahlen. Der Werbewiderspruch bleibt als SHA-256-Prüfsumme auf der Sperrliste. Neues Recht `privacy.admin` (Systemrolle Administration).

## E-022 · 17.12.2026 · angenommen · Dubletten: ergänzen statt neu anlegen
Formular, E-Mail-Eingang und Lead-Überführung erkennen dieselbe E-Mail-Adresse. Ein offener Lead wird ergänzt, ein bekannter Kontakt verknüpft. Beim Zusammenführen hat ein Widerruf der Werbeeinwilligung Vorrang. Leere Felder werden ergänzt. Die Dublette wird mit `merged_into_id` gelöscht. Zufriedenheitsumfragen per E-Mail gelten als Werbung (BGH VI ZR 225/17). Der NPS-Sammelversand geht deshalb nur an Kontakte mit Einwilligung.

## E-023 · 17.12.2026 · angenommen · Online-Annahme von Angeboten; Angebotswert wird Chancenwert
Der persönliche Angebotslink (`/q/{token}`, E-020) erlaubt die verbindliche Annahme durch Namenseingabe und Bestätigung (POST mit CSRF, Ratenbegrenzung, nur Status „versendet“ und nur bis zum Ablauf des Links). Die Annahme wird im Verlauf und im Änderungsprotokoll festgehalten, die verantwortliche Person benachrichtigt und die Chance wie bei der internen Annahme gewonnen (E-010). Bei jeder Annahme wird der Nettobetrag der angenommenen Version Wert der Chance (Prognose, Gewinnumsatz, ROI, Kundenwert); verlorene Chancen bleiben unverändert. Keine qualifizierte elektronische Signatur – für Verträge mit Schriftformerfordernis bleibt die Unterschrift außerhalb des CRM.

## E-024 · 17.12.2026 · angenommen · Befunde der Prüfung Lückenschluss (L1–L12)
- Anonymisierung (E-021) erfasst auch über `contact_id` verknüpfte Leads mit anderer Adresse, Ticketinhalte, Nachrichten, Bewertungskommentare und Ticketdateien. Freitexte werden geschwärzt: Namen, Telefon und Ort nur in Einträgen, die nachweislich zur Person gehören (Verlauf mit Bezug auf Person oder ihre Tickets – Notiz entfernt, Betreff geschwärzt –, Benachrichtigungen mit Link auf ihre Datensätze, Protokolleinträge zu ihren Datensätzen); E-Mail-Adressen mandantenweit, Sync-Antwortspeicher mit Adresse oder Kennung der Person werden gelöscht. Kein Treffer bei Namensvettern oder Allerweltswörtern (Nachprüfung N1/N4). Ticket-Kennzahlen bleiben.
- Webformular ohne Double-Opt-In erteilt die Werbeeinwilligung nur für den neu angelegten Lead, nie für bereits bekannte Personen.
- Automatische Kampagnenaufnahme nutzt den Sichtbereich der Person, die sie eingeschaltet bzw. zuletzt mit eingeschalteter Aufnahme gespeichert hat (`auto_enroll_user_id`), nicht den der Verantwortlichen; ohne aktive Mitgliedschaft und Änderungsrecht an der Kampagne keine Aufnahme. Zuweisen mit Team-Sichtbereich ist nur an eigene Teams und deren Mitglieder möglich (N3).
- Veranstaltungsplätze werden unter Sperre der Kampagnenzeile vergeben und sperrend gezählt (MariaDB `FOR UPDATE`, fester Sperrablauf Kampagne → Teilnehmer; Gleichzeitigkeitstest in der Suite). Manuelle Anmeldung, API, Kampagnenablauf und Workflow beachten die Kapazität (`Campaigns::changeStatus`); bei Absage, Abmeldung oder mehr Plätzen rückt die Warteliste nach (N2/N5). SQLite (nur Entwicklung) kann bei gleichzeitigen Anmeldungen „database is locked“ melden (N6, offen).
- Anhänge und Werte eigener Felder verweisen polymorph (`resource`, `record_id`) auf ihren Datensatz. Ein zusammengesetzter Fremdschlüssel ist dafür nicht möglich; die Mandantentrennung sichern `tenant_id` in jeder Abfrage und die Rechteprüfung am Elterndatensatz (Abweichung von Regel 1, bewusst).
- Einzelmail aus dem CRM (persönliche Geschäftskorrespondenz, keine Werbung): kein Versand bei Sperrvermerk, Widerruf, abgelehnter Einwilligung oder Adresse auf der Sperrliste; höchstens 50 je Person und Stunde (P2). Zuständigkeitsprüfung nur bei geänderter Verantwortlicher oder geändertem Team (P1). Schwärzen nur ganzer Wörter, Namensteile ab 4 Zeichen (P3).
- Online-Annahme speichert als Nachweis die SHA-256-Prüfsumme des angezeigten Angebots, die gekürzte IP (IPv4 /24, IPv6 /48) und die Browserkennung in Verlauf und Änderungsprotokoll (N7).
- Fachabnahme 2 (93 %): Kosten je Lead zählen überführte Leads einmal; ein versendetes Angebot setzt den Wert der offenen Chance (Prognose), die Annahme bestätigt ihn; manueller Lebenszyklus-Wechsel löst Workflows aus; Ticket-Zuständigkeit mit Team-Sichtbereich nur im eigenen Team; Aufträge in der Suche; „Frist überschritten“ zählt auch verletzte Erstreaktionsfristen; Angebote in der DSGVO-Auskunft; API liefert den Mandantennamen.
- Eigene Felder in Zielgruppen (`cf.<schlüssel>`, Schlüssel als Parameter) und im CSV-Export; Dubletten auch über gleichen Vor- und Nachnamen (Liste und Warnung beim Anlegen); Rundum-Verteilung neuer Leads je Bereich an das Standard-Team nach Auslastung; Kundenwert zählt bei Verträgen aus Aufträgen die erste Laufzeit nicht zusätzlich zum Auftragswert.
- Eigene Felder (Kontakte, Leads) als Gruppierung im Berichtsbaukasten.
- Offen als Folgeaufgaben: Rundung bei Rabatt (L5, 1 Cent), Kampagnenteilnahmen beim Zusammenführen und Hierarchiezyklen über die API (L6), Angebotslink im Klartext in der Versandwarteschlange (L10), Rechtedeklaration an den Routen `files`/`export`/`custom`/`duplicates` (L10), Speicherquote je Mandant (L11), Rechtekorrektur der Migration für angepasste Mandantenrollen (L12).

## E-025 · 17.12.2026 · angenommen · Ticketstatus per persönlichem Link und Kalender-Abo statt Kundenkonto und Zwei-Wege-Abgleich
Kundenportal ohne eigenes Konto: Jede Antwortmail enthält einen persönlichen Link (`/ticket/{token}`, 90 Tage, nur SHA-256 gespeichert, mit jeder Antwort erneuert) zu Status, Verlauf ohne interne Notizen und Antwortformular (CSRF, Ratenbegrenzung). Kalender: persönliches ICS-Abo der eigenen offenen Aufgaben, Anrufe und Termine (`/cal/{token}.ics`, nur SHA-256, jederzeit neu erzeugbar oder beendbar, nur Betreff, Zeit und Firma). Gründe: keine Laufzeitabhängigkeiten (E-002), keine OAuth-Anbindung an Kalenderanbieter, geringe Angriffsfläche. Ausbaupfad: Kundenkonto mit Ticketliste; Zwei-Wege-Abgleich über CalDAV/Graph.
Nachtrag (Prüfung Q1–Q11): Tickets werden nur zusammengeführt, wenn sie von derselben Person stammen (Kontakt oder Adresse); das geschlossene Ticket verliert seinen Portal-Link. Ohne Zuständige benachrichtigt eine Kundennachricht die verantwortliche Person. Sperre oder Entfernen einer Mitgliedschaft beendet das Kalender-Abo, ebenso eine erneute Einladung. Offen: ICS-Zeilenfaltung nach RFC 5545 (Q6), Kalender-Abo über `scopeSql` (Q7, heute gleichwertig), Ratenbegrenzung je Abo statt je IP (Q8), Ablaufdatum für Kalender-Links.

## E-026 · 17.12.2026 · angenommen · Öffnungsrate als Opt-in je Mandant (löst E-017 ab)
Auf Martins Entscheidung wird die Öffnungsrate gemessen, aber nur, wenn der Mandant sie in den Einstellungen einschaltet (Standard: aus). Gemessen werden nur Werbe-Mails, die über die Einwilligungsprüfung gehen; Service-, Ticket-, Angebots- und Systemmails nie. Gemessene Mails gehen als `multipart/alternative` hinaus: Textteil unverändert, HTML-Teil aus dem escapten Text mit einem 1×1-Bild `/o/{token}.gif` (Zufallstoken der Nachricht, keine personenbezogenen Daten in der Adresse). Der Abruf setzt `opened_at` einmalig und schreibt das Ereignis `open` am Kampagnenteilnehmer; unbekannte Token liefern ebenfalls das Bild, ohne etwas zu zählen (kein Orakel). Antwort mit `no-store`, `no-referrer`. Die Öffnungsrate wird nur über Mails mit eingeschalteter Messung berechnet und als Näherungswert gekennzeichnet (Vorabladen und Bildsperren der Mailprogramme). Rechtsgrundlage ist die Einwilligung: Der Einwilligungstext des Mandanten muss die Messung nennen – Hinweis in der Einstellung und in `docs/datenschutz.md`. Datenauskunft enthält `opened_at`.

## E-027 · 17.12.2026 · angenommen · Betriebsaufrufe ohne Kommandozeile (Shared Hosting)
ALL-INKL bietet kein SSH, und Cronjobs rufen nur eine Webadresse per GET auf. Deshalb gibt es zwei Betriebsaufrufe, die nur mit einem Betriebsschlüssel aus `config/app.local.php` (`ops.key`, mindestens 32 Zeichen) arbeiten; ohne Schlüssel liefern sie 404 (fail closed):
- `GET /_ops/tick?key=…` führt `tick` aus. **Ausnahme von Regel 5** (keine Zustandsänderung per GET), weil der Cron-Dienst nur GET kann. Der Aufruf ist idempotent und über die Sperre in `locks` gegen Parallelität geschützt. Der Schlüssel steht in der Adresse und damit im Zugriffsprotokoll des eigenen Webspace; das ist hingenommen, weil nur der Kontoinhaber dieses Protokoll sieht.
- `GET /_ops/migrate` zeigt ausstehende Migrationen; `POST /_ops/migrate` führt sie aus – Schlüssel im Formular (nicht in der Adresse), CSRF wie überall.
Vergleich zeitkonstant über SHA-256, Ratenbegrenzung 20 Aufrufe je 10 Minuten und IP, Antworten `no-store`. Beide Aufrufe laufen auch im Wartungsmodus. Außerdem erkennt CRMini HTTPS hinter dem TLS-Proxy des Hosters (`X-Forwarded-Proto`, `REQUEST_SCHEME`, Port 443), sonst entsteht in `prod` eine Umleitungsschleife; die Erkennung wirkt nur auf die Umleitung, Cookies bleiben in `prod` immer `secure`. Und `public/.htaccess` gibt das Webroot ausdrücklich frei, weil Apache das sperrende `.htaccess` des Elternordners sonst auch dort anwendet.

## E-028 · 17.12.2026 · angenommen · Anleitung mit kontextbezogener Hilfe („Kapitän“)
Die Benutzer- und Admin-Anleitung liegt als Markdown in `help/*.md` (Teil des Release-Pakets) und wird von einem eigenen, sicheren Umsetzer (`App\Help\Markdown`, kein Roh-HTML, Links nur relativ, als Anker oder https) dargestellt. Jede Seite der App trägt einen Hilfe-Knopf mit dem Maskottchen „Kapitän“ (eigene Zeichnung); er öffnet ein Hilfefenster direkt neben dem zuletzt aktiven Feld (auch per F1), zeigt die Erklärung zu genau diesem Feld und zur Seite und bietet eine Volltextsuche. Ohne JavaScript führt der Knopf zur Anleitung. Zuordnung über die Seitenvorlage (`View` reicht den Vorlagennamen an das Layout) und den Feldnamen; gemeinsame Bausteine (Verlauf, Zuständigkeit, Dateien …) gelten seitenübergreifend.
Die Anleitung ist **öffentlich lesbar** (`/anleitung`, auch auf der Anmeldeseite hilfreich), weil sie keine Mandantendaten enthält; Suche und Kontextabfrage sind ratenbegrenzt. Auf Kundenseiten (Webformular, Ticketlink, Angebot) erscheint kein Hilfe-Knopf. Ein Test stellt sicher, dass jedes sichtbare Formularfeld und jede Seite eine Hilfe hat und alle Workflow-Auslöser, -Aktionen und Verwaltungsrechte beschrieben sind – neue Felder ohne Hilfe lassen den Test scheitern.

## E-029 · 17.12.2026 · angenommen · Lockereres Standard-Design und 15 Farbsets je Mandant
Auf Martins Wunsch wirkt die Oberfläche lockerer und farbiger: größere Radien (8/14 px), sehr weicher Kartenschatten, farbige Seitenleiste, Kennzahlen als farbige Kacheln, Akzentlinie unter Seitentiteln, getönte Tabellenköpfe und Pipeline-Spalten. Das ändert die Regel „Schatten nur für Overlays“ in DESIGN.md (jetzt: weicher Kartenschatten erlaubt). Farben kommen aus einem von 15 Farbsets (Hafenblau als Standard, Petrol, Leuchtturm, Seegras, Sonnenuntergang, Flieder, Koralle, Nordsee, Sandstrand, Tiefsee, Kiefer, Abendrot, Lagune, Bernstein, Graphit), das die Mandantenadministration (`tenant.admin`) unter Einstellungen wählt; gespeichert als Mandanteneinstellung `color_set`, ausgegeben als `data-theme` am `<html>`-Element, unbekannte Werte fallen auf den Standard zurück. Jedes Set belegt nur dokumentierte Variablen; ein Test prüft alle Textkontraste (≥ 4,5:1). Keine Inline-Styles (CSP `style-src 'self'`), die Vorschaufarben stehen im Stylesheet. Die Zweitfarbe ist nur dekorativ und trägt keine Information.

## E-030 · 17.12.2026 · angenommen · Agenten-API mit eigenen Agenten-Schlüsseln
Auf Martins Wunsch sollen KI-Agenten Leads, Unternehmen und Kontakte anlegen und ändern sowie Notizen und Aufgaben dazu erfassen und bearbeiten. Statt einer zweiten Schnittstelle nutzt die Agenten-API die vorhandene JSON-API v1 und denselben Schreibweg wie die App (`SyncService::push`: Positivliste, Rechte, Statusregeln, Workflows, Versionen).
- **Agenten-Schlüssel** (`api_tokens.kind = 'agent'`): erstellt jede Person selbst unter „Apps & Geräte“, ohne Passwort im Agenten. Gültigkeit 30/90/180/365 Tage, Rechte *nur lesen* oder *lesen und schreiben*, *löschen* zusätzlich und standardmäßig aus. Höchstens 10 aktive je Person. Nur SHA-256 gespeichert, Klartext einmal angezeigt, jederzeit widerrufbar; Sperre oder Entfernen der Mitgliedschaft wirkt sofort (Rechte je Anfrage neu).
- **Deny by default:** Routen sind nur mit `agent => true` für Agenten-Schlüssel offen (`me`, `meta`, Abmelden, Listen/Lesen/Schreiben, Notizen, Aufgaben). Zusätzlich nur die Ressourcen `company`, `contact`, `lead`, `activity`; Abgleich, Berichte, Chancen, Angebote, Tickets, Kampagnen und Lead-Überführung → 403. Der Schlüssel kann nie mehr als die Person: gleicher Sichtbereich (`scopeSql`), gleiche Rollenrechte.
- **Notizen und Aufgaben** sind Aktivitäten (`type = note|task`) mit eigenen Pfaden (`/api/v1/notes`, `/api/v1/tasks`, verschachtelt `/api/v1/{leads|companies|contacts}/{id}/{notes|tasks|activities}`, `/tasks/{id}/complete|reopen`). Der Typ kommt aus dem Pfad und lässt sich dort nicht ändern.
- **Für Agenten:** exakte Filter (`email`, `status`, Verweise als UUID, `open`, `due_before`, `updated_since`) zur Dublettensuche; `Idempotency-Key` (je Schlüssel) gegen Doppelanlagen bei Wiederholungen; `If-Match` gegen Überschreiben; maschinenlesbare Beschreibung `GET /api/v1/openapi.json` (öffentlich, ohne Mandantendaten, aus `Registry` erzeugt).
- **Nachvollziehbarkeit und Last:** jede Änderung per Agenten-Schlüssel steht im Änderungsprotokoll (`api.agent_create|update|delete`, mit Schlüsselname); Ratenbegrenzung 600 Anfragen je 5 Minuten und Schlüssel (429).
Abwägung: Ein MCP-Server oder OAuth-Anbindung wären für manche Agenten bequemer, brauchen aber mehr Angriffsfläche bzw. Abhängigkeiten (E-002). Ausbaupfad: schlanker MCP-Endpunkt auf derselben Grundlage; Übersicht aller Agenten-Schlüssel für die Mandantenadministration; Freigabe weiterer Ressourcen (z. B. Chancen) je Schlüssel.

## E-031 · 17.12.2026 · angenommen · Betreiberkonto ohne Kommandozeile freischalten
Auf ALL-INKL gibt es kein SSH, `operator:create` ist dort nicht aufrufbar; ohne Betreiberkonto liefert `/platform` 404 und es lassen sich keine Mandanten anlegen. Deshalb gibt es einen dritten Betriebsaufruf nach dem Muster von E-027: `GET /_ops/operator` zeigt ein Formular, `POST /_ops/operator` (Betriebsschlüssel im Formular, CSRF, gleiche Ratenbegrenzung, zeitkonstanter Vergleich, ohne Schlüssel 404) setzt `is_operator = 1` für ein **bestehendes, aktives** Konto. Es legt kein Konto an und setzt kein Passwort – Konten entstehen weiter nur über Einladungen. Jede Freischaltung steht in `platform_audit` (`operator.grant`, Akteur leer, Konto-ID und Weg in `meta`). Entziehen bleibt bewusst außen vor (kein Bedarf, kleinere Angriffsfläche). Wer den Betriebsschlüssel hat, kann damit Plattformrechte vergeben, aber keine CRM-Daten lesen (Betreiber ohne Mitgliedschaft sehen keine Mandantendaten); der Schlüssel gehört deshalb wie bisher nur in `config/app.local.php`.


## E-032 · 17.12.2026 · angenommen · Webformulare auf fremden Websites einbinden (Ausnahme von Regel 5 für `POST /f/{token}`)
Auf Martins Wunsch lassen sich Webformulare auf der eigenen Website einbinden. Unter „Auf Website einbinden“ (`GET /t/{tenant}/forms/{id}/embed`, Recht `marketing.admin`, nur Lesen) wählt man die Art und die Höchstbreite und kopiert den HTML-Code:
- **Reines HTML ohne Gestaltung** (übernimmt Schrift und Farben der Website), **HTML mit schlichter Gestaltung** (Inline-Stile) oder **iframe** (`/f/{token}?embed=1`, schlanke CRMini-Seite ohne Kopf). Breite: Zahl mit `px`, `%`, `rem`, `em` (sonst 100 %), iframe-Höhe 200–3000 px. Alle Werte im Code sind escaped, der Code enthält keine Skripte.
- **Ausnahme von Regel 5:** `POST /f/{token}` prüft kein CSRF-Token (Routenoption `csrf => false`), weil ein auf einer fremden Seite kopiertes Formular keine CRMini-Sitzung hat und Drittanbieter-Cookies im iframe gesperrt sind. CSRF schützt angemeldete Sitzungen; diese Route nutzt keine Anmeldung und ändert nur das, was die absendende Person selbst einträgt. Missbrauch begrenzen wie bisher Fangfeld, Ratenbegrenzung (10 je 10 Minuten und IP) und bei Leads das Double-Opt-In (Lead und Einwilligung erst nach Klick in der Mail). Alle anderen POST-Routen prüfen CSRF weiter.
- **Einbettung:** Nur die Formularseite (`/f/{token}`, GET und POST) erlaubt `frame-ancestors *`; alle anderen Seiten bleiben bei `'none'`. Klickbetrug ist dort kaum lohnend, weil die Person ihre eigenen Angaben einträgt und Leads zusätzlich per Mail bestätigt werden.
- **Vorschau** im CRM als eigenes Dokument (`…/embed/preview`) mit `form-action 'none'`, im Rahmen mit `sandbox`: dort lässt sich nichts absenden.
Ausbaupfad: Liste erlaubter Website-Domains je Formular (Prüfung von `Origin`), Weiterleitung auf eine eigene Danke-Seite, automatische iframe-Höhe per `postMessage`.

## E-033 · 17.12.2026 · angenommen · Eigenes Logo oben links
Auf Martins Wunsch lädt die Mandantenadministration (`tenant.admin`) unter *Einstellungen → Eigenes Logo* ein Logo hoch (SVG, PNG, JPG, GIF, WebP, höchstens 1 MB); der Betreiber setzt unter *Plattformbetrieb* ein Standardlogo für Seiten ohne Mandant.
- **Anzeige:** oben links in `layout.php` und `layout-plain.php` (damit auch Fehlerseiten, Anmeldung, öffentliche Formulare, Kundenportal, öffentliche Hilfe) und auf Angebotsdokumenten. Nicht im iframe-Layout (`layout-embed.php`), das auf fremden Websites steckt. Ohne Logo bleibt der Schriftzug „CRMini“.
- **Mandantengrenze:** Seiten eines Mandanten zeigen nur dessen eigenes Logo, nie das Standardlogo. Fehlerseiten ohne Mandantenkontext zeigen das Logo des zuletzt genutzten Mandanten der angemeldeten Person (nur bei aktiver Mitgliedschaft), sonst das Standardlogo.
- **Ablage und Auslieferung:** außerhalb des Webroots unter `storage/logos/<40 Hex-Zeichen>.<Endung>`, Schlüssel in `tenant_settings.logo` bzw. `storage/logos/platform.key` (keine Migration). `GET /logo/{schlüssel}` ohne Anmeldung (Logos sind öffentlich sichtbar, Schlüssel nicht erratbar und bei jedem Hochladen neu), mit `nosniff`, `Content-Security-Policy: default-src 'none'; sandbox` und langer Cache-Dauer; auch im Wartungsmodus erreichbar. Ersetzte Logos werden gelöscht.
- **Prüfung:** Endung, Dateisignatur und `getimagesize` für Rastergrafiken; SVG nur ohne `script`, `foreignObject`, `iframe`/`embed`/`object`, Ereignis-Attribute, `javascript:`, Entitäten und Verweise auf andere Dateien. Die `img`-Einbindung führt in SVG ohnehin keine Skripte aus; die Prüfung schützt den direkten Aufruf zusätzlich zur Sandbox.

