<?php
declare(strict_types=1);

namespace App\Support;

use App\Core\Db;

/** Interne Benachrichtigungen (Glocke im Web, Liste in der App). */
final class Notifications
{
    public static function add(Db $db, int $tid, int $userId, string $text, ?string $link = null): int
    {
        $now = utc_now();
        return $db->insert('notifications', ['tenant_id' => $tid, 'user_id' => $userId, 'text' => mb_substr($text, 0, 255),
            'link' => $link ? mb_substr($link, 0, 255) : null, 'created_at' => $now, 'updated_at' => $now]);
    }

    public static function unread(Db $db, int $tid, int $userId): int
    {
        return (int)$db->value('SELECT COUNT(*) FROM notifications WHERE tenant_id = ? AND user_id = ? AND read_at IS NULL', [$tid, $userId]);
    }
}
