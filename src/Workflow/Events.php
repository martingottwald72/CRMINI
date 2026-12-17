<?php
declare(strict_types=1);

namespace App\Workflow;

use App\Core\Db;
use App\Marketing\Scoring;

/**
 * Ereignisbus: Fachereignisse aus Web, API, Konsole und öffentlichen Formularen.
 * Reihenfolge: eingebaute Reaktionen (Scoring, Lebenszyklus) → konfigurierbare Workflows.
 * Kettentiefe ≤ 3 verhindert Schleifen (Workflow löst Ereignis aus, das wieder einen Workflow auslöst …).
 */
final class Events
{
    private static int $depth = 0;
    /** @var array<int,array> nur für Tests/Diagnose */
    public static array $log = [];

    public static function emit(Db $db, int $tid, ?int $actor, string $event, string $resource, int $id, array $changes = [], ?string $eventKey = null): void
    {
        self::$log[] = [$tid, $event, $resource, $id];
        if (count(self::$log) > 500) {
            array_shift(self::$log);
        }
        // Eingebaute Reaktionen (Kundenstatus, Scoring, Kampagnenzuordnung) laufen immer – Workflows höchstens bis Kettentiefe 3
        if (self::$depth >= 8) {
            return;
        }
        self::$depth++;
        try {
            self::builtin($db, $tid, $event, $resource, $id);
            if (self::$depth <= 3) {
                (new Engine($db))->handle($tid, $actor, $event, $resource, $id, $changes, $eventKey ?? ($event . ':' . $id . ':' . bin2hex(random_bytes(6))));
            }
        } finally {
            self::$depth--;
        }
    }

    private static function builtin(Db $db, int $tid, string $event, string $resource, int $id): void
    {
        $now = utc_now();
        switch ($event) {
            case 'lead.created':
            case 'lead.status_changed':
                Scoring::recomputeLead($db, $tid, $id);
                break;
            case 'contact.created':
                Scoring::recomputeContact($db, $tid, $id);
                break;
            case 'opportunity.won':
                // Kunde gewonnen: Lebenszyklus und Kundenstatus fortschreiben, Kampagnen-Konversion vermerken
                $o = $db->one('SELECT company_id, contact_id, campaign_id FROM opportunities WHERE tenant_id = ? AND id = ?', [$tid, $id]);
                if ($o['contact_id'] ?? null) {
                    $db->run("UPDATE contacts SET lifecycle_stage = 'customer', version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ? AND lifecycle_stage <> 'customer'", [$now, $tid, $o['contact_id']]);
                }
                if ($o['company_id'] ?? null) {
                    $db->run("UPDATE companies SET customer_status = 'customer', version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ? AND customer_status <> 'customer'", [$now, $tid, $o['company_id']]);
                }
                break;
            case 'opportunity.created':
                $o = $db->one('SELECT contact_id, lead_id, campaign_id FROM opportunities WHERE tenant_id = ? AND id = ?', [$tid, $id]);
                if ($o && !$o['campaign_id'] && $o['lead_id']) {
                    $cid = $db->value('SELECT campaign_id FROM leads WHERE tenant_id = ? AND id = ?', [$tid, $o['lead_id']]);
                    if ($cid) {
                        $db->run('UPDATE opportunities SET campaign_id = ? WHERE tenant_id = ? AND id = ?', [$cid, $tid, $id]);
                        $o['campaign_id'] = $cid;
                    }
                }
                if ($o && $o['campaign_id']) {
                    \App\Marketing\Campaigns::markConverted($db, $tid, (int)$o['campaign_id'], $o['contact_id'] ? (int)$o['contact_id'] : null, $o['lead_id'] ? (int)$o['lead_id'] : null, $id);
                }
                if ($o['contact_id'] ?? null) {
                    $db->run("UPDATE contacts SET lifecycle_stage = 'opportunity', version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ? AND lifecycle_stage IN ('subscriber','lead','mql','sql')", [$now, $tid, $o['contact_id']]);
                }
                break;
            case 'contract.cancelled':
                $co = $db->value('SELECT company_id FROM contracts WHERE tenant_id = ? AND id = ?', [$tid, $id]);
                if ($co && !$db->value("SELECT 1 FROM contracts WHERE tenant_id = ? AND company_id = ? AND status = 'active' AND deleted_at IS NULL", [$tid, $co])) {
                    $db->run("UPDATE companies SET customer_status = 'former', version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ?", [$now, $tid, $co]);
                }
                break;
        }
    }
}
