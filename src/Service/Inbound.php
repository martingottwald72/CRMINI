<?php
declare(strict_types=1);

namespace App\Service;

use App\Core\Db;
use App\Support\Settings;
use App\Workflow\Events;

/**
 * E-Mail-Eingang (z. B. vertrieb@ / info@): Antworten mit Ticketnummer im Betreff landen im bestehenden Ticket,
 * neue Mails werden per Bereich klassifiziert → Service-Bereich = Ticket, Vertriebs-Bereich = Lead.
 */
final class Inbound
{
    /** @return array{type:string,id:int} */
    public static function handle(Db $db, int $tid, string $from, string $to, string $subject, string $text, string $fromName = ''): array
    {
        $from = mb_strtolower(trim($from));
        $subject = mb_substr(trim($subject) ?: '(ohne Betreff)', 0, 190);
        if (preg_match('/\[(T-\d{4}-\d{3,})\]/', $subject, $m)) {
            $case = $db->one('SELECT * FROM cases WHERE tenant_id = ? AND number = ? AND deleted_at IS NULL', [$tid, $m[1]]);
            $known = $case ? array_filter([mb_strtolower((string)$case['requester_email']),
                $case['contact_id'] ? mb_strtolower((string)$db->value('SELECT email FROM contacts WHERE tenant_id = ? AND id = ?', [$tid, $case['contact_id']])) : '']) : [];
            // Ticketnummern sind erratbar: nur der bekannte Absender darf an ein bestehendes Ticket anhängen
            if ($case && in_array($from, $known, true)) {
                Cases::message($db, $tid, (int)$case['id'], 'in', null, $text, $from);
                if (in_array($case['status'], ['pending', 'resolved'], true)) {
                    $db->run("UPDATE cases SET status = 'open', resolved_at = NULL, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ?", [utc_now(), $tid, $case['id']]);
                }
                return ['type' => 'case_message', 'id' => (int)$case['id']];
            }
        }
        $areaId = Classifier::classify($db, $tid, $subject . "\n" . $text, $to);
        $kind = Classifier::kind($db, $tid, $areaId) ?? 'both';
        if ($kind === 'both') {
            $kind = Settings::get($db, $tid, 'inbound_default') === 'lead' ? 'sales' : 'service';
        }
        if ($kind === 'sales') {
            $area = $areaId ? $db->one('SELECT * FROM areas WHERE tenant_id = ? AND id = ?', [$tid, $areaId]) : null;
            $now = utc_now();
            // Dublettenprüfung: weitere Mail zu einem offenen Lead wird dort als Notiz angehängt
            if ($lead = \App\Crm\Duplicates::openLeadByEmail($db, $tid, $from)) {
                $db->insert('activities', ['tenant_id' => $tid, 'type' => 'email', 'subject' => 'E-Mail: ' . $subject, 'body' => mb_substr($text, 0, 10000),
                    'lead_id' => (int)$lead['id'], 'done_at' => $now, 'owner_user_id' => $lead['owner_user_id'], 'team_id' => $lead['team_id'],
                    'uuid' => uuid_v4(), 'created_at' => $now, 'updated_at' => $now]);
                if ($lead['owner_user_id']) {
                    \App\Support\Notifications::add($db, $tid, (int)$lead['owner_user_id'], 'Neue E-Mail zu Lead: ' . $lead['title'], '/leads/' . $lead['id']);
                }
                return ['type' => 'lead_message', 'id' => (int)$lead['id']];
            }
            $contact = \App\Crm\Duplicates::contactByEmail($db, $tid, $from);
            $id = $db->insert('leads', ['tenant_id' => $tid, 'title' => $subject, 'contact_name' => $fromName ?: null, 'email' => $from ?: null,
                'source' => 'E-Mail', 'status' => 'new', 'priority' => 'normal', 'notes' => mb_substr($text, 0, 10000), 'area_id' => $areaId,
                'contact_id' => $contact ? (int)$contact['id'] : null, 'company_id' => $contact && $contact['company_id'] ? (int)$contact['company_id'] : null,
                'owner_user_id' => $contact['owner_user_id'] ?? \App\Crm\LeadRouting::assignee($db, $tid, $area), 'team_id' => $contact['team_id'] ?? ($area['default_team_id'] ?? null),
                'created_at' => $now, 'updated_at' => $now]);
            Events::emit($db, $tid, null, 'lead.created', 'lead', $id);
            return ['type' => 'lead', 'id' => $id];
        }
        $id = Cases::create($db, $tid, null, ['subject' => $subject, 'description' => $text, 'channel' => 'email', 'requester_email' => $from,
            'requester_name' => $fromName, 'area_id' => $areaId, 'to_email' => $to]);
        return ['type' => 'case', 'id' => $id];
    }
}
