import XCTest

/// Barrierefreiheits-Audit mit Apples eigener Prüfung (dieselbe wie im Accessibility Inspector):
/// Kontrast, Beschriftungen, Trefferflächen, Dynamic Type, abgeschnittener Text, Element-Erkennung.
/// Alle Befunde werden gesammelt, als „A11Y:“-Zeilen ausgegeben und lassen den Test am Ende scheitern.
///
/// Umgebung (für die angemeldeten Ansichten, sonst übersprungen):
/// CRMINI_UITEST_SERVER, CRMINI_UITEST_EMAIL, CRMINI_UITEST_PASSWORD, CRMINI_UITEST_TENANT
final class AccessibilityAuditTests: XCTestCase {
    private var findings: [String] = []

    override func setUp() {
        continueAfterFailure = true
    }

    // Reihenfolge per Name: erst der Anmeldebildschirm (frische Installation), dann die angemeldeten Ansichten.
    func test1_Anmeldung() throws {
        let app = XCUIApplication()
        app.launchEnvironment["CRMINI_UITEST_SIGNOUT"] = "1"
        app.launch()
        XCTAssertTrue(app.buttons["Anmelden"].waitForExistence(timeout: 20), "Anmeldebildschirm erscheint")
        audit(app, screen: "Anmeldung")
        report()
    }

    func test2_AngemeldeteAnsichten() throws {
        let env = ProcessInfo.processInfo.environment
        guard let server = env["CRMINI_UITEST_SERVER"], let email = env["CRMINI_UITEST_EMAIL"], let pw = env["CRMINI_UITEST_PASSWORD"] else {
            throw XCTSkip("Kein Testserver konfiguriert")
        }
        let app = XCUIApplication()
        app.launchEnvironment["CRMINI_UITEST_SERVER"] = server
        app.launchEnvironment["CRMINI_UITEST_EMAIL"] = email
        app.launchEnvironment["CRMINI_UITEST_PASSWORD"] = pw
        app.launchEnvironment["CRMINI_UITEST_TENANT"] = env["CRMINI_UITEST_TENANT"] ?? ""
        app.launch()

        XCTAssertTrue(element(app, "Übersicht").waitForExistence(timeout: 60), "angemeldet, Seitenleiste sichtbar")
        sleep(8)   // erster Abgleich

        for title in ["Übersicht", "Kontakte", "Pipeline", "Tickets", "Kampagnen", "Verträge", "Auswertungen"] {
            guard open(app, title) else { findings.append("[\(title)] Bereich nicht erreichbar"); continue }
            sleep(2)
            audit(app, screen: title)
            if title == "Kontakte" || title == "Tickets" {
                let cell = app.cells.element(boundBy: 0)
                if cell.waitForExistence(timeout: 5) {
                    cell.tap()
                    sleep(2)
                    audit(app, screen: "\(title) › Detail")
                    back(app)
                }
            }
            back(app)
        }
        #if os(iOS)
        // Einstellungen liegen in der Symbolleiste der Seitenleiste
        for _ in 0..<3 { back(app) }
        if app.buttons["Einstellungen"].waitForExistence(timeout: 5) {
            app.buttons["Einstellungen"].tap()
            sleep(2)
            audit(app, screen: "Einstellungen")
        }
        #endif
        report()
    }

    // MARK: - Hilfen

    private func audit(_ app: XCUIApplication, screen: String) {
        do {
            try app.performAccessibilityAudit(for: .all) { issue in
                let el = issue.element.map { "\($0.elementType.rawValue) „\($0.label)“ (\($0.identifier))" } ?? "–"
                self.findings.append("[\(screen)] \(issue.auditType) · \(issue.compactDescription) · \(el) · \(issue.detailedDescription)")
                return true   // sammeln statt sofort abbrechen
            }
            print("A11Y-OK: \(screen)")
        } catch {
            findings.append("[\(screen)] Audit nicht ausführbar: \(error)")
        }
    }

    private func report() {
        for f in findings { print("A11Y: \(f)") }
        let shot = XCTAttachment(screenshot: XCUIScreen.main.screenshot())
        shot.lifetime = .keepAlways
        add(shot)
        XCTAssertTrue(findings.isEmpty, "Barrierefreiheit: \(findings.count) Befund(e)\n" + findings.joined(separator: "\n"))
    }

    private func element(_ app: XCUIApplication, _ title: String) -> XCUIElement {
        let candidates = [app.buttons[title], app.staticTexts[title], app.cells[title], app.outlines.staticTexts[title]]
        return candidates.first(where: { $0.exists }) ?? app.staticTexts[title]
    }

    @discardableResult
    private func open(_ app: XCUIApplication, _ title: String) -> Bool {
        let e = element(app, title)
        guard e.waitForExistence(timeout: 5) else { return false }
        e.tap()
        return true
    }

    private func back(_ app: XCUIApplication) {
        #if os(iOS)
        let b = app.navigationBars.buttons.element(boundBy: 0)
        if b.exists && b.isHittable { b.tap(); sleep(1) }
        #endif
    }
}
