<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Response;
use App\Crm\Support;
use App\Support\Attachments;

/** Hochladen, Herunterladen, Entfernen von Anhängen – Berechtigung immer über den Elterndatensatz. */
final class AttachmentController
{
    private const PATHS = ['case' => '/cases/', 'quote' => '/quotes/', 'contract' => '/contracts/', 'company' => '/companies/', 'contact' => '/contacts/',
        'opportunity' => '/opportunities/', 'project' => '/projects/', 'lead' => '/leads/', 'order' => '/orders/'];

    public function upload(Ctx $c): Response
    {
        $res = $c->req->input('resource');
        if (!in_array($res, Attachments::RESOURCES, true)) {
            throw new HttpException(422, 'Anhänge sind hier nicht möglich.');
        }
        $row = $c->authz()->find($res, (int)$c->req->input('record_id'), 'update');
        try {
            $id = Attachments::store($c, $res, (int)$row['id'], (array)($c->req->files['file'] ?? []));
            Support::audit($c, 'attachment.added', $res, (int)$row['id'], ['attachment' => $id]);
            $c->flash('success', 'Datei hinzugefügt.');
        } catch (HttpException $e) {
            if ($e->status !== 422) {
                throw $e;
            }
            $c->flash('error', $e->getMessage());
        }
        return $c->redirect($c->t(self::PATHS[$res] . $row['id']) . '#dateien');
    }

    public function download(Ctx $c): Response
    {
        return Attachments::send($c, $this->load($c, 'read'), $c->req->q('inline') === '1');
    }

    public function delete(Ctx $c): Response
    {
        $a = $this->load($c, 'update');
        $c->db()->run('UPDATE attachments SET deleted_at = ? WHERE tenant_id = ? AND id = ? AND deleted_at IS NULL', [utc_now(), $c->tenantId(), $a['id']]);
        @unlink(Attachments::dir($c) . '/' . $a['storage_key']);
        Support::audit($c, 'attachment.removed', $a['resource'], (int)$a['record_id'], ['attachment' => (int)$a['id'], 'file' => $a['filename']]);
        $c->flash('success', 'Datei entfernt.');
        return $c->redirect($c->t(self::PATHS[$a['resource']] . $a['record_id']) . '#dateien');
    }

    private function load(Ctx $c, string $action): array
    {
        $a = $c->db()->one('SELECT * FROM attachments WHERE tenant_id = ? AND id = ? AND deleted_at IS NULL', [$c->tenantId(), $c->id()])
            ?? throw new HttpException(404, 'Datei nicht gefunden.');
        if (!isset(self::PATHS[$a['resource']])) {
            throw new HttpException(404, 'Datei nicht gefunden.');   // z. B. Newsletter-Dateien: nur über deren eigene Seiten
        }
        $c->authz()->find($a['resource'], (int)$a['record_id'], $action);   // nicht sichtbar → 404, keine Rechte → 403
        return $a;
    }
}
