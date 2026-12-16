import Foundation
import SwiftData
import CRMiniKit

/// Zugriff auf den lokalen Speicher – für die Oberfläche (Anlegen/Ändern/Löschen offline) und als `SyncStore` für den Abgleich.
@MainActor
final class Repository: SyncStore {
    let context: ModelContext

    init(context: ModelContext) {
        self.context = context
        context.autosaveEnabled = true
    }

    // MARK: - Lesen

    func record(_ resource: String, _ uuid: String) -> CRMRecord? {
        let key = "\(resource):\(uuid)"
        var d = FetchDescriptor<CRMRecord>(predicate: #Predicate { $0.key == key })
        d.fetchLimit = 1
        return try? context.fetch(d).first
    }

    func records(_ resource: String) -> [CRMRecord] {
        let d = FetchDescriptor<CRMRecord>(predicate: #Predicate { $0.resource == resource }, sortBy: [SortDescriptor(\.title)])
        return (try? context.fetch(d)) ?? []
    }

    /// Datensätze einer Ressource, die per Verweisfeld auf `uuid` zeigen (z. B. Kontakte eines Unternehmens).
    func related(_ resource: String, field: String, to uuid: String) -> [CRMRecord] {
        records(resource).filter { $0[field]?.stringValue == uuid }
    }

    private func meta() -> SyncMeta {
        if let m = try? context.fetch(FetchDescriptor<SyncMeta>()).first { return m }
        let m = SyncMeta()
        context.insert(m)
        return m
    }

    func storedMeta() -> Meta? {
        guard let data = meta().metaJSON else { return nil }
        return try? JSONDecoder().decode(Meta.self, from: data)
    }

    func storeMeta(_ m: Meta) {
        meta().metaJSON = try? JSONEncoder().encode(m)
        save()
    }

    // MARK: - Schreiben (Oberfläche, offline-fähig)

    @discardableResult
    func create(_ resource: String, data: RecordData) -> CRMRecord {
        let uuid = UUID().uuidString.lowercased()
        let rec = CRMRecord(resource: resource, uuid: uuid)
        rec.isLocalOnly = true
        rec.localJSON = JSONCoding.encode(data)
        rec.updatedAt = Date()
        rec.refreshDerived()
        context.insert(rec)
        context.insert(PendingChange(mutation: Mutation(resource: resource, op: .create, recordId: uuid, baseVersion: nil, data: data)))
        save()
        return rec
    }

    func update(_ rec: CRMRecord, changes: RecordData) {
        guard !changes.isEmpty else { return }
        let merged = (rec.local ?? [:]).merging(changes) { _, new in new }
        rec.localJSON = JSONCoding.encode(merged)
        rec.updatedAt = Date()
        rec.refreshDerived()
        // Noch nicht übertragene Anlage: Änderung in dieselbe Anlage einarbeiten
        if rec.isLocalOnly, let create = pending(for: rec.uuid).first(where: { $0.op == "create" && $0.state == "pending" }) {
            create.dataJSON = JSONCoding.encode(JSONCoding.decode(create.dataJSON).merging(changes) { _, new in new })
        } else {
            context.insert(PendingChange(mutation: Mutation(resource: rec.resource, op: .update, recordId: rec.uuid, baseVersion: rec.version, data: changes)))
        }
        save()
    }

    func delete(_ rec: CRMRecord) {
        if rec.isLocalOnly {
            for p in pending(for: rec.uuid) { context.delete(p) }
        } else {
            context.insert(PendingChange(mutation: Mutation(resource: rec.resource, op: .delete, recordId: rec.uuid, baseVersion: rec.version, data: [:])))
        }
        context.delete(rec)
        save()
    }

    func pending(for uuid: String) -> [PendingChange] {
        let d = FetchDescriptor<PendingChange>(predicate: #Predicate { $0.recordUUID == uuid }, sortBy: [SortDescriptor(\.createdAt)])
        return (try? context.fetch(d)) ?? []
    }

    func problems() -> [PendingChange] {
        let d = FetchDescriptor<PendingChange>(predicate: #Predicate { $0.state != "pending" }, sortBy: [SortDescriptor(\.createdAt)])
        return (try? context.fetch(d)) ?? []
    }

    var pendingCount: Int {
        (try? context.fetchCount(FetchDescriptor<PendingChange>(predicate: #Predicate { $0.state == "pending" }))) ?? 0
    }

    /// Konfliktlösung „Meine Änderung behalten“: erneut senden – auf Basis des aktuellen Serverstands.
    func resolveKeepMine(_ p: PendingChange) {
        guard let rec = record(p.resource, p.recordUUID) else { context.delete(p); save(); return }
        p.baseVersion = rec.version
        p.state = "pending"
        p.message = nil
        rec.hasConflict = !problems().filter { $0.recordUUID == rec.uuid && $0.mutationId != p.mutationId }.isEmpty
        save()
    }

    /// Konfliktlösung „Serverstand übernehmen“ bzw. abgelehnte Änderung verwerfen.
    func resolveTakeServer(_ p: PendingChange) {
        let uuid = p.recordUUID
        let resource = p.resource
        let id = p.mutationId
        context.delete(p)
        if let rec = record(resource, uuid), pending(for: uuid).allSatisfy({ $0.mutationId == id }) {
            rec.localJSON = nil
            rec.hasConflict = false
            rec.refreshDerived()
        }
        save()
    }

    func wipe() {
        try? context.delete(model: CRMRecord.self)
        try? context.delete(model: PendingChange.self)
        try? context.delete(model: SyncMeta.self)
        save()
    }

    private func save() {
        try? context.save()
    }

    // MARK: - SyncStore

    func cursor() async -> Int { meta().cursor }
    func snapToken() async -> String? { meta().snap }

    func saveCursor(_ cursor: Int, snap: String?) async {
        let m = meta()
        m.cursor = cursor
        m.snap = snap
        save()
    }

    func apply(_ changes: [RecordChange]) async {
        for c in changes {
            applyOne(c)
        }
        save()
    }

    private func applyOne(_ c: RecordChange) {
        let existing = record(c.resource, c.id)
        if c.deleted {
            if let existing { context.delete(existing) }
            for p in pending(for: c.id) where p.op != "create" { context.delete(p) }
            return
        }
        let rec = existing ?? {
            let r = CRMRecord(resource: c.resource, uuid: c.id)
            context.insert(r)
            return r
        }()
        rec.serverJSON = JSONCoding.encode(c.data ?? [:])
        rec.version = c.version ?? rec.version
        rec.isLocalOnly = false
        rec.updatedAt = Fmt.serverDate(c.updatedAt) ?? rec.updatedAt
        if pending(for: c.id).isEmpty {
            rec.localJSON = nil
            rec.hasConflict = false
        }
        rec.refreshDerived()
    }

    func pendingMutations(limit: Int) async -> [Mutation] {
        var d = FetchDescriptor<PendingChange>(predicate: #Predicate { $0.state == "pending" }, sortBy: [SortDescriptor(\.createdAt)])
        d.fetchLimit = limit
        return ((try? context.fetch(d)) ?? []).map(\.mutation)
    }

    private func change(_ id: String) -> PendingChange? {
        var d = FetchDescriptor<PendingChange>(predicate: #Predicate { $0.mutationId == id })
        d.fetchLimit = 1
        return try? context.fetch(d).first
    }

    func markApplied(_ result: MutationResult) async {
        if let p = change(result.mutationId) { context.delete(p) }
        if let rec = result.record { applyOne(rec) }
        save()
    }

    func markConflict(_ result: MutationResult) async {
        guard let p = change(result.mutationId) else { return }
        p.state = "conflict"
        p.message = result.error
        if let rec = result.record {
            p.serverJSON = JSONCoding.encode(rec.data ?? [:])
            if let local = record(rec.resource, rec.id) {
                local.serverJSON = JSONCoding.encode(rec.data ?? [:])
                local.version = rec.version ?? local.version
                local.hasConflict = true
                local.refreshDerived()
            }
        }
        save()
    }

    func markRejected(_ result: MutationResult) async {
        guard let p = change(result.mutationId) else { return }
        p.state = "rejected"
        p.message = result.error
        if let rec = record(p.resource, p.recordUUID) {
            if p.op == "create" {
                context.delete(rec)   // Anlage wurde vom Server abgelehnt (z. B. fehlendes Recht)
            } else {
                rec.localJSON = nil
                rec.refreshDerived()
            }
        }
        save()
    }

    func resetForFullSync() async {
        let m = meta()
        m.cursor = 0
        m.snap = nil
        let ids = Set(((try? context.fetch(FetchDescriptor<PendingChange>())) ?? []).map(\.recordUUID))
        for r in (try? context.fetch(FetchDescriptor<CRMRecord>())) ?? [] where !ids.contains(r.uuid) {
            context.delete(r)
        }
        save()
    }
}
