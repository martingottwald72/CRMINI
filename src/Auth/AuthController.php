<?php
declare(strict_types=1);

namespace App\Auth;

use App\Core\Auth;
use App\Core\Ctx;
use App\Core\Response;

final class AuthController
{
    public function form(Ctx $c): Response
    {
        if ($c->user) {
            return $c->redirect('/');
        }
        return $c->render('auth/login', ['title' => 'Anmelden', 'email' => ''], 200, 'layout-plain');
    }

    public function login(Ctx $c): Response
    {
        $email = $c->req->input('email');
        $user = (new Auth($c->db()))->attempt($email, (string)($c->req->post['password'] ?? ''), $c->req->ip);
        if (!$user) {
            return $c->render('auth/login', [
                'title' => 'Anmelden', 'email' => $email,
                'error' => 'E-Mail-Adresse oder Passwort ist nicht korrekt.',
            ], 422, 'layout-plain');
        }
        $after = (string)$c->session->get('after_login', '/');
        $c->session->regenerate();
        $c->session->set('uid', (int)$user['id']);
        $c->session->set('epoch', (int)$user['session_epoch']);
        $c->session->set('login_at', time());
        $c->session->set('last_seen', time());
        $c->session->remove('after_login');
        return $c->redirect(str_starts_with($after, '/') && !str_starts_with($after, '//') ? $after : '/');
    }

    public function logout(Ctx $c): Response
    {
        $c->session->destroy();
        $c->flash('success', 'Sie wurden abgemeldet.');
        return $c->redirect('/login');
    }

    public function home(Ctx $c): Response
    {
        $m = $c->memberships();
        $last = $c->session->get('last_tenant');
        foreach ($m as $row) {
            if ($row['slug'] === $last) {
                return $c->redirect('/t/' . $row['slug']);
            }
        }
        if (count($m) === 1) {
            return $c->redirect('/t/' . $m[0]['slug']);
        }
        return $c->redirect('/tenants');
    }

    public function tenants(Ctx $c): Response
    {
        return $c->render('auth/tenants', ['title' => 'Mandant wählen', 'list' => $c->memberships()], 200, 'layout-plain');
    }
}
