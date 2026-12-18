<?php
declare(strict_types=1);

namespace App\Marketing;

use App\Core\Db;
use App\Core\Mailer;
use App\Support\Settings;
use App\Support\Snippets;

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
        preg_match_all('#https?://[^\s<>"\'{}]+#', (string)$tpl['body'], $tm);
        return self::queue($db, $tid, [
            'template_urls' => $tm[0],
            'to_email' => (string)($person['email'] ?? ''), 'subject' => $render($tpl['subject']), 'body' => $render($tpl['body']),
            'contact_id' => $person['contact_id'] ?? null, 'lead_id' => $person['lead_id'] ?? null,
            'campaign_id' => $opts['campaign_id'] ?? null, 'member_id' => $opts['member_id'] ?? null, 'case_id' => $opts['case_id'] ?? null,
            'variant' => $opts['variant'] ?? null, 'step_position' => $opts['step_position'] ?? null,
        ], !empty($opts['marketing']), $person);
    }

    /** @param int|null $id erhält die Nummer der eingereihten Nachricht */
    public static function queue(Db $db, int $tid, array $m, bool $marketing, array $person = [], ?int &$id = null): string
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
        $html = isset($m['body_html']) ? (string)$m['body_html'] : null;
        // Textbausteine „automatisch anhängen“ (E-036): passend zu Kanal, Bereich und Datum; vor Ticket-Link und Abmeldelink,
        // in Text- und HTML-Fassung (Mail-Editor, E-038)
        if (($m['snippets'] ?? true) !== false) {
            [$channel, $area] = Snippets::context($db, $tid, $m, $marketing);
            $appendix = Snippets::appendix($db, $tid, $channel, $area, Snippets::vars($db, $tid, $m, $person));
            $body = Snippets::attach($body, $appendix);
            if ($html !== null && $html !== '') {
                $html = Snippets::attachHtml($html, $appendix);
            }
        }
        $links = [];
        if ($marketing && $reason === null) {
            if (Settings::get($db, $tid, 'click_tracking') === '1') {
                // Nur Links aus der Vorlage selbst – nie Adressen, die über Platzhalter (z. B. Formulareingaben) in den Text gelangen
                $allowed = $m['template_urls'] ?? [];
                $track = static function (string $url) use (&$links, $token): string {
                    $i = array_search($url, $links, true);
                    if ($i === false) {
                        $links[] = $url;
                        $i = count($links) - 1;
                    }
                    return '{{base}}/r/' . $token . '/' . $i;
                };
                $body = preg_replace_callback('#https?://[^\s<>"\']+#', fn($mm) => in_array($mm[0], $allowed, true) ? $track($mm[0]) : $mm[0], $body) ?? $body;
                if ($html !== null) {
                    $html = preg_replace_callback('#href="(https?://[^"]+)"#', function ($mm) use ($allowed, $track) {
                        $url = html_entity_decode($mm[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                        return in_array($url, $allowed, true) ? 'href="' . htmlspecialchars($track($url), ENT_QUOTES, 'UTF-8') . '"' : $mm[0];
                    }, $html) ?? $html;
                }
            }
            $body .= "\n\n--\nSie erhalten diese Nachricht, weil Sie zugestimmt haben. Abmelden: {{base}}/u/$token";
            if ($html !== null) {
                $foot = '<p style="margin:16px 0 0">Sie erhalten diese Nachricht, weil Sie zugestimmt haben. <a style="color:#667085" href="{{base}}/u/' . $token . '">Abmelden</a></p>';
                $html = str_contains($html, '<!--footer-->') ? str_replace('<!--footer-->', $foot, $html) : $html . $foot;
            }
            $trackOpen = Settings::get($db, $tid, 'open_tracking') === '1';   // E-026: nur auf Wunsch des Mandanten
        }
        $id = $db->insert('outbound_messages', [
            'tenant_id' => $tid, 'campaign_id' => $m['campaign_id'] ?? null, 'member_id' => $m['member_id'] ?? null, 'newsletter_id' => $m['newsletter_id'] ?? null,
            'case_id' => $m['case_id'] ?? null, 'contact_id' => $m['contact_id'] ?? null, 'lead_id' => $m['lead_id'] ?? null,
            'to_email' => mb_substr($email, 0, 190), 'subject' => mb_substr((string)$m['subject'], 0, 190), 'body' => $body, 'body_html' => $reason ? null : $html,
            'links' => $links ? json_encode($links) : null, 'is_marketing' => (int)$marketing, 'status' => $reason ? 'suppressed' : 'queued', 'reason' => $reason,
            'variant' => $m['variant'] ?? null, 'step_position' => $m['step_position'] ?? null, 'invoice_id' => $m['invoice_id'] ?? null,
            'track_open' => (int)!empty($trackOpen), 'token' => $token, 'created_at' => utc_now(),
            'mailbox_id' => $m['mailbox_id'] ?? null, 'message_id' => $m['message_id'] ?? null, 'in_reply_to' => $m['in_reply_to'] ?? null,
            'is_human' => (int)!empty($m['is_human']),
        ]);
        // Dateianhänge (E-038): nur Dateien desselben Mandanten; der Aufrufer hat die Sichtbarkeit am Datensatz geprüft
        foreach (array_unique(array_map('intval', $m['attachment_ids'] ?? [])) as $aid) {
            if ($aid > 0 && $db->value('SELECT 1 FROM attachments WHERE tenant_id = ? AND id = ? AND deleted_at IS NULL', [$tid, $aid])) {
                $db->insert('outbound_attachments', ['tenant_id' => $tid, 'message_id' => $id, 'attachment_id' => $aid]);
            }
        }
        return $reason ? 'unterdrückt: ' . $reason : 'in Warteschlange';
    }

    /**
     * Versand der Warteschlange (Konsole: tick / mail:dispatch).
     * Mit $onlyId wird genau diese Nachricht versendet (z. B. Opt-In-Bestätigung direkt beim Absenden, ohne auf den Cronjob zu warten).
     */
    public static function dispatch(Db $db, Mailer $mailer, string $baseUrl, int $limit = 100, ?int $onlyId = null, ?string $storage = null): array
    {
        $stats = ['sent' => 0, 'failed' => 0];
        $files = [];   // Anhänge je Newsletter (einmal je Durchlauf ermittelt)
        $storage ??= $mailer->storage();
        // Werbe-Mails pausierter Kampagnen bleiben in der Warteschlange und gehen erst nach dem Fortsetzen hinaus.
        foreach ($db->all("SELECT m.*, t.is_demo, t.status AS tenant_status, c.status AS campaign_status, c.deleted_at AS campaign_deleted FROM outbound_messages m
                           JOIN tenants t ON t.id = m.tenant_id
                           LEFT JOIN campaigns c ON c.tenant_id = m.tenant_id AND c.id = m.campaign_id
                           WHERE m.status = 'queued' AND (m.is_marketing = 0 OR c.id IS NULL OR c.status <> 'paused' OR c.deleted_at IS NOT NULL)"
                           . ($onlyId !== null ? ' AND m.id = ?' : '') . " ORDER BY m.id LIMIT $limit", $onlyId !== null ? [$onlyId] : []) as $m) {
            if ((int)$m['is_demo'] === 1 || !in_array($m['tenant_status'], ['active', 'trial'], true)) {
                $db->run("UPDATE outbound_messages SET status = 'suppressed', reason = 'Mandant versendet nicht' WHERE id = ?", [$m['id']]);
                continue;
            }
            if ((int)$m['is_marketing'] === 1 && ($m['campaign_deleted'] || in_array($m['campaign_status'], ['completed', 'cancelled'], true))) {
                $db->run("UPDATE outbound_messages SET status = 'suppressed', reason = 'Kampagne beendet' WHERE id = ? AND status = 'queued'", [$m['id']]);
                continue;
            }
            if ((int)$m['is_marketing'] === 1 && ($why = self::marketingBlock($db, $m))) {
                // Zwischen Einreihen und Versand abgemeldet / Einwilligung widerrufen → nicht senden
                $db->run("UPDATE outbound_messages SET status = 'suppressed', reason = ? WHERE id = ? AND status = 'queued'", [$why, $m['id']]);
                continue;
            }
            $claimed = $db->run("UPDATE outbound_messages SET status = 'sending' WHERE id = ? AND status = 'queued'", [$m['id']])->rowCount();
            if (!$claimed) {
                continue;
            }
            $base = rtrim($baseUrl, '/');
            $body = str_replace('{{base}}', $base, $m['body']);
            $pixel = $base . '/o/' . $m['token'] . '.gif';
            try {
                $opts = ['message_id' => $m['message_id'], 'in_reply_to' => $m['in_reply_to'], 'auto' => (int)$m['is_human'] !== 1];
                if ($m['mailbox_id']) {
                    $opts = \App\Service\Mailboxes::senderOptions($db, $mailer, (int)$m['tenant_id'], (int)$m['mailbox_id']) + $opts;
                }
                if ((int)$m['is_marketing'] === 1) {
                    // RFC 2369/8058: Abmelden direkt im Postfach (Ein-Klick, E-037)
                    $opts['headers'] = ['List-Unsubscribe: <' . $base . '/u/' . $m['token'] . '/1click>', 'List-Unsubscribe-Post: List-Unsubscribe=One-Click'];
                }
                $opts['attachments'] = self::files($db, $mailer, $m);
                if ($m['newsletter_id']) {
                    $opts['attachments'] = array_merge($opts['attachments'],
                        $files[(int)$m['newsletter_id']] ??= Newsletters::attachmentFiles($db, $storage, (int)$m['tenant_id'], (int)$m['newsletter_id']));
                }
                if ($m['invoice_id']) {
                    // Rechnungsversand (E-039): Anhang aus der festgeschriebenen Rechnung (Prüfsumme geprüft)
                    $inv = \App\Billing\Invoices::attachments($db, (int)$m['tenant_id'], (int)$m['invoice_id']);
                    if (!$inv) {
                        throw new \RuntimeException('Rechnung nicht gefunden');
                    }
                    foreach ($inv as $f) {
                        $opts['attachments'][] = ['name' => $f['name'], 'mime' => $f['mime'], 'data' => $f['data']];
                    }
                }
                if (($m['body_html'] ?? null) !== null && $m['body_html'] !== '') {
                    // Editor-Inhalt (E-038): bereinigtes HTML; ein Ausschnitt bekommt den schlichten Mailrahmen, ein Newsletter-Dokument geht unverändert
                    $html = str_replace('{{base}}', $base, (string)$m['body_html']);
                    $html = str_starts_with($html, '<!DOCTYPE') ? $html : \App\Support\RichText::simpleDocument($html);
                    if ((int)$m['track_open'] === 1) {
                        $html = str_replace('</body>', '<img src="' . htmlspecialchars($pixel, ENT_QUOTES, 'UTF-8') . '" width="1" height="1" alt="" style="display:block;border:0"></body>', $html);
                    }
                } else {
                    $html = (int)$m['track_open'] === 1 ? self::html($body, $pixel) : null;
                }
                $res = $mailer->send($m['to_email'], $m['subject'], $body, $html, $opts);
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

    /** Anhänge einer Nachricht aus der Dateiablage (storage/files/<Mandant>/<Schlüssel>). */
    private static function files(Db $db, Mailer $mailer, array $m): array
    {
        $out = [];
        foreach ($db->all('SELECT a.filename, a.mime, a.storage_key FROM outbound_attachments oa JOIN attachments a ON a.tenant_id = oa.tenant_id AND a.id = oa.attachment_id
                           WHERE oa.tenant_id = ? AND oa.message_id = ? AND a.deleted_at IS NULL ORDER BY oa.id', [$m['tenant_id'], $m['id']]) as $a) {
            $out[] = ['name' => $a['filename'], 'mime' => $a['mime'], 'path' => $mailer->storage() . '/files/' . (int)$m['tenant_id'] . '/' . $a['storage_key']];
        }
        return $out;
    }

    /** Prüfung unmittelbar vor dem Versand einer Werbe-Mail. */
    private static function marketingBlock(Db $db, array $m): ?string
    {
        $tid = (int)$m['tenant_id'];
        if ($db->value('SELECT 1 FROM suppressions WHERE tenant_id = ? AND email_hash = ?', [$tid, hash('sha256', mb_strtolower($m['to_email']))])) {
            return 'Adresse hat sich abgemeldet';
        }
        if ($m['contact_id']) {
            $c = $db->one('SELECT email_consent, do_not_contact, deleted_at FROM contacts WHERE tenant_id = ? AND id = ?', [$tid, $m['contact_id']]);
            if (!$c || $c['deleted_at'] || $c['email_consent'] !== 'granted' || (int)$c['do_not_contact'] === 1) {
                return 'keine Einwilligung für Werbung';
            }
        }
        if ($m['lead_id'] && $db->value('SELECT email_consent FROM leads WHERE tenant_id = ? AND id = ?', [$tid, $m['lead_id']]) !== 'granted') {
            return 'keine Einwilligung für Werbung';
        }
        return null;
    }

    /** Öffentlicher Klick-Link /r/{token}/{n}: nur Ziele aus der Nachricht selbst (kein offener Redirect). */
    /** HTML-Fassung einer Werbe-Mail: Text mit klickbaren Links und Zählpixel (nur bei eingeschalteter Öffnungsmessung). */
    public static function html(string $text, string $pixelUrl): string
    {
        $h = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $h = preg_replace('#https?://[^\s<>"\']+#', '<a href="$0">$0</a>', $h) ?? $h;
        return '<!doctype html><html lang="de"><body style="font-family:-apple-system,Segoe UI,Arial,sans-serif;font-size:15px;line-height:1.5;color:#1d1d1f">'
            . nl2br($h) . '<img src="' . htmlspecialchars($pixelUrl, ENT_QUOTES, 'UTF-8') . '" width="1" height="1" alt="" style="display:block;border:0"></body></html>';
    }

    /** Öffnung zählen (einmal je Mail), auch als Ereignis am Kampagnenteilnehmer. */
    public static function open(Db $db, string $token): void
    {
        $m = $db->one('SELECT id, tenant_id, member_id, opened_at FROM outbound_messages WHERE token = ? AND track_open = 1', [$token]);
        if (!$m || $m['opened_at']) {
            return;
        }
        if ($db->run('UPDATE outbound_messages SET opened_at = ? WHERE id = ? AND opened_at IS NULL', [utc_now(), $m['id']])->rowCount() && $m['member_id']) {
            Campaigns::event($db, (int)$m['tenant_id'], (int)$m['member_id'], 'open', ['message' => (int)$m['id']]);
        }
    }

    public static function click(Db $db, string $token, int $n): ?string
    {
        $m = $db->one('SELECT * FROM outbound_messages WHERE token = ?', [$token]);
        $links = $m ? (json_decode((string)$m['links'], true) ?: []) : [];
        $url = $links[$n] ?? null;
        if (!$url || !preg_match('#^https?://#', $url)) {
            return null;
        }
        $db->run('UPDATE outbound_messages SET clicked_at = ? WHERE id = ? AND clicked_at IS NULL', [utc_now(), $m['id']]);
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
        $db->run('UPDATE outbound_messages SET unsubscribed_at = ? WHERE id = ? AND unsubscribed_at IS NULL', [utc_now(), $m['id']]);
        $db->run("UPDATE outbound_messages SET status = 'suppressed', reason = 'Adresse hat sich abgemeldet' WHERE tenant_id = ? AND to_email = ? AND status = 'queued' AND is_marketing = 1",
            [$tid, mb_strtolower($m['to_email'])]);
        if ($m['member_id']) {
            $was = $db->one('SELECT campaign_id, status FROM campaign_members WHERE tenant_id = ? AND id = ?', [$tid, $m['member_id']]);
            $db->run("UPDATE campaign_members SET status = 'unsubscribed', next_step_at = NULL, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ?", [utc_now(), $tid, $m['member_id']]);
            Campaigns::event($db, $tid, (int)$m['member_id'], 'unsubscribed');
            if ($was && in_array($was['status'], ['registered', 'attended'], true)) {
                Campaigns::promoteWaitlist($db, $tid, (int)$was['campaign_id']);   // frei gewordener Platz
            }
        }
        return true;
    }
}
