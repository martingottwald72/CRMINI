# CRMini für Mac, iPhone und iPad

Native SwiftUI-App (eine Codebasis für macOS 14+, iOS 17+, iPadOS 17+), offline-fähig, synchronisiert über die JSON-API mit der Web-Version.

## Öffnen und starten

1. Xcode 26 oder neuer installieren (App-Store-Uploads verlangen seit 28.04.2026 Xcode 26).
2. `apple/CRMini.xcodeproj` öffnen (das Paket `CRMiniKit` wird automatisch eingebunden).
3. Unter *Signing & Capabilities* das eigene Team wählen (Bundle-ID ggf. anpassen, Vorgabe `de.crmini.app`).
4. Ziel „My Mac“ oder einen iPhone-/iPad-Simulator wählen → ▶︎.
5. In der App Serveradresse (z. B. `http://127.0.0.1:8080` für den lokalen Entwicklungsserver oder `https://crm.ihre-firma.de`), E-Mail und Passwort eingeben.

Lokaler Server: `./bin/start-lokal.sh deine@adresse.de` im Projektordner (siehe Haupt-README) (App Transport Security erlaubt unverschlüsselte Verbindungen nur zu lokalen Adressen).

## Mac-App ohne Xcode herunterladen

GitHub baut die Mac-App bei jedem Lauf des Workflows „Apple-App“ (Universal: Apple Silicon und Intel, ad hoc signiert, App Sandbox).

1. Im Repository auf **Actions › Apple-App (macOS, iOS, iPadOS)** gehen. Für einen frischen Build: **Run workflow** (Branch `main`).
2. Den letzten grünen Lauf öffnen, unten unter *Artifacts* **CRMini-Mac-App** herunterladen (30 Tage verfügbar).
3. Darin liegen `CRMini-mac.zip`, `LIESMICH.txt` (Installation) und `SHA256.txt`.

Die App ist noch nicht notarisiert: beim ersten Start einmal unter *Systemeinstellungen › Datenschutz & Sicherheit* auf **Dennoch öffnen** klicken. Signierte und notarisierte Version für Kunden: Etappe 5 (Apple-Entwicklerkonto, Developer-ID-Zertifikat).

## Aufbau

| Ordner | Inhalt |
| --- | --- |
| `CRMiniKit/` | Swift-Paket ohne UI: API-Client, Sync-Engine (Push → Pull, Idempotenz, Konflikte), Modelle, Schlüsselbund, Formatierung – mit Tests (`swift test`) |
| `CRMini/App` | App-Einstieg, Sitzung/Abgleich (`AppState`) |
| `CRMini/Data` | SwiftData-Modelle (`CRMRecord`, Outbox `PendingChange`, `SyncMeta`), `Repository` (offline schreiben + `SyncStore`), Ressourcenbeschreibung |
| `CRMini/Views` | Übersicht, Listen, Details, Formulare, Pipeline-Board, Tickets, Kampagnen, Auswertungen (Swift Charts), Konflikte, Einstellungen |
| `Config/` | Info.plist (ATS), Entitlements (macOS-Sandbox, nur ausgehendes Netz) |
| `tools/make_xcodeproj.py` | erzeugt das Xcode-Projekt (synchronisierte Ordner – neue Dateien brauchen keine Projektänderung) |

## Apple-Vorgaben (Human Interface Guidelines, App Review)

- **Navigation:** `NavigationSplitView` (Seitenleiste/Liste/Detail; auf dem iPhone automatisch als Stapel), Suchfeld (`searchable`), Aktualisieren durch Ziehen, Wischaktionen, Kontextmenüs, Ziehen & Ablegen im Pipeline-Board.
- **Darstellung:** SF Symbols, Systemfarben und -schriften, Dark Mode, Dynamic Type, leere Zustände mit `ContentUnavailableView`, Bestätigungsdialoge bei destruktiven Aktionen.
- **Mac:** Menübefehl „Jetzt synchronisieren“ (⌘R), Neu (⌘N), Neues Fenster (⌥⌘N), Bearbeiten (⇧⌘E), Löschen (⌘⌫), Sichern (⌘S), eigenes Einstellungsfenster (⌘,).
- **Datenschutz:** Link zur Datenschutzerklärung des Servers (`/datenschutz`) in Einstellungen und Anmeldung (App Review 5.1.1(i)). Unabhängige Prüfung: [`APPLE-PRUEFUNG-UNABHAENGIG.md`](APPLE-PRUEFUNG-UNABHAENGIG.md).
- **Barrierefreiheit:** Beschriftungen für VoiceOver, zusammengefasste Zeilen, Hinweise an Bedienelementen.
- **Sicherheit & Datenschutz:** Token im Schlüsselbund (`AfterFirstUnlockThisDeviceOnly`), App Sandbox mit `network.client`, Hardened Runtime, App Transport Security, Privacy Manifest (`PrivacyInfo.xcprivacy`: kein Tracking, UserDefaults-Grund CA92.1), Exportkonformität (`ITSAppUsesNonExemptEncryption = NO`, nur Standard-HTTPS).
- **Lokalisierung:** Entwicklungssprache Deutsch, String Catalog vorbereitet.

## Offline & Synchronisation

Änderungen werden sofort lokal gespeichert (Outbox) und beim nächsten Abgleich übertragen – automatisch beim Start, beim Zurückkehren in die App, jede Minute und kurz nach jeder Änderung. Gleichzeitige Änderungen in Web und App erkennt der Server über Versionen; die App zeigt sie unter „Konflikte“ zur Entscheidung. Details: [`../docs/synchronisation.md`](../docs/synchronisation.md).

## Vor der Veröffentlichung im App Store

- Apple-Entwicklerkonto, Team-ID, endgültige Bundle-ID, App-Store-Connect-Eintrag
- App-Symbol final gestalten (Platzhalter liegt bei), Screenshots, Beschreibung, Datenschutzangaben (entsprechen dem Privacy Manifest)
- Test-Zugang für das App-Review (Testmandant „Tom Kyle“)
- TestFlight-Verteilung an das Team
