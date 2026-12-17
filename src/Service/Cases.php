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
            'created_at' => $now, 'updated_at' => $now, 'mailbox_id' => !empty($d['mailbox_id']) ? (int)$d['mailbox_id'] : null,
        ] + (isset($d['uuid']) ? ['uuid' => $d['uuid']] : []));
        if (($d['channel'] ?? '') === 'email' && !empty($d['description'])) {
            self::message($db, $tid, $id, 'in', null, (string)$d['description'], $d['requester_email'] ?? null, null,
                ['subject' => $d['message_subject'] ?? null, 'message_id' => $d['message_id'] ?? null]);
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

    /** @param array $x subject, message_id, is_question, outbound_message_id */
    public static function message(Db $db, int $tid, int $caseId, string $dir, ?int $author, string $body, ?string $from = null, ?string $uuid = null, array $x = []): int
    {
        $now = utc_now();
        $id = $db->insert('case_messages', ['tenant_id' => $tid, 'case_id' => $caseId, 'direction' => $dir, 'author_user_id' => $author,
            'from_email' => $from ? mb_substr($from, 0, 190) : null, 'body' => mb_substr($body, 0, 20000), 'created_at' => $now, 'updated_at' => $now,
            'subject' => !empty($x['subject']) ? mb_substr((string)$x['subject'], 0, 190) : null,
            'message_id' => !empty($x['message_id']) ? mb_substr((string)$x['message_id'], 0, 250) : null,
            'is_question' => (int)!empty($x['is_question']), 'outbound_message_id' => $x['outbound_message_id'] ?? null,
            'body_html' => isset($x['body_html']) && $x['body_html'] !== '' ? (string)$x['body_html'] : null]
            + ($uuid ? ['uuid' => $uuid] : []));
        $db->run('UPDATE cases SET updated_at = ? WHERE tenant_id = ? AND id = ?', [$now, $tid, $caseId]);
        return $id;
    }

    /**
     * Antwort an Kunden: Erstreaktionszeit festhalten, Mail in die Warteschlange (Service-Mail, keine Werbung).
     * $waitForCustomer: Ticket wartet danach auf den Kunden. $question: die Antwort ist eine Rückfrage (Kennzahl Qualität; wartet immer).
     * Absender ist das Servicepostfach des Tickets (bzw. das erste aktive), damit Antworten wieder im Eingang landen.
     * @param int|null $outboundId erhält die Nummer der eingeplanten Mail (für sofortigen Versand)
     * @param array $mail body_html (bereinigtes HTML aus dem Editor), attachment_ids (Dateien am Ticket, E-038)
     */
    public static function reply(Db $db, int $tid, array $case, int $author, string $body, bool $waitForCustomer = true, ?string $uuid = null, ?int &$outboundId = null, bool $question = false, array $mail = []): int
    {
        $html = (string)($mail['body_html'] ?? '');
        $waitForCustomer = $waitForCustomer || $question;
        $mailbox = Mailboxes::forCase($db, $tid, $case);
        $mid = Mailboxes::newMessageId($mailbox['email'] ?? '');
        $id = self::message($db, $tid, (int)$case['id'], 'out', $author, $body, $mailbox['email'] ?? null, $uuid,
            ['subject' => '[' . $case['number'] . '] ' . $case['subject'], 'message_id' => $mid, 'is_question' => $question, 'body_html' => $html]);
        $now = utc_now();
        $db->run('UPDATE cases SET first_responded_at = COALESCE(first_responded_at, ?), status = ?, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ?',
            [$now, $waitForCustomer && in_array($case['status'], ['new', 'open'], true) ? 'pending' : ($case['status'] === 'new' ? 'open' : $case['status']), $now, $tid, $case['id']]);
        $outboundId = null;
        if ($case['requester_email'] || $case['contact_id']) {
            $to = $case['requester_email'] ?: $db->value('SELECT email FROM contacts WHERE tenant_id = ? AND id = ?', [$tid, $case['contact_id']]);
            if ($to) {
                // persönlicher Link zu Status und Verlauf (90 Tage, nur als SHA-256 gespeichert; jede Antwort erneuert ihn)
                $token = random_token();
                $db->run('UPDATE cases SET portal_token_hash = ?, portal_until = ? WHERE tenant_id = ? AND id = ?',
                    [hash('sha256', $token), gmdate('Y-m-d H:i:s', time() + 90 * 86400), $tid, $case['id']]);
                $body .= "\n\n--\nStatus und Verlauf Ihres Anliegens, Antwort auch online: {{base}}/ticket/$token";
                if ($html !== '') {
                    $html .= '<p>--<br>Status und Verlauf Ihres Anliegens, Antwort auch online: <a href="{{base}}/ticket/' . $token . '">{{base}}/ticket/' . $token . '</a></p>';
                }
                $inReplyTo = $db->value("SELECT message_id FROM case_messages WHERE tenant_id = ? AND case_id = ? AND direction = 'in' AND message_id IS NOT NULL ORDER BY id DESC LIMIT 1", [$tid, $case['id']]);
                Messages::queue($db, $tid, ['to_email' => $to, 'subject' => '[' . $case['number'] . '] ' . $case['subject'], 'body' => $body,
                    'case_id' => (int)$case['id'], 'contact_id' => $case['contact_id'], 'mailbox_id' => $mailbox['id'] ?? null, 'message_id' => $mid,
                    'in_reply_to' => $inReplyTo, 'is_human' => true, 'body_html' => $html !== '' ? $html : null,
                    'attachment_ids' => $mail['attachment_ids'] ?? []], false, [], $outboundId);
                $db->run('UPDATE case_messages SET outbound_message_id = ? WHERE tenant_id = ? AND id = ?', [$outboundId, $tid, $id]);
            }
        }
        return $id;
    }

    /**
     * Nachricht des Kunden (Mail-Eingang, Portal): „wartet“ → „in Bearbeitung“; gelöst/geschlossen → wieder geöffnet.
     * @return int Nummer der Nachricht
     */
    public static function customerMessage(Db $db, int $tid, array $case, string $body, ?string $from, ?string $subject = null, ?string $messageId = null): int
    {
        $id = self::message($db, $tid, (int)$case['id'], 'in', null, $body, $from, null, ['subject' => $subject, 'message_id' => $messageId]);
        $now = utc_now();
        if (in_array($case['status'], ['resolved', 'closed'], true)) {
            self::reopen($db, $tid, $case);
        } else {
            if ($case['status'] === 'pending') {
                $db->run("UPDATE cases SET status = 'open', version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ?", [$now, $tid, $case['id']]);
                Events::emit($db, $tid, null, 'case.status_changed', 'case', (int)$case['id'], ['field' => 'status', 'from' => 'pending', 'to' => 'open']);
            }
            if ($case['assignee_user_id']) {
                Notifications::add($db, $tid, (int)$case['assignee_user_id'], 'Neue Kundennachricht: ' . $case['number'] . ' ' . $case['subject'], '/cases/' . $case['id']);
            }
        }
        return $id;
    }

    /**
     * Wiedereröffnung durch erneuten Eingang: zurück an die letzte Bearbeitung, wenn diese noch aktiv ist und Tickets bearbeiten darf,
     * sonst Eingang wie neu (Status „neu“, Zuständigkeit nach Bereich bzw. offen). Lösungsfrist neu ab jetzt.
     */
    public static function reopen(Db $db, int $tid, array $case): void
    {
        $now = utc_now();
        $last = $case['assignee_user_id'] ? (int)$case['assignee_user_id'] : null;
        [, $resDue] = self::dueDates($db, $tid, (string)$case['priority'], $now);
        if ($last && self::activeAgent($db, $tid, $last)) {
            $status = 'open';
            $assignee = $last;
        } else {
            $status = 'new';
            $area = $case['area_id'] ? $db->one('SELECT * FROM areas WHERE tenant_id = ? AND id = ?', [$tid, $case['area_id']]) : null;
            $def = $area && $area['default_assignee_user_id'] ? (int)$area['default_assignee_user_id'] : null;
            $assignee = $def && self::activeAgent($db, $tid, $def) ? $def : null;
        }
        $db->run('UPDATE cases SET status = ?, assignee_user_id = ?, resolved_at = NULL, closed_at = NULL, resolution_due_at = ?, sla_breached = 0,
                  reopen_count = reopen_count + 1, last_reopened_at = ?, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ?',
            [$status, $assignee, $resDue, $now, $now, $tid, $case['id']]);
        self::message($db, $tid, (int)$case['id'], 'note', null, $status === 'open'
            ? 'Wieder geöffnet durch neue Kundennachricht – zurück an die bisherige Bearbeitung.'
            : 'Wieder geöffnet durch neue Kundennachricht – die bisherige Bearbeitung ist nicht mehr aktiv, daher Eingang wie neu.');
        if ($assignee) {
            Notifications::add($db, $tid, $assignee, 'Ticket wieder geöffnet: ' . $case['number'] . ' ' . $case['subject'], '/cases/' . $case['id']);
        }
        Events::emit($db, $tid, null, 'case.status_changed', 'case', (int)$case['id'], ['field' => 'status', 'from' => $case['status'], 'to' => $status, 'reopened' => true]);
    }

    /** Person ist aktives Mitglied des Mandanten (Konto und Mitgliedschaft aktiv) und darf Tickets bearbeiten. */
    public static function activeAgent(Db $db, int $tid, int $userId): bool
    {
        $m = $db->one("SELECT m.id FROM memberships m JOIN users u ON u.id = m.user_id WHERE m.tenant_id = ? AND m.user_id = ? AND m.status = 'active' AND u.status = 'active'", [$tid, $userId]);
        return $m && (new \App\Authz\Authorizer($db, $tid, $userId, (int)$m['id']))->scope('case', 'update') > 0;
    }

    /** Statuswechsel mit Zeitstempeln; „gelöst“ verschickt (optional) eine Zufriedenheitsumfrage. */
    public static function setStatus(Db $db, int $tid, array $case, string $to, ?int $actor, ?int $expectedVersion = null, ?string $resolution = null): bool
    {
        if (!in_array($to, self::TRANSITIONS[$case['status']] ?? [], true)) {
            throw new HttpException(422, 'Dieser Statuswechsel ist nicht möglich.');
        }
        $now = utc_now();
        $set = ['status' => $to, 'version' => (int)$case['version'] + 1, 'updated_at' => $now];
        if ($resolution !== null && trim($resolution) !== '' && in_array($to, ['resolved', 'closed'], true)) {
            $set['resolution'] = mb_substr(trim($resolution), 0, 20000);
        }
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
