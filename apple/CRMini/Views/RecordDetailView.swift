import SwiftUI
import SwiftData
import CRMiniKit

/// Detailansicht mit Feldern, Bezügen (Kundensicht) und Fachaktionen je Ressource.
struct RecordDetailView: View {
    let resource: String
    let uuid: String
    @Environment(AppState.self) private var app
    @Query private var matches: [CRMRecord]
    @State private var editing = false
    @State private var replying = false
    @State private var newActivity = false
    @State private var newCase = false
    @State private var message: String?
    @State private var confirmDelete = false

    init(resource: String, uuid: String) {
        self.resource = resource
        self.uuid = uuid
        let key = "\(resource):\(uuid)"
        _matches = Query(filter: #Predicate<CRMRecord> { $0.key == key })
    }

    private var schema: ResourceSchema { ResourceSchema.of(resource) }

    var body: some View {
        if let rec = matches.first {
            content(rec)
        } else {
            ContentUnavailableView("Nicht (mehr) verfügbar", systemImage: "questionmark.folder",
                                   description: Text("Der Eintrag wurde gelöscht oder ist für Sie nicht mehr sichtbar."))
        }
    }

    @ViewBuilder
    private func content(_ rec: CRMRecord) -> some View {
        Form {
            if rec.hasConflict {
                Section {
                    Label("Diese Änderung kollidiert mit einer Änderung auf dem Server. Lösen Sie den Konflikt unter „Konflikte“.", systemImage: "exclamationmark.triangle.fill")
                        .foregroundStyle(.orange)
                }
            }
            Section(schema.singular) {
                ForEach(schema.fields) { f in
                    if let text = display(rec, f), !text.isEmpty {
                        InfoRow(f.label) {
                            fieldValue(f, text: text, rec: rec)
                        }
                    }
                }
            }
            actions(rec)
            related(rec)
            if let message {
                Section { Text(message).foregroundStyle(.subdued) }
            }
        }
        .formStyle(.grouped)
        .headerProminence(.increased)
        .navigationTitle(rec.title)
        .toolbar {
            if schema.canEdit && app.can("\(resource).update") {
                ToolbarItem(placement: .primaryAction) {
                    Button { editing = true } label: { Label("Bearbeiten", systemImage: "pencil") }
                        .keyboardShortcut("e", modifiers: [.command, .shift])   // ⌘E ist systemweit „Auswahl suchen“
                }
            }
            if schema.canEdit && app.can("\(resource).delete") {
                ToolbarItem(placement: .secondaryAction) {
                    Button(role: .destructive) { confirmDelete = true } label: { Label("Löschen", systemImage: "trash") }
                        .keyboardShortcut(.delete, modifiers: [.command])
                }
            }
        }
        .confirmationDialog("Eintrag löschen?", isPresented: $confirmDelete, titleVisibility: .visible) {
            Button("Löschen", role: .destructive) {
                app.repository.delete(rec)
                app.scheduleSync()
            }
        } message: {
            Text("Der Eintrag wird auch auf dem Server gelöscht.")
        }
        .sheet(isPresented: $editing) { RecordEditView(schema: schema, record: rec) }
        .sheet(isPresented: $replying) { CaseReplyView(caseRecord: rec) }
        .sheet(isPresented: $newActivity) {
            RecordEditView(schema: .of("activity"), record: nil, preset: activityPreset(rec))
        }
        .sheet(isPresented: $newCase) {
            RecordEditView(schema: .of("case"), record: nil, preset: casePreset(rec))
        }
    }

    // MARK: - Felder

    private func display(_ rec: CRMRecord, _ f: FieldDef) -> String? {
        guard let v = rec[f.key], !v.isNull else { return nil }
        let s = v.stringValue ?? ""
        switch f.kind {
        case .money: return Fmt.money(v.intValue)
        case .choice(let e): return Labels.value(e, s)
        case .stage: return app.meta.stage(v.intValue)?.name ?? s
        case .member: return app.meta.member(v.intValue).map { $0.name.isEmpty ? $0.email : $0.name } ?? s
        case .area: return app.meta.areas.first(where: { $0.id == v.intValue })?.name ?? s
        case .reference(let r): return app.repository.record(r, s)?.title ?? "(nicht synchronisiert)"
        case .bool: return v.intValue == 1 ? "Ja" : "Nein"
        case .date: return Fmt.serverDate(s)?.formatted(date: .abbreviated, time: .omitted) ?? s
        case .dateTime: return Fmt.serverDate(s)?.formatted(date: .abbreviated, time: .shortened) ?? s
        default: return s
        }
    }

    @ViewBuilder
    private func fieldValue(_ f: FieldDef, text: String, rec: CRMRecord) -> some View {
        switch f.kind {
        case .email:
            if let url = URL(string: "mailto:\(text)") { Link(text, destination: url) } else { Text(text) }
        case .phone:
            if let url = URL(string: "tel:\(text.filter { "+0123456789".contains($0) })") { Link(text, destination: url) } else { Text(text) }
        case .url:
            if let url = URL(string: text), url.scheme?.hasPrefix("http") == true { Link(text, destination: url) } else { Text(text) }
        case .multiline:
            Text(text).multilineTextAlignment(.leading).textSelection(.enabled)
        default:
            Text(text).textSelection(.enabled)
        }
    }

    // MARK: - Fachaktionen

    @ViewBuilder
    private func actions(_ rec: CRMRecord) -> some View {
        let canUpdate = app.can("\(resource).update")
        switch resource {
        case "case":
            Section("Bearbeitung") {
                if canUpdate {
                    Button { replying = true } label: { Label("Antworten oder Notiz", systemImage: "arrowshape.turn.up.left") }
                    Menu {
                        ForEach(nextCaseStatuses(rec.status), id: \.self) { s in
                            Button(Labels.value("case.status", s)) { set(rec, ["status": .string(s)]) }
                        }
                    } label: { Label("Status ändern", systemImage: "flag") }
                    if rec.int("assignee_user_id") != app.user?.id, let uid = app.user?.id {
                        Button { set(rec, ["assignee_user_id": .int(uid)]) } label: { Label("Mir zuweisen", systemImage: "person.crop.circle.badge.checkmark") }
                    }
                }
            }
            CaseThreadSection(caseUUID: rec.uuid)
        case "opportunity":
            if canUpdate {
                Section("Phase") {
                    Picker("Phase", selection: Binding(get: { rec.int("stage_id") ?? 0 }, set: { new in
                        let kind = app.meta.stage(new)?.kind
                        if kind == "lost" && rec.string("lost_reason").isEmpty {
                            message = "Bitte zuerst einen Verlustgrund eintragen (Bearbeiten)."
                            return
                        }
                        set(rec, ["stage_id": .int(new)])
                    })) {
                        ForEach(app.meta.defaultPipeline?.stages ?? []) { Text($0.name).tag($0.id) }
                    }
                }
            }
        case "lead":
            if canUpdate {
                Section("Qualifizierung") {
                    Menu {
                        ForEach(nextLeadStatuses(rec.status), id: \.self) { s in
                            Button(Labels.value("lead.status", s)) { set(rec, ["status": .string(s)]) }
                        }
                    } label: { Label("Status ändern", systemImage: "flag") }
                    if rec.status == "qualified" && app.can("opportunity.create") {
                        Button {
                            Task {
                                do { try await app.convertLead(rec.uuid); message = "In Verkaufschance überführt." }
                                catch { message = "Überführung braucht eine Verbindung zum Server. \(AppState.userMessage(error))" }
                            }
                        } label: { Label("In Verkaufschance überführen", systemImage: "arrow.right.circle") }
                    }
                }
            }
        case "activity":
            if canUpdate, rec["done_at"]?.isNull ?? true {
                Section { Button { set(rec, ["done_at": .string(Fmt.serverString(Date()))]) } label: { Label("Als erledigt markieren", systemImage: "checkmark.circle") } }
            }
        case "campaign":
            CampaignStatsSection(record: rec)
        default:
            EmptyView()
        }
        if ["company", "contact", "lead", "opportunity", "case"].contains(resource) && app.can("activity.create") {
            Section {
                Button { newActivity = true } label: { Label("Aufgabe oder Notiz hinzufügen", systemImage: "plus.circle") }
                if ["company", "contact"].contains(resource) && app.can("case.create") {
                    Button { newCase = true } label: { Label("Ticket anlegen", systemImage: "lifepreserver") }
                }
            }
        }
    }

    private func set(_ rec: CRMRecord, _ changes: RecordData) {
        app.repository.update(rec, changes: changes)
        app.scheduleSync()
    }

    private func nextCaseStatuses(_ s: String) -> [String] {
        ["new": ["open", "pending", "resolved", "closed"], "open": ["pending", "resolved", "closed"], "pending": ["open", "resolved", "closed"],
         "resolved": ["open", "closed"], "closed": ["open"]][s] ?? []
    }

    private func nextLeadStatuses(_ s: String) -> [String] {
        ["new": ["contacted", "qualified", "disqualified"], "contacted": ["qualified", "disqualified", "new"], "qualified": ["contacted", "disqualified"], "disqualified": ["new"]][s] ?? []
    }

    private func activityPreset(_ rec: CRMRecord) -> RecordData {
        var d: RecordData = ["type": .string("task")]
        let field = ["company": "company_id", "contact": "contact_id", "lead": "lead_id", "opportunity": "opportunity_id", "case": "case_id"][resource]
        if let field { d[field] = .string(rec.uuid) }
        if resource == "contact", let co = rec["company_id"], !co.isNull { d["company_id"] = co }
        if let uid = app.user?.id { d["assignee_user_id"] = .int(uid) }
        return d
    }

    private func casePreset(_ rec: CRMRecord) -> RecordData {
        var d: RecordData = ["priority": .string("normal"), "channel": .string("phone"), "status": .string("new")]
        if resource == "company" { d["company_id"] = .string(rec.uuid) }
        if resource == "contact" {
            d["contact_id"] = .string(rec.uuid)
            if let co = rec["company_id"], !co.isNull { d["company_id"] = co }
        }
        return d
    }

    // MARK: - Bezüge (Kundensicht)

    @ViewBuilder
    private func related(_ rec: CRMRecord) -> some View {
        let refField = ["company": "company_id", "contact": "contact_id", "lead": "lead_id", "opportunity": "opportunity_id", "case": "case_id",
                        "project": "project_id", "campaign": "campaign_id"][resource]
        if let refField {
            let groups: [(String, String)] = {
                switch resource {
                case "company": return [("contact", "Kontakte"), ("opportunity", "Verkaufschancen"), ("case", "Tickets"), ("contract", "Verträge"), ("order", "Aufträge")]
                case "contact": return [("opportunity", "Verkaufschancen"), ("case", "Tickets")]
                case "opportunity": return [("quote", "Angebote")]
                case "campaign": return [("lead", "Leads"), ("opportunity", "Verkaufschancen")]
                case "case": return [("activity", "Aktivitäten")]
                default: return []
                }
            }()
            ForEach(groups, id: \.0) { group in
                let items = app.repository.related(group.0, field: refField, to: rec.uuid)
                if !items.isEmpty {
                    Section("\(group.1) (\(items.count))") {
                        ForEach(items.prefix(25)) { item in
                            NavigationLink {
                                RecordDetailView(resource: item.resource, uuid: item.uuid)
                            } label: {
                                RecordRow(record: item)
                            }
                        }
                    }
                }
            }
            // Verlauf wie im Web (Notizen, Gespräche, E-Mails, Aufgaben, Statuswechsel), neueste zuerst
            if ["company", "contact", "lead", "opportunity", "project"].contains(resource) {
                TimelineSection(field: refField, uuid: rec.uuid)
            }
        }
        if FilesSection.resources.contains(resource) && !rec.isLocalOnly {
            FilesSection(resource: resource, uuid: rec.uuid)
        }
    }
}

/// Verlauf eines Tickets (Kunde, Antworten, interne Notizen).
struct CaseThreadSection: View {
    let caseUUID: String
    @Query private var messages: [CRMRecord]

