import SwiftUI
import SwiftData
import QuickLook
import CRMiniKit

/// Verlauf eines Datensatzes wie im Web („Verlauf & nächste Schritte“): Notizen, Anrufe, Termine, E-Mails, Aufgaben
/// und Systemeinträge (z. B. Statuswechsel), neueste zuerst. Kommt aus dem lokalen Abgleich und ist daher offline sichtbar.
struct TimelineSection: View {
    let field: String
    let uuid: String
    @Environment(AppState.self) private var app
    @Query private var activities: [CRMRecord]

    init(field: String, uuid: String) {
        self.field = field
        self.uuid = uuid
        _activities = Query(filter: #Predicate<CRMRecord> { $0.resource == "activity" })
    }

    private static func when(_ a: CRMRecord) -> Date? {
        a.date("done_at") ?? a.date("due_at") ?? a.date("created_at") ?? a.updatedAt
    }

    var body: some View {
        let items = activities
            .filter { $0[field]?.stringValue == uuid }
            .sorted { (Self.when($0) ?? .distantPast) > (Self.when($1) ?? .distantPast) }
        Section {
            if items.isEmpty {
                Text("Noch kein Verlauf.").foregroundStyle(.subdued)
            }
            ForEach(items.prefix(100)) { a in
                NavigationLink {
                    RecordDetailView(resource: "activity", uuid: a.uuid)
                } label: {
                    TimelineRow(activity: a, when: Self.when(a))
                }
            }
        } header: {
            Text(items.isEmpty ? "Verlauf" : "Verlauf (\(items.count))")
        }
    }
}

private struct TimelineRow: View {
    let activity: CRMRecord
    let when: Date?
    @ScaledMetric(relativeTo: .body) private var iconWidth: CGFloat = 22

    private var type: String { activity.string("type") }
    private var isOpenTask: Bool { (activity["done_at"]?.isNull ?? true) && ["task", "call", "meeting"].contains(type) }

    private var symbol: String {
        switch type {
        case "call": return "phone"
        case "meeting": return "person.2"
        case "email": return "envelope"
        case "note": return "note.text"
        case "task": return isOpenTask ? "circle" : "checkmark.circle"
        case "system": return "clock.arrow.circlepath"
        default: return "text.bubble"
        }
    }

    var body: some View {
        HStack(alignment: .firstTextBaseline, spacing: 10) {
            Image(systemName: symbol)
                .foregroundStyle(type == "system" ? AnyShapeStyle(.secondary) : AnyShapeStyle(.tint))
                .frame(width: iconWidth)
                .accessibilityHidden(true)
            VStack(alignment: .leading, spacing: 2) {
                Text(activity.title).font(.body)
                let note = activity.string("body")
                if !note.isEmpty {
                    Text(note).font(.subheadline).foregroundStyle(.subdued).lineLimit(3)
                }
                HStack(spacing: 4) {
                    Text(Labels.value("activity.type", type))
                    if let when {
                        Text("·")
                        Text(isOpenTask ? "fällig \(when.formatted(date: .abbreviated, time: .shortened))" : when.formatted(date: .abbreviated, time: .shortened))
                    }
                }
                .font(.caption).foregroundStyle(.subdued)
            }
        }
        .padding(.vertical, 2)
        .accessibilityElement(children: .combine)
    }
}

/// Dateien eines Datensatzes (Anhänge aus der Weboberfläche). Liste und Inhalte kommen live vom Server,
/// Inhalte werden nur auf Abruf geladen und in der Systemvorschau (Quick Look) geöffnet.
struct FilesSection: View {
    let resource: String
    let uuid: String
    @Environment(AppState.self) private var app
    @State private var files: [RecordFile]?
    @State private var error: String?
    @State private var loadingId: Int?
    @State private var preview: URL?

    static let resources: Set<String> = ["case", "quote", "contract", "company", "contact", "opportunity", "project", "lead", "order"]

    var body: some View {
        Section {
            if let files {
                if files.isEmpty {
                    Text("Noch keine Dateien.").foregroundStyle(.subdued)
                }
                ForEach(files) { f in
                    Button {
                        open(f)
                    } label: {
                        FileRow(file: f, loading: loadingId == f.id)
                    }
                    .buttonStyle(.plain)
                    .disabled(loadingId != nil)
                    .accessibilityHint("Öffnet die Vorschau")
                }
            } else if error == nil {
                ProgressView()
            }
            if let error {
                Text(error).foregroundStyle(.subdued)
                Button("Erneut versuchen") { Task { await load() } }
            }
        } header: {
            Text(files.map { $0.isEmpty ? "Dateien" : "Dateien (\($0.count))" } ?? "Dateien")
        } footer: {
            if files != nil { Text("Dateien fügen Sie in der Weboberfläche hinzu.") }
        }
        .task(id: uuid) { await load() }
        .quickLookPreview($preview)
    }

    private func load() async {
        error = nil
        do {
            files = try await app.files(resource, uuid).items
        } catch let e as APIError where e.status == 404 {
            files = []   // noch nicht übertragener oder nicht mehr sichtbarer Datensatz
        } catch {
            if files == nil { self.error = "Dateien sind nur mit Verbindung zum Server verfügbar." }
        }
    }

    private func open(_ f: RecordFile) {
        loadingId = f.id
        Task {
            defer { loadingId = nil }
            do {
                preview = try await app.openFile(f)
            } catch {
                self.error = "„\(f.filename)“ konnte nicht geladen werden. \(AppState.userMessage(error))"
            }
        }
    }
}

private struct FileRow: View {
    let file: RecordFile
    let loading: Bool
    @ScaledMetric(relativeTo: .body) private var iconWidth: CGFloat = 22

    private var symbol: String {
        if file.mime.hasPrefix("image/") { return "photo" }
        if file.mime == "application/pdf" { return "doc.richtext" }
        if file.mime.contains("spreadsheet") || file.mime == "text/csv" { return "tablecells" }
        if file.mime.contains("presentation") { return "rectangle.on.rectangle" }
        if file.mime == "application/zip" { return "doc.zipper" }
        if file.mime == "message/rfc822" || file.mime.contains("outlook") { return "envelope" }
        return "doc.text"
    }

    private var details: String {
        var parts = [ByteCountFormatter.string(fromByteCount: Int64(file.sizeBytes), countStyle: .file)]
        if let d = Fmt.serverDate(file.createdAt) { parts.append(d.formatted(date: .abbreviated, time: .omitted)) }
        if let u = file.uploader, !u.isEmpty { parts.append(u) }
        return parts.joined(separator: " · ")
    }

    var body: some View {
        HStack(alignment: .firstTextBaseline, spacing: 10) {
            Image(systemName: symbol)
                .foregroundStyle(.tint)
                .frame(width: iconWidth)
                .accessibilityHidden(true)
            VStack(alignment: .leading, spacing: 2) {
                Text(file.filename).font(.body).foregroundStyle(.primary)
                Text(details).font(.caption).foregroundStyle(.subdued)
            }
            Spacer(minLength: 4)
            if loading {
                ProgressView().controlSize(.small)
            }
        }
        .padding(.vertical, 2)
        .contentShape(Rectangle())
    }
}
