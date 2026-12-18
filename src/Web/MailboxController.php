<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Mailer;
use App\Core\Response;
use App\Crm\Support;
use App\Service\Cases;
use App\Service\Mailboxes;
use App\Support\Secrets;

/**
 * Servicepostfächer verwalten (Recht service.admin, E-035): Zugangsdaten (verschlüsselt), Verbindung prüfen, jetzt abrufen,
 * Test-Eingang (synthetische Mail durch dieselbe Verarbeitung) und Eingangsprotokoll.
 * Passwörter werden nie angezeigt oder zurückgegeben; ein leeres Passwortfeld lässt das gespeicherte unverändert.
 */
final class MailboxController
{
    public function index(Ctx $c): Response
    {
        $tid = $c->tenantId();
        $db = $c->db();
        return $c->render('service/mailboxes/index', ['title' => 'Servicepostfächer',
            'rows' => $db->all('SELECT b.*, a.name AS area_name FROM service_mailboxes b LEFT JOIN areas a ON a.tenant_id = b.tenant_id AND a.id = b.area_id WHERE b.tenant_id = ? ORDER BY b.name', [$tid]),
            'log' => $db->all('SELECT l.*, c.number, b.name AS mailbox FROM inbound_emails l LEFT JOIN cases c ON c.tenant_id = l.tenant_id AND c.id = l.case_id
                LEFT JOIN service_mailboxes b ON b.tenant_id = l.tenant_id AND b.id = l.mailbox_id WHERE l.tenant_id = ? ORDER BY l.id DESC LIMIT 50', [$tid]),
            'demo' => (int)$c->tenant['is_demo'] === 1,
            'heartbeat' => is_file($f = rtrim((string)$c->app->cfg['storage'], '/') . '/ops-heartbeat.txt') ? trim((string)file_get_contents($f)) : null]);
    }

    public function create(Ctx $c, array $row = [], ?string $error = null): Response
    {
        $row += ['imap_port' => 993, 'imap_encryption' => 'ssl', 'folder' => 'INBOX', 'default_priority' => 'normal', 'send_ack' => 1, 'is_active' => 1,
            'name' => 'Kundenservice'];
        return $this->form($c, 'Servicepostfach anlegen', $row, $error);
    }

    public function store(Ctx $c): Response
    {
        return Support::form($c, function () use ($c) {
            $d = $this->input($c, null);
            $now = utc_now();
            if ($c->db()->value('SELECT 1 FROM service_mailboxes WHERE tenant_id = ? AND email = ?', [$c->tenantId(), $d['email']])) {
                throw new HttpException(422, 'Für diese Adresse gibt es bereits ein Postfach.');
            }
            $id = $c->db()->insert('service_mailboxes', $d + ['tenant_id' => $c->tenantId(), 'created_at' => $now, 'updated_at' => $now]);
            Support::audit($c, 'mailbox.created', 'mailbox', $id);
            $c->flash('success', 'Postfach angelegt. Mit „Verbindung prüfen“ testen; abgerufen werden nur Mails, die ab jetzt eingehen.');
            return $c->redirect($c->t('/service/mailboxes/' . $id));
        }, fn($err) => $this->create($c, $this->safeRow($c), $err));
    }

    public function edit(Ctx $c, ?string $error = null, array $row = []): Response
    {
        $mb = $this->find($c);
        return $this->form($c, $mb['name'], $row ? $row + ['id' => $mb['id'], 'version' => $mb['version']] : $mb, $error, $mb);
    }

    public function update(Ctx $c): Response
    {
        $mb = $this->find($c);
        return Support::form($c, function () use ($c, $mb) {
            $d = $this->input($c, $mb);
            if ($c->db()->value('SELECT 1 FROM service_mailboxes WHERE tenant_id = ? AND email = ? AND id <> ?', [$c->tenantId(), $d['email'], $mb['id']])) {
                throw new HttpException(422, 'Für diese Adresse gibt es bereits ein Postfach.');
            }
            // anderer Server, anderes Konto oder anderer Ordner → Zählung neu beginnen (nur neue Mails)
            if ($d['imap_host'] !== $mb['imap_host'] || $d['imap_user'] !== $mb['imap_user'] || $d['folder'] !== $mb['folder']) {
                $d['uid_validity'] = null;
                $d['last_uid'] = 0;
            }
            if (!Support::updateVersioned($c, 'service_mailboxes', $mb, $d)) {
                throw new HttpException(409, 'Das Postfach wurde zwischenzeitlich geändert. Bitte neu laden.');
            }
            Support::audit($c, 'mailbox.updated', 'mailbox', (int)$mb['id']);
            $c->flash('success', 'Postfach gespeichert.');
            return $c->redirect($c->t('/service/mailboxes/' . $mb['id']));
        }, fn($err) => $this->edit($c, $err, $this->safeRow($c)));
    }

    public function test(Ctx $c): Response
    {
        $mb = $this->find($c);
        $err = Mailboxes::test($c->app->cfg, $mb);
        $c->flash($err ? 'error' : 'success', $err ? 'Verbindung fehlgeschlagen: ' . $err : 'Verbindung in Ordnung – Anmeldung und Ordner „' . $mb['folder'] . '“ erreichbar.');
        return $c->redirect($c->t('/service/mailboxes/' . $mb['id']));
    }

    public function fetch(Ctx $c): Response
    {
        $mb = $this->find($c);
        if (!(int)$mb['is_active']) {
            throw new HttpException(422, 'Das Postfach ist ausgeschaltet.');
        }
        if (!Mailboxes::claim($c->db(), $mb, 20)) {
            $c->flash('error', 'Der Abruf läuft gerade oder lief eben erst. Bitte in einer halben Minute erneut versuchen.');
            return $c->redirect($c->t('/service/mailboxes'));
        }
        $r = Mailboxes::fetch($c->db(), new Mailer($c->app->cfg), $c->app->cfg, $mb);
        Support::audit($c, 'mailbox.fetched', 'mailbox', (int)$mb['id'], ['processed' => $r['processed']]);
        $c->flash($r['error'] ? 'error' : 'success', $r['error'] ? 'Abruf fehlgeschlagen: ' . $r['error']
            : "Abruf erledigt: {$r['processed']} Mail(s) – {$r['created']} neue Tickets, {$r['appended']} im Verlauf ergänzt, {$r['ignored']} ignoriert" . ($r['failed'] ? ", {$r['failed']} mit Fehler" : '') . '.');
        return $c->redirect($c->t('/service/mailboxes'));
    }

    /** Test-Eingang: synthetische Mail durchläuft dieselbe Verarbeitung wie eine abgerufene (auch im Testmandanten). */
    public function simulate(Ctx $c): Response
    {
        $mb = $this->find($c);
        $from = mb_strtolower(trim($c->req->input('from')));
        $subject = trim($c->req->input('subject'));
        $text = trim($c->req->input('text'));
        if (!filter_var($from, FILTER_VALIDATE_EMAIL) || $subject === '' || $text === '') {
            $c->flash('error', 'Bitte Absender (gültige E-Mail), Betreff und Text angeben.');
            return $c->redirect($c->t('/service/mailboxes/' . $mb['id']) . '#test');
        }
        $enc = static fn(string $s) => '=?UTF-8?B?' . base64_encode($s) . '?=';
        $raw = "From: <$from>\r\nTo: <{$mb['email']}>\r\nSubject: " . $enc(mb_substr($subject, 0, 190)) . "\r\nMessage-ID: <test." . bin2hex(random_bytes(12)) . "@crmini.invalid>\r\n"
            . 'Date: ' . gmdate('D, d M Y H:i:s') . " +0000\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode(mb_substr($text, 0, 20000)));
        $res = Mailboxes::process($c->db(), $c->tenantId(), $mb, $raw, (string)$c->app->cfg['storage']);
        foreach ($res['queued'] ?? [] as $qid) {
            \App\Marketing\Messages::dispatch($c->db(), new Mailer($c->app->cfg), (string)$c->app->cfg['url'], 1, $qid);
        }
        Support::audit($c, 'mailbox.simulated', 'mailbox', (int)$mb['id'], ['result' => $res['type']]);
        if (in_array($res['type'], ['case', 'case_message'], true)) {
            $c->flash('success', $res['type'] === 'case' ? 'Test-Eingang: neues Ticket angelegt.' : 'Test-Eingang: im bestehenden Ticket ergänzt.');
            return $c->redirect($c->t('/cases/' . $res['id']));
        }
        $c->flash('error', 'Test-Eingang: ' . (Mailboxes::RESULTS[$res['type']] ?? $res['type']) . (isset($res['reason']) ? ' (' . $res['reason'] . ')' : '') . '.');
        return $c->redirect($c->t('/service/mailboxes/' . $mb['id']) . '#test');
    }

    private function find(Ctx $c): array
    {
        $mb = $c->db()->one('SELECT * FROM service_mailboxes WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $c->id()]);
        if (!$mb) {
            throw new HttpException(404, 'Postfach nicht gefunden.');
        }
        return $mb;
    }

    private function form(Ctx $c, string $title, array $row, ?string $error, ?array $mb = null): Response
    {
        unset($row['imap_secret'], $row['smtp_secret']);
        return $c->render('service/mailboxes/form', ['title' => $title, 'row' => $row, 'error' => $error, 'mb' => $mb,
            'areas' => array_column($c->db()->all('SELECT id, name FROM areas WHERE tenant_id = ? ORDER BY position', [$c->tenantId()]), 'name', 'id')], $error ? 422 : 200);
    }

    /** Eingaben zum erneuten Anzeigen – ohne Passwörter. */
    private function safeRow(Ctx $c): array
    {
        $p = $c->req->post;
        unset($p['imap_pass'], $p['smtp_pass'], $p['_csrf']);
        return $p;
    }

    private function input(Ctx $c, ?array $mb): array
    {
        $in = fn(string $k) => trim($c->req->input($k));
        foreach (['name' => 'Bezeichnung', 'email' => 'E-Mail-Adresse', 'imap_host' => 'IMAP-Server', 'imap_user' => 'Benutzername'] as $k => $l) {
            Support::required($in($k), $l);
        }
        $email = Support::optionalEmail($in('email'));
        $host = static function (string $h, string $label): string {
            if (!preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*$/i', $h) || strlen($h) > 190) {
                throw new HttpException(422, "Bitte einen gültigen Servernamen für „{$label}“ angeben (z. B. w0123456.kasserver.com).");
            }
            return strtolower($h);
        };
        $port = static function (string $p, int $default): int {
            $n = (int)$p;
            return $n > 0 && $n < 65536 ? $n : $default;
        };
        $enc = $in('imap_encryption');
        if (!isset(Mailboxes::IMAP_ENCRYPTION[$enc])) {
            throw new HttpException(422, 'Bitte eine Verschlüsselung für IMAP wählen.');
        }
        $area = (int)$in('area_id') ?: null;
        if ($area && !$c->db()->value('SELECT 1 FROM areas WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $area])) {
            throw new HttpException(422, 'Unbekannter Bereich.');
        }
        $folder = $in('folder') ?: 'INBOX';
        if (mb_strlen($folder) > 120 || preg_match('/[\x00-\x1F"\\\\]/', $folder)) {
            throw new HttpException(422, 'Ungültiger Ordnername.');
        }
        $secrets = Secrets::fromConfig($c->app->cfg);
        $tid = $c->tenantId();
        $d = ['name' => mb_substr($in('name'), 0, 100), 'email' => $email, 'imap_host' => $host($in('imap_host'), 'IMAP-Server'),
            'imap_port' => $port($in('imap_port'), $enc === 'ssl' ? 993 : 143), 'imap_encryption' => $enc, 'imap_user' => mb_substr($in('imap_user'), 0, 190),
            'folder' => $folder, 'area_id' => $area, 'default_priority' => isset(Cases::PRIORITY[$in('default_priority')]) ? $in('default_priority') : 'normal',
            'send_ack' => (int)($in('send_ack') === '1'), 'import_unseen' => (int)($in('import_unseen') === '1'), 'is_active' => (int)($in('is_active') === '1')];
        $pass = $c->req->input('imap_pass');   // nicht trimmen: Leerzeichen können zum Passwort gehören
        if ($pass !== '') {
            $d['imap_secret'] = $secrets->encrypt($pass, Mailboxes::context($tid, 'imap'));
        } elseif (!$mb || !$mb['imap_secret']) {
            throw new HttpException(422, 'Bitte das Passwort des Postfachs eingeben.');
        }
        if ($in('smtp_host') !== '') {
            $senc = $in('smtp_encryption');
            if (!isset(Mailboxes::SMTP_ENCRYPTION[$senc])) {
                throw new HttpException(422, 'Bitte eine Verschlüsselung für SMTP wählen.');
            }
            $d += ['smtp_host' => $host($in('smtp_host'), 'SMTP-Server'), 'smtp_port' => $port($in('smtp_port'), $senc === 'tls' ? 465 : 587),
                'smtp_encryption' => $senc, 'smtp_user' => $in('smtp_user') !== '' ? mb_substr($in('smtp_user'), 0, 190) : null];
            $sp = $c->req->input('smtp_pass');
            if ($sp !== '') {
                $d['smtp_secret'] = $secrets->encrypt($sp, Mailboxes::context($tid, 'smtp'));
            } elseif (!$mb || !$mb['smtp_secret']) {
                if ($pass === '' && !$mb) {
                    throw new HttpException(422, 'Bitte das SMTP-Passwort eingeben.');
                }
                // gleiches Konto wie IMAP: Passwort übernehmen
                $plain = $pass !== '' ? $pass : $secrets->decrypt($mb['imap_secret'] ?? null, Mailboxes::context($tid, 'imap'));
                if ($plain === null) {
                    throw new HttpException(422, 'Bitte das SMTP-Passwort eingeben.');
                }
                $d['smtp_secret'] = $secrets->encrypt($plain, Mailboxes::context($tid, 'smtp'));
            }
        } else {
            $d += ['smtp_host' => null, 'smtp_port' => null, 'smtp_encryption' => null, 'smtp_user' => null, 'smtp_secret' => null];
        }
        return $d;
    }
}
