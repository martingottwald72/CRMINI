<?php
// Vollausbau (crm-vollausbau): Marketing (Kampagnen, Segmente, Einwilligungen, Formulare, Import),
// Vertrieb (Produkte, Positionen, Verträge, Ziele), Kundenservice (Bereiche, SLA, Tickets, Wissensdatenbank, Umfragen),
// Automatisierung (Workflows, Warteschlange, Benachrichtigungen) und Client-Server-Synchronisation
// (UUIDs, Änderungsprotokoll per Trigger, Geräte-Token, Idempotenz). Siehe docs/entscheidungen.md E-011 … E-018.

use App\Authz\Permissions;
use App\Core\Db;
use App\Sync\Registry;

$std = "
        owner_user_id {id} NULL,
        team_id {id} NULL,
        version INTEGER NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        deleted_at DATETIME NULL";
$crmTable = static fn(string $name, string $cols, string $constraints = '') => "CREATE TABLE $name (
        id {pk},
        tenant_id {id} NOT NULL,
        uuid VARCHAR(36) NULL,
        $cols,$std,
        CONSTRAINT uq_{$name}_tid UNIQUE (tenant_id, id),
        CONSTRAINT uq_{$name}_uuid UNIQUE (tenant_id, uuid),
        CONSTRAINT fk_{$name}_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id),
        CONSTRAINT fk_{$name}_team FOREIGN KEY (tenant_id, team_id) REFERENCES teams(tenant_id, id),
        CONSTRAINT fk_{$name}_owner FOREIGN KEY (owner_user_id) REFERENCES users(id)" . ($constraints ? ",\n$constraints" : '') . "
    ){engine}";
// Konfigurationstabellen ohne Eigentümer (Recht über *.admin)
$cfgTable = static fn(string $name, string $cols, string $constraints = '') => "CREATE TABLE $name (
        id {pk},
        tenant_id {id} NOT NULL,
        $cols,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        CONSTRAINT uq_{$name}_tid UNIQUE (tenant_id, id),
        CONSTRAINT fk_{$name}_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id)" . ($constraints ? ",\n$constraints" : '') . "
    ){engine}";

