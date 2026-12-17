import Foundation
import SwiftData
import SwiftUI
import CRMiniKit
#if canImport(UIKit)
import UIKit
#endif

/// Sitzung, Abgleich und Stammdaten der App. Das Geräte-Token liegt im Schlüsselbund, alles andere lokal in SwiftData.
@Observable
@MainActor
final class AppState {
    enum SyncStatus: Equatable {
        case idle
        case syncing
        case offline(String)
        case failed(String)
    }

    private(set) var serverURL: URL?
    private(set) var tenant: TenantInfo?
    private(set) var user: UserInfo?
    private(set) var permissions: [String: String] = [:]
    private(set) var meta = Meta()
    private(set) var status: SyncStatus = .idle
    private(set) var lastSync: Date?
    private(set) var lastReport: SyncReport?
    /// Hinweis, wenn der Gerätezugang nicht im Schlüsselbund gespeichert werden konnte (gilt dann nur bis zum Beenden).
    private(set) var keychainWarning: String?

    /// Datenschutzerklärung des angemeldeten Servers (App Review 5.1.1(i)).
    var privacyURL: URL? { serverURL?.appending(path: "datenschutz") }

    nonisolated static func privacyURL(forServer server: String) -> URL? {
        var s = server.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !s.isEmpty else { return nil }
        if !s.lowercased().hasPrefix("http") { s = "https://" + s }
        guard let url = URL(string: s), let host = url.host, host.contains(".") || host == "localhost" else { return nil }
        return url.appending(path: "datenschutz")
    }

    /// Verständliche Fehlermeldung statt Systemtext.
    nonisolated static func userMessage(_ error: Error) -> String {
        if let e = error as? APIError { return e.message }
        if error is URLError { return "Keine Verbindung zum Server. Bitte später erneut versuchen." }
        return "Die Aktion konnte nicht ausgeführt werden."
    }

    let container: ModelContainer
    let repository: Repository
    private var api: APIClient?
    private var engine: SyncEngine?
    private var timer: Timer?

    var isSignedIn: Bool { api != nil && tenant != nil }

    init(container: ModelContainer) {
        self.container = container
        self.repository = Repository(context: container.mainContext)
        restoreSession()
        #if DEBUG
        startUITestSessionIfRequested()
        #endif
    }

    #if DEBUG
    /// Nur Entwicklungs-Builds: automatische Anmeldung für den Ende-zu-Ende-Test in der CI (App ↔ echter PHP-Server).
    /// Steuerung über Umgebungsvariablen CRMINI_UITEST_SERVER/_EMAIL/_PASSWORD/_TENANT/_STATUS.
    private func startUITestSessionIfRequested() {
        let env = ProcessInfo.processInfo.environment
        if env["CRMINI_UITEST_SIGNOUT"] == "1" {
            // UI-Test des Anmeldebildschirms: lokalen Zustand ohne Netzwerk zurücksetzen
            if let url = serverURL { Keychain.delete(account: url.absoluteString) }
            timer?.invalidate()
            api = nil; engine = nil; tenant = nil; user = nil; permissions = [:]
            repository.wipe()
            for k in ["tenant", "user", "permissions"] { Self.defaults.removeObject(forKey: k) }
            return
        }
        guard let server = env["CRMINI_UITEST_SERVER"], let email = env["CRMINI_UITEST_EMAIL"], let password = env["CRMINI_UITEST_PASSWORD"] else { return }
        Task {
            var result: [String: String] = [:]
            do {
                try await signIn(server: server, email: email, password: password, tenantSlug: env["CRMINI_UITEST_TENANT"])
                // Offline-Änderung anlegen und übertragen (echter Push gegen die API)
                let rec = repository.create("company", data: ["name": .string("App-Testfirma \(Int(Date().timeIntervalSince1970))"), "city": .string("Kiel")])
                await syncNow()
                result["created_synced"] = repository.record("company", rec.uuid)?.isLocalOnly == false ? "yes" : "no"
            } catch {
                result["error"] = error.localizedDescription
            }
            let all = (try? container.mainContext.fetch(FetchDescriptor<CRMRecord>())) ?? []
            result["records"] = String(all.count)
            result["resources"] = Set(all.map(\.resource)).sorted().joined(separator: ",")
            result["pending"] = String(repository.pendingCount)
            result["status"] = "\(status)"
            result["stages"] = String(meta.allStages.count)
            let path = env["CRMINI_UITEST_STATUS"].map { URL(fileURLWithPath: $0) }
                ?? FileManager.default.urls(for: .documentDirectory, in: .userDomainMask)[0].appendingPathComponent("uitest-status.json")
            try? JSONSerialization.data(withJSONObject: result, options: [.sortedKeys]).write(to: path)
        }
    }
    #endif

