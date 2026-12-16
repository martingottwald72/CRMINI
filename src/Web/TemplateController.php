<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Response;
use App\Crm\Support;

/** E-Mail-Vorlagen mit Platzhaltern {{first_name}}, {{last_name}}, {{company}}, {{tenant}}. */
final class TemplateController
{
    public function index(Ctx $c): Response
    {
        return $c->render('marketing/templates/index', ['title' => 'E-Mail-Vorlagen',
            'rows' => $c->db()->all('SELECT * FROM message_templates WHERE tenant_id = ? ORDER BY name', [$c->tenantId()])]);
    }

    public function create(Ctx $c, array $row = [], ?string $error = null): Response
    {
        return $c->render('marketing/templates/form', ['title' => 'Neue Vorlage', 'row' => $row, 'error' => $error]);
    }

    public function edit(Ctx $c, ?array $row = null, ?string $error = null): Response
    {
        $row ??= $this->find($c);
        return $c->render('marketing/templates/form', ['title' => 'Vorlage bearbeiten', 'row' => $row, 'error' => $error]);
    }

    public function store(Ctx $c): Response
    {
        return Support::form($c, function () use ($c) {
            $now = utc_now();
            $c->db()->insert('message_templates', $this->input($c) + ['tenant_id' => $c->tenantId(), 'channel' => 'email', 'created_at' => $now, 'updated_at' => $now]);
            $c->flash('success', 'Vorlage gespeichert.');
            return $c->redirect($c->t('/templates'));
        }, fn($err) => $this->create($c, $c->req->post, $err));
    }

    public function update(Ctx $c): Response
    {
        $row = $this->find($c);
        return Support::form($c, function () use ($c, $row) {
            $c->db()->update('message_templates', $this->input($c) + ['updated_at' => utc_now()], 'tenant_id = ? AND id = ?', [$c->tenantId(), $row['id']]);
            $c->flash('success', 'Vorlage gespeichert.');
            return $c->redirect($c->t('/templates'));
        }, fn($err) => $this->edit($c, ['id' => $row['id']] + $c->req->post, $err));
    }

    private function find(Ctx $c): array
    {
        return $c->db()->one('SELECT * FROM message_templates WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $c->id()]) ?? throw new HttpException(404, 'Vorlage nicht gefunden.');
    }

    private function input(Ctx $c): array
    {
        foreach (['name' => 'Name', 'subject' => 'Betreff', 'body' => 'Text'] as $k => $l) {
            Support::required($c->req->input($k), $l);
        }
        return ['name' => mb_substr($c->req->input('name'), 0, 120), 'subject' => mb_substr($c->req->input('subject'), 0, 190), 'body' => mb_substr($c->req->input('body'), 0, 20000)];
    }
}
