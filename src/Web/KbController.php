<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Response;
use App\Crm\Support;

/** Wissensdatenbank für Service und Vertrieb (Lösungen, Antworten, Anleitungen). */
final class KbController
{
    public const STATUS = ['draft' => 'Entwurf', 'published' => 'Veröffentlicht', 'archived' => 'Archiviert'];

    public function index(Ctx $c): Response
    {
        [$w, $p] = $c->authz()->scopeSql('kb', 'read', 'x');
        $q = $c->req->q('q');
        if ($q !== '') {
            $w .= " AND (LOWER(x.title) LIKE LOWER(?) ESCAPE '!' OR LOWER(x.body) LIKE LOWER(?) ESCAPE '!' OR LOWER(COALESCE(x.category,'')) LIKE LOWER(?) ESCAPE '!')";
            array_push($p, Support::like($q), Support::like($q), Support::like($q));
        }
        $rows = $c->db()->all("SELECT x.* FROM kb_articles x WHERE $w AND x.status <> 'archived' ORDER BY COALESCE(x.category, 'zzz'), x.title LIMIT 300", $p);
        return $c->render('service/kb/index', ['title' => 'Wissensdatenbank', 'rows' => $rows, 'q' => $q]);
    }

    public function show(Ctx $c): Response
    {
        $a = $c->authz()->find('kb', $c->id());
        $c->db()->run('UPDATE kb_articles SET views = views + 1 WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $a['id']]);
        return $c->render('service/kb/show', ['title' => $a['title'], 'a' => $a, 'canEdit' => $c->authz()->can('kb', 'update', $a)]);
    }

    public function create(Ctx $c, array $row = [], ?string $error = null): Response
    {
        return $c->render('service/kb/form', ['title' => 'Neuer Artikel', 'row' => $row + ['status' => 'draft'], 'error' => $error]);
    }

    public function edit(Ctx $c, ?array $override = null, ?string $error = null): Response
    {
        $row = ($override ?? []) + $c->authz()->find('kb', $c->id(), 'update');
        return $c->render('service/kb/form', ['title' => 'Artikel bearbeiten', 'row' => $row, 'error' => $error]);
    }

    public function store(Ctx $c): Response
    {
        return Support::form($c, function () use ($c) {
            $now = utc_now();
            $id = $c->db()->insert('kb_articles', $this->input($c) + Support::ownership($c, 'kb') + ['tenant_id' => $c->tenantId(), 'created_at' => $now, 'updated_at' => $now]);
            $c->flash('success', 'Artikel gespeichert.');
            return $c->redirect($c->t("/kb/$id"));
        }, fn($err) => $this->create($c, $c->req->post, $err));
    }

    public function update(Ctx $c): Response
    {
        $row = $c->authz()->find('kb', $c->id(), 'update');
        return Support::form($c, function () use ($c, $row) {
            if (!Support::updateVersioned($c, 'kb_articles', $row, $this->input($c))) {
                return $this->edit($c, $c->req->post, 'Der Artikel wurde zwischenzeitlich geändert.');
            }
            $c->flash('success', 'Artikel gespeichert.');
            return $c->redirect($c->t('/kb/' . $row['id']));
        }, fn($err) => $this->edit($c, $c->req->post, $err));
    }

    public function vote(Ctx $c): Response
    {
        $a = $c->authz()->find('kb', $c->id());
        $col = $c->req->input('helpful') === '1' ? 'helpful_yes' : 'helpful_no';
        $c->db()->run("UPDATE kb_articles SET $col = $col + 1 WHERE tenant_id = ? AND id = ?", [$c->tenantId(), $a['id']]);
        $c->flash('success', 'Danke für die Rückmeldung.');
        return $c->redirect($c->t('/kb/' . $a['id']));
    }

    private function input(Ctx $c): array
    {
        Support::required($c->req->input('title'), 'Titel');
        Support::required($c->req->input('body'), 'Inhalt');
        $st = $c->req->input('status');
        if (!isset(self::STATUS[$st])) {
            throw new HttpException(422, 'Ungültiger Status.');
        }
        return ['title' => mb_substr($c->req->input('title'), 0, 190), 'body' => mb_substr($c->req->input('body'), 0, 50000),
            'category' => Support::str($c, 'category', 80), 'status' => $st, 'is_public' => $c->req->input('is_public') === '1' ? 1 : 0];
    }
}
