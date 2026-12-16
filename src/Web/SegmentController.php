<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Response;
use App\Crm\Support;
use App\Marketing\Segments;

/** Zielgruppen: gespeicherte Filter über Kontakte/Leads mit Vorschau (im eigenen Sichtbereich). */
final class SegmentController
{
    public function index(Ctx $c): Response
    {
        $rows = $c->db()->all('SELECT * FROM segments WHERE tenant_id = ? ORDER BY name', [$c->tenantId()]);
        foreach ($rows as &$r) {
            $r['count'] = count(Segments::ids($c->db(), $c->tenantId(), $r, $c->authz()->scopeSql($r['entity'], 'read', 'x')));
        }
        return $c->render('marketing/segments/index', ['title' => 'Zielgruppen', 'rows' => $rows]);
    }

    public function create(Ctx $c, array $row = [], ?string $error = null): Response
    {
        return $c->render('marketing/segments/form', ['title' => 'Neue Zielgruppe', 'row' => $row + ['entity' => $c->req->q('entity', 'contact'), 'match_mode' => 'all', 'rules' => '[]'], 'error' => $error, 'preview' => null]);
    }

    public function edit(Ctx $c, ?string $error = null): Response
    {
        $row = $this->find($c);
        $ids = Segments::ids($c->db(), $c->tenantId(), $row, $c->authz()->scopeSql($row['entity'], 'read', 'x'), 50);
        $table = $row['entity'] === 'lead' ? 'leads' : 'contacts';
        $preview = $ids ? $c->db()->all("SELECT * FROM $table WHERE tenant_id = ? AND id IN (" . \App\Core\Db::placeholders(count($ids)) . ') ORDER BY id', [$c->tenantId(), ...$ids]) : [];
        $total = count(Segments::ids($c->db(), $c->tenantId(), $row, $c->authz()->scopeSql($row['entity'], 'read', 'x')));
        return $c->render('marketing/segments/form', ['title' => $row['name'], 'row' => $row, 'error' => $error, 'preview' => $preview, 'total' => $total]);
    }

    public function store(Ctx $c): Response
    {
        return Support::form($c, function () use ($c) {
            $now = utc_now();
            $id = $c->db()->insert('segments', $this->input($c) + ['tenant_id' => $c->tenantId(), 'created_at' => $now, 'updated_at' => $now]);
            $c->flash('success', 'Zielgruppe gespeichert – Vorschau unten.');
            return $c->redirect($c->t("/segments/$id"));
        }, fn($err) => $this->create($c, ['rules' => json_encode($c->req->post['rules'] ?? [])] + $c->req->post, $err));
    }

    public function update(Ctx $c): Response
    {
        $row = $this->find($c);
        return Support::form($c, function () use ($c, $row) {
            $c->db()->update('segments', $this->input($c) + ['updated_at' => utc_now()], 'tenant_id = ? AND id = ?', [$c->tenantId(), $row['id']]);
            $c->flash('success', 'Zielgruppe gespeichert.');
            return $c->redirect($c->t('/segments/' . $row['id']));
        }, fn($err) => $this->edit($c, $err));
    }

    private function find(Ctx $c): array
    {
        return $c->db()->one('SELECT * FROM segments WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $c->id()]) ?? throw new HttpException(404, 'Zielgruppe nicht gefunden.');
    }

    private function input(Ctx $c): array
    {
        $name = $c->req->input('name');
        Support::required($name, 'Name');
        $entity = $c->req->input('entity') === 'lead' ? 'lead' : 'contact';
        $rules = Segments::validate($entity, is_array($c->req->post['rules'] ?? null) ? $c->req->post['rules'] : []);
        return ['name' => mb_substr($name, 0, 120), 'entity' => $entity, 'match_mode' => $c->req->input('match_mode') === 'any' ? 'any' : 'all',
            'rules' => json_encode($rules, JSON_UNESCAPED_UNICODE), 'description' => Support::str($c, 'description', 255)];
    }

    /** NPS-Umfrage an die Kontakte dieser Zielgruppe (Recht marketing.send, Sichtbereich Kontakte). */
    public function nps(Ctx $c): Response
    {
        $c->authz()->require('marketing.send');
        $seg = $c->db()->one('SELECT * FROM segments WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $c->id()]) ?? throw new HttpException(404, 'Zielgruppe nicht gefunden.');
        if ($seg['entity'] !== 'contact') {
            throw new HttpException(422, 'NPS-Umfragen gehen an Kontakte. Bitte eine Kontakt-Zielgruppe wählen.');
        }
        $ids = \App\Marketing\Segments::ids($c->db(), $c->tenantId(), $seg, $c->authz()->scopeSql('contact', 'read', 'x'));
        $r = \App\Service\Surveys::sendNpsToContacts($c->db(), $c->tenantId(), $ids);
        \App\Crm\Support::audit($c, 'survey.nps_bulk', 'segment', (int)$seg['id'], $r);
        $c->flash('success', "NPS-Umfrage an {$r['sent']} Kontakte versendet. {$r['skipped']} übersprungen (ohne Werbeeinwilligung, gesperrt oder in den letzten 90 Tagen befragt).");
        return $c->redirect($c->t('/segments/' . $seg['id']));
    }
}
