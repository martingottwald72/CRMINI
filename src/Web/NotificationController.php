<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Ctx;
use App\Core\Response;

/** Persönliche Benachrichtigungen (aus Workflows, SLA, Zuweisungen, Verlängerungen). */
final class NotificationController
{
    public function index(Ctx $c): Response
    {
        $rows = $c->db()->all('SELECT * FROM notifications WHERE tenant_id = ? AND user_id = ? ORDER BY id DESC LIMIT 100', [$c->tenantId(), $c->userId()]);
        return $c->render('account/notifications', ['title' => 'Benachrichtigungen', 'rows' => $rows]);
    }

    public function read(Ctx $c): Response
    {
        $id = (int)$c->req->input('id');
        $c->db()->run('UPDATE notifications SET read_at = ?, updated_at = ? WHERE tenant_id = ? AND user_id = ? AND read_at IS NULL' . ($id ? ' AND id = ?' : ''),
            $id ? [utc_now(), utc_now(), $c->tenantId(), $c->userId(), $id] : [utc_now(), utc_now(), $c->tenantId(), $c->userId()]);
        $link = $id ? $c->db()->value('SELECT link FROM notifications WHERE tenant_id = ? AND user_id = ? AND id = ?', [$c->tenantId(), $c->userId(), $id]) : null;
        return $c->redirect($link && preg_match('#^/[a-z]+/[0-9]*$#', $link) ? $c->t($link) : $c->t('/notifications'));
    }
}
