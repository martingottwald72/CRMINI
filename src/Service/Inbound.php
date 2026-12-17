<?php
declare(strict_types=1);

namespace App\Service;

use App\Core\Db;
use App\Support\Attachments;
use App\Support\Notifications;
use App\Support\Settings;
use App\Workflow\Events;

/**
 * E-Mail-Eingang (Servicepostfach per IMAP, E-035, oder Webhook): Zuordnung zu einem bestehenden Ticket über
 * 1. Message-ID einer eigenen Antwort (In-Reply-To/References – nicht erratbar),
 * 2. Ticketnummer im Betreff oder Message-ID einer früheren Kundenmail – jeweils nur vom bekannten Absender.
 * Treffer → Nachricht im Verlauf; „wartet“ → „in Bearbeitung“; gelöst/geschlossen → wieder geöffnet (letzte Bearbeitung, falls noch aktiv).
 * Sonst neues Ticket (Servicepostfach) bzw. Klassifizierung nach Bereich → Ticket oder Lead (Webhook).
 * Automatische Antworten, Newsletter und Rückläufer erzeugen nie Tickets und öffnen keine wieder (keine Mail-Schleifen).
 */
final class Inbound
{
    /** Webhook-Eingang (bestehende Schnittstelle). @return array{type:string,id:int} */
    public static function handle(Db $db, int $tid, string $from, string $to, string $subject, string $text, string $fromName = ''): array
    {
        $r = self::handleMail($db, $tid, ['from' => mb_strtolower(trim($from)), 'from_name' => $fromName, 'to' => [$to], 'subject' => $subject, 'text' => $text,
            'message_id' => '', 'in_reply_to' => [], 'references' => [], 'attachments' => [], 'auto' => false, 'bounce' => false]);
        return ['type' => $r['type'], 'id' => $r['id']];
    }

    /**
     * @param array $mail Ergebnis von MailParser::parse
     * @param array|null $mailbox Servicepostfach (null = Webhook)
     * @return array{type:string, id:int, reason?:string, queued:list<int>}
     */
    public static function handleMail(Db $db, int $tid, array $mail, ?array $mailbox = null, ?string $storage = null): array
    {
        $from = mb_strtolower(trim((string)$mail['from']));
        $subject = mb_substr(trim((string)$mail['subject']) ?: '(ohne Betreff)', 0, 190);
        $text = mb_substr((string)$mail['text'], 0, 50000);
        $ids = array_values(array_unique(array_merge($mail['in_reply_to'] ?? [], $mail['references'] ?? [])));
        $own = array_map('mb_strtolower', array_column($db->all('SELECT email FROM service_mailboxes WHERE tenant_id = ?', [$tid]), 'email'));
        if ($from === '' || in_array($from, $own, true)) {
            return ['type' => 'ignored', 'id' => 0, 'reason' => $from === '' ? 'kein Absender' : 'eigene Adresse', 'queued' => []];
        }
        $case = self::findCase($db, $tid, $from, $subject, $ids);
        if ($mail['bounce'] ?? false) {
            if ($case) {
                Cases::message($db, $tid, (int)$case['id'], 'note', null, "Zustellung fehlgeschlagen (Rückläufer von $from):\n\n" . mb_substr(MailParser::stripQuoted($text), 0, 2000));
                return ['type' => 'bounce', 'id' => (int)$case['id'], 'queued' => []];
            }
            return ['type' => 'ignored', 'id' => 0, 'reason' => 'Rückläufer ohne Ticket', 'queued' => []];
        }
        if ($mail['auto'] ?? false) {
            return ['type' => 'ignored', 'id' => $case ? (int)$case['id'] : 0, 'reason' => 'automatische Nachricht (Abwesenheit, Newsletter)', 'queued' => []];
        }
        $body = MailParser::stripQuoted($text);
        if ($body === '' && !empty($mail['attachments'])) {
            $body = '(nur Anhang)';
        }
        if ($case) {
            $mid = Cases::customerMessage($db, $tid, $case, $body !== '' ? $body : '(leer)', $from, $subject, (string)($mail['message_id'] ?? ''));
            self::attachments($db, $tid, (int)$case['id'], $mail['attachments'] ?? [], $storage, $mid);
            return ['type' => 'case_message', 'id' => (int)$case['id'], 'queued' => []];
        }

        $kind = 'service';
        $areaId = $mailbox['area_id'] ?? null;
        if (!$mailbox) {
            $areaId = Classifier::classify($db, $tid, $subject . "\n" . $text, $mail['to'][0] ?? null);
            $kind = Classifier::kind($db, $tid, $areaId) ?? 'both';
            if ($kind === 'both') {
                $kind = Settings::get($db, $tid, 'inbound_default') === 'lead' ? 'sales' : 'service';
            }
        }
        if ($kind === 'sales') {
            return self::lead($db, $tid, $from, $subject, $text, (string)($mail['from_name'] ?? ''), $areaId) + ['queued' => []];
        }
        $id = Cases::create($db, $tid, null, ['subject' => MailParser::cleanSubject($subject) ?: $subject, 'description' => $body, 'channel' => 'email',
            'requester_email' => $from, 'requester_name' => (string)($mail['from_name'] ?? ''), 'area_id' => $areaId ?: null, 'to_email' => $mail['to'][0] ?? null,
            'priority' => $mailbox['default_priority'] ?? 'normal', 'mailbox_id' => $mailbox['id'] ?? null,
            'message_id' => (string)($mail['message_id'] ?? ''), 'message_subject' => $subject]);
        $first = (int)$db->value("SELECT id FROM case_messages WHERE tenant_id = ? AND case_id = ? AND direction = 'in' ORDER BY id LIMIT 1", [$tid, $id]);
        self::attachments($db, $tid, $id, $mail['attachments'] ?? [], $storage, $first ?: null);
        $queued = [];
        if ($mailbox && (int)$mailbox['send_ack'] === 1) {
            if ($q = self::acknowledge($db, $tid, $id, $from, (string)($mail['message_id'] ?? ''), $mailbox)) {
                $queued[] = $q;
            }
        }
        return ['type' => 'case', 'id' => $id, 'queued' => $queued];
    }

