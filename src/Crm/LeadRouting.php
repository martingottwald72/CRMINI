<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Db;

/**
 * Zuständigkeit für neue Leads aus Formular und E-Mail-Eingang: Standard-Zuständige des Bereichs oder – bei
 * eingeschalteter Rundum-Verteilung – das aktive Mitglied des Standard-Teams mit den wenigsten offenen Leads.
 */
final class LeadRouting
{
    public static function assignee(Db $db, int $tid, ?array $area): ?int
    {
        if (!$area) {
            return null;
        }
        if (!empty($area['round_robin']) && $area['default_team_id']) {
            // nur aktive Konten mit Leserecht auf Leads, nach Auslastung
            foreach ($db->all("SELECT m.id AS mid, m.user_id FROM team_members tm
                JOIN memberships m ON m.tenant_id = tm.tenant_id AND m.id = tm.membership_id AND m.status = 'active'
                JOIN users u ON u.id = m.user_id AND u.status = 'active'
                WHERE tm.tenant_id = ? AND tm.team_id = ?
                ORDER BY (SELECT COUNT(*) FROM leads l WHERE l.tenant_id = tm.tenant_id AND l.owner_user_id = m.user_id
                          AND l.deleted_at IS NULL AND l.status IN ('new','contacted','qualified')), m.user_id LIMIT 50", [$tid, (int)$area['default_team_id']]) as $cand) {
                if ((new \App\Authz\Authorizer($db, $tid, (int)$cand['user_id'], (int)$cand['mid']))->scope('lead', 'read') > 0) {
                    return (int)$cand['user_id'];
                }
            }
        }
        return $area['default_assignee_user_id'] ? (int)$area['default_assignee_user_id'] : null;
    }
}
