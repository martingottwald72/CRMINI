<?php
// E-042: Formulardesigner (eigene Felder, Bereiche, Seitenumbrüche, Umfragen/Tests) und Mail-Catcher für den Newsletter.
// Ergebnisse liegen normalisiert in form_answers (eine Zeile je Feld und Eingang) – keine Tabellen zur Laufzeit.

return [
    // Formular: Einleitung, Schaltflächentext, Art (Formular/Umfrage/Test), Themenwahl beim Mail-Catcher, optimistische Sperre
    "ALTER TABLE web_forms ADD COLUMN intro TEXT NULL",
    "ALTER TABLE web_forms ADD COLUMN submit_label VARCHAR(60) NULL",
    "ALTER TABLE web_forms ADD COLUMN mode VARCHAR(10) NOT NULL DEFAULT 'form'",
    "ALTER TABLE web_forms ADD COLUMN show_score SMALLINT NOT NULL DEFAULT 0",
    "ALTER TABLE web_forms ADD COLUMN topic_choice VARCHAR(10) NOT NULL DEFAULT 'confirm'",
    "ALTER TABLE web_forms ADD COLUMN confirm_text VARCHAR(500) NULL",
    "ALTER TABLE web_forms ADD COLUMN version INTEGER NOT NULL DEFAULT 1",
    "ALTER TABLE web_forms ADD COLUMN designed SMALLINT NOT NULL DEFAULT 0",

    // Felder des Designers; Formulare ohne Felder nutzen weiter die festen Standardfelder (Name, E-Mail, Firma, Telefon, Nachricht)
    "CREATE TABLE form_fields (
        id {pk},
        tenant_id {id} NOT NULL,
        form_id {id} NOT NULL,
        position INTEGER NOT NULL DEFAULT 0,
        type VARCHAR(12) NOT NULL,
        field_key VARCHAR(40) NOT NULL,
        label VARCHAR(255) NOT NULL DEFAULT '',
        help TEXT NULL,
        required SMALLINT NOT NULL DEFAULT 0,
        options TEXT NULL,
        points INTEGER NOT NULL DEFAULT 0,
        maps_to VARCHAR(12) NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        deleted_at DATETIME NULL,
        CONSTRAINT uq_ff_tid UNIQUE (tenant_id, id),
        CONSTRAINT uq_ff_key UNIQUE (tenant_id, form_id, field_key),
        CONSTRAINT fk_ff_form FOREIGN KEY (tenant_id, form_id) REFERENCES web_forms(tenant_id, id)
    ){engine}",
    "CREATE INDEX ix_ff_form ON form_fields (tenant_id, form_id, position)",

    // Antworten: eine Zeile je Feld und Eingang (auswertbar, exportierbar)
    "CREATE TABLE form_answers (
        id {pk},
        tenant_id {id} NOT NULL,
        submission_id {id} NOT NULL,
        field_id {id} NOT NULL,
        value TEXT NULL,
        value_num DECIMAL(18,4) NULL,
        is_correct SMALLINT NULL,
        CONSTRAINT uq_fa_tid UNIQUE (tenant_id, id),
        CONSTRAINT uq_fa_one UNIQUE (tenant_id, submission_id, field_id),
        CONSTRAINT fk_fa_sub FOREIGN KEY (tenant_id, submission_id) REFERENCES form_submissions(tenant_id, id),
        CONSTRAINT fk_fa_field FOREIGN KEY (tenant_id, field_id) REFERENCES form_fields(tenant_id, id)
    ){engine}",
    "CREATE INDEX ix_fa_field ON form_answers (tenant_id, field_id)",

    // Eingang: Punktzahl (Test), gewählte Themen (Mail-Catcher), angelegter/gefundener Kontakt
    "ALTER TABLE form_submissions ADD COLUMN score INTEGER NULL",
    "ALTER TABLE form_submissions ADD COLUMN max_score INTEGER NULL",
    "ALTER TABLE form_submissions ADD COLUMN topics TEXT NULL",
    "ALTER TABLE form_submissions ADD COLUMN contact_id {id} NULL",
    ['mysql' => 'ALTER TABLE form_submissions ADD CONSTRAINT fk_fs_contact FOREIGN KEY (tenant_id, contact_id) REFERENCES contacts(tenant_id, id)'],
    "CREATE INDEX ix_fs_form ON form_submissions (tenant_id, form_id, id)",

    // Mail-Catcher: angebotene Newsletter-Kategorien (Verteiler), vorausgewählt = Standard
    "CREATE TABLE web_form_lists (
        id {pk},
        tenant_id {id} NOT NULL,
        form_id {id} NOT NULL,
        list_id {id} NOT NULL,
        preselected SMALLINT NOT NULL DEFAULT 0,
        position INTEGER NOT NULL DEFAULT 0,
        CONSTRAINT uq_wfl_tid UNIQUE (tenant_id, id),
        CONSTRAINT uq_wfl UNIQUE (tenant_id, form_id, list_id),
        CONSTRAINT fk_wfl_form FOREIGN KEY (tenant_id, form_id) REFERENCES web_forms(tenant_id, id),
        CONSTRAINT fk_wfl_list FOREIGN KEY (tenant_id, list_id) REFERENCES mailing_lists(tenant_id, id)
    ){engine}",

    // Newsletter-Kategorie: Bezeichnung und Beschreibung für Abonnenten (Themenauswahl)
    "ALTER TABLE mailing_lists ADD COLUMN public_name VARCHAR(120) NULL",
    "ALTER TABLE mailing_lists ADD COLUMN public_description VARCHAR(255) NULL",
];
