<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Ctx;
use App\Core\Db;
use App\Core\HttpException;
use App\Core\Response;
use App\Crm\QuoteController;
use App\Crm\Support;
use App\Sales\DocTemplates;
use App\Support\Logo;

/**
 * Vorlagen-Editor für Kundendokumente (E-040): Angebote, später Rechnungen. Recht: tenant.admin.
 * Vorschau mit synthetischen Beispieldaten im eigenen Rahmen (frame-ancestors 'self').
 */
final class DocTemplateController
{
    public function index(Ctx $c): Response
    {
        return $c->render('admin/doc-templates/index', ['title' => 'Dokumentvorlagen',
            'rows' => $c->db()->all('SELECT id, kind, name, is_default, updated_at FROM document_templates WHERE tenant_id = ? ORDER BY kind, is_default DESC, name', [$c->tenantId()])]);
    }

    public function create(Ctx $c, ?array $row = null, ?string $error = null): Response
    {
        $kind = $this->kind($c->req->input('kind') ?: $c->req->q('kind', 'quote'));
        $row ??= ['kind' => $kind, 'name' => '', 'is_default' => $this->hasAny($c, $kind) ? 0 : 1, 'logo_key' => '', 'version' => 0,
            'config' => DocTemplates::defaults($c->db(), $c->tenantId(), $kind)];
        return $this->form($c, $row, $error, 'Neue Dokumentvorlage');
    }

    public function edit(Ctx $c, ?array $row = null, ?string $error = null): Response
    {
        $row ??= $this->find($c);
        return $this->form($c, $row, $error, 'Vorlage „' . $row['name'] . '“');
    }

    public function store(Ctx $c): Response
    {
        $kind = $this->kind($c->req->input('kind'));
        $newKey = '';
        return Support::form($c, function () use ($c, $kind, &$newKey) {
            [$name, $cfg] = $this->input($c, $kind, null);
            $newKey = $this->upload($c);
            if ($cfg['logo_mode'] === 'own' && $newKey === '') {
                throw new HttpException(422, 'Bitte eine Logodatei für das eigene Dokumentlogo auswählen oder eine andere Logo-Einstellung wählen.');
            }
            $tid = $c->tenantId();
            $now = utc_now();
            $id = $c->db()->tx(function (Db $db) use ($c, $tid, $kind, $name, $cfg, $newKey, $now): int {
                $default = $c->req->input('is_default') === '1' || !$this->hasAny($c, $kind);
                if ($default) {
                    $db->run('UPDATE document_templates SET is_default = 0, version = version + 1, updated_at = ? WHERE tenant_id = ? AND kind = ? AND is_default = 1', [$now, $tid, $kind]);
                }
                return $db->insert('document_templates', ['tenant_id' => $tid, 'kind' => $kind, 'name' => $name, 'is_default' => $default ? 1 : 0,
                    'config' => json_encode($cfg, JSON_UNESCAPED_UNICODE), 'logo_key' => $newKey ?: null, 'logo_name' => $newKey ? $this->uploadName($c) : null,
                    'created_at' => $now, 'updated_at' => $now]);
            });
            Support::audit($c, 'doc_template.created', 'document_template', $id);
            $c->flash('success', 'Vorlage gespeichert.');
            return $c->redirect($c->t("/document-templates/$id"));
        }, function ($err) use ($c, $kind, &$newKey) {
            Logo::discard($c, $newKey);
            return $this->create($c, $this->posted($c, ['kind' => $kind, 'logo_key' => '', 'version' => 0]), $err);
        });
    }

