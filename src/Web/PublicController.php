<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Auth;
use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Response;
use App\Marketing\Forms;
use App\Marketing\Messages;
use App\Service\Surveys;

/** Öffentliche Seiten ohne Anmeldung: Webformular, Double-Opt-In, Abmeldung, Klickzählung, Umfrage. Alle tokenbasiert, ratenbegrenzt. */
final class PublicController
{
    private function limit(Ctx $c, string $what, int $max = 30): void
    {
        if (!(new Auth($c->db()))->hit("public:$what:" . hash('sha256', $c->req->ip), $max, 600)) {
            throw new HttpException(429, 'Zu viele Anfragen. Bitte später erneut versuchen.');
        }
    }

    /** Datenschutzerklärung für Web und App (Link in den App-Einstellungen). */
    public function privacy(Ctx $c): Response
    {
        $p = $c->app->cfg['privacy'] ?? [];
        if (!empty($p['url']) && preg_match('#^https://#', $p['url'])) {
            return Response::redirect($p['url'], 302);
        }
        return $this->page($c, 'public/privacy', ['title' => 'Datenschutz', 'controller' => (string)($p['controller'] ?? ''), 'contact' => (string)($p['contact'] ?? '')]);
    }

    /** Angebot online ansehen (Link aus der Versandmail). Nur aktuelle Version, nur bis zum Ablauf, nur aktive Mandanten. */
    public function quote(Ctx $c): Response
    {
        $this->limit($c, 'quote');
        $db = $c->db();
        $q = $db->one("SELECT q.* FROM quotes q JOIN tenants t ON t.id = q.tenant_id AND t.status IN ('active','trial')
                       WHERE q.public_token_hash = ? AND q.deleted_at IS NULL AND q.public_until >= ? AND q.status IN ('sent','accepted')",
            [hash('sha256', (string)($c->params['token'] ?? '')), utc_now()]);
        if (!$q) {
            return $this->page($c, 'public/message', ['title' => 'Link ungültig', 'text' => 'Dieser Angebotslink ist ungültig oder abgelaufen. Bitte wenden Sie sich an Ihre Ansprechperson.'], 404);
        }
        return \App\Crm\QuoteController::renderDocument($c, \App\Crm\QuoteController::documentData($db, (int)$q['tenant_id'], $q) + ['public' => true, 'token' => (string)$c->params['token']]);
    }

    /** Online-Annahme: nur offen versendete, gültige Angebote; Name als Unterschrift, Bestätigung per Checkbox. */
    public function quoteAccept(Ctx $c): Response
    {
        $this->limit($c, 'quote-accept', 10);
        $db = $c->db();
        $q = $db->one("SELECT q.* FROM quotes q JOIN tenants t ON t.id = q.tenant_id AND t.status IN ('active','trial')
                       WHERE q.public_token_hash = ? AND q.deleted_at IS NULL AND q.public_until >= ? AND q.status = 'sent'",
            [hash('sha256', (string)($c->params['token'] ?? '')), utc_now()]);
        if (!$q) {
            return $this->page($c, 'public/message', ['title' => 'Nicht möglich', 'text' => 'Dieses Angebot kann nicht (mehr) online angenommen werden. Bitte wenden Sie sich an Ihre Ansprechperson.'], 404);
        }
        $name = trim($c->req->input('name'));
        if (mb_strlen($name) < 3 || $c->req->input('confirm') !== '1') {
            return $this->page($c, 'public/message', ['title' => 'Bitte vollständig ausfüllen', 'text' => 'Zur Annahme bitte Ihren vollständigen Namen eingeben und die Bestätigung ankreuzen.'], 422);
        }
        // Nachweis der Annahme: Prüfsumme des angezeigten Angebots, gekürzte IP (Datensparsamkeit), Browserkennung
        $ip = (string)$c->req->ip;
        $ip = str_contains($ip, ':') ? implode(':', array_slice(explode(':', $ip), 0, 3)) . '::' : preg_replace('/\.\d+$/', '.0', $ip);
        $doc = \App\Crm\QuoteController::documentData($db, (int)$q['tenant_id'], $q);
        $evidence = ['doc_sha256' => hash('sha256', (string)json_encode([$doc['v'] ?? null, $doc['items'] ?? null, $doc['q']['number'] ?? null], JSON_UNESCAPED_UNICODE)),
            'ip' => $ip, 'user_agent' => mb_substr($c->req->header('User-Agent'), 0, 200)];
        \App\Crm\QuoteController::acceptOnline($db, $q, mb_substr($name, 0, 120), $evidence);
        return $this->page($c, 'public/message', ['title' => 'Vielen Dank', 'text' => "Sie haben das Angebot {$q['number']} angenommen. Wir melden uns in Kürze mit den nächsten Schritten."]);
    }

