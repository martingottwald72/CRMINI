<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Response;
use App\Support\Tags;

/** Schlagwörter an Datensätzen setzen/entfernen (mit Änderungsrecht am Datensatz). */
final class TagController
{
    public function store(Ctx $c): Response
    {
        $res = $c->req->input('resource');
        $id = (int)$c->req->input('record_id');
        if (!in_array($res, Tags::RESOURCES, true)) {
            throw new HttpException(422, 'Ungültige Ressource.');
        }
        $c->authz()->find($res, $id, 'update');
        if ($c->req->input('remove') !== '') {
            Tags::remove($c->db(), $c->tenantId(), $res, $id, (int)$c->req->input('remove'));
        } else {
            Tags::add($c->db(), $c->tenantId(), $res, $id, $c->req->input('tag'));
        }
        $path = ['company' => 'companies', 'contact' => 'contacts', 'lead' => 'leads', 'opportunity' => 'opportunities', 'case' => 'cases', 'campaign' => 'campaigns', 'contract' => 'contracts'][$res];
        return $c->redirect($c->t("/$path/$id"));
    }
}
