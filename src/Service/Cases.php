<?php
declare(strict_types=1);

namespace App\Service;

use App\Core\Db;
use App\Core\HttpException;
use App\Marketing\Messages;
use App\Support\Notifications;
use App\Support\Numbers;
use App\Support\Settings;
use App\Workflow\Events;

/** Kundenservice-Tickets: Nummer, SLA-Fristen, Bereichszuordnung, Antworten, Statuswechsel, Zufriedenheit. */
final class Cases
{
    public const STATUS = ['new' => 'Neu', 'open' => 'In Bearbeitung', 'pending' => 'Wartet auf Kunde', 'resolved' => 'Gelöst', 'closed' => 'Geschlossen'];
    public const PRIORITY = ['low' => 'Niedrig', 'normal' => 'Normal', 'high' => 'Hoch', 'urgent' => 'Dringend'];
    public const CHANNEL = ['email' => 'E-Mail', 'phone' => 'Telefon', 'web' => 'Webformular', 'portal' => 'Portal', 'chat' => 'Chat', 'other' => 'Sonstiges'];
    public const TRANSITIONS = [
        'new' => ['open', 'pending', 'resolved', 'closed'], 'open' => ['pending', 'resolved', 'closed'],
        'pending' => ['open', 'resolved', 'closed'], 'resolved' => ['open', 'closed'], 'closed' => ['open'],
    ];
    public const OPEN = ['new', 'open', 'pending'];

    /**
     * Legt ein Ticket an (Web, API, Formular, E-Mail-Eingang, Workflow).
     * @param array $d subject, description, priority, channel, category, area_id, company_id, contact_id, contract_id, assignee_user_id, requester_email, requester_name, owner_user_id, team_id
     */
    public static function create(Db $db, int $tid, ?int $actor, array $d): int
    {
        $subject = mb_substr(trim((string)($d['subject'] ?? '')), 0, 190);
        if ($subject === '') {
            throw new HttpException(422, 'Bitte einen Betreff angeben.');
        }
        $prio = isset(self::PRIORITY[$d['priority'] ?? '']) ? $d['priority'] : 'normal';
        $now = utc_now();
        $areaId = !empty($d['area_id']) ? (int)$d['area_id'] : Classifier::classify($db, $tid, $subject . "\n" . ($d['description'] ?? ''), $d['to_email'] ?? null, 'service');
        $area = $areaId ? $db->one('SELECT * FROM areas WHERE tenant_id = ? AND id = ?', [$tid, $areaId]) : null;
        // Kontakt anhand der Absenderadresse zuordnen
        $contactId = !empty($d['contact_id']) ? (int)$d['contact_id'] : null;
        $companyId = !empty($d['company_id']) ? (int)$d['company_id'] : null;
        if (!$contactId && !empty($d['requester_email'])) {
            $c = $db->one('SELECT id, company_id FROM contacts WHERE tenant_id = ? AND email = ? AND deleted_at IS NULL ORDER BY id LIMIT 1', [$tid, mb_strtolower($d['requester_email'])]);
            if ($c) {
                $contactId = (int)$c['id'];
                $companyId ??= $c['company_id'] ? (int)$c['company_id'] : null;
            }
        }
        $assignee = !empty($d['assignee_user_id']) ? (int)$d['assignee_user_id'] : ($area['default_assignee_user_id'] ?? null);
        [$firstDue, $resDue] = self::dueDates($db, $tid, $prio, $now);
        $id = Numbers::insertNumbered($db, $tid, 'cases', [
            'tenant_id' => $tid, 'subject' => $subject, 'description' => $d['description'] ?? null, 'status' => 'new', 'priority' => $prio,
            'channel' => isset(self::CHANNEL[$d['channel'] ?? '']) ? $d['channel'] : 'other', 'category' => isset($d['category']) ? mb_substr((string)$d['category'], 0, 60) : null,
            'area_id' => $areaId, 'company_id' => $companyId, 'contact_id' => $contactId, 'contract_id' => !empty($d['contract_id']) ? (int)$d['contract_id'] : null,
            'assignee_user_id' => $assignee, 'requester_email' => isset($d['requester_email']) ? mb_strtolower(mb_substr($d['requester_email'], 0, 190)) : null,
            'requester_name' => isset($d['requester_name']) ? mb_substr($d['requester_name'], 0, 190) : null,
            'first_response_due_at' => $firstDue, 'resolution_due_at' => $resDue,
            'owner_user_id' => $d['owner_user_id'] ?? $actor ?? $assignee, 'team_id' => $d['team_id'] ?? ($area['default_team_id'] ?? null),
            'created_at' => $now, 'updated_at' => $now,
        ] + (isset($d['uuid']) ? ['uuid' => $d['uuid']] : []));
        if (($d['channel'] ?? '') === 'email' && !empty($d['description'])) {
            self::message($db, $tid, $id, 'in', null, (string)$d['description'], $d['requester_email'] ?? null);
        }
        if ($assignee && $assignee !== $actor) {
            Notifications::add($db, $tid, (int)$assignee, 'Neues Ticket: ' . $subject, '/cases/' . $id);
        }
        Events::emit($db, $tid, $actor, 'case.created', 'case', $id);
        return $id;
    }

