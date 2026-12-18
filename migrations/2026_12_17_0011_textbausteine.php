<?php
// Textbausteine ausbauen (E-036): Gültigkeit von/bis, aktiv/pausiert, Bereich, Einsatzbereich (Kanal) und Verwendung
// „zum Einfügen“ oder „automatisch an jede passende Mail anhängen“ (z. B. Signatur, Urlaubshinweis, Pflichtangaben).
// Bestehende Bausteine bleiben Ticketantworten zum Einfügen (Kanal service, Verwendung insert).

return [
    "ALTER TABLE text_snippets ADD COLUMN mode VARCHAR(10) NOT NULL DEFAULT 'insert'",
    "ALTER TABLE text_snippets ADD COLUMN channel VARCHAR(10) NOT NULL DEFAULT 'service'",
    "ALTER TABLE text_snippets ADD COLUMN valid_from DATE NULL",
    "ALTER TABLE text_snippets ADD COLUMN valid_until DATE NULL",
    "ALTER TABLE text_snippets ADD COLUMN active SMALLINT NOT NULL DEFAULT 1",
    "ALTER TABLE text_snippets ADD COLUMN position INTEGER NOT NULL DEFAULT 0",
    "ALTER TABLE text_snippets ADD COLUMN version INTEGER NOT NULL DEFAULT 1",
    "ALTER TABLE text_snippets ADD COLUMN updated_by_user_id {id} NULL",
    "CREATE INDEX ix_snip_use ON text_snippets (tenant_id, mode, channel, active)",
    ['mysql' => 'ALTER TABLE text_snippets ADD CONSTRAINT fk_snip_area FOREIGN KEY (tenant_id, area_id) REFERENCES areas(tenant_id, id)'],
    ['mysql' => 'ALTER TABLE text_snippets ADD CONSTRAINT fk_snip_user FOREIGN KEY (updated_by_user_id) REFERENCES users(id)'],
];
