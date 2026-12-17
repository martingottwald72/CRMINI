import Foundation

public struct APIError: Error, LocalizedError, Sendable, Equatable {
    public var status: Int
    public var message: String
    public var tenants: [TenantChoice]?

    public init(status: Int, message: String, tenants: [TenantChoice]? = nil) {
        self.status = status
        self.message = message
        self.tenants = tenants
    }

    public var errorDescription: String? { message }
    public var isUnauthorized: Bool { status == 401 }
}

public struct TenantChoice: Codable, Sendable, Hashable, Identifiable {
    public var slug: String
    public var name: String
    public var isDemo: Bool
    public var id: String { slug }

    enum CodingKeys: String, CodingKey {
        case slug, name
        case isDemo = "is_demo"
    }
}

private struct ErrorBody: Decodable {
    struct Inner: Decodable { var status: Int?; var message: String }
    var error: Inner?
    var tenants: [TenantChoice]?
}

/// Client für die CRMini-API v1. Authentifizierung über Geräte-Token (Bearer), ausschließlich HTTPS
/// (Ausnahme: lokale Entwicklungsserver, App Transport Security erlaubt nur lokale Netze).
public actor APIClient {
    public let baseURL: URL
    private var token: String?
    private let session: URLSession

    public init(baseURL: URL, token: String? = nil, session: URLSession = .shared) {
        self.baseURL = baseURL
        self.token = token
        self.session = session
    }

    public func setToken(_ token: String?) { self.token = token }

    public func login(email: String, password: String, tenant: String?, deviceName: String, platform: String) async throws -> TokenResponse {
        struct Body: Encodable { var email, password, tenant, device_name, platform: String }
        let r: TokenResponse = try await send("POST", "/api/v1/auth/token",
                                              body: Body(email: email, password: password, tenant: tenant ?? "", device_name: deviceName, platform: platform),
                                              authorized: false)
        token = r.token
        return r
    }

    public func revoke() async throws {
        let _: JSONValue = try await send("DELETE", "/api/v1/auth/token")
        token = nil
    }

    public func me() async throws -> MeResponse { try await send("GET", "/api/v1/me") }
    public func meta() async throws -> Meta { try await send("GET", "/api/v1/meta") }

    public func pull(cursor: Int, snap: String?, limit: Int = 500) async throws -> PullResponse {
        var q = [URLQueryItem(name: "cursor", value: String(cursor)), URLQueryItem(name: "limit", value: String(limit))]
        if let snap { q.append(URLQueryItem(name: "snap", value: snap)) }
        return try await send("GET", "/api/v1/sync", query: q)
    }

    public func push(_ mutations: [Mutation]) async throws -> [MutationResult] {
        let r: PushResponse = try await send("POST", "/api/v1/sync", body: PushRequest(mutations: mutations))
        return r.results
    }

    public func report(_ name: String) async throws -> JSONValue { try await send("GET", "/api/v1/reports/\(name)") }
    public func campaignStats(_ uuid: String) async throws -> JSONValue { try await send("GET", "/api/v1/campaigns/\(uuid)/stats") }

    public func activateCampaign(_ uuid: String) async throws {
        let _: JSONValue = try await send("POST", "/api/v1/campaigns/\(uuid)/activate", body: [String: String]())
    }

    public func convertLead(_ uuid: String) async throws -> RecordChange? {
        struct R: Decodable { var opportunity: RecordChange? }
        let r: R = try await send("POST", "/api/v1/leads/\(uuid)/convert", body: [String: String]())
        return r.opportunity
    }

    /// Dateien eines Datensatzes (nur Metadaten; Inhalte werden einzeln geladen).
    public func files(resource: String, uuid: String) async throws -> FileList {
        try await send("GET", "/api/v1/records/\(resource)/\(uuid)/files")
    }

    /// Inhalt einer Datei.
    public func downloadFile(_ id: Int) async throws -> Data {
        let (data, _) = try await raw("GET", "/api/v1/files/\(id)", accept: "*/*")
        return data
    }

    // MARK: - Transport

    private func send<T: Decodable>(_ method: String, _ path: String, query: [URLQueryItem] = [], body: (any Encodable)? = nil, authorized: Bool = true) async throws -> T {
        let (data, status) = try await raw(method, path, query: query, body: body, authorized: authorized)
        do {
            return try JSONDecoder().decode(T.self, from: data)
        } catch {
            throw APIError(status: status, message: "Antwort des Servers konnte nicht gelesen werden.")
        }
    }

    private func raw(_ method: String, _ path: String, query: [URLQueryItem] = [], body: (any Encodable)? = nil, authorized: Bool = true, accept: String = "application/json") async throws -> (Data, Int) {
        guard var comps = URLComponents(url: baseURL.appendingPathComponent(path), resolvingAgainstBaseURL: false) else {
            throw APIError(status: 0, message: "Ungültige Serveradresse.")
        }
        if !query.isEmpty { comps.queryItems = query }
        guard let url = comps.url else { throw APIError(status: 0, message: "Ungültige Serveradresse.") }
        var req = URLRequest(url: url, timeoutInterval: accept == "application/json" ? 30 : 120)
        req.httpMethod = method
        req.setValue(accept, forHTTPHeaderField: "Accept")
        if authorized, let token { req.setValue("Bearer \(token)", forHTTPHeaderField: "Authorization") }
        if let body {
            req.setValue("application/json", forHTTPHeaderField: "Content-Type")
            req.httpBody = try JSONEncoder().encode(body)
        }
        let (data, response) = try await session.data(for: req)
        let status = (response as? HTTPURLResponse)?.statusCode ?? 0
        guard (200..<300).contains(status) else {
            let err = try? JSONDecoder().decode(ErrorBody.self, from: data)
            throw APIError(status: status, message: err?.error?.message ?? HTTPURLResponse.localizedString(forStatusCode: status), tenants: err?.tenants)
        }
        return (data, status)
    }
}