    // MARK: - Anmeldung

    private static let defaults = UserDefaults.standard

    private static func isLocal(_ host: String) -> Bool {
        let h = host.lowercased()
        return h == "localhost" || h.hasSuffix(".local") || h.hasPrefix("127.") || h.hasPrefix("10.") || h.hasPrefix("192.168.") || h == "::1"
            || (h.hasPrefix("172.") && (Int(h.split(separator: ".").dropFirst().first ?? "") ?? 0) >= 16 && (Int(h.split(separator: ".").dropFirst().first ?? "") ?? 0) <= 31)
    }

    private func restoreSession() {
        guard let urlString = Self.defaults.string(forKey: "serverURL"), let url = URL(string: urlString),
              let token = Keychain.get(account: urlString),
              let tenantData = Self.defaults.data(forKey: "tenant"), let tenant = try? JSONDecoder().decode(TenantInfo.self, from: tenantData),
              let userData = Self.defaults.data(forKey: "user"), let user = try? JSONDecoder().decode(UserInfo.self, from: userData) else { return }
        serverURL = url
        self.tenant = tenant
        self.user = user
        meta = repository.storedMeta() ?? Meta()
        permissions = (Self.defaults.dictionary(forKey: "permissions") as? [String: String]) ?? [:]
        configure(url: url, token: token)
    }

    private func configure(url: URL, token: String) {
        let api = APIClient(baseURL: url, token: token)
        self.api = api
        engine = SyncEngine(api: api, store: repository)
        startTimer()
    }

    /// Anmelden. Bei mehreren Mandanten liefert der Server eine Auswahl (APIError.tenants).
    func signIn(server: String, email: String, password: String, tenantSlug: String?) async throws {
        var s = server.trimmingCharacters(in: .whitespacesAndNewlines)
        if !s.lowercased().hasPrefix("http") { s = "https://" + s }
        guard let url = URL(string: s), let host = url.host, !host.isEmpty else {
            throw APIError(status: 0, message: "Bitte eine gültige Serveradresse eingeben.")
        }
        if url.scheme?.lowercased() == "http" && !Self.isLocal(host) {
            // App Transport Security erlaubt unverschlüsselte Verbindungen nur im lokalen Netz
            throw APIError(status: 0, message: "Bitte die Serveradresse mit https:// angeben. Unverschlüsselte Verbindungen sind nur im lokalen Netz möglich.")
        }
        let client = APIClient(baseURL: url)
        let r = try await client.login(email: email, password: password, tenant: tenantSlug, deviceName: Self.deviceName, platform: Self.platform)
        do {
            try Keychain.set(r.token, account: url.absoluteString)
            keychainWarning = nil
        } catch {
            // Schlüsselbund nicht verfügbar: Sitzung gilt nur bis zum Beenden der App (kein unsicherer Ersatzspeicher)
            keychainWarning = "Der Zugang konnte nicht im Schlüsselbund gespeichert werden. Nach einem Neustart der App ist eine erneute Anmeldung nötig."
        }
        if serverURL != url || tenant?.slug != r.tenant.slug {
            repository.wipe()   // anderer Server oder Mandant: lokale Daten nie vermischen
        }
        Self.defaults.set(url.absoluteString, forKey: "serverURL")
        Self.defaults.set(try? JSONEncoder().encode(r.tenant), forKey: "tenant")
        Self.defaults.set(try? JSONEncoder().encode(r.user), forKey: "user")
        serverURL = url
        tenant = r.tenant
        user = r.user
        configure(url: url, token: r.token)
        await syncNow()
    }

