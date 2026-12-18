<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Response;
use App\Crm\Support;
use App\Support\Snippets;

/**
 * Textbausteine verwalten (E-036). Lesen der Liste: tenant.admin, service.admin oder marketing.admin.
 * Anlegen/Ändern/Löschen je Einsatzbereich: Kundenservice → service.admin, Marketing → marketing.admin,
 * Vertrieb und „Alle Mails“ → tenant.admin (Snippets::ADMIN_PERM). Alles mit tenant_id (Regel 1).
 */
final class SnippetController
{
    private static function guard(Ctx $c): void
    {
        $a = $c->authz();
        if (!$a->has('tenant.admin') && !$a->has('service.admin') && !$a->has('marketing.admin')) {
            throw new HttpException(403, 'Für diese Aktion fehlt die Berechtigung.');
        }
    }

    /** Einsatzbereiche, die die angemeldete Person verwalten darf. */
    private static function channels(Ctx $c): array
    {
        return array_filter(Snippets::CHANNELS, fn($k) => $c->authz()->has(Snippets::ADMIN_PERM[$k]), ARRAY_FILTER_USE_KEY);
    }

    private static function requireChannel(Ctx $c, string $channel): void
    {
        $c->authz()->require(Snippets::ADMIN_PERM[$channel] ?? 'tenant.admin');
    }

    private static function areas(Ctx $c): array
    {
        $out = [];
        foreach ($c->db()->all('SELECT id, name FROM areas WHERE tenant_id = ? ORDER BY position, name', [$c->tenantId()]) as $a) {
            $out[(int)$a['id']] = $a['name'];
        }
        return $out;
    }

