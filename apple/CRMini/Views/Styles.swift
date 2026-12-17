import SwiftUI

extension Color {
    /// Nachrangiger Text mit sicherem Kontrast (≥ 7:1 auf hellem und dunklem Grund, auch in kleinen Schriftgrößen).
    /// Ersetzt `.secondary` dort, wo Apples Barrierefreiheits-Audit „Kontrast knapp verfehlt“ meldet.
    static let subdued = Color.primary.opacity(0.78)
}

extension View {
    /// Inhaltslisten auf iPhone/iPad im Stil „insetGrouped“: die Seitenleisten-Darstellung, die SwiftUI in der
    /// Inhaltsspalte sonst übernimmt, begrenzt die Schriftgröße (Dynamic Type) – auf dem Mac bleibt der Systemstil.
    @ViewBuilder func contentListStyle() -> some View {
        #if os(iOS)
        self.listStyle(.insetGrouped)
        #else
        self
        #endif
    }
}

extension View {
    /// Harte statt weich ausgeblendete Kante unter Leisten (ab iOS/macOS 26): Text am Rand bleibt kontraststark lesbar.
    @ViewBuilder func crispScrollEdges() -> some View {
        if #available(iOS 26.0, macOS 26.0, *) {
            self.scrollEdgeEffectStyle(.hard, for: .all)
        } else {
            self
        }
    }
}

/// Bezeichnung über Wert statt nebeneinander: bricht bei großer Schrift sauber um (Dynamic Type, nichts abgeschnitten).
struct InfoRow<Value: View>: View {
    let label: String
    let value: Value

    init(_ label: String, @ViewBuilder value: () -> Value) {
        self.label = label
        self.value = value()
    }

    var body: some View {
        VStack(alignment: .leading, spacing: 2) {
            Text(label).font(.subheadline).foregroundStyle(Color.subdued)
            value.fixedSize(horizontal: false, vertical: true)
        }
        .accessibilityElement(children: .combine)
    }
}

extension InfoRow where Value == Text {
    init(_ label: String, _ value: String) {
        self.init(label) { Text(value) }
    }
}
