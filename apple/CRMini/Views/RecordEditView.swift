import SwiftUI
import SwiftData
import CRMiniKit

/// Formular zum Anlegen/Bearbeiten – speichert lokal und überträgt beim nächsten Abgleich.
struct RecordEditView: View {
    let schema: ResourceSchema
    let record: CRMRecord?
    var preset: RecordData = [:]
    var onDone: (CRMRecord?) -> Void = { _ in }

    @Environment(AppState.self) private var app
    @Environment(\.dismiss) private var dismiss
    @State private var values: [String: String] = [:]
    @State private var dates: [String: Date] = [:]
    @State private var error: String?

    private var editable: [FieldDef] { schema.fields.filter { !$0.readOnly } }

    var body: some View {
        NavigationStack {
            Form {
                ForEach(editable) { field in
                    fieldView(field)
                }
                if let error {
                    Label(error, systemImage: "exclamationmark.triangle").foregroundStyle(.red)
                }
            }
            .formStyle(.grouped)
            .navigationTitle(record == nil ? "\(schema.singular) anlegen" : "\(schema.singular) bearbeiten")
            #if os(iOS)
            .navigationBarTitleDisplayMode(.inline)
            #endif
            .toolbar {
                ToolbarItem(placement: .cancellationAction) { Button("Abbrechen") { dismiss() } }
                ToolbarItem(placement: .confirmationAction) { Button("Sichern") { save() }.keyboardShortcut("s", modifiers: [.command]) }
            }
            .onAppear(perform: load)
        }
        #if os(macOS)
        .frame(minWidth: 480, minHeight: 520)
        #endif
    }

    @ViewBuilder
    private func fieldView(_ f: FieldDef) -> some View {
        let label = f.required ? "\(f.label) *" : f.label
        switch f.kind {
        case .multiline:
            Section(label) {
                TextEditor(text: binding(f.key)).frame(minHeight: 100)
            }
        case .bool:
            Toggle(f.label, isOn: Binding(get: { values[f.key] == "1" }, set: { values[f.key] = $0 ? "1" : "0" }))
        case .choice(let e):
            Picker(label, selection: binding(f.key)) {
                if !f.required { Text("–").tag("") }
                ForEach(Labels.options(e, meta: app.meta), id: \.self) { Text(Labels.value(e, $0)).tag($0) }
            }
        case .stage:
            Picker(label, selection: binding(f.key)) {
                ForEach(app.meta.defaultPipeline?.stages ?? []) { s in Text(s.name).tag(String(s.id)) }
            }
        case .member:
            Picker(label, selection: binding(f.key)) {
                Text("– niemand –").tag("")
                ForEach(app.meta.members) { m in Text(m.name.isEmpty ? m.email : m.name).tag(String(m.id)) }
            }
        case .area:
            Picker(label, selection: binding(f.key)) {
                Text("– automatisch –").tag("")
                ForEach(app.meta.areas) { a in Text(a.name).tag(String(a.id)) }
            }
        case .reference(let res):
            Picker(label, selection: binding(f.key)) {
                Text("–").tag("")
                ForEach(app.repository.records(res).prefix(500), id: \.uuid) { r in Text(r.title).tag(r.uuid) }
            }
        case .date, .dateTime:
            DateFieldRow(label: label, isTime: f.kind == .dateTime, value: Binding(get: { dates[f.key] }, set: { dates[f.key] = $0 }))
        case .money:
            TextField(label, text: binding(f.key), prompt: Text("0,00 €"))
                #if os(iOS)
                .keyboardType(.decimalPad)
                #endif
        case .number:
            TextField(label, text: binding(f.key))
                #if os(iOS)
                .keyboardType(.numberPad)
                #endif
        case .email:
            TextField(label, text: binding(f.key))
                #if os(iOS)
                .keyboardType(.emailAddress).textInputAutocapitalization(.never).textContentType(.emailAddress)
                #endif
                .autocorrectionDisabled()
        case .phone:
            TextField(label, text: binding(f.key))
                #if os(iOS)
                .keyboardType(.phonePad).textContentType(.telephoneNumber)
                #endif
        case .url:
            TextField(label, text: binding(f.key))
                #if os(iOS)
                .keyboardType(.URL).textInputAutocapitalization(.never)
                #endif
                .autocorrectionDisabled()
        case .text:
            TextField(label, text: binding(f.key))
        }
    }

