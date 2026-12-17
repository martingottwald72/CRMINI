<?php
// Fachabnahme 2: Leads eines Bereichs reihum an die Mitglieder des Standard-Teams verteilen (nach Auslastung).

return [
    "ALTER TABLE areas ADD COLUMN round_robin SMALLINT NOT NULL DEFAULT 0",
];
