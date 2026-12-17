<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Ctx;
use App\Core\Response;

/** Berechtigungsgefilterte Suche: jede Teilabfrage nutzt den Sichtbereich der Ressource. */
final class SearchController
{
    public function index(Ctx $c): Response
    {
        $q = mb_substr($c->req->q('q'), 0, 100);
        $results = [];
        if (mb_strlen($q) >= 2) {
            $like = Support::like($q);
            $defs = [
                'company' => ["SELECT x.id, x.name AS label, x.city AS sub FROM companies x WHERE %s AND (x.name LIKE ? ESCAPE '!' OR x.city LIKE ? ESCAPE '!')", 2, '/companies/'],
                'contact' => ["SELECT x.id, " . $this->concat($c) . " AS label, x.email AS sub FROM contacts x WHERE %s AND (x.last_name LIKE ? ESCAPE '!' OR x.first_name LIKE ? ESCAPE '!' OR x.email LIKE ? ESCAPE '!')", 3, '/contacts/'],
                'lead' => ["SELECT x.id, x.title AS label, x.company_name AS sub FROM leads x WHERE %s AND (x.title LIKE ? ESCAPE '!' OR x.company_name LIKE ? ESCAPE '!' OR x.contact_name LIKE ? ESCAPE '!')", 3, '/leads/'],
                'opportunity' => ["SELECT x.id, x.title AS label, NULL AS sub FROM opportunities x WHERE %s AND x.title LIKE ? ESCAPE '!'", 1, '/opportunities/'],
                'quote' => ["SELECT x.id, x.title AS label, x.number AS sub FROM quotes x WHERE %s AND (x.title LIKE ? ESCAPE '!' OR x.number LIKE ? ESCAPE '!')", 2, '/quotes/'],
                'order' => ["SELECT x.id, x.title AS label, x.number AS sub FROM orders x WHERE %s AND x.deleted_at IS NULL AND (x.title LIKE ? ESCAPE '!' OR x.number LIKE ? ESCAPE '!')", 2, '/orders/'],
                'contract' => ["SELECT x.id, x.title AS label, x.number AS sub FROM contracts x WHERE %s AND (x.title LIKE ? ESCAPE '!' OR x.number LIKE ? ESCAPE '!')", 2, '/contracts/'],
                'case' => ["SELECT x.id, x.subject AS label, x.number AS sub FROM cases x WHERE %s AND (x.subject LIKE ? ESCAPE '!' OR x.number LIKE ? ESCAPE '!' OR x.requester_email LIKE ? ESCAPE '!')", 3, '/cases/'],
                'campaign' => ["SELECT x.id, x.name AS label, x.type AS sub FROM campaigns x WHERE %s AND x.name LIKE ? ESCAPE '!'", 1, '/campaigns/'],
                'project' => ["SELECT x.id, x.title AS label, NULL AS sub FROM projects x WHERE %s AND x.title LIKE ? ESCAPE '!'", 1, '/projects/'],
                'kb' => ["SELECT x.id, x.title AS label, x.category AS sub FROM kb_articles x WHERE %s AND x.status <> 'archived' AND (x.title LIKE ? ESCAPE '!' OR x.body LIKE ? ESCAPE '!')", 2, '/kb/'],
            ];
            foreach ($defs as $res => [$sql, $n, $path]) {
                // scopeSql liefert auch ohne Rollenrecht die explizit freigegebenen Datensätze
                [$w, $p] = $c->authz()->scopeSql($res, 'read', 'x');
                $rows = $c->db()->all(sprintf($sql, $w) . ' LIMIT 20', [...$p, ...array_fill(0, $n, $like)]);
                if ($rows) {
                    $results[$res] = ['path' => $path, 'rows' => $rows];
                }
            }
        }
        return $c->render('crm/search', ['title' => 'Suche', 'q' => $q, 'results' => $results]);
    }

    private function concat(Ctx $c): string
    {
        return $c->db()->driver === 'mysql' ? "CONCAT(x.first_name, ' ', x.last_name)" : "(x.first_name || ' ' || x.last_name)";
    }
}
