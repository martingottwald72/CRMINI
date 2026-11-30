<?php
declare(strict_types=1);

namespace App\Core;

/** Minimale Protokollierung: Aktion, Ressource, ID, Akteur. Keine Inhalte, keine Tokens. */
final class Audit
{
    public function __construct(private Db $db)
    {
    }

    public function log(int $tenantId, ?int $actor, string $action, ?string $resource = null, ?int $recordId = null, array $meta = []): void
    {
        $this->db->insert('audit_log', [
            'tenant_id' => $tenantId, 'actor_user_id' => $actor, 'action' => $action,
            'resource' => $resource, 'record_id' => $recordId,
            'meta' => $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null, 'created_at' => utc_now(),
        ]);
    }

    public function platform(?int $actor, string $action, ?int $tenantId = null, array $meta = []): void
    {
        $this->db->insert('platform_audit', [
            'actor_user_id' => $actor, 'action' => $action, 'tenant_id' => $tenantId,
            'meta' => $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null, 'created_at' => utc_now(),
        ]);
    }
}
