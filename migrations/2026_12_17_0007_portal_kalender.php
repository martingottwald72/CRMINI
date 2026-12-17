<?php
// Grenzen aus der Fachabnahme schließen: Ticketstatus für Kundinnen und Kunden über persönlichen Link (schlankes Kundenportal)
// und Kalender-Abonnement (ICS) der eigenen geplanten Termine, Anrufe und Aufgaben. Beide Schlüssel nur als SHA-256.

return [
    "ALTER TABLE cases ADD COLUMN portal_token_hash CHAR(64) NULL",
    "ALTER TABLE cases ADD COLUMN portal_until DATETIME NULL",
    "CREATE INDEX ix_cases_portal ON cases (portal_token_hash)",
    "ALTER TABLE memberships ADD COLUMN calendar_token_hash CHAR(64) NULL",
    "CREATE INDEX ix_memberships_cal ON memberships (calendar_token_hash)",
];