    init(caseUUID: String) {
        self.caseUUID = caseUUID
        _messages = Query(filter: #Predicate<CRMRecord> { $0.resource == "case_message" }, sort: [SortDescriptor(\CRMRecord.updatedAt)])
    }

    var body: some View {
        let thread = messages.filter { $0["case_id"]?.stringValue == caseUUID }
        if !thread.isEmpty {
            Section("Verlauf") {
                ForEach(thread) { m in
                    let dir = m.string("direction")
                    VStack(alignment: .leading, spacing: 4) {
                        Text(dir == "in" ? "Kunde" : dir == "out" ? "Antwort" : "Interne Notiz")
                            .font(.caption).foregroundStyle(dir == "note" ? AnyShapeStyle(Color.orange) : .subdued)
                        Text(m.string("body")).textSelection(.enabled)
                    }
                    .padding(.vertical, 2)
                }
            }
        }
    }
}

/// Antwort an den Kunden oder interne Notiz – offline möglich, Versand erfolgt durch den Server.
struct CaseReplyView: View {
    let caseRecord: CRMRecord
    @Environment(AppState.self) private var app
    @Environment(\.dismiss) private var dismiss
    @State private var text = ""
    @State private var kind = "out"

    var body: some View {
        NavigationStack {
            Form {
                Picker("Art", selection: $kind) {
                    Text("Antwort an Kunden").tag("out")
                    Text("Interne Notiz").tag("note")
                }
                .pickerStyle(.segmented)
                Section(kind == "out" ? "Antwort" : "Notiz") {
                    TextEditor(text: $text).frame(minHeight: 160)
                }
            }
            .formStyle(.grouped)
            .navigationTitle(caseRecord.title)
            .toolbar {
                ToolbarItem(placement: .cancellationAction) { Button("Abbrechen") { dismiss() } }
                ToolbarItem(placement: .confirmationAction) {
                    Button("Senden") {
                        app.repository.create("case_message", data: ["case_id": .string(caseRecord.uuid), "direction": .string(kind), "body": .string(text)])
                        app.scheduleSync()
                        dismiss()
                    }
                    .disabled(text.trimmingCharacters(in: .whitespacesAndNewlines).isEmpty)
                }
            }
        }
        #if os(macOS)
        .frame(minWidth: 460, minHeight: 360)
        #endif
    }
}

/// Kampagnenerfolg (live vom Server): Trichter, Umsatz, ROI und Ablauf.
struct CampaignStatsSection: View {
    let record: CRMRecord
    @Environment(AppState.self) private var app
    @State private var stats: JSONValue?
    @State private var error: String?

