<?php
// E-037: Newsletter mit Verteilern (Kontaktpool), Abmeldung, Versandplanung, HTML-Editor und Anhängen.

$newsletters = static fn(string $text): string => "CREATE TABLE newsletters (
        id {pk},
        tenant_id {id} NOT NULL,
        name VARCHAR(120) NOT NULL,
        subject VARCHAR(190) NOT NULL,
        preheader VARCHAR(190) NULL,
        body_html $text NOT NULL,
        status VARCHAR(12) NOT NULL DEFAULT 'draft',
        scheduled_at DATETIME NULL,
        scheduled_by_user_id {id} NULL,
        started_at DATETIME NULL,
        finished_at DATETIME NULL,
        recipients INTEGER NOT NULL DEFAULT 0,
        owner_user_id {id} NULL,
        version INTEGER NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        deleted_at DATETIME NULL,
        CONSTRAINT uq_nl_tid UNIQUE (tenant_id, id),
        CONSTRAINT fk_nl_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id),
        CONSTRAINT fk_nl_sched FOREIGN KEY (scheduled_by_user_id) REFERENCES users(id),
        CONSTRAINT fk_nl_owner FOREIGN KEY (owner_user_id) REFERENCES users(id)
    ){engine}";

return [
    // Verteiler: von Hand gepflegte Kontaktliste, optional ergänzt um die Treffer einer Zielgruppe (dynamisch)
    "CREATE TABLE mailing_lists (
        id {pk},
        tenant_id {id} NOT NULL,
        name VARCHAR(120) NOT NULL,
        description VARCHAR(255) NULL,
        segment_id {id} NULL,
        version INTEGER NOT NULL DEFAULT 1,
        created_by_user_id {id} NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        deleted_at DATETIME NULL,
        CONSTRAINT uq_ml_tid UNIQUE (tenant_id, id),
        CONSTRAINT fk_ml_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id),
        CONSTRAINT fk_ml_segment FOREIGN KEY (tenant_id, segment_id) REFERENCES segments(tenant_id, id),
        CONSTRAINT fk_ml_user FOREIGN KEY (created_by_user_id) REFERENCES users(id)
    ){engine}",
    "CREATE TABLE mailing_list_members (
        id {pk},
        tenant_id {id} NOT NULL,
        list_id {id} NOT NULL,
        contact_id {id} NOT NULL,
        added_by_user_id {id} NULL,
        unsubscribed_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        CONSTRAINT uq_mlm_tid UNIQUE (tenant_id, id),
        CONSTRAINT uq_mlm_member UNIQUE (tenant_id, list_id, contact_id),
        CONSTRAINT fk_mlm_list FOREIGN KEY (tenant_id, list_id) REFERENCES mailing_lists(tenant_id, id),
        CONSTRAINT fk_mlm_contact FOREIGN KEY (tenant_id, contact_id) REFERENCES contacts(tenant_id, id),
        CONSTRAINT fk_mlm_user FOREIGN KEY (added_by_user_id) REFERENCES users(id)
    ){engine}",
    "CREATE INDEX ix_mlm_contact ON mailing_list_members (tenant_id, contact_id)",

    // Newsletter: Inhalt als bereinigtes HTML (Allowlist), Versand zum geplanten Zeitpunkt über tick
    ['mysql' => $newsletters('MEDIUMTEXT'), 'sqlite' => $newsletters('TEXT')],
    "CREATE INDEX ix_nl_due ON newsletters (status, scheduled_at)",
    "CREATE TABLE newsletter_lists (
        id {pk},
        tenant_id {id} NOT NULL,
        newsletter_id {id} NOT NULL,
        list_id {id} NOT NULL,
        CONSTRAINT uq_nll UNIQUE (tenant_id, newsletter_id, list_id),
        CONSTRAINT fk_nll_nl FOREIGN KEY (tenant_id, newsletter_id) REFERENCES newsletters(tenant_id, id),
        CONSTRAINT fk_nll_list FOREIGN KEY (tenant_id, list_id) REFERENCES mailing_lists(tenant_id, id)
    ){engine}",

    // Ausgehende Nachrichten: Bezug zum Newsletter und HTML-Fassung
    "ALTER TABLE outbound_messages ADD COLUMN newsletter_id {id} NULL",
    ['mysql' => 'ALTER TABLE outbound_messages ADD COLUMN body_html MEDIUMTEXT NULL', 'sqlite' => 'ALTER TABLE outbound_messages ADD COLUMN body_html TEXT NULL'],
    ['mysql' => 'ALTER TABLE outbound_messages ADD CONSTRAINT fk_om_newsletter FOREIGN KEY (tenant_id, newsletter_id) REFERENCES newsletters(tenant_id, id)'],
    "ALTER TABLE outbound_messages ADD COLUMN clicked_at DATETIME NULL",
    "ALTER TABLE outbound_messages ADD COLUMN unsubscribed_at DATETIME NULL",
    "CREATE INDEX ix_om_newsletter ON outbound_messages (tenant_id, newsletter_id, status)",
];