    func signOut() async {
        if let api { try? await api.revoke() }
        if let url = serverURL { Keychain.delete(account: url.absoluteString) }
        timer?.invalidate()
        api = nil
        engine = nil
        tenant = nil
        user = nil
        permissions = [:]
        repository.wipe()
        try? FileManager.default.removeItem(at: FileManager.default.temporaryDirectory.appendingPathComponent("Dateien", isDirectory: true))
        Self.defaults.removeObject(forKey: "tenant")
        Self.defaults.removeObject(forKey: "user")
        Self.defaults.removeObject(forKey: "permissions")
    }

    func can(_ permission: String) -> Bool { permissions[permission] != nil }

    // MARK: - Abgleich

    func syncNow() async {
        guard let engine, let api, status != .syncing else { return }
        status = .syncing
        do {
            if meta.pipelines.isEmpty || lastSync == nil || Date().timeIntervalSince(lastSync ?? .distantPast) > 600 {
                let m = try await api.meta()
                meta = m
                repository.storeMeta(m)
                let me = try await api.me()
                permissions = me.permissions
                Self.defaults.set(me.permissions, forKey: "permissions")
            }
            lastReport = try await engine.sync()
            lastSync = Date()
            status = .idle
        } catch let e as APIError where e.isUnauthorized {
            status = .failed("Bitte erneut anmelden – der Zugang wurde beendet oder ist abgelaufen.")
            await signOut()
        } catch let e as APIError {
            status = .failed(e.message)
        } catch {
            status = .offline("Offline – Änderungen werden gespeichert und später übertragen.")
        }
    }

    /// Nach lokalen Änderungen zeitnah übertragen (kurz gebündelt).
    func scheduleSync() {
        Task {
            try? await Task.sleep(for: .seconds(1.5))
            await syncNow()
        }
    }

    private func startTimer() {
        timer?.invalidate()
        timer = Timer.scheduledTimer(withTimeInterval: 60, repeats: true) { [weak self] _ in
            Task { @MainActor in await self?.syncNow() }
        }
    }

    // MARK: - Online-Funktionen (nur mit Verbindung)

    func report(_ name: String) async throws -> JSONValue {
        guard let api else { throw APIError(status: 0, message: "Nicht angemeldet.") }
        return try await api.report(name)
    }

    func campaignStats(_ uuid: String) async throws -> JSONValue {
        guard let api else { throw APIError(status: 0, message: "Nicht angemeldet.") }
        return try await api.campaignStats(uuid)
    }

    func convertLead(_ uuid: String) async throws {
        guard let api else { throw APIError(status: 0, message: "Nicht angemeldet.") }
        await syncNow()   // ausstehende Änderungen zuerst übertragen
        _ = try await api.convertLead(uuid)
        await syncNow()
    }

    func files(_ resource: String, _ uuid: String) async throws -> FileList {
        guard let api else { throw APIError(status: 0, message: "Nicht angemeldet.") }
        return try await api.files(resource: resource, uuid: uuid)
    }

    /// Lädt eine Datei in einen privaten, temporären Ordner der App (nicht im Backup, wird vom System bereinigt)
    /// und liefert die Adresse für die Vorschau. Der Originalname bleibt für Vorschau und Teilen erhalten.
    func openFile(_ file: RecordFile) async throws -> URL {
        guard let api else { throw APIError(status: 0, message: "Nicht angemeldet.") }
        let data = try await api.downloadFile(file.id)
        let dir = FileManager.default.temporaryDirectory.appendingPathComponent("Dateien/\(file.id)", isDirectory: true)
        try FileManager.default.createDirectory(at: dir, withIntermediateDirectories: true)
        let name = file.filename.replacingOccurrences(of: "/", with: "_").replacingOccurrences(of: ":", with: "_")
        let url = dir.appendingPathComponent(name.isEmpty ? "datei" : name)
        try data.write(to: url, options: [.atomic, .completeFileProtection])
        return url
    }

    func activateCampaign(_ uuid: String) async throws {
        guard let api else { throw APIError(status: 0, message: "Nicht angemeldet.") }
        try await api.activateCampaign(uuid)
        await syncNow()
    }

    // MARK: - Gerät

    static var deviceName: String {
        #if os(macOS)
        return Host.current().localizedName ?? "Mac"
        #else
        return UIDevice.current.name
        #endif
    }

    static var platform: String {
        #if os(macOS)
        return "macOS"
        #else
        return UIDevice.current.userInterfaceIdiom == .pad ? "iPadOS" : "iOS"
        #endif
    }
}
