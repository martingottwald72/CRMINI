# Bedrohungsmodell (STRIDE-orientiert)

| Bereich | Bedrohung | Maßnahme | Status |
| --- | --- | --- | --- |
| Anmeldung | Passwort-Raten, Credential Stuffing | Ratenbegrenzung je IP und je E-Mail (DB-Tabelle), einheitliche Fehlermeldung, `password_hash` (Argon2id, Fallback bcrypt), Mindestlänge 12 | umgesetzt |
| Anmeldung | Kontoaufzählung | gleiche Antwort/Laufzeit für unbekannte E-Mail (Dummy-Hash) | umgesetzt |
| Privilegierte Konten | Übernahme | MFA (TOTP) für Betreiber und Mandantenadmins vor Livebetrieb | geplant, Blocker für Echtbetrieb |
| Sitzungen | Fixation, Diebstahl | `session_regenerate_id` bei Login/Rechteänderung, Cookie `Secure`/`HttpOnly`/`SameSite=Lax`, Leerlauf 2 h, absolut 12 h, `session_epoch` | umgesetzt |
| Sitzungen | CSRF | Token je Sitzung, Prüfung auf allen POST außer dem öffentlichen Webformular `POST /f/{token}` (keine Anmeldung, Fangfeld, Ratenbegrenzung, Double-Opt-In; E-032), `SameSite` | umgesetzt |
| Mandanten | Zugriff auf fremden Mandanten über URL/ID | Mitgliedschaftsprüfung je Anfrage, zusammengesetzte FKs, `findInTenant`, 404 statt 403 | umgesetzt + Tests |
| Rollen | Rechteausweitung durch Mandantenadmin | Betreiberrechte nicht vergebbar; Rollen nur im eigenen Mandanten | umgesetzt |
| Einladungen | Token-Diebstahl/-Scanner | 32 Byte Zufall, nur Hash gespeichert, 72 h gültig, einmalig, GET zeigt nur Formular, Annahme per POST, an E-Mail + Mandant + Rolle gebunden | umgesetzt |
| Eingaben | SQL-Injection, XSS | Prepared Statements, `e()`-Escaping, strikte CSP ohne Inline-Script | umgesetzt |
| Dateien | Schadcode-Upload, Pfadmanipulation | Speicherung außerhalb Webroot, zufällige Namen, Typ-/Größenprüfung, Auslieferung nur nach Rechteprüfung mit `Content-Disposition: attachment` | geplant (Ausbau) |
| Importe | CSV-Bomben, Fremdverknüpfung | Größenlimit, Zeilenlimit, Vorschau, Zuordnung nur im aktiven Mandanten | geplant |
| Exporte | Formelinjektion, Datenabfluss | Präfix `'` für `= + - @ \t \r`, eigenes Recht, Audit mit Umfang | geplant |
| Workflows | Rechteumgehung, Schleifen | Positivliste, Rechteprüfung je Aktion, Tiefe ≤ 3, Idempotenz | geplant |
| Mandanten-CSS | Datenabfluss über `url()`, UI-Täuschung | `@import`/`url(`/`expression` blockiert, CSP `img-src 'self'`, nicht auf Login/Rücksetzweg | geplant |
| Betrieb | Offenliegende Konfiguration/Backups | alles außer `public/` außerhalb Webroot; `.htaccess`-Deny als zweite Linie | umgesetzt |
| Betrieb | Kompromittierter FTP-Zugang | FTPS-Unterzugang nur für CRM-Verzeichnis, Zugangsdaten nicht im Repo | Vorgabe |
| Betrieb | Fehlgeschlagener Upload | Release-Verzeichnisse + atomare Umschaltung | Konzept |
| API | Gestohlener oder zu mächtiger Agenten-Schlüssel | 32 Byte Zufall, nur Hash, einmal angezeigt, Ablauf ≤ 365 Tage, widerrufbar; nur freigegebene Endpunkte und vier Ressourcen, Löschen standardmäßig aus, Rechte der Person je Anfrage neu; Ratenbegrenzung; jede Änderung im Änderungsprotokoll (E-030) | umgesetzt + Tests |
| API | Prompt-Injection über CRM-Inhalte an Agenten | Agent sieht nur den Sichtbereich seiner Person und hat keine Versand-Endpunkte (keine Mail-, Kampagnen- oder Ticketantwort); vom Mandanten eingerichtete Workflows laufen wie bei Web-Eingaben; Doku empfiehlt Nur-lesen-Schlüssel für reine Auswertungen | umgesetzt |
| Plattform | Versehentliches oder böswilliges Löschen eines Mandanten | nur Betreiber, nur Test- oder gesperrte/gekündigte Mandanten, Kürzel eintippen + Betriebsschlüssel, Ratenbegrenzung, Sicherung vor dem Löschen (30 Tage), Transaktion mit Restkontrolle, Protokoll außerhalb des Mandanten (E-034) | umgesetzt + Tests |
| Logs | Datenleck über Logs | keine Tokens, Passwörter oder Inhaltsdaten; nur IDs/Aktionen | umgesetzt |
