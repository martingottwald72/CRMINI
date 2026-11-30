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
