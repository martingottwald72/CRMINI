<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Response;

/** Geräte (App-Anmeldungen) und Agenten-Schlüssel (E-030) der Person verwalten: Übersicht, Anlegen, Widerrufen. */
final class DeviceController
{
    /** Wählbare Gültigkeit von Agenten-Schlüsseln in Tagen. */
    public const AGENT_DAYS = [30, 90, 180, 365];

    public function index(Ctx $c): Response
    {
        $all = $c->db()->all('SELECT id, kind, name, platform, can_write, can_delete, last_used_at, expires_at, revoked_at, created_at FROM api_tokens
            WHERE tenant_id = ? AND user_id = ? ORDER BY revoked_at IS NULL DESC, id DESC LIMIT 100', [$c->tenantId(), $c->userId()]);
        $rows = array_values(array_filter($all, fn($r) => $r['kind'] !== 'agent'));
        $agents = array_values(array_filter($all, fn($r) => $r['kind'] === 'agent'));
        $calUrl = $c->session->get('cal_url_once');
        $c->session->set('cal_url_once', null);   // nur einmal anzeigen
        $agentKey = $c->session->get('agent_key_once');
        $c->session->set('agent_key_once', null);
        return $c->render('account/devices', ['title' => 'Apps & Geräte', 'rows' => $rows, 'server' => rtrim($c->app->cfg['url'], '/'),
            'calendar' => (bool)$c->db()->value('SELECT calendar_token_hash FROM memberships WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $c->tenant['membership_id']]),
            'calUrl' => $calUrl, 'agents' => $agents, 'agentKey' => $agentKey, 'agentDays' => self::AGENT_DAYS]);
    }

    /**
     * Agenten-Schlüssel erstellen: handelt mit den Rechten dieser Mitgliedschaft, zusätzlich beschränkt auf
     * Leads, Unternehmen, Kontakte, Notizen/Aufgaben und auf die gewählten Rechte (lesen, schreiben, löschen).
     */
    public function agentKey(Ctx $c): Response
    {
        $name = mb_substr(trim($c->req->input('name')), 0, 120);
        $days = (int)$c->req->input('days', '90');
        $access = $c->req->input('access', 'write');
        if ($name === '' || !in_array($days, self::AGENT_DAYS, true) || !in_array($access, ['read', 'write'], true)) {
            $c->flash('error', 'Bitte einen Namen, eine Gültigkeit und die Rechte wählen.');
            return $c->redirect($c->t('/devices') . '#agenten');
        }
        $active = (int)$c->db()->value("SELECT COUNT(*) FROM api_tokens WHERE tenant_id = ? AND user_id = ? AND kind = 'agent' AND revoked_at IS NULL AND expires_at > ?",
            [$c->tenantId(), $c->userId(), utc_now()]);
        if ($active >= 10) {
            $c->flash('error', 'Höchstens 10 aktive Agenten-Schlüssel je Person. Bitte zuerst einen nicht mehr benötigten widerrufen.');
            return $c->redirect($c->t('/devices') . '#agenten');
        }
        $write = $access === 'write';
        $delete = $write && $c->req->input('can_delete') === '1';
        $token = 'crm_' . random_token(32);
        $id = $c->db()->insert('api_tokens', ['tenant_id' => $c->tenantId(), 'user_id' => $c->userId(), 'membership_id' => (int)$c->tenant['membership_id'],
            'kind' => 'agent', 'name' => $name, 'platform' => 'Agent', 'can_write' => (int)$write, 'can_delete' => (int)$delete,
            'token_hash' => hash('sha256', $token), 'expires_at' => gmdate('Y-m-d H:i:s', time() + $days * 86400), 'created_at' => utc_now()]);
        \App\Crm\Support::audit($c, 'api.agent_key_created', 'token', $id, ['name' => $name, 'days' => $days, 'write' => $write, 'delete' => $delete]);
        $c->session->set('agent_key_once', $token);
        $c->flash('success', 'Agenten-Schlüssel erstellt. Er wird nur jetzt angezeigt.');
        return $c->redirect($c->t('/devices') . '#agenten');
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
            throw new HttpException(404, 'Gerät oder Schlüssel nicht gefunden.');
        }
        \App\Crm\Support::audit($c, 'api.token_revoked', 'token', $c->id());
        $agent = $c->db()->value('SELECT kind FROM api_tokens WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $c->id()]) === 'agent';
        $c->flash('success', $agent ? 'Agenten-Schlüssel widerrufen. Er funktioniert ab sofort nicht mehr.' : 'Gerät abgemeldet. Die App muss sich neu anmelden.');
        return $c->redirect($c->t('/devices'));
    }
}