    /** Bestehendes Ticket zu dieser Mail (ggf. dem Ziel einer Zusammenführung folgend) oder null. */
    public static function findCase(Db $db, int $tid, string $from, string $subject, array $ids): ?array
    {
        $case = null;
        $ids = array_slice(array_filter($ids, fn($i) => is_string($i) && $i !== '' && strlen($i) <= 250), 0, 30);
        if ($ids) {
            $ph = Db::placeholders(count($ids));
            // eigene Antworten und Eingangsbestätigungen: Message-ID ist zufällig, also Beleg für Empfang
            $cid = $db->value("SELECT case_id FROM case_messages WHERE tenant_id = ? AND direction = 'out' AND message_id IN ($ph) ORDER BY id DESC LIMIT 1", [$tid, ...$ids])
                ?? $db->value("SELECT case_id FROM outbound_messages WHERE tenant_id = ? AND case_id IS NOT NULL AND message_id IN ($ph) ORDER BY id DESC LIMIT 1", [$tid, ...$ids]);
            if ($cid) {
                $case = $db->one('SELECT * FROM cases WHERE tenant_id = ? AND id = ? AND deleted_at IS NULL', [$tid, $cid]);
            }
            if (!$case) {
                $cid = $db->value("SELECT case_id FROM case_messages WHERE tenant_id = ? AND direction = 'in' AND message_id IN ($ph) ORDER BY id DESC LIMIT 1", [$tid, ...$ids]);
                $c = $cid ? $db->one('SELECT * FROM cases WHERE tenant_id = ? AND id = ? AND deleted_at IS NULL', [$tid, $cid]) : null;
                $case = $c && self::knownSender($db, $tid, $c, $from) ? $c : null;
            }
        }
        if (!$case && preg_match('/\[(T-\d{4}-\d{3,})\]/', $subject, $m)) {
            $c = $db->one('SELECT * FROM cases WHERE tenant_id = ? AND number = ? AND deleted_at IS NULL', [$tid, $m[1]]);
            // Ticketnummern sind erratbar: nur der bekannte Absender darf an ein bestehendes Ticket anhängen
            $case = $c && self::knownSender($db, $tid, $c, $from) ? $c : null;
        }
        for ($i = 0; $case && $case['merged_into_id'] && $i < 5; $i++) {
            $case = $db->one('SELECT * FROM cases WHERE tenant_id = ? AND id = ? AND deleted_at IS NULL', [$tid, $case['merged_into_id']]) ?: $case;
            if (!$case['merged_into_id']) {
                break;
            }
        }
        return $case ?: null;
    }

    public static function knownSender(Db $db, int $tid, array $case, string $from): bool
    {
        $known = array_filter([mb_strtolower((string)$case['requester_email']),
            $case['contact_id'] ? mb_strtolower((string)$db->value('SELECT email FROM contacts WHERE tenant_id = ? AND id = ?', [$tid, $case['contact_id']])) : '']);
        return $from !== '' && in_array($from, $known, true);
    }

