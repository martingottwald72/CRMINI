import XCTest
@testable import CRMiniKit

final class SyncEngineTests: XCTestCase {
    var server: FakeServer!
    var store: InMemorySyncStore!
    var engine: SyncEngine!

    override func setUp() {
        server = FakeServer()
        let s = server!
        MockURLProtocol.handler = { s.handle($0) }
        store = InMemorySyncStore()
        let api = APIClient(baseURL: URL(string: "https://crm.example.org")!, token: "crm_test", session: MockURLProtocol.session())
        engine = SyncEngine(api: api, store: store)
    }

    func testInitialSyncPagesThroughAllRecords() async throws {
        for i in 1...5 {
            server.write("00000000-0000-4000-8000-00000000000\(i)", .init(resource: "company", version: 1, data: ["name": .string("Firma \(i)")]))
        }
        let report = try await engine.sync()
        XCTAssertEqual(report.pulled, 5)
        let count = await store.records.count
        XCTAssertEqual(count, 5)
        let cursor = await store.cursor()
        XCTAssertEqual(cursor, 5)
    }

    func testDeltaAndTombstone() async throws {
        let id = "00000000-0000-4000-8000-000000000001"
        server.write(id, .init(resource: "company", version: 1, data: ["name": .string("Alt")]))
        try await engine.sync()
        server.write(id, .init(resource: "company", version: 2, data: ["name": .string("Neu")]))
        try await engine.sync()
        let name = await store.value("company", id, "name")
        XCTAssertEqual(name, .string("Neu"))
        server.records[id]?.deleted = true
        server.log.append(id)
        try await engine.sync()
        let exists = await store.records[InMemorySyncStore.key("company", id)]
        XCTAssertNil(exists, "Tombstone entfernt den Datensatz lokal")
    }

    func testOfflineCreateIsPushedOnceEvenIfRetried() async throws {
        let id = UUID().uuidString.lowercased()
        let m = Mutation(resource: "contact", op: .create, recordId: id, baseVersion: nil, data: ["last_name": .string("Offline")])
        await store.enqueue(m)
        server.failNextPush = true
        do { try await engine.sync(); XCTFail("Netzfehler erwartet") } catch {}
        let stillPending = await store.pending.count
        XCTAssertEqual(stillPending, 1, "Mutation bleibt bei Fehler erhalten")
        try await engine.sync()
        XCTAssertEqual(server.records.count, 1)
        // Wiederholung derselben Mutation (z. B. Antwort ging verloren) erzeugt keine Dublette
        await store.enqueue(m)
        try await engine.sync()
        XCTAssertEqual(server.records.count, 1)
        let pending = await store.pending.count
        XCTAssertEqual(pending, 0)
    }

    func testConflictKeepsServerStateAndReportsConflict() async throws {
        let id = "00000000-0000-4000-8000-000000000009"
        server.write(id, .init(resource: "company", version: 1, data: ["city": .string("Kiel")]))
        try await engine.sync()
        server.write(id, .init(resource: "company", version: 2, data: ["city": .string("Lübeck")]))   // Änderung im Web
        await store.enqueue(Mutation(resource: "company", op: .update, recordId: id, baseVersion: 1, data: ["city": .string("Hamburg")]))
        let report = try await engine.sync()
        XCTAssertEqual(report.conflicts, 1)
        XCTAssertEqual(server.records[id]?.data["city"], .string("Lübeck"), "Server unverändert")
        let conflicts = await store.conflicts.count
        XCTAssertEqual(conflicts, 1)
    }

    func testUnauthorizedSurfacesAsAPIError() async throws {
        let api = APIClient(baseURL: URL(string: "https://crm.example.org")!, token: "falsch", session: MockURLProtocol.session())
        let e = SyncEngine(api: api, store: InMemorySyncStore())
        do {
            try await e.sync()
            XCTFail("401 erwartet")
        } catch let err as APIError {
            XCTAssertTrue(err.isUnauthorized)
            XCTAssertEqual(err.message, "Anmeldung erforderlich.")
        }
    }
}

final class FormattingTests: XCTestCase {
    func testParseMoney() {
        XCTAssertEqual(Fmt.parseMoney("1.234,56"), 123456)
        XCTAssertEqual(Fmt.parseMoney("1234.5"), 123450)
        XCTAssertEqual(Fmt.parseMoney("12 €"), 1200)
        XCTAssertEqual(Fmt.parseMoney(""), 0)
        XCTAssertNil(Fmt.parseMoney("abc"))
        XCTAssertNil(Fmt.parseMoney("-5"))
    }

    func testServerDates() {
        let d = Fmt.serverDate("2026-12-16 09:30:00")
        XCTAssertNotNil(d)
        XCTAssertEqual(Fmt.serverString(d!), "2026-12-16 09:30:00")
        XCTAssertEqual(Fmt.dayString(Fmt.serverDate("2026-12-16")!), "2026-12-16")
    }

    func testJSONValueRoundTrip() throws {
        let src: RecordData = ["a": .int(3), "b": .string("x"), "c": .null, "d": .bool(true), "e": .double(1.5)]
        let back = JSONCoding.decode(JSONCoding.encode(src))
        XCTAssertEqual(back["a"]?.intValue, 3)
        XCTAssertEqual(back["b"]?.stringValue, "x")
        XCTAssertTrue(back["c"]?.isNull ?? false)
        XCTAssertEqual(back["e"]?.doubleValue, 1.5)
    }
}
