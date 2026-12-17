<?php
// E-026: Öffnungsrate von Werbe-Mails – je Mandant einschaltbar (Standard aus), nur für Mails an Personen mit Einwilligung.

return [
    "ALTER TABLE outbound_messages ADD COLUMN track_open SMALLINT NOT NULL DEFAULT 0",
    "ALTER TABLE outbound_messages ADD COLUMN opened_at DATETIME NULL",
];
