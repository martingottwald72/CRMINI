import SwiftUI
import SwiftData
import CRMiniKit

/// Bereiche der Seitenleiste – gegliedert nach Marketing, Vertrieb, Service und Steuerung.
enum SidebarItem: Hashable {
    case dashboard
    case resource(String)
    case pipeline
    case reports
    case problems

    var title: String {
        switch self {
        case .dashboard: return "Übersicht"
        case .resource(let r): return ResourceSchema.of(r).plural
        case .pipeline: return "Pipeline"
        case .reports: return "Auswertungen"
        case .problems: return "Konflikte"
        }
    }

    /// Stabile Kennung (UI-Tests, Zustandswiederherstellung)
    var id: String {
        switch self {
        case .dashboard: return "dashboard"
        case .resource(let r): return r
        case .pipeline: return "pipeline"
        case .reports: return "reports"
        case .problems: return "problems"
        }
    }

    var symbol: String {
        switch self {
        case .dashboard: return "house"
        case .resource(let r): return ResourceSchema.of(r).symbol
        case .pipeline: return "rectangle.split.3x1"
        case .reports: return "chart.bar.xaxis"
        case .problems: return "exclamationmark.arrow.triangle.2.circlepath"
        }
    }
}

struct RootView: View {
    @Environment(AppState.self) private var app
    @Environment(\.scenePhase) private var scenePhase

    var body: some View {
        Group {
            if app.isSignedIn {
                MainView()
            } else {
                LoginView()
            }
        }
        .onChange(of: scenePhase) { _, phase in
            if phase == .active { Task { await app.syncNow() } }
        }
    }
}

struct MainView: View {
    @Environment(AppState.self) private var app
    @State private var section: SidebarItem? = MainView.initialSection

    /// Nur für UI-Tests (Debug): Startbereich über die Umgebung wählen, z. B. CRMINI_UITEST_SECTION=contact.
    private static var initialSection: SidebarItem {
        #if DEBUG
        switch ProcessInfo.processInfo.environment["CRMINI_UITEST_SECTION"] ?? "" {
        case "", "dashboard": return .dashboard
        case "pipeline": return .pipeline
        case "reports": return .reports
        case "problems": return .problems
        case let r: return .resource(r)
        }
        #else
        return .dashboard
        #endif
    }
    @State private var selection: String?
    @State private var columnVisibility = NavigationSplitViewVisibility.all

    private let groups: [(String, [SidebarItem])] = [
        ("", [.dashboard, .resource("activity")]),
        ("Marketing", [.resource("campaign"), .resource("lead")]),
        ("Vertrieb", [.pipeline, .resource("opportunity"), .resource("quote"), .resource("order"), .resource("project"), .resource("contract"), .resource("product")]),
        ("Kunden", [.resource("company"), .resource("contact")]),
        ("Kundenservice", [.resource("case"), .resource("kb")]),
        ("Steuerung", [.reports, .problems]),
    ]

    var body: some View {
        NavigationSplitView(columnVisibility: $columnVisibility) {
            List(selection: $section) {
                ForEach(groups, id: \.0) { group in
                    Section(group.0) {
                        ForEach(group.1, id: \.self) { item in
                            Label(item.title, systemImage: item.symbol).tag(item)
                                .accessibilityIdentifier("sidebar.\(item.id)")
                        }
                    }
                }
            }
            .headerProminence(.increased)   // Gruppentitel der Seitenleiste in Primärfarbe (Kontrast)
            .accessibilityLabel("Bereiche")
            .navigationTitle(app.tenant?.name ?? "CRMini")
            #if os(macOS)
            .navigationSplitViewColumnWidth(min: 200, ideal: 230)
            #endif
            .toolbar {
                ToolbarItem {
                    SyncStatusButton()
                }
                #if os(iOS)
                ToolbarItem(placement: .topBarLeading) {
                    NavigationLink {
                        SettingsView()
                    } label: {
                        Label("Einstellungen", systemImage: "gearshape")
                            .accessibilityIdentifier("sidebar.settings")
                    }
                }
                #endif
            }
        } content: {
            switch section {
            case .resource(let r):
                RecordListView(schema: ResourceSchema.of(r), selection: $selection)
                    .id(r)
            case .pipeline:
                PipelineBoardView(selection: $selection)
            case .reports:
                ReportsView()
            case .problems:
                ConflictsView()
            case .dashboard, .none:
                DashboardView(selection: $selection, section: $section)
            }
        } detail: {
            if let selection, let parts = Self.split(selection) {
                RecordDetailView(resource: parts.0, uuid: parts.1)
                    .id(selection)
            } else {
                ContentUnavailableView {
                    Label("Kein Eintrag ausgewählt", systemImage: "sidebar.right")
                } description: {
                    Text("Wählen Sie links einen Eintrag.").foregroundStyle(.subdued)
                }
            }
        }
        .onChange(of: section) { _, _ in selection = nil }
    }

    static func split(_ key: String) -> (String, String)? {
        let parts = key.split(separator: ":", maxSplits: 1).map(String.init)
        return parts.count == 2 ? (parts[0], parts[1]) : nil
    }
}

/// Abgleichsstatus in der Symbolleiste – tippen synchronisiert sofort.
struct SyncStatusButton: View {
    @Environment(AppState.self) private var app

    var body: some View {
        Button {
            Task { await app.syncNow() }
        } label: {
            switch app.status {
            case .syncing:
                Label("Synchronisiere …", systemImage: "arrow.triangle.2.circlepath")
                    .symbolEffect(.pulse)
            case .offline:
                Label("Offline", systemImage: "wifi.slash")
            case .failed:
                Label("Fehler beim Abgleich", systemImage: "exclamationmark.icloud")
            case .idle:
                Label("Synchronisiert", systemImage: "checkmark.icloud")
            }
        }
        .help(helpText)
        .accessibilityHint("Jetzt mit dem Server abgleichen")
        .disabled(app.status == .syncing)
    }

    private var helpText: String {
        switch app.status {
        case .offline(let m), .failed(let m): return m
        case .syncing: return "Abgleich läuft"
        case .idle:
            if let d = app.lastSync { return "Zuletzt synchronisiert: \(d.formatted(date: .omitted, time: .shortened))" }
            return "Synchronisieren"
        }
    }
}
