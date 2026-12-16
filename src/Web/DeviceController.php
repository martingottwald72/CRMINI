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
        return $c->render('account/devices', ['title' => 'Apps & Geräte', 'rows' => $rows, 'server' => rtrim($c->app->cfg['url'], '/')]);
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
