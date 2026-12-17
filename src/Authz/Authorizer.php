<?php
declare(strict_types=1);

namespace App\Authz;

use App\Core\Db;
use App\Core\HttpException;

/**
 * Zentrale Rechte- und Sichtbereichsprüfung für die aktive Mitgliedschaft.
 * Wird je Anfrage neu aufgebaut → Rechteentzug/Teamwechsel wirken sofort.
 */
final class Authorizer
{
    /** @var array<string,int> Recht => Scope-Stufe */
    private array $perms = [];
    /** @var int[] */
    private array $teamIds = [];

    public function __construct(
        private Db $db,
        public readonly int $tenantId,
        public readonly int $userId,
        public readonly int $membershipId,
    ) {
        $rows = $db->all(
            'SELECT rp.permission, rp.scope FROM membership_roles mr
             JOIN role_permissions rp ON rp.tenant_id = mr.tenant_id AND rp.role_id = mr.role_id
             WHERE mr.tenant_id = ? AND mr.membership_id = ?',
            [$tenantId, $membershipId]
        );
        foreach ($rows as $r) {
            $level = Permissions::SCOPES[$r['scope']] ?? 0;
            $this->perms[$r['permission']] = max($this->perms[$r['permission']] ?? 0, $level);
        }
        $this->teamIds = array_map('intval', array_column($db->all(
            'SELECT team_id FROM team_members WHERE tenant_id = ? AND membership_id = ?',
            [$tenantId, $membershipId]
        ), 'team_id'));
    }

    public function has(string $permission): bool
    {
        return ($this->perms[$permission] ?? 0) > 0;
    }

    public function scope(string $resource, string $action): int
    {
        return $this->perms["$resource.$action"] ?? 0;
    }

    /** @return int[] */
    public function teamIds(): array
    {
        return $this->teamIds;
    }

    public function require(string $permission): void
    {
        if (!$this->has($permission)) {
            throw new HttpException(403, 'Für diese Aktion fehlt die Berechtigung.');
        }
    }

    /**
     * SQL-Filter für Listen, Suche, Zählungen und Exporte.
     * Enthält IMMER die Mandantenbedingung und den Soft-Delete-Filter.
     * @return array{0:string,1:array}
     */
    public function scopeSql(string $resource, string $action, string $alias): array
    {
        Db::assertIdent($resource);
        Db::assertIdent($alias);
        $base = "$alias.tenant_id = ? AND $alias.deleted_at IS NULL";
        $params = [$this->tenantId];
        $level = $this->scope($resource, $action);
        if ($level >= Permissions::SCOPES['tenant']) {
            return [$base, $params];
        }
        $or = [];
        $orParams = [];
        if ($level >= Permissions::SCOPES['own']) {
            $or[] = "$alias.owner_user_id = ?";
            $orParams[] = $this->userId;
            if ($resource === 'activity' || $resource === 'case') {
                $or[] = "$alias.assignee_user_id = ?";
                $orParams[] = $this->userId;
            }
        }
        if ($level >= Permissions::SCOPES['team'] && $this->teamIds) {
            $or[] = "$alias.team_id IN (" . Db::placeholders(count($this->teamIds)) . ')';
            array_push($orParams, ...$this->teamIds);
        }
        // Explizite Freigaben: Lesen immer, Ändern nur mit update-Recht (beliebiger Scope).
        if ($action === 'read' || ($action === 'update' && $level > 0)) {
            $or[] = "EXISTS (SELECT 1 FROM record_shares rs WHERE rs.tenant_id = $alias.tenant_id AND rs.resource = ? AND rs.record_id = $alias.id AND rs.membership_id = ?)";
            array_push($orParams, $resource, $this->membershipId);
        }
        if (!$or) {
            return ['1 = 0', []];
        }
        return [$base . ' AND (' . implode(' OR ', $or) . ')', [...$params, ...$orParams]];
    }

    /** Objektprüfung für einen bereits geladenen Datensatz. */
    public function can(string $resource, string $action, array $row): bool
    {
        if ((int)$row['tenant_id'] !== $this->tenantId || !empty($row['deleted_at'])) {
            return false;
        }
        [$where, $params] = $this->scopeSql($resource, $action, 'x');
        $table = self::table($resource);
        return (bool)$this->db->value("SELECT 1 FROM $table x WHERE x.id = ? AND $where", [(int)$row['id'], ...$params]);
    }

    /** Lädt einen Datensatz im aktiven Mandanten; nicht sichtbar → 404 (kein Existenzhinweis). */
    public function find(string $resource, int $id, string $action = 'read'): array
    {
        $table = self::table($resource);
        [$where, $params] = $this->scopeSql($resource, 'read', 'x');
        $row = $this->db->one("SELECT x.* FROM $table x WHERE x.id = ? AND $where", [$id, ...$params]);
        if (!$row) {
            throw new HttpException(404, 'Datensatz nicht gefunden.');
        }
        if ($action !== 'read' && !$this->can($resource, $action, $row)) {
            throw new HttpException(403, 'Für diese Aktion fehlt die Berechtigung.');
        }
        return $row;
    }

    public function assertCan(string $resource, string $action, array $row): void
    {
        if (!$this->can($resource, $action, $row)) {
            throw new HttpException($action === 'read' ? 404 : 403, 'Für diese Aktion fehlt die Berechtigung.');
        }
    }

    public static function table(string $resource): string
    {
        return match ($resource) {
            'company' => 'companies', 'contact' => 'contacts', 'lead' => 'leads',
            'opportunity' => 'opportunities', 'activity' => 'activities',
            'quote' => 'quotes', 'order' => 'orders', 'project' => 'projects',
            'campaign' => 'campaigns', 'case' => 'cases', 'contract' => 'contracts', 'product' => 'products', 'kb' => 'kb_articles', 'invoice' => 'invoices',
            default => throw new \InvalidArgumentException('Unbekannte Ressource'),
        };
    }
}
