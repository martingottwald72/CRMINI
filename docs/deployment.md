# Release, Freigabe und Deployment

> **Jedes Deployment beginnt mit Martins ausdrücklicher Freigabe eines konkreten, unveränderlichen Artefakts für eine benannte Zielumgebung. Vorher kein Upload, keine Änderung am Ziel.**

## 1. Artefakt bauen (lokal)

`php bin/console release:build 0.1.0` erzeugt `build/crmini-0.1.0.zip` + `build/crmini-0.1.0.manifest.json` (Dateiliste mit SHA-256 je Datei, Gesamtprüfsumme, Commit, Testergebnis). Ausgeschlossen: `config/*.local.php`, `storage/*`, `tests/`, `.git`, `.claude`, `docs/pruefberichte`.

## 2. Freigabevorlage

Artefaktpfad · SHA-256 · Version/Commit · Zielumgebung (z. B. „Prüfung: crm-test.<domain>“) · Zielpfad · Änderungsübersicht · Prüfergebnisse · Migrationen · Backup-Schritt · Rückweg.
Freigabe als Satz: „Freigabe für crmini-0.1.0.zip, SHA-256 …, Ziel Prüfung“. Jede Änderung an Artefakt oder Ziel → neue Freigabe.

## 3. Deployment (nach Freigabe)

1. Prüfsumme erneut prüfen; Abbruch bei Abweichung.
2. Zugangsdaten aus geschützter Quelle (Umgebungsvariable der Sitzung oder Passwortmanager durch Martin), nie ausgeben.
3. Verbindung: **explizites FTPS**, `--ssl-reqd --tlsv1.2`, Zertifikatsprüfung aktiv, Host/Port/Verzeichnis gegen KAS-Angaben. Abbruch bei TLS-/Zertifikats-/Zielabweichung. Kein FTP, kein SFTP.
4. Upload nach `releases/<version>/` (neues Verzeichnis, nichts wird überschrieben).
5. DB-Backup über Ops-Endpunkt (`/_ops/backup`, verschlüsselt mit libsodium in `storage/backups/`).
6. Wartungsmodus: `storage/ops/maintenance` anlegen.
7. Umschalten: `current.txt.new` hochladen, per RENAME ersetzen.
8. Migration: `POST /_ops/migrate` mit HMAC-Signatur (E-007).
9. Wartungsmodus aufheben, `storage/ops/enabled` löschen.
10. Smoke-Test über HTTPS: `/health` liefert Version, Login-Seite lädt, `/../storage/` und `/config/` liefern 403/404.
11. Protokoll nach `docs/pruefberichte/<datum>-deploy-<version>.md`.

**Rückweg:** `current.txt` auf vorherige Version, ggf. Backup zurückspielen (`/_ops/restore` mit Freigabe).

## 4. Erstes freigegebenes Deployment

Zusätzlich nach erfolgreichem Smoke-Test: `/_ops/seed` legt beide Startmandanten an (idempotent, gesperrt gegen Parallelität) und versendet zwei getrennte Einladungen an Martins bestätigte Adresse. Versandstatus je Mandant wird gemeldet („vom Mailserver angenommen“ / Fehler) – keine Zustellungsbehauptung.

Vorab zu klären: Anzeigename des Beratungshauses · Empfängeradresse · Absenderadresse/SMTP-Konto · Ziel-URL.

## Status

Build- und Seed-Logik vorhanden. Seit 0.6.1 (E-027): Cron über `GET /_ops/tick?key=…`, Migration über `/_ops/migrate` (Formular mit Betriebsschlüssel). Seit 0.7.2 (E-031): Betreiberkonto freischalten über `/_ops/operator` (Formular mit Betriebsschlüssel, nur bestehende aktive Konten). `release:deploy`, Backup/Restore über `/_ops/*` und automatische Umschaltung per `current.txt` sind **noch nicht implementiert**; die Erstinstallation auf ALL-INKL beschreibt die Installationsanleitung (SQL-Skript per phpMyAdmin).
