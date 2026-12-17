import SwiftUI
import SwiftData
import CRMiniKit

/// Liste einer Ressource mit Suche, Filter, Anlegen und Wischaktionen – vollständig offline.
struct RecordListView: View {
    let schema: ResourceSchema
    @Binding var selection: String?
    @Environment(AppState.self) private var app
    @Query private var records: [CRMRecord]
    @State private var search = ""
    @State private var filter = "open"
    @State private var showNew = false
    @State private var toDelete: CRMRecord?

    init(schema: ResourceSchema, selection: Binding<String?>) {
        self.schema = schema
        _selection = selection
        let r = schema.resource
        _records = Query(filter: #Predicate<CRMRecord> { $0.resource == r }, sort: [SortDescriptor(\CRMRecord.title)])
    }

    private var filters: [(String, String)] {
        switch schema.resource {
        case "case": return [("open", "Offen"), ("mine", "Mir zugewiesen"), ("all", "Alle")]
        case "activity": return [("open", "Offen"), ("all", "Alle")]
        case "lead": return [("open", "Offen"), ("all", "Alle")]
        case "contract": return [("open", "Laufend"), ("all", "Alle")]
        case "campaign": return [("open", "Laufend & geplant"), ("all", "Alle")]
        default: return []
        }
    }

    private var visible: [CRMRecord] {
        let q = search.lowercased().trimmingCharacters(in: .whitespaces)
        return records.filter { r in
            (q.isEmpty || r.searchText.contains(q)) && matchesFilter(r)
        }.sorted(by: sortOrder)
    }

    private func matchesFilter(_ r: CRMRecord) -> Bool {
        guard !filters.isEmpty, filter != "all" else { return true }
        switch schema.resource {
        case "case":
            let open = ["new", "open", "pending"].contains(r.status)
            return filter == "mine" ? open && r.int("assignee_user_id") == app.user?.id : open
        case "activity": return r["done_at"]?.isNull ?? true
        case "lead": return !["converted", "disqualified"].contains(r.status)
        case "contract": return ["active", "notice_given", "draft"].contains(r.status)
        case "campaign": return ["planned", "active", "paused"].contains(r.status)
        default: return true
        }
    }

    private func sortOrder(_ a: CRMRecord, _ b: CRMRecord) -> Bool {
        switch schema.resource {
        case "activity", "case":
            return (a.sortDate ?? .distantFuture) < (b.sortDate ?? .distantFuture)
        case "opportunity", "contract", "order":
            return a.amountCents > b.amountCents
        default:
            return a.title.localizedStandardCompare(b.title) == .orderedAscending
        }
    }

    var body: some View {
        List(selection: $selection) {
            if !filters.isEmpty {
                Picker("Ansicht", selection: $filter) {
                    ForEach(filters, id: \.0) { Text($0.1).tag($0.0) }
                }
                .pickerStyle(.segmented)
                .labelsHidden()
                .listRowSeparator(.hidden)
            }
            ForEach(visible) { rec in
                RecordRow(record: rec)
                    .accessibilityIdentifier("record.row")
                    .tag(rec.key)
                    .swipeActions(edge: .trailing) {
                        if schema.canEdit && app.can("\(schema.resource).delete") {
                            Button(role: .destructive) { toDelete = rec } label: { Label("Löschen", systemImage: "trash") }
                        }
                    }
                    .swipeActions(edge: .leading) {
                        if schema.resource == "activity", rec["done_at"]?.isNull ?? true {
                            Button {
                                app.repository.update(rec, changes: ["done_at": .string(Fmt.serverString(Date()))])
                                app.scheduleSync()
                            } label: { Label("Erledigt", systemImage: "checkmark") }
                            .tint(.green)
                        }
                    }
                    .contextMenu {
                        if schema.canEdit && app.can("\(schema.resource).delete") {
                            Button("Löschen", systemImage: "trash", role: .destructive) { toDelete = rec }
                        }
                    }
            }
        }
        .overlay {
            if visible.isEmpty {
                if search.isEmpty {
                    ContentUnavailableView("Keine \(schema.plural)", systemImage: schema.symbol,
                                           description: Text(schema.canCreate ? "Legen Sie den ersten Eintrag an – auch offline." : "Einträge entstehen in der Web-Version und erscheinen hier automatisch."))
                } else {
                    ContentUnavailableView.search(text: search)
                }
            }
        }
        .searchable(text: $search, prompt: "\(schema.plural) durchsuchen")
        .contentListStyle()
        .navigationTitle(schema.plural)
        .refreshable { await app.syncNow() }
        .toolbar {
            if schema.canCreate && app.can("\(schema.resource).create") {
                ToolbarItem(placement: .primaryAction) {
                    Button { showNew = true } label: { Label("Neu", systemImage: "plus") }
                        .keyboardShortcut("n", modifiers: [.command])
                }
            }
        }
        .sheet(isPresented: $showNew) {
            RecordEditView(schema: schema, record: nil) { created in
                selection = created?.key
            }
        }
        .confirmationDialog("Eintrag löschen?", isPresented: Binding(get: { toDelete != nil }, set: { if !$0 { toDelete = nil } }), titleVisibility: .visible) {
            Button("Löschen", role: .destructive) {
                if let rec = toDelete {
                    if selection == rec.key { selection = nil }
                    app.repository.delete(rec)
                    app.scheduleSync()
                }
                toDelete = nil
            }
        } message: {
            Text("Der Eintrag wird auch auf dem Server gelöscht.")
        }
    }
}

struct RecordRow: View {
    let record: CRMRecord
    @Environment(AppState.self) private var app
    @ScaledMetric(relativeTo: .body) private var iconWidth: CGFloat = 22

