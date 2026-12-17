<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Mailer;
use App\Core\Response;
use App\Crm\Support;
use App\Marketing\NewsletterHtml;
use App\Marketing\Newsletters;
use App\Support\Attachments;

/**
 * Newsletter (E-035): Inhalt im HTML-Editor, Verteiler, Anhänge, Vorschau, Testversand, Versandplanung, Auswertung.
 * Bearbeiten: marketing.admin (Route). Testversand, Planen, Abbrechen: zusätzlich marketing.send.
 */
final class NewsletterController
{
    public function index(Ctx $c): Response
    {
        $rows = $c->db()->all('SELECT n.*, u.name AS owner_name FROM newsletters n LEFT JOIN users u ON u.id = n.owner_user_id
            WHERE n.tenant_id = ? AND n.deleted_at IS NULL ORDER BY COALESCE(n.scheduled_at, n.updated_at) DESC, n.id DESC LIMIT 300', [$c->tenantId()]);
        foreach ($rows as &$r) {
            $r['stats'] = in_array($r['status'], ['sending', 'sent', 'cancelled'], true) ? Newsletters::stats($c->db(), $c->tenantId(), (int)$r['id']) : null;
        }
        return $c->render('marketing/newsletters/index', ['title' => 'Newsletter', 'rows' => $rows]);
    }

    public function create(Ctx $c, array $row = [], ?string $error = null): Response
    {
        return $c->render('marketing/newsletters/form', $this->formVars($c, 'Neuer Newsletter', $row + ['body_html' => '', 'list_ids' => []], $error), $error ? 422 : 200);
    }

    public function store(Ctx $c): Response
    {
        return Support::form($c, function () use ($c) {
            [$data, $lists] = $this->input($c);
            $now = utc_now();
            $id = $c->db()->insert('newsletters', $data + ['tenant_id' => $c->tenantId(), 'status' => 'draft', 'owner_user_id' => $c->userId(), 'created_at' => $now, 'updated_at' => $now]);
            $this->saveLists($c, $id, $lists);
            Support::audit($c, 'newsletter.created', 'newsletter', $id);
            $c->flash('success', 'Newsletter gespeichert. Fügen Sie bei Bedarf Bilder und Anhänge hinzu und planen Sie den Versand.');
            return $c->redirect($c->t("/newsletters/$id"));
        }, fn($err) => $this->create($c, $c->req->post + ['list_ids' => $c->req->inputIds('list_ids')], $err));
    }

    public function show(Ctx $c, ?array $override = null, ?string $error = null): Response
    {
        $nl = $this->find($c);
        $db = $c->db();
        $tid = $c->tenantId();
        $nl['list_ids'] = Newsletters::listIds($db, $tid, (int)$nl['id']);
        if (!in_array($nl['status'], Newsletters::EDITABLE, true)) {
            [$w, $p] = $c->authz()->scopeSql('contact', 'read', 'x');
            $messages = $db->all("SELECT m.to_email, m.status, m.reason, m.sent_at, m.opened_at, m.clicked_at, m.unsubscribed_at, x.id AS contact_id, x.first_name, x.last_name
                FROM outbound_messages m JOIN contacts x ON x.tenant_id = m.tenant_id AND x.id = m.contact_id
                WHERE m.tenant_id = ? AND m.newsletter_id = ? AND $w ORDER BY m.id LIMIT 500", [$tid, $nl['id'], ...$p]);
            return $c->render('marketing/newsletters/report', ['title' => $nl['name'], 'nl' => $nl, 'stats' => Newsletters::stats($db, $tid, (int)$nl['id']),
                'messages' => $messages, 'files' => Newsletters::files($db, $tid, (int)$nl['id']),
                'lists' => $nl['list_ids'] ? $db->all('SELECT id, name FROM mailing_lists WHERE tenant_id = ? AND id IN (' . \App\Core\Db::placeholders(count($nl['list_ids'])) . ')', [$tid, ...$nl['list_ids']]) : []]);
        }
        $row = ($override ?? []) + $nl;
        return $c->render('marketing/newsletters/form', $this->formVars($c, $nl['name'], $row, $error, $nl), $error ? 422 : 200);
    }

    public function update(Ctx $c): Response
    {
        $nl = $this->editable($c);
        return Support::form($c, function () use ($c, $nl) {
            [$data, $lists] = $this->input($c);
            if (!Support::updateVersioned($c, 'newsletters', $nl, $data)) {
                return $this->show($c, $c->req->post + ['list_ids' => $lists], 'Der Newsletter wurde zwischenzeitlich geändert. Bitte prüfen und erneut speichern.');
            }
            $this->saveLists($c, (int)$nl['id'], $lists);
            $c->flash('success', 'Newsletter gespeichert.');
            return $c->redirect($c->t('/newsletters/' . $nl['id']));
        }, fn($err) => $this->show($c, $c->req->post + ['list_ids' => $c->req->inputIds('list_ids')], $err));
    }

    /** Vorschau im eingebetteten Rahmen (eigene, strenge Inhaltsrichtlinie: keine Skripte, keine Formulare). */
    public function preview(Ctx $c): Response
    {
        $nl = $this->find($c);
        $u = $c->user;
        $parts = explode(' ', (string)($u['name'] ?? ''), 2);
        $mail = Newsletters::compose($c->db(), $c->tenantId(), $nl, ['first_name' => $parts[0], 'last_name' => $parts[1] ?? '', 'email' => $u['email'] ?? '', 'company' => 'Beispiel GmbH']);
        $html = str_replace(['{{base}}', '<!--footer-->'], ['', '<p style="margin:16px 0 0">Sie erhalten diese Nachricht, weil Sie zugestimmt haben. <a style="color:#667085" href="#">Abmelden</a></p>'], $mail['html']);
        return new Response($html, 200, ['Content-Type' => 'text/html; charset=utf-8',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self' https: data:; style-src 'unsafe-inline'; frame-ancestors 'self'; base-uri 'none'; form-action 'none'; sandbox"]);
    }

    /** Testversand an die eigene Adresse (sofort, ohne Warteschlange; keine CRM-Kontakte). */
    public function test(Ctx $c): Response
    {
        $c->authz()->require('marketing.admin');
        $nl = $this->find($c);
        $u = $c->user;
        $parts = explode(' ', (string)($u['name'] ?? ''), 2);
        $mail = Newsletters::compose($c->db(), $c->tenantId(), $nl, ['first_name' => $parts[0], 'last_name' => $parts[1] ?? '', 'email' => $u['email'], 'company' => '']);
        $base = rtrim((string)$c->app->cfg['url'], '/');
        $html = str_replace(['{{base}}', '<!--footer-->'], [$base, '<p style="margin:16px 0 0">Testversand – im echten Versand steht hier der persönliche Abmeldelink.</p>'], $mail['html']);
        $res = (new Mailer($c->app->cfg))->send((string)$u['email'], '[Test] ' . $mail['subject'], $mail['text'], $html,
            ['attachments' => Newsletters::attachmentFiles($c->db(), (string)$c->app->cfg['storage'], $c->tenantId(), (int)$nl['id'])]);
        Support::audit($c, 'newsletter.test_sent', 'newsletter', (int)$nl['id']);
        $c->flash($res['accepted'] ? 'success' : 'error', $res['accepted'] ? 'Testversand an ' . $u['email'] . ' ist unterwegs.' : 'Testversand fehlgeschlagen: ' . $res['info']);
        return $c->redirect($c->t('/newsletters/' . $nl['id']));
    }

    /** Versand planen (sofort oder zu einem Zeitpunkt in der Mandanten-Zeitzone). */
    public function schedule(Ctx $c): Response
    {
        $c->authz()->require('marketing.admin');
        $nl = $this->editable($c);
        $db = $c->db();
        $tid = $c->tenantId();
        $errors = [];
        if (trim(strip_tags((string)$nl['body_html'])) === '' && !NewsletterHtml::imageKeys((string)$nl['body_html'])) {
            $errors[] = 'Der Newsletter hat noch keinen Inhalt.';
        }
        $lists = Newsletters::listIds($db, $tid, (int)$nl['id']);
        if (!$lists) {
            $errors[] = 'Bitte mindestens einen Verteiler wählen.';
        }
        $at = utc_now();
        if ($c->req->input('when') === 'later') {
            $at = local_to_utc($c->req->input('send_at'), $c->tz());
            if (!$at || strtotime($at . ' UTC') < time() - 60) {
                $errors[] = 'Bitte einen Versandzeitpunkt in der Zukunft angeben.';
            }
        }
        if (!$errors && !Newsletters::reach($db, $tid, Newsletters::recipients($db, $tid, $lists, $c->authz()->scopeSql('contact', 'read', 'x')))['reachable']) {
            $errors[] = 'In den gewählten Verteilern ist niemand mit Werbeeinwilligung erreichbar.';
        }
        if ($errors) {
            $c->flash('error', implode(' ', $errors));
            return $c->redirect($c->t('/newsletters/' . $nl['id']) . '#versand');
        }
        $db->run("UPDATE newsletters SET status = 'scheduled', scheduled_at = ?, scheduled_by_user_id = ?, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ? AND status IN ('draft','scheduled')",
            [$at, $c->userId(), utc_now(), $tid, $nl['id']]);
        Support::audit($c, 'newsletter.scheduled', 'newsletter', (int)$nl['id'], ['at' => $at]);
        $when = $c->req->input('when') === 'later' ? 'für ' . fmt_dt($at, $c->tz()) . ' Uhr geplant' : 'zum Versand freigegeben – er startet mit dem nächsten Lauf des Zeitplans';
        $c->flash('success', "Newsletter $when.");
        return $c->redirect($c->t('/newsletters/' . $nl['id']));
    }

    public function unschedule(Ctx $c): Response
    {
        $nl = $this->find($c);
        $c->db()->run("UPDATE newsletters SET status = 'draft', scheduled_at = NULL, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ? AND status = 'scheduled'",
            [utc_now(), $c->tenantId(), $nl['id']]);
        Support::audit($c, 'newsletter.unscheduled', 'newsletter', (int)$nl['id']);
        $c->flash('success', 'Planung aufgehoben – der Newsletter ist wieder ein Entwurf.');
        return $c->redirect($c->t('/newsletters/' . $nl['id']));
    }

    public function cancel(Ctx $c): Response
    {
        $nl = $this->find($c);
        if ($nl['status'] !== 'sending') {
            throw new HttpException(422, 'Nur ein laufender Versand kann abgebrochen werden.');
        }
        $n = Newsletters::cancel($c->db(), $c->tenantId(), (int)$nl['id']);
        Support::audit($c, 'newsletter.cancelled', 'newsletter', (int)$nl['id'], ['stopped' => $n]);
        $c->flash('success', "Versand abgebrochen. $n noch wartende Nachricht(en) gehen nicht mehr hinaus.");
        return $c->redirect($c->t('/newsletters/' . $nl['id']));
    }

    /** Als neuen Entwurf kopieren (z. B. für die nächste Ausgabe). */
    public function copy(Ctx $c): Response
    {
        $nl = $this->find($c);
        $now = utc_now();
        $id = $c->db()->insert('newsletters', ['tenant_id' => $c->tenantId(), 'name' => mb_substr('Kopie von ' . $nl['name'], 0, 120), 'subject' => $nl['subject'],
            'preheader' => $nl['preheader'], 'body_html' => $nl['body_html'], 'status' => 'draft', 'owner_user_id' => $c->userId(), 'created_at' => $now, 'updated_at' => $now]);
        $this->saveLists($c, $id, Newsletters::listIds($c->db(), $c->tenantId(), (int)$nl['id']));
        // Dateien mitkopieren (neue Ablageschlüssel, damit Löschen im Original die Kopie nicht trifft)
        $dir = Attachments::dir($c);
        foreach (Newsletters::files($c->db(), $c->tenantId(), (int)$nl['id']) as $f) {
            $key = bin2hex(random_bytes(20));
            if (@copy("$dir/{$f['storage_key']}", "$dir/$key")) {
                $c->db()->insert('attachments', ['tenant_id' => $c->tenantId(), 'resource' => 'newsletter', 'record_id' => $id, 'filename' => $f['filename'], 'mime' => $f['mime'],
                    'size_bytes' => $f['size_bytes'], 'sha256' => $f['sha256'], 'storage_key' => $key, 'uploaded_by_user_id' => $c->userId(), 'created_at' => $now]);
                $c->db()->run('UPDATE newsletters SET body_html = REPLACE(body_html, ?, ?) WHERE tenant_id = ? AND id = ?', ['/nl/bild/' . $f['storage_key'], '/nl/bild/' . $key, $c->tenantId(), $id]);
            }
        }
        Support::audit($c, 'newsletter.created', 'newsletter', $id, ['copy_of' => (int)$nl['id']]);
        $c->flash('success', 'Kopie angelegt.');
        return $c->redirect($c->t("/newsletters/$id"));
    }

    public function delete(Ctx $c): Response
    {
        $nl = $this->find($c);
        if (in_array($nl['status'], ['scheduled', 'sending'], true)) {
            throw new HttpException(422, 'Bitte zuerst die Planung aufheben bzw. den Versand abbrechen.');
        }
        $c->db()->run('UPDATE newsletters SET deleted_at = ?, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ?', [utc_now(), utc_now(), $c->tenantId(), $nl['id']]);
        Support::audit($c, 'newsletter.deleted', 'newsletter', (int)$nl['id']);
        $c->flash('success', 'Newsletter gelöscht.');
        return $c->redirect($c->t('/newsletters'));
    }

    // ---------- Dateien (Anhänge und Bilder im Text) ----------

    public function upload(Ctx $c): Response
    {
        $nl = $this->editable($c);
        try {
            $f = (array)($c->req->files['file'] ?? []);
            $size = (int)($f['size'] ?? 0);
            $used = (int)$c->db()->value("SELECT COALESCE(SUM(size_bytes), 0) FROM attachments WHERE tenant_id = ? AND resource = 'newsletter' AND record_id = ? AND deleted_at IS NULL", [$c->tenantId(), $nl['id']]);
            if ($used + $size > Newsletters::MAX_ATTACH_BYTES) {
                throw new HttpException(422, 'Zusammen höchstens 10 MB je Newsletter – größere Mails lehnen viele Empfänger ab. Tipp: große Dokumente verlinken.');
            }
            $id = Attachments::store($c, 'newsletter', (int)$nl['id'], $f);
            Support::audit($c, 'attachment.added', 'newsletter', (int)$nl['id'], ['attachment' => $id]);
            $c->flash('success', 'Datei hinzugefügt.');
        } catch (HttpException $e) {
            if ($e->status !== 422) {
                throw $e;
            }
            $c->flash('error', $e->getMessage());
        }
        return $c->redirect($c->t('/newsletters/' . $nl['id']) . '#dateien');
    }

    public function download(Ctx $c): Response
    {
        $nl = $this->find($c);
        return Attachments::send($c, $this->file($c, (int)$nl['id']), $c->req->q('inline') === '1');
    }

    public function deleteFile(Ctx $c): Response
    {
        $nl = $this->editable($c);
        $f = $this->file($c, (int)$nl['id']);
        $c->db()->run('UPDATE attachments SET deleted_at = ? WHERE tenant_id = ? AND id = ? AND deleted_at IS NULL', [utc_now(), $c->tenantId(), $f['id']]);
        @unlink(Attachments::dir($c) . '/' . $f['storage_key']);
        Support::audit($c, 'attachment.removed', 'newsletter', (int)$nl['id'], ['attachment' => (int)$f['id'], 'file' => $f['filename']]);
        $c->flash('success', 'Datei entfernt.');
        return $c->redirect($c->t('/newsletters/' . $nl['id']) . '#dateien');
    }

    // ---------- intern ----------

    private function formVars(Ctx $c, string $title, array $row, ?string $error, ?array $nl = null): array
    {
        $db = $c->db();
        $tid = $c->tenantId();
        $scope = $c->authz()->scopeSql('contact', 'read', 'x');
        $lists = $db->all('SELECT id, name, description FROM mailing_lists WHERE tenant_id = ? AND deleted_at IS NULL ORDER BY name', [$tid]);
        foreach ($lists as &$l) {
            $l['reach'] = Newsletters::reach($db, $tid, Newsletters::recipients($db, $tid, [(int)$l['id']], $scope));
        }
        unset($l);
        $files = $nl ? Newsletters::files($db, $tid, (int)$nl['id']) : [];
        $inline = $nl ? array_flip(NewsletterHtml::imageKeys((string)$nl['body_html'])) : [];
        return [
            'title' => $title, 'row' => $row, 'error' => $error, 'nl' => $nl, 'lists' => $lists, 'files' => $files, 'inline' => $inline,
            'images' => array_values(array_map(fn($f) => ['url' => '/nl/bild/' . $f['storage_key'], 'name' => $f['filename']],
                array_filter($files, fn($f) => in_array($f['mime'], Newsletters::IMAGE_MIME, true)))),
            'reach' => $nl ? Newsletters::reach($db, $tid, Newsletters::recipients($db, $tid, Newsletters::listIds($db, $tid, (int)$nl['id']), $scope)) : null,
            'cronAlive' => Newsletters::cronAlive((string)$c->app->cfg['storage']),
            'isDemo' => (int)($c->tenant['is_demo'] ?? 0) === 1,
            'canSend' => $c->authz()->has('marketing.send'),
        ];
    }

    private function find(Ctx $c): array
    {
        return $c->db()->one('SELECT * FROM newsletters WHERE tenant_id = ? AND id = ? AND deleted_at IS NULL', [$c->tenantId(), $c->id()])
            ?? throw new HttpException(404, 'Newsletter nicht gefunden.');
    }

    private function editable(Ctx $c): array
    {
        $nl = $this->find($c);
        if (!in_array($nl['status'], Newsletters::EDITABLE, true)) {
            throw new HttpException(422, 'Ein versendeter Newsletter kann nicht mehr geändert werden. Legen Sie eine Kopie an.');
        }
        return $nl;
    }

    private function file(Ctx $c, int $newsletterId): array
    {
        return $c->db()->one("SELECT * FROM attachments WHERE tenant_id = ? AND resource = 'newsletter' AND record_id = ? AND id = ? AND deleted_at IS NULL",
            [$c->tenantId(), $newsletterId, $c->id('fid')]) ?? throw new HttpException(404, 'Datei nicht gefunden.');
    }

    /** @return array{0:array,1:int[]} */
    private function input(Ctx $c): array
    {
        Support::required($c->req->input('name'), 'Name');
        Support::required($c->req->input('subject'), 'Betreff');
        $raw = $c->req->post['body_html'] ?? '';
        $html = NewsletterHtml::sanitize(is_string($raw) ? $raw : '');
        $lists = $c->req->inputIds('list_ids');
        if ($lists) {
            $lists = array_map('intval', array_column($c->db()->all('SELECT id FROM mailing_lists WHERE tenant_id = ? AND deleted_at IS NULL AND id IN (' . \App\Core\Db::placeholders(count($lists)) . ')',
                [$c->tenantId(), ...$lists]), 'id'));
        }
        return [['name' => mb_substr($c->req->input('name'), 0, 120), 'subject' => mb_substr($c->req->input('subject'), 0, 190),
            'preheader' => mb_substr($c->req->input('preheader'), 0, 190) ?: null, 'body_html' => $html], $lists];
    }

    private function saveLists(Ctx $c, int $id, array $lists): void
    {
        $c->db()->run('DELETE FROM newsletter_lists WHERE tenant_id = ? AND newsletter_id = ?', [$c->tenantId(), $id]);
        foreach ($lists as $l) {
            $c->db()->insert('newsletter_lists', ['tenant_id' => $c->tenantId(), 'newsletter_id' => $id, 'list_id' => $l]);
        }
    }
}
