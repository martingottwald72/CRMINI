<?php
declare(strict_types=1);

namespace App\Marketing;

use App\Authz\Authorizer;
use App\Core\Db;
use App\Support\Attachments;
use App\Support\Notifications;

/**
 * Newsletter (E-035): Verteiler (Kontaktpool), Empfängerermittlung, geplanter Versand über „tick“, Abmeldung je Verteiler.
 * Versand immer über die Warteschlange (Messages::queue): Einwilligung, Sperrliste, Testmandant und Abmeldelink gelten unverändert.
 */
final class Newsletters
{
    public const STATUS = ['draft' => 'Entwurf', 'scheduled' => 'Geplant', 'sending' => 'Wird versendet', 'sent' => 'Versendet', 'cancelled' => 'Abgebrochen'];
    public const EDITABLE = ['draft', 'scheduled'];
    /** Summe der Anhänge (ohne eingebettete Bilder) – größere Mails lehnen viele Empfangsserver ab. */
    public const MAX_ATTACH_BYTES = 10_000_000;
    public const IMAGE_MIME = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    /** Verteiler-IDs eines Newsletters. */
    public static function listIds(Db $db, int $tid, int $newsletterId): array
    {
        return array_map('intval', array_column($db->all('SELECT l.list_id FROM newsletter_lists l JOIN mailing_lists ml ON ml.tenant_id = l.tenant_id AND ml.id = l.list_id
            WHERE l.tenant_id = ? AND l.newsletter_id = ? AND ml.deleted_at IS NULL', [$tid, $newsletterId]), 'list_id'));
    }

    /**
     * Kontakte der Verteiler (von Hand aufgenommen + Treffer der verknüpften Zielgruppe), ohne Abmeldungen vom Verteiler,
     * eingeschränkt auf einen Sichtbereich (Alias x auf contacts). Eine Adresse kommt nur einmal vor.
     * @return list<array> contact_id, first_name, last_name, email, email_consent, do_not_contact, company
     */
    public static function recipients(Db $db, int $tid, array $listIds, array $scope): array
    {
        if (!$listIds) {
            return [];
        }
        $in = Db::placeholders(count($listIds));
        $ids = array_map('intval', array_column($db->all("SELECT DISTINCT contact_id FROM mailing_list_members WHERE tenant_id = ? AND list_id IN ($in) AND unsubscribed_at IS NULL",
            [$tid, ...$listIds]), 'contact_id'));
        // Abmeldung vom Verteiler gilt auch gegenüber der dynamischen Zielgruppe
        $optedOut = [];
        foreach ($db->all("SELECT list_id, contact_id FROM mailing_list_members WHERE tenant_id = ? AND list_id IN ($in) AND unsubscribed_at IS NOT NULL", [$tid, ...$listIds]) as $r) {
            $optedOut[(int)$r['list_id']][(int)$r['contact_id']] = true;
        }
        foreach ($db->all("SELECT s.*, ml.id AS list_id FROM mailing_lists ml JOIN segments s ON s.tenant_id = ml.tenant_id AND s.id = ml.segment_id
                           WHERE ml.tenant_id = ? AND ml.id IN ($in) AND ml.deleted_at IS NULL AND s.entity = 'contact'", [$tid, ...$listIds]) as $seg) {
            $listId = (int)$seg['list_id'];
            foreach (Segments::ids($db, $tid, $seg, null, 50000) as $cid) {
                if (!isset($optedOut[$listId][$cid])) {
                    $ids[] = $cid;
                }
            }
        }
        $ids = array_values(array_unique($ids));
        $out = [];
        $seen = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $rows = $db->all('SELECT x.id AS contact_id, NULL AS lead_id, x.first_name, x.last_name, x.email, x.email_consent, x.do_not_contact, co.name AS company
                FROM contacts x LEFT JOIN companies co ON co.tenant_id = x.tenant_id AND co.id = x.company_id
                WHERE ' . $scope[0] . ' AND x.id IN (' . Db::placeholders(count($chunk)) . ') ORDER BY x.id', [...$scope[1], ...$chunk]);
            foreach ($rows as $r) {
                $key = mb_strtolower(trim((string)$r['email']));
                if ($key === '' || isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $out[] = $r;
            }
        }
        return $out;
    }

    /** Wie viele Empfänger erreichbar sind (gültige Adresse, Einwilligung, keine Sperre). */
    public static function reach(Db $db, int $tid, array $recipients): array
    {
        $ok = 0;
        $hashes = [];
        foreach ($recipients as $r) {
            $hashes[] = hash('sha256', mb_strtolower(trim((string)$r['email'])));
        }
        $blocked = [];
        foreach (array_chunk($hashes, 500) as $chunk) {
            foreach ($db->all('SELECT email_hash FROM suppressions WHERE tenant_id = ? AND email_hash IN (' . Db::placeholders(count($chunk)) . ')', [$tid, ...$chunk]) as $s) {
                $blocked[$s['email_hash']] = true;
            }
        }
        foreach ($recipients as $i => $r) {
            if (filter_var(trim((string)$r['email']), FILTER_VALIDATE_EMAIL) && $r['email_consent'] === 'granted' && !(int)$r['do_not_contact'] && !isset($blocked[$hashes[$i]])) {
                $ok++;
            }
        }
        return ['total' => count($recipients), 'reachable' => $ok];
    }

    /** Platzhalterwerte einer Person. */
    public static function vars(Db $db, int $tid, array $person): array
    {
        return ['first_name' => (string)($person['first_name'] ?? ''), 'last_name' => (string)($person['last_name'] ?? ''), 'email' => (string)($person['email'] ?? ''),
            'company' => (string)($person['company'] ?? ''), 'tenant' => (string)$db->value('SELECT name FROM tenants WHERE id = ?', [$tid])];
    }

    /** Fertige Mail (Betreff, Text, HTML-Dokument) für eine Person; eigene Bilder mit Platzhalter {{base}}. */
    public static function compose(Db $db, int $tid, array $nl, array $person): array
    {
        $vars = self::vars($db, $tid, $person);
        $inner = NewsletterHtml::render((string)$nl['body_html'], $vars);
        $subject = NewsletterHtml::renderText((string)$nl['subject'], $vars);
        $doc = NewsletterHtml::document($inner, $subject, NewsletterHtml::renderText((string)($nl['preheader'] ?? ''), $vars), $vars['tenant']);
        $doc = str_replace('src="/nl/bild/', 'src="{{base}}/nl/bild/', $doc);
        return ['subject' => $subject, 'text' => NewsletterHtml::toText($inner), 'html' => $doc];
    }

    /** Fällige Newsletter in die Warteschlange stellen und abgeschlossene Versände beenden (tick). */
    public static function processDue(Db $db, int $limit = 5): array
    {
        $out = ['started' => 0, 'queued' => 0, 'finished' => 0];
        foreach ($db->all("SELECT n.* FROM newsletters n JOIN tenants t ON t.id = n.tenant_id AND t.status IN ('active','trial')
                           WHERE n.status = 'scheduled' AND n.scheduled_at <= ? AND n.deleted_at IS NULL ORDER BY n.scheduled_at LIMIT $limit", [utc_now()]) as $nl) {
            $out['queued'] += self::start($db, $nl);
            $out['started']++;
        }
        foreach ($db->all("SELECT n.id, n.tenant_id, n.name, n.owner_user_id, n.scheduled_by_user_id FROM newsletters n
                           WHERE n.status = 'sending' AND NOT EXISTS (SELECT 1 FROM outbound_messages m WHERE m.tenant_id = n.tenant_id AND m.newsletter_id = n.id AND m.status IN ('queued','sending'))") as $nl) {
            if ($db->run("UPDATE newsletters SET status = 'sent', finished_at = ?, version = version + 1, updated_at = ? WHERE id = ? AND status = 'sending'", [utc_now(), utc_now(), $nl['id']])->rowCount()) {
                $out['finished']++;
                if ($uid = (int)($nl['scheduled_by_user_id'] ?: $nl['owner_user_id'])) {
                    Notifications::add($db, (int)$nl['tenant_id'], $uid, 'Newsletter „' . $nl['name'] . '“ ist versendet.', '/newsletters/' . $nl['id']);
                }
            }
        }
        return $out;
    }

    /** Versand beginnen: Empfänger im Sichtbereich der planenden Person ermitteln und einreihen. */
    private static function start(Db $db, array $nl): int
    {
        $tid = (int)$nl['tenant_id'];
        if (!$db->run("UPDATE newsletters SET status = 'sending', started_at = ?, version = version + 1, updated_at = ? WHERE id = ? AND status = 'scheduled'",
            [utc_now(), utc_now(), $nl['id']])->rowCount()) {
            return 0;   // bereits von einem anderen Lauf übernommen
        }
        $uid = (int)$nl['scheduled_by_user_id'];
        $mid = $uid ? $db->value("SELECT id FROM memberships WHERE tenant_id = ? AND user_id = ? AND status = 'active'", [$tid, $uid]) : null;
        $authz = $mid ? new Authorizer($db, $tid, $uid, (int)$mid) : null;
        if (!$authz || !$authz->has('marketing.send') || !$authz->scope('contact', 'read')) {
            // Planende Person hat keine Versandberechtigung mehr → zurück in den Entwurf, Hinweis an die Verantwortlichen
            $db->run("UPDATE newsletters SET status = 'draft', scheduled_at = NULL, started_at = NULL, version = version + 1, updated_at = ? WHERE id = ?", [utc_now(), $nl['id']]);
            if ($nl['owner_user_id']) {
                Notifications::add($db, $tid, (int)$nl['owner_user_id'], 'Newsletter „' . $nl['name'] . '“ nicht versendet: Die planende Person hat keine Versandberechtigung mehr.', '/newsletters/' . $nl['id']);
            }
            return 0;
        }
        $urls = NewsletterHtml::urls((string)$nl['body_html']);
        $n = 0;
        $people = self::recipients($db, $tid, self::listIds($db, $tid, (int)$nl['id']), $authz->scopeSql('contact', 'read', 'x'));
        foreach ($people as $p) {
            $mail = self::compose($db, $tid, $nl, $p);
            Messages::queue($db, $tid, ['template_urls' => $urls, 'to_email' => (string)$p['email'], 'subject' => $mail['subject'], 'body' => $mail['text'],
                'body_html' => $mail['html'], 'contact_id' => (int)$p['contact_id'], 'newsletter_id' => (int)$nl['id']], true, $p);
            $n++;
        }
        $db->run('UPDATE newsletters SET recipients = ? WHERE id = ?', [$n, $nl['id']]);
        return $n;
    }

    /** Versand abbrechen: noch wartende Nachrichten werden nicht mehr verschickt. */
    public static function cancel(Db $db, int $tid, int $newsletterId): int
    {
        $db->run("UPDATE newsletters SET status = 'cancelled', finished_at = ?, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ? AND status IN ('scheduled','sending')",
            [utc_now(), utc_now(), $tid, $newsletterId]);
        return $db->run("UPDATE outbound_messages SET status = 'suppressed', reason = 'Versand abgebrochen' WHERE tenant_id = ? AND newsletter_id = ? AND status = 'queued'",
            [$tid, $newsletterId])->rowCount();
    }

    /** Kennzahlen eines Newsletters. */
    public static function stats(Db $db, int $tid, int $newsletterId): array
    {
        $r = $db->one("SELECT COUNT(*) AS total,
                SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) AS sent,
                SUM(CASE WHEN status IN ('queued','sending') THEN 1 ELSE 0 END) AS waiting,
                SUM(CASE WHEN status = 'suppressed' THEN 1 ELSE 0 END) AS suppressed,
                SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS failed,
                SUM(CASE WHEN status = 'sent' AND track_open = 1 THEN 1 ELSE 0 END) AS tracked,
                SUM(CASE WHEN opened_at IS NOT NULL THEN 1 ELSE 0 END) AS opened,
                SUM(CASE WHEN clicked_at IS NOT NULL THEN 1 ELSE 0 END) AS clicked,
                SUM(CASE WHEN unsubscribed_at IS NOT NULL THEN 1 ELSE 0 END) AS unsubscribed
            FROM outbound_messages WHERE tenant_id = ? AND newsletter_id = ?", [$tid, $newsletterId]) ?? [];
        $r = array_map('intval', $r);
        $r['open_rate'] = $r['tracked'] ? $r['opened'] / $r['tracked'] : null;
        $r['click_rate'] = $r['sent'] ? $r['clicked'] / $r['sent'] : null;
        return $r;
    }

    /** Dateien eines Newsletters (ohne gelöschte). */
    public static function files(Db $db, int $tid, int $newsletterId): array
    {
        return $db->all("SELECT * FROM attachments WHERE tenant_id = ? AND resource = 'newsletter' AND record_id = ? AND deleted_at IS NULL ORDER BY id", [$tid, $newsletterId]);
    }

    /**
     * Anhänge für den Versand: alle Dateien außer den im Text eingebetteten Bildern.
     * @return list<array{0:string,1:string,2:string}> [Name, Typ, Pfad]
     */
    public static function attachmentFiles(Db $db, string $storage, int $tid, int $newsletterId): array
    {
        $html = (string)$db->value('SELECT body_html FROM newsletters WHERE tenant_id = ? AND id = ?', [$tid, $newsletterId]);
        $inline = array_flip(NewsletterHtml::imageKeys($html));
        $out = [];
        foreach (self::files($db, $tid, $newsletterId) as $f) {
            if (!isset($inline[$f['storage_key']])) {
                $out[] = [$f['filename'], $f['mime'], rtrim($storage, '/') . '/files/' . $tid . '/' . $f['storage_key']];
            }
        }
        return $out;
    }

    /** Abmeldung nur von den Verteilern dieses Newsletters (Einwilligung für andere Werbung bleibt). */
    public static function unsubscribeLists(Db $db, string $token): ?array
    {
        $m = $db->one('SELECT * FROM outbound_messages WHERE token = ? AND newsletter_id IS NOT NULL AND contact_id IS NOT NULL', [$token]);
        if (!$m) {
            return null;
        }
        $tid = (int)$m['tenant_id'];
        $now = utc_now();
        $names = [];
        foreach (self::listIds($db, $tid, (int)$m['newsletter_id']) as $lid) {
            $db->run('UPDATE mailing_list_members SET unsubscribed_at = ? WHERE tenant_id = ? AND list_id = ? AND contact_id = ? AND unsubscribed_at IS NULL', [$now, $tid, $lid, $m['contact_id']]);
            if (!$db->value('SELECT 1 FROM mailing_list_members WHERE tenant_id = ? AND list_id = ? AND contact_id = ?', [$tid, $lid, $m['contact_id']])) {
                // über die Zielgruppe aufgenommen: Abmeldung als Eintrag festhalten
                $db->insert('mailing_list_members', ['tenant_id' => $tid, 'list_id' => $lid, 'contact_id' => (int)$m['contact_id'], 'unsubscribed_at' => $now, 'created_at' => $now]);
            }
            $names[] = (string)$db->value('SELECT name FROM mailing_lists WHERE tenant_id = ? AND id = ?', [$tid, $lid]);
        }
        $db->run('UPDATE outbound_messages SET unsubscribed_at = ? WHERE id = ? AND unsubscribed_at IS NULL', [$now, $m['id']]);
        $db->insert('consent_log', ['tenant_id' => $tid, 'contact_id' => (int)$m['contact_id'], 'lead_id' => null, 'channel' => 'email',
            'action' => 'list_optout', 'source' => mb_substr('Abmeldung vom Verteiler: ' . implode(', ', $names), 0, 120), 'actor_user_id' => null, 'created_at' => $now]);
        return $names;
    }

    /** Verteilernamen zu einer Nachricht (für die Abmeldeseite). */
    public static function listNamesForToken(Db $db, string $token): array
    {
        $m = $db->one('SELECT tenant_id, newsletter_id, contact_id FROM outbound_messages WHERE token = ? AND newsletter_id IS NOT NULL', [$token]);
        if (!$m || !$m['contact_id']) {
            return [];
        }
        $ids = self::listIds($db, (int)$m['tenant_id'], (int)$m['newsletter_id']);
        return $ids ? array_column($db->all('SELECT name FROM mailing_lists WHERE tenant_id = ? AND id IN (' . Db::placeholders(count($ids)) . ') ORDER BY name',
            [(int)$m['tenant_id'], ...$ids]), 'name') : [];
    }

    /** Läuft der Cronjob? (Herzschlag von tick jünger als 30 Minuten) */
    public static function cronAlive(string $storage): bool
    {
        $f = rtrim($storage, '/') . '/ops-heartbeat.txt';
        return is_file($f) && (int)filemtime($f) > time() - 1800;
    }
}