    var body: some View {
        HStack(alignment: .firstTextBaseline, spacing: 10) {
            Image(systemName: ResourceSchema.of(record.resource).symbol)
                .foregroundStyle(.tint)
                .frame(width: iconWidth)
                .accessibilityHidden(true)
            VStack(alignment: .leading, spacing: 2) {
                Text(record.title).font(.body)
                if !subtitle.isEmpty {
                    Text(subtitle).font(.subheadline).foregroundStyle(.subdued)
                }
            }
            Spacer(minLength: 4)
            VStack(alignment: .trailing, spacing: 2) {
                if record.amountCents != 0 {
                    Text(Fmt.money(record.amountCents)).font(.subheadline).monospacedDigit()
                }
                if let d = record.sortDate {
                    // Überfällig nicht nur über Farbe kenntlich machen (HIG: Accessibility – Color)
                    HStack(spacing: 3) {
                        if overdue {
                            Image(systemName: "exclamationmark.circle.fill").accessibilityHidden(true)
                        }
                        Text(d, format: .dateTime.day().month().year())
                    }
                    .font(.caption).foregroundStyle(overdue ? AnyShapeStyle(Color.red) : .subdued)
                    .accessibilityLabel(overdue ? Text("überfällig seit \(d.formatted(date: .abbreviated, time: .omitted))") : Text(d.formatted(date: .abbreviated, time: .omitted)))
                }
            }
            if record.hasConflict {
                Image(systemName: "exclamationmark.triangle.fill").foregroundStyle(.orange).accessibilityLabel("Konflikt")
            } else if record.hasLocalChanges {
                Image(systemName: "icloud.and.arrow.up").foregroundStyle(.secondary).accessibilityLabel("Noch nicht übertragen")
            }
        }
        .padding(.vertical, 2)
        .accessibilityElement(children: .combine)
    }

    private var subtitle: String {
        if record.resource == "opportunity", let s = app.meta.stage(record.int("stage_id")) { return s.name }
        return record.subtitle
    }

    private var overdue: Bool {
        guard let d = record.sortDate, ["activity", "case"].contains(record.resource) else { return false }
        let open = record.resource == "activity" ? (record["done_at"]?.isNull ?? true) : ["new", "open", "pending"].contains(record.status)
        return open && d < Date()
    }
}
