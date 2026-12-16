<?php
declare(strict_types=1);

namespace App\Support;

use App\Core\Db;

/** Schlagwörter je Mandant für beliebige Ressourcen (Segmentierung, Filter). */
final class Tags
{
    public const RESOURCES = ['company', 'contact', 'lead', 'opportunity', 'case', 'campaign', 'contract'];

    public static function add(Db $db, int $tid, string $resource, int $recordId, string $name): void
    {
        $name = mb_substr(trim($name), 0, 60);
        if ($name === '' || !in_array($resource, self::RESOURCES, true)) {
            return;
        }
        $tagId = $db->value('SELECT id FROM tags WHERE tenant_id = ? AND name = ?', [$tid, $name]);
        if (!$tagId) {
            $tagId = $db->insert('tags', ['tenant_id' => $tid, 'name' => $name, 'created_at' => utc_now(), 'updated_at' => utc_now()]);
        }
        if (!$db->value('SELECT 1 FROM taggings WHERE tenant_id = ? AND tag_id = ? AND resource = ? AND record_id = ?', [$tid, $tagId, $resource, $recordId])) {
            $db->insert('taggings', ['tenant_id' => $tid, 'tag_id' => (int)$tagId, 'resource' => $resource, 'record_id' => $recordId, 'created_at' => utc_now()]);
        }
    }

    public static function remove(Db $db, int $tid, string $resource, int $recordId, int $tagId): void
    {
        $db->run('DELETE FROM taggings WHERE tenant_id = ? AND tag_id = ? AND resource = ? AND record_id = ?', [$tid, $tagId, $resource, $recordId]);
    }

    /** @return array<int,array{id:int,name:string}> */
    public static function of(Db $db, int $tid, string $resource, int $recordId): array
    {
        return $db->all('SELECT t.id, t.name FROM taggings g JOIN tags t ON t.tenant_id = g.tenant_id AND t.id = g.tag_id
            WHERE g.tenant_id = ? AND g.resource = ? AND g.record_id = ? ORDER BY t.name', [$tid, $resource, $recordId]);
    }
}
