import Foundation
import CRMiniKit

/// Feldart für Formulare und Detailansichten.
enum FieldKind: Equatable {
    case text, multiline, email, phone, url, number, money, date, dateTime, bool
    case choice(String)          // Aufzählung aus Registry::ENUMS, Schlüssel "resource.field"
    case reference(String)       // Verweis auf andere Ressource (UUID)
    case stage, member, area
}

struct FieldDef: Identifiable {
    let key: String
    let label: String
    let kind: FieldKind
    var required = false
    var readOnly = false
    var id: String { key }
}

/// Beschreibung einer Ressource für die Oberfläche (Titel, Symbole, Felder). Deckungsgleich mit der Positivliste des Servers (App\Sync\Registry).
struct ResourceSchema {
    let resource: String
    let plural: String
    let singular: String
    let symbol: String
    let fields: [FieldDef]
    var titleKeys: [String]
    var subtitleKeys: [String] = []
    var statusKey: String?
    var amountKey: String?
    var dateKey: String?
    var searchKeys: [String] = []
    var canCreate = true
    var canEdit = true

    func titleOf(_ d: RecordData) -> String {
        let parts = titleKeys.compactMap { d[$0]?.stringValue }.filter { !$0.isEmpty }
        return parts.isEmpty ? singular : parts.joined(separator: resource == "contact" ? " " : " · ")
    }

    func subtitleOf(_ d: RecordData) -> String {
        subtitleKeys.compactMap { k -> String? in
            guard let v = d[k]?.stringValue, !v.isEmpty else { return nil }
            if let f = fields.first(where: { $0.key == k }), case .choice(let e) = f.kind { return Labels.value(e, v) }
            if k.hasSuffix("_cents") { return Fmt.money(Int(v)) }
            return v
        }.joined(separator: " · ")
    }

    static func of(_ resource: String) -> ResourceSchema { all[resource] ?? all["company"]! }

    static let all: [String: ResourceSchema] = Dictionary(uniqueKeysWithValues: list.map { ($0.resource, $0) })

