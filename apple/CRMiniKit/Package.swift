// swift-tools-version: 5.9
// CRMiniKit – plattformunabhängiger Kern der CRMini-App: API-Client, Synchronisation, Modelle, Schlüsselbund.
import PackageDescription

let package = Package(
    name: "CRMiniKit",
    defaultLocalization: "de",
    platforms: [.macOS(.v14), .iOS(.v17)],
    products: [
        .library(name: "CRMiniKit", targets: ["CRMiniKit"]),
    ],
    targets: [
        .target(name: "CRMiniKit"),
        .testTarget(name: "CRMiniKitTests", dependencies: ["CRMiniKit"]),
    ]
)