    /** Öffentliche Hilfe (FAQ) eines Mandanten: nur veröffentlichte, als öffentlich markierte Wissensartikel. */
    public function help(Ctx $c): Response
    {
        $this->limit($c, 'help', 120);
        $t = $c->db()->one("SELECT id, name, slug FROM tenants WHERE slug = ? AND status IN ('active','trial')", [(string)($c->params['slug'] ?? '')])
            ?? throw new HttpException(404, 'Seite nicht gefunden.');
        $q = trim((string)$c->req->q('q'));
        $w = "tenant_id = ? AND is_public = 1 AND status = 'published' AND deleted_at IS NULL";
        // Ohne veröffentlichte Artikel gibt es keine Hilfeseite – sonst ließen sich die Mandanten des Dienstes aufzählen
        if (!$c->db()->value("SELECT 1 FROM kb_articles WHERE $w LIMIT 1", [$t['id']])) {
            throw new HttpException(404, 'Seite nicht gefunden.');
        }
        $p = [$t['id']];
        if (!empty($c->params['id'])) {
            $a = $c->db()->one("SELECT id, title, body, category, updated_at FROM kb_articles WHERE $w AND id = ?", [...$p, (int)$c->params['id']])
                ?? throw new HttpException(404, 'Artikel nicht gefunden.');
            $c->db()->run('UPDATE kb_articles SET views = views + 1 WHERE tenant_id = ? AND id = ?', [$t['id'], $a['id']]);
            return $this->page($c, 'public/help', ['title' => $a['title'] . ' · Hilfe ' . $t['name'], 't' => $t, 'article' => $a, 'rows' => [], 'q' => '']);
        }
        if ($q !== '') {
            $w .= " AND (LOWER(title) LIKE LOWER(?) ESCAPE '!' OR LOWER(body) LIKE LOWER(?) ESCAPE '!')";
            array_push($p, \App\Crm\Support::like($q), \App\Crm\Support::like($q));
        }
        $rows = $c->db()->all("SELECT id, title, category FROM kb_articles WHERE $w ORDER BY COALESCE(category, 'zzz'), title LIMIT 200", $p);
        return $this->page($c, 'public/help', ['title' => 'Hilfe · ' . $t['name'], 't' => $t, 'article' => null, 'rows' => $rows, 'q' => $q]);
    }

    /** Schlankes Kundenportal: Status und Verlauf eines Tickets über den persönlichen Link aus der letzten Antwortmail. */
    private function portalCase(Ctx $c): array
    {
        $case = $c->db()->one("SELECT x.*, t.name AS tenant_name FROM cases x JOIN tenants t ON t.id = x.tenant_id AND t.status IN ('active','trial')
                               WHERE x.portal_token_hash = ? AND x.portal_until >= ? AND x.deleted_at IS NULL",
            [hash('sha256', (string)($c->params['token'] ?? '')), utc_now()]);
        return $case ?? throw new HttpException(404, 'Dieser Link ist ungültig oder abgelaufen. Den aktuellen Link finden Sie in unserer letzten E-Mail.');
    }

    public function ticket(Ctx $c): Response
    {
        $this->limit($c, 'ticket', 60);
        $case = $this->portalCase($c);
        $messages = $c->db()->all("SELECT direction, body, created_at FROM case_messages WHERE tenant_id = ? AND case_id = ? AND direction <> 'note' ORDER BY id",
            [$case['tenant_id'], $case['id']]);
        return $this->page($c, 'public/ticket', ['title' => 'Anliegen ' . $case['number'], 'case' => $case, 'messages' => $messages, 'token' => (string)$c->params['token'],
            'tz' => (string)($c->db()->value('SELECT timezone FROM tenants WHERE id = ?', [$case['tenant_id']]) ?: 'Europe/Berlin')]);
    }

