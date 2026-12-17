import SwiftUI
import SwiftData
import CRMiniKit

/// Übersicht: was heute zu tun ist – Aufgaben, Tickets, Pipeline, Kampagnen, Verlängerungen (aus lokalen Daten, offline).
struct DashboardView: View {
    @Binding var selection: String?
    @Binding var section: SidebarItem?
    @Environment(AppState.self) private var app
    @Query private var all: [CRMRecord]
    @ScaledMetric(relativeTo: .body) private var tileWidth: CGFloat = 150
    @Environment(\.dynamicTypeSize) private var typeSize

    private func of(_ r: String) -> [CRMRecord] { all.filter { $0.resource == r } }

    var body: some View {
        let me = app.user?.id
        let tasks = of("activity").filter { ($0["done_at"]?.isNull ?? true) && $0.int("assignee_user_id") == me && ["task", "call", "meeting"].contains($0.string("type")) }
            .sorted { ($0.sortDate ?? .distantFuture) < ($1.sortDate ?? .distantFuture) }
        let endOfDay = Calendar.current.date(bySettingHour: 23, minute: 59, second: 59, of: Date()) ?? Date()
        let due = tasks.filter { ($0.sortDate ?? .distantFuture) <= endOfDay }
        let cases = of("case").filter { ["new", "open", "pending"].contains($0.status) }
        let myCases = cases.filter { $0.int("assignee_user_id") == me }
        let breached = cases.filter { $0.int("sla_breached") == 1 }
        let openStageIds = Set(app.meta.allStages.filter { $0.kind == "open" }.map(\.id))
        let pipeline = of("opportunity").filter { openStageIds.contains($0.int("stage_id") ?? -1) }
        let weighted = pipeline.reduce(0) { $0 + $1.amountCents * ($1.int("probability") ?? 0) / 100 }
        let campaigns = of("campaign").filter { $0.status == "active" }
        let in90 = Date().addingTimeInterval(90 * 86400)
        let renewals = of("contract").filter { $0.status == "active" && ($0.date("end_date") ?? .distantFuture) <= in90 }
        let newLeads = of("lead").filter { $0.status == "new" }

        List(selection: $selection) {
            Section {
                // bei Barrierefreiheits-Schriftgrößen eine Spalte, damit lange Wörter nicht abgeschnitten werden
                LazyVGrid(columns: typeSize.isAccessibilitySize ? [GridItem(.flexible())] : [GridItem(.adaptive(minimum: tileWidth), spacing: 12)], spacing: 12) {
                    kpi("Heute fällig", "\(due.count)", "checklist", .resource("activity"))
                    kpi("Neue Leads", "\(newLeads.count)", "person.badge.plus", .resource("lead"))
                    kpi("Pipeline gewichtet", Fmt.money(weighted), "chart.line.uptrend.xyaxis", .pipeline)
                    kpi("Meine Tickets", "\(myCases.count)", "lifepreserver", .resource("case"))
                    kpi("SLA verletzt", "\(breached.count)", "exclamationmark.octagon", .resource("case"))
                    kpi("Aktive Kampagnen", "\(campaigns.count)", "megaphone", .resource("campaign"))
                    kpi("Verlängerungen ≤ 90 Tage", "\(renewals.count)", "signature", .resource("contract"))
                }
                .padding(.vertical, 4)
            }
            Section("Meine Aufgaben") {
                if tasks.isEmpty {
                    Text("Keine offenen Aufgaben.").foregroundStyle(Color.subdued)
                }
                ForEach(tasks.prefix(15)) { t in
                    RecordRow(record: t).tag(t.key)
                }
            }
            if !myCases.isEmpty {
                Section("Meine Tickets") {
                    ForEach(myCases.prefix(10)) { c in RecordRow(record: c).tag(c.key) }
                }
            }
            if !renewals.isEmpty {
                Section("Anstehende Verlängerungen") {
                    ForEach(renewals.prefix(10)) { c in RecordRow(record: c).tag(c.key) }
                }
            }
            let pending = app.repository.pendingCount
            if pending > 0 || !app.repository.problems().isEmpty {
                Section("Abgleich") {
                    if pending > 0 { Label("\(pending) Änderung(en) warten auf Übertragung", systemImage: "icloud.and.arrow.up") }
                    let problems = app.repository.problems().count
                    if problems > 0 {
                        Button { section = .problems } label: { Label("\(problems) Konflikt(e) oder abgelehnte Änderung(en) prüfen", systemImage: "exclamationmark.triangle") }
                    }
                }
            }
        }
        .contentListStyle()
        .crispScrollEdges()
        .headerProminence(.increased)   // Abschnittstitel in Primärfarbe und Textgröße (Kontrast, Dynamic Type)
        .navigationTitle("Übersicht")
        .refreshable { await app.syncNow() }
    }

    private func kpi(_ title: String, _ value: String, _ symbol: String, _ target: SidebarItem) -> some View {
        Button { section = target } label: {
            VStack(alignment: .leading, spacing: 6) {
                Label(title, systemImage: symbol).font(.subheadline).foregroundStyle(Color.subdued)
                    .fixedSize(horizontal: false, vertical: true)
                Text(value).font(.title2.weight(.semibold)).monospacedDigit()
                    .fixedSize(horizontal: false, vertical: true)
            }
            .frame(maxWidth: .infinity, alignment: .leading)
            .padding(12)
            .background(Color.secondary.opacity(0.08), in: RoundedRectangle(cornerRadius: 10))
        }
        .buttonStyle(.plain)
        .accessibilityElement(children: .combine)
        .accessibilityHint("Öffnet \(target.title)")
    }
}