    /** SLA-Fristen nach Priorität (Kalenderzeit; Geschäftszeiten als Ausbaustufe dokumentiert). */
    public static function dueDates(Db $db, int $tid, string $prio, string $from): array
    {
        $p = $db->one('SELECT * FROM sla_policies WHERE tenant_id = ? AND priority = ?', [$tid, $prio]);
        if (!$p) {
            return [null, null];
        }
        $hours = self::businessHours(\App\Support\Settings::get($db, $tid, 'business_hours'));
        if ($hours) {
            $tz = (string)($db->value('SELECT timezone FROM tenants WHERE id = ?', [$tid]) ?: 'Europe/Berlin');
            return [self::addBusinessMinutes($from, (int)$p['first_response_minutes'], $hours, $tz), self::addBusinessMinutes($from, (int)$p['resolution_minutes'], $hours, $tz)];
        }
        $t = strtotime($from . ' UTC');
        return [gmdate('Y-m-d H:i:s', $t + 60 * (int)$p['first_response_minutes']), gmdate('Y-m-d H:i:s', $t + 60 * (int)$p['resolution_minutes'])];
    }

    /**
     * Geschäftszeiten „1-5 08:00-17:00“ (Wochentage ISO 1 = Montag … 7 = Sonntag). Leer oder ungültig → null (Kalenderzeit).
     * @return array{days:int[], start:int, end:int}|null Minuten seit Mitternacht
     */
    public static function businessHours(string $spec): ?array
    {
        if (!preg_match('/^\s*([1-7])\s*-\s*([1-7])\s+(\d{1,2}):(\d{2})\s*-\s*(\d{1,2}):(\d{2})\s*$/', $spec, $m)) {
            return null;
        }
        $start = (int)$m[3] * 60 + (int)$m[4];
        $end = (int)$m[5] * 60 + (int)$m[6];
        if ((int)$m[1] > (int)$m[2] || $start >= $end || $end > 24 * 60) {
            return null;
        }
        return ['days' => range((int)$m[1], (int)$m[2]), 'start' => $start, 'end' => $end];
    }

    /** Frist in Geschäftsminuten ab $fromUtc, gerechnet in der Zeitzone des Mandanten. */
    public static function addBusinessMinutes(string $fromUtc, int $minutes, array $h, string $tz): string
    {
        $zone = new \DateTimeZone($tz);
        $t = (new \DateTimeImmutable($fromUtc, new \DateTimeZone('UTC')))->setTimezone($zone);
        $left = $minutes;
        for ($guard = 0; $guard < 3700; $guard++) {   // höchstens ~10 Jahre Tage
            $dayStart = $t->setTime(intdiv($h['start'], 60), $h['start'] % 60);
            $dayEnd = $t->setTime(intdiv($h['end'], 60), $h['end'] % 60);
            if (in_array((int)$t->format('N'), $h['days'], true) && $t < $dayEnd) {
                $cur = max($t, $dayStart);
                $avail = intdiv($dayEnd->getTimestamp() - $cur->getTimestamp(), 60);
                if ($left <= $avail) {
                    return $cur->modify("+$left minutes")->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
                }
                $left -= $avail;
            }
            $t = $t->modify('+1 day')->setTime(0, 0);
        }
        return gmdate('Y-m-d H:i:s', strtotime($fromUtc . ' UTC') + 60 * $minutes);
    }

    public static function message(Db $db, int $tid, int $caseId, string $dir, ?int $author, string $body, ?string $from = null, ?string $uuid = null): int
    {
        $now = utc_now();
        $id = $db->insert('case_messages', ['tenant_id' => $tid, 'case_id' => $caseId, 'direction' => $dir, 'author_user_id' => $author,
            'from_email' => $from ? mb_substr($from, 0, 190) : null, 'body' => mb_substr($body, 0, 20000), 'created_at' => $now, 'updated_at' => $now]
            + ($uuid ? ['uuid' => $uuid] : []));
        $db->run('UPDATE cases SET updated_at = ? WHERE tenant_id = ? AND id = ?', [$now, $tid, $caseId]);
        return $id;
    }

