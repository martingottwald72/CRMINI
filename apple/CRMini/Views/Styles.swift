import SwiftUI

extension Color {
    /// Nachrangiger Text mit sicherem Kontrast (≥ 7:1 auf hellem und dunklem Grund, auch in kleinen Schriftgrößen).
    /// Ersetzt `.secondary` dort, wo Apples Barrierefreiheits-Audit „Kontrast knapp verfehlt“ meldet.
    static let subdued = Color.primary.opacity(0.78)
}