    static let list: [ResourceSchema] = [
        ResourceSchema(resource: "campaign", plural: "Kampagnen", singular: "Kampagne", symbol: "megaphone", fields: [
            FieldDef(key: "name", label: "Name", kind: .text, required: true),
            FieldDef(key: "type", label: "Art", kind: .choice("campaign.type")),
            FieldDef(key: "status", label: "Status", kind: .choice("campaign.status")),
            FieldDef(key: "objective", label: "Ziel", kind: .text),
            FieldDef(key: "start_date", label: "Start", kind: .date),
            FieldDef(key: "end_date", label: "Ende", kind: .date),
            FieldDef(key: "budget_cents", label: "Budget", kind: .money),
            FieldDef(key: "actual_cost_cents", label: "Ist-Kosten", kind: .money),
            FieldDef(key: "expected_revenue_cents", label: "Erwarteter Umsatz", kind: .money),
            FieldDef(key: "description", label: "Beschreibung", kind: .multiline),
        ], titleKeys: ["name"], subtitleKeys: ["type", "status"], statusKey: "status", amountKey: "budget_cents", dateKey: "start_date", searchKeys: ["objective"]),
        ResourceSchema(resource: "lead", plural: "Leads", singular: "Lead", symbol: "person.badge.plus", fields: [
            FieldDef(key: "title", label: "Titel", kind: .text, required: true),
            FieldDef(key: "company_name", label: "Firma", kind: .text),
            FieldDef(key: "contact_name", label: "Ansprechperson", kind: .text),
            FieldDef(key: "email", label: "E-Mail", kind: .email),
            FieldDef(key: "phone", label: "Telefon", kind: .phone),
            FieldDef(key: "source", label: "Quelle", kind: .text),
            FieldDef(key: "status", label: "Status", kind: .choice("lead.status")),
            FieldDef(key: "priority", label: "Priorität", kind: .choice("lead.priority")),
            FieldDef(key: "campaign_id", label: "Kampagne", kind: .reference("campaign")),
            FieldDef(key: "area_id", label: "Bereich", kind: .area),
            FieldDef(key: "next_action", label: "Nächste Aktion", kind: .text),
            FieldDef(key: "next_action_at", label: "Fällig", kind: .dateTime),
            FieldDef(key: "score", label: "Punkte", kind: .number, readOnly: true),
            FieldDef(key: "notes", label: "Notizen", kind: .multiline),
        ], titleKeys: ["title"], subtitleKeys: ["company_name", "status"], statusKey: "status", dateKey: "next_action_at", searchKeys: ["email", "contact_name", "source"]),
        ResourceSchema(resource: "opportunity", plural: "Verkaufschancen", singular: "Verkaufschance", symbol: "chart.line.uptrend.xyaxis", fields: [
            FieldDef(key: "title", label: "Titel", kind: .text, required: true),
            FieldDef(key: "company_id", label: "Unternehmen", kind: .reference("company")),
            FieldDef(key: "contact_id", label: "Kontakt", kind: .reference("contact")),
            FieldDef(key: "stage_id", label: "Phase", kind: .stage),
            FieldDef(key: "amount_cents", label: "Wert", kind: .money),
            FieldDef(key: "probability", label: "Wahrscheinlichkeit (%)", kind: .number),
            FieldDef(key: "expected_close_date", label: "Erwarteter Abschluss", kind: .date),
            FieldDef(key: "next_action", label: "Nächste Aktion", kind: .text),
            FieldDef(key: "next_action_at", label: "Fällig", kind: .dateTime),
            FieldDef(key: "lost_reason", label: "Verlustgrund", kind: .text),
            FieldDef(key: "campaign_id", label: "Kampagne", kind: .reference("campaign")),
        ], titleKeys: ["title"], subtitleKeys: ["amount_cents"], statusKey: "stage_id", amountKey: "amount_cents", dateKey: "expected_close_date"),
        ResourceSchema(resource: "quote", plural: "Angebote", singular: "Angebot", symbol: "doc.text", fields: [
            FieldDef(key: "number", label: "Nummer", kind: .text, readOnly: true),
            FieldDef(key: "title", label: "Titel", kind: .text, readOnly: true),
            FieldDef(key: "status", label: "Status", kind: .choice("quote.status"), readOnly: true),
            FieldDef(key: "current_version", label: "Version", kind: .number, readOnly: true),
            FieldDef(key: "opportunity_id", label: "Verkaufschance", kind: .reference("opportunity"), readOnly: true),
            FieldDef(key: "company_id", label: "Unternehmen", kind: .reference("company"), readOnly: true),
        ], titleKeys: ["number", "title"], subtitleKeys: ["status"], statusKey: "status", canCreate: false, canEdit: false),
        ResourceSchema(resource: "order", plural: "Aufträge", singular: "Auftrag", symbol: "shippingbox", fields: [
            FieldDef(key: "number", label: "Nummer", kind: .text, readOnly: true),
            FieldDef(key: "title", label: "Titel", kind: .text, readOnly: true),
            FieldDef(key: "status", label: "Status", kind: .text, readOnly: true),
            FieldDef(key: "amount_cents", label: "Betrag", kind: .money, readOnly: true),
            FieldDef(key: "company_id", label: "Unternehmen", kind: .reference("company"), readOnly: true),
            FieldDef(key: "ordered_at", label: "Beauftragt", kind: .dateTime, readOnly: true),
        ], titleKeys: ["number", "title"], subtitleKeys: ["amount_cents"], statusKey: "status", amountKey: "amount_cents", dateKey: "ordered_at", canCreate: false, canEdit: false),
        ResourceSchema(resource: "project", plural: "Projekte", singular: "Projekt", symbol: "hammer", fields: [
            FieldDef(key: "title", label: "Titel", kind: .text, readOnly: true),
            FieldDef(key: "status", label: "Status", kind: .text, readOnly: true),
            FieldDef(key: "start_date", label: "Start", kind: .date, readOnly: true),
            FieldDef(key: "end_date", label: "Ende", kind: .date, readOnly: true),
            FieldDef(key: "company_id", label: "Unternehmen", kind: .reference("company"), readOnly: true),
            FieldDef(key: "scope_text", label: "Leistungsumfang", kind: .multiline, readOnly: true),
            FieldDef(key: "feedback_score", label: "Feedback (1–5)", kind: .number, readOnly: true),
        ], titleKeys: ["title"], subtitleKeys: ["status"], statusKey: "status", dateKey: "end_date", canCreate: false, canEdit: false),
        ResourceSchema(resource: "contract", plural: "Verträge", singular: "Vertrag", symbol: "signature", fields: [
            FieldDef(key: "number", label: "Nummer", kind: .text, readOnly: true),
            FieldDef(key: "title", label: "Titel", kind: .text, required: true),
            FieldDef(key: "company_id", label: "Kunde", kind: .reference("company")),
            FieldDef(key: "product_id", label: "Produkt", kind: .reference("product")),
            FieldDef(key: "status", label: "Status", kind: .choice("contract.status")),
            FieldDef(key: "value_cents", label: "Wert je Abrechnung", kind: .money),
            FieldDef(key: "billing_interval", label: "Abrechnung", kind: .choice("contract.billing_interval")),
            FieldDef(key: "start_date", label: "Beginn", kind: .date, required: true),
            FieldDef(key: "end_date", label: "Laufzeitende", kind: .date),
            FieldDef(key: "renewal_term_months", label: "Verlängerung (Monate)", kind: .number),
            FieldDef(key: "notice_period_days", label: "Kündigungsfrist (Tage)", kind: .number),
            FieldDef(key: "auto_renew", label: "Automatische Verlängerung", kind: .bool),
            FieldDef(key: "cancel_reason", label: "Kündigungsgrund", kind: .text),
        ], titleKeys: ["number", "title"], subtitleKeys: ["status", "value_cents"], statusKey: "status", amountKey: "value_cents", dateKey: "end_date"),
        ResourceSchema(resource: "product", plural: "Produkte", singular: "Produkt", symbol: "tag", fields: [
            FieldDef(key: "name", label: "Name", kind: .text, required: true),
            FieldDef(key: "sku", label: "Artikelnummer", kind: .text),
            FieldDef(key: "unit", label: "Einheit", kind: .text),
            FieldDef(key: "price_cents", label: "Preis netto", kind: .money),
            FieldDef(key: "tax_rate", label: "USt. (%)", kind: .number),
            FieldDef(key: "recurring", label: "Abrechnung", kind: .choice("product.recurring")),
            FieldDef(key: "is_active", label: "Aktiv", kind: .bool),
            FieldDef(key: "description", label: "Beschreibung", kind: .multiline),
        ], titleKeys: ["name"], subtitleKeys: ["price_cents", "recurring"], amountKey: "price_cents", searchKeys: ["sku"]),
        ResourceSchema(resource: "company", plural: "Unternehmen", singular: "Unternehmen", symbol: "building.2", fields: [
            FieldDef(key: "name", label: "Name", kind: .text, required: true),
            FieldDef(key: "industry", label: "Branche", kind: .text),
            FieldDef(key: "city", label: "Ort", kind: .text),
            FieldDef(key: "website", label: "Website", kind: .url),
            FieldDef(key: "customer_status", label: "Kundenstatus", kind: .choice("company.customer_status")),
            FieldDef(key: "employees", label: "Mitarbeitende", kind: .number),
            FieldDef(key: "notes", label: "Notizen", kind: .multiline),
        ], titleKeys: ["name"], subtitleKeys: ["city", "customer_status"], statusKey: "customer_status", searchKeys: ["industry", "website"]),
        ResourceSchema(resource: "contact", plural: "Kontakte", singular: "Kontakt", symbol: "person.crop.circle", fields: [
            FieldDef(key: "first_name", label: "Vorname", kind: .text),
            FieldDef(key: "last_name", label: "Nachname", kind: .text, required: true),
            FieldDef(key: "company_id", label: "Unternehmen", kind: .reference("company")),
            FieldDef(key: "position", label: "Position", kind: .text),
            FieldDef(key: "email", label: "E-Mail", kind: .email),
            FieldDef(key: "phone", label: "Telefon", kind: .phone),
            FieldDef(key: "city", label: "Ort", kind: .text),
            FieldDef(key: "lifecycle_stage", label: "Lebenszyklus", kind: .choice("contact.lifecycle_stage")),
            FieldDef(key: "source", label: "Quelle", kind: .text),
            FieldDef(key: "email_consent", label: "Werbeeinwilligung", kind: .choice("contact.email_consent"), readOnly: true),
            FieldDef(key: "do_not_contact", label: "Nicht für Werbung kontaktieren", kind: .bool),
            FieldDef(key: "score", label: "Punkte", kind: .number, readOnly: true),
        ], titleKeys: ["first_name", "last_name"], subtitleKeys: ["position", "email"], statusKey: "lifecycle_stage", searchKeys: ["email", "phone", "city"]),
        ResourceSchema(resource: "case", plural: "Tickets", singular: "Ticket", symbol: "lifepreserver", fields: [
            FieldDef(key: "number", label: "Nummer", kind: .text, readOnly: true),
            FieldDef(key: "subject", label: "Betreff", kind: .text, required: true),
            FieldDef(key: "status", label: "Status", kind: .choice("case.status")),
            FieldDef(key: "priority", label: "Priorität", kind: .choice("case.priority")),
            FieldDef(key: "channel", label: "Kanal", kind: .choice("case.channel")),
            FieldDef(key: "area_id", label: "Bereich", kind: .area),
            FieldDef(key: "assignee_user_id", label: "Zuständig", kind: .member),
            FieldDef(key: "contact_id", label: "Kontakt", kind: .reference("contact")),
            FieldDef(key: "company_id", label: "Unternehmen", kind: .reference("company")),
            FieldDef(key: "contract_id", label: "Vertrag", kind: .reference("contract")),
            FieldDef(key: "requester_name", label: "Name (ohne Kontakt)", kind: .text),
            FieldDef(key: "requester_email", label: "E-Mail für Antworten", kind: .email),
            FieldDef(key: "resolution_due_at", label: "Lösung fällig", kind: .dateTime, readOnly: true),
            FieldDef(key: "description", label: "Beschreibung", kind: .multiline),
        ], titleKeys: ["number", "subject"], subtitleKeys: ["status", "priority"], statusKey: "status", dateKey: "resolution_due_at", searchKeys: ["requester_email", "category"]),
        ResourceSchema(resource: "kb", plural: "Wissensdatenbank", singular: "Wissensartikel", symbol: "book", fields: [
            FieldDef(key: "title", label: "Titel", kind: .text, required: true),
            FieldDef(key: "category", label: "Kategorie", kind: .text),
            FieldDef(key: "status", label: "Status", kind: .choice("kb.status")),
            FieldDef(key: "body", label: "Inhalt", kind: .multiline, required: true),
        ], titleKeys: ["title"], subtitleKeys: ["category"], statusKey: "status", searchKeys: ["body"]),
        ResourceSchema(resource: "activity", plural: "Aufgaben & Aktivitäten", singular: "Aktivität", symbol: "checklist", fields: [
            FieldDef(key: "type", label: "Art", kind: .choice("activity.type"), required: true),
            FieldDef(key: "subject", label: "Betreff", kind: .text, required: true),
            FieldDef(key: "due_at", label: "Fällig", kind: .dateTime),
            FieldDef(key: "priority", label: "Priorität", kind: .choice("activity.priority")),
            FieldDef(key: "assignee_user_id", label: "Zuständig", kind: .member),
            FieldDef(key: "company_id", label: "Unternehmen", kind: .reference("company")),
            FieldDef(key: "contact_id", label: "Kontakt", kind: .reference("contact")),
            FieldDef(key: "lead_id", label: "Lead", kind: .reference("lead")),
            FieldDef(key: "opportunity_id", label: "Verkaufschance", kind: .reference("opportunity")),
            FieldDef(key: "case_id", label: "Ticket", kind: .reference("case")),
            FieldDef(key: "done_at", label: "Erledigt", kind: .dateTime),
            FieldDef(key: "body", label: "Notiz", kind: .multiline),
        ], titleKeys: ["subject"], subtitleKeys: ["type"], statusKey: "type", dateKey: "due_at"),
    ]
}