    public function ticketReply(Ctx $c): Response
    {
        $this->limit($c, 'ticket-reply', 10);
        $case = $this->portalCase($c);
        $body = trim($c->req->input('body'));
        if ($body === '' || mb_strlen($body) > 10000) {
            return $this->page($c, 'public/message', ['title' => 'Bitte Text eingeben', 'text' => 'Ihre Nachricht ist leer oder zu lang (höchstens 10.000 Zeichen).'], 422);
        }
        if (in_array($case['status'], ['closed'], true)) {
            return $this->page($c, 'public/message', ['title' => 'Anliegen abgeschlossen', 'text' => 'Dieses Anliegen ist abgeschlossen. Bitte schreiben Sie uns für ein neues Anliegen eine E-Mail.'], 422);
        }
        $db = $c->db();
        $tid = (int)$case['tenant_id'];
        // „wartet“ → „in Bearbeitung“, „gelöst“ → wieder geöffnet (gleiche Regel wie beim Mail-Eingang)
        \App\Service\Cases::customerMessage($db, $tid, $case, $body, $case['requester_email']);
        $notify = $case['assignee_user_id'] ? null : $case['owner_user_id'];   // ohne Zuständige: verantwortliche Person
        if ($notify) {
            \App\Support\Notifications::add($db, $tid, (int)$notify, 'Neue Kundennachricht zu ' . $case['number'], '/cases/' . $case['id']);
        }
        return $c->redirect('/ticket/' . rawurlencode((string)$c->params['token']) . '#verlauf');
    }