    /** Eingangsbestätigung mit Ticketnummer – höchstens eine je Adresse und 10 Minuten (Schutz vor Schleifen). */
    private static function acknowledge(Db $db, int $tid, int $caseId, string $to, string $inReplyTo, array $mailbox): ?int
    {
        $recent = $db->value('SELECT 1 FROM outbound_messages WHERE tenant_id = ? AND to_email = ? AND mailbox_id IS NOT NULL AND is_human = 0 AND created_at > ?',
            [$tid, $to, gmdate('Y-m-d H:i:s', time() - 600)]);
        if ($recent) {
            return null;
        }
        $case = $db->one('SELECT number, subject FROM cases WHERE tenant_id = ? AND id = ?', [$tid, $caseId]);
        $tenant = (string)$db->value('SELECT name FROM tenants WHERE id = ?', [$tid]);
        $body = "Guten Tag,\n\nvielen Dank für Ihre Nachricht. Wir haben Ihr Anliegen unter der Nummer {$case['number']} aufgenommen und melden uns so schnell wie möglich.\n\n"
            . "Wenn Sie etwas ergänzen möchten, antworten Sie einfach auf diese E-Mail und lassen die Nummer im Betreff stehen.\n\nFreundliche Grüße\n"
            . ($mailbox['name'] ?: 'Ihr Serviceteam') . ' · ' . $tenant;
        $id = null;
        \App\Marketing\Messages::queue($db, $tid, ['to_email' => $to, 'subject' => '[' . $case['number'] . '] Eingangsbestätigung: ' . $case['subject'], 'body' => $body,
            'case_id' => $caseId, 'mailbox_id' => (int)$mailbox['id'], 'message_id' => Mailboxes::newMessageId((string)$mailbox['email']),
            'in_reply_to' => $inReplyTo !== '' ? $inReplyTo : null, 'is_human' => false], false, [], $id);
        return $id;
    }

    /** Anhänge der Mail an das Ticket hängen (erlaubte Typen, ≤ 10 MB); abgelehnte werden im Verlauf vermerkt. */
    private static function attachments(Db $db, int $tid, int $caseId, array $files, ?string $storage, ?int $messageId): void
    {
        if (!$files || $storage === null) {
            return;
        }
        $skipped = [];
        foreach (array_slice($files, 0, 20) as $f) {
            if (!empty($f['inline']) && strlen((string)$f['data']) < 100_000) {
                continue;   // eingebettete Bilder (Logo in der Signatur) nicht als Anhang
            }
            if (Attachments::storeBytes($db, $storage, $tid, 'case', $caseId, (string)$f['name'], (string)$f['data']) === null) {
                $skipped[] = Attachments::cleanName((string)$f['name']);
            }
        }
        if ($skipped && $messageId) {
            $body = (string)$db->value('SELECT body FROM case_messages WHERE tenant_id = ? AND id = ?', [$tid, $messageId]);
            $db->run('UPDATE case_messages SET body = ? WHERE tenant_id = ? AND id = ?',
                [mb_substr($body . "\n\n[Anhang nicht übernommen (Typ oder Größe): " . implode(', ', $skipped) . ']', 0, 20000), $tid, $messageId]);
        }
    }

    /** Vertriebsanfrage aus dem Webhook-Eingang → Lead (bzw. Notiz am offenen Lead). */
    private static function lead(Db $db, int $tid, string $from, string $subject, string $text, string $fromName, ?int $areaId): array
    {
        $area = $areaId ? $db->one('SELECT * FROM areas WHERE tenant_id = ? AND id = ?', [$tid, $areaId]) : null;
        $now = utc_now();
        // Dublettenprüfung: weitere Mail zu einem offenen Lead wird dort als Notiz angehängt
        if ($lead = \App\Crm\Duplicates::openLeadByEmail($db, $tid, $from)) {
            $db->insert('activities', ['tenant_id' => $tid, 'type' => 'email', 'subject' => 'E-Mail: ' . $subject, 'body' => mb_substr($text, 0, 10000),
                'lead_id' => (int)$lead['id'], 'done_at' => $now, 'owner_user_id' => $lead['owner_user_id'], 'team_id' => $lead['team_id'],
                'uuid' => uuid_v4(), 'created_at' => $now, 'updated_at' => $now]);
            if ($lead['owner_user_id']) {
                Notifications::add($db, $tid, (int)$lead['owner_user_id'], 'Neue E-Mail zu Lead: ' . $lead['title'], '/leads/' . $lead['id']);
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
}