    public function update(Ctx $c): Response
    {
        $row = $this->find($c);
        $newKey = '';
        return Support::form($c, function () use ($c, $row, &$newKey) {
            [$name, $cfg] = $this->input($c, (string)$row['kind'], (int)$row['id']);
            $newKey = $this->upload($c);
            $key = $newKey !== '' ? $newKey : ($c->req->input('remove_logo') === '1' ? '' : (string)$row['logo_key']);
            if ($cfg['logo_mode'] === 'own' && $key === '') {
                throw new HttpException(422, 'Bitte eine Logodatei für das eigene Dokumentlogo auswählen oder eine andere Logo-Einstellung wählen.');
            }
            $tid = $c->tenantId();
            $now = utc_now();
            $c->db()->tx(function (Db $db) use ($c, $row, $tid, $name, $cfg, $key, $now): void {
                $default = (int)$row['is_default'] === 1 || $c->req->input('is_default') === '1';
                if ($default && (int)$row['is_default'] !== 1) {
                    $db->run('UPDATE document_templates SET is_default = 0, version = version + 1, updated_at = ? WHERE tenant_id = ? AND kind = ? AND is_default = 1', [$now, $tid, $row['kind']]);
                }
                $logoName = $key === '' ? null : ($key !== (string)$row['logo_key'] ? $this->uploadName($c) : $row['logo_name']);
                $n = $db->run('UPDATE document_templates SET name = ?, is_default = ?, config = ?, logo_key = ?, logo_name = ?, version = version + 1, updated_at = ?
                               WHERE tenant_id = ? AND id = ? AND version = ?',
                    [$name, $default ? 1 : 0, json_encode($cfg, JSON_UNESCAPED_UNICODE), $key ?: null, $logoName, $now, $tid, $row['id'], (int)$c->req->input('version')])->rowCount();
                if ($n !== 1) {
                    throw new HttpException(409, 'Die Vorlage wurde zwischenzeitlich geändert. Bitte neu laden.');
                }
            });
            if ($key !== (string)$row['logo_key']) {
                Logo::discard($c, (string)$row['logo_key']);
            }
            Support::audit($c, 'doc_template.updated', 'document_template', (int)$row['id']);
            $c->flash('success', 'Vorlage gespeichert.');
            return $c->redirect($c->t('/document-templates/' . $row['id']));
        }, function ($err) use ($c, $row, &$newKey) {
            Logo::discard($c, $newKey);
            return $this->edit($c, $this->posted($c, $row), $err);
        });
    }

    /** Als Standard für die Dokumentart setzen. */
    public function makeDefault(Ctx $c): Response
    {
        $row = $this->find($c);
        $tid = $c->tenantId();
        $now = utc_now();
        $c->db()->tx(function (Db $db) use ($row, $tid, $now): void {
            $db->run('UPDATE document_templates SET is_default = 0, version = version + 1, updated_at = ? WHERE tenant_id = ? AND kind = ? AND is_default = 1', [$now, $tid, $row['kind']]);
            $db->run('UPDATE document_templates SET is_default = 1, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ?', [$now, $tid, $row['id']]);
        });
        Support::audit($c, 'doc_template.default', 'document_template', (int)$row['id']);
        $c->flash('success', '„' . $row['name'] . '“ ist jetzt die Standardvorlage.');
        return $c->redirect($c->t('/document-templates'));
    }

    /** Kopie als Ausgangspunkt für eine Variante (ohne Standard-Kennzeichen, eigenes Logo wird nicht geteilt). */
    public function copy(Ctx $c): Response
    {
        $row = $this->find($c);
        $tid = $c->tenantId();
        $cfg = DocTemplates::config($c->db(), $tid, $row);
        if ($cfg['logo_mode'] === 'own') {
            $cfg['logo_mode'] = 'tenant';
        }
        $base = mb_substr('Kopie von ' . $row['name'], 0, 110);
        $name = $base;
        for ($i = 2; $c->db()->value('SELECT 1 FROM document_templates WHERE tenant_id = ? AND kind = ? AND name = ?', [$tid, $row['kind'], $name]); $i++) {
            $name = "$base ($i)";
        }
        $now = utc_now();
        $id = $c->db()->insert('document_templates', ['tenant_id' => $tid, 'kind' => $row['kind'], 'name' => $name, 'is_default' => 0,
            'config' => json_encode($cfg, JSON_UNESCAPED_UNICODE), 'logo_key' => null, 'created_at' => $now, 'updated_at' => $now]);
        Support::audit($c, 'doc_template.created', 'document_template', $id, ['copy_of' => (int)$row['id']]);
        $c->flash('success', 'Kopie angelegt.');
        return $c->redirect($c->t("/document-templates/$id"));
    }

