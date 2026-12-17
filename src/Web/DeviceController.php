<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Response;

/** Geräte (App-Anmeldungen) der Person verwalten: Übersicht und Abmelden einzelner Geräte. */
final class DeviceController
{
    public function index(Ctx $c): Response
    {
        $rows = $c->db()->all('SELECT id, name, platform, last_used_at, expires_at, revoked_at, created_at FROM api_tokens WHERE tenant_id = ? AND user_id = ? ORDER BY revoked_at IS NULL DESC, id DESC LIMIT 50',
            [$c->tenantId(), $c->userId()]);
        $calUrl = $c->session->get('cal_url_once');
        $c->session->set('cal_url_once', null);   // nur einmal anzeigen
        return $c->render('account/devices', ['title' => 'Apps & Geräte', 'rows' => $rows, 'server' => rtrim($c->app->cfg['url'], '/'),
            'calendar' => (bool)$c->db()->value('SELECT calendar_token_hash FROM memberships WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $c->tenant['membership_id']]),
            'calUrl' => $calUrl]);
    }

    /** Kalender-Abonnement erzeugen (neuer Link macht den alten ungültig) oder beenden. */
    public function calendar(Ctx $c): Response
    {
        $mid = (int)$c->tenant['membership_id'];
        if ($c->req->input('action') === 'stop') {
            $c->db()->run('UPDATE memberships SET calendar_token_hash = NULL WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $mid]);
            $c->flash('success', 'Kalender-Abonnement beendet.');
        } else {
            $token = random_token();
            $c->db()->run('UPDATE memberships SET calendar_token_hash = ? WHERE tenant_id = ? AND id = ?', [hash('sha256', $token), $c->tenantId(), $mid]);
            $c->session->set('cal_url_once', rtrim($c->app->cfg['url'], '/') . '/cal/' . $token . '.ics');
            $c->flash('success', 'Kalender-Link erstellt. Er wird nur jetzt angezeigt.');
        }
        \App\Crm\Support::audit($c, 'calendar.token', 'membership', $mid);
        return $c->redirect($c->t('/devices') . '#kalender');
    }

    public function revoke(Ctx $c): Response
    {
        $n = $c->db()->run('UPDATE api_tokens SET revoked_at = ? WHERE tenant_id = ? AND user_id = ? AND id = ? AND revoked_at IS NULL', [utc_now(), $c->tenantId(), $c->userId(), $c->id()])->rowCount();
        if (!$n) {
            throw new HttpException(404, 'Gerät nicht gefunden.');
        }
        \App\Crm\Support::audit($c, 'api.token_revoked', 'token', $c->id());
        $c->flash('success', 'Gerät abgemeldet. Die App muss sich neu anmelden.');
        return $c->redirect($c->t('/devices'));
    }
}
