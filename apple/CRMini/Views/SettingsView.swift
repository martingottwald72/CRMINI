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
                    LabeledContent("Name", value: app.user?.name ?? "–")
                    LabeledContent("E-Mail", value: app.user?.email ?? "–")
                    LabeledContent("Mandant", value: app.tenant.map { $0.isDemo ? "\($0.name) (Testmandant)" : $0.name } ?? "–")
                    LabeledContent("Server", value: app.serverURL?.host ?? "–")
                }
                Section("Abgleich") {
                    LabeledContent("Zuletzt", value: app.lastSync?.formatted(date: .abbreviated, time: .shortened) ?? "noch nie")
                    LabeledContent("Ausstehend", value: "\(app.repository.pendingCount) Änderung(en)")
                    if let r = app.lastReport {
                        LabeledContent("Letzter Lauf", value: "\(r.pushed) gesendet · \(r.pulled) empfangen · \(r.conflicts) Konflikte")
                    }
                    Button("Jetzt synchronisieren") { Task { await app.syncNow() } }
                }
                Section {
                    Button("Abmelden", role: .destructive) { confirmSignOut = true }
                } footer: {
                    Text("Beim Abmelden werden die lokalen Daten dieses Geräts gelöscht und der Gerätezugang auf dem Server widerrufen.")
                }
            } else {
                Text("Nicht angemeldet.")
            }
            Section("Datenschutz") {
                Text("CRMini speichert Daten nur auf diesem Gerät und auf dem Server Ihres Unternehmens. Es gibt kein Tracking und keine Weitergabe an Dritte.")
                    .font(.footnote).foregroundStyle(.secondary)
            }
        }
        .formStyle(.grouped)
        .navigationTitle("Einstellungen")
        .confirmationDialog("Abmelden?", isPresented: $confirmSignOut, titleVisibility: .visible) {
            Button("Abmelden und lokale Daten löschen", role: .destructive) { Task { await app.signOut() } }
        } message: {
            if app.repository.pendingCount > 0 {
                Text("Achtung: \(app.repository.pendingCount) Änderung(en) wurden noch nicht übertragen und gehen verloren.")
            }
        }
    }
}
