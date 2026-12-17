<?php
declare(strict_types=1);

namespace App\Marketing;

use App\Core\Db;
use App\Core\HttpException;
use App\Support\Notifications;
use App\Workflow\Events;

/**
 * Kampagnen: Teilnehmer, Ablauf (Schritte des Kampagnen-Workflows), Reaktionen, Konversion, Kennzahlen.
 * Der Ablauf wird je Teilnehmer abgearbeitet (step_position, next_step_at) – zeitgesteuert über „tick“.
 */
final class Campaigns
{
    public const TYPES = ['email' => 'E-Mail', 'event' => 'Veranstaltung', 'webinar' => 'Webinar', 'phone' => 'Telefonaktion', 'letter' => 'Brief/Mailing',
        'social' => 'Social Media', 'ads' => 'Anzeigen', 'trade_fair' => 'Messe', 'other' => 'Sonstiges'];
    public const STATUS = ['planned' => 'Geplant', 'active' => 'Aktiv', 'paused' => 'Pausiert', 'completed' => 'Abgeschlossen', 'cancelled' => 'Abgebrochen'];
    public const MEMBER_STATUS = ['planned' => 'Geplant', 'sent' => 'Angeschrieben', 'clicked' => 'Geklickt', 'responded' => 'Reagiert',
        'waitlisted' => 'Warteliste', 'registered' => 'Angemeldet', 'attended' => 'Teilgenommen', 'converted' => 'Konvertiert', 'bounced' => 'Unzustellbar',
        'unsubscribed' => 'Abgemeldet', 'excluded' => 'Ausgeschlossen'];
    /** Rangfolge: ein Status wird nur „nach oben“ fortgeschrieben. */
    public const RANK = ['planned' => 0, 'sent' => 1, 'clicked' => 2, 'responded' => 3, 'waitlisted' => 3, 'registered' => 4, 'attended' => 5, 'converted' => 6];
    public const STOPPED = ['converted', 'bounced', 'unsubscribed', 'excluded'];
    public const STEP_TYPES = [
        'email' => ['E-Mail senden (optional A/B-Test)', ['template_id', 'template_b_id']],
        'wait' => ['Warten', ['days']],
        'task' => ['Aufgabe für Verantwortliche', ['subject', 'due_days']],
        'condition' => ['Verzweigung nach Reaktion', ['if_status', 'then', 'else']],
        'set_status' => ['Teilnehmerstatus setzen', ['status']],
        'lead_status' => ['Lead-Status setzen', ['status']],
        'notify' => ['Interne Benachrichtigung', ['text']],
    ];

    public static function enroll(Db $db, int $tid, int $campaignId, array $contactIds, array $leadIds, string $addedBy = 'manual'): int
    {
        $camp = $db->one('SELECT * FROM campaigns WHERE tenant_id = ? AND id = ? AND deleted_at IS NULL', [$tid, $campaignId]);
        if (!$camp || in_array($camp['status'], ['completed', 'cancelled'], true)) {
            return 0;
        }
        $now = utc_now();
        $next = $camp['status'] === 'active' ? $now : null;
        $n = 0;
        foreach (['contact_id' => [$contactIds, 'contacts'], 'lead_id' => [$leadIds, 'leads']] as $col => [$ids, $table]) {
            foreach (array_unique(array_map('intval', $ids)) as $id) {
                if (!$db->value("SELECT 1 FROM $table WHERE tenant_id = ? AND id = ? AND deleted_at IS NULL", [$tid, $id])
                    || $db->value("SELECT 1 FROM campaign_members WHERE tenant_id = ? AND campaign_id = ? AND $col = ?", [$tid, $campaignId, $id])) {
                    continue;
                }
                $db->insert('campaign_members', ['tenant_id' => $tid, 'campaign_id' => $campaignId, $col => $id, 'status' => 'planned',
                    'step_position' => 0, 'next_step_at' => $next, 'token' => bin2hex(random_bytes(16)), 'added_by' => $addedBy,
                    'created_at' => $now, 'updated_at' => $now]);
                $n++;
            }
        }
        return $n;
    }

