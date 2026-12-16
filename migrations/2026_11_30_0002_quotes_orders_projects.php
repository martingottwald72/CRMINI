<?php
// Etappe 4.1: Angebote (versioniert), Aufträge, Beratungsprojekte, Meilensteine.
// Neue Mandantentabellen mit tenant_id + UNIQUE(tenant_id, id) + zusammengesetzten Fremdschlüsseln.
// Nachträgliche Spalten an bestehenden Tabellen: in MariaDB mit zusammengesetztem FK, in SQLite (nur Entwicklung)
// ohne FK, weil SQLite Fremdschlüssel nicht per ALTER TABLE ergänzen kann – dort sichert Support::ref (E-009).

use App\Authz\Permissions;
use App\Core\Db;

$crmTable = static fn(string $name, string $cols, string $constraints) => "CREATE TABLE $name (
        id {pk},
        tenant_id {id} NOT NULL,
        $cols,
        owner_user_id {id} NULL,
        team_id {id} NULL,
        version INTEGER NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        deleted_at DATETIME NULL,
        CONSTRAINT uq_{$name}_tid UNIQUE (tenant_id, id),
        CONSTRAINT fk_{$name}_team FOREIGN KEY (tenant_id, team_id) REFERENCES teams(tenant_id, id),
        CONSTRAINT fk_{$name}_owner FOREIGN KEY (owner_user_id) REFERENCES users(id),
        $constraints
    ){engine}";

return [
    $crmTable('quotes', "
        opportunity_id {id} NOT NULL,
        company_id {id} NULL,
        number VARCHAR(30) NOT NULL,
        title VARCHAR(190) NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'draft',
        current_version INTEGER NOT NULL DEFAULT 1,
        sent_at DATETIME NULL,
        decided_at DATETIME NULL", "
        CONSTRAINT uq_quotes_number UNIQUE (tenant_id, number),
        CONSTRAINT fk_quotes_opp FOREIGN KEY (tenant_id, opportunity_id) REFERENCES opportunities(tenant_id, id),
        CONSTRAINT fk_quotes_company FOREIGN KEY (tenant_id, company_id) REFERENCES companies(tenant_id, id)"),
    "CREATE INDEX ix_quotes_opp ON quotes (tenant_id, opportunity_id)",

    // Versionen sind unveränderlich (kein version-/updated_at-Feld)
    "CREATE TABLE quote_versions (
        id {pk},
        tenant_id {id} NOT NULL,
        quote_id {id} NOT NULL,
        version_no INTEGER NOT NULL,
        amount_cents BIGINT NOT NULL DEFAULT 0,
        currency CHAR(3) NOT NULL DEFAULT 'EUR',
        valid_until DATE NULL,
        scope_text TEXT NULL,
        created_by_user_id {id} NULL,
        created_at DATETIME NOT NULL,
        CONSTRAINT uq_qv_tid UNIQUE (tenant_id, id),
        CONSTRAINT uq_qv_no UNIQUE (tenant_id, quote_id, version_no),
        CONSTRAINT fk_qv_quote FOREIGN KEY (tenant_id, quote_id) REFERENCES quotes(tenant_id, id),
        CONSTRAINT fk_qv_user FOREIGN KEY (created_by_user_id) REFERENCES users(id)
    ){engine}",

    $crmTable('orders', "
        opportunity_id {id} NOT NULL,
        quote_id {id} NULL,
        quote_version_id {id} NULL,
        company_id {id} NULL,
        number VARCHAR(30) NOT NULL,
        title VARCHAR(190) NOT NULL,
        amount_cents BIGINT NOT NULL DEFAULT 0,
        currency CHAR(3) NOT NULL DEFAULT 'EUR',
        status VARCHAR(20) NOT NULL DEFAULT 'open',
        ordered_at DATETIME NOT NULL", "
        CONSTRAINT uq_orders_opp UNIQUE (tenant_id, opportunity_id),
        CONSTRAINT uq_orders_number UNIQUE (tenant_id, number),
        CONSTRAINT fk_orders_opp FOREIGN KEY (tenant_id, opportunity_id) REFERENCES opportunities(tenant_id, id),
        CONSTRAINT fk_orders_quote FOREIGN KEY (tenant_id, quote_id) REFERENCES quotes(tenant_id, id),
        CONSTRAINT fk_orders_qv FOREIGN KEY (tenant_id, quote_version_id) REFERENCES quote_versions(tenant_id, id),
        CONSTRAINT fk_orders_company FOREIGN KEY (tenant_id, company_id) REFERENCES companies(tenant_id, id)"),

    $crmTable('projects', "
        order_id {id} NOT NULL,
        company_id {id} NULL,
        title VARCHAR(190) NOT NULL,
        scope_text TEXT NULL,
        start_date DATE NULL,
        end_date DATE NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'planned',
        feedback_score INTEGER NULL,
        feedback_text TEXT NULL,
        completed_at DATETIME NULL", "
        CONSTRAINT uq_projects_order UNIQUE (tenant_id, order_id),
        CONSTRAINT fk_projects_order FOREIGN KEY (tenant_id, order_id) REFERENCES orders(tenant_id, id),
        CONSTRAINT fk_projects_company FOREIGN KEY (tenant_id, company_id) REFERENCES companies(tenant_id, id)"),
    "CREATE INDEX ix_projects_end ON projects (tenant_id, status, end_date)",

    "CREATE TABLE milestones (
        id {pk},
        tenant_id {id} NOT NULL,
        project_id {id} NOT NULL,
        title VARCHAR(190) NOT NULL,
        due_date DATE NULL,
        done_at DATETIME NULL,
        position INTEGER NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL,
        CONSTRAINT uq_ms_tid UNIQUE (tenant_id, id),
        CONSTRAINT fk_ms_project FOREIGN KEY (tenant_id, project_id) REFERENCES projects(tenant_id, id)
    ){engine}",

    // Aktivitäten am Projekt; Folgechancen mit Herkunftsprojekt
    "ALTER TABLE activities ADD COLUMN project_id {id} NULL",
    "ALTER TABLE opportunities ADD COLUMN source_project_id {id} NULL",
    "CREATE INDEX ix_acts_project ON activities (tenant_id, project_id)",
    ['mysql' => 'ALTER TABLE activities ADD CONSTRAINT fk_acts_project FOREIGN KEY (tenant_id, project_id) REFERENCES projects(tenant_id, id)'],
    ['mysql' => 'ALTER TABLE opportunities ADD CONSTRAINT fk_opps_src_project FOREIGN KEY (tenant_id, source_project_id) REFERENCES projects(tenant_id, id)'],

    // Rechte für bestehende Mandanten nachziehen (nur Systemrollen, nur fehlende Einträge)
    static function (Db $db): void {
        $defaults = Permissions::defaultRoles();
        foreach ($db->all('SELECT id, tenant_id, role_key FROM roles WHERE is_system = 1') as $role) {
            foreach ($defaults[$role['role_key']][1] ?? [] as $perm => $scope) {
                if (!preg_match('/^(quote|order|project)\./', $perm)) {
                    continue;
                }
                $exists = $db->value('SELECT 1 FROM role_permissions WHERE tenant_id = ? AND role_id = ? AND permission = ?', [$role['tenant_id'], $role['id'], $perm]);
                if (!$exists) {
                    $db->insert('role_permissions', ['tenant_id' => (int)$role['tenant_id'], 'role_id' => (int)$role['id'], 'permission' => $perm, 'scope' => $scope]);
                }
            }
        }
    },
];
