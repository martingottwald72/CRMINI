import Foundation

/// Ein Datensatz im Änderungsstrom (Pull) oder als Ergebnis einer Mutation.
public struct RecordChange: Codable, Sendable, Equatable {
    public var resource: String
    public var id: String
    public var deleted: Bool
    public var version: Int?
    public var updatedAt: String?
    public var data: RecordData?

    public init(resource: String, id: String, deleted: Bool = false, version: Int? = nil, updatedAt: String? = nil, data: RecordData? = nil) {
        self.resource = resource
        self.id = id
        self.deleted = deleted
        self.version = version
        self.updatedAt = updatedAt
        self.data = data
    }

    enum CodingKeys: String, CodingKey {
        case resource, id, deleted, version, data
        case updatedAt = "updated_at"
    }
}

public struct PullResponse: Codable, Sendable {
    public var mode: String
    public var cursor: Int
    public var changes: [RecordChange]
    public var hasMore: Bool
    public var snap: String?

    enum CodingKeys: String, CodingKey {
        case mode, cursor, changes, snap
        case hasMore = "has_more"
    }
}

/// Lokale Änderung, die an den Server übertragen wird. `mutationId` macht Wiederholungen idempotent.
public struct Mutation: Codable, Sendable, Equatable {
    public enum Op: String, Codable, Sendable { case create, update, delete }
    public var mutationId: String
    public var resource: String
    public var op: Op
    public var recordId: String
    public var baseVersion: Int?
    public var data: RecordData

    public init(mutationId: String = UUID().uuidString.lowercased(), resource: String, op: Op, recordId: String, baseVersion: Int?, data: RecordData) {
        self.mutationId = mutationId
        self.resource = resource
        self.op = op
        self.recordId = recordId
        self.baseVersion = baseVersion
        self.data = data
    }

    enum CodingKeys: String, CodingKey {
        case resource, op, data
        case mutationId = "mutation_id"
        case recordId = "id"
        case baseVersion = "base_version"
    }
}

public struct MutationResult: Codable, Sendable, Equatable {
    public enum Status: String, Codable, Sendable { case applied, conflict, rejected }
    public var mutationId: String
    public var status: Status
    public var error: String?
    public var record: RecordChange?
    public var replayed: Bool?

    public init(mutationId: String, status: Status, error: String? = nil, record: RecordChange? = nil, replayed: Bool? = nil) {
        self.mutationId = mutationId
        self.status = status
        self.error = error
        self.record = record
        self.replayed = replayed
    }

    enum CodingKeys: String, CodingKey {
        case status, error, record, replayed
        case mutationId = "mutation_id"
    }
}

struct PushRequest: Codable { var mutations: [Mutation] }
struct PushResponse: Codable { var results: [MutationResult] }

public struct TenantInfo: Codable, Sendable, Equatable {
    public var slug: String
    public var name: String
    public var timezone: String?
    public var isDemo: Bool

    enum CodingKeys: String, CodingKey {
        case slug, name, timezone
        case isDemo = "is_demo"
    }
}

public struct UserInfo: Codable, Sendable, Equatable {
    public var id: Int
    public var name: String
    public var email: String
}

public struct TokenResponse: Codable, Sendable {
    public var token: String
    public var expiresAt: String
    public var tenant: TenantInfo
    public var user: UserInfo

    enum CodingKeys: String, CodingKey {
        case token, tenant, user
        case expiresAt = "expires_at"
    }
}

public struct MeResponse: Codable, Sendable {
    public var user: UserInfo
    public var tenant: TenantInfo
    public var permissions: [String: String]
}

public struct Stage: Codable, Sendable, Hashable, Identifiable {
    public var id: Int
    public var pipelineId: Int
    public var name: String
    public var position: Int
    public var probability: Int
    public var kind: String

    enum CodingKeys: String, CodingKey {
        case id, name, position, probability, kind
        case pipelineId = "pipeline_id"
    }
}

public struct Pipeline: Codable, Sendable, Hashable, Identifiable {
    public var id: Int
    public var name: String
    public var isDefault: Int
    public var stages: [Stage]

    enum CodingKeys: String, CodingKey {
        case id, name, stages
        case isDefault = "is_default"
    }
}

public struct NamedItem: Codable, Sendable, Hashable, Identifiable {
    public var id: Int
    public var name: String
}

public struct Member: Codable, Sendable, Hashable, Identifiable {
    public var id: Int
    public var name: String
    public var email: String
}

public struct Area: Codable, Sendable, Hashable, Identifiable {
    public var id: Int
    public var name: String
    public var kind: String
}

/// Stammdaten für Auswahllisten (Phasen, Personen, Bereiche, Aufzählungen).
public struct Meta: Codable, Sendable, Equatable {
    public var pipelines: [Pipeline]
    public var members: [Member]
    public var teams: [NamedItem]
    public var areas: [Area]
    public var templates: [NamedItem]
    public var segments: [NamedItem]
    public var enums: [String: [String]]

    public init(pipelines: [Pipeline] = [], members: [Member] = [], teams: [NamedItem] = [], areas: [Area] = [], templates: [NamedItem] = [], segments: [NamedItem] = [], enums: [String: [String]] = [:]) {
        self.pipelines = pipelines
        self.members = members
        self.teams = teams
        self.areas = areas
        self.templates = templates
        self.segments = segments
        self.enums = enums
    }

    public var defaultPipeline: Pipeline? { pipelines.first(where: { $0.isDefault == 1 }) ?? pipelines.first }
    public var allStages: [Stage] { pipelines.flatMap(\.stages) }
    public func stage(_ id: Int?) -> Stage? { allStages.first(where: { $0.id == id }) }
    public func member(_ id: Int?) -> Member? { members.first(where: { $0.id == id }) }
}

/// Datei an einem Datensatz (Anhang), wie in der Weboberfläche unter „Dateien“.
public struct RecordFile: Codable, Sendable, Hashable, Identifiable {
    public var id: Int
    public var filename: String
    public var mime: String
    public var sizeBytes: Int
    public var createdAt: String?
    public var uploader: String?

    public init(id: Int, filename: String, mime: String, sizeBytes: Int, createdAt: String? = nil, uploader: String? = nil) {
        self.id = id
        self.filename = filename
        self.mime = mime
        self.sizeBytes = sizeBytes
        self.createdAt = createdAt
        self.uploader = uploader
    }

    enum CodingKeys: String, CodingKey {
        case id, filename, mime, uploader
        case sizeBytes = "size_bytes"
        case createdAt = "created_at"
    }
}

public struct FileList: Codable, Sendable {
    public var items: [RecordFile]
    public var canUpload: Bool

    enum CodingKeys: String, CodingKey {
        case items
        case canUpload = "can_upload"
    }
}
