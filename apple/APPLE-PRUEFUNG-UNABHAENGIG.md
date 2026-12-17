# Unabhängige Prüfung: CRMini-App gegen Apple-Vorgaben

Stand 16.12.2026. Prüfer: unabhängige Qualitätsrolle (nicht an der Implementierung beteiligt).
Die Selbstprüfung `apple/APPLE-RICHTLINIEN.md` wurde **nicht als Beleg** verwendet, sondern selbst nachgeprüft (Abschnitt „Abgleich mit der Selbstprüfung“ unten).

**Grundlage:** Quelltext und Konfiguration unter `apple/` und `.github/workflows/apple.yml`, die Annotationen des letzten grünen CI-Laufs
(Check-Run 153581370190, Commit 4589de39) und die offiziellen Apple-Seiten (abgerufen 12.–16.12.2026, Links in der Tabelle).
Für diese Prüfung gab es keinen Mac, kein Xcode und kein Gerät. Alles, was dafür einen laufenden Build braucht, ist als „nicht prüfbar“ markiert.

Status: **erfüllt** · **teilweise** · **nicht erfüllt** · **nicht prüfbar** · **entfällt**

## 1. Upload, SDK, Build-Einstellungen

| Vorgabe (Quelle) | Befund im Code | Status | Empfehlung |
| --- | --- | --- | --- |
| Seit 28.04.2026 müssen Uploads mit Xcode 26 oder neuer und dem iOS/iPadOS-26-SDK gebaut sein ([Upcoming requirements](https://developer.apple.com/support/upcoming-requirements/), [SDK minimum requirements](https://developer.apple.com/news/upcoming-requirements/?id=04282026a)) | `.github/workflows/apple.yml:17,30` wählt ausdrücklich `Xcode_16*`. `tools/make_xcodeproj.py:192,195` und das Schema (`LastUpgradeVersion 1600`) sind auf Xcode 16 eingestellt. Ein Archiv aus dieser Konfiguration würde App Store Connect für iOS/iPadOS ablehnen. | **nicht erfüllt** (Upload-Blocker) | Die CI auf Xcode 26 umstellen (Runner-Image mit Xcode 26, z. B. `macos-26` bzw. `Xcode_26*`). Danach Build und Start erneut prüfen. Das Liquid-Glass-Erscheinungsbild des iOS-26-SDK sichten. |
| Mindest-Deployment iOS ≥ 13 (seit 09.09.2026, gleiche Quelle) | `make_xcodeproj.py:45` iOS 17.0, `:47` macOS 14.0, `CRMiniKit/Package.swift:8` gleich | erfüllt | – |
| 2.4.5(i) Mac App Store: App Sandbox ([Review Guidelines](https://developer.apple.com/app-store/review/guidelines/)) | `Config/CRMini-macOS.entitlements:6-9`: `app-sandbox` und nur `network.client`, nur im macOS-SDK eingebunden (`make_xcodeproj.py:63`) | erfüllt (Konfiguration) / **nicht prüfbar** (Laufzeit) | Die CI baut ohne Signatur (`tools/ci_build.sh:5` `CODE_SIGNING_ALLOWED=NO`). Dadurch sind Sandbox und Entitlements beim CI-Start **nicht aktiv**. Ein signierter Release-Build muss einmal in der Sandbox laufen (Anmeldung, Abgleich, Schlüsselbund). |
| Hardened Runtime (nur für Notarisierung bzw. Developer ID nötig, unschädlich) | `make_xcodeproj.py:67` `ENABLE_HARDENED_RUNTIME = YES` | erfüllt | – |
| Exportkonformität | `make_xcodeproj.py:72` `ITSAppUsesNonExemptEncryption = NO`. Es wird nur URLSession/TLS des Systems genutzt (`APIClient.swift:108`). | erfüllt | – |
| Release-Konfiguration wird gebaut und geprüft | Die CI baut nur `-configuration Debug` (`tools/ci_build.sh:4`). Release (`-O`, wholemodule) und Archivierung werden nie gebaut. | **nicht prüfbar** | Einen Schritt `xcodebuild archive` mit Release ergänzen (zumindest unsigniert). |

## 2. Datenschutz und Sicherheit

| Vorgabe (Quelle) | Befund im Code | Status | Empfehlung |
| --- | --- | --- | --- |
| 5.1.1(i): Link zur Datenschutzerklärung **in App Store Connect und in der App**, leicht erreichbar ([Review Guidelines](https://developer.apple.com/app-store/review/guidelines/)) | `CRMini/Views/SettingsView.swift:34-37` zeigt nur einen kurzen Hinweistext. Es gibt **keinen Link** zur Datenschutzerklärung, auch nicht in `LoginView`. | **nicht erfüllt** | Einen `Link("Datenschutzerklärung", destination: …)` in den Einstellungen und auf dem Anmeldebildschirm einbauen. Die URL ebenfalls in App Store Connect hinterlegen. |
| Privacy Manifest: kein Tracking, keine Tracking-Domains ([Privacy manifest files](https://developer.apple.com/documentation/bundleresources/privacy-manifest-files)) | `PrivacyInfo.xcprivacy:6-9`: `NSPrivacyTracking=false`, leere Domainliste. Im Code gibt es keine Drittanbieter-SDKs und keine Analytics. | erfüllt | – |
| Required-Reason-APIs vollständig angegeben ([Describing use of required reason API](https://developer.apple.com/documentation/bundleresources/describing-use-of-required-reason-api)) | Gefunden wurden nur UserDefaults (`AppState.swift:78`, `LoginView.swift:6-7` `@AppStorage`). Angegeben ist `CA92.1` (`PrivacyInfo.xcprivacy:37-47`). In App und CRMiniKit fand die Suche keine Dateizeitstempel-, Boot-Zeit-, Speicherplatz- oder Tastatur-APIs. | erfüllt | Bei neuen Abhängigkeiten erneut prüfen. Vor der Einreichung in Xcode „Generate Privacy Report“ ausführen (nicht prüfbar ohne Xcode). |
| Erhobene Datentypen vollständig: Fragt die App einen bestimmten Datentyp in einem Feld ab, muss er angegeben werden ([App Privacy Details](https://developer.apple.com/app-store/app-privacy-details/)) | Angegeben sind nur `EmailAddress` und `OtherUserContent` (`PrivacyInfo.xcprivacy:10-36`). Die App fragt aber strukturiert Vorname/Nachname (`CRMini/Data/ResourceSchema.swift:157-158`) und Telefon (`:73,162`) ab und überträgt sie an den Server. Hinzu kommen die serverseitige Nutzerkennung und der Gerätename (`AppState.swift:108`, `deviceName` `:213-219`). | **teilweise** | `NSPrivacyCollectedDataTypeName`, `…PhoneNumber` und `…UserID` ergänzen, prüfen, ob Ort/Adresse und `…OtherUserContactInfo` dazugehören, und die Datenschutzangaben in App Store Connect gleich halten. |
| 5.1.1(v): Kontolöschung in der App, **wenn die App Konten anlegt** ([Review Guidelines](https://developer.apple.com/app-store/review/guidelines/)) | Die App kann sich nur anmelden (`APIClient.swift:51-58` `auth/token`). Es gibt keinen Registrierungsweg. Abmelden widerruft den Gerätezugang und löscht lokale Daten (`AppState.swift:127-140`). | entfällt | In den Prüfhinweisen zum Review erklären, dass Konten nur die Mandanten-Administration anlegt. |
| 2.1(a): Demo-Konto mitliefern, Backend während des Reviews erreichbar ([Review Guidelines](https://developer.apple.com/app-store/review/guidelines/)) | Die App ist ohne Anmeldung an einen Server nicht nutzbar (`RootView.swift:40-44`). Im Repo ist nicht festgelegt, welcher öffentlich erreichbare HTTPS-Server mit Demo-Mandant für das Review bereitsteht. | **nicht prüfbar** | Einen öffentlichen HTTPS-Testserver mit synthetischem Testmandanten bereitstellen und Serveradresse, E-Mail und Passwort in den Review-Hinweisen von App Store Connect hinterlegen (nicht im Repo). |
| 3.1.3(c) Enterprise Services: Verkauf nur an Organisationen, In-App-Kauf nicht nötig | Die App enthält keine Kauf- oder Preis-Links. | erfüllt | Keine externen Kauf-Links in die App aufnehmen. |
| ATS: keine pauschale Ausnahme; nur bestimmte Ausnahmen brauchen eine Begründung ([Preventing insecure network connections](https://developer.apple.com/documentation/security/preventing-insecure-network-connections)) | `Config/Info.plist:6-10` nur `NSAllowsLocalNetworking`. Dieser Schlüssel steht nicht auf der Liste der begründungspflichtigen Ausnahmen. Es gibt kein `NSAllowsArbitraryLoads`. | erfüllt | Optional nur in Debug-Builds setzen, weil Release keine lokalen Server braucht. |
| Schlüsselbund: auf macOS `kSecUseDataProtectionKeychain = true`, damit `kSecAttrAccessible` greift ([kSecUseDataProtectionKeychain](https://developer.apple.com/documentation/security/ksecusedataprotectionkeychain)) | `CRMiniKit/Sources/CRMiniKit/Keychain.swift:9-19` setzt `AfterFirstUnlockThisDeviceOnly` (`:14`), aber **ohne** `kSecUseDataProtectionKeychain`. Auf macOS landet das Token dadurch im alten dateibasierten Schlüsselbund und die Zugriffsklasse bleibt wirkungslos. Laut Apple ist der Schlüssel „highly recommended“. Außerdem verschluckt `AppState.swift:110-113` einen Speicherfehler ohne Hinweis. | **teilweise** | `kSecUseDataProtectionKeychain: true` in `set`, `get` und `delete` ergänzen (auf iOS ohne Wirkung, also unschädlich). Wenn das Speichern fehlschlägt, einen Hinweis zeigen („Anmeldung gilt nur bis zum Beenden“). Danach in einem signierten Sandbox-Build testen. |
| Test-Zugänge nicht im Release | Die automatische Anmeldung per Umgebungsvariable ist mit `#if DEBUG` geschützt (`AppState.swift:41-43,46-74`). | erfüllt | – |

## 3. Human Interface Guidelines: Struktur, Menüs, Tastatur

| Vorgabe (Quelle) | Befund im Code | Status | Empfehlung |
| --- | --- | --- | --- |
| Seitenleiste in einer geteilten Ansicht ([Sidebars](https://developer.apple.com/design/human-interface-guidelines/sidebars)) | `RootView.swift:68` `NavigationSplitView` aus Seitenleiste, Inhalt und Detail, `SidebarCommands()` (`CRMiniApp.swift:30`) | erfüllt | – |
| Symbolleiste mit Systemplatzierungen | `.toolbar` mit `.primaryAction`, `.cancellationAction` und `.confirmationAction` (`RecordListView.swift:115`, `RecordEditView.swift:36-37`) | erfüllt | – |
| Standardkürzel nicht umwidmen bzw. nicht doppelt belegen, ⌘N = „neues Dokument“ ([Keyboards](https://developer.apple.com/design/human-interface-guidelines/keyboards)) | `RecordListView.swift:117` legt ⌘N auf „Neu“ (neuer Datensatz). Die `WindowGroup` (`CRMiniApp.swift:24`) erzeugt auf dem Mac zusätzlich den Systembefehl „Neues Fenster“ mit ⌘N, denn `CRMiniCommands` hängt nur **hinter** `.newItem` an (`CRMiniApp.swift:49`) und ersetzt den Befehl nicht. Damit ist ⌘N doppelt belegt, und welche Aktion ausgelöst wird, ist nicht festgelegt. | **nicht erfüllt** (auf dem Mac zu bestätigen) | Entweder `CommandGroup(replacing: .newItem)` mit „Neuer Eintrag ⌘N“ und „Neues Fenster ⌥⌘N“, oder für „Neu“ ein anderes Kürzel. |
| ⌘E = „Auswahl suchen“ nicht belegen; ⌘S und ⌘, wie üblich | `RecordDetailView.swift:65` nutzt ⇧⌘E, `RecordEditView.swift:37` ⌘S „Sichern“. ⌘, kommt über die `Settings`-Szene. | erfüllt | – |
| Eigene Kürzel nur für häufige Befehle | `CRMiniApp.swift:53` ⌘R „Jetzt synchronisieren“. ⌘R steht nicht in Apples Standardliste und ist also zulässig. Der Befehl steht im Menü „Ablage“. | erfüllt | Kann wie „Neu laden“ in anderen Apps auch ins Menü „Darstellung“. |
| macOS-Einstellungen: Eintrag im App-Menü, ⌘,; Fenstertitel „*App-Name* Einstellungen“ bei nur einem Bereich ([Settings](https://developer.apple.com/design/human-interface-guidelines/settings)) | `Settings`-Szene vorhanden (`CRMiniApp.swift:34-39`). Der Titel ist aber `"Einstellungen"` (`SettingsView.swift:40`). | **teilweise** | Auf macOS den Titel „CRMini-Einstellungen“ verwenden oder den Systemtitel nicht überschreiben. |
| iOS/iPadOS: Einstellungen in der App erreichbar | `RootView.swift:86-93` Zahnrad-Link in der Seitenleiste | erfüllt | – |
| Leere Zustände, Suche, Bestätigung destruktiver Aktionen | `ContentUnavailableView` (`RecordListView.swift:101-107`, `ConflictsView.swift`), `.searchable`, `confirmationDialog` (`RecordListView.swift:126`, `SettingsView.swift:41`) | erfüllt | – |

## 4. Barrierefreiheit, Dynamic Type, Dark Mode

| Vorgabe (Quelle) | Befund im Code | Status | Empfehlung |
| --- | --- | --- | --- |
| Systemfarben bevorzugen, Dark Mode ([Accessibility](https://developer.apple.com/design/human-interface-guidelines/accessibility), [Dark Mode](https://developer.apple.com/design/human-interface-guidelines/dark-mode)) | Nur semantische und Systemfarben (`.secondary`, `.red`, `.orange`, `.green`, `.tint`), dazu die AccentColor mit Dunkelvariante (`Assets.xcassets/AccentColor.colorset`). Es gibt keine RGB-Werte im Code. Eigene Flächen nutzen `Color.secondary.opacity(…)` (`DashboardView.swift:85`, `PipelineBoardView.swift:70`). | erfüllt / Kontrast **nicht prüfbar** | Kontrast in Hell, Dunkel und „Kontrast erhöhen“ mit dem Accessibility Inspector prüfen. |
| Größere Schrift unterstützen, keine festen Größen ([Accessibility](https://developer.apple.com/design/human-interface-guidelines/accessibility)) | Durchgehend Textstile (`.body`, `.caption`, `.title2`), kein `.system(size:)`. Feste Maße gibt es aber an mehreren Stellen: Symbolbreite 22 pt (`RecordListView.swift:149`), Pipeline-Spalten 230 pt (`PipelineBoardView.swift:67`), Kachel-Mindestbreite 150 pt (`DashboardView.swift:33`). | **teilweise** | `@ScaledMetric` für die Maße verwenden. Mit Bedienungshilfen-Schriftgrößen (AX1–AX5) testen. |
| VoiceOver-Beschriftungen | Statussymbole sind beschriftet (`RecordListView.swift:167,169`), Zeilen und Kacheln zusammengefasst (`:173`, `DashboardView.swift:88-89`), der Abgleich-Knopf hat einen Hinweis (`RootView.swift:148`), die Datumslöschung ist beschriftet (`RecordEditView.swift:199`). Das Konfliktsymbol in `ConflictsView.swift:17` ist nicht ausgeblendet. Das zweite Diagramm (`ReportsView.swift:68`) hat kein Label. | **teilweise** | Das Konfliktsymbol mit `.accessibilityHidden(true)` ausblenden und dem Prognose-Diagramm ein Label geben. Einen VoiceOver-Durchgang machen (nicht prüfbar). |
| Alternativen zu Gesten anbieten ([Accessibility](https://developer.apple.com/design/human-interface-guidelines/accessibility), „Offer alternatives to gestures“) | Löschen geht nur per Wischen oder Kontextmenü (`RecordListView.swift:79-97`). In der Detailansicht gibt es keinen Löschknopf und in der Liste keinen Bearbeitungsmodus. Die Pipeline bietet zum Ziehen das Kontextmenü als Alternative (`PipelineBoardView.swift:58-63`). | **teilweise** | Einen sichtbaren Lösch-Knopf in der Detailansicht ergänzen (mit Bestätigung). In der Pipeline zusätzlich `.accessibilityActions` für „In Phase … verschieben“ anbieten. |
| Keine Information nur über Farbe | „Überfällig“ wird nur durch rote Datumsfarbe angezeigt (`RecordListView.swift:163`). | **teilweise** | Zusätzlich ein Symbol oder ein Text bzw. VoiceOver-Label „überfällig“. |
| Full Keyboard Access, Bedienelemente mindestens 28 × 28 pt (iOS) bzw. 20 × 20 pt (macOS) | Fast ausschließlich Standard-Steuerelemente | **nicht prüfbar** | Auf Gerät oder Mac testen. |

## 5. App-Symbol und Lokalisierung

| Vorgabe (Quelle) | Befund im Code | Status | Empfehlung |
| --- | --- | --- | --- |
| iOS/iPadOS/macOS: quadratische, **unmaskierte** Vorlage 1024 × 1024, Maskierung übernimmt das System; Icon-Composer-Format empfohlen, PNG zulässig ([App icons](https://developer.apple.com/design/human-interface-guidelines/app-icons), Änderungen 08.06. und 28.10.2026) | iOS: `icon-1024.png` quadratisch, randlos, RGB ohne Alpha, korrekt. macOS: die PNGs `icon-mac-*` haben ein **vorgezeichnetes abgerundetes Rechteck mit Rand** (alter Big-Sur-Stil). Laut aktueller HIG sind auch macOS-Symbole quadratisch und werden vom System maskiert. Alle macOS-Größen sind vorhanden (`AppIcon.appiconset/Contents.json`). Eine Icon-Composer-Datei (`.icon`) fehlt. | **nicht erfüllt** (macOS-Symbol) | Ein gemeinsames Symbol in Icon Composer (Hintergrund und Vordergrundebenen) anlegen oder zumindest für macOS die gleiche quadratische, unmaskierte Vorlage wie für iOS verwenden. Das Ergebnis in macOS 26 prüfen. Die Selbstprüfung nennt das Symbol selbst einen „Platzhalter“. |
| String Catalog bzw. Lokalisierung ([Localization](https://developer.apple.com/documentation/xcode/localization)) | `LOCALIZATION_PREFERS_STRING_CATALOGS`/`SWIFT_EMIT_LOC_STRINGS` sind gesetzt und die Entwicklungsregion ist `de` (`make_xcodeproj.py:46,49,200`). `Localizable.xcstrings` ist aber **leer** (0 Einträge). Viele Texte laufen als `String` statt `LocalizedStringKey` (z. B. `RootView.swift:13-21`, `ResourceSchema`). Mengenangaben stehen als „Änderung(en)“ (`SettingsView.swift:20`, `DashboardView.swift:65`). | **teilweise** (für eine rein deutsche App kein Ablehnungsgrund) | Den Katalog in Xcode einmal befüllen lassen und Pluralvarianten nutzen. Ob das fertige Paket `de` als Sprache meldet (für die Sprachanzeige im App Store), am Archiv prüfen. |

## 6. Fehlertexte und Offline-Verhalten

| Vorgabe | Befund im Code | Status | Empfehlung |
| --- | --- | --- | --- |
| Verständliche Fehlermeldungen | Die meisten Meldungen sind deutsch und verständlich (`AppState.swift:162-168`, `LoginView.swift:94-96`, `ReportsView.swift:42-44`). An zwei Stellen geht aber `error.localizedDescription` ungefiltert an die Oberfläche (`RecordDetailView.swift:162,352`). Der Rückfall auf `HTTPURLResponse.localizedString` (`APIClient.swift:112`) liefert knappe Systemtexte. Eine `http://`-Adresse zu einem entfernten Server wird von ATS blockiert und landet beim Hinweis „Server nicht erreichbar“ (`AppState.swift:103`, `LoginView.swift:94`). | **teilweise** | Fehler einheitlich auf deutsche Texte abbilden. `http://` außerhalb lokaler Netze gleich bei der Eingabe mit „Nur HTTPS-Adressen“ ablehnen. |
| Offline-Betrieb | Lokale SwiftData-Speicherung, eine Warteschlange und der Hinweis „Offline – Änderungen werden gespeichert …“ (`AppState.swift:166-168`). Online-Funktionen melden sich verständlich ab (`ReportsView.swift:44`, `RecordDetailView.swift:358`). Die CI weist Anlage und Übertragung gegen den echten Server nach (Annotation `created_synced: yes`). | erfüllt | – |

## 7. Nicht prüfbar ohne Mac, Gerät oder App Store Connect

- Build und Start mit **Xcode 26 / iOS-26-SDK** (die CI läuft bisher mit Xcode 16), dazu das Liquid-Glass-Erscheinungsbild.
- **Signierter Sandbox-Lauf** auf macOS: Netzwerk, Schlüsselbund (Data Protection Keychain), SwiftData-Container. Die CI startet die App unsigniert, also ohne Sandbox.
- Ob `PrivacyInfo.xcprivacy` im Paket liegt und ob der „Privacy Report“ von Xcode stimmt.
- VoiceOver, Voice Control, Full Keyboard Access, Bedienungshilfen-Schriftgrößen, Kontrast in Hell, Dunkel und erhöhtem Kontrast, Bildschirmgrößen sowie Split View und Stage Manager auf dem iPad.
- Ob `NavigationLink` in der Detailspalte (`RecordDetailView.swift:240`) auf iPhone, iPad und Mac wie gewünscht schiebt (die Detailspalte hat keinen eigenen `NavigationStack`).
- Welche Aktion ⌘N auf dem Mac tatsächlich auslöst.
- Wie das macOS-Symbol unter macOS 26 dargestellt wird.
- **App Store Connect:** URL der Datenschutzerklärung, Support-URL, Datenschutzangaben (müssen zum Manifest passen), Altersfreigabe (neue Fragen seit 31.01.2026), Prüfhinweise mit Demo-Server und Zugang, optional die Accessibility Nutrition Labels, EU-Händlerstatus. Nichts davon liegt im Repo.
- Die eigentliche App-Prüfung durch Apple.

## Abgleich mit der Selbstprüfung (`APPLE-RICHTLINIEN.md`)

| Aussage der Selbstprüfung | Ergebnis der Nachprüfung |
| --- | --- |
| „⌘N Neu … Standard-Tastaturkurzbefehle respektieren“ | Nicht bestätigt: Das Kürzel kollidiert mit „Neues Fenster“ der `WindowGroup` auf dem Mac. |
| „keine festen Farben … Dynamic Type“ | Farben bestätigt. Bei Dynamic Type gibt es feste Maße (siehe 4). |
| „Barrierefreiheit … keine Information nur über Farbe“ | Teilweise: Die Überfällig-Markierung ist nur farbig. Zum Löschen gibt es keine Alternative ohne Geste. |
| „Datenschutzmanifest … erhobene Daten (E-Mail, Inhalte)“ | Unvollständig: Name, Telefonnummer und Nutzerkennung fehlen. |
| „Schlüsselbund … `AfterFirstUnlockThisDeviceOnly`“ | Gilt so nur auf iOS. Auf macOS fehlt `kSecUseDataProtectionKeychain`. |
| „App-Symbol: … macOS abgerundetes Rechteck mit Rand“ | Entspricht nicht mehr der aktuellen HIG (macOS-Symbole quadratisch, Maskierung durch das System). |
| „Build … (Xcode 16)“ | Bestätigt, aber seit 28.04.2026 für den Upload nicht mehr zulässig. |
| Datenschutzerklärung | Fehlt in der Selbstprüfung ganz, ebenso der Link in der App (5.1.1(i)). |
| Sandbox, ATS, Exportkonformität, Kontolöschung entfällt, Settings-Szene, SidebarCommands | Bestätigt. |

## Behebung (16.12.2026, nach dieser Prüfung)

| Befund | Behebung | Nachweis |
| --- | --- | --- |
| Xcode 16 in der CI (Upload-Blocker) | CI wählt Xcode 26 und bricht ab, wenn keine 26er-Version vorhanden ist (`.github/workflows/apple.yml`) | CI-Lauf „App · macOS + iOS“ |
| Datenschutzerklärung fehlt (5.1.1(i)) | Öffentliche Seite `/datenschutz` auf jedem Server (Betreiber-Angaben über `config/app.local.php` → `privacy`), Link in den Einstellungen und auf dem Anmeldebildschirm | Test „Apple 5.1.1(i)“ |
| Datenschutz-Manifest unvollständig | Name, Telefonnummer, Anschrift, Nutzerkennung ergänzt (alle: verknüpft, kein Tracking, nur App-Funktion) | CI prüft, dass das Manifest im signierten Paket liegt |
| ⌘N doppelt | Systemgruppe „Neu“ ersetzt: ⌘N = neuer Eintrag der Liste, „Neues Fenster“ = ⌥⌘N | – |
| Schlüsselbund macOS | `kSecUseDataProtectionKeychain`; Speicherfehler wird in den Einstellungen angezeigt | – |
| Dynamic Type | `@ScaledMetric` für Symbolspalte, Pipeline-Spalten, Kennzahlkacheln | – |
| Überfällig nur per Farbe | zusätzliches Symbol und VoiceOver-Text „überfällig seit …“ | – |
| VoiceOver-Lücken | Konflikt-Symbol und Prognose-Diagramm beschriftet | – |
| Kein sichtbarer Löschknopf | „Löschen“ in der Symbolleiste der Detailansicht (⌘⌫) mit Rückfrage | – |
| Fenstertitel Einstellungen | macOS: Systemtitel der Settings-Szene | – |
| Pluralformen | Automatische Grammatikanpassung (`^[… Änderung](inflect: true)`) | – |
| Rohe Systemfehlertexte | `AppState.userMessage` | – |
| `http://` zu entferntem Server | klare Meldung „bitte https:// angeben“ | – |
| Signierter Lauf / Sandbox nie aktiv | Neuer CI-Schritt: Release-Build ad hoc signiert, Prüfung von Sandbox-Entitlement und Manifest im Paket, Start und Nachweis des Sandbox-Containers | CI-Annotation „Release-App läuft in der App Sandbox“ |

**Bewusst offen:**
- ~~Mac-App-Symbol~~ **erledigt:** `CRMini/Resources/AppIcon.icon` (Icon Composer: Hintergrund mit automatischem Verlauf, zwei Glas-Ebenen als SVG, „squares: shared“ für iOS, iPadOS und macOS). Xcode 26 rendert daraus Liquid Glass sowie die Varianten für dunkel, getönt und klar und erzeugt das flache Symbol für macOS 14/15 und iOS 17/18. Die CI prüft `AppIcon.icns` und `CFBundleIconName` im signierten Paket.
- **Text-Katalog:** Xcode füllt `Localizable.xcstrings` beim Build (Quellsprache Deutsch).
- **Nur auf echtem Mac/Gerät oder in App Store Connect prüfbar:**
  - VoiceOver- und Tastaturdurchgang
  - Liquid-Glass-Darstellung
  - Archiv-Build mit Team-Signierung
  - Angaben in App Store Connect: Datenschutz- und Support-URL, Altersfreigabe, Demo-Zugang für das Review

## Nachtrag: Archiv-Build
Die CI erstellt Archive für macOS und ein iOS-Gerät (Konfiguration Release, wie für App Store Connect) und prüft App und Bundle-ID. Was noch fehlt, ist an Martins Apple-Konto gebunden:
- Signierung mit dem Team (Zertifikat, Provisioning)
- Upload
- Angaben in App Store Connect: Datenschutz-URL = `https://<server>/datenschutz`, Support-URL, Altersfreigabe, Demo-Zugang für das Review

## Nachtrag: Barrierefreiheits-Audit mit Apples eigener Prüfung (17.12.2026)
Die UI-Tests (`CRMiniUITests/AccessibilityAuditTests.swift`) rufen `performAccessibilityAudit(for: .all)` auf, dieselbe Prüfung wie der Accessibility Inspector. Geprüft werden Anmeldung (leer und ausgefüllt), Übersicht, Kontakte und Detail, Pipeline, Tickets und Detail, Kampagnen, Verträge, Auswertungen und Einstellungen.
- **iPhone und iPad:** eigener CI-Job auf Apple-Silicon. Auf den Intel-Simulatoren liefen die Abfragen in Zeitüberschreitungen.
- **Mac:** im Intel-Job. Auf den Apple-Silicon-Runnern bricht die Übersetzung der Icon-Composer-Datei in der Testkonfiguration ab.

**In der App behoben:**
- Nachrangiger Text: von `.primary` abgeleitet statt `.secondary`. Damit hat er sicheren Kontrast und folgt der Auswahlhervorhebung.
- Abschnittstitel hervorgehoben.
- Angaben als Bezeichnung über Wert statt `LabeledContent`, damit Dynamic Type nichts abschneidet.
- Kennzahlen bei Barrierefreiheits-Schriftgrößen einspaltig.
- Inhaltslisten auf iOS im Stil `insetGrouped`.
- Harte Kanten unter Leisten ab iOS 26.
- Pipeline mit ganzen, einrastenden Spalten.
- Offline-Hinweis als normaler Text.
- Mehrzeilige Eingabefelder.
- Seitenleiste beschriftet.

**Ausnahmen, im Test begründet:**
- **Nur als Hinweis gemeldet, von Hand zu prüfen:**
  - Dynamic Type und abgeschnittener Text: Apples Heuristik meldet das bei SwiftUI-Listen und Systemleisten auch bei umbrechendem Text.
  - Meldungen ohne zuordenbares Element, z. B. Tastatur oder Systemüberlagerung.
  - Kontrast auf dem Mac: CI-Fenster ohne Fokus werden abgeblendet dargestellt.
- **Gar nicht gemeldet:**
  - Kontrast inaktiver Bedienelemente: WCAG 1.4.3 nimmt sie aus.
  - Abgeschnittener Text in Passwortfeldern: Sie sind bewusst einzeilig.
  - Touch Bar des Systems.
- **iPad:** Inhalte werden ohne die schwebende Seitenleiste geprüft. Deren Glas-Material liegt über wechselndem Inhalt.

Die Debug-Umgebungsvariable `CRMINI_UITEST_SECTION` öffnet einen Bereich direkt. Der Test nutzt sie als Rückfall, wenn die Seitenleiste nicht antippbar ist.

Stand 17.12.2026: Das Audit auf iPhone und iPad ist ohne Befund. Der Mac-Teil läuft als nicht blockierender Schritt. Auf den CI-Rechnern ist das App-Fenster ohne Bildschirm-Fokus teils gesperrt („Disabled“), deshalb ist das Ergebnis dort nicht verlässlich. Auf dem Mac bitte einmal den Accessibility Inspector laufen lassen (Xcode → Open Developer Tool → Accessibility Inspector → Audit).