/// Deutsche Bezeichnungen für Aufzählungswerte.
enum Labels {
    static let map: [String: [String: String]] = [
        "lead.status": ["new": "Neu", "contacted": "Kontaktiert", "qualified": "Qualifiziert", "disqualified": "Disqualifiziert", "converted": "Überführt"],
        "lead.priority": ["low": "Niedrig", "normal": "Normal", "high": "Hoch"],
        "activity.type": ["task": "Aufgabe", "call": "Anruf", "meeting": "Termin", "email": "E-Mail", "note": "Notiz", "system": "System"],
        "activity.priority": ["low": "Niedrig", "normal": "Normal", "high": "Hoch"],
        "campaign.type": ["email": "E-Mail", "event": "Veranstaltung", "webinar": "Webinar", "phone": "Telefonaktion", "letter": "Brief", "social": "Social Media", "ads": "Anzeigen", "trade_fair": "Messe", "other": "Sonstiges"],
        "campaign.status": ["planned": "Geplant", "active": "Aktiv", "paused": "Pausiert", "completed": "Abgeschlossen", "cancelled": "Abgebrochen"],
        "case.status": ["new": "Neu", "open": "In Bearbeitung", "pending": "Wartet auf Kunde", "resolved": "Gelöst", "closed": "Geschlossen"],
        "case.priority": ["low": "Niedrig", "normal": "Normal", "high": "Hoch", "urgent": "Dringend"],
        "case.channel": ["email": "E-Mail", "phone": "Telefon", "web": "Webformular", "portal": "Portal", "chat": "Chat", "other": "Sonstiges"],
        "contract.status": ["draft": "Entwurf", "active": "Aktiv", "notice_given": "Gekündigt (läuft aus)", "cancelled": "Beendet", "expired": "Abgelaufen"],
        "contract.billing_interval": ["monthly": "monatlich", "quarterly": "quartalsweise", "yearly": "jährlich", "one_time": "einmalig"],
        "contact.lifecycle_stage": ["subscriber": "Abonnent", "lead": "Interessent", "mql": "Marketing-qualifiziert", "sql": "Vertriebs-qualifiziert", "opportunity": "In Verhandlung", "customer": "Kunde", "evangelist": "Empfehler", "churned": "Abgewandert"],
        "contact.email_consent": ["unknown": "unbekannt", "pending": "ausstehend", "granted": "erteilt", "revoked": "widerrufen"],
        "company.customer_status": ["prospect": "Interessent", "customer": "Kunde", "former": "Ehemaliger Kunde", "partner": "Partner"],
        "product.recurring": ["none": "einmalig", "monthly": "monatlich", "yearly": "jährlich"],
        "kb.status": ["draft": "Entwurf", "published": "Veröffentlicht", "archived": "Archiviert"],
        "quote.status": ["draft": "Entwurf", "sent": "Versendet", "accepted": "Angenommen", "rejected": "Abgelehnt"],
        "campaign_member.status": ["planned": "Geplant", "sent": "Angeschrieben", "clicked": "Geklickt", "responded": "Reagiert", "registered": "Angemeldet", "attended": "Teilgenommen", "converted": "Konvertiert", "bounced": "Unzustellbar", "unsubscribed": "Abgemeldet", "excluded": "Ausgeschlossen"],
    ]

    static func value(_ enumKey: String, _ v: String) -> String { map[enumKey]?[v] ?? v }

    static func options(_ enumKey: String, meta: Meta) -> [String] {
        if let fromServer = meta.enums[enumKey], !fromServer.isEmpty { return fromServer }
        return map[enumKey].map { Array($0.keys).sorted() } ?? []
    }
}
