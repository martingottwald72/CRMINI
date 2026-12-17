<?php
// E-038: Gemeinsamer Mail-Editor (formatierter Text) mit Dateianhängen für alle Stellen, an denen Mails geschrieben werden.
// HTML wird nur bereinigt gespeichert (App\Support\RichText); die Textfassung bleibt in "body" (Suche, Verlauf, Datenauskunft).
// Anhänge liegen als normale Dateien am Datensatz (Tabelle attachments) und werden je Nachricht verknüpft.

$html = static fn(string $t): array => ['mysql' => "ALTER TABLE $t ADD COLUMN body_html MEDIUMTEXT NULL", 'sqlite' => "ALTER TABLE $t ADD COLUMN body_html TEXT NULL"];

return [
    $html('outbound_messages'),
    $html('activities'),
    $html('case_messages'),
    "CREATE TABLE outbound_attachments (
        id {pk},
        tenant_id {id} NOT NULL,
        message_id {id} NOT NULL,
        attachment_id {id} NOT NULL,
        CONSTRAINT uq_oa_tid UNIQUE (tenant_id, id),
        CONSTRAINT uq_oa_pair UNIQUE (tenant_id, message_id, attachment_id),
        CONSTRAINT fk_oa_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id),
        CONSTRAINT fk_oa_message FOREIGN KEY (tenant_id, message_id) REFERENCES outbound_messages(tenant_id, id),
        CONSTRAINT fk_oa_attachment FOREIGN KEY (tenant_id, attachment_id) REFERENCES attachments(tenant_id, id)
    ){engine}",
];
