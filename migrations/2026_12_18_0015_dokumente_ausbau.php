<?php
// E-041: Ausbau Dokumentvorlagen – Zahlungsbedingungen (Einstellungen → Unternehmensstamm), Dokument je Angebot
// bearbeitbar (eigene Fassung der Vorlage am Angebot), Dateiname der Logos für die Anzeige.

return [
    "CREATE TABLE payment_terms (
        id {pk},
        tenant_id {id} NOT NULL,
        name VARCHAR(120) NOT NULL,
        text VARCHAR(500) NOT NULL,
        due_days INTEGER NOT NULL DEFAULT 14,
        is_default SMALLINT NOT NULL DEFAULT 0,
        active SMALLINT NOT NULL DEFAULT 1,
        version INTEGER NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        CONSTRAINT uq_payment_terms_tid UNIQUE (tenant_id, id),
        CONSTRAINT uq_payment_terms_name UNIQUE (tenant_id, name),
        CONSTRAINT fk_payment_terms_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id)
    ){engine}",
    "ALTER TABLE companies ADD COLUMN payment_term_id {id} NULL",
    ['mysql' => 'ALTER TABLE companies ADD CONSTRAINT fk_companies_payment_term FOREIGN KEY (tenant_id, payment_term_id) REFERENCES payment_terms(tenant_id, id)'],
    // Eigene Fassung des Dokuments am Angebot (Texte, Farben, Größen); leer = gewählte bzw. Standardvorlage
    ['mysql' => 'ALTER TABLE quotes ADD COLUMN doc_config MEDIUMTEXT NULL', 'sqlite' => 'ALTER TABLE quotes ADD COLUMN doc_config TEXT NULL'],
    "ALTER TABLE document_templates ADD COLUMN logo_name VARCHAR(190) NULL",
];
