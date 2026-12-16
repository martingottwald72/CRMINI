import Foundation
@testable import CRMiniKit

/// Simulierter Server für Tests: beantwortet /api/v1/sync (GET/POST) aus einem In-Memory-Zustand.
final class MockURLProtocol: URLProtocol {
    nonisolated(unsafe) static var handler: ((URLRequest) -> (Int, Data))?

    override class func canInit(with request: URLRequest) -> Bool { true }
    override class func canonicalRequest(for request: URLRequest) -> URLRequest { request }

    override func startLoading() {
        var req = request
        if req.httpBody == nil, let stream = req.httpBodyStream {
            stream.open()
            var data = Data()
            let size = 4096
            let buf = UnsafeMutablePointer<UInt8>.allocate(capacity: size)
            while stream.hasBytesAvailable {
                let n = stream.read(buf, maxLength: size)
                if n <= 0 { break }
                data.append(buf, count: n)
            }
            buf.deallocate()
            stream.close()
            req.httpBody = data
        }
        let (status, body) = Self.handler?(req) ?? (500, Data())
        let resp = HTTPURLResponse(url: request.url!, statusCode: status, httpVersion: "HTTP/1.1", headerFields: ["Content-Type": "application/json"])!
        client?.urlProtocol(self, didReceive: resp, cacheStoragePolicy: .notAllowed)
        client?.urlProtocol(self, didLoad: body)
        client?.urlProtocolDidFinishLoading(self)
    }

    override func stopLoading() {}

    static func session() -> URLSession {
        let cfg = URLSessionConfiguration.ephemeral
        cfg.protocolClasses = [MockURLProtocol.self]
        return URLSession(configuration: cfg)
    }
}

/// Minimaler Server-Zustand mit Änderungsprotokoll und Versionen – spiegelt das Verhalten der PHP-API.
final class FakeServer: @unchecked Sendable {
    struct Rec { var resource: String; var version: Int; var data: RecordData; var deleted = false }
    var records: [String: Rec] = [:]   // uuid → Rec
    var log: [String] = []             // seq-1 → uuid
    var seenMutations: [String: MutationResult] = [:]
    var pageSize = 2
    var failNextPush = false

    func write(_ uuid: String, _ rec: Rec) {
        records[uuid] = rec
        log.append(uuid)
    }

    func change(_ uuid: String) -> RecordChange {
        let r = records[uuid]!
        return r.deleted ? RecordChange(resource: r.resource, id: uuid, deleted: true)
            : RecordChange(resource: r.resource, id: uuid, deleted: false, version: r.version, data: r.data)
    }

    func handle(_ req: URLRequest) -> (Int, Data) {
        let comps = URLComponents(url: req.url!, resolvingAgainstBaseURL: false)!
        guard comps.path == "/api/v1/sync" else { return (404, Data(#"{"error":{"status":404,"message":"nf"}}"#.utf8)) }
        if req.value(forHTTPHeaderField: "Authorization") != "Bearer crm_test" {
            return (401, Data(#"{"error":{"status":401,"message":"Anmeldung erforderlich."}}"#.utf8))
        }
        let enc = JSONEncoder()
        if req.httpMethod == "POST" {
            if failNextPush { failNextPush = false; return (503, Data(#"{"error":{"status":503,"message":"Wartung"}}"#.utf8)) }
            let body = try! JSONDecoder().decode(PushRequest.self, from: req.httpBody ?? Data())
            var results: [MutationResult] = []
            for m in body.mutations {
                if var prev = seenMutations[m.mutationId] { prev.replayed = true; results.append(prev); continue }
                var result: MutationResult
                switch m.op {
                case .create:
                    write(m.recordId, Rec(resource: m.resource, version: 1, data: m.data))
                    result = MutationResult(mutationId: m.mutationId, status: .applied, record: change(m.recordId))
                case .update:
                    guard var r = records[m.recordId] else {
                        result = MutationResult(mutationId: m.mutationId, status: .rejected, error: "nicht gefunden"); break
                    }
                    if let base = m.baseVersion, base != r.version {
                        result = MutationResult(mutationId: m.mutationId, status: .conflict, error: "geändert", record: change(m.recordId))
                        results.append(result)
                        continue
                    }
                    r.data.merge(m.data) { _, new in new }
                    r.version += 1
                    write(m.recordId, r)
                    result = MutationResult(mutationId: m.mutationId, status: .applied, record: change(m.recordId))
                case .delete:
                    records[m.recordId]?.deleted = true
                    log.append(m.recordId)
                    result = MutationResult(mutationId: m.mutationId, status: .applied, record: change(m.recordId))
                }
                seenMutations[m.mutationId] = result
                results.append(result)
            }
            return (200, try! enc.encode(PushResponse(results: results)))
        }
        let cursor = Int(comps.queryItems?.first(where: { $0.name == "cursor" })?.value ?? "0") ?? 0
        // Delta über das Protokoll (Snapshot = Delta ab 0 in diesem Fake)
        let pending = log.enumerated().filter { $0.offset + 1 > cursor }
        var seen = Set<String>()
        var changes: [RecordChange] = []
        var next = cursor
        for (i, uuid) in pending {
            if changes.count >= pageSize { break }
            next = i + 1
            if seen.insert(uuid).inserted { changes.append(change(uuid)) }
        }
        let hasMore = next < log.count
        let resp = PullResponse(mode: cursor == 0 ? "snapshot" : "delta", cursor: next, changes: changes, hasMore: hasMore, snap: nil)
        return (200, try! enc.encode(resp))
    }
}
