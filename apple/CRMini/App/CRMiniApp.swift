import SwiftUI
import SwiftData

@main
struct CRMiniApp: App {
    let container: ModelContainer
    @State private var appState: AppState

    init() {
        let schema = Schema([CRMRecord.self, PendingChange.self, SyncMeta.self])
        let config = ModelConfiguration("CRMini", schema: schema)
        let container: ModelContainer
        do {
            container = try ModelContainer(for: schema, configurations: [config])
        } catch {
            // Beschädigter lokaler Speicher: frisch beginnen – die Daten liegen vollständig auf dem Server.
            container = try! ModelContainer(for: schema, configurations: [ModelConfiguration(isStoredInMemoryOnly: true)])
        }
        self.container = container
        _appState = State(initialValue: AppState(container: container))
    }

    var body: some Scene {
        WindowGroup(id: "main") {
            RootView()
                .environment(appState)
        }
        .modelContainer(container)
        .commands {
            SidebarCommands()          // Darstellung › Seitenleiste ein-/ausblenden (HIG: Sidebars)
            CRMiniCommands(appState: appState)
        }
        #if os(macOS)
        Settings {
            SettingsView()
                .environment(appState)
                .modelContainer(container)
                .frame(width: 460)
        }
        #endif
    }
}

/// Menübefehle (macOS) und Tastaturkurzbefehle (iPad mit Tastatur).
struct CRMiniCommands: Commands {
    let appState: AppState
    @Environment(\.openWindow) private var openWindow

    var body: some Commands {
        // ⌘N gehört dem Befehl „Neu“ der jeweiligen Liste; neues Fenster wie in Mail/Finder-Apps über ⌥⌘N (HIG: Keyboard shortcuts)
        CommandGroup(replacing: .newItem) {
            Button("Neues Fenster") { openWindow(id: "main") }
                .keyboardShortcut("n", modifiers: [.command, .option])
        }
        CommandGroup(after: .newItem) {
            Button("Jetzt synchronisieren") {
                Task { await appState.syncNow() }
            }
            .keyboardShortcut("r", modifiers: [.command])
            .disabled(!appState.isSignedIn)
        }
    }
}
