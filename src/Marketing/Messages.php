<?php
declare(strict_types=1);

namespace App\Marketing;

use App\Core\Db;
use App\Core\Mailer;
use App\Support\Settings;

/**
 * Ausgehende Nachrichten über eine Warteschlange.
 * Regeln (E-016): Testmandant versendet nie; Marketing nur mit Einwilligung „granted“ und ohne Sperrvermerk;
 * abgemeldete Adressen (suppressions) erhalten nichts; jede Marketing-Mail trägt einen Abmeldelink.
 */
final class Messages
{
    public const STATUS = ['queued' => 'Warteschlange', 'sent' => 'Versendet', 'suppressed' => 'Unterdrückt', 'failed' => 'Fehlgeschlagen'];

    /**
     * @param array $person contact_id, lead_id, first_name, last_name, email, email_consent, do_not_contact
     * @param array $opts marketing(bool), campaign_id, member_id, case_id, base_url
     * @return string Status (queued | suppressed: Grund)
     */
    public static function queueTemplate(Db $db, int $tid, array $tpl, array $person, array $opts = []): string
    {
        $vars = [
            'first_name' => $person['first_name'] ?? '', 'last_name' => $person['last_name'] ?? '', 'email' => $person['email'] ?? '',
            'company' => $person['company'] ?? '', 'tenant' => (string)$db->value('SELECT name FROM tenants WHERE id = ?', [$tid]),
        ];
        $render = static fn(string $s) => preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', fn($m) => (string)($vars[$m[1]] ?? ''), $s) ?? $s;
        return self::queue($db, $tid, [
            'to_email' => (string)($person['email'] ?? ''), 'subject' => $render($tpl['subject']), 'body' => $render($tpl['body']),
            'contact_id' => $person['contact_id'] ?? null, 'lead_id' => $person['lead_id'] ?? null,
            'campaign_id' => $opts['campaign_id'] ?? null, 'member_id' => $opts['member_id'] ?? null, 'case_id' => $opts['case_id'] ?? null,
        ], !empty($opts['marketing']), $person);
    }

    public static function queue(Db $db, int $tid, array $m, bool $marketing, array $person = []): string
    {
        $email = mb_strtolower(trim((string)$m['to_email']));
        $reason = null;
        if ((int)$db->value('SELECT is_demo FROM tenants WHERE id = ?', [$tid]) === 1) {
            $reason = 'Testmandant – kein Versand';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $reason = 'keine gültige E-Mail-Adresse';
        } elseif ($marketing && $db->value('SELECT 1 FROM suppressions WHERE tenant_id = ? AND email_hash = ?', [$tid, hash('sha256', $email)])) {
            $reason = 'Adresse hat sich abgemeldet';
        } elseif ($marketing && (($person['email_consent'] ?? 'unknown') !== 'granted' || !empty($person['do_not_contact']))) {
            $reason = 'keine Einwilligung für Werbung';
        }
        $token = bin2hex(random_bytes(16));
        $body = (string)$m['body'];
        $links = [];
        if ($marketing && $reason === null) {
            if (Settings::get($db, $tid, 'click_tracking') === '1') {
                $body = preg_replace_callback('#https?://[^\s<>"\']+#', function ($mm) use (&$links, $token) {
                    $links[] = $mm[0];
                    return '{{base}}/r/' . $token . '/' . (count($links) - 1);
                }, $body) ?? $body;
            }
            $body .= "\n\n--\nSie erhalten diese Nachricht, weil Sie zugestimmt haben. Abmelden: {{base}}/u/$token";
        }
        $db->insert('outbound_messages', [
            'tenant_id' => $tid, 'campaign_id' => $m['campaign_id'] ?? null, 'member_id' => $m['member_id'] ?? null,
            'case_id' => $m['case_id'] ?? null, 'contact_id' => $m['contact_id'] ?? null, 'lead_id' => $m['lead_id'] ?? null,
            'to_email' => mb_substr($email, 0, 190), 'subject' => mb_substr((string)$m['subject'], 0, 190), 'body' => $body,
            'links' => $links ? json_encode($links) : null, 'status' => $reason ? 'suppressed' : 'queued', 'reason' => $reason,
            'token' => $token, 'created_at' => utc_now(),
        ]);
        return $reason ? 'unterdrückt: ' . $reason : 'in Warteschlange';
    }

