<?php
// E-039: Rechnungen aus Aufträgen mit E-Rechnung (ZUGFeRD / XRechnung).
// Rechnungen sind nach dem Festschreiben unveränderlich (GoBD): Nummer, Daten-Schnappschuss, XML und PDF werden
// beim Festschreiben einmal erzeugt und mit SHA-256 gespeichert. Korrektur nur über Storno (Rechnungskorrektur 381).

use App\Authz\Permissions;
use App\Core\Db;

return [
    // Kundenstamm: Rechnungsanschrift, USt-IdNr., E-Rechnungsformat und Rechnungs-Mailadresse
    "ALTER TABLE companies ADD COLUMN street VARCHAR(190) NULL",
    "ALTER TABLE companies ADD COLUMN postal_code VARCHAR(20) NULL",
    "ALTER TABLE companies ADD COLUMN country_code CHAR(2) NULL",
    "ALTER TABLE companies ADD COLUMN vat_id VARCHAR(30) NULL",
    "ALTER TABLE companies ADD COLUMN invoice_email VARCHAR(190) NULL",
    "ALTER TABLE companies ADD COLUMN einvoice_format VARCHAR(12) NULL",
    "ALTER TABLE companies ADD COLUMN buyer_reference VARCHAR(100) NULL",

    "CREATE TABLE invoices (
        id {pk},
        tenant_id {id} NOT NULL,
        order_id {id} NULL,
        company_id {id} NOT NULL,
        cancels_invoice_id {id} NULL,
        number VARCHAR(30) NULL,
        type_code SMALLINT NOT NULL DEFAULT 380,
        status VARCHAR(12) NOT NULL DEFAULT 'draft',
        format VARCHAR(12) NOT NULL DEFAULT 'zugferd',
        title VARCHAR(190) NOT NULL,
        currency CHAR(3) NOT NULL DEFAULT 'EUR',
        net_cents BIGINT NOT NULL DEFAULT 0,
        tax_cents BIGINT NOT NULL DEFAULT 0,
        gross_cents BIGINT NOT NULL DEFAULT 0,
        issue_date DATE NULL,
        due_days INTEGER NOT NULL DEFAULT 14,
        due_date DATE NULL,
        period_start DATE NULL,
        period_end DATE NULL,
        buyer_order_reference VARCHAR(100) NULL,
        note TEXT NULL,
        snapshot MEDIUMTEXT NULL,
        xml_doc MEDIUMTEXT NULL,
        xml_sha256 CHAR(64) NULL,
        pdf_doc MEDIUMTEXT NULL,
        pdf_sha256 CHAR(64) NULL,
        issued_at DATETIME NULL,
        issued_by_user_id {id} NULL,
        sent_at DATETIME NULL,
        sent_to VARCHAR(190) NULL,
        paid_at DATE NULL,
        cancelled_at DATETIME NULL,
        owner_user_id {id} NULL,
        team_id {id} NULL,
        version INTEGER NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        deleted_at DATETIME NULL,
        CONSTRAINT uq_invoices_tid UNIQUE (tenant_id, id),
        CONSTRAINT uq_invoices_number UNIQUE (tenant_id, number),
        CONSTRAINT fk_invoices_order FOREIGN KEY (tenant_id, order_id) REFERENCES orders(tenant_id, id),
        CONSTRAINT fk_invoices_company FOREIGN KEY (tenant_id, company_id) REFERENCES companies(tenant_id, id),
        CONSTRAINT fk_invoices_cancels FOREIGN KEY (tenant_id, cancels_invoice_id) REFERENCES invoices(tenant_id, id),
        CONSTRAINT fk_invoices_team FOREIGN KEY (tenant_id, team_id) REFERENCES teams(tenant_id, id),
        CONSTRAINT fk_invoices_owner FOREIGN KEY (owner_user_id) REFERENCES users(id),
        CONSTRAINT fk_invoices_issuer FOREIGN KEY (issued_by_user_id) REFERENCES users(id)
    ){engine}",
    "CREATE INDEX ix_invoices_order ON invoices (tenant_id, order_id)",
    "CREATE INDEX ix_invoices_status ON invoices (tenant_id, status, due_date)",

    "CREATE TABLE invoice_items (
        id {pk},
        tenant_id {id} NOT NULL,
        invoice_id {id} NOT NULL,
        position INTEGER NOT NULL,
        product_id {id} NULL,
        description VARCHAR(255) NOT NULL,
        unit VARCHAR(20) NULL,
        quantity_milli BIGINT NOT NULL,
        unit_price_cents BIGINT NOT NULL,
        discount_pct SMALLINT NOT NULL DEFAULT 0,
        tax_rate SMALLINT NOT NULL,
        total_cents BIGINT NOT NULL,
        created_at DATETIME NOT NULL,
        CONSTRAINT uq_ii_tid UNIQUE (tenant_id, id),
        CONSTRAINT fk_ii_invoice FOREIGN KEY (tenant_id, invoice_id) REFERENCES invoices(tenant_id, id),
        CONSTRAINT fk_ii_product FOREIGN KEY (tenant_id, product_id) REFERENCES products(tenant_id, id)
    ){engine}",
    "CREATE INDEX ix_ii_invoice ON invoice_items (tenant_id, invoice_id, position)",

    // Rechnungsversand: Anhänge werden beim Versand aus der festgeschriebenen Rechnung gelesen
    "ALTER TABLE outbound_messages ADD COLUMN invoice_id {id} NULL",
    ['mysql' => 'ALTER TABLE outbound_messages ADD CONSTRAINT fk_om_invoice FOREIGN KEY (tenant_id, invoice_id) REFERENCES invoices(tenant_id, id)'],

    // Rechte für bestehende Mandanten nachziehen (nur Systemrollen, nur fehlende Einträge)
    static function (Db $db): void {
        $defaults = Permissions::defaultRoles();
        foreach ($db->all('SELECT id, tenant_id, role_key FROM roles WHERE is_system = 1') as $role) {
            foreach ($defaults[$role['role_key']][1] ?? [] as $perm => $scope) {
                if (!str_starts_with($perm, 'invoice.')) {
                    continue;
                }
                $exists = $db->value('SELECT 1 FROM role_permissions WHERE tenant_id = ? AND role_id = ? AND permission = ?', [$role['tenant_id'], $role['id'], $perm]);
                if (!$exists) {
                    $db->insert('role_permissions', ['tenant_id' => (int)$role['tenant_id'], 'role_id' => (int)$role['id'], 'permission' => $perm, 'scope' => $scope]);
                }
            }
        }
    },
];
