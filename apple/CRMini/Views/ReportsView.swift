import SwiftUI
import Charts
import CRMiniKit

/// Auswertungen vom Server (gleiche Datenbasis wie die Web-Version, im eigenen Sichtbereich).
struct ReportsView: View {
    @Environment(AppState.self) private var app
    @State private var name = "sales"
    @State private var data: JSONValue?
    @State private var error: String?
    @State private var loading = false

    private let names = [("marketing", "Marketing"), ("sales", "Vertrieb"), ("service", "Service"), ("customers", "Kundenpflege")]

    var body: some View {
        Form {
            Picker("Bereich", selection: $name) {
                ForEach(names, id: \.0) { Text($0.1).tag($0.0) }
            }
            .pickerStyle(.segmented)
            if loading {
                ProgressView().frame(maxWidth: .infinity)
            } else if let error {
                ContentUnavailableView {
                    Label("Auswertung nicht verfügbar", systemImage: "wifi.slash")
                } description: {
                    Text(error).foregroundStyle(Color.subdued)
                }
            } else if let d = data {
                content(d)
            }
        }
        .formStyle(.grouped)
        .navigationTitle("Auswertungen")
        .task(id: name) { await load() }
        .refreshable { await load() }
    }

    private func load() async {
        guard app.can("reports.read") else { error = "Für Auswertungen fehlt die Berechtigung."; return }
        loading = true
        defer { loading = false }
        do {
            data = try await app.report(name)
            error = nil
        } catch {
            self.error = "Auswertungen benötigen eine Verbindung zum Server."
        }
    }

    @ViewBuilder
    private func content(_ d: JSONValue) -> some View {
        switch name {
        case "sales":
            Section("Kennzahlen") {
                row("Offene Pipeline", Fmt.money(d["open_amount"]?.intValue))
                row("Gewichtet", Fmt.money(d["weighted_amount"]?.intValue))
                row("Gewonnen im Zeitraum", Fmt.money(d["won_amount"]?.intValue))
                row("Abschlussquote", pct(d["win_rate"]))
                row("Ø Auftragswert", Fmt.money(d["avg_deal"]?.intValue))
                row("Ø Verkaufszyklus", d["avg_cycle_days"]?.doubleValue.map { "\(Int($0)) Tage" } ?? "–")
                row("Angebots-Annahmequote", pct(d["quotes"]?["acceptance_rate"]))
            }
            Section("Pipeline nach Phase") {
                Chart(d["pipeline"]?.arrayValue ?? [], id: \.self) { s in
                    BarMark(x: .value("Betrag", Double(s["amount"]?.intValue ?? 0) / 100), y: .value("Phase", s["name"]?.stringValue ?? ""))
                }
                .frame(height: 220)
                .accessibilityLabel("Balkendiagramm Pipeline nach Phase")
            }
            Section("Prognose (gewichtet)") {
                Chart(d["forecast"]?.arrayValue ?? [], id: \.self) { f in
                    BarMark(x: .value("Monat", f["month"]?.stringValue ?? ""), y: .value("Gewichtet", Double(f["weighted"]?.intValue ?? 0) / 100))
                }
                .frame(height: 200)
                .accessibilityLabel("Balkendiagramm gewichtete Prognose nach Monat")
            }
            Section("Nach Verantwortlichen") {
                ForEach(d["by_owner"]?.arrayValue ?? [], id: \.self) { o in
                    row(o["name"]?.stringValue ?? "–", "\(Fmt.money(o["won_amount"]?.intValue)) · Ziel \(pct(o["attainment"]))")
                }
            }
        case "marketing":
            Section("Kennzahlen") {
                row("Neue Leads", "\(d["newLeads"]?.intValue ?? 0)")
                row("Marketing-qualifiziert", "\(d["mql"]?.intValue ?? 0)")
                row("Mit Werbeeinwilligung", "\(d["consent"]?["granted"]?.intValue ?? 0)")
                row("Umsatz aus Kampagnen", Fmt.money(d["totals"]?["won_cents"]?.intValue))
                row("ROI gesamt", pct(d["totals"]?["roi"]))
            }
            Section("Kampagnen") {
                ForEach(d["campaigns"]?.arrayValue ?? [], id: \.self) { c in
                    row(c["name"]?.stringValue ?? "", "\(c["leads"]?.intValue ?? 0) Leads · \(Fmt.money(c["won_cents"]?.intValue)) · ROI \(pct(c["roi"]))")
                }
            }
            Section("Lead-Quellen") {
                ForEach(d["sources"]?.arrayValue ?? [], id: \.self) { s in
                    row(s["source"]?.stringValue ?? "", "\(s["leads"]?.intValue ?? 0) · Quote \(pct(s["conversion_rate"]))")
                }
            }
        case "service":
            Section("Kennzahlen") {
                row("Offene Tickets", "\(d["open"]?.intValue ?? 0)")
                row("Frist überschritten", "\(d["overdue"]?.intValue ?? 0)")
                row("SLA eingehalten", pct(d["sla_compliance"]))
                row("Ø Erstreaktion", d["avg_first_response_min"]?.intValue.map { "\($0) Min" } ?? "–")
                row("Ø Lösungszeit", d["avg_resolution_h"]?.doubleValue.map { String(format: "%.1f Std", $0) } ?? "–")
                row("Zufriedenheit", d["csat_avg"]?.doubleValue.map { String(format: "%.1f / 5", $0) } ?? "–")
            }
            Section("Nach Bereich") {
                ForEach(d["by_area"]?.arrayValue ?? [], id: \.self) { a in
                    row(a["area"]?.stringValue ?? "", "\(a["open"]?.intValue ?? 0) offen von \(a["n"]?.intValue ?? 0)")
                }
            }
        default:
            Section("Kennzahlen") {
                row("Kunden", "\(d["customers"]?.intValue ?? 0)")
                row("Aktive Verträge", "\(d["active_contracts"]?.intValue ?? 0)")
                row("MRR", Fmt.money(d["mrr"]?.intValue))
                row("ARR", Fmt.money(d["arr"]?.intValue))
                row("Kündigungsquote (12 Mon.)", pct(d["churn_rate"]))
                row("NPS", d["nps"]?.intValue.map(String.init) ?? "–")
            }
            Section("Gefährdete Kunden") {
                let risk = d["at_risk"]?.arrayValue ?? []
                if risk.isEmpty { Text("Keine Auffälligkeiten.").foregroundStyle(Color.subdued) }
                ForEach(risk, id: \.self) { r in Text(r["name"]?.stringValue ?? "") }
            }
            Section("Verlängerungen in 90 Tagen") {
                ForEach(d["renewals_90d"]?.arrayValue ?? [], id: \.self) { r in
                    row("\(r["number"]?.stringValue ?? "") \(r["company"]?.stringValue ?? "")", "bis \(r["notice_deadline"]?.stringValue ?? "–") kündbar")
                }
            }
        }
    }

    private func row(_ label: String, _ value: String) -> some View {
        InfoRow(label, value)
    }

    private func pct(_ v: JSONValue?) -> String {
        guard let d = v?.doubleValue else { return "–" }
        return d.formatted(.percent.precision(.fractionLength(0)))
    }
}
