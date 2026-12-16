import Foundation
import SwiftData
import CRMiniKit

/// Lokaler Datensatz (eine Tabelle für alle Ressourcen). Serverstand und lokale, noch nicht übertragene Änderungen
/// werden getrennt gehalten; angezeigt wird die Überlagerung. Felder für Liste/Sortierung/Suche sind abgeleitet.
@Model
final class CRMRecord {
    @Attribute(.unique) var key: String
    var resource: String
    var uuid: String
    var version: Int
    var serverJSON: Data
    var localJSON: Data?
    var isLocalOnly: Bool
    var hasConflict: Bool
    var title: String
    var subtitle: String
    var status: String
    var amountCents: Int
    var sortDate: Date?
    var searchText: String
    var updatedAt: Date?

    init(resource: String, uuid: String) {
        self.key = "\(resource):\(uuid)"
        self.resource = resource
        self.uuid = uuid
        self.version = 0
        self.serverJSON = Data("{}".utf8)
        self.localJSON = nil
        self.isLocalOnly = false
        self.hasConflict = false
        self.title = ""
        self.subtitle = ""
        self.status = ""
        self.amountCents = 0
        self.sortDate = nil
        self.searchText = ""
        self.updatedAt = nil
    }

    var server: RecordData { JSONCoding.decode(serverJSON) }
    var local: RecordData? { localJSON.map { JSONCoding.decode($0) } }
    /// Anzeige: Serverstand mit lokalen Änderungen überlagert.
    var data: RecordData { server.merging(local ?? [:]) { _, new in new } }
    var hasLocalChanges: Bool { localJSON != nil }

    subscript(_ field: String) -> JSONValue? { data[field] }
    func string(_ field: String) -> String { data[field]?.stringValue ?? "" }
    func int(_ field: String) -> Int? { data[field]?.intValue }
    func date(_ field: String) -> Date? { Fmt.serverDate(data[field]?.stringValue) }

    /// Abgeleitete Felder neu berechnen.
    func refreshDerived() {
        let schema = ResourceSchema.of(resource)
        let d = data
        title = schema.titleOf(d)
        subtitle = schema.subtitleOf(d)
        status = d[schema.statusKey ?? ""]?.stringValue ?? ""
        amountCents = d[schema.amountKey ?? ""]?.intValue ?? 0
        sortDate = schema.dateKey.flatMap { Fmt.serverDate(d[$0]?.stringValue) }
        searchText = ([title, subtitle] + schema.searchKeys.compactMap { d[$0]?.stringValue }).joined(separator: " ").lowercased()
    }
}

/// Lokale Änderung in der Warteschlange (Outbox) – wird bei Verbindung übertragen.
@Model
final class PendingChange {
    @Attribute(.unique) var mutationId: String
    var resource: String
    var op: String
    var recordUUID: String
    var baseVersion: Int?
    var dataJSON: Data
    var createdAt: Date
    /// pending | conflict | rejected
    var state: String
    var message: String?
    var serverJSON: Data?

    init(mutation: Mutation) {
        mutationId = mutation.mutationId
        resource = mutation.resource
        op = mutation.op.rawValue
        recordUUID = mutation.recordId
        baseVersion = mutation.baseVersion
        dataJSON = JSONCoding.encode(mutation.data)
        createdAt = Date()
        state = "pending"
    }

    var mutation: Mutation {
        Mutation(mutationId: mutationId, resource: resource, op: Mutation.Op(rawValue: op) ?? .update, recordId: recordUUID, baseVersion: baseVersion, data: JSONCoding.decode(dataJSON))
    }
}

/// Abgleichstand und zwischengespeicherte Stammdaten.
@Model
final class SyncMeta {
    var cursor: Int
    var snap: String?
    var metaJSON: Data?

    init() {
        cursor = 0
        snap = nil
        metaJSON = nil
    }
}
