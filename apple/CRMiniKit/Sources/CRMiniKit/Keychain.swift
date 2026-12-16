import Foundation
#if canImport(Security)
import Security

/// Geräte-Token sicher im Schlüsselbund (nur auf diesem Gerät, nach dem ersten Entsperren verfügbar).
public enum Keychain {
    public static let service = "de.crmini.app.token"

    /// Gemeinsame Attribute; auf macOS ausdrücklich der Data-Protection-Schlüsselbund (sonst wirkt kSecAttrAccessible nicht).
    static func base(account: String) -> [String: Any] {
        var q: [String: Any] = [kSecClass as String: kSecClassGenericPassword, kSecAttrService as String: service, kSecAttrAccount as String: account]
        #if os(macOS)
        q[kSecUseDataProtectionKeychain as String] = true
        #endif
        return q
    }

    public static func set(_ value: String, account: String) throws {
        let attrs = Self.base(account: account)
        SecItemDelete(attrs as CFDictionary)
        var add = attrs
        add[kSecValueData as String] = Data(value.utf8)
        add[kSecAttrAccessible as String] = kSecAttrAccessibleAfterFirstUnlockThisDeviceOnly
        let status = SecItemAdd(add as CFDictionary, nil)
        guard status == errSecSuccess else {
            throw APIError(status: Int(status), message: "Zugang konnte nicht im Schlüsselbund gespeichert werden.")
        }
    }

    public static func get(account: String) -> String? {
        var q = Self.base(account: account)
        q[kSecReturnData as String] = true
        q[kSecMatchLimit as String] = kSecMatchLimitOne
        var item: CFTypeRef?
        guard SecItemCopyMatching(q as CFDictionary, &item) == errSecSuccess, let data = item as? Data else { return nil }
        return String(data: data, encoding: .utf8)
    }

    public static func delete(account: String) {
        SecItemDelete(Self.base(account: account) as CFDictionary)
    }
}
#endif
