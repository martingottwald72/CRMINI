<?php
declare(strict_types=1);

namespace App\Tenancy;

use App\Authz\Permissions;
use App\Core\Db;

/** Legt einen Mandanten mit Standardrollen, Team und Pipeline an (in einer Transaktion). */
final class Provisioner
{
    public const DEFAULT_STAGES = [
        ['Erstgespräch', 10, 'open'], ['Bedarfsanalyse', 25, 'open'], ['Angebot', 50, 'open'],
        ['Verhandlung', 75, 'open'], ['Gewonnen', 100, 'won'], ['Verloren', 0, 'lost'],
    ];

    public function __construct(private Db $db)
    {
    }

    public function create(string $name, string $slug, bool $isDemo = false, string $plan = 'pilot', string $status = 'active'): int
    {
        if (!preg_match('/^[a-z0-9][a-z0-9-]{1,58}$/', $slug)) {
            throw new \InvalidArgumentException('Ungültiges Kürzel');
        }
        return $this->db->tx(function (Db $db) use ($name, $slug, $isDemo, $plan, $status): int {
            $now = utc_now();
            $tid = $db->insert('tenants', [
                'slug' => $slug, 'name' => $name, 'status' => $status, 'is_demo' => (int)$isDemo,
                'plan' => $plan, 'timezone' => 'Europe/Berlin', 'created_at' => $now, 'updated_at' => $now,
            ]);
            foreach (Permissions::defaultRoles() as $key => [$label, $perms]) {
                $rid = $db->insert('roles', ['tenant_id' => $tid, 'role_key' => $key, 'name' => $label, 'is_system' => 1]);
                foreach ($perms as $perm => $scope) {
                    $db->insert('role_permissions', ['tenant_id' => $tid, 'role_id' => $rid, 'permission' => $perm, 'scope' => $scope]);
                }
            }
            $db->insert('teams', ['tenant_id' => $tid, 'name' => 'Vertrieb']);
            $pid = $db->insert('pipelines', ['tenant_id' => $tid, 'name' => 'Beratungsvertrieb', 'is_default' => 1]);
            foreach (self::DEFAULT_STAGES as $i => [$stage, $prob, $kind]) {
                $db->insert('pipeline_stages', [
                    'tenant_id' => $tid, 'pipeline_id' => $pid, 'name' => $stage,
                    'position' => $i + 1, 'probability' => $prob, 'kind' => $kind,
                ]);
            }
            return $tid;
        });
    }

    public function roleId(int $tenantId, string $key): int
    {
        $id = $this->db->value('SELECT id FROM roles WHERE tenant_id = ? AND role_key = ?', [$tenantId, $key]);
        if (!$id) {
            throw new \RuntimeException('Rolle fehlt');
        }
        return (int)$id;
    }
}
