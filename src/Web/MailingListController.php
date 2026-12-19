<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Ctx;
use App\Core\Db;
use App\Core\HttpException;
use App\Core\Response;
use App\Crm\Support;
use App\Marketing\Newsletters;
use App\Marketing\Segments;

/**
 * Verteiler (Kontaktpool für Newsletter, E-037). Kontakte werden nur aus dem eigenen Sichtbereich aufgenommen und angezeigt;
 * Kontakte außerhalb des Sichtbereichs zählen nur als Zahl.
 */
final class MailingListController
{
    public function index(Ctx $c): Response
    {
        $db = $c->db();
        $tid = $c->tenantId();
        $scope = $c->authz()->scopeSql('contact', 'read', 'x');
        $rows = $db->all('SELECT l.*, s.name AS segment_name FROM mailing_lists l LEFT JOIN segments s ON s.tenant_id = l.tenant_id AND s.id = l.segment_id
            WHERE l.tenant_id = ? AND l.deleted_at IS NULL ORDER BY l.name', [$tid]);
        foreach ($rows as &$r) {
            $r['reach'] = Newsletters::reach($db, $tid, Newsletters::recipients($db, $tid, [(int)$r['id']], $scope));
        }
        return $c->render('marketing/lists/index', ['title' => 'Verteiler', 'rows' => $rows]);
    }

    public function create(Ctx $c, array $row = [], ?string $error = null): Response
    {
        return $c->render('marketing/lists/form', ['title' => 'Neuer Verteiler', 'row' => $row, 'error' => $error, 'segments' => $this->segments($c)], $error ? 422 : 200);
    }

    public function store(Ctx $c): Response
    {
        return Support::form($c, function () use ($c) {
            $now = utc_now();
            $id = $c->db()->insert('mailing_lists', $this->input($c) + ['tenant_id' => $c->tenantId(), 'created_by_user_id' => $c->userId(), 'created_at' => $now, 'updated_at' => $now]);
            Support::audit($c, 'mailing_list.created', 'mailing_list', $id);
            $c->flash('success', 'Verteiler angelegt. Wählen Sie jetzt die Kontakte aus.');
            return $c->redirect($c->t("/lists/$id"));
        }, fn($err) => $this->create($c, $c->req->post, $err));
    }

    public function show(Ctx $c, ?array $override = null, ?string $error = null): Response
    {
        $list = $this->find($c);
        $db = $c->db();
        $tid = $c->tenantId();
        [$w, $p] = $c->authz()->scopeSql('contact', 'read', 'x');
        $members = $db->all("SELECT x.id, x.first_name, x.last_name, x.email, x.email_consent, x.do_not_contact, co.name AS company_name, m.unsubscribed_at, m.created_at AS added_at
            FROM mailing_list_members m JOIN contacts x ON x.tenant_id = m.tenant_id AND x.id = m.contact_id
            LEFT JOIN companies co ON co.tenant_id = x.tenant_id AND co.id = x.company_id
            WHERE m.tenant_id = ? AND m.list_id = ? AND $w ORDER BY m.unsubscribed_at IS NOT NULL, x.last_name, x.first_name LIMIT 1000", [$tid, $list['id'], ...$p]);
        $all = (int)$db->value('SELECT COUNT(*) FROM mailing_list_members m JOIN contacts x ON x.tenant_id = m.tenant_id AND x.id = m.contact_id
            WHERE m.tenant_id = ? AND m.list_id = ? AND x.deleted_at IS NULL', [$tid, $list['id']]);
        $visibleAll = (int)$db->value("SELECT COUNT(*) FROM mailing_list_members m JOIN contacts x ON x.tenant_id = m.tenant_id AND x.id = m.contact_id
            WHERE m.tenant_id = ? AND m.list_id = ? AND $w", [$tid, $list['id'], ...$p]);
        [$candidates, $candTotal, $filter] = $this->candidates($c, (int)$list['id']);
        $segment = $list['segment_id'] ? $db->one('SELECT * FROM segments WHERE tenant_id = ? AND id = ?', [$tid, $list['segment_id']]) : null;
        $row = ($override ?? []) + $list;
        return $c->render('marketing/lists/show', [
            'title' => $list['name'], 'list' => $list, 'row' => $row, 'error' => $error, 'members' => $members, 'hidden' => max(0, $all - $visibleAll),
            'reach' => Newsletters::reach($db, $tid, Newsletters::recipients($db, $tid, [(int)$list['id']], [$w, $p])),
            'segment' => $segment, 'segmentCount' => $segment ? count(Segments::ids($db, $tid, $segment, [$w, $p])) : 0,
            'segments' => $this->segments($c), 'candidates' => $candidates, 'candTotal' => $candTotal, 'filter' => $filter,
            'tags' => $db->all('SELECT name FROM tags WHERE tenant_id = ? ORDER BY name', [$tid]),
        ], $error ? 422 : 200);
    }

    public function update(Ctx $c): Response
    {
        $list = $this->find($c);
        return Support::form($c, function () use ($c, $list) {
            if (!Support::updateVersioned($c, 'mailing_lists', $list, $this->input($c))) {
                return $this->show($c, $c->req->post, 'Der Verteiler wurde zwischenzeitlich geändert. Bitte prüfen und erneut speichern.');
            }
            $c->flash('success', 'Verteiler gespeichert.');
            return $c->redirect($c->t('/lists/' . $list['id']));
        }, fn($err) => $this->show($c, $c->req->post, $err));
    }

    /** Kontakte aufnehmen: ausgewählte oder alle Treffer des Filters – immer nur im eigenen Sichtbereich. */
    public function addMembers(Ctx $c): Response
    {
        $list = $this->find($c);
        $db = $c->db();
        $tid = $c->tenantId();
        if ($c->req->input('all') === '1') {
            [$w, $p] = $this->filterSql($c, (int)$list['id'], $c->req->post);
            $ids = array_map('intval', array_column($db->all("SELECT x.id FROM contacts x WHERE $w LIMIT 20000", $p), 'id'));
        } else {
            $ids = $c->req->inputIds('contact_ids');
            if ($ids) {
                [$w, $p] = $c->authz()->scopeSql('contact', 'read', 'x');
                $ids = array_map('intval', array_column($db->all("SELECT x.id FROM contacts x WHERE $w AND x.id IN (" . Db::placeholders(count($ids)) . ')', [...$p, ...$ids]), 'id'));
            }
        }
        $n = 0;
        $now = utc_now();
        foreach ($ids as $id) {
            if (!$db->value('SELECT 1 FROM mailing_list_members WHERE tenant_id = ? AND list_id = ? AND contact_id = ?', [$tid, $list['id'], $id])) {
                $db->insert('mailing_list_members', ['tenant_id' => $tid, 'list_id' => (int)$list['id'], 'contact_id' => $id, 'added_by_user_id' => $c->userId(), 'created_at' => $now]);
                $n++;
            }
        }
        if ($n) {
            Support::audit($c, 'mailing_list.members_added', 'mailing_list', (int)$list['id'], ['count' => $n]);
        }
        $c->flash('success', $n ? "$n Kontakt(e) aufgenommen." : 'Keine neuen Kontakte aufgenommen (bereits enthalten oder nichts ausgewählt).');
        return $c->redirect($c->t('/lists/' . $list['id']));
    }

    /** Kontakte entfernen oder (von Hand, z. B. nach Anruf) als abgemeldet kennzeichnen. */
    public function removeMembers(Ctx $c): Response
    {
        $list = $this->find($c);
        $db = $c->db();
        $tid = $c->tenantId();
        $ids = $c->req->inputIds('contact_ids');
        $n = 0;
        if ($ids) {
            [$w, $p] = $c->authz()->scopeSql('contact', 'read', 'x');
            $ids = array_map('intval', array_column($db->all("SELECT x.id FROM contacts x WHERE $w AND x.id IN (" . Db::placeholders(count($ids)) . ')', [...$p, ...$ids]), 'id'));
        }
        $mode = $c->req->input('mode') === 'unsubscribe' ? 'unsubscribe' : 'remove';
        foreach ($ids as $id) {
            $n += $mode === 'unsubscribe'
                ? $db->run('UPDATE mailing_list_members SET unsubscribed_at = ? WHERE tenant_id = ? AND list_id = ? AND contact_id = ? AND unsubscribed_at IS NULL', [utc_now(), $tid, $list['id'], $id])->rowCount()
                // Abmeldungen bleiben erhalten (sonst nähme eine Zielgruppe die Person wieder auf)
                : $db->run('DELETE FROM mailing_list_members WHERE tenant_id = ? AND list_id = ? AND contact_id = ? AND unsubscribed_at IS NULL', [$tid, $list['id'], $id])->rowCount();
        }
        if ($n) {
            Support::audit($c, 'mailing_list.members_' . ($mode === 'unsubscribe' ? 'unsubscribed' : 'removed'), 'mailing_list', (int)$list['id'], ['count' => $n]);
        }
        $c->flash('success', $mode === 'unsubscribe' ? "$n Kontakt(e) als abgemeldet gekennzeichnet." : "$n Kontakt(e) entfernt.");
        return $c->redirect($c->t('/lists/' . $list['id']));
    }

    public function delete(Ctx $c): Response
    {
        $list = $this->find($c);
        if ($c->db()->value("SELECT 1 FROM newsletter_lists nl JOIN newsletters n ON n.tenant_id = nl.tenant_id AND n.id = nl.newsletter_id
                              WHERE nl.tenant_id = ? AND nl.list_id = ? AND n.status IN ('scheduled','sending') AND n.deleted_at IS NULL", [$c->tenantId(), $list['id']])) {
            $c->flash('error', 'Der Verteiler wird von einem geplanten Newsletter verwendet. Bitte zuerst die Planung aufheben.');
            return $c->redirect($c->t('/lists/' . $list['id']));
        }
        $c->db()->run('UPDATE mailing_lists SET deleted_at = ?, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ?', [utc_now(), utc_now(), $c->tenantId(), $list['id']]);
        Support::audit($c, 'mailing_list.deleted', 'mailing_list', (int)$list['id']);
        $c->flash('success', 'Verteiler gelöscht.');
        return $c->redirect($c->t('/lists'));
    }

    /** Auswahlliste: Kontakte im Sichtbereich, die noch nicht im Verteiler sind, gefiltert nach Suche, Firma, Ort, Schlagwort, Einwilligung. */
    private function candidates(Ctx $c, int $listId): array
    {
        $f = ['q' => $c->req->q('q'), 'tag' => $c->req->q('tag'), 'city' => $c->req->q('city'), 'consent' => $c->req->q('consent', 'granted')];
        if (!$c->req->q('pick')) {
            return [[], 0, $f];
        }
        [$w, $p] = $this->filterSql($c, $listId, $f);
        $rows = $c->db()->all("SELECT x.id, x.first_name, x.last_name, x.email, x.email_consent, co.name AS company_name FROM contacts x
            LEFT JOIN companies co ON co.tenant_id = x.tenant_id AND co.id = x.company_id WHERE $w ORDER BY x.last_name, x.first_name LIMIT 200", $p);
        $total = (int)$c->db()->value("SELECT COUNT(*) FROM contacts x WHERE $w", $p);
        return [$rows, $total, $f];
    }

    private function filterSql(Ctx $c, int $listId, array $f): array
    {
        [$w, $p] = $c->authz()->scopeSql('contact', 'read', 'x');
        $w .= ' AND NOT EXISTS (SELECT 1 FROM mailing_list_members m WHERE m.tenant_id = x.tenant_id AND m.list_id = ? AND m.contact_id = x.id)';
        $p[] = $listId;
        $q = trim((string)($f['q'] ?? ''));
        if ($q !== '') {
            $w .= " AND (x.last_name LIKE ? ESCAPE '!' OR x.first_name LIKE ? ESCAPE '!' OR x.email LIKE ? ESCAPE '!'
                    OR EXISTS (SELECT 1 FROM companies co2 WHERE co2.tenant_id = x.tenant_id AND co2.id = x.company_id AND co2.name LIKE ? ESCAPE '!'))";
            array_push($p, ...array_fill(0, 4, Support::like($q)));
        }
        if (trim((string)($f['city'] ?? '')) !== '') {
            $w .= " AND LOWER(COALESCE(x.city, '')) = LOWER(?)";
            $p[] = trim((string)$f['city']);
        }
        if (trim((string)($f['tag'] ?? '')) !== '') {
            $w .= " AND EXISTS (SELECT 1 FROM taggings g JOIN tags t ON t.tenant_id = g.tenant_id AND t.id = g.tag_id
                    WHERE g.tenant_id = x.tenant_id AND g.resource = 'contact' AND g.record_id = x.id AND LOWER(t.name) = LOWER(?))";
            $p[] = trim((string)$f['tag']);
        }
        if (($f['consent'] ?? '') === 'granted') {
            $w .= " AND x.email_consent = 'granted' AND x.do_not_contact = 0";
        }
        $w .= " AND x.email IS NOT NULL AND x.email <> ''";
        return [$w, $p];
    }

    private function segments(Ctx $c): array
    {
        return array_column($c->db()->all("SELECT id, name FROM segments WHERE tenant_id = ? AND entity = 'contact' ORDER BY name", [$c->tenantId()]), 'name', 'id');
    }

    private function find(Ctx $c): array
    {
        return $c->db()->one('SELECT * FROM mailing_lists WHERE tenant_id = ? AND id = ? AND deleted_at IS NULL', [$c->tenantId(), $c->id()])
            ?? throw new HttpException(404, 'Verteiler nicht gefunden.');
    }

    private function input(Ctx $c): array
    {
        Support::required($c->req->input('name'), 'Name');
        $seg = (int)$c->req->input('segment_id');
        if ($seg && !$c->db()->value("SELECT 1 FROM segments WHERE tenant_id = ? AND id = ? AND entity = 'contact'", [$c->tenantId(), $seg])) {
            throw new HttpException(422, 'Bitte eine Zielgruppe über Kontakte wählen.');
        }
        return ['name' => mb_substr($c->req->input('name'), 0, 120), 'description' => mb_substr($c->req->input('description'), 0, 255) ?: null, 'segment_id' => $seg ?: null,
            // Newsletter-Kategorie (E-042): Bezeichnung und Beschreibung für Abonnenten im Mail-Catcher
            'public_name' => mb_substr($c->req->input('public_name'), 0, 120) ?: null, 'public_description' => mb_substr($c->req->input('public_description'), 0, 255) ?: null];
    }
}
