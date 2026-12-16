# Prüfliste: Apple Human Interface Guidelines und App Review Guidelines

Stand 16.12.2026. Jede Zeile nennt die Vorgabe, die Umsetzung in CRMini und den Nachweis. Quellen am Ende.

## Human Interface Guidelines (HIG)

| Vorgabe | Umsetzung | Nachweis |
| --- | --- | --- |
| Seitenleiste für die oberste Ebene, in einer geteilten Ansicht; bei mehr als zwei Ebenen eine Inhaltsliste zwischen Seitenleiste und Detail | `NavigationSplitView` mit Seitenleiste (Bereiche) → Liste → Detail; auf dem iPhone automatisch als Stapel | `Views/RootView.swift` |
| macOS: Seitenleiste ein-/ausblenden über das Menü „Darstellung“ | `SidebarCommands()` | `App/CRMiniApp.swift` |
| Standard-Tastaturkurzbefehle respektieren, eigene nur wo nötig | ⌘N Neu, ⌘S Sichern, ⌘, Einstellungen (System), eigene: ⌘R Synchronisieren, ⇧⌘E Bearbeiten (⌘E bleibt „Auswahl suchen“) | `RecordListView`, `RecordEditView`, `RecordDetailView`, `CRMiniCommands` |
| App-Einstellungen in einem eigenen Einstellungsbereich, auf dem Mac über ⌘, statt in der Symbolleiste | macOS: `Settings`-Szene; iOS: Einstellungen über die Seitenleiste | `CRMiniApp.swift`, `SettingsView.swift` |
| Systemsteuerelemente, SF Symbols, Systemfarben, Dark Mode, Dynamic Type | ausschließlich SwiftUI-Standardelemente (`Form`, `List`, `LabeledContent`, `Picker`, `Menu`), keine festen Farben außer Akzentfarbe aus dem Asset-Katalog | alle Views |
| Leere Zustände und Suche | `ContentUnavailableView`, `.searchable`, `ContentUnavailableView.search` | `RecordListView`, `ConflictsView`, `ReportsView` |
| Destruktive Aktionen bestätigen | `confirmationDialog` für Löschen und Abmelden | `RecordListView`, `SettingsView` |
| Direkte Manipulation | Wischaktionen, Kontextmenüs, Ziehen & Ablegen (Pipeline) | `RecordListView`, `PipelineBoardView` |
| Barrierefreiheit | Beschriftete Symbole, `accessibilityElement(children: .combine)`, Hinweise, keine Information nur über Farbe (Konflikt-/Upload-Symbol mit Label) | `RecordRow`, `DashboardView`, `SyncStatusButton` |
| Anmeldung mit Passwort-Autofill | `textContentType(.username/.password)` (iOS) | `LoginView.swift` |
| App-Symbol: iOS quadratisch (System maskiert), macOS abgerundetes Rechteck mit Rand | getrennte Symbolsätze | `Assets.xcassets/AppIcon.appiconset` (Platzhalter, finale Gestaltung offen) |

## App Review Guidelines und Pflichtangaben

| Vorgabe | Umsetzung |
| --- | --- |
| Datenschutzmanifest; Gründe für „Required Reason APIs“ (UserDefaults: CA92.1) | `PrivacyInfo.xcprivacy`: kein Tracking, keine Tracking-Domains, erhobene Daten (E-Mail, Inhalte) nur für App-Funktion, UserDefaults CA92.1 |
| 5.1.1(v) Kontolöschung in der App, **wenn die App Konten anlegt** | CRMini legt keine Konten an (Einladung durch die Mandanten-Administration, B2B). Die App bietet „Abmelden“ mit Löschen der lokalen Daten und Widerruf des Gerätezugangs; Kontolöschung erfolgt durch die Administration. Für die Einreichung in den Prüfhinweisen erläutern. |
| 2.1 Vollständigkeit / Demo-Zugang für das Review | Testmandant „Tom Kyle“ mit Beispieldaten; Zugangsdaten bei der Einreichung hinterlegen |
| App Sandbox (Mac App Store) | `com.apple.security.app-sandbox` + nur `network.client` |
| Hardened Runtime (Notarisierung) | `ENABLE_HARDENED_RUNTIME = YES` |
| App Transport Security | nur HTTPS; Ausnahme `NSAllowsLocalNetworking` für lokale Entwicklungsserver |
| Exportkonformität | `ITSAppUsesNonExemptEncryption = NO` (nur Standard-TLS des Systems) |
| Schlüsselbund für Zugangsdaten | `kSecAttrAccessibleAfterFirstUnlockThisDeviceOnly`; kein Passwort wird gespeichert |

## Was die CI tatsächlich nachweist

- Build macOS und iOS-Simulator ohne Fehler und ohne Compiler-Warnungen (Xcode 16, `apple.yml`).
- `CRMiniKit`-Tests (Synchronisation gegen simulierten Server).
- Ende-zu-Ende: `CRMiniKit` gegen den echten PHP-Server (Erstabgleich, Offline-Anlage, Konflikt, Löschen, Bericht).
- App-Start auf macOS und im iPhone-Simulator mit Anmeldung am echten Server, Offline-Anlage und Abgleich (Statusdatei als CI-Hinweis, Bildschirmfotos als Artefakt).

Nicht automatisiert geprüft: VoiceOver-Durchlauf, alle Bildschirmgrößen und das endgültige App-Review durch Apple – diese Punkte gehören zur Abnahme vor der Einreichung.

## Quellen

- HIG Sidebars: https://developer.apple.com/design/human-interface-guidelines/sidebars
- HIG Split views: https://developer.apple.com/design/human-interface-guidelines/split-views
- HIG Keyboards (Standard-Kurzbefehle): https://developer.apple.com/design/human-interface-guidelines/keyboards
- HIG Settings: https://developer.apple.com/design/human-interface-guidelines/settings
- App Review 5.1.1(v) Kontolöschung: https://developer.apple.com/help/app-review/guideline-reference/5-1-1-account-deletion
- Required Reason API (UserDefaults): https://developer.apple.com/documentation/bundleresources/privacy_manifest_files/describing_use_of_required_reason_api