    /** Löschen: Angebote mit dieser Vorlage nutzen danach die Standardvorlage. */
    public function delete(Ctx $c): Response
    {
        $row = $this->find($c);
        $tid = $c->tenantId();
        $c->db()->tx(function (Db $db) use ($row, $tid): void {
            if ($row['kind'] === 'quote') {
                $db->run('UPDATE quotes SET template_id = NULL, version = version + 1, updated_at = ? WHERE tenant_id = ? AND template_id = ?', [utc_now(), $tid, $row['id']]);
            }
            $db->run('DELETE FROM document_templates WHERE tenant_id = ? AND id = ?', [$tid, $row['id']]);
            if ((int)$row['is_default'] === 1) {           // Standard geht an die älteste verbleibende Vorlage derselben Art
                $next = $db->value('SELECT id FROM document_templates WHERE tenant_id = ? AND kind = ? ORDER BY id LIMIT 1', [$tid, $row['kind']]);
                if ($next) {
                    $db->run('UPDATE document_templates SET is_default = 1, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ?', [utc_now(), $tid, $next]);
                }
            }
        });
        Logo::discard($c, (string)$row['logo_key']);
        Support::audit($c, 'doc_template.deleted', 'document_template', (int)$row['id'], ['name' => $row['name']]);
        $c->flash('success', 'Vorlage gelöscht.' . ((int)$row['is_default'] ? ' Die Standardvorlage ist jetzt die älteste verbleibende Vorlage.' : ''));
        return $c->redirect($c->t('/document-templates'));
    }

    /** Vorschau der gespeicherten Vorlage mit Beispieldaten. */
    public function preview(Ctx $c): Response
    {
        $row = $this->find($c);
        $tpl = ['id' => (int)$row['id'], 'name' => (string)$row['name'], 'logo_key' => (string)$row['logo_key'], 'config' => DocTemplates::config($c->db(), $c->tenantId(), $row)];
        return $this->sample($c, $tpl);
    }

    /** Vorschau ungespeicherter Eingaben (Knopf „Vorschau aktualisieren“); ändert nichts. */
    public function previewDraft(Ctx $c): Response
    {
        $id = (int)$c->req->input('id');
        $row = $id ? $this->find($c, $id) : null;
        try {
            $cfg = DocTemplates::parse($c->req->post);
        } catch (HttpException $e) {
            if ($e->status !== 422) {
                throw $e;
            }
            $r = new Response('<!doctype html><html lang="de"><meta charset="utf-8"><title>Vorschau</title><p>' . e($e->getMessage()) . '</p></html>', 422, ['Content-Type' => 'text/html; charset=utf-8']);
            $r->headers['Content-Security-Policy'] = "default-src 'none'; frame-ancestors 'self'; base-uri 'none'";
            return $r;
        }
        return $this->sample($c, ['id' => $id ?: null, 'name' => '', 'logo_key' => (string)($row['logo_key'] ?? ''), 'config' => $cfg]);
    }

    private function sample(Ctx $c, array $tpl): Response
    {
        $now = utc_now();
        $items = [
            ['position' => 1, 'description' => 'Workshop Ist-Analyse (Beispiel)', 'quantity_milli' => 2000, 'unit' => 'Tage', 'unit_price_cents' => 120000, 'discount_pct' => 0, 'tax_rate' => 19, 'total_cents' => 240000],
            ['position' => 2, 'description' => 'Konzept und Abschlussbericht (Beispiel)', 'quantity_milli' => 1500, 'unit' => 'Tage', 'unit_price_cents' => 120000, 'discount_pct' => 10, 'tax_rate' => 19, 'total_cents' => 162000],
        ];
        $data = QuoteController::documentVars([
            'q' => ['id' => 0, 'number' => 'A-' . gmdate('Y') . '-001', 'title' => 'Prozessberatung Lager – Phase 1', 'status' => 'draft'],
            'v' => ['version_no' => 1, 'created_at' => $now, 'valid_until' => gmdate('Y-m-d', time() + 30 * 86400), 'currency' => 'EUR', 'amount_cents' => 402000,
                'scope_text' => "Beispieltext: Analyse der Lagerprozesse, Workshop mit dem Team, Empfehlungen mit Umsetzungsplan."],
            'items' => $items, 'company' => ['name' => 'Musterkunde GmbH', 'city' => '12345 Musterstadt'], 'contact' => ['first_name' => 'Erika', 'last_name' => 'Mustermann'],
            'tenant' => ['name' => (string)$c->tenant['name']], 'tenantId' => $c->tenantId(), 'tpl' => $tpl,
            'term' => \App\Sales\PaymentTerms::forCompany($c->db(), $c->tenantId(), null) ?? ['text' => 'Zahlbar innerhalb von {{tage}} Tagen ohne Abzug.', 'due_days' => 14],
        ]);
        return QuoteController::renderDocument($c, $data + ['public' => false], true);
    }