    public function index(Ctx $c): Response
    {
        self::guard($c);
        $tid = $c->tenantId();
        $today = Snippets::today($c->db(), $tid);
        $f = ['area' => $c->req->q('area'), 'channel' => $c->req->q('channel'), 'mode' => $c->req->q('mode'), 'state' => $c->req->q('state')];
        $where = ['s.tenant_id = ?'];
        $p = [$tid];
        if ($f['area'] === 'none') {
            $where[] = 's.area_id IS NULL';
        } elseif (ctype_digit($f['area'])) {
            $where[] = 's.area_id = ?';
            $p[] = (int)$f['area'];
        }
        if (isset(Snippets::CHANNELS[$f['channel']])) {
            $where[] = 's.channel = ?';
            $p[] = $f['channel'];
        }
        if (isset(Snippets::MODES[$f['mode']])) {
            $where[] = 's.mode = ?';
            $p[] = $f['mode'];
        }
        $rows = $c->db()->all('SELECT s.*, a.name AS area FROM text_snippets s LEFT JOIN areas a ON a.tenant_id = s.tenant_id AND a.id = s.area_id
                               WHERE ' . implode(' AND ', $where) . ' ORDER BY s.mode, s.position, s.title, s.id', $p);
        foreach ($rows as &$r) {
            $r['state'] = Snippets::state($r, $today);
            $r['can_edit'] = $c->authz()->has(Snippets::ADMIN_PERM[$r['channel']] ?? 'tenant.admin');
        }
        unset($r);
        if (isset(Snippets::STATES[$f['state']])) {
            $rows = array_values(array_filter($rows, fn($r) => $r['state'] === $f['state']));
        }
        return $c->render('snippets/index', ['title' => 'Textbausteine', 'rows' => $rows, 'f' => $f, 'areas' => self::areas($c), 'canCreate' => (bool)self::channels($c)]);
    }

    public function create(Ctx $c, array $row = [], ?string $error = null): Response
    {
        self::guard($c);
        if (!self::channels($c)) {
            throw new HttpException(403, 'Für diese Aktion fehlt die Berechtigung.');
        }
        if (!$row && ($copy = (int)$c->req->q('copy'))) {
            // Vorlage aus bestehendem Baustein (z. B. nächste Saison): Inhalt übernehmen, Gültigkeit neu setzen
            $src = $this->find($c, $copy);
            $row = array_intersect_key($src, array_flip(['title', 'body', 'mode', 'channel', 'area_id', 'position'])) + ['active' => 1];
            $row['title'] = mb_substr($row['title'] . ' (Kopie)', 0, 120);
        }
        $row += ['mode' => 'insert', 'channel' => array_key_first(self::channels($c)), 'active' => 1, 'position' => 0];
        return $this->form($c, 'Neuer Textbaustein', $row, $error);
    }

    public function edit(Ctx $c, ?array $row = null, ?string $error = null): Response
    {
        self::guard($c);
        $row ??= $this->find($c, $c->id());
        return $this->form($c, 'Textbaustein bearbeiten', $row, $error);
    }

    private function form(Ctx $c, string $title, array $row, ?string $error): Response
    {
        $channels = self::channels($c);
        $canEdit = empty($row['id']) ? (bool)$channels : isset($channels[$row['channel'] ?? '']);
        $preview = trim((string)($row['body'] ?? '')) === '' ? '' : Snippets::render((string)$row['body'], [
            'name' => 'Erika Muster', 'first_name' => 'Erika', 'last_name' => 'Muster', 'company' => 'Beispiel GmbH', 'email' => 'erika@example.com',
            'tenant' => (string)$c->tenant['name'], 'ticket' => 'T-2026-001', 'agent' => (string)($c->user['name'] ?? ''), 'date' => fmt_date(Snippets::today($c->db(), $c->tenantId())),
        ]);
        return $c->render('snippets/form', ['title' => $title, 'row' => $row, 'error' => $error, 'areas' => self::areas($c),
            'channels' => $channels, 'canEdit' => $canEdit, 'preview' => $preview,
            'state' => empty($row['id']) ? null : Snippets::state($row, Snippets::today($c->db(), $c->tenantId()))]);
    }

    public function store(Ctx $c): Response
    {
        self::guard($c);
        return Support::form($c, function () use ($c) {
            $data = $this->input($c);
            $now = utc_now();
            $id = $c->db()->insert('text_snippets', $data + ['tenant_id' => $c->tenantId(), 'version' => 1, 'updated_by_user_id' => $c->userId(), 'created_at' => $now, 'updated_at' => $now]);
            Support::audit($c, 'snippet.create', 'snippet', $id, ['mode' => $data['mode'], 'channel' => $data['channel']]);
            $c->flash('success', 'Textbaustein gespeichert.');
            return $c->redirect($c->t('/snippets'));
        }, fn($err) => $this->create($c, $c->req->post, $err));
    }

    public function update(Ctx $c): Response
    {
        self::guard($c);
        $row = $this->find($c, $c->id());
        return Support::form($c, function () use ($c, $row) {
            self::requireChannel($c, (string)$row['channel']);
            $data = $this->input($c) + ['updated_by_user_id' => $c->userId()];
            if (!Support::updateVersioned($c, 'text_snippets', $row, $data)) {
                throw new HttpException(409, 'Der Textbaustein wurde zwischenzeitlich geändert. Bitte neu laden.');
            }
            Support::audit($c, 'snippet.update', 'snippet', (int)$row['id']);
            $c->flash('success', 'Textbaustein gespeichert.');
            return $c->redirect($c->t('/snippets'));
        }, fn($err) => $this->edit($c, ['id' => $row['id'], 'version' => $row['version']] + $c->req->post + ['active' => 0], $err));
    }

    public function delete(Ctx $c): Response
    {
        self::guard($c);
        $row = $this->find($c, $c->id());
        self::requireChannel($c, (string)$row['channel']);
        $c->db()->run('DELETE FROM text_snippets WHERE tenant_id = ? AND id = ?', [$c->tenantId(), (int)$row['id']]);
        Support::audit($c, 'snippet.delete', 'snippet', (int)$row['id'], ['title' => $row['title']]);
        $c->flash('success', 'Textbaustein „' . $row['title'] . '“ gelöscht.');
        return $c->redirect($c->t('/snippets'));
    }

    private function find(Ctx $c, int $id): array
    {
        return $c->db()->one('SELECT * FROM text_snippets WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $id]) ?? throw new HttpException(404, 'Textbaustein nicht gefunden.');
    }

    private function input(Ctx $c): array
    {
        $title = trim($c->req->input('title'));
        $body = trim($c->req->input('body'));
        Support::required($title, 'Titel');
        Support::required($body, 'Text');
        $mode = $c->req->input('mode');
        $channel = $c->req->input('channel');
        if (!isset(Snippets::MODES[$mode])) {
            throw new HttpException(422, 'Bitte eine Verwendung wählen.');
        }
        if (!isset(Snippets::CHANNELS[$channel])) {
            throw new HttpException(422, 'Bitte einen Einsatzbereich wählen.');
        }
        self::requireChannel($c, $channel);
        $area = $c->req->input('area_id');
        $areaId = null;
        if ($area !== '') {
            $areaId = (int)$c->db()->value('SELECT id FROM areas WHERE tenant_id = ? AND id = ?', [$c->tenantId(), (int)$area]) ?: throw new HttpException(422, 'Unbekannter Bereich.');
        }
        $from = Support::optionalDate($c->req->input('valid_from'), 'gültig ab');
        $until = Support::optionalDate($c->req->input('valid_until'), 'gültig bis');
        if ($from !== null && $until !== null && $until < $from) {
            throw new HttpException(422, '„Gültig bis“ liegt vor „gültig ab“.');
        }
        return ['title' => mb_substr($title, 0, 120), 'body' => mb_substr($body, 0, 10000), 'mode' => $mode, 'channel' => $channel, 'area_id' => $areaId,
            'valid_from' => $from, 'valid_until' => $until, 'active' => $c->req->input('active') === '1' ? 1 : 0,
            'position' => max(0, min(999, (int)$c->req->input('position', '0')))];
    }
}
