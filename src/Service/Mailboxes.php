<?php
declare(strict_types=1);

namespace App\Service;

use App\Core\Db;
use App\Core\Mailer;
use App\Marketing\Messages;
use App\Support\Secrets;

/**
 * Servicepostfächer (E-035): IMAP-Abruf neuer Mails → Tickets bzw. Verlauf; Absenderdaten für Antworten.
 * Abruf über tick (Cronjob /_ops/tick), über „Jetzt abrufen“ oder beiläufig beim Öffnen der Ticketliste (höchstens alle 3 Minuten).
 * Jede Mail wird genau einmal verarbeitet (Eingangsprotokoll mit eindeutiger Prüfsumme, letzte UID je Postfach).
 */
final class Mailboxes
{
    public const IMAP_ENCRYPTION = ['ssl' => 'SSL/TLS (Port 993)', 'starttls' => 'STARTTLS (Port 143)'];
    public const SMTP_ENCRYPTION = ['tls' => 'SSL/TLS (Port 465)', 'starttls' => 'STARTTLS (Port 587)'];
    public const MAX_BYTES = 25_000_000;
    public const RESULTS = ['case' => 'Neues Ticket', 'case_message' => 'Verlauf ergänzt', 'bounce' => 'Rückläufer vermerkt', 'lead' => 'Lead',
        'lead_message' => 'Lead ergänzt', 'ignored' => 'Ignoriert', 'error' => 'Fehler', 'skipped' => 'Übersprungen'];

    public static function context(int $tid, string $field): string
    {
        return "tenant:$tid:mailbox:$field";
    }

    public static function newMessageId(string $email): string
    {
        $host = strtolower(substr(strrchr($email, '@') ?: '@crmini.invalid', 1)) ?: 'crmini.invalid';
        return 'crmini.' . bin2hex(random_bytes(16)) . '@' . preg_replace('/[^a-z0-9.-]/', '', $host);
    }

    /** Postfach des Tickets, sonst das erste aktive des Mandanten. */
    public static function forCase(Db $db, int $tid, array $case): ?array
    {
        if (!empty($case['mailbox_id']) && ($m = $db->one('SELECT * FROM service_mailboxes WHERE tenant_id = ? AND id = ?', [$tid, $case['mailbox_id']]))) {
            return $m;
        }
        return $db->one('SELECT * FROM service_mailboxes WHERE tenant_id = ? AND is_active = 1 ORDER BY id LIMIT 1', [$tid]);
    }

    /** Absenderangaben für Mailer::send: eigener SMTP-Server des Postfachs oder zentraler Versand mit Antwortadresse. */
    public static function senderOptions(Db $db, Mailer $mailer, int $tid, int $mailboxId): array
    {
        $m = $db->one('SELECT * FROM service_mailboxes WHERE tenant_id = ? AND id = ?', [$tid, $mailboxId]);
        if (!$m) {
            return [];
        }
        $o = ['from_name' => $m['name'], 'reply_to' => $m['email']];
        if ($m['smtp_host']) {
            $pass = $mailer->secrets()->decrypt($m['smtp_secret'], self::context($tid, 'smtp'));
            if ($pass !== null) {
                $o['from'] = $m['email'];
                $o['smtp'] = ['host' => $m['smtp_host'], 'port' => (int)$m['smtp_port'], 'encryption' => $m['smtp_encryption'] ?: 'starttls',
                    'user' => $m['smtp_user'] ?: $m['email'], 'pass' => $pass];
            }
        }
        return $o;
    }

