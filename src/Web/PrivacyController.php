<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Response;
use App\Crm\Support;
use App\Support\Privacy;

/** Datenschutzanfragen: Auskunft als Datei, Löschung durch Anonymisierung (Recht privacy.admin). */
final class PrivacyController
{
    public function export(Ctx $c): Response
    {
        [$kind, $row] = $this->person($c);
        $data = Privacy::export($c->db(), $c->tenantId(), $kind, (int)$row['id']);
        Support::audit($c, 'privacy.exported', $kind, (int)$row['id']);
        return new Response(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="auskunft-' . $kind . '-' . (int)$row['id'] . '-' . gmdate('Y-m-d') . '.json"',
        ]);
    }

    public function anonymize(Ctx $c): Response
    {
        [$kind, $row] = $this->person($c);
        if ($c->req->input('confirm') !== 'ANONYMISIEREN') {
            $c->flash('error', 'Bitte zur Bestätigung ANONYMISIEREN eingeben.');
            return $c->redirect($c->t(($kind === 'lead' ? '/leads/' : '/contacts/') . $row['id']));
        }
        $n = Privacy::anonymize($c->db(), $c->tenantId(), $kind, (int)$row['id'], $c->userId(), $c->app->cfg['storage']);
        $c->flash('success', "Personenbezogene Daten gelöscht ($n Datensätze anonymisiert). Geschäftsunterlagen bleiben ohne Personenbezug erhalten; ein Werbewiderspruch bleibt gespeichert.");
        return $c->redirect($c->t($kind === 'lead' ? '/leads' : '/contacts'));
    }

    /** @return array{0:string,1:array} */
    private function person(Ctx $c): array
    {
        $kind = (string)($c->params['kind'] ?? '');
        if (!in_array($kind, ['contact', 'lead'], true)) {
            throw new HttpException(404, 'Seite nicht gefunden.');
        }
        $table = $kind === 'lead' ? 'leads' : 'contacts';
        // Datenschutz bezieht sich auf den ganzen Mandanten (privacy.admin), nicht auf den eigenen Sichtbereich
        $row = $c->db()->one("SELECT * FROM $table WHERE tenant_id = ? AND id = ? AND anonymized_at IS NULL", [$c->tenantId(), $c->id()])
            ?? throw new HttpException(404, 'Person nicht gefunden.');
        return [$kind, $row];
    }
}