$stmts = [
    // ---------- Einstellungen je Mandant ----------
    "CREATE TABLE tenant_settings (
        tenant_id {id} NOT NULL,
        name VARCHAR(60) NOT NULL,
        value TEXT NULL,
        PRIMARY KEY (tenant_id, name),
        CONSTRAINT fk_ts_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id)
    ){engine}",

    // ---------- Bereiche (Anfragekategorien) & Tags ----------
    $cfgTable('areas', "
        name VARCHAR(100) NOT NULL,
        kind VARCHAR(10) NOT NULL DEFAULT 'both',
        email_alias VARCHAR(190) NULL,
        keywords TEXT NULL,
        default_team_id {id} NULL,
        default_assignee_user_id {id} NULL,
        position INTEGER NOT NULL DEFAULT 0", "
        CONSTRAINT uq_areas_name UNIQUE (tenant_id, name),
        CONSTRAINT fk_areas_team FOREIGN KEY (tenant_id, default_team_id) REFERENCES teams(tenant_id, id),
        CONSTRAINT fk_areas_user FOREIGN KEY (default_assignee_user_id) REFERENCES users(id)"),
    $cfgTable('tags', "name VARCHAR(60) NOT NULL, color VARCHAR(20) NULL", "CONSTRAINT uq_tags_name UNIQUE (tenant_id, name)"),
    "CREATE TABLE taggings (
        tenant_id {id} NOT NULL,
        tag_id {id} NOT NULL,
        resource VARCHAR(20) NOT NULL,
        record_id {id} NOT NULL,
        created_at DATETIME NOT NULL,
        PRIMARY KEY (tenant_id, tag_id, resource, record_id),
        CONSTRAINT fk_taggings_tag FOREIGN KEY (tenant_id, tag_id) REFERENCES tags(tenant_id, id)
    ){engine}",
    "CREATE INDEX ix_taggings_record ON taggings (tenant_id, resource, record_id)",

    // ---------- Marketing ----------
    $cfgTable('segments', "
        name VARCHAR(120) NOT NULL,
        entity VARCHAR(10) NOT NULL DEFAULT 'contact',
        match_mode VARCHAR(3) NOT NULL DEFAULT 'all',
        rules TEXT NOT NULL,
        description VARCHAR(255) NULL"),
    $cfgTable('message_templates', "
        name VARCHAR(120) NOT NULL,
        channel VARCHAR(10) NOT NULL DEFAULT 'email',
        subject VARCHAR(190) NOT NULL DEFAULT '',
        body TEXT NOT NULL"),
    $crmTable('campaigns', "
        name VARCHAR(190) NOT NULL,
        type VARCHAR(20) NOT NULL DEFAULT 'email',
        status VARCHAR(20) NOT NULL DEFAULT 'planned',
        objective VARCHAR(255) NULL,
        description TEXT NULL,
        start_date DATE NULL,
        end_date DATE NULL,
        budget_cents BIGINT NOT NULL DEFAULT 0,
        actual_cost_cents BIGINT NOT NULL DEFAULT 0,
        expected_revenue_cents BIGINT NOT NULL DEFAULT 0,
        currency CHAR(3) NOT NULL DEFAULT 'EUR',
        segment_id {id} NULL,
        area_id {id} NULL,
        parent_campaign_id {id} NULL", "
        CONSTRAINT fk_campaigns_segment FOREIGN KEY (tenant_id, segment_id) REFERENCES segments(tenant_id, id),
        CONSTRAINT fk_campaigns_area FOREIGN KEY (tenant_id, area_id) REFERENCES areas(tenant_id, id),
        CONSTRAINT fk_campaigns_parent FOREIGN KEY (tenant_id, parent_campaign_id) REFERENCES campaigns(tenant_id, id)"),
    "CREATE INDEX ix_campaigns_status ON campaigns (tenant_id, status)",
    // Ablauf (Workflow-Designer) einer Kampagne: geordnete Schritte
    $cfgTable('campaign_steps', "
        campaign_id {id} NOT NULL,
        position INTEGER NOT NULL,
        name VARCHAR(120) NOT NULL,
        type VARCHAR(20) NOT NULL,
        config TEXT NOT NULL", "
        CONSTRAINT fk_csteps_campaign FOREIGN KEY (tenant_id, campaign_id) REFERENCES campaigns(tenant_id, id)"),
    "CREATE INDEX ix_csteps_pos ON campaign_steps (tenant_id, campaign_id, position)",
    "CREATE TABLE campaign_members (
        id {pk},
        tenant_id {id} NOT NULL,
        uuid VARCHAR(36) NULL,
        campaign_id {id} NOT NULL,
        contact_id {id} NULL,
        lead_id {id} NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'planned',
        step_position INTEGER NOT NULL DEFAULT 0,
        next_step_at DATETIME NULL,
        token CHAR(32) NOT NULL,
        responded_at DATETIME NULL,
        converted_opportunity_id {id} NULL,
        added_by VARCHAR(20) NOT NULL DEFAULT 'manual',
        version INTEGER NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        CONSTRAINT uq_cm_tid UNIQUE (tenant_id, id),
        CONSTRAINT uq_cm_uuid UNIQUE (tenant_id, uuid),
        CONSTRAINT uq_cm_token UNIQUE (token),
        CONSTRAINT uq_cm_contact UNIQUE (tenant_id, campaign_id, contact_id),
        CONSTRAINT uq_cm_lead UNIQUE (tenant_id, campaign_id, lead_id),
        CONSTRAINT fk_cm_campaign FOREIGN KEY (tenant_id, campaign_id) REFERENCES campaigns(tenant_id, id),
        CONSTRAINT fk_cm_contact FOREIGN KEY (tenant_id, contact_id) REFERENCES contacts(tenant_id, id),
        CONSTRAINT fk_cm_lead FOREIGN KEY (tenant_id, lead_id) REFERENCES leads(tenant_id, id),
        CONSTRAINT fk_cm_opp FOREIGN KEY (tenant_id, converted_opportunity_id) REFERENCES opportunities(tenant_id, id)
    ){engine}",
    "CREATE INDEX ix_cm_due ON campaign_members (tenant_id, next_step_at)",
    "CREATE TABLE campaign_events (
        id {pk},
        tenant_id {id} NOT NULL,
        member_id {id} NOT NULL,
        type VARCHAR(20) NOT NULL,
        meta TEXT NULL,
        created_at DATETIME NOT NULL,
        CONSTRAINT uq_ce_tid UNIQUE (tenant_id, id),
        CONSTRAINT fk_ce_member FOREIGN KEY (tenant_id, member_id) REFERENCES campaign_members(tenant_id, id)
    ){engine}",
    "CREATE INDEX ix_ce_member ON campaign_events (tenant_id, member_id)",
    "CREATE TABLE outbound_messages (
        id {pk},
        tenant_id {id} NOT NULL,
        campaign_id {id} NULL,
        member_id {id} NULL,
        case_id {id} NULL,
        contact_id {id} NULL,
        lead_id {id} NULL,
        to_email VARCHAR(190) NOT NULL,
        subject VARCHAR(190) NOT NULL,
        body TEXT NOT NULL,
        links TEXT NULL,
        is_marketing SMALLINT NOT NULL DEFAULT 0,
        status VARCHAR(20) NOT NULL DEFAULT 'queued',
        reason VARCHAR(190) NULL,
        token CHAR(32) NOT NULL,
        sent_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        CONSTRAINT uq_om_tid UNIQUE (tenant_id, id),
        CONSTRAINT uq_om_token UNIQUE (token),
        CONSTRAINT fk_om_campaign FOREIGN KEY (tenant_id, campaign_id) REFERENCES campaigns(tenant_id, id),
        CONSTRAINT fk_om_member FOREIGN KEY (tenant_id, member_id) REFERENCES campaign_members(tenant_id, id)
    ){engine}",
    "CREATE INDEX ix_om_status ON outbound_messages (status, created_at)",
    // Einwilligungen (DSGVO): Protokoll jeder Änderung
    "CREATE TABLE consent_log (
        id {pk},
        tenant_id {id} NOT NULL,
        contact_id {id} NULL,
        lead_id {id} NULL,
        channel VARCHAR(10) NOT NULL DEFAULT 'email',
        action VARCHAR(20) NOT NULL,
        source VARCHAR(120) NULL,
        actor_user_id {id} NULL,
        created_at DATETIME NOT NULL,
        CONSTRAINT uq_cl_tid UNIQUE (tenant_id, id),
        CONSTRAINT fk_cl_contact FOREIGN KEY (tenant_id, contact_id) REFERENCES contacts(tenant_id, id),
        CONSTRAINT fk_cl_lead FOREIGN KEY (tenant_id, lead_id) REFERENCES leads(tenant_id, id)
    ){engine}",
    "CREATE TABLE suppressions (
        tenant_id {id} NOT NULL,
        email_hash CHAR(64) NOT NULL,
        reason VARCHAR(20) NOT NULL,
        created_at DATETIME NOT NULL,
        PRIMARY KEY (tenant_id, email_hash),
        CONSTRAINT fk_sup_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id)
    ){engine}",
    $cfgTable('web_forms', "
        name VARCHAR(120) NOT NULL,
        public_token CHAR(32) NOT NULL,
        campaign_id {id} NULL,
        area_id {id} NULL,
        target VARCHAR(10) NOT NULL DEFAULT 'lead',
        double_opt_in SMALLINT NOT NULL DEFAULT 1,
        consent_text VARCHAR(500) NOT NULL,
        success_text VARCHAR(500) NULL,
        is_active SMALLINT NOT NULL DEFAULT 1", "
        CONSTRAINT uq_wf_token UNIQUE (public_token),
        CONSTRAINT fk_wf_campaign FOREIGN KEY (tenant_id, campaign_id) REFERENCES campaigns(tenant_id, id),
        CONSTRAINT fk_wf_area FOREIGN KEY (tenant_id, area_id) REFERENCES areas(tenant_id, id)"),
    "CREATE TABLE form_submissions (
        id {pk},
        tenant_id {id} NOT NULL,
        form_id {id} NOT NULL,
        data TEXT NOT NULL,
        email VARCHAR(190) NULL,
        confirm_token_hash CHAR(64) NULL,
        confirmed_at DATETIME NULL,
        lead_id {id} NULL,
        case_id {id} NULL,
        created_at DATETIME NOT NULL,
        CONSTRAINT uq_fs_tid UNIQUE (tenant_id, id),
        CONSTRAINT fk_fs_form FOREIGN KEY (tenant_id, form_id) REFERENCES web_forms(tenant_id, id)
    ){engine}",
    "CREATE INDEX ix_fs_confirm ON form_submissions (confirm_token_hash)",
    $cfgTable('import_jobs', "
        entity VARCHAR(10) NOT NULL,
        filename VARCHAR(190) NOT NULL,
        campaign_id {id} NULL,
        consent_source VARCHAR(120) NULL,
        stats TEXT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'done',
        created_by_user_id {id} NULL"),
    $cfgTable('scoring_rules', "
        entity VARCHAR(10) NOT NULL DEFAULT 'lead',
        field VARCHAR(40) NOT NULL,
        op VARCHAR(12) NOT NULL,
        value VARCHAR(190) NULL,
        points INTEGER NOT NULL"),

    // ---------- Vertrieb ----------
    $crmTable('products', "
        name VARCHAR(190) NOT NULL,
        sku VARCHAR(60) NULL,
        description TEXT NULL,
        unit VARCHAR(20) NOT NULL DEFAULT 'Stück',
        price_cents BIGINT NOT NULL DEFAULT 0,
        currency CHAR(3) NOT NULL DEFAULT 'EUR',
        tax_rate INTEGER NOT NULL DEFAULT 19,
        recurring VARCHAR(10) NOT NULL DEFAULT 'none',
        is_active SMALLINT NOT NULL DEFAULT 1"),
    "CREATE TABLE quote_items (
        id {pk},
        tenant_id {id} NOT NULL,
        quote_version_id {id} NOT NULL,
        product_id {id} NULL,
        position INTEGER NOT NULL,
        description VARCHAR(255) NOT NULL,
        quantity_milli INTEGER NOT NULL DEFAULT 1000,
        unit_price_cents BIGINT NOT NULL,
        discount_pct INTEGER NOT NULL DEFAULT 0,
        total_cents BIGINT NOT NULL,
        created_at DATETIME NOT NULL,
        CONSTRAINT uq_qi_tid UNIQUE (tenant_id, id),
        CONSTRAINT fk_qi_version FOREIGN KEY (tenant_id, quote_version_id) REFERENCES quote_versions(tenant_id, id),
        CONSTRAINT fk_qi_product FOREIGN KEY (tenant_id, product_id) REFERENCES products(tenant_id, id)
    ){engine}",
    $crmTable('contracts', "
        number VARCHAR(30) NOT NULL,
        title VARCHAR(190) NOT NULL,
        company_id {id} NULL,
        contact_id {id} NULL,
        order_id {id} NULL,
        product_id {id} NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'active',
        start_date DATE NOT NULL,
        end_date DATE NULL,
        auto_renew SMALLINT NOT NULL DEFAULT 1,
        renewal_term_months INTEGER NOT NULL DEFAULT 12,
        notice_period_days INTEGER NOT NULL DEFAULT 90,
        billing_interval VARCHAR(10) NOT NULL DEFAULT 'monthly',
        value_cents BIGINT NOT NULL DEFAULT 0,
        currency CHAR(3) NOT NULL DEFAULT 'EUR',
        cancelled_at DATETIME NULL,
        cancel_reason VARCHAR(190) NULL,
        renewal_opportunity_id {id} NULL,
        renewal_notified_for DATE NULL", "
        CONSTRAINT uq_contracts_number UNIQUE (tenant_id, number),
        CONSTRAINT fk_contracts_company FOREIGN KEY (tenant_id, company_id) REFERENCES companies(tenant_id, id),
        CONSTRAINT fk_contracts_contact FOREIGN KEY (tenant_id, contact_id) REFERENCES contacts(tenant_id, id),
        CONSTRAINT fk_contracts_order FOREIGN KEY (tenant_id, order_id) REFERENCES orders(tenant_id, id),
        CONSTRAINT fk_contracts_product FOREIGN KEY (tenant_id, product_id) REFERENCES products(tenant_id, id),
        CONSTRAINT fk_contracts_opp FOREIGN KEY (tenant_id, renewal_opportunity_id) REFERENCES opportunities(tenant_id, id)"),
    "CREATE INDEX ix_contracts_end ON contracts (tenant_id, status, end_date)",
    $cfgTable('sales_targets', "
        user_id {id} NULL,
        period CHAR(7) NOT NULL,
        amount_cents BIGINT NOT NULL", "
        CONSTRAINT uq_targets UNIQUE (tenant_id, user_id, period),
        CONSTRAINT fk_targets_user FOREIGN KEY (user_id) REFERENCES users(id)"),

    // ---------- Kundenservice ----------
    $cfgTable('sla_policies', "
        name VARCHAR(100) NOT NULL,
        priority VARCHAR(10) NOT NULL,
        first_response_minutes INTEGER NOT NULL,
        resolution_minutes INTEGER NOT NULL", "
        CONSTRAINT uq_sla_prio UNIQUE (tenant_id, priority)"),
    $crmTable('cases', "
        number VARCHAR(30) NOT NULL,
        subject VARCHAR(190) NOT NULL,
        description TEXT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'new',
        priority VARCHAR(10) NOT NULL DEFAULT 'normal',
        channel VARCHAR(10) NOT NULL DEFAULT 'email',
        category VARCHAR(60) NULL,
        area_id {id} NULL,
        company_id {id} NULL,
        contact_id {id} NULL,
        contract_id {id} NULL,
        assignee_user_id {id} NULL,
        requester_email VARCHAR(190) NULL,
        requester_name VARCHAR(190) NULL,
        first_response_due_at DATETIME NULL,
        resolution_due_at DATETIME NULL,
        first_responded_at DATETIME NULL,
        resolved_at DATETIME NULL,
        closed_at DATETIME NULL,
        sla_breached SMALLINT NOT NULL DEFAULT 0,
        csat_score INTEGER NULL,
        csat_comment TEXT NULL", "
        CONSTRAINT uq_cases_number UNIQUE (tenant_id, number),
        CONSTRAINT fk_cases_area FOREIGN KEY (tenant_id, area_id) REFERENCES areas(tenant_id, id),
        CONSTRAINT fk_cases_company FOREIGN KEY (tenant_id, company_id) REFERENCES companies(tenant_id, id),
        CONSTRAINT fk_cases_contact FOREIGN KEY (tenant_id, contact_id) REFERENCES contacts(tenant_id, id),
        CONSTRAINT fk_cases_contract FOREIGN KEY (tenant_id, contract_id) REFERENCES contracts(tenant_id, id),
        CONSTRAINT fk_cases_assignee FOREIGN KEY (assignee_user_id) REFERENCES users(id)"),
    "CREATE INDEX ix_cases_status ON cases (tenant_id, status, priority)",
    "CREATE INDEX ix_cases_due ON cases (tenant_id, resolution_due_at)",
    "CREATE TABLE case_messages (
        id {pk},
        tenant_id {id} NOT NULL,
        uuid VARCHAR(36) NULL,
        case_id {id} NOT NULL,
        direction VARCHAR(5) NOT NULL,
        author_user_id {id} NULL,
        from_email VARCHAR(190) NULL,
        body TEXT NOT NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        CONSTRAINT uq_cmsg_tid UNIQUE (tenant_id, id),
        CONSTRAINT uq_cmsg_uuid UNIQUE (tenant_id, uuid),
        CONSTRAINT fk_cmsg_case FOREIGN KEY (tenant_id, case_id) REFERENCES cases(tenant_id, id),
        CONSTRAINT fk_cmsg_author FOREIGN KEY (author_user_id) REFERENCES users(id)
    ){engine}",
    "CREATE INDEX ix_cmsg_case ON case_messages (tenant_id, case_id)",
    $crmTable('kb_articles', "
        title VARCHAR(190) NOT NULL,
        body TEXT NOT NULL,
        category VARCHAR(80) NULL,
        status VARCHAR(10) NOT NULL DEFAULT 'draft',
        is_public SMALLINT NOT NULL DEFAULT 0,
        views INTEGER NOT NULL DEFAULT 0,
        helpful_yes INTEGER NOT NULL DEFAULT 0,
        helpful_no INTEGER NOT NULL DEFAULT 0"),
    "CREATE TABLE survey_responses (
        id {pk},
        tenant_id {id} NOT NULL,
        type VARCHAR(5) NOT NULL,
        contact_id {id} NULL,
        company_id {id} NULL,
        case_id {id} NULL,
        project_id {id} NULL,
        token_hash CHAR(64) NOT NULL,
        score INTEGER NULL,
        comment TEXT NULL,
        sent_at DATETIME NOT NULL,
        answered_at DATETIME NULL,
        CONSTRAINT uq_sr_tid UNIQUE (tenant_id, id),
        CONSTRAINT uq_sr_token UNIQUE (token_hash),
        CONSTRAINT fk_sr_contact FOREIGN KEY (tenant_id, contact_id) REFERENCES contacts(tenant_id, id),
        CONSTRAINT fk_sr_company FOREIGN KEY (tenant_id, company_id) REFERENCES companies(tenant_id, id),
        CONSTRAINT fk_sr_case FOREIGN KEY (tenant_id, case_id) REFERENCES cases(tenant_id, id)
    ){engine}",

    // ---------- Automatisierung ----------
    $cfgTable('workflow_rules', "
        name VARCHAR(120) NOT NULL,
        trigger_event VARCHAR(40) NOT NULL,
        match_mode VARCHAR(3) NOT NULL DEFAULT 'all',
        conditions TEXT NOT NULL,
        actions TEXT NOT NULL,
        is_active SMALLINT NOT NULL DEFAULT 1,
        priority INTEGER NOT NULL DEFAULT 100,
        published_by_user_id {id} NULL,
        run_count INTEGER NOT NULL DEFAULT 0,
        last_run_at DATETIME NULL,
        version INTEGER NOT NULL DEFAULT 1"),
    "CREATE INDEX ix_wr_trigger ON workflow_rules (tenant_id, trigger_event, is_active)",
    "CREATE TABLE workflow_runs (
        id {pk},
        tenant_id {id} NOT NULL,
        rule_id {id} NOT NULL,
        event_key VARCHAR(80) NOT NULL,
        resource VARCHAR(20) NOT NULL,
        record_id {id} NOT NULL,
        status VARCHAR(10) NOT NULL,
        log TEXT NULL,
        created_at DATETIME NOT NULL,
        CONSTRAINT uq_wrun_tid UNIQUE (tenant_id, id),
        CONSTRAINT uq_wrun_idem UNIQUE (tenant_id, rule_id, event_key),
        CONSTRAINT fk_wrun_rule FOREIGN KEY (tenant_id, rule_id) REFERENCES workflow_rules(tenant_id, id)
    ){engine}",
    "CREATE TABLE workflow_queue (
        id {pk},
        tenant_id {id} NOT NULL,
        rule_id {id} NOT NULL,
        action_index INTEGER NOT NULL,
        event_key VARCHAR(80) NOT NULL,
        resource VARCHAR(20) NOT NULL,
        record_id {id} NOT NULL,
        run_at DATETIME NOT NULL,
        status VARCHAR(10) NOT NULL DEFAULT 'pending',
        created_at DATETIME NOT NULL,
        CONSTRAINT uq_wq_tid UNIQUE (tenant_id, id),
        CONSTRAINT uq_wq_idem UNIQUE (tenant_id, rule_id, event_key, action_index),
        CONSTRAINT fk_wq_rule FOREIGN KEY (tenant_id, rule_id) REFERENCES workflow_rules(tenant_id, id)
    ){engine}",
    "CREATE INDEX ix_wq_due ON workflow_queue (status, run_at)",
    "CREATE TABLE notifications (
        id {pk},
        tenant_id {id} NOT NULL,
        uuid VARCHAR(36) NULL,
        user_id {id} NOT NULL,
        text VARCHAR(255) NOT NULL,
        link VARCHAR(255) NULL,
        read_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        CONSTRAINT uq_notif_tid UNIQUE (tenant_id, id),
        CONSTRAINT uq_notif_uuid UNIQUE (tenant_id, uuid),
        CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id)
    ){engine}",
    "CREATE INDEX ix_notif_user ON notifications (tenant_id, user_id, read_at)",

    // ---------- Client-Server & Synchronisation ----------
    "CREATE TABLE api_tokens (
        id {pk},
        tenant_id {id} NOT NULL,
        user_id {id} NOT NULL,
        membership_id {id} NOT NULL,
        name VARCHAR(120) NOT NULL,
        platform VARCHAR(20) NULL,
        token_hash CHAR(64) NOT NULL,
        last_used_at DATETIME NULL,
        expires_at DATETIME NOT NULL,
        revoked_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        CONSTRAINT uq_apit_tid UNIQUE (tenant_id, id),
        CONSTRAINT uq_apit_hash UNIQUE (token_hash),
        CONSTRAINT fk_apit_user FOREIGN KEY (user_id) REFERENCES users(id),
        CONSTRAINT fk_apit_membership FOREIGN KEY (tenant_id, membership_id) REFERENCES memberships(tenant_id, id)
    ){engine}",
    "CREATE TABLE change_log (
        seq {pk},
        tenant_id {id} NOT NULL,
        resource VARCHAR(20) NOT NULL,
        record_id {id} NOT NULL,
        changed_at DATETIME NOT NULL
    ){engine}",
    "CREATE INDEX ix_change_log ON change_log (tenant_id, seq)",
    "CREATE TABLE sync_state (name VARCHAR(60) NOT NULL PRIMARY KEY, value VARCHAR(190) NOT NULL){engine}",
    "CREATE TABLE sync_mutations (
        tenant_id {id} NOT NULL,
        token_id {id} NOT NULL,
        mutation_id VARCHAR(36) NOT NULL,
        result TEXT NOT NULL,
        created_at DATETIME NOT NULL,
        PRIMARY KEY (tenant_id, mutation_id)
    ){engine}",

    // ---------- Erweiterungen bestehender Tabellen ----------
    "ALTER TABLE contacts ADD COLUMN email_consent VARCHAR(10) NOT NULL DEFAULT 'unknown'",
    "ALTER TABLE contacts ADD COLUMN consent_at DATETIME NULL",
    "ALTER TABLE contacts ADD COLUMN do_not_contact SMALLINT NOT NULL DEFAULT 0",
    "ALTER TABLE contacts ADD COLUMN lifecycle_stage VARCHAR(12) NOT NULL DEFAULT 'lead'",
    "ALTER TABLE contacts ADD COLUMN score INTEGER NOT NULL DEFAULT 0",
    "ALTER TABLE contacts ADD COLUMN source VARCHAR(80) NULL",
    "ALTER TABLE contacts ADD COLUMN city VARCHAR(120) NULL",
    "ALTER TABLE companies ADD COLUMN customer_status VARCHAR(12) NOT NULL DEFAULT 'prospect'",
    "ALTER TABLE companies ADD COLUMN employees INTEGER NULL",
    "ALTER TABLE leads ADD COLUMN campaign_id {id} NULL",
    "ALTER TABLE leads ADD COLUMN area_id {id} NULL",
    "ALTER TABLE leads ADD COLUMN score INTEGER NOT NULL DEFAULT 0",
    "ALTER TABLE leads ADD COLUMN email_consent VARCHAR(10) NOT NULL DEFAULT 'unknown'",
    "ALTER TABLE opportunities ADD COLUMN campaign_id {id} NULL",
    "ALTER TABLE activities ADD COLUMN case_id {id} NULL",
    "ALTER TABLE activities ADD COLUMN campaign_id {id} NULL",
    "CREATE INDEX ix_leads_campaign ON leads (tenant_id, campaign_id)",
    "CREATE INDEX ix_opps_campaign ON opportunities (tenant_id, campaign_id)",
    "CREATE INDEX ix_acts_case ON activities (tenant_id, case_id)",
    ['mysql' => 'ALTER TABLE leads ADD CONSTRAINT fk_leads_campaign FOREIGN KEY (tenant_id, campaign_id) REFERENCES campaigns(tenant_id, id)'],
    ['mysql' => 'ALTER TABLE leads ADD CONSTRAINT fk_leads_area FOREIGN KEY (tenant_id, area_id) REFERENCES areas(tenant_id, id)'],
    ['mysql' => 'ALTER TABLE opportunities ADD CONSTRAINT fk_opps_campaign FOREIGN KEY (tenant_id, campaign_id) REFERENCES campaigns(tenant_id, id)'],
    ['mysql' => 'ALTER TABLE activities ADD CONSTRAINT fk_acts_case FOREIGN KEY (tenant_id, case_id) REFERENCES cases(tenant_id, id)'],
    ['mysql' => 'ALTER TABLE activities ADD CONSTRAINT fk_acts_campaign FOREIGN KEY (tenant_id, campaign_id) REFERENCES campaigns(tenant_id, id)'],
];

