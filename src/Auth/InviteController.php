<?php
declare(strict_types=1);

namespace App\Auth;

use App\Core\Auth;
use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Response;
use App\Tenancy\Invitations;

/**
 * GET zeigt nur das Formular (verbraucht nichts). Annahme ausschließlich per POST.
 * Fälle: (a) angemeldet mit passender E-Mail → beitreten; (b) Konto existiert → Passwort bestätigen;
 * (c) kein Konto → Konto mit Passwort anlegen (Besitz der Adresse ist durch den Link belegt).
 */
final class InviteController
{
    public function show(Ctx $c): Response
    {
        $inv = $this->service($c)->findValid($c->params['token']);
        if (!$inv) {
            throw new HttpException(410, 'Diese Einladung ist ungültig, abgelaufen oder bereits verwendet.');
        }
        return $c->render('auth/invite', ['title' => 'Einladung annehmen'] + $this->viewData($c, $inv), 200, 'layout-plain');
    }

    public function accept(Ctx $c): Response
    {
        $token = $c->params['token'];
        $svc = $this->service($c);
        $inv = $svc->findValid($token);
        if (!$inv) {
            throw new HttpException(410, 'Diese Einladung ist ungültig, abgelaufen oder bereits verwendet.');
        }
        $data = $this->viewData($c, $inv);
        $db = $c->db();

        if ($data['mode'] === 'wrong_user') {
            throw new HttpException(403, 'Sie sind mit einem anderen Konto angemeldet. Bitte abmelden und den Link erneut öffnen.');
        }
        if ($data['mode'] === 'logged_in') {
            $userId = $c->userId();
        } elseif ($data['mode'] === 'existing') {
            $user = (new Auth($db))->attempt($inv['email'], (string)($c->req->post['password'] ?? ''), $c->req->ip);
            if (!$user) {
                return $c->render('auth/invite', ['title' => 'Einladung annehmen', 'error' => 'Das Passwort ist nicht korrekt.'] + $data, 422, 'layout-plain');
            }
            $userId = (int)$user['id'];
        } else {
            $pw = (string)($c->req->post['password'] ?? '');
            $problem = Auth::passwordProblem($pw, (string)($c->req->post['password_confirm'] ?? ''));
            $name = $c->req->input('name');
            if ($name === '') {
                $problem = 'Bitte einen Namen angeben.';
            }
            if ($problem) {
                return $c->render('auth/invite', ['title' => 'Einladung annehmen', 'error' => $problem, 'name' => $name] + $data, 422, 'layout-plain');
            }
            $now = utc_now();
            $userId = $db->insert('users', [
                'email' => $inv['email'], 'name' => mb_substr($name, 0, 190), 'password_hash' => Auth::hash($pw),
                'status' => 'active', 'is_operator' => 0, 'session_epoch' => 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        $result = $svc->accept($token, $userId);
        $user = $db->one('SELECT * FROM users WHERE id = ?', [$userId]);
        $c->session->regenerate();
        $c->session->set('uid', $userId);
        $c->session->set('epoch', (int)$user['session_epoch']);
        $c->session->set('login_at', $c->session->get('login_at', time()));
        $c->session->set('last_seen', time());
        $c->flash('success', 'Willkommen! Sie sind jetzt Mitglied von „' . $inv['tenant_name'] . '“.');
        return $c->redirect('/t/' . $result['tenant_slug']);
    }

    private function service(Ctx $c): Invitations
    {
        return new Invitations($c->db(), $c->app->cfg, $c->app->mailer);
    }

    private function viewData(Ctx $c, array $inv): array
    {
        $existing = (bool)$c->db()->value('SELECT 1 FROM users WHERE email = ?', [$inv['email']]);
        $mode = $c->user ? ($c->user['email'] === $inv['email'] ? 'logged_in' : 'wrong_user') : ($existing ? 'existing' : 'new');
        return ['inv' => $inv, 'mode' => $mode, 'token' => $c->params['token']];
    }
}