    /** tick: alle fälligen Postfächer aktiver Mandanten (keine Testmandanten), mit Zeitbudget. */
    public static function fetchDue(Db $db, Mailer $mailer, array $cfg, int $budgetSeconds = 30): array
    {
        $stats = ['mailboxes' => 0, 'processed' => 0, 'errors' => 0];
        $start = time();
        $rows = $db->all("SELECT b.* FROM service_mailboxes b JOIN tenants t ON t.id = b.tenant_id
            WHERE b.is_active = 1 AND t.status IN ('active','trial') AND t.is_demo = 0 ORDER BY COALESCE(b.last_fetch_at, '1970-01-01') LIMIT 50");
        foreach ($rows as $mb) {
            if (time() - $start > $budgetSeconds) {
                break;
            }
            if (!self::claim($db, $mb, 60)) {
                continue;
            }
            $r = self::fetch($db, $mailer, $cfg, $mb);
            $stats['mailboxes']++;
            $stats['processed'] += $r['processed'];
            $stats['errors'] += $r['error'] ? 1 : 0;
        }
        return $stats;
    }

    /** Beiläufiger Abruf beim Öffnen der Ticketliste: höchstens alle 3 Minuten, nach einem Fehler erst nach 15 Minuten. */
    public static function fetchIfDue(Db $db, Mailer $mailer, array $cfg, int $tid): void
    {
        if ((int)$db->value('SELECT is_demo FROM tenants WHERE id = ?', [$tid]) === 1) {
            return;
        }
        foreach ($db->all('SELECT * FROM service_mailboxes WHERE tenant_id = ? AND is_active = 1 ORDER BY id LIMIT 3', [$tid]) as $mb) {
            if (self::claim($db, $mb, $mb['last_error'] ? 900 : 180)) {
                self::fetch($db, $mailer, $cfg, $mb, 20, new Imap(8));
            }
        }
    }

    /** Sperre gegen gleichzeitigen Abruf: setzt last_fetch_at nur, wenn der letzte Abruf älter als $seconds ist. */
    public static function claim(Db $db, array $mb, int $seconds): bool
    {
        $now = utc_now();
        return $db->run('UPDATE service_mailboxes SET last_fetch_at = ? WHERE tenant_id = ? AND id = ? AND (last_fetch_at IS NULL OR last_fetch_at < ?)',
            [$now, $mb['tenant_id'], $mb['id'], gmdate('Y-m-d H:i:s', time() - $seconds)])->rowCount() === 1;
    }

    /**
     * Ruft neue Mails ab und verarbeitet sie. Fehler landen gekürzt in last_error (ohne Zugangsdaten), nie als Ausnahme beim Aufrufer.
     * @return array{processed:int, created:int, appended:int, ignored:int, failed:int, error:?string}
     */
    public static function fetch(Db $db, Mailer $mailer, array $cfg, array $mb, int $limit = 50, ?Imap $imap = null): array
    {
        $tid = (int)$mb['tenant_id'];
        $r = ['processed' => 0, 'created' => 0, 'appended' => 0, 'ignored' => 0, 'failed' => 0, 'error' => null];
        $now = utc_now();
        if ((int)$db->value('SELECT is_demo FROM tenants WHERE id = ?', [$tid]) === 1) {
            $r['error'] = 'Testmandant: echte Postfächer werden nicht abgerufen (nur synthetische Daten).';
            $db->run('UPDATE service_mailboxes SET last_fetch_at = ?, last_error = ? WHERE tenant_id = ? AND id = ?', [$now, $r['error'], $tid, $mb['id']]);
            return $r;
        }
        $imap ??= new Imap();
        $queued = [];
        try {
            $pass = Secrets::fromConfig($cfg)->decrypt($mb['imap_secret'], self::context($tid, 'imap'));
            if ($pass === null) {
                throw new \RuntimeException('Passwort fehlt oder lässt sich nicht entschlüsseln – bitte im Postfach neu eingeben.');
            }
            $imap->connect((string)$mb['imap_host'], (int)$mb['imap_port'], (string)$mb['imap_encryption'], (string)$mb['imap_user'], $pass);
            $sel = $imap->select((string)$mb['folder'] ?: 'INBOX');
            $lastUid = (int)$mb['last_uid'];
            if ($mb['uid_validity'] === null || (int)$mb['uid_validity'] !== $sel['uidvalidity']) {
                // Erster Abruf (oder Ordner neu aufgebaut): nur neue Mails ab jetzt, auf Wunsch zusätzlich vorhandene ungelesene
                $uids = (int)$mb['import_unseen'] === 1 ? $imap->search('UNSEEN') : [];
                $lastUid = $sel['uidnext'] > 0 ? $sel['uidnext'] - 1 : max([0, ...$imap->search('ALL')]);
                $uids = array_slice($uids, 0, $limit);
                $db->run('UPDATE service_mailboxes SET uid_validity = ?, last_uid = ? WHERE tenant_id = ? AND id = ?', [$sel['uidvalidity'], $lastUid, $tid, $mb['id']]);
            } else {
                $uids = array_slice(array_values(array_filter($imap->search('UID ' . ($lastUid + 1) . ':*'), fn($u) => $u > $lastUid)), 0, $limit);
            }
            foreach ($uids as $uid) {
                $size = $imap->size($uid);
                if ($size !== null && $size > self::MAX_BYTES) {
                    self::log($db, $tid, (int)$mb['id'], hash('sha256', "uid:{$mb['id']}:{$sel['uidvalidity']}:$uid"), null, null, 'skipped', null, 'zu groß (' . (int)($size / 1_000_000) . ' MB)');
                    $r['ignored']++;
                } elseif (($raw = $imap->fetch($uid)) !== null) {
                    $res = self::process($db, $tid, $mb, $raw, (string)$cfg['storage']);
                    $r['processed']++;
                    match ($res['type']) {
                        'case', 'lead' => $r['created']++,
                        'case_message', 'lead_message', 'bounce' => $r['appended']++,
                        'error' => $r['failed']++,
                        default => $r['ignored']++,
                    };
                    array_push($queued, ...($res['queued'] ?? []));
                    $imap->markSeen($uid);
                }
                if ($uid > (int)$db->value('SELECT last_uid FROM service_mailboxes WHERE tenant_id = ? AND id = ?', [$tid, $mb['id']])) {
                    $db->run('UPDATE service_mailboxes SET last_uid = ? WHERE tenant_id = ? AND id = ?', [$uid, $tid, $mb['id']]);
                }
            }
            $imap->logout();
            $db->run('UPDATE service_mailboxes SET last_ok_at = ?, last_error = NULL WHERE tenant_id = ? AND id = ?', [utc_now(), $tid, $mb['id']]);
        } catch (\Throwable $e) {
            $r['error'] = mb_substr($e instanceof \RuntimeException ? $e->getMessage() : 'Unerwarteter Fehler beim Abruf.', 0, 250);
            $db->run('UPDATE service_mailboxes SET last_error = ? WHERE tenant_id = ? AND id = ?', [$r['error'], $tid, $mb['id']]);
            $imap->logout();
        }
        // Eingangsbestätigungen gleich versenden (ohne auf den Cronjob zu warten)
        foreach ($queued as $qid) {
            Messages::dispatch($db, $mailer, (string)$cfg['url'], 1, $qid);
        }
        return $r;
    }

    /**
     * Eine Rohmail verarbeiten – genau einmal je Mandant (Message-ID bzw. Prüfsumme).
     * @return array{type:string, id:int, queued?:list<int>, reason?:string}
     */
    public static function process(Db $db, int $tid, ?array $mb, string $raw, ?string $storage): array
    {
        $mail = MailParser::parse($raw);
        $hash = hash('sha256', $mail['message_id'] !== '' ? 'mid:' . strtolower($mail['message_id']) : 'raw:' . hash('sha256', $raw));
        if ($db->value('SELECT 1 FROM inbound_emails WHERE tenant_id = ? AND message_hash = ?', [$tid, $hash])) {
            return ['type' => 'duplicate', 'id' => 0];
        }
        try {
            return $db->tx(function (Db $db) use ($tid, $mb, $mail, $hash, $storage): array {
                $logId = self::log($db, $tid, $mb ? (int)$mb['id'] : null, $hash, $mail['from'], $mail['subject'], 'processing');
                $res = Inbound::handleMail($db, $tid, $mail, $mb, $storage);
                $db->run('UPDATE inbound_emails SET result = ?, case_id = ?, reason = ? WHERE tenant_id = ? AND id = ?',
                    [$res['type'], in_array($res['type'], ['case', 'case_message', 'bounce'], true) || ($res['type'] === 'ignored' && $res['id']) ? $res['id'] : null,
                        $res['reason'] ?? null, $tid, $logId]);
                return $res;
            });
        } catch (\Throwable $e) {
            if ($db->value('SELECT 1 FROM inbound_emails WHERE tenant_id = ? AND message_hash = ?', [$tid, $hash])) {
                return ['type' => 'duplicate', 'id' => 0];
            }
            error_log('crmini inbound: ' . get_class($e) . ' ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine());
            self::log($db, $tid, $mb ? (int)$mb['id'] : null, $hash, $mail['from'], $mail['subject'], 'error', null, 'Verarbeitung fehlgeschlagen');
            return ['type' => 'error', 'id' => 0];
        }
    }

    private static function log(Db $db, int $tid, ?int $mbId, string $hash, ?string $from, ?string $subject, string $result, ?int $caseId = null, ?string $reason = null): int
    {
        return $db->insert('inbound_emails', ['tenant_id' => $tid, 'mailbox_id' => $mbId, 'message_hash' => $hash,
            'from_email' => $from ? mb_substr($from, 0, 190) : null, 'subject' => $subject !== null ? mb_substr($subject, 0, 190) : null,
            'result' => $result, 'case_id' => $caseId, 'reason' => $reason, 'created_at' => utc_now()]);
    }

    /** Verbindung prüfen, ohne Mails zu verarbeiten. @return string|null Fehlermeldung oder null */
    public static function test(array $cfg, array $mb, ?Imap $imap = null): ?string
    {
        $imap ??= new Imap(10);
        try {
            $pass = Secrets::fromConfig($cfg)->decrypt($mb['imap_secret'], self::context((int)$mb['tenant_id'], 'imap'));
            if ($pass === null) {
                return 'Passwort fehlt – bitte eingeben.';
            }
            $imap->connect((string)$mb['imap_host'], (int)$mb['imap_port'], (string)$mb['imap_encryption'], (string)$mb['imap_user'], $pass);
            $imap->select((string)$mb['folder'] ?: 'INBOX');
            $imap->logout();
            return null;
        } catch (\RuntimeException $e) {
            $imap->logout();
            return $e->getMessage();
        }
    }
}
