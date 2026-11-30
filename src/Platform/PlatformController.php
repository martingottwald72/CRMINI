<?php
declare(strict_types=1);

namespace App\Platform;

use App\Core\Audit;
use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Response;
use App\Tenancy\Invitations;
use App\Tenancy\Provisioner;

/**
 * Betreiberbereich: Mandanten anlegen, Status ändern. Zeigt nur technische Metadaten –
 * kein Zugriff auf CRM-Inhalte der Mandanten.
 */
final class PlatformController
{
    public const STATUS = ['trial' => 'Testphase', 'active' => 'Aktiv', 'suspended' => 'Gesperrt', 'cancelled' => 'Gekündigt'];

    public function index(Ctx $c): Response
    {
        $rows = $c->db()->all(
            "SELECT t.id, t.slug, t.name, t.status, t.is_demo, t.plan, t.created_at,
               (SELECT COUNT(*) FROM memberships m WHERE m.tenant_id = t.id AND m.status = 'active') AS members
             FROM tenants t ORDER BY t.created_at"
        );
        return $c->render('platform/index', ['title' => 'Plattformbetrieb', 'rows' => $rows]);
    }

    public function create(Ctx $c, array $row = [], ?string $error = null): Response
    {
        return $c->render('platform/form', ['title' => 'Mandant anlegen', 'row' => $row, 'error' => $error], $error ? 422 : 200);
    }

    /** Geführte Anlage: Mandant + Standardrollen/Pipeline/Team + Einladung der ersten Administration. */
    public function store(Ctx $c): Response
    {
        $name = $c->req->input('name');
        $slug = $c->req->input('slug') ?: slugify($name);
        $email = $c->req->input('admin_email');
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->create($c, $c->req->post, 'Bitte Namen und eine gültige E-Mail-Adresse der ersten Administration angeben.');
        }
        if ($c->db()->value('SELECT 1 FROM tenants WHERE slug = ?', [$slug])) {
            return $this->create($c, $c->req->post, 'Dieses Kürzel ist bereits vergeben.');
        }
        $status = $c->req->input('status') === 'trial' ? 'trial' : 'active';
        try {
            $prov = new Provisioner($c->db());
            $tid = $prov->create(mb_substr($name, 0, 190), $slug, $c->req->input('is_demo') === '1', 'pilot', $status);
        } catch (\InvalidArgumentException) {
            return $this->create($c, $c->req->post, 'Das Kürzel darf nur Kleinbuchstaben, Ziffern und Bindestriche enthalten (2–59 Zeichen).');
        }
        $svc = new Invitations($c->db(), $c->app->cfg, $c->app->mailer);
        $inv = $svc->create($tid, $email, $prov->roleId($tid, 'admin'), $c->userId());
        $res = $svc->send($inv['id'], $inv['token']);
        (new Audit($c->db()))->platform($c->userId(), 'tenant.created', $tid, ['slug' => $slug, 'invite_send' => $res['accepted'] ? 'accepted' : 'failed']);
        $c->flash($res['accepted'] ? 'success' : 'error', $res['accepted']
            ? "Mandant „{$name}“ angelegt. Einladung an den Mailserver übergeben."
            : "Mandant „{$name}“ angelegt, Einladung konnte nicht versendet werden ({$res['info']}).");
        return $c->redirect('/platform');
    }

    public function status(Ctx $c): Response
    {
        $status = $c->req->input('status');
        if (!isset(self::STATUS[$status])) {
            throw new HttpException(422, 'Unbekannter Status.');
        }
        $n = $c->db()->run('UPDATE tenants SET status = ?, updated_at = ? WHERE id = ?', [$status, utc_now(), $c->id()])->rowCount();
        if ($n !== 1) {
            throw new HttpException(404, 'Mandant nicht gefunden.');
        }
        (new Audit($c->db()))->platform($c->userId(), 'tenant.status', $c->id(), ['status' => $status]);
        $c->flash('success', 'Status geändert: ' . self::STATUS[$status] . '.');
        return $c->redirect('/platform');
    }
}
