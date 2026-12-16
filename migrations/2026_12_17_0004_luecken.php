<?php
// Lückenschluss nach unabhängiger Fachabnahme (docs/pruefberichte/2026-12-16-fachabnahme-unabhaengig.md):
// Angebotspositionen mit Steuersatz und Online-Ansicht, Dateianhänge, Textbausteine, Zusammenführen (Kontakte, Unternehmen, Tickets),
// Firmenhierarchie und Ansprechpartnerrolle, eigene Felder, Veranstaltungsdaten, A/B-Varianten, dynamische Zielgruppen,
// Datenschutz-Recht. Siehe docs/entscheidungen.md E-019 … E-022.

use App\Core\Db;

return [
    // ---------- Angebote ----------
    "ALTER TABLE quote_items ADD COLUMN tax_rate INTEGER NOT NULL DEFAULT 19",
    "ALTER TABLE quote_items ADD COLUMN unit VARCHAR(20) NULL",
    "CREATE INDEX ix_qi_version ON quote_items (tenant_id, quote_version_id)",
    "ALTER TABLE quotes ADD COLUMN public_token_hash VARCHAR(64) NULL",
    "ALTER TABLE quotes ADD COLUMN public_until DATETIME NULL",
    "CREATE INDEX ix_quotes_token ON quotes (public_token_hash)",

    // ---------- Dateien ----------
    "CREATE TABLE attachments (
        id {pk},
        tenant_id {id} NOT NULL,
        resource VARCHAR(30) NOT NULL,
        record_id {id} NOT NULL,
        filename VARCHAR(190) NOT NULL,
        mime VARCHAR(100) NOT NULL,
        size_bytes BIGINT NOT NULL,
        sha256 CHAR(64) NOT NULL,
        storage_key VARCHAR(80) NOT NULL,
        uploaded_by_user_id {id} NULL,
        created_at DATETIME NOT NULL,
        deleted_at DATETIME NULL,
        CONSTRAINT uq_att_tid UNIQUE (tenant_id, id),
        CONSTRAINT uq_att_key UNIQUE (storage_key),
        CONSTRAINT fk_att_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id),
        CONSTRAINT fk_att_user FOREIGN KEY (uploaded_by_user_id) REFERENCES users(id)
    ){engine}",
    "CREATE INDEX ix_att_record ON attachments (tenant_id, resource, record_id)",

    // ---------- Service ----------
    "CREATE TABLE text_snippets (
        id {pk},
        tenant_id {id} NOT NULL,
        title VARCHAR(120) NOT NULL,
        body TEXT NOT NULL,
        area_id {id} NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        CONSTRAINT uq_snip_tid UNIQUE (tenant_id, id),
        CONSTRAINT fk_snip_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id)
    ){engine}",
    "ALTER TABLE cases ADD COLUMN merged_into_id {id} NULL",

    // ---------- Stammdaten ----------
    "ALTER TABLE contacts ADD COLUMN merged_into_id {id} NULL",
    "ALTER TABLE contacts ADD COLUMN contact_role VARCHAR(60) NULL",
    "ALTER TABLE contacts ADD COLUMN anonymized_at DATETIME NULL",
    "ALTER TABLE leads ADD COLUMN anonymized_at DATETIME NULL",
    "ALTER TABLE companies ADD COLUMN merged_into_id {id} NULL",
    "ALTER TABLE companies ADD COLUMN parent_company_id {id} NULL",
    "CREATE INDEX ix_companies_parent ON companies (tenant_id, parent_company_id)",
    "CREATE INDEX ix_leads_mail ON leads (tenant_id, email)",

    // Eigene Felder je Ressource (Wert als Text, typisiert über die Definition)
    "CREATE TABLE custom_fields (
        id {pk},
        tenant_id {id} NOT NULL,
        resource VARCHAR(30) NOT NULL,
        field_key VARCHAR(40) NOT NULL,
        label VARCHAR(80) NOT NULL,
        type VARCHAR(10) NOT NULL DEFAULT 'text',
        options TEXT NULL,
        position INTEGER NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL,
        CONSTRAINT uq_cf_tid UNIQUE (tenant_id, id),
        CONSTRAINT uq_cf_key UNIQUE (tenant_id, resource, field_key),
        CONSTRAINT fk_cf_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id)
    ){engine}",
    "CREATE TABLE custom_values (
        id {pk},
        tenant_id {id} NOT NULL,
        field_id {id} NOT NULL,
        record_id {id} NOT NULL,
        value TEXT NULL,
        updated_at DATETIME NOT NULL,
        CONSTRAINT uq_cv UNIQUE (tenant_id, field_id, record_id),
        CONSTRAINT fk_cv_field FOREIGN KEY (tenant_id, field_id) REFERENCES custom_fields(tenant_id, id)
    ){engine}",

    // ---------- Marketing ----------
    "ALTER TABLE campaigns ADD COLUMN event_start DATETIME NULL",
    "ALTER TABLE campaigns ADD COLUMN event_location VARCHAR(190) NULL",
    "ALTER TABLE campaigns ADD COLUMN capacity INTEGER NULL",
    "ALTER TABLE campaigns ADD COLUMN auto_enroll SMALLINT NOT NULL DEFAULT 0",
    "ALTER TABLE outbound_messages ADD COLUMN variant CHAR(1) NULL",
    "ALTER TABLE outbound_messages ADD COLUMN step_position INTEGER NULL",

    // Recht „Datenschutzanfragen bearbeiten“ für bestehende Administrationsrollen;
    // Produktkatalog und Wissensartikel für Beratung/Teamleitung mandantenweit lesbar (Korrektur der Rollenvorlage)
    static function (Db $db): void {
        $db->run("UPDATE role_permissions SET scope = 'tenant' WHERE permission IN ('product.read','kb.read')
                  AND role_id IN (SELECT id FROM roles WHERE role_key IN ('consultant','teamlead') AND is_system = 1)");
        foreach ($db->all("SELECT r.id, r.tenant_id FROM roles r WHERE r.role_key = 'admin' AND r.is_system = 1") as $r) {
            if (!$db->value('SELECT 1 FROM role_permissions WHERE tenant_id = ? AND role_id = ? AND permission = ?', [$r['tenant_id'], $r['id'], 'privacy.admin'])) {
                $db->insert('role_permissions', ['tenant_id' => (int)$r['tenant_id'], 'role_id' => (int)$r['id'], 'permission' => 'privacy.admin', 'scope' => 'tenant']);
            }
        }
    },
];
