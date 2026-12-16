import Foundation

/// Speicher der App für den Abgleich. Die App implementiert ihn mit SwiftData, Tests mit `InMemorySyncStore`.
public protocol SyncStore: AnyObject, Sendable {
    func cursor() async -> Int
    func snapToken() async -> String?
    func saveCursor(_ cursor: Int, snap: String?) async
    /// Serverstand übernehmen (Upsert bzw. Löschen bei Tombstone). Lokale, noch nicht übertragene Änderungen bleiben als Überlagerung erhalten.
    func apply(_ changes: [RecordChange]) async
    /// Ausstehende Mutationen in Erfassungsreihenfolge (nur Status „ausstehend“).
    func pendingMutations(limit: Int) async -> [Mutation]
    func markApplied(_ result: MutationResult) async
    func markConflict(_ result: MutationResult) async
    func markRejected(_ result: MutationResult) async
    /// Server verlangt vollständigen Neuabgleich (z. B. nach langer Offline-Zeit).
    func resetForFullSync() async
}

public struct SyncReport: Sendable, Equatable {
    public var pushed = 0
    public var conflicts = 0
    public var rejected = 0
    public var pulled = 0
    public init() {}
}

/// Abgleich: erst lokale Änderungen senden (Push), dann Serveränderungen holen (Pull).
/// Netzfehler unterbrechen den Lauf ohne Datenverlust – ausstehende Mutationen bleiben erhalten und werden mit derselben ID wiederholt.
public actor SyncEngine {
    private let api: APIClient
    private let store: SyncStore
    private var running = false

    public init(api: APIClient, store: SyncStore) {
        self.api = api
        self.store = store
    }

    @discardableResult
    public func sync() async throws -> SyncReport {
        if running { return SyncReport() }
        running = true
        defer { running = false }
        var report = SyncReport()
        try await push(&report)
        try await pull(&report)
        return report
    }

    private func push(_ report: inout SyncReport) async throws {
        for _ in 0..<50 {
            let batch = await store.pendingMutations(limit: 100)
            if batch.isEmpty { return }
            let results = try await api.push(batch)
            for r in results {
                switch r.status {
                case .applied:
                    await store.markApplied(r)
                    report.pushed += 1
                case .conflict:
                    await store.markConflict(r)
                    report.conflicts += 1
                case .rejected:
                    await store.markRejected(r)
                    report.rejected += 1
                }
            }
            // Ergebnisse ohne passende Antwort (z. B. verkürzte Antwort) bleiben ausstehend und werden erneut gesendet.
            if results.count < batch.count { return }
        }
    }

    private func pull(_ report: inout SyncReport) async throws {
        var cursor = await store.cursor()
        var snap = await store.snapToken()
        for _ in 0..<10_000 {
            let r = try await api.pull(cursor: cursor, snap: snap)
            if r.mode == "reset" {
                await store.resetForFullSync()
                cursor = 0
                snap = nil
                continue
            }
            await store.apply(r.changes)
            report.pulled += r.changes.count
            cursor = r.cursor
            snap = r.snap
            await store.saveCursor(cursor, snap: snap)
            if !r.hasMore { return }
        }
    }
}

/// Einfache Speicherimplementierung (Tests, Vorschauen).
public actor InMemorySyncStore: SyncStore {
    public struct Entry: Sendable, Equatable {
        public var resource: String
        public var version: Int
        public var server: RecordData
        public var local: RecordData?
    }

    public private(set) var records: [String: Entry] = [:]       // Schlüssel: resource:uuid
    public private(set) var pending: [Mutation] = []
    public private(set) var conflicts: [MutationResult] = []
    public private(set) var rejected: [MutationResult] = []
    private var storedCursor = 0
    private var storedSnap: String?

    public init() {}

    public static func key(_ resource: String, _ id: String) -> String { "\(resource):\(id)" }

    public func cursor() -> Int { storedCursor }
    public func snapToken() -> String? { storedSnap }
    public func saveCursor(_ cursor: Int, snap: String?) { storedCursor = cursor; storedSnap = snap }

    public func apply(_ changes: [RecordChange]) {
        for c in changes {
            let k = Self.key(c.resource, c.id)
            if c.deleted {
                records[k] = nil
                continue
            }
            let hasPending = pending.contains { $0.resource == c.resource && $0.recordId == c.id }
            var e = records[k] ?? Entry(resource: c.resource, version: 0, server: [:], local: nil)
            e.server = c.data ?? [:]
            e.version = c.version ?? e.version
            if !hasPending { e.local = nil }
            records[k] = e
        }
    }

    /// Lokale Änderung erfassen (wie es die App tut).
    public func enqueue(_ m: Mutation) {
        pending.append(m)
        let k = Self.key(m.resource, m.recordId)
        var e = records[k] ?? Entry(resource: m.resource, version: 0, server: [:], local: nil)
        if m.op == .delete {
            records[k] = nil
        } else {
            e.local = (e.local ?? [:]).merging(m.data) { _, new in new }
            records[k] = e
        }
    }

    public func pendingMutations(limit: Int) -> [Mutation] { Array(pending.prefix(limit)) }

    public func markApplied(_ result: MutationResult) {
        pending.removeAll { $0.mutationId == result.mutationId }
        if let rec = result.record { apply([rec]) }
    }

    public func markConflict(_ result: MutationResult) {
        pending.removeAll { $0.mutationId == result.mutationId }
        conflicts.append(result)
        if let rec = result.record {
            let k = Self.key(rec.resource, rec.id)
            records[k]?.server = rec.data ?? [:]
            records[k]?.version = rec.version ?? 0
        }
    }

    public func markRejected(_ result: MutationResult) {
        pending.removeAll { $0.mutationId == result.mutationId }
        rejected.append(result)
    }

    public func resetForFullSync() {
        records = records.filter { $0.value.local != nil }
        storedCursor = 0
        storedSnap = nil
    }

    public func value(_ resource: String, _ id: String, _ field: String) -> JSONValue? {
        guard let e = records[Self.key(resource, id)] else { return nil }
        return e.local?[field] ?? e.server[field]
    }
}
