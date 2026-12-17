import SwiftUI
import SwiftData
import CRMiniKit

/// Pipeline als Spalten je Phase. Karten per Ziehen und Ablegen in eine andere Phase verschieben (Mac, iPad).
struct PipelineBoardView: View {
    @Binding var selection: String?
    @Environment(AppState.self) private var app
    @Query(filter: #Predicate<CRMRecord> { $0.resource == "opportunity" }, sort: [SortDescriptor(\CRMRecord.amountCents, order: .reverse)])
    private var opps: [CRMRecord]
    @State private var notice: String?
    @ScaledMetric(relativeTo: .body) private var columnWidth: CGFloat = 230

    var body: some View {
        let stages = app.meta.defaultPipeline?.stages ?? []
        GeometryReader { geo in
            // So viele ganze Spalten wie in die Breite passen; Blättern rastet an Spalten ein (keine angeschnittenen Spalten)
            let visible = max(1, min(stages.count, Int((geo.size.width - 24) / (columnWidth + 12))))
            ScrollView(.horizontal) {
                LazyHStack(alignment: .top, spacing: 12) {
                    ForEach(stages) { stage in
                        column(stage)
                            .containerRelativeFrame(.horizontal, count: visible, span: 1, spacing: 12)
                    }
                }
                .scrollTargetLayout()
                .padding(.vertical)
            }
            .contentMargins(.horizontal, 12, for: .scrollContent)
            .scrollTargetBehavior(.viewAligned)
        }
        .crispScrollEdges()
        .clipped()   // Spalten außerhalb der Inhaltsspalte nicht unter der Detailspalte zeichnen (iPad)
        #if os(iOS)
        .navigationSplitViewColumnWidth(min: 320, ideal: 560, max: 900)
        #endif
        .overlay {
            if stages.isEmpty {
                ContentUnavailableView("Noch keine Pipeline", systemImage: "rectangle.split.3x1", description: Text("Bitte einmal mit dem Server synchronisieren."))
            }
        }
        .navigationTitle("Pipeline")
        .safeAreaInset(edge: .bottom) {
            if let notice {
                Text(notice).font(.footnote).padding(8).frame(maxWidth: .infinity).background(.bar)
            }
        }
    }

    private func column(_ stage: Stage) -> some View {
        let items = opps.filter { $0.int("stage_id") == stage.id }
        let sum = items.reduce(0) { $0 + $1.amountCents }
        return VStack(alignment: .leading, spacing: 8) {
            VStack(alignment: .leading, spacing: 2) {
                Text(stage.name).font(.headline)
                Text("\(items.count) · \(Fmt.money(sum)) · \(stage.probability) %").font(.caption).foregroundStyle(Color.subdued)
            }
            .accessibilityElement(children: .combine)
            ForEach(items) { rec in
                Button {
                    selection = rec.key
                } label: {
                    VStack(alignment: .leading, spacing: 4) {
                        Text(rec.title).font(.subheadline.weight(.medium)).multilineTextAlignment(.leading)
                        Text(Fmt.money(rec.amountCents)).font(.caption).foregroundStyle(Color.subdued).monospacedDigit()
                    }
                    .frame(maxWidth: .infinity, alignment: .leading)
                    .padding(10)
                    .foregroundStyle(.primary)
                    .background(selection == rec.key ? Color.accentColor.opacity(0.15) : Color.primary.opacity(0.05), in: RoundedRectangle(cornerRadius: 8))
                }
                .buttonStyle(.plain)
                .draggable(rec.uuid)
                .contextMenu {
                    ForEach(app.meta.defaultPipeline?.stages ?? []) { s in
                        Button(s.name) { move(rec.uuid, to: s) }
                    }
                }
            }
            Spacer(minLength: 40)
        }
        .frame(maxWidth: .infinity, alignment: .top)
        .frame(minHeight: 300, alignment: .top)
        .padding(10)
        .background(Color.secondary.opacity(0.05), in: RoundedRectangle(cornerRadius: 12))
        .dropDestination(for: String.self) { ids, _ in
            ids.forEach { move($0, to: stage) }
            return !ids.isEmpty
        }
    }

    private func move(_ uuid: String, to stage: Stage) {
        guard app.can("opportunity.update"), let rec = app.repository.record("opportunity", uuid), rec.int("stage_id") != stage.id else { return }
        if stage.kind == "lost" && rec.string("lost_reason").isEmpty {
            notice = "Für „\(stage.name)“ bitte zuerst einen Verlustgrund eintragen."
            selection = rec.key
            return
        }
        notice = nil
        app.repository.update(rec, changes: ["stage_id": .int(stage.id), "probability": .int(stage.probability)])
        app.scheduleSync()
    }
}