    /** Dynamische Zielgruppe: neue Treffer laufender Kampagnen aufnehmen (höchstens einmal je Stunde je Kampagne). */
    public static function autoEnroll(Db $db): int
    {
        $n = 0;
        $hour = gmdate('Y-m-d H:00:00');
        foreach ($db->all("SELECT c.* FROM campaigns c JOIN tenants t ON t.id = c.tenant_id AND t.status IN ('active','trial')
                           WHERE c.auto_enroll = 1 AND c.segment_id IS NOT NULL AND c.status = 'active' AND c.deleted_at IS NULL") as $camp) {
            $tid = (int)$camp['tenant_id'];
            if ($db->value("SELECT 1 FROM campaign_events e JOIN campaign_members m ON m.tenant_id = e.tenant_id AND m.id = e.member_id
                            WHERE e.tenant_id = ? AND m.campaign_id = ? AND e.type = 'enrolled_auto' AND e.created_at >= ? LIMIT 1", [$tid, $camp['id'], $hour])) {
                continue;
            }
            $seg = $db->one('SELECT * FROM segments WHERE tenant_id = ? AND id = ?', [$tid, $camp['segment_id']]);
            if (!$seg) {
                continue;
            }
            // Sichtbereich der Person, die die Aufnahme eingeschaltet hat (wie bei der manuellen Aufnahme);
            // ohne aktive Mitgliedschaft oder Kampagnenrecht keine Aufnahme
            $uid = (int)($camp['auto_enroll_user_id'] ?? 0);
            $mid = $uid ? $db->value("SELECT id FROM memberships WHERE tenant_id = ? AND user_id = ? AND status = 'active'", [$tid, $uid]) : null;
            if (!$mid) {
                continue;
            }
            $authz = new \App\Authz\Authorizer($db, $tid, $uid, (int)$mid);
            if (!$authz->can('campaign', 'update', $camp)) {
                continue;
            }
            $ids = Segments::ids($db, $tid, $seg, $authz->scopeSql($seg['entity'], 'read', 'x'));
            $added = $seg['entity'] === 'lead' ? self::enroll($db, $tid, (int)$camp['id'], [], $ids, 'segment') : self::enroll($db, $tid, (int)$camp['id'], $ids, [], 'segment');
            if ($added) {
                foreach ($db->all('SELECT id FROM campaign_members WHERE tenant_id = ? AND campaign_id = ? ORDER BY id DESC LIMIT ' . (int)$added, [$tid, $camp['id']]) as $m) {
                    self::event($db, $tid, (int)$m['id'], 'enrolled_auto');
                }
            }
            $n += $added;
        }
        return $n;
    }

    /** Kampagne starten/fortsetzen: alle wartenden Teilnehmer werden sofort fällig. */
    public static function activate(Db $db, int $tid, int $campaignId): void
    {
        $now = utc_now();
        $db->run("UPDATE campaigns SET status = 'active', start_date = COALESCE(start_date, ?), version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ?",
            [gmdate('Y-m-d'), $now, $tid, $campaignId]);
        $db->run("UPDATE campaign_members SET next_step_at = ?, updated_at = ? WHERE tenant_id = ? AND campaign_id = ? AND next_step_at IS NULL AND step_position = 0
                  AND status NOT IN ('converted','bounced','unsubscribed','excluded')", [$now, $now, $tid, $campaignId]);
    }

    public static function steps(Db $db, int $tid, int $campaignId): array
    {
        $rows = $db->all('SELECT * FROM campaign_steps WHERE tenant_id = ? AND campaign_id = ? ORDER BY position, id', [$tid, $campaignId]);
        foreach ($rows as &$r) {
            $r['config'] = json_decode($r['config'], true) ?: [];
        }
        return $rows;
    }

    public static function validateStep(string $type, array $in): array
    {
        if (!isset(self::STEP_TYPES[$type])) {
            throw new HttpException(422, 'Unbekannter Schritt.');
        }
        if ($type === 'notify' && trim((string)($in['text'] ?? '')) === '') {
            $in['text'] = $in['subject'] ?? '';   // Formular nutzt ein gemeinsames Textfeld
        }
        $cfg = [];
        foreach (self::STEP_TYPES[$type][1] as $k) {
            $cfg[$k] = is_array($in[$k] ?? null) ? array_values(array_intersect($in[$k], array_keys(self::MEMBER_STATUS))) : mb_substr(trim((string)($in[$k] ?? '')), 0, 255);
        }
        match ($type) {
            'email' => ((int)$cfg['template_id'] > 0 && (int)$cfg['template_b_id'] !== (int)$cfg['template_id']) ?: throw new HttpException(422, 'Bitte eine E-Mail-Vorlage wählen (Variante B muss eine andere Vorlage sein).'),
            'wait' => ((int)$cfg['days'] >= 1 && (int)$cfg['days'] <= 365) ?: throw new HttpException(422, 'Wartezeit 1–365 Tage.'),
            'task' => $cfg['subject'] !== '' ?: throw new HttpException(422, 'Bitte einen Aufgabenbetreff angeben.'),
            'condition' => (is_array($cfg['if_status']) && $cfg['if_status']) ?: throw new HttpException(422, 'Bitte mindestens einen Reaktionsstatus wählen.'),
            'set_status' => isset(self::MEMBER_STATUS[$cfg['status']]) ?: throw new HttpException(422, 'Ungültiger Status.'),
            'lead_status' => in_array($cfg['status'], ['contacted', 'qualified', 'disqualified'], true) ?: throw new HttpException(422, 'Ungültiger Lead-Status.'),
            'notify' => $cfg['text'] !== '' ?: throw new HttpException(422, 'Bitte einen Text angeben.'),
        };
        if ($type === 'condition') {
            foreach (['then', 'else'] as $k) {
                if (!preg_match('/^(continue|stop|goto:\d{1,3})$/', (string)$cfg[$k])) {
                    $cfg[$k] = $k === 'then' ? 'continue' : 'stop';
                }
            }
        }
        return $cfg;
    }

    /** Fällige Teilnehmer abarbeiten (je Aufruf begrenzt). */
    public static function processDue(Db $db, int $limit = 500): int
    {
        $now = utc_now();
        $rows = $db->all("SELECT m.*, c.owner_user_id AS camp_owner, c.team_id AS camp_team, c.name AS camp_name FROM campaign_members m
            JOIN campaigns c ON c.tenant_id = m.tenant_id AND c.id = m.campaign_id JOIN tenants t ON t.id = m.tenant_id
            WHERE m.next_step_at IS NOT NULL AND m.next_step_at <= ? AND c.status = 'active' AND c.deleted_at IS NULL AND t.status IN ('active','trial')
              AND m.status NOT IN ('converted','bounced','unsubscribed','excluded') ORDER BY m.next_step_at LIMIT $limit", [$now]);
        $n = 0;
        foreach ($rows as $m) {
            self::advance($db, $m);
            $n++;
        }
        return $n;
    }

    /** Führt Schritte aus, bis ein Warteschritt kommt oder der Ablauf endet (max. 20 Schritte je Durchlauf). */
    private static function advance(Db $db, array $m): void
    {
        $tid = (int)$m['tenant_id'];
        $steps = self::steps($db, $tid, (int)$m['campaign_id']);
        $pos = (int)$m['step_position'];
        $next = null;
        for ($guard = 0; $guard < 20 && $pos < count($steps); $guard++) {
            $step = $steps[$pos];
            $cfg = $step['config'];
            $status = (string)$db->value('SELECT status FROM campaign_members WHERE id = ?', [$m['id']]);
            if (in_array($status, self::STOPPED, true)) {
                $pos = count($steps);
                break;
            }
            $pos++;
            switch ($step['type']) {
                case 'wait':
                    $next = gmdate('Y-m-d H:i:s', time() + 86400 * max(1, (int)$cfg['days']));
                    break 2;
                case 'email':
                    // A/B-Test: Variante je Teilnehmer fest (gerade/ungerade ID ≈ 50/50), damit Wiederholungen dieselbe Variante erhalten
                    $variant = !empty($cfg['template_b_id']) ? ((int)$m['id'] % 2 === 0 ? 'A' : 'B') : null;
                    $tplId = $variant === 'B' ? (int)$cfg['template_b_id'] : (int)$cfg['template_id'];
                    $tpl = $db->one('SELECT * FROM message_templates WHERE tenant_id = ? AND id = ?', [$tid, $tplId]);
                    $person = self::person($db, $tid, $m);
                    if ($tpl && $person) {
                        $r = Messages::queueTemplate($db, $tid, $tpl, $person, ['marketing' => true, 'campaign_id' => (int)$m['campaign_id'], 'member_id' => (int)$m['id'],
                            'variant' => $variant, 'step_position' => $pos]);
                        self::event($db, $tid, (int)$m['id'], str_starts_with($r, 'unterdrückt') ? 'suppressed' : 'queued', ['step' => $step['name']]);
                    }
                    break;
                case 'task':
                    $owner = $m['camp_owner'] ? (int)$m['camp_owner'] : null;
                    $person = self::person($db, $tid, $m);
                    $db->insert('activities', ['tenant_id' => $tid, 'type' => 'task',
                        'subject' => mb_substr(str_replace(['{{name}}', '{{campaign}}'], [trim(($person['first_name'] ?? '') . ' ' . ($person['last_name'] ?? '')), $m['camp_name']], $cfg['subject']), 0, 190),
                        'due_at' => gmdate('Y-m-d 08:00:00', time() + 86400 * max(0, (int)$cfg['due_days'])), 'priority' => 'normal',
                        'assignee_user_id' => $owner, 'owner_user_id' => $owner, 'team_id' => $m['camp_team'],
                        'contact_id' => $m['contact_id'], 'lead_id' => $m['lead_id'], 'campaign_id' => $m['campaign_id'],
                        'created_at' => utc_now(), 'updated_at' => utc_now()]);
                    break;
                case 'condition':
                    $hit = in_array($status, (array)$cfg['if_status'], true)
                        || (in_array('responded', (array)$cfg['if_status'], true) && (self::RANK[$status] ?? 0) >= self::RANK['responded']);
                    $branch = $hit ? $cfg['then'] : $cfg['else'];
                    if ($branch === 'stop') {
                        $pos = count($steps);
                    } elseif (str_starts_with($branch, 'goto:')) {
                        $pos = max(0, min(count($steps), (int)substr($branch, 5) - 1));
                    }
                    break;
                case 'set_status':
                    self::changeStatus($db, $tid, (int)$m['id'], (string)$cfg['status']);
                    break;
                case 'lead_status':
                    if ($m['lead_id']) {
                        $db->run("UPDATE leads SET status = ?, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ? AND status NOT IN ('converted')",
                            [$cfg['status'], utc_now(), $tid, $m['lead_id']]);
                    }
                    break;
                case 'notify':
                    if ($m['camp_owner']) {
                        Notifications::add($db, $tid, (int)$m['camp_owner'], mb_substr($m['camp_name'] . ': ' . $cfg['text'], 0, 255), '/campaigns/' . $m['campaign_id']);
                    }
                    break;
            }
        }
        $db->run('UPDATE campaign_members SET step_position = ?, next_step_at = ?, updated_at = ? WHERE id = ?', [$pos, $next, utc_now(), $m['id']]);
    }

    public static function person(Db $db, int $tid, array $m): ?array
    {
        if ($m['contact_id']) {
            return $db->one('SELECT c.id AS contact_id, NULL AS lead_id, c.first_name, c.last_name, c.email, c.email_consent, c.do_not_contact, co.name AS company
                FROM contacts c LEFT JOIN companies co ON co.tenant_id = c.tenant_id AND co.id = c.company_id WHERE c.tenant_id = ? AND c.id = ? AND c.deleted_at IS NULL', [$tid, $m['contact_id']]);
        }
        if ($m['lead_id']) {
            return $db->one("SELECT NULL AS contact_id, id AS lead_id, contact_name AS first_name, '' AS last_name, email, email_consent, 0 AS do_not_contact, company_name AS company
                FROM leads WHERE tenant_id = ? AND id = ? AND deleted_at IS NULL", [$tid, $m['lead_id']]);
        }
        return null;
    }

    public static function event(Db $db, int $tid, int $memberId, string $type, array $meta = []): void
    {
        $db->insert('campaign_events', ['tenant_id' => $tid, 'member_id' => $memberId, 'type' => $type,
            'meta' => $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null, 'created_at' => utc_now()]);
    }

    /** Status nur aufwärts fortschreiben (außer force), Ereignis + Scoring + Workflow. */
    /** Status, die Nutzer von Hand setzen dürfen (Web und API); alles andere ergibt sich aus Versand, Klick, Abmeldung, Konversion. */
    public const MANUAL_STATUS = ['responded', 'waitlisted', 'registered', 'attended', 'excluded', 'bounced'];

    /** Anmeldung zu einer Veranstaltung: bei voller Kapazität auf die Warteliste. */
    public static function register(Db $db, int $tid, int $memberId, ?int $actor = null, bool $manual = false): string
    {
        return $db->tx(function (Db $db) use ($tid, $memberId, $actor, $manual): string {
            // Kampagne sperren, dann sperrend zählen (MariaDB liest so den aktuellen Stand statt eines älteren Lesestands;
            // feste Reihenfolge Kampagne → Teilnehmer vermeidet Verklemmungen)
            $cid = (int)$db->value('SELECT campaign_id FROM campaign_members WHERE tenant_id = ? AND id = ?', [$tid, $memberId]);
            $cap = self::lock($db, $tid, $cid);
            $taken = $cap !== null ? self::taken($db, $tid, $cid, $memberId) : 0;
            $status = $cap !== null && $taken >= $cap ? 'waitlisted' : 'registered';
            self::setStatus($db, $tid, $memberId, $status, $manual || $actor !== null || $status === 'registered', $actor);
            return $status;
        });
    }

    /**
     * Statuswechsel von Hand, über Ablauf, Workflow oder API: „Angemeldet“ nur über die Kapazitätsprüfung,
     * wird ein Platz frei, rückt die Warteliste nach. Gibt den tatsächlich gesetzten Status zurück.
     */
    public static function changeStatus(Db $db, int $tid, int $memberId, string $to, ?int $actor = null): string
    {
        $m = $db->one('SELECT campaign_id, status FROM campaign_members WHERE tenant_id = ? AND id = ?', [$tid, $memberId]);
        if (!$m) {
            return $to;
        }
        $seat = ['registered', 'attended'];
        if ($to === 'registered' && !in_array($m['status'], $seat, true)) {
            $to = self::register($db, $tid, $memberId, $actor, true);
        } else {
            self::setStatus($db, $tid, $memberId, $to, true, $actor);
        }
        if (in_array($m['status'], $seat, true) && !in_array($to, $seat, true)) {
            self::promoteWaitlist($db, $tid, (int)$m['campaign_id'], $actor);
        }
        return $to;
    }

    private static function forUpdate(Db $db): string
    {
        return $db->driver === 'mysql' ? ' FOR UPDATE' : '';
    }

    /** Belegte Plätze (sperrend gezählt). */
    private static function taken(Db $db, int $tid, int $campaignId, int $exceptMember = 0): int
    {
        return (int)$db->value("SELECT COUNT(*) FROM campaign_members WHERE tenant_id = ? AND campaign_id = ? AND status IN ('registered','attended') AND id <> ?" . self::forUpdate($db),
            [$tid, $campaignId, $exceptMember]);
    }

    /** Zeilensperre auf die Kampagne innerhalb der laufenden Transaktion; liefert die aktuelle Kapazität (null = unbegrenzt). */
    private static function lock(Db $db, int $tid, int $campaignId): ?int
    {
        if ($db->driver !== 'mysql') {
            $db->run('UPDATE campaigns SET capacity = capacity WHERE tenant_id = ? AND id = ?', [$tid, $campaignId]);   // SQLite: Schreibsperre der Datenbank
        }
        $cap = $db->value('SELECT capacity FROM campaigns WHERE tenant_id = ? AND id = ?' . self::forUpdate($db), [$tid, $campaignId]);
        return $cap === null ? null : (int)$cap;
    }

    /** Freie Plätze an die Warteliste vergeben (in Reihenfolge der Anmeldung). Gibt die Zahl der Nachrücker zurück. */
    public static function promoteWaitlist(Db $db, int $tid, int $campaignId, ?int $actor = null): int
    {
        return $db->tx(function (Db $db) use ($tid, $campaignId, $actor): int {
            $cap = self::lock($db, $tid, $campaignId);
            $free = $cap === null ? PHP_INT_MAX : max(0, $cap - self::taken($db, $tid, $campaignId));
            $n = 0;
            foreach ($free > 0 ? $db->all("SELECT id FROM campaign_members WHERE tenant_id = ? AND campaign_id = ? AND status = 'waitlisted' ORDER BY responded_at, id LIMIT " . min($free, 10000) . self::forUpdate($db), [$tid, $campaignId]) : [] as $w) {
                self::setStatus($db, $tid, (int)$w['id'], 'registered', true, $actor);
                self::event($db, $tid, (int)$w['id'], 'waitlist_promoted');
                $n++;
            }
            return $n;
        });
    }

    /** Die Person hinter einem Teilnehmer liegt im Sichtbereich des Nutzers. */
    public static function memberVisible(\App\Authz\Authorizer $authz, int $tid, array $m): bool
    {
        foreach (['contact_id' => 'contact', 'lead_id' => 'lead'] as $col => $res) {
            if ($m[$col] && !$authz->can($res, 'read', ['id' => (int)$m[$col], 'tenant_id' => $tid])) {
                return false;
            }
        }
        return true;
    }

    /**
     * A/B-Auswertung je E-Mail-Schritt: Empfänger, Klickrate, Reaktionsrate je Variante.
     * @return list<array{step:int, variant:string, sent:int, clicked:int, responded:int}>
     */
    public static function abStats(Db $db, int $tid, int $campaignId): array
    {
        $rows = $db->all("SELECT o.step_position AS step, o.variant, COUNT(DISTINCT o.member_id) AS sent,
                COUNT(DISTINCT CASE WHEN m.status IN ('clicked','responded','registered','attended','converted') THEN o.member_id END) AS clicked,
                COUNT(DISTINCT CASE WHEN m.status IN ('responded','registered','attended','converted') THEN o.member_id END) AS responded
            FROM outbound_messages o JOIN campaign_members m ON m.tenant_id = o.tenant_id AND m.id = o.member_id
            WHERE o.tenant_id = ? AND o.campaign_id = ? AND o.variant IS NOT NULL AND o.status = 'sent'
            GROUP BY o.step_position, o.variant ORDER BY o.step_position, o.variant", [$tid, $campaignId]);
        return array_map(fn($r) => ['step' => (int)$r['step'], 'variant' => $r['variant'], 'sent' => (int)$r['sent'], 'clicked' => (int)$r['clicked'], 'responded' => (int)$r['responded']], $rows);
    }

    public static function setStatus(Db $db, int $tid, int $memberId, string $status, bool $force = false, ?int $actor = null): bool
    {
        $m = $db->one('SELECT * FROM campaign_members WHERE tenant_id = ? AND id = ?', [$tid, $memberId]);
        if (!$m || !isset(self::MEMBER_STATUS[$status])) {
            return false;
        }
        $up = (self::RANK[$status] ?? 99) > (self::RANK[$m['status']] ?? 99) || ($force && !in_array($m['status'], ['converted', 'unsubscribed'], true));
        if (!$up || $m['status'] === $status) {
            return false;
        }
        $now = utc_now();
        $responded = in_array($status, ['responded', 'waitlisted', 'registered', 'attended'], true) ? ($m['responded_at'] ?? $now) : $m['responded_at'];
        $db->run('UPDATE campaign_members SET status = ?, responded_at = ?, next_step_at = CASE WHEN ? IN (\'converted\',\'bounced\',\'unsubscribed\',\'excluded\') THEN NULL ELSE next_step_at END,
                  version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ?', [$status, $responded, $status, $now, $tid, $memberId]);
        self::event($db, $tid, $memberId, $status);
        if ($m['lead_id']) {
            Scoring::recomputeLead($db, $tid, (int)$m['lead_id']);
        }
        if ($m['contact_id']) {
            Scoring::recomputeContact($db, $tid, (int)$m['contact_id']);
        }
        if (in_array($status, ['responded', 'registered', 'attended'], true)) {
            Events::emit($db, $tid, $actor, 'campaign.member_responded', 'campaign_member', $memberId, ['to' => $status]);
        }
        return true;
    }

    public static function click(Db $db, int $tid, int $memberId, string $url): void
    {
        self::event($db, $tid, $memberId, 'click', ['url' => mb_substr($url, 0, 190)]);
        if (self::setStatus($db, $tid, $memberId, 'clicked')) {
            Events::emit($db, $tid, null, 'campaign.member_clicked', 'campaign_member', $memberId);
        }
    }

    public static function markConverted(Db $db, int $tid, int $campaignId, ?int $contactId, ?int $leadId, int $oppId): void
    {
        foreach (['contact_id' => $contactId, 'lead_id' => $leadId] as $col => $id) {
            if (!$id) {
                continue;
            }
            $mid = $db->value("SELECT id FROM campaign_members WHERE tenant_id = ? AND campaign_id = ? AND $col = ?", [$tid, $campaignId, $id]);
            if ($mid) {
                $db->run('UPDATE campaign_members SET converted_opportunity_id = ? WHERE tenant_id = ? AND id = ? AND converted_opportunity_id IS NULL', [$oppId, $tid, $mid]);
                self::setStatus($db, $tid, (int)$mid, 'converted');
            }
        }
    }

    /** Kennzahlen einer Kampagne (Trichter + Wirtschaftlichkeit). */
    /** @param array|null $oppScope Sichtbereich für Chancen [sql, params] mit Alias o (null = Systemsicht) */
    public static function stats(Db $db, int $tid, array $camp, ?array $oppScope = null): array
    {
        $cid = (int)$camp['id'];
        $by = [];
        foreach ($db->all('SELECT status, COUNT(*) AS n FROM campaign_members WHERE tenant_id = ? AND campaign_id = ? GROUP BY status', [$tid, $cid]) as $r) {
            $by[$r['status']] = (int)$r['n'];
        }
        $members = array_sum($by);
        $reached = 0;
        $responded = 0;
        foreach ($by as $st => $n) {
            if ($st !== 'planned' && isset(self::RANK[$st])) {
                $reached += $n;
            }
            if ((self::RANK[$st] ?? 0) >= self::RANK['responded']) {
                $responded += $n;
            }
        }
        $clicked = (int)$db->value("SELECT COUNT(DISTINCT e.member_id) FROM campaign_events e JOIN campaign_members m ON m.tenant_id = e.tenant_id AND m.id = e.member_id
            WHERE e.tenant_id = ? AND m.campaign_id = ? AND e.type = 'click'", [$tid, $cid]);
        $sent = (int)$db->value("SELECT COUNT(*) FROM outbound_messages WHERE tenant_id = ? AND campaign_id = ? AND status = 'sent'", [$tid, $cid]);
        $suppressed = (int)$db->value("SELECT COUNT(*) FROM outbound_messages WHERE tenant_id = ? AND campaign_id = ? AND status = 'suppressed'", [$tid, $cid]);
        $leads = (int)$db->value('SELECT COUNT(*) FROM leads WHERE tenant_id = ? AND campaign_id = ? AND deleted_at IS NULL', [$tid, $cid]);
        $ow = $oppScope ? ' AND ' . $oppScope[0] : '';
        $op = $oppScope ? $oppScope[1] : [];
        $opps = $db->one("SELECT COUNT(*) AS n, COALESCE(SUM(o.amount_cents),0) AS pipeline,
                COALESCE(SUM(CASE WHEN s.kind = 'won' THEN o.amount_cents ELSE 0 END),0) AS won,
                SUM(CASE WHEN s.kind = 'won' THEN 1 ELSE 0 END) AS won_n
            FROM opportunities o JOIN pipeline_stages s ON s.tenant_id = o.tenant_id AND s.id = o.stage_id
            WHERE o.tenant_id = ? AND o.campaign_id = ? AND o.deleted_at IS NULL$ow", [$tid, $cid, ...$op]);
        $cost = (int)$camp['actual_cost_cents'] ?: (int)$camp['budget_cents'];
        $won = (int)$opps['won'];
        // Konvertierte Teilnehmer ohne Lead (Kontakt direkt zur Chance) – ein überführter Lead ist schon in $leads enthalten
        $conv = (int)$db->value("SELECT COUNT(*) FROM campaign_members WHERE tenant_id = ? AND campaign_id = ? AND status = 'converted' AND lead_id IS NULL", [$tid, $cid]);
        return [
            'members' => $members, 'by_status' => $by, 'sent' => $sent, 'suppressed' => $suppressed, 'reached' => $reached,
            'clicked' => $clicked, 'responded' => $responded, 'unsubscribed' => $by['unsubscribed'] ?? 0,
            'leads' => $leads, 'opportunities' => (int)$opps['n'], 'pipeline_cents' => (int)$opps['pipeline'],
            'won_n' => (int)$opps['won_n'], 'won_cents' => $won, 'cost_cents' => $cost,
            'response_rate' => $members ? $responded / $members : null,
            'click_rate' => $sent ? $clicked / $sent : null,
            // nur über Mails mit eingeschalteter Messung (sonst wäre die Rate verfälscht)
            'open_rate' => ($tracked = (int)$db->value("SELECT COUNT(*) FROM outbound_messages WHERE tenant_id = ? AND campaign_id = ? AND status = 'sent' AND track_open = 1", [$tid, $cid]))
                ? (int)$db->value("SELECT COUNT(*) FROM outbound_messages WHERE tenant_id = ? AND campaign_id = ? AND status = 'sent' AND track_open = 1 AND opened_at IS NOT NULL", [$tid, $cid]) / $tracked : null,
            'cost_per_lead_cents' => ($leads + $conv) > 0 && $cost > 0 ? intdiv($cost, $leads + $conv) : null,
            'roi' => $cost > 0 && ($won > 0 || in_array($camp['status'], ['completed', 'cancelled'], true)) ? ($won - $cost) / $cost : null,
        ];
    }
}