    /** Versand der Warteschlange (Konsole: tick / mail:dispatch). */
    public static function dispatch(Db $db, Mailer $mailer, string $baseUrl, int $limit = 100): array
    {
        $stats = ['sent' => 0, 'failed' => 0];
        foreach ($db->all("SELECT m.*, t.is_demo, t.status AS tenant_status FROM outbound_messages m JOIN tenants t ON t.id = m.tenant_id
                           WHERE m.status = 'queued' ORDER BY m.id LIMIT $limit") as $m) {
            if ((int)$m['is_demo'] === 1 || !in_array($m['tenant_status'], ['active', 'trial'], true)) {
                $db->run("UPDATE outbound_messages SET status = 'suppressed', reason = 'Mandant versendet nicht' WHERE id = ?", [$m['id']]);
                continue;
            }
            $claimed = $db->run("UPDATE outbound_messages SET status = 'sending' WHERE id = ? AND status = 'queued'", [$m['id']])->rowCount();
            if (!$claimed) {
                continue;
            }
            $body = str_replace('{{base}}', rtrim($baseUrl, '/'), $m['body']);
            try {
                $res = $mailer->send($m['to_email'], $m['subject'], $body);
                if (!$res['accepted']) {
                    throw new \RuntimeException($res['info']);
                }
                $db->run("UPDATE outbound_messages SET status = 'sent', sent_at = ? WHERE id = ?", [utc_now(), $m['id']]);
                if ($m['member_id']) {
                    $db->run("UPDATE campaign_members SET status = 'sent', updated_at = ? WHERE tenant_id = ? AND id = ? AND status = 'planned'", [utc_now(), $m['tenant_id'], $m['member_id']]);
                    Campaigns::event($db, (int)$m['tenant_id'], (int)$m['member_id'], 'sent', ['message' => (int)$m['id']]);
                }
                $stats['sent']++;
            } catch (\Throwable $e) {
                $db->run("UPDATE outbound_messages SET status = 'failed', reason = ? WHERE id = ?", [mb_substr($e->getMessage(), 0, 190), $m['id']]);
                $stats['failed']++;
            }
        }
        return $stats;
    }

    /** Öffentlicher Klick-Link /r/{token}/{n}: nur Ziele aus der Nachricht selbst (kein offener Redirect). */
    public static function click(Db $db, string $token, int $n): ?string
    {
        $m = $db->one('SELECT * FROM outbound_messages WHERE token = ?', [$token]);
        $links = $m ? (json_decode((string)$m['links'], true) ?: []) : [];
        $url = $links[$n] ?? null;
        if (!$url || !preg_match('#^https?://#', $url)) {
            return null;
        }
        if ($m['member_id']) {
            Campaigns::click($db, (int)$m['tenant_id'], (int)$m['member_id'], $url);
        }
        return $url;
    }

    /** Abmeldung über Token aus einer Marketing-Mail: Sperrliste + Einwilligung widerrufen. */
    public static function unsubscribe(Db $db, string $token): bool
    {
        $m = $db->one('SELECT * FROM outbound_messages WHERE token = ?', [$token]);
        if (!$m) {
            return false;
        }
        $tid = (int)$m['tenant_id'];
        $hash = hash('sha256', mb_strtolower($m['to_email']));
        if (!$db->value('SELECT 1 FROM suppressions WHERE tenant_id = ? AND email_hash = ?', [$tid, $hash])) {
            $db->insert('suppressions', ['tenant_id' => $tid, 'email_hash' => $hash, 'reason' => 'unsubscribe', 'created_at' => utc_now()]);
        }
        Consent::set($db, $tid, $m['contact_id'] ? (int)$m['contact_id'] : null, $m['lead_id'] ? (int)$m['lead_id'] : null, 'revoked', 'Abmeldelink', null);
        if ($m['member_id']) {
            $db->run("UPDATE campaign_members SET status = 'unsubscribed', next_step_at = NULL, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ?", [utc_now(), $tid, $m['member_id']]);
            Campaigns::event($db, $tid, (int)$m['member_id'], 'unsubscribed');
        }
        return true;
    }
}
