import SwiftUI
import CRMiniKit

/// Einstellungen (macOS: eigenes Fenster über ⌘,; iOS: über die Übersicht erreichbar).
struct SettingsView: View {
    @Environment(AppState.self) private var app
    @State private var confirmSignOut = false

    var body: some View {
        Form {
            if app.isSignedIn {
                Section("Konto") {
                    InfoRow("Name", app.user?.name ?? "–")
                    InfoRow("E-Mail", app.user?.email ?? "–")
                    InfoRow("Mandant", app.tenant.map { $0.isDemo ? "\($0.name) (Testmandant)" : $0.name } ?? "–")
                    InfoRow("Server", app.serverURL?.host ?? "–")
                }
                Section("Abgleich") {
                    InfoRow("Zuletzt", app.lastSync?.formatted(date: .abbreviated, time: .shortened) ?? "noch nie")
                    InfoRow("Ausstehend") { Text("^[\(app.repository.pendingCount) Änderung](inflect: true)") }
                    if let r = app.lastReport {
                        InfoRow("Letzter Lauf", "\(r.pushed) gesendet · \(r.pulled) empfangen · \(r.conflicts) Konflikte")
                    }
                    Button("Jetzt synchronisieren") { Task { await app.syncNow() } }
                }
                if let warning = app.keychainWarning {
                    Section {
                        Label(warning, systemImage: "key.slash").foregroundStyle(Color.subdued)
                    }
                }
                Section {
                    Button("Abmelden", role: .destructive) { confirmSignOut = true }
                    Text("Beim Abmelden werden die lokalen Daten dieses Geräts gelöscht und der Gerätezugang auf dem Server widerrufen.")
                        .font(.footnote).foregroundStyle(Color.subdued)
                }
            } else {
                Text("Nicht angemeldet.")
            }
            Section("Datenschutz") {
                Text("CRMini speichert Daten nur auf diesem Gerät und auf dem Server Ihres Unternehmens. Es gibt kein Tracking und keine Weitergabe an Dritte.")
                    .font(.footnote).foregroundStyle(Color.subdued)
                if let url = app.privacyURL {
                    Link(destination: url) { Label("Datenschutzerklärung", systemImage: "hand.raised") }
                }
            }
        }
        .formStyle(.grouped)
        .headerProminence(.increased)
        #if os(iOS)
        .navigationTitle("Einstellungen")
        #endif
        .confirmationDialog("Abmelden?", isPresented: $confirmSignOut, titleVisibility: .visible) {
            Button("Abmelden und lokale Daten löschen", role: .destructive) { Task { await app.signOut() } }
        } message: {
            if app.repository.pendingCount > 0 {
                Text("Achtung: ^[\(app.repository.pendingCount) Änderung](inflect: true) noch nicht übertragen – sie gehen verloren.")
            }
        }
    }
}
