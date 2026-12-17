import SwiftUI
import CRMiniKit

struct LoginView: View {
    @Environment(AppState.self) private var app
    @AppStorage("lastServer") private var server = ""
    @AppStorage("lastEmail") private var email = ""
    @State private var password = ""
    @State private var tenants: [TenantChoice] = []
    @State private var tenant = ""
    @State private var error: String?
    @State private var busy = false

    var body: some View {
        NavigationStack {
            Form {
                Section {
                    TextField("Server", text: $server, prompt: Text("crm.ihre-firma.de"), axis: .vertical)
                        #if os(iOS)
                        .keyboardType(.URL)
                        .textInputAutocapitalization(.never)
                        .textContentType(.URL)
                        #endif
                        .autocorrectionDisabled()
                    TextField("E-Mail", text: $email, axis: .vertical)
                        #if os(iOS)
                        .keyboardType(.emailAddress)
                        .textInputAutocapitalization(.never)
                        .textContentType(.username)
                        #endif
                        .autocorrectionDisabled()
                    SecureField("Passwort", text: $password)
                        #if os(iOS)
                        .textContentType(.password)
                        #endif
                } header: {
                    Text("Anmelden")
                }
                Section {
                    Text("Die App arbeitet auch offline. Änderungen werden automatisch mit der Web-Version abgeglichen.")
                        .foregroundStyle(.primary)
                        .fixedSize(horizontal: false, vertical: true)
                }
                if !tenants.isEmpty {
                    Section("Mandant") {
                        Picker("Mandant", selection: $tenant) {
                            ForEach(tenants) { t in
                                Text(t.isDemo ? "\(t.name) (Test)" : t.name).tag(t.slug)
                            }
                        }
                        #if os(iOS)
                        .pickerStyle(.inline)
                        #endif
                        .labelsHidden()
                    }
                }
                if let error {
                    Section {
                        Label(error, systemImage: "exclamationmark.triangle")
                            .foregroundStyle(.red)
                    }
                }
                Section {
                    Button {
                        Task { await signIn() }
                    } label: {
                        if busy { ProgressView() } else { Text("Anmelden").frame(maxWidth: .infinity) }
                    }
                    .buttonStyle(.borderedProminent)
                    .disabled(busy || server.isEmpty || email.isEmpty || password.isEmpty || (!tenants.isEmpty && tenant.isEmpty))
                    .keyboardShortcut(.defaultAction)
                }
                if let url = AppState.privacyURL(forServer: server) {
                    Section {
                        Link(destination: url) { Label("Datenschutzerklärung", systemImage: "hand.raised") }
                    }
                }
            }
            .formStyle(.grouped)
            .headerProminence(.increased)
            .scrollDismissesKeyboard(.interactively)
            .crispScrollEdges()
            .navigationTitle("CRMini")
            #if os(macOS)
            .frame(minWidth: 420, idealWidth: 460, minHeight: 420)
            #endif
        }
    }

    private func signIn() async {
        busy = true
        error = nil
        defer { busy = false }
        do {
            try await app.signIn(server: server, email: email, password: password, tenantSlug: tenant.isEmpty ? nil : tenant)
            password = ""
        } catch let e as APIError {
            if let list = e.tenants, !list.isEmpty {
                tenants = list
                tenant = list.first?.slug ?? ""
                error = "Bitte wählen Sie den Mandanten."
            } else {
                error = e.message
            }
        } catch {
            self.error = "Server nicht erreichbar. Bitte Adresse und Verbindung prüfen."
        }
    }
}
