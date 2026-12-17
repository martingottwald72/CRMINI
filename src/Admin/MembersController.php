<?php
declare(strict_types=1);

namespace App\Admin;

use App\Core\Audit;
use App\Core\Ctx;
use App\Core\Db;
use App\Core\HttpException;
use App\Core\Response;
use App\Tenancy\Invitations;

/** Mandantenadministration: Mitglieder, Rollen, Teams, Einladungen – ausschließlich im aktiven Mandanten. */
final class MembersController
{
    public function index(Ctx $c, ?string $error = null): Response
    {
        $tid = $c->tenantId();
        $db = $c->db();
        $members = $db->all(
            'SELECT m.id, m.status, u.id AS user_id, u.name, u.email FROM memberships m JOIN users u ON u.id = m.user_id
             WHERE m.tenant_id = ? ORDER BY u.name', [$tid]
        );
        $roleMap = [];
        foreach ($db->all('SELECT membership_id, role_id FROM membership_roles WHERE tenant_id = ?', [$tid]) as $r) {
            $roleMap[$r['membership_id']][] = (int)$r['role_id'];
        }
        $teamMap = [];
        foreach ($db->all('SELECT membership_id, team_id FROM team_members WHERE tenant_id = ?', [$tid]) as $r) {
            $teamMap[$r['membership_id']][] = (int)$r['team_id'];
        }
        return $c->render('admin/members', [
            'title' => 'Nutzer & Rollen', 'members' => $members, 'roleMap' => $roleMap, 'teamMap' => $teamMap, 'error' => $error,
            'roles' => $db->all('SELECT id, role_key, name FROM roles WHERE tenant_id = ? ORDER BY id', [$tid]),
            'teams' => $db->all('SELECT id, name FROM teams WHERE tenant_id = ? ORDER BY name', [$tid]),
            'invitations' => $db->all(
                "SELECT i.id, i.email, i.status, i.send_status, i.expires_at, i.created_at, r.name AS role_name FROM invitations i
                 JOIN roles r ON r.tenant_id = i.tenant_id AND r.id = i.role_id WHERE i.tenant_id = ? AND i.status = 'pending' ORDER BY i.created_at DESC", [$tid]),
        ], $error ? 422 : 200);
    }

    public function invite(Ctx $c): Response
    {
        $svc = new Invitations($c->db(), $c->app->cfg, $c->app->mailer);
        $roleId = (int)$c->req->input('role_id');
        try {
            $new = $svc->create($c->tenantId(), $c->req->input('email'), $roleId, $c->userId());
        } catch (HttpException $e) {
            return $this->index($c, $e->getMessage());
        }
        $res = $svc->send($new['id'], $new['token']);
        $c->flash($res['accepted'] ? 'success' : 'error', $res['accepted']
            ? 'Einladung erstellt und an den Mailserver übergeben.'
            : 'Einladung erstellt, der Versand ist fehlgeschlagen (' . $res['info'] . '). Sie können sie neu ausstellen.');
        return $c->redirect($c->t('/admin/members'));
    }

    public function revoke(Ctx $c): Response
    {
        (new Invitations($c->db(), $c->app->cfg, $c->app->mailer))->revoke($c->tenantId(), $c->id(), $c->userId());
        $c->flash('success', 'Einladung widerrufen.');
        return $c->redirect($c->t('/admin/members'));
    }

    public function reissue(Ctx $c): Response
    {
        $r = (new Invitations($c->db(), $c->app->cfg, $c->app->mailer))->reissue($c->tenantId(), $c->id(), $c->userId());
        $c->flash($r['result']['accepted'] ? 'success' : 'error', $r['result']['accepted'] ? 'Einladung neu ausgestellt und versendet.' : 'Neuausstellung erstellt, Versand fehlgeschlagen.');
        return $c->redirect($c->t('/admin/members'));
    }

    /** Rollen, Teams und Status einer Mitgliedschaft. Schützt die letzte Administration. */
    public function update(Ctx $c): Response
    {
        $tid = $c->tenantId();
        $mid = $c->id();
        $db = $c->db();
        $m = $db->one('SELECT * FROM memberships WHERE tenant_id = ? AND id = ?', [$tid, $mid]);
        if (!$m) {
            throw new HttpException(404, 'Mitglied nicht gefunden.');
        }
        $roleIds = $c->req->inputIds('role_ids');
        $teamIds = $c->req->inputIds('team_ids');
        $status = $c->req->input('status') === 'suspended' ? 'suspended' : 'active';
        $valid = array_map('intval', array_column($db->all('SELECT id FROM roles WHERE tenant_id = ?', [$tid]), 'id'));
        $validTeams = array_map('intval', array_column($db->all('SELECT id FROM teams WHERE tenant_id = ?', [$tid]), 'id'));
        if (array_diff($roleIds, $valid) || array_diff($teamIds, $validTeams)) {
            throw new HttpException(422, 'Ungültige Rolle oder ungültiges Team.');
        }
        try {
            $db->tx(function (Db $db) use ($tid, $mid, $roleIds, $teamIds, $status): void {
                $db->run('DELETE FROM membership_roles WHERE tenant_id = ? AND membership_id = ?', [$tid, $mid]);
                foreach ($roleIds as $rid) {
                    $db->insert('membership_roles', ['tenant_id' => $tid, 'membership_id' => $mid, 'role_id' => $rid]);
                }
                $db->run('DELETE FROM team_members WHERE tenant_id = ? AND membership_id = ?', [$tid, $mid]);
                foreach ($teamIds as $team) {
                    $db->insert('team_members', ['tenant_id' => $tid, 'team_id' => $team, 'membership_id' => $mid]);
                }
                // gesperrt/entfernt: Kalender-Abo endet (ein alter Link darf nach Reaktivierung nicht wieder gelten)
                $db->run("UPDATE memberships SET status = ?, calendar_token_hash = CASE WHEN ? = 'active' THEN calendar_token_hash ELSE NULL END WHERE tenant_id = ? AND id = ?", [$status, $status, $tid, $mid]);
                if (self::adminCount($db, $tid) < 1) {
                    throw new HttpException(422, 'Die letzte Administration kann nicht entfernt oder gesperrt werden.');
                }
            });
        } catch (HttpException $e) {
            if ($e->status === 422) {
                return $this->index($c, $e->getMessage());
            }
            throw $e;
        }
        (new Audit($db))->log($tid, $c->userId(), 'membership.updated', 'membership', $mid, ['roles' => $roleIds, 'teams' => $teamIds, 'status' => $status]);
        $c->flash('success', 'Mitglied aktualisiert.');
        return $c->redirect($c->t('/admin/members'));
    }

    public function createTeam(Ctx $c): Response
    {
        $name = mb_substr($c->req->input('name'), 0, 100);
        if ($name === '') {
            return $this->index($c, 'Bitte einen Teamnamen angeben.');
        }
        try {
            $id = $c->db()->insert('teams', ['tenant_id' => $c->tenantId(), 'name' => $name]);
        } catch (\PDOException $e) {
            if ($c->db()->isUniqueViolation($e)) {
                return $this->index($c, 'Ein Team mit diesem Namen gibt es bereits.');
            }
            throw $e;
        }
        (new Audit($c->db()))->log($c->tenantId(), $c->userId(), 'team.created', 'team', $id);
        $c->flash('success', 'Team angelegt.');
        return $c->redirect($c->t('/admin/members'));
    }

    /** Aktive Mitgliedschaften mit aktivem Konto und Recht users.admin. */
    public static function adminCount(Db $db, int $tid): int
    {
        return (int)$db->value(
            "SELECT COUNT(DISTINCT m.id) FROM memberships m
             JOIN users u ON u.id = m.user_id AND u.status = 'active'
             JOIN membership_roles mr ON mr.tenant_id = m.tenant_id AND mr.membership_id = m.id
             JOIN role_permissions rp ON rp.tenant_id = mr.tenant_id AND rp.role_id = mr.role_id AND rp.permission = 'users.admin'
             WHERE m.tenant_id = ? AND m.status = 'active'", [$tid]
        );
    }
}
