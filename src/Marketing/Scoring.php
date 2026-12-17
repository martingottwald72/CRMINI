<?php
declare(strict_types=1);

namespace App\Marketing;

use App\Core\Db;
use App\Support\Settings;
use App\Workflow\Engine;

/** Lead-Scoring: Regelpunkte (konfigurierbar) + Interaktionspunkte aus Kampagnen. */
final class Scoring
{
    public const ENGAGEMENT = ['clicked' => 5, 'responded' => 20, 'registered' => 15, 'attended' => 25, 'form' => 15];
    public const FIELDS = [
        'lead' => ['email', 'phone', 'priority', 'source', 'company_name', 'status', 'area_id'],
        'contact' => ['email', 'phone', 'position', 'city', 'source', 'lifecycle_stage', 'company_id'],
    ];

    public static function recomputeLead(Db $db, int $tid, int $id): int
    {
        $row = $db->one('SELECT * FROM leads WHERE tenant_id = ? AND id = ?', [$tid, $id]);
        if (!$row) {
            return 0;
        }
        $score = self::rules($db, $tid, 'lead', $row) + self::engagement($db, $tid, 'lead_id', $id) + ($row['source'] === 'Webformular' ? self::ENGAGEMENT['form'] : 0);
        if ((int)$row['score'] !== $score) {
            $db->run('UPDATE leads SET score = ?, updated_at = ? WHERE tenant_id = ? AND id = ?', [$score, utc_now(), $tid, $id]);
        }
        return $score;
    }

    public static function recomputeContact(Db $db, int $tid, int $id): int
    {
        $row = $db->one('SELECT * FROM contacts WHERE tenant_id = ? AND id = ?', [$tid, $id]);
        if (!$row) {
            return 0;
        }
        $score = self::rules($db, $tid, 'contact', $row) + self::engagement($db, $tid, 'contact_id', $id);
        $stage = $row['lifecycle_stage'];
        if ($score >= (int)Settings::get($db, $tid, 'mql_threshold') && in_array($stage, ['subscriber', 'lead'], true)) {
            $stage = 'mql';
        }
        if ((int)$row['score'] !== $score || $stage !== $row['lifecycle_stage']) {
            $db->run('UPDATE contacts SET score = ?, lifecycle_stage = ?, updated_at = ? WHERE tenant_id = ? AND id = ?', [$score, $stage, utc_now(), $tid, $id]);
            if ($stage !== $row['lifecycle_stage']) {
                // MQL-Übergabe an den Vertrieb: Workflows können zuweisen, Aufgabe anlegen, benachrichtigen
                \App\Workflow\Events::emit($db, $tid, null, 'contact.lifecycle_changed', 'contact', $id, ['field' => 'lifecycle_stage', 'from' => (string)$row['lifecycle_stage'], 'to' => $stage]);
            }
        }
        return $score;
    }

    private static function rules(Db $db, int $tid, string $entity, array $row): int
    {
        $sum = 0;
        foreach ($db->all('SELECT * FROM scoring_rules WHERE tenant_id = ? AND entity = ?', [$tid, $entity]) as $r) {
            if (Engine::test($row[$r['field']] ?? null, $r['op'], (string)$r['value'])) {
                $sum += (int)$r['points'];
            }
        }
        return $sum;
    }

    private static function engagement(Db $db, int $tid, string $col, int $id): int
    {
        $types = $db->all("SELECT DISTINCT e.type FROM campaign_events e JOIN campaign_members m ON m.tenant_id = e.tenant_id AND m.id = e.member_id
            WHERE e.tenant_id = ? AND m.$col = ?", [$tid, $id]);
        $sum = 0;
        foreach ($types as $t) {
            $sum += self::ENGAGEMENT[$t['type']] ?? 0;
        }
        return $sum;
    }
}