// UUID-Spalten für bestehende synchronisierbare Tabellen
foreach (['companies', 'contacts', 'leads', 'opportunities', 'activities', 'quotes', 'orders', 'projects'] as $t) {
    $stmts[] = "ALTER TABLE $t ADD COLUMN uuid VARCHAR(36) NULL";
    $stmts[] = "CREATE UNIQUE INDEX uq_{$t}_uuid ON $t (tenant_id, uuid)";
}

// Änderungsprotokoll per Trigger: erfasst jede Schreiboperation – unabhängig davon, ob sie aus Web, API, Workflow oder Konsole kommt.
foreach (Registry::TABLES as $resource => $table) {
    foreach (['ai' => 'INSERT', 'au' => 'UPDATE'] as $suffix => $event) {
        $stmts[] = [
            'sqlite' => "CREATE TRIGGER trg_{$table}_{$suffix} AFTER $event ON $table BEGIN INSERT INTO change_log (tenant_id, resource, record_id, changed_at) VALUES (NEW.tenant_id, '$resource', NEW.id, CURRENT_TIMESTAMP); END",
            'mysql' => "CREATE TRIGGER trg_{$table}_{$suffix} AFTER $event ON $table FOR EACH ROW INSERT INTO change_log (tenant_id, resource, record_id, changed_at) VALUES (NEW.tenant_id, '$resource', NEW.id, UTC_TIMESTAMP())",
        ];
    }
    $stmts[] = [
        'sqlite' => "CREATE TRIGGER trg_{$table}_ad AFTER DELETE ON $table BEGIN INSERT INTO change_log (tenant_id, resource, record_id, changed_at) VALUES (OLD.tenant_id, '$resource', OLD.id, CURRENT_TIMESTAMP); END",
        'mysql' => "CREATE TRIGGER trg_{$table}_ad AFTER DELETE ON $table FOR EACH ROW INSERT INTO change_log (tenant_id, resource, record_id, changed_at) VALUES (OLD.tenant_id, '$resource', OLD.id, UTC_TIMESTAMP())",
    ];
}