    private function form(Ctx $c, array $row, ?string $error, string $title): Response
    {
        $cfg = is_array($row['config']) ? $row['config'] : DocTemplates::config($c->db(), $c->tenantId(), $row);
        return $c->render('admin/doc-templates/form', ['title' => $title, 'row' => $row, 'cfg' => $cfg, 'error' => $error,
            'ownLogo' => self::ownLogo($c, $row), 'tenantLogo' => self::tenantLogo($c)], $error ? 422 : 200);
    }

    /** Eigenes Dokumentlogo einer Vorlage mit Dateiangaben (E-041). */
    public static function ownLogo(Ctx $c, ?array $row): array
    {
        $key = (string)($row['logo_key'] ?? '');
        return ['url' => Logo::keyUrl($c, $key), 'info' => Logo::info($c, $key), 'name' => (string)($row['logo_name'] ?? '')];
    }

    public static function tenantLogo(Ctx $c): array
    {
        $key = \App\Support\Settings::get($c->db(), $c->tenantId(), 'logo');
        return ['url' => Logo::url($c), 'info' => Logo::info($c, $key), 'name' => \App\Support\Settings::get($c->db(), $c->tenantId(), 'logo_name')];
    }

    /** @return array{0: string, 1: array} Name und geprüfte Konfiguration */
    private function input(Ctx $c, string $kind, ?int $id): array
    {
        $name = trim($c->req->input('name'));
        Support::required($name, 'Name');
        $name = mb_substr($name, 0, 120);
        if ($c->db()->value('SELECT 1 FROM document_templates WHERE tenant_id = ? AND kind = ? AND name = ? AND id <> ?', [$c->tenantId(), $kind, $name, $id ?? 0])) {
            throw new HttpException(422, 'Es gibt schon eine Vorlage mit diesem Namen.');
        }
        return [$name, DocTemplates::parse($c->req->post)];
    }

    private function uploadName(Ctx $c): string
    {
        return mb_substr(\App\Support\Attachments::cleanName((string)($c->req->files['doc_logo']['name'] ?? '')), 0, 190);
    }

    /** Optionales Dokumentlogo hochladen (gleiche Prüfung wie das Mandantenlogo). */
    private function upload(Ctx $c): string
    {
        $f = (array)($c->req->files['doc_logo'] ?? []);
        if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return '';
        }
        return Logo::store($c, $f);
    }

    /** Eingaben nach Fehler erneut anzeigen (ungeprüft, nur zur Anzeige mit e()). */
    private function posted(Ctx $c, array $row): array
    {
        $cfg = DocTemplates::redisplay(DocTemplates::defaults($c->db(), $c->tenantId(), (string)$row['kind']), $c->req->post);
        return ['name' => $c->req->input('name'), 'is_default' => $c->req->input('is_default') === '1' ? 1 : (int)($row['is_default'] ?? 0), 'config' => $cfg] + $row;
    }

    private function find(Ctx $c, ?int $id = null): array
    {
        return $c->db()->one('SELECT * FROM document_templates WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $id ?? $c->id()])
            ?? throw new HttpException(404, 'Vorlage nicht gefunden.');
    }

    private function hasAny(Ctx $c, string $kind): bool
    {
        return (bool)$c->db()->value('SELECT 1 FROM document_templates WHERE tenant_id = ? AND kind = ?', [$c->tenantId(), $kind]);
    }

    private function kind(string $k): string
    {
        return isset(DocTemplates::KINDS[$k]) ? $k : throw new HttpException(422, 'Unbekannte Dokumentart.');
    }
}
