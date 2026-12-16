import XCTest
@testable import CRMiniKit

/// Ende-zu-Ende gegen den echten PHP-Server (nur wenn CRMINI_IT_URL gesetzt ist – in der CI).
final class IntegrationTests: XCTestCase {
    private var env: [String: String] { ProcessInfo.processInfo.environment }

    private func client() async throws -> APIClient {
        guard let s = env["CRMINI_IT_URL"], let url = URL(string: s) else { throw XCTSkip("CRMINI_IT_URL nicht gesetzt") }
        let api = APIClient(baseURL: url)
        _ = try await api.login(email: env["CRMINI_IT_EMAIL"] ?? "", password: env["CRMINI_IT_PASSWORD"] ?? "", tenant: env["CRMINI_IT_TENANT"], deviceName: "CI", platform: "macOS")
        return api
    }

    func testFullSyncRoundTripAgainstRealServer() async throws {
        let apiA = try await client()
        let apiB = try await client()
        let meta = try await apiA.meta()
        XCTAssertFalse(meta.allStages.isEmpty, "Pipeline-Phasen geliefert")

        // 1) Erstabgleich
        let storeA = InMemorySyncStore()
        let engineA = SyncEngine(api: apiA, store: storeA)
        let first = try await engineA.sync()
        XCTAssertGreaterThan(first.pulled, 5, "Demo-Daten kommen an")

        // 2) Offline anlegen → Push → Serverstand mit Version 1
        let id = UUID().uuidString.lowercased()
        await storeA.enqueue(Mutation(resource: "company", op: .create, recordId: id, baseVersion: nil, data: ["name": .string("IT-Firma"), "city": .string("Kiel")]))
        let r1 = try await engineA.sync()
        XCTAssertEqual(r1.pushed, 1)
        let rec = await storeA.records[InMemorySyncStore.key("company", id)]
        XCTAssertEqual(rec?.version, 1)

        // 3) Zweites Gerät ändert (wie die Web-Version), erstes Gerät mit alter Basis → Konflikt
        let storeB = InMemorySyncStore()
        let engineB = SyncEngine(api: apiB, store: storeB)
        try await engineB.sync()
        await storeB.enqueue(Mutation(resource: "company", op: .update, recordId: id, baseVersion: 1, data: ["city": .string("Lübeck")]))
        let rB = try await engineB.sync()
        XCTAssertEqual(rB.pushed, 1)
        await storeA.enqueue(Mutation(resource: "company", op: .update, recordId: id, baseVersion: 1, data: ["city": .string("Hamburg")]))
        let rA = try await engineA.sync()
        XCTAssertEqual(rA.conflicts, 1, "Konflikt erkannt")
        let city = await storeA.value("company", id, "city")
        XCTAssertEqual(city, .string("Lübeck"), "Serverstand übernommen")

        // 4) Löschen auf Gerät B → Tombstone auf Gerät A
        await storeB.enqueue(Mutation(resource: "company", op: .delete, recordId: id, baseVersion: 2, data: [:]))
        try await engineB.sync()
        try await engineA.sync()
        let gone = await storeA.records[InMemorySyncStore.key("company", id)]
        XCTAssertNil(gone, "Löschung kommt als Tombstone an")

        // 5) Auswertung vom Server
        let report = try await apiA.report("sales")
        XCTAssertNotNil(report["win_rate"], "Vertriebsbericht")
    }
}
