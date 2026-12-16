<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Response;
use App\Crm\Support;
use App\Marketing\Importer;

/** Neue Adressen per CSV einspielen (Kontakte oder Leads), optional direkt in eine Kampagne. */
final class ImportController
{
    public function form(Ctx $c, ?array $result = null, ?string $error = null): Response
    {
        $tid = $c->tenantId();
        return $c->render('marketing/import', ['title' => 'Adressen importieren', 'result' => $result, 'error' => $error,
            'campaigns' => $c->db()->all("SELECT id, name FROM campaigns WHERE tenant_id = ? AND deleted_at IS NULL AND status IN ('planned','active','paused') ORDER BY name", [$tid]),
            'history' => $c->db()->all('SELECT j.*, u.name AS user_name FROM import_jobs j LEFT JOIN users u ON u.id = j.created_by_user_id WHERE j.tenant_id = ? ORDER BY j.id DESC LIMIT 10', [$tid]),
            'members' => Support::members($c), 'teams' => Support::teams($c), 'canAssign' => $c->authz()->scope('contact', 'assign') > 0]);
    }

    public function run(Ctx $c): Response
    {
        $entity = $c->req->input('entity') === 'lead' ? 'lead' : 'contact';
        $c->authz()->require("$entity.create");
        $csv = '';
        $name = 'import.csv';
        $f = $c->req->files['file'] ?? null;
        if (is_array($f) && ($f['error'] ?? 1) === UPLOAD_ERR_OK && is_uploaded_file($f['tmp_name'])) {
            if ($f['size'] > 5_000_000) {
                return $this->form($c, null, 'Die Datei ist größer als 5 MB.');
            }
            $csv = (string)file_get_contents($f['tmp_name']);
            $name = basename((string)$f['name']);
        } else {
            $csv = (string)($c->req->post['csv'] ?? '');
        }
        if (trim($csv) === '') {
            return $this->form($c, null, 'Bitte eine CSV-Datei wählen oder Daten einfügen.');
        }
        $camp = (int)$c->req->input('campaign_id') ?: null;
        if ($camp) {
            $c->authz()->find('campaign', $camp, 'update');
        }
        $own = Support::ownership($c, $entity);
        try {
            $stats = Importer::run($c->db(), $c->tenantId(), $csv, ['entity' => $entity, 'campaign_id' => $camp, 'consent_source' => $c->req->input('consent_source'),
                'owner_user_id' => $own['owner_user_id'], 'team_id' => $own['team_id'], 'actor' => $c->userId(), 'filename' => $name,
                'update_scope' => ['contact' => $c->authz()->scopeSql('contact', 'update', 'x'), 'lead' => $c->authz()->scopeSql('lead', 'update', 'x')]]);
        } catch (HttpException $e) {
            if ($e->status !== 422) {
                throw $e;
            }
            return $this->form($c, null, $e->getMessage());
        }
        Support::audit($c, 'import.run', $entity, 0, array_diff_key($stats, ['errors' => 1]));
        return $this->form($c, $stats);
    }
}
