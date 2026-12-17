<?php
// E-038: Dokumentvorlagen (Vorlagen-Editor) für Angebote – später auch für Rechnungen (Spalte kind).
// Gestaltung als JSON in `config` (nur geprüfte Werte, siehe App\Sales\DocTemplates), eigenes Dokumentlogo
// wie das Mandantenlogo unter storage/logos/<Schlüssel>. Angebote verweisen optional auf eine Vorlage;
// ohne Verweis gilt die Standardvorlage des Mandanten, ohne Vorlage die bisherigen Einstellungen.

return [
    "CREATE TABLE document_templates (
        id {pk},
        tenant_id {id} NOT NULL,
        kind VARCHAR(20) NOT NULL DEFAULT 'quote',
        name VARCHAR(120) NOT NULL,
        is_default SMALLINT NOT NULL DEFAULT 0,
        config TEXT NOT NULL,
        logo_key VARCHAR(60) NULL,
        version INTEGER NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        CONSTRAINT uq_document_templates_tid UNIQUE (tenant_id, id),
        CONSTRAINT uq_document_templates_name UNIQUE (tenant_id, kind, name),
        CONSTRAINT fk_document_templates_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id)
    ){engine}",
    "ALTER TABLE quotes ADD COLUMN template_id {id} NULL",
    ['mysql' => 'ALTER TABLE quotes ADD CONSTRAINT fk_quotes_doc_template FOREIGN KEY (tenant_id, template_id) REFERENCES document_templates(tenant_id, id)'],
];
