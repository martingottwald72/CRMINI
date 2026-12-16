<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Response;
use App\Crm\Support;
use App\Support\CustomFields;

/** Eigene Felder definieren (tenant.admin) und Werte am Datensatz pflegen (Änderungsrecht am Datensatz). */
final class CustomFieldController
{
    private const PATHS = ['contact' => '/contacts/', 'company' => '/companies/', 'lead' => '/leads/', 'opportunity' => '/opportunities/', 'case' => '/cases/', 'contract' => '/contracts/'];

    public function index(Ctx $c, ?string $error = null): Response
    {
        $defs = [];
        foreach (array_keys(CustomFields::RESOURCES) as $r) {
            $defs[$r] = CustomFields::defs($c->db(), $c->tenantId(), $r);
        }
        return $c->render('admin/fields', ['title' => 'Eigene Felder', 'defs' => $defs, 'error' => $error], $error ? 422 : 200);
    }

    public function save(Ctx $c): Response
    {
        $db = $c->db();
        $tid = $c->tenantId();
        try {
            if ($c->req->input('action') === 'delete') {
                $id = (int)$c->req->input('id');
                $db->run('DELETE FROM custom_values WHERE tenant_id = ? AND field_id = ?', [$tid, $id]);
                $db->run('DELETE FROM custom_fields WHERE tenant_id = ? AND id = ?', [$tid, $id]);
            } else {
                $res = $c->req->input('resource');
                $type = $c->req->input('type');
                $label = trim($c->req->input('label'));
                if (!isset(CustomFields::RESOURCES[$res]) || !isset(CustomFields::TYPES[$type])) {
                    throw new HttpException(422, 'Bitte Bereich und Feldtyp wählen.');
                }
                Support::required($label, 'Bezeichnung');
                if ((int)$db->value('SELECT COUNT(*) FROM custom_fields WHERE tenant_id = ? AND resource = ?', [$tid, $res]) >= CustomFields::MAX_PER_RESOURCE) {
                    throw new HttpException(422, 'Höchstens ' . CustomFields::MAX_PER_RESOURCE . ' eigene Felder je Bereich.');
                }
                $key = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower(strtr($label, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'Ä' => 'ae', 'Ö' => 'oe', 'Ü' => 'ue']))), '_') ?: 'feld';
                $key = mb_substr($key, 0, 30);
                $base = $key;
                for ($i = 2; $db->value('SELECT 1 FROM custom_fields WHERE tenant_id = ? AND resource = ? AND field_key = ?', [$tid, $res, $key]); $i++) {
                    $key = $base . '_' . $i;
                }
                $opts = $type === 'select' ? trim($c->req->input('options')) : null;
                if ($type === 'select' && !CustomFields::options(['options' => $opts])) {
                    throw new HttpException(422, 'Bitte die Auswahlwerte angeben (einer je Zeile).');
                }
                $db->insert('custom_fields', ['tenant_id' => $tid, 'resource' => $res, 'field_key' => $key, 'label' => mb_substr($label, 0, 80), 'type' => $type,
                    'options' => $opts ? mb_substr($opts, 0, 4000) : null, 'position' => 1 + (int)$db->value('SELECT MAX(position) FROM custom_fields WHERE tenant_id = ? AND resource = ?', [$tid, $res]),
                    'created_at' => utc_now()]);
            }
        } catch (HttpException $e) {
            if ($e->status !== 422) {
                throw $e;
            }
            return $this->index($c, $e->getMessage());
        }
        Support::audit($c, 'settings.custom_fields', 'tenant', $tid);
        $c->flash('success', 'Gespeichert.');
        return $c->redirect($c->t('/settings/fields'));
    }

    public function values(Ctx $c): Response
    {
        $res = (string)($c->params['resource'] ?? '');
        if (!isset(self::PATHS[$res])) {
            throw new HttpException(404, 'Seite nicht gefunden.');
        }
        $row = $c->authz()->find($res, $c->id(), 'update');
        try {
            CustomFields::save($c->db(), $c->tenantId(), $res, (int)$row['id'], (array)($c->req->post['cf'] ?? []));
            Support::audit($c, "$res.custom_fields", $res, (int)$row['id']);
            $c->flash('success', 'Angaben gespeichert.');
        } catch (HttpException $e) {
            if ($e->status !== 422) {
                throw $e;
            }
            $c->flash('error', $e->getMessage());
        }
        return $c->redirect($c->t(self::PATHS[$res] . $row['id']) . '#weitere-angaben');
    }
}
