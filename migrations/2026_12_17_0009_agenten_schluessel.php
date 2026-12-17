<?php
// E-030: Agenten-Schlüssel für die JSON-API – eigene Art von Zugangsschlüssel mit eingeschränkten Rechten.
// Bestehende Geräte-Token bleiben unverändert (kind = 'device', schreiben und löschen wie bisher).

return [
    "ALTER TABLE api_tokens ADD COLUMN kind VARCHAR(10) NOT NULL DEFAULT 'device'",
    "ALTER TABLE api_tokens ADD COLUMN can_write SMALLINT NOT NULL DEFAULT 1",
    "ALTER TABLE api_tokens ADD COLUMN can_delete SMALLINT NOT NULL DEFAULT 1",
];
