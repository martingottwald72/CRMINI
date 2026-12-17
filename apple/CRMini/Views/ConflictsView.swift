import SwiftUI
import SwiftData
import CRMiniKit

/// Konflikte (gleichzeitige Änderung im Web und in der App) und vom Server abgelehnte Änderungen – nichts geht verloren,
/// die Person entscheidet je Änderung.
struct ConflictsView: View {
    @Environment(AppState.self) private var app
    @Query(filter: #Predicate<PendingChange> { $0.state != "pending" }, sort: [SortDescriptor(\PendingChange.createdAt)])
    private var problems: [PendingChange]

    var body: some View {
        List {
            ForEach(problems) { p in
                VStack(alignment: .leading, spacing: 8) {
                    HStack {
                        Image(systemName: p.state == "conflict" ? "arrow.triangle.branch" : "xmark.octagon")
                            .foregroundStyle(p.state == "conflict" ? Color.orange : Color.red)
                            .accessibilityLabel(p.state == "conflict" ? "Konflikt" : "Abgelehnt")
                        Text(title(p)).font(.headline)
                    }
                    Text(p.state == "conflict" ? "Der Eintrag wurde zwischenzeitlich auf dem Server geändert." : "Vom Server abgelehnt: \(p.message ?? "unbekannter Grund")")
                        .font(.subheadline).foregroundStyle(Color.subdued)
                    let mine = JSONCoding.decode(p.dataJSON)
                    let server = JSONCoding.decode(p.serverJSON)
                    Grid(alignment: .leading, horizontalSpacing: 12, verticalSpacing: 4) {
                        GridRow {
                            Text("Feld").font(.caption.bold())
                            Text("Meine Änderung").font(.caption.bold())
                            if p.state == "conflict" { Text("Server").font(.caption.bold()) }
                        }
                        ForEach(mine.keys.sorted(), id: \.self) { k in
                            GridRow {
                                Text(label(p.resource, k)).font(.caption)
                                Text(mine[k]?.stringValue ?? "–").font(.caption)
                                if p.state == "conflict" { Text(server[k]?.stringValue ?? "–").font(.caption) }
                            }
                        }
                    }
                    HStack {
                        if p.state == "conflict" {
                            Button("Meine Änderung behalten") {
                                app.repository.resolveKeepMine(p)
                                app.scheduleSync()
                            }
                            .buttonStyle(.borderedProminent)
                            Button("Serverstand übernehmen") { app.repository.resolveTakeServer(p) }
                        } else {
                            Button("Verwerfen") { app.repository.resolveTakeServer(p) }
                        }
                    }
                }
                .padding(.vertical, 4)
            }
        }
        .overlay {
            if problems.isEmpty {
                ContentUnavailableView("Keine Konflikte", systemImage: "checkmark.seal", description: Text("Alle Änderungen sind mit dem Server abgeglichen."))
            }
        }
        .contentListStyle()
        .navigationTitle("Konflikte")
    }

    private func title(_ p: PendingChange) -> String {
        let schema = ResourceSchema.of(p.resource)
        let name = app.repository.record(p.resource, p.recordUUID)?.title
        return "\(schema.singular): \(name ?? "gelöschter Eintrag")"
    }

    private func label(_ resource: String, _ key: String) -> String {
        ResourceSchema.of(resource).fields.first(where: { $0.key == key })?.label ?? key
    }
}