    private func binding(_ key: String) -> Binding<String> {
        Binding(get: { values[key] ?? "" }, set: { values[key] = $0 })
    }

    private func load() {
        let d = record?.data ?? preset
        for f in schema.fields {
            switch f.kind {
            case .date, .dateTime:
                dates[f.key] = Fmt.serverDate(d[f.key]?.stringValue)
            case .money:
                if let c = d[f.key]?.intValue, c != 0 {
                    values[f.key] = String(format: "%.2f", Double(c) / 100).replacingOccurrences(of: ".", with: ",")
                }
            default:
                values[f.key] = d[f.key]?.stringValue ?? ""
            }
        }
        if record == nil {
            if case .choice(let e)? = schema.fields.first(where: { $0.key == "status" })?.kind, values["status", default: ""].isEmpty {
                values["status"] = Labels.options(e, meta: app.meta).first ?? ""
            }
            if schema.resource == "activity", values["type", default: ""].isEmpty { values["type"] = "task" }
            if schema.resource == "opportunity", values["stage_id", default: ""].isEmpty, let s = app.meta.defaultPipeline?.stages.first(where: { $0.kind == "open" }) {
                values["stage_id"] = String(s.id)
            }
            if schema.resource == "contract", dates["start_date"] == nil { dates["start_date"] = Date() }
        }
    }

    private func save() {
        var out: RecordData = [:]
        let original = record?.data ?? [:]
        for f in editable {
            let v: JSONValue
            switch f.kind {
            case .date:
                v = dates[f.key].map { .string(Fmt.dayString($0)) } ?? .null
            case .dateTime:
                v = dates[f.key].map { .string(Fmt.serverString($0)) } ?? .null
            case .money:
                guard let cents = Fmt.parseMoney(values[f.key] ?? "") else { error = "Ungültiger Betrag: \(f.label)"; return }
                v = .int(cents)
            case .number, .stage, .member, .area, .bool:
                let s = values[f.key] ?? ""
                if s.isEmpty { v = .null } else if let i = Int(s) { v = .int(i) } else { error = "\(f.label): bitte eine Zahl eingeben"; return }
            default:
                let s = (values[f.key] ?? "").trimmingCharacters(in: .whitespacesAndNewlines)
                v = s.isEmpty ? .null : .string(s)
            }
            if f.required && v.isNull {
                error = "Bitte „\(f.label)“ ausfüllen."
                return
            }
            if record == nil {
                if !v.isNull { out[f.key] = v }
            } else if v != (original[f.key] ?? .null) && !(v.isNull && (original[f.key]?.stringValue ?? "").isEmpty) {
                out[f.key] = v
            }
        }
        for (k, v) in preset where out[k] == nil && record == nil { out[k] = v }
        if schema.resource == "case", let status = out["status"]?.stringValue, status == "resolved" || status == "closed", record == nil {
            out["status"] = .string("new")
        }
        if let record {
            app.repository.update(record, changes: out)
            onDone(record)
        } else {
            onDone(app.repository.create(schema.resource, data: out))
        }
        app.scheduleSync()
        dismiss()
    }
}

/// Optionales Datum: „kein Datum“ oder Auswahl.
struct DateFieldRow: View {
    let label: String
    let isTime: Bool
    @Binding var value: Date?

    var body: some View {
        if let v = value {
            HStack {
                DatePicker(label, selection: Binding(get: { v }, set: { value = $0 }), displayedComponents: isTime ? [.date, .hourAndMinute] : [.date])
                Button { value = nil } label: { Image(systemName: "xmark.circle.fill").foregroundStyle(.secondary) }
                    .buttonStyle(.borderless)
                    .accessibilityLabel("\(label) entfernen")
            }
        } else {
            HStack {
                Text(label)
                Spacer()
                Button("Festlegen") { value = Calendar.current.startOfDay(for: Date()).addingTimeInterval(isTime ? 9 * 3600 : 0) }
            }
        }
    }
}