    /** Antwort an Kunden: Erstreaktionszeit festhalten, Mail in die Warteschlange (Service-Mail, keine Werbung). */
    public static function reply(Db $db, int $tid, array $case, int $author, string $body, bool $waitForCustomer = true, ?string $uuid = null): int
    {
        $id = self::message($db, $tid, (int)$case['id'], 'out', $author, $body, null, $uuid);
        $now = utc_now();
        $db->run('UPDATE cases SET first_responded_at = COALESCE(first_responded_at, ?), status = ?, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ?',
            [$now, $waitForCustomer && in_array($case['status'], ['new', 'open'], true) ? 'pending' : ($case['status'] === 'new' ? 'open' : $case['status']), $now, $tid, $case['id']]);
        if ($case['requester_email'] || $case['contact_id']) {
            $to = $case['requester_email'] ?: $db->value('SELECT email FROM contacts WHERE tenant_id = ? AND id = ?', [$tid, $case['contact_id']]);
            if ($to) {
                // persönlicher Link zu Status und Verlauf (90 Tage, nur als SHA-256 gespeichert; jede Antwort erneuert ihn)
                $token = random_token();
                $db->run('UPDATE cases SET portal_token_hash = ?, portal_until = ? WHERE tenant_id = ? AND id = ?',
                    [hash('sha256', $token), gmdate('Y-m-d H:i:s', time() + 90 * 86400), $tid, $case['id']]);
                $body .= "\n\n--\nStatus und Verlauf Ihres Anliegens, Antwort auch online: {{base}}/ticket/$token";
                Messages::queue($db, $tid, ['to_email' => $to, 'subject' => '[' . $case['number'] . '] ' . $case['subject'], 'body' => $body,
                    'case_id' => (int)$case['id'], 'contact_id' => $case['contact_id']], false);
            }
        }
        return $id;
    }

    /** Statuswechsel mit Zeitstempeln; „gelöst“ verschickt (optional) eine Zufriedenheitsumfrage. */
    public static function setStatus(Db $db, int $tid, array $case, string $to, ?int $actor, ?int $expectedVersion = null): bool
    {
        if (!in_array($to, self::TRANSITIONS[$case['status']] ?? [], true)) {
            throw new HttpException(422, 'Dieser Statuswechsel ist nicht möglich.');
        }
        $now = utc_now();
        $set = ['status' => $to, 'version' => (int)$case['version'] + 1, 'updated_at' => $now];
        if ($to === 'resolved') {
            $set['resolved_at'] = $now;
        }
        if ($to === 'closed') {
            $set['closed_at'] = $now;
            $set['resolved_at'] = $case['resolved_at'] ?? $now;
        }
        if ($to === 'open' && in_array($case['status'], ['resolved', 'closed'], true)) {
            $set['resolved_at'] = null;
            $set['closed_at'] = null;
        }
        $n = $db->update('cases', $set, 'tenant_id = ? AND id = ? AND version = ?', [$tid, $case['id'], $expectedVersion ?? (int)$case['version']]);
        if ($n !== 1) {
            return false;
        }
        if ($to === 'resolved' && Settings::get($db, $tid, 'survey_after_resolve') === '1' && $case['contact_id']
            && !$db->value("SELECT 1 FROM survey_responses WHERE tenant_id = ? AND case_id = ? AND type = 'csat'", [$tid, $case['id']])) {
            Surveys::send($db, $tid, 'csat', (int)$case['contact_id'], ['case_id' => (int)$case['id']]);
        }
        Events::emit($db, $tid, $actor, 'case.status_changed', 'case', (int)$case['id'], ['field' => 'status', 'from' => $case['status'], 'to' => $to]);
        return true;
    }

    /** SLA-Überwachung (tick): markiert Verstöße einmalig und löst das Ereignis aus. */
    public static function checkSla(Db $db): int
    {
        $now = utc_now();
        $rows = $db->all("SELECT c.id, c.tenant_id, c.assignee_user_id, c.subject, c.number FROM cases c JOIN tenants t ON t.id = c.tenant_id
            WHERE c.sla_breached = 0 AND c.deleted_at IS NULL AND c.status IN ('new','open','pending') AND t.status IN ('active','trial')
              AND ((c.first_responded_at IS NULL AND c.first_response_due_at < ?) OR c.resolution_due_at < ?) LIMIT 500", [$now, $now]);
        foreach ($rows as $r) {
            $db->run('UPDATE cases SET sla_breached = 1, updated_at = ? WHERE tenant_id = ? AND id = ?', [$now, $r['tenant_id'], $r['id']]);
            if ($r['assignee_user_id']) {
                Notifications::add($db, (int)$r['tenant_id'], (int)$r['assignee_user_id'], 'SLA überschritten: ' . $r['number'] . ' ' . $r['subject'], '/cases/' . $r['id']);
            }
            Events::emit($db, (int)$r['tenant_id'], null, 'case.sla_breached', 'case', (int)$r['id'], [], 'case.sla_breached:' . $r['id']);
        }
        return count($rows);
    }
}
