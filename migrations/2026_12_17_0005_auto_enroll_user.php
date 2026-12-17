<?php
// Nachprüfung N3: Die automatische Kampagnenaufnahme nutzt den Sichtbereich der Person, die sie eingeschaltet
// bzw. zuletzt mit eingeschalteter Aufnahme gespeichert hat – nicht den der (frei zuweisbaren) Verantwortlichen.

return [
    "ALTER TABLE campaigns ADD COLUMN auto_enroll_user_id {id} NULL",
    "UPDATE campaigns SET auto_enroll = 0 WHERE auto_enroll = 1",   // bestehende Einstellungen ohne Nachweis abschalten
];
