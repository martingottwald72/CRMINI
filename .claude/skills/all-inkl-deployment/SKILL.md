---
name: all-inkl-deployment
description: Release-Paket, Freigabe und Deployment per explizitem FTPS auf ALL-INKL ohne SSH. Verwenden nur bei Release-Vorbereitung und nach ausdrücklicher Freigabe.
---

# ALL-INKL-Deployment

**Zweck:** Reproduzierbare, freigegebene, atomare Releases. Details: `docs/deployment.md`, `docs/hosting-all-inkl.md`.

**Aktivierung:** „Release bauen“, „deployen“, erste Installation.

**Verbindliche Regeln**
- Kein Upload ohne schriftliche Freigabe von Martin für **genau** Artefakt (Pfad + SHA-256) und Ziel.
- Nur explizites FTPS, TLS ≥ 1.2, Zertifikat verifiziert, Kontroll- und Datenkanal verschlüsselt. Kein FTP, kein SFTP als Ausweichweg. Abbruch bei Abweichung.
- Upload nach `releases/<version>/`, Umschaltung durch Austausch von `current.txt` (Umbenennen). Nie Konfiguration überschreiben.
- Migration über Ops-Endpunkt mit Einmalschlüssel, danach Ops-Freischaltung entfernen.
- Zugangsdaten nur aus geschützter Quelle zur Laufzeit; nie ausgeben.

**Eingaben:** Version, Ziel, Freigabe. **Ergebnisse:** Deployment-Protokoll in `docs/pruefberichte/`.

**Abnahme**
- [ ] Prüfsumme vor Upload erneut geprüft
- [ ] Backup vor Migration
- [ ] Smoke-Test: Login, Version, `/storage` nicht erreichbar
- [ ] Rückweg dokumentiert
