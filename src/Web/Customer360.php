<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Ctx;
use App\Marketing\Consent;
use App\Support\Tags;

/** Kundensicht über alle Bereiche: Einwilligung, Schlagwörter, Kampagnen, Tickets, Verträge, Bewertungen – je im Sichtbereich. */
final class Customer360
{
    public static function data(Ctx $c, string $kind, array $row): array
    {
        $db = $c->db();
        $tid = $c->tenantId();
        $a = $c->authz();
        $col = $kind === 'company' ? 'company_id' : 'contact_id';
        $id = (int)$row['id'];
        $out = ['tags' => Tags::of($db, $tid, $kind, $id), 'consent' => [], 'campaigns' => [], 'cases' => [], 'contracts' => [], 'surveys' => []];
        if ($kind === 'contact') {
            $out['consent'] = Consent::history($db, $tid, $id, null);
            if ($a->scope('campaign', 'read')) {
                [$w, $p] = $a->scopeSql('campaign', 'read', 'x');
                $out['campaigns'] = $db->all("SELECT x.id, x.name, m.status FROM campaign_members m JOIN campaigns x ON x.tenant_id = m.tenant_id AND x.id = m.campaign_id WHERE $w AND m.contact_id = ? ORDER BY m.id DESC LIMIT 10", [...$p, $id]);
            }
        }
        if ($a->scope('case', 'read')) {
            [$w, $p] = $a->scopeSql('case', 'read', 'x');
            $out['cases'] = $db->all("SELECT x.id, x.number, x.subject, x.status FROM cases x WHERE $w AND x.$col = ? ORDER BY x.id DESC LIMIT 10", [...$p, $id]);
        }
        if ($a->scope('contract', 'read')) {
            [$w, $p] = $a->scopeSql('contract', 'read', 'x');
            $out['contracts'] = $db->all("SELECT x.id, x.number, x.title, x.status, x.end_date FROM contracts x WHERE $w AND x.$col = ? ORDER BY x.id DESC LIMIT 10", [...$p, $id]);
        }
        // Versandte E-Mails (Kampagnen, Tickets, Angebote): Betreff und Status, Inhalt nur im jeweiligen Vorgang
        $out['mails'] = $kind === 'contact'
            ? $db->all('SELECT subject, status, sent_at, created_at, campaign_id, case_id FROM outbound_messages WHERE tenant_id = ? AND (contact_id = ?' . ($row['email'] ? ' OR LOWER(to_email) = ?' : '') . ') ORDER BY id DESC LIMIT 15',
                $row['email'] ? [$tid, $id, mb_strtolower((string)$row['email'])] : [$tid, $id])
            : $db->all('SELECT m.subject, m.status, m.sent_at, m.created_at, m.campaign_id, m.case_id FROM outbound_messages m JOIN contacts k ON k.tenant_id = m.tenant_id AND k.id = m.contact_id
                        WHERE m.tenant_id = ? AND k.company_id = ? AND k.deleted_at IS NULL ORDER BY m.id DESC LIMIT 15', [$tid, $id]);
        $out['surveys'] = $db->all("SELECT type, score, answered_at FROM survey_responses WHERE tenant_id = ? AND $col = ? AND answered_at IS NOT NULL ORDER BY id DESC LIMIT 5", [$tid, $id]);
        return $out;
    }
}