    /** Kalender-Abonnement (ICS) der eigenen geplanten Aufgaben, Anrufe und Termine – nur Betreff, Zeit, Firma und Link. */
    public function calendar(Ctx $c): Response
    {
        $this->limit($c, 'cal', 120);
        $token = preg_replace('/\.ics$/', '', (string)($c->params['token'] ?? ''));
        $db = $c->db();
        $m = $db->one("SELECT m.id, m.tenant_id, m.user_id, t.slug, t.name FROM memberships m JOIN tenants t ON t.id = m.tenant_id AND t.status IN ('active','trial')
                       JOIN users u ON u.id = m.user_id AND u.status = 'active' WHERE m.calendar_token_hash = ? AND m.status = 'active'", [hash('sha256', $token)]);
        if (!$m) {
            throw new HttpException(404, 'Kalender nicht gefunden.');
        }
        $rows = $db->all("SELECT a.id, a.uuid, a.type, a.subject, a.due_at, a.updated_at, co.name AS company FROM activities a
                          LEFT JOIN companies co ON co.tenant_id = a.tenant_id AND co.id = a.company_id
                          WHERE a.tenant_id = ? AND a.assignee_user_id = ? AND a.done_at IS NULL AND a.due_at IS NOT NULL AND a.deleted_at IS NULL
                          AND a.due_at >= ? ORDER BY a.due_at LIMIT 1000", [$m['tenant_id'], $m['user_id'], gmdate('Y-m-d H:i:s', time() - 30 * 86400)]);
        $esc = fn(string $v) => str_replace(["\\", ';', ',', "\r", "\n"], ['\\\\', '\\;', '\\,', '', '\\n'], $v);
        $base = rtrim((string)$c->app->cfg['url'], '/');
        $types = ['task' => 'Aufgabe', 'call' => 'Anruf', 'meeting' => 'Termin'];
        $out = ["BEGIN:VCALENDAR", "VERSION:2.0", "PRODID:-//CRMini//DE", "CALSCALE:GREGORIAN", "X-WR-CALNAME:" . $esc('CRMini · ' . $m['name'])];
        foreach ($rows as $r) {
            $start = gmdate('Ymd\THis\Z', strtotime($r['due_at'] . ' UTC'));
            $end = gmdate('Ymd\THis\Z', strtotime($r['due_at'] . ' UTC') + ($r['type'] === 'meeting' ? 3600 : 900));
            array_push($out, 'BEGIN:VEVENT', 'UID:crmini-' . ($r['uuid'] ?: $m['tenant_id'] . '-' . $r['id']) . '@crmini', 'DTSTAMP:' . gmdate('Ymd\THis\Z', strtotime($r['updated_at'] . ' UTC')),
                "DTSTART:$start", "DTEND:$end", 'SUMMARY:' . $esc(($types[$r['type']] ?? 'Aufgabe') . ': ' . $r['subject'] . ($r['company'] ? ' (' . $r['company'] . ')' : '')),
                'URL:' . $esc("$base/t/{$m['slug']}/tasks"), 'END:VEVENT');
        }
        $out[] = 'END:VCALENDAR';
        return new Response(implode("\r\n", $out) . "\r\n", 200, ['Content-Type' => 'text/calendar; charset=utf-8', 'Cache-Control' => 'private, max-age=300']);
    }

    private function page(Ctx $c, string $tpl, array $vars, int $status = 200): Response
    {
        // Logo des Mandanten auf seinen öffentlichen Seiten (Hilfe, Kundenportal); sonst Standardlogo der Plattform (E-033)
        if (isset($vars['t']['id'])) {
            $vars += ['brandTenantId' => (int)$vars['t']['id'], 'brandTenantName' => (string)$vars['t']['name']];
        } elseif (isset($vars['case']['tenant_id'])) {
            $vars += ['brandTenantId' => (int)$vars['case']['tenant_id'], 'brandTenantName' => (string)($vars['case']['tenant_name'] ?? '')];
        }
        return $c->render($tpl, $vars, $status, 'layout-plain');
    }

    private function form(Ctx $c): array
    {
        $f = $c->db()->one("SELECT f.*, t.name AS tenant_name FROM web_forms f JOIN tenants t ON t.id = f.tenant_id AND t.status IN ('active','trial') WHERE f.public_token = ? AND f.is_active = 1", [$c->params['token'] ?? '']);
        return $f ?? throw new HttpException(404, 'Dieses Formular ist nicht verfügbar.');
    }

    public function formShow(Ctx $c, ?string $error = null, array $old = []): Response
    {
        $f = $this->form($c);
        return $this->formPage($c, $f, ['error' => $error, 'old' => $old, 'done' => null], $error ? 422 : 200);
    }

    /**
     * Formularseite; mit embed=1 schlank für den iframe auf fremden Websites (E-032).
     * Nur diese Seite darf in fremde Seiten eingebettet werden (frame-ancestors *), alle übrigen bleiben bei 'none'.
     */
    private function formPage(Ctx $c, array $f, array $vars, int $status = 200): Response
    {
        $embed = $c->req->q('embed') === '1' || ($c->req->post['embed'] ?? '') === '1';
        $vars += ['fields' => \App\Marketing\FormDesigner::fields($c->db(), $f), 'lists' => Forms::offeredLists($c->db(), $f), 'result' => null];
        $r = $c->render('public/form', ['title' => $f['name'], 'f' => $f, 'embed' => $embed, 'brandTenantId' => (int)$f['tenant_id'], 'brandTenantName' => (string)$f['tenant_name']] + $vars, $status, $embed ? 'layout-embed' : 'layout-plain');
        $r->headers['Content-Security-Policy'] = "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors *; base-uri 'none'; object-src 'none'";
        return $r;
    }

    public function formSubmit(Ctx $c): Response
    {
        $f = $this->form($c);
        $this->limit($c, 'form', 10);
        if (($c->req->post['website'] ?? '') !== '') {   // Honeypot gegen Bots
            return $this->formPage($c, $f, ['error' => null, 'old' => [], 'done' => 'created']);
        }
        try {
            // Bestätigungsmail sofort versenden; misslingt das, bleibt sie in der Warteschlange bzw. wird als fehlgeschlagen vermerkt (Cronjob als Rückfall)
            $sendNow = fn(int $id) => Messages::dispatch($c->db(), $c->app->mailer, (string)$c->app->cfg['url'], 1, $id);
            $done = Forms::submit($c->db(), $f, $c->req->post, $sendNow, $result);
        } catch (HttpException $e) {
            if ($e->status !== 422) {
                throw $e;
            }
            return $this->formShow($c, $e->getMessage(), $c->req->post);
        }
        return $this->formPage($c, $f, ['error' => null, 'old' => [], 'done' => $done, 'result' => $result]);
    }

    /** Bestätigungsseite (GET ändert nichts – Mail-Scanner rufen Links vorab auf). Mail-Catcher: Themenwahl (E-042). */
    public function formConfirmShow(Ctx $c, ?string $error = null, ?array $picked = null): Response
    {
        $token = (string)($c->params['token'] ?? '');
        $p = Forms::pending($c->db(), $token);
        if (!$p) {
            return $this->page($c, 'public/message', ['title' => 'Link ungültig', 'text' => 'Der Bestätigungslink ist ungültig oder abgelaufen.'], 404);
        }
        $form = $p['form'];
        $newsletter = $form['target'] === 'newsletter';
        $lists = $newsletter && ($form['topic_choice'] ?? 'confirm') === 'confirm' ? Forms::offeredLists($c->db(), $form) : [];
        if (count($lists) < 2) {
            $lists = [];
        }
        $default = array_map('intval', json_decode((string)$p['sub']['topics'], true) ?: []);
        return $this->page($c, 'public/confirm', ['title' => $newsletter ? 'Anmeldung bestätigen' : 'Anfrage bestätigen', 'token' => $token, 'done' => (bool)$p['sub']['confirmed_at'],
            'newsletter' => $newsletter, 'lists' => $lists, 'picked' => $picked ?? $default, 'text' => (string)($form['confirm_text'] ?? ''), 'error' => $error,
            'brandTenantId' => (int)$form['tenant_id'], 'brandTenantName' => (string)$form['tenant_name']], $error ? 422 : 200);
    }

    public function formConfirm(Ctx $c): Response
    {
        $this->limit($c, 'confirm');
        $token = (string)($c->params['token'] ?? '');
        $topics = isset($c->req->post['topics_shown']) ? $c->req->inputIds('topics') : null;
        try {
            $f = Forms::confirm($c->db(), $token, $topics);
        } catch (HttpException $e) {
            if ($e->status !== 422) {
                throw $e;
            }
            return $this->formConfirmShow($c, $e->getMessage(), $topics ?? []);
        }
        $newsletter = $f && $f['target'] === 'newsletter';
        return $this->page($c, 'public/message', ['title' => $f ? ($newsletter ? 'Anmeldung bestätigt' : 'Bestätigt') : 'Link ungültig',
            'text' => $f ? ($newsletter ? 'Vielen Dank – Ihre Newsletter-Anmeldung ist bestätigt. Sie können sich mit jedem Newsletter über den Abmeldelink wieder abmelden.'
                : 'Vielen Dank – Ihre Anfrage ist bestätigt. Wir melden uns in Kürze.') : 'Der Bestätigungslink ist ungültig oder abgelaufen.'] + ($f ? ['brandTenantId' => (int)$f['tenant_id'], 'brandTenantName' => (string)$f['tenant_name']] : []), $f ? 200 : 404);
    }

    /** Zählpixel der Öffnungsmessung: liefert immer ein transparentes 1×1-GIF (auch bei unbekanntem Token). */
    public function open(Ctx $c): Response
    {
        Messages::open($c->db(), (string)($c->params['token'] ?? ''));
        return new Response((string)base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'), 200,
            ['Content-Type' => 'image/gif', 'Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer']);
    }

    public function click(Ctx $c): Response
    {
        $url = Messages::click($c->db(), (string)($c->params['token'] ?? ''), (int)($c->params['n'] ?? -1));
        if (!$url) {
            throw new HttpException(404, 'Link nicht gefunden.');
        }
        return Response::redirect($url, 302);
    }

    public function unsubscribeShow(Ctx $c): Response
    {
        $token = (string)($c->params['token'] ?? '');
        return $this->page($c, 'public/unsubscribe', ['title' => 'Abmelden', 'done' => false, 'token' => $token,
            'lists' => \App\Marketing\Newsletters::listNamesForToken($c->db(), $token)]);
    }

    public function unsubscribe(Ctx $c): Response
    {
        $this->limit($c, 'unsub');
        $token = (string)($c->params['token'] ?? '');
        if ($c->req->input('scope') === 'list') {
            // Nur vom Verteiler dieses Newsletters abmelden (E-037)
            $names = \App\Marketing\Newsletters::unsubscribeLists($c->db(), $token);
            if ($names !== null) {
                return $this->page($c, 'public/unsubscribe', ['title' => 'Abgemeldet', 'done' => 'list', 'token' => '', 'lists' => $names]);
            }
        }
        $ok = Messages::unsubscribe($c->db(), $token);
        return $this->page($c, $ok ? 'public/unsubscribe' : 'public/message', $ok ? ['title' => 'Abgemeldet', 'done' => true, 'token' => '', 'lists' => []]
            : ['title' => 'Link ungültig', 'text' => 'Dieser Abmeldelink ist ungültig.'], $ok ? 200 : 404);
    }

    /** RFC 8058: Ein-Klick-Abmeldung durch das Postfach (List-Unsubscribe-Post). Widerruft die Werbeeinwilligung wie der Abmeldelink. */
    public function unsubscribeOneClick(Ctx $c): Response
    {
        $this->limit($c, 'unsub');
        $ok = Messages::unsubscribe($c->db(), (string)($c->params['token'] ?? ''));
        return new Response($ok ? 'Abgemeldet.' : 'Unbekannt.', $ok ? 200 : 404, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    /** Bilder im Newsletter-Text (öffentlich, damit Mailprogramme sie laden; nur Bilddateien von Newslettern, Zufallsschlüssel). */
    public function newsletterImage(Ctx $c): Response
    {
        $key = (string)($c->params['key'] ?? '');
        $a = preg_match('/^[a-f0-9]{40}$/', $key) ? $c->db()->one("SELECT a.* FROM attachments a JOIN tenants t ON t.id = a.tenant_id AND t.status IN ('active','trial')
            WHERE a.storage_key = ? AND a.resource = 'newsletter' AND a.deleted_at IS NULL", [$key]) : null;
        if (!$a || !in_array($a['mime'], \App\Marketing\Newsletters::IMAGE_MIME, true)) {
            throw new HttpException(404, 'Bild nicht gefunden.');
        }
        $path = rtrim((string)$c->app->cfg['storage'], '/') . '/files/' . (int)$a['tenant_id'] . '/' . $a['storage_key'];
        if (!is_file($path)) {
            throw new HttpException(404, 'Bild nicht gefunden.');
        }
        return new Response((string)file_get_contents($path), 200, ['Content-Type' => $a['mime'], 'Content-Length' => (string)$a['size_bytes'],
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox", 'Cache-Control' => 'public, max-age=86400',
            'Cross-Origin-Resource-Policy' => 'cross-origin']);
    }

    public function surveyShow(Ctx $c, ?string $error = null): Response
    {
        $r = Surveys::find($c->db(), (string)($c->params['token'] ?? '')) ?? throw new HttpException(404, 'Diese Umfrage ist nicht verfügbar.');
        return $this->page($c, 'public/survey', ['title' => 'Ihre Bewertung', 'r' => $r, 'error' => $error, 'token' => $c->params['token']], $error ? 422 : 200);
    }

    public function surveyAnswer(Ctx $c): Response
    {
        $this->limit($c, 'survey');
        try {
            Surveys::answer($c->db(), (string)($c->params['token'] ?? ''), (int)$c->req->input('score', '-1'), $c->req->input('comment'));
        } catch (HttpException $e) {
            if ($e->status !== 422) {
                throw $e;
            }
            return $this->surveyShow($c, $e->getMessage());
        }
        return $this->page($c, 'public/message', ['title' => 'Danke!', 'text' => 'Vielen Dank für Ihre Bewertung.']);
    }
}
