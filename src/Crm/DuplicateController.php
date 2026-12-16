<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Response;

/** Dubletten finden und zusammenführen (Recht contact.merge bzw. company.merge, beide Datensätze im Sichtbereich). */
final class DuplicateController
{
    private const KINDS = ['contact' => 'Kontakte', 'company' => 'Unternehmen'];

    public function index(Ctx $c): Response
    {
        $kind = $c->req->q('kind', 'contact');
        if (!isset(self::KINDS[$kind])) {
            $kind = 'contact';
        }
        $c->authz()->require("$kind.merge");
        $groups = Duplicates::candidates($c->db(), $kind, $c->authz()->scopeSql($kind, 'merge', 'x'));
        return $c->render('crm/duplicates/index', ['title' => 'Dubletten', 'kind' => $kind, 'kinds' => self::KINDS, 'groups' => $groups]);
    }

    public function merge(Ctx $c): Response
    {
        $kind = $c->req->input('kind');
        if (!isset(self::KINDS[$kind])) {
            throw new HttpException(422, 'Unbekannte Art.');
        }
        $a = $c->authz();
        $primary = $a->find($kind, (int)$c->req->input('primary_id'), 'merge');
        $ids = array_values(array_unique(array_filter($c->req->inputIds('ids'), fn($i) => $i !== (int)$primary['id'])));
        if (!$ids) {
            throw new HttpException(422, 'Bitte mindestens eine Dublette auswählen.');
        }
        $n = 0;
        foreach ($ids as $id) {
            $dup = $a->find($kind, $id, 'merge');
            $primary = $c->db()->one('SELECT * FROM ' . ($kind === 'contact' ? 'contacts' : 'companies') . ' WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $primary['id']]);
            $kind === 'contact'
                ? Duplicates::mergeContacts($c->db(), $c->tenantId(), $primary, $dup, $c->userId())
                : Duplicates::mergeCompanies($c->db(), $c->tenantId(), $primary, $dup, $c->userId());
            Support::audit($c, "$kind.merged", $kind, (int)$primary['id'], ['merged' => (int)$dup['id']]);
            $n++;
        }
        $c->flash('success', "$n Dublette(n) zusammengeführt. Alle Bezüge hängen jetzt am Hauptdatensatz.");
        return $c->redirect($c->t(($kind === 'contact' ? '/contacts/' : '/companies/') . $primary['id']));
    }
}
