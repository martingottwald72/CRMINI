import Foundation

/// Formatierung nach deutschen Konventionen; Geld immer als Integer-Cent (wie auf dem Server).
public enum Fmt {
    public static func money(_ cents: Int?, currency: String = "EUR") -> String {
        guard let cents else { return "–" }
        let f = NumberFormatter()
        f.numberStyle = .currency
        f.currencyCode = currency
        f.locale = Locale(identifier: "de_DE")
        return f.string(from: NSNumber(value: Double(cents) / 100)) ?? "\(cents / 100) €"
    }

    /// "1.234,56" oder "1234.5" → Cent; nil bei ungültiger Eingabe.
    public static func parseMoney(_ input: String) -> Int? {
        var s = input.replacingOccurrences(of: "€", with: "").replacingOccurrences(of: " ", with: "").replacingOccurrences(of: "\u{00A0}", with: "")
        if s.isEmpty { return 0 }
        if s.contains(",") {
            s = s.replacingOccurrences(of: ".", with: "").replacingOccurrences(of: ",", with: ".")
        }
        guard let d = Decimal(string: s, locale: Locale(identifier: "en_US_POSIX")), d >= 0 else { return nil }
        var v = d * 100
        var r = Decimal()
        NSDecimalRound(&r, &v, 0, .plain)
        return NSDecimalNumber(decimal: r).intValue
    }

    private static let serverFormatter: DateFormatter = {
        let f = DateFormatter()
        f.locale = Locale(identifier: "en_US_POSIX")
        f.timeZone = TimeZone(identifier: "UTC")
        f.dateFormat = "yyyy-MM-dd HH:mm:ss"
        return f
    }()

    private static let dayFormatter: DateFormatter = {
        let f = DateFormatter()
        f.locale = Locale(identifier: "en_US_POSIX")
        f.timeZone = TimeZone(identifier: "UTC")
        f.dateFormat = "yyyy-MM-dd"
        return f
    }()

    /// Server-Zeitpunkt (UTC, "Y-m-d H:i:s") → Date
    public static func serverDate(_ s: String?) -> Date? {
        guard let s, !s.isEmpty else { return nil }
        return serverFormatter.date(from: s) ?? dayFormatter.date(from: String(s.prefix(10)))
    }

    public static func serverString(_ d: Date) -> String { serverFormatter.string(from: d) }
    public static func dayString(_ d: Date) -> String { dayFormatter.string(from: d) }
}