    var body: some View {
        Section("Erfolg") {
            if let s = stats {
                InfoRow("Teilnehmer", "\(s["members"]?.intValue ?? 0)")
                InfoRow("Reaktionsquote", pct(s["response_rate"]))
                InfoRow("Leads / Chancen", "\(s["leads"]?.intValue ?? 0) / \(s["opportunities"]?.intValue ?? 0)")
                InfoRow("Gewonnener Umsatz", Fmt.money(s["won_cents"]?.intValue))
                InfoRow("ROI", pct(s["roi"]))
                let steps = s["steps"]?.arrayValue ?? []
                if !steps.isEmpty {
                    DisclosureGroup("Ablauf (\(steps.count) Schritte)") {
                        ForEach(Array(steps.enumerated()), id: \.offset) { i, st in
                            Text("\(i + 1). \(st["name"]?.stringValue ?? "")")
                        }
                    }
                }
            } else if let error {
                Text(error).foregroundStyle(.subdued)
            } else {
                ProgressView()
            }
            if record.status == "planned" || record.status == "paused", app.can("marketing.send") {
                Button {
                    Task {
                        do { try await app.activateCampaign(record.uuid) } catch { self.error = AppState.userMessage(error) }
                    }
                } label: { Label("Kampagne starten", systemImage: "play.fill") }
            }
        }
        .task {
            do { stats = try await app.campaignStats(record.uuid) } catch { self.error = "Kennzahlen nur mit Verbindung verfügbar." }
        }
    }

    private func pct(_ v: JSONValue?) -> String {
        guard let d = v?.doubleValue else { return "–" }
        return d.formatted(.percent.precision(.fractionLength(0)))
    }
}