// Datenmigration: UUIDs nachtragen, Rechte und neue Systemrollen für bestehende Mandanten, Standard-SLA und -Bereiche
$stmts[] = static function (Db $db): void {
    foreach (Registry::TABLES as $table) {
        foreach ($db->all("SELECT id FROM $table WHERE uuid IS NULL") as $r) {
            $db->run("UPDATE $table SET uuid = ? WHERE id = ?", [uuid_v4(), $r['id']]);
        }
    }
    $defaults = Permissions::defaultRoles();
    foreach ($db->all('SELECT id FROM tenants') as $t) {
        $tid = (int)$t['id'];
        foreach ($defaults as $key => [$label, $perms]) {
            $rid = $db->value('SELECT id FROM roles WHERE tenant_id = ? AND role_key = ?', [$tid, $key]);
            if (!$rid) {
                $rid = $db->insert('roles', ['tenant_id' => $tid, 'role_key' => $key, 'name' => $label, 'is_system' => 1]);
            } elseif (!$db->value('SELECT is_system FROM roles WHERE id = ?', [$rid])) {
                continue; // eigene Rollen nicht anfassen
            }
            foreach ($perms as $perm => $scope) {
                if (!$db->value('SELECT 1 FROM role_permissions WHERE tenant_id = ? AND role_id = ? AND permission = ?', [$tid, $rid, $perm])) {
                    $db->insert('role_permissions', ['tenant_id' => $tid, 'role_id' => (int)$rid, 'permission' => $perm, 'scope' => $scope]);
                }
            }
        }
        \App\Tenancy\Provisioner::seedServiceDefaults($db, $tid);
    }
};

return $stmts;
