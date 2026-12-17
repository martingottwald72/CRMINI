<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Response;
use App\Crm\Support;
use App\Marketing\Forms;

/** Verwaltung der öffentlichen Webformulare (Web-to-Lead, Kontakt/Service). */
final class WebFormController
{
    public function index(Ctx $c): Response
    {
        $rows = $c->db()->all('SELECT f.*, (SELECT COUNT(*) FROM form_submissions s WHERE s.tenant_id = f.tenant_id AND s.form_id = f.id) AS submissions,
            (SELECT COUNT(*) FROM form_submissions s WHERE s.tenant_id = f.tenant_id AND s.form_id = f.id AND s.confirmed_at IS NOT NULL) AS confirmed,
            ca.name AS campaign_name FROM web_forms f LEFT JOIN campaigns ca ON ca.tenant_id = f.tenant_id AND ca.id = f.campaign_id WHERE f.tenant_id = ? ORDER BY f.name', [$c->tenantId()]);
        return $c->render('marketing/forms/index', ['title' => 'Webformulare', 'rows' => $rows, 'base' => rtrim($c->app->cfg['url'], '/')]);
    }

    public function create(Ctx $c, array $row = [], ?string $error = null): Response
    {
        return $c->render('marketing/forms/form', $this->vars($c, 'Neues Webformular', $row + ['target' => 'lead', 'double_opt_in' => 1, 'is_active' => 1,
            'consent_text' => 'Ich willige ein, dass mich ' . $c->tenant['name'] . ' per E-Mail zu Angeboten informiert. Die Einwilligung kann ich jederzeit widerrufen.',
            'success_text' => 'Vielen Dank! Bitte bestätigen Sie Ihre Anfrage über den Link in der E-Mail, die wir Ihnen gerade gesendet haben.'], $error));
    }

    public function edit(Ctx $c, ?array $row = null, ?string $error = null): Response
    {
        $row ??= $this->find($c);
        return $c->render('marketing/forms/form', $this->vars($c, 'Webformular bearbeiten', $row, $error));
    }

    public function store(Ctx $c): Response
    {
        return Support::form($c, function () use ($c) {
            $now = utc_now();
            $c->db()->insert('web_forms', $this->input($c) + ['tenant_id' => $c->tenantId(), 'public_token' => bin2hex(random_bytes(16)), 'created_at' => $now, 'updated_at' => $now]);
            $c->flash('success', 'Webformular angelegt. Den Link finden Sie in der Übersicht.');
            return $c->redirect($c->t('/forms'));
        }, fn($err) => $this->create($c, $c->req->post, $err));
    }

    public function update(Ctx $c): Response
    {
        $row = $this->find($c);
        return Support::form($c, function () use ($c, $row) {
            $c->db()->update('web_forms', $this->input($c) + ['updated_at' => utc_now()], 'tenant_id = ? AND id = ?', [$c->tenantId(), $row['id']]);
            $c->flash('success', 'Webformular gespeichert.');
            return $c->redirect($c->t('/forms'));
        }, fn($err) => $this->edit($c, ['id' => $row['id']] + $c->req->post, $err));
    }

    /** Einbindung auf der eigenen Website: Variante und Breite wählen, HTML kopieren (E-032). Nur Lesen – GET. */
    public function embed(Ctx $c): Response
    {
        $row = $this->find($c);
        $o = $this->embedOptions($c);
        $code = Forms::embedCode($row, (string)$c->app->cfg['url'], $o['variant'], $o['width'], $o['height']);
        return $c->render('marketing/forms/embed', ['title' => 'Auf Website einbinden', 'row' => $row, 'code' => $code, 'variants' => Forms::EMBED_VARIANTS] + $o);
    }

    /** Vorschau des erzeugten HTML als eigenes Dokument (nur für den Vorschaurahmen; Absenden per CSP und sandbox gesperrt). */
    public function embedPreview(Ctx $c): Response
    {
        $row = $this->find($c);
        $o = $this->embedOptions($c);
        $code = Forms::embedCode($row, (string)$c->app->cfg['url'], $o['variant'], $o['width'], $o['height']);
        $html = '<!doctype html><html lang="de"><head><meta charset="utf-8"><title>Vorschau</title></head><body style="margin:16px;font-family:system-ui,sans-serif;background:#fff">'
            . $code . '</body></html>';
        return new Response($html, 200, ['Content-Type' => 'text/html; charset=utf-8',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; frame-src 'self'; form-action 'none'; frame-ancestors 'self'; base-uri 'none'"]);
    }

    /** @return array{variant: string, width: string, height: int} */
    private function embedOptions(Ctx $c): array
    {
        $v = $c->req->q('variant', 'plain');
        return ['variant' => isset(Forms::EMBED_VARIANTS[$v]) ? $v : 'plain', 'width' => Forms::embedWidth($c->req->q('width', '100%')),
            'height' => Forms::embedHeight($c->req->q('height', '720'))];
    }

    private function find(Ctx $c): array
    {
        return $c->db()->one('SELECT * FROM web_forms WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $c->id()]) ?? throw new HttpException(404, 'Formular nicht gefunden.');
    }

    private function vars(Ctx $c, string $title, array $row, ?string $error): array
    {
        $tid = $c->tenantId();
        return ['title' => $title, 'row' => $row, 'error' => $error,
            'campaigns' => array_column($c->db()->all("SELECT id, name FROM campaigns WHERE tenant_id = ? AND deleted_at IS NULL AND status IN ('planned','active','paused') ORDER BY name", [$tid]), 'name', 'id'),
            'areas' => array_column($c->db()->all('SELECT id, name FROM areas WHERE tenant_id = ? ORDER BY position', [$tid]), 'name', 'id')];
    }

    private function input(Ctx $c): array
    {
        Support::required($c->req->input('name'), 'Name');
        $target = $c->req->input('target') === 'case' ? 'case' : 'lead';
        $consent = $c->req->input('consent_text');
        if ($target === 'lead') {
            Support::required($consent, 'Einwilligungstext');
        }
        $tid = $c->tenantId();
        $camp = (int)$c->req->input('campaign_id') ?: null;
        if ($camp && !$c->db()->value('SELECT 1 FROM campaigns WHERE tenant_id = ? AND id = ?', [$tid, $camp])) {
            throw new HttpException(422, 'Unbekannte Kampagne.');
        }
        $area = (int)$c->req->input('area_id') ?: null;
        if ($area && !$c->db()->value('SELECT 1 FROM areas WHERE tenant_id = ? AND id = ?', [$tid, $area])) {
            throw new HttpException(422, 'Unbekannter Bereich.');
        }
        return ['name' => mb_substr($c->req->input('name'), 0, 120), 'target' => $target, 'campaign_id' => $camp, 'area_id' => $area,
            'double_opt_in' => $target === 'lead' ? 1 : (int)!empty($c->req->post['double_opt_in']), 'is_active' => (int)!empty($c->req->post['is_active']),
            'consent_text' => mb_substr($consent ?: '–', 0, 500), 'success_text' => Support::str($c, 'success_text', 500)];
    }
}
