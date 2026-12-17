<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Ctx;
use App\Core\Response;

/** Änderungsprotokoll des Mandanten (users.admin): wer hat wann was getan. */
final class AuditController
{
    public function index(Ctx $c): Response
    {
        $w = 'a.tenant_id = ?';
        $p = [$c->tenantId()];
        $q = trim($c->req->q('q'));
        if ($q !== '') {
            $w .= " AND (a.action LIKE ? ESCAPE '!' OR a.resource LIKE ? ESCAPE '!')";
            array_push($p, \App\Crm\Support::like($q), \App\Crm\Support::like($q));
        }
        if ($uid = (int)$c->req->q('user')) {
            $w .= ' AND a.actor_user_id = ?';
            $p[] = $uid;
        }
        $rows = $c->db()->all("SELECT a.*, u.name AS actor FROM audit_log a LEFT JOIN users u ON u.id = a.actor_user_id WHERE $w ORDER BY a.id DESC LIMIT 500", $p);
        return $c->render('admin/audit', ['title' => 'Änderungsprotokoll', 'rows' => $rows, 'q' => $q, 'members' => \App\Crm\Support::members($c), 'user' => $uid]);
    }
}
