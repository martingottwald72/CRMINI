<?php
declare(strict_types=1);

namespace App\Api;

use App\Authz\Authorizer;
use App\Authz\Permissions;
use App\Core\Auth;
use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Response;
use App\Crm\LeadController;
use App\Marketing\Campaigns;
use App\Marketing\Segments;
use App\Reports\Reports;
use App\Service\Cases;
use App\Service\Inbound;
use App\Support\Attachments;
use App\Support\Settings;
use App\Sync\Registry;
use App\Sync\SyncService;

/**
 * JSON-API v1 für native Clients (Apple-App), Integrationen und KI-Agenten.
 * Authentifizierung: Geräte-Token oder Agenten-Schlüssel (Bearer), gebunden an genau eine Mitgliedschaft;
 * Rechte = Rechte der Mitgliedschaft (je Anfrage neu), bei Agenten-Schlüsseln zusätzlich eingeschränkt (E-030).
 */
final class ApiController
{
    public const TOKEN_DAYS = 180;

    /** Ratenbegrenzung je Agenten-Schlüssel: Anfragen je Zeitfenster (Sekunden). */
    public const AGENT_RATE = [600, 300];

    /** Wird vom Kernel vor jedem geschützten Endpunkt aufgerufen. */
    public static function authenticate(Ctx $c): void
    {
        $h = $c->req->header('authorization');
        if (!preg_match('/^Bearer\s+(crm_[A-Za-z0-9_-]{20,})$/', $h, $m)) {
            throw new HttpException(401, 'Anmeldung erforderlich.');
        }
        $db = $c->db();
        $tok = $db->one('SELECT * FROM api_tokens WHERE token_hash = ?', [hash('sha256', $m[1])]);
        if (!$tok || $tok['revoked_at'] || $tok['expires_at'] < utc_now()) {
            throw new HttpException(401, 'Das Geräte-Token ist ungültig oder abgelaufen. Bitte erneut anmelden.');
        }
        $row = $db->one("SELECT t.*, m.id AS membership_id, u.id AS uid, u.email, u.name AS user_name, u.status AS user_status, u.is_operator, u.session_epoch
            FROM tenants t JOIN memberships m ON m.tenant_id = t.id AND m.id = ? AND m.status = 'active'
            JOIN users u ON u.id = m.user_id AND u.id = ? WHERE t.id = ?", [$tok['membership_id'], $tok['user_id'], $tok['tenant_id']]);
        if (!$row || $row['user_status'] !== 'active') {
            throw new HttpException(401, 'Der Zugang ist nicht mehr aktiv.');
        }
        if (in_array($row['status'], ['suspended', 'cancelled'], true)) {
            throw new HttpException(403, 'Dieser Mandant ist gesperrt.');
        }
        $c->user = ['id' => (int)$row['uid'], 'email' => $row['email'], 'name' => $row['user_name'], 'status' => 'active', 'is_operator' => 0];
        $c->tenant = array_intersect_key($row, array_flip(['id', 'slug', 'name', 'status', 'is_demo', 'plan', 'timezone', 'membership_id']));
        $c->authz = new Authorizer($db, (int)$row['id'], (int)$row['uid'], (int)$row['membership_id']);
        $c->params['_token_id'] = (string)$tok['id'];
        $c->params['_token_kind'] = ($tok['kind'] ?? 'device') === 'agent' ? 'agent' : 'device';
        $c->params['_token_name'] = (string)$tok['name'];
        $c->params['_token_write'] = (string)(int)($tok['can_write'] ?? 0);
        $c->params['_token_delete'] = (string)(int)($tok['can_delete'] ?? 0);
        if ($c->params['_token_kind'] === 'agent' && !(new Auth($db))->hit('api-agent:' . $tok['id'], self::AGENT_RATE[0], self::AGENT_RATE[1])) {
            throw new HttpException(429, 'Zu viele Anfragen mit diesem Agenten-Schlüssel. Bitte kurz warten.');
        }
        if (!$tok['last_used_at'] || $tok['last_used_at'] < gmdate('Y-m-d H:i:s', time() - 300)) {
            $db->run('UPDATE api_tokens SET last_used_at = ? WHERE id = ?', [utc_now(), $tok['id']]);
        }
    }

    public function token(Ctx $c): Response
    {
        $in = $c->req->json();
        $auth = new Auth($c->db());
        $user = $auth->attempt((string)($in['email'] ?? ''), (string)($in['password'] ?? ''), $c->req->ip);
        if (!$user) {
            throw new HttpException(401, 'E-Mail oder Passwort ist falsch.');
        }
        $tenants = $c->db()->all("SELECT t.id, t.slug, t.name, t.is_demo, t.timezone, t.status, m.id AS membership_id FROM memberships m JOIN tenants t ON t.id = m.tenant_id
            WHERE m.user_id = ? AND m.status = 'active' AND t.status NOT IN ('suspended','cancelled') ORDER BY t.name", [$user['id']]);
        $slug = (string)($in['tenant'] ?? '');
        $tenant = null;
        foreach ($tenants as $t) {
            if ($t['slug'] === $slug || ($slug === '' && count($tenants) === 1)) {
                $tenant = $t;
            }
        }
        if (!$tenant) {
            return Response::json(['error' => ['status' => 409, 'message' => 'Bitte einen Mandanten wählen.'],
                'tenants' => array_map(fn($t) => ['slug' => $t['slug'], 'name' => $t['name'], 'is_demo' => (bool)$t['is_demo']], $tenants)], 409);
        }
        $token = 'crm_' . random_token(32);
        $expires = gmdate('Y-m-d H:i:s', time() + self::TOKEN_DAYS * 86400);
        $c->db()->insert('api_tokens', ['tenant_id' => (int)$tenant['id'], 'user_id' => (int)$user['id'], 'membership_id' => (int)$tenant['membership_id'],
            'name' => mb_substr(trim((string)($in['device_name'] ?? 'Gerät')) ?: 'Gerät', 0, 120), 'platform' => mb_substr((string)($in['platform'] ?? ''), 0, 20) ?: null,
            'token_hash' => hash('sha256', $token), 'expires_at' => $expires, 'created_at' => utc_now()]);
        (new \App\Core\Audit($c->db()))->log((int)$tenant['id'], (int)$user['id'], 'api.token_created', null, null, ['device' => (string)($in['device_name'] ?? '')]);
        return Response::json(['token' => $token, 'expires_at' => $expires,
            'tenant' => ['slug' => $tenant['slug'], 'name' => $tenant['name'], 'timezone' => $tenant['timezone'], 'is_demo' => (bool)$tenant['is_demo']],
            'user' => ['id' => (int)$user['id'], 'name' => $user['name'], 'email' => $user['email']]], 201);
    }

    public function revoke(Ctx $c): Response
    {
        $c->db()->run('UPDATE api_tokens SET revoked_at = ? WHERE id = ? AND tenant_id = ?', [utc_now(), (int)$c->params['_token_id'], $c->tenantId()]);
        return Response::json(['ok' => true]);
    }

    public function me(Ctx $c): Response
    {
        $perms = [];
        foreach (array_keys(Permissions::all()) as $p) {
            [$r, $a] = explode('.', $p, 2);
            $lvl = $c->authz()->scope($r, $a);
            if ($lvl) {
                $perms[$p] = array_search($lvl, Permissions::SCOPES, true);
            }
        }
        return Response::json(['user' => $c->user, 'tenant' => ['slug' => $c->tenant['slug'], 'name' => $c->tenant['name'], 'timezone' => $c->tz(), 'is_demo' => (bool)$c->tenant['is_demo']],
            'permissions' => $perms, 'server_time' => utc_now(), 'api_version' => 1,
            'key' => ['kind' => $c->params['_token_kind'] ?? 'device', 'name' => $c->params['_token_name'] ?? '',
                'can_write' => ($c->params['_token_write'] ?? '0') === '1', 'can_delete' => ($c->params['_token_delete'] ?? '0') === '1',
                'resources' => self::isAgent($c) ? self::AGENT_RESOURCES : array_keys(Registry::TABLES)]]);
    }

    /** Stammdaten für Auswahllisten in der App. */
    public function meta(Ctx $c): Response
    {
        $db = $c->db();
        $tid = $c->tenantId();
        $int = static fn(array $rows, array $cols) => array_map(static function (array $r) use ($cols) {
            foreach ($cols as $k) {
                if (array_key_exists($k, $r) && $r[$k] !== null) {
                    $r[$k] = (int)$r[$k];
                }
            }
            return $r;
        }, $rows);
        if (self::isAgent($c)) {
            // Datenminimierung: nur, was für Leads, Unternehmen, Kontakte, Notizen und Aufgaben nötig ist
            return Response::json([
                'members' => $int($db->all("SELECT u.id, u.name FROM memberships m JOIN users u ON u.id = m.user_id WHERE m.tenant_id = ? AND m.status = 'active' AND u.status = 'active' ORDER BY u.name", [$tid]), ['id']),
                'areas' => $int($db->all('SELECT id, name, kind FROM areas WHERE tenant_id = ? ORDER BY position, name', [$tid]), ['id']),
                'enums' => array_filter(Registry::ENUMS, fn($k) => in_array(explode('.', $k)[0], self::AGENT_RESOURCES, true), ARRAY_FILTER_USE_KEY),
            ]);
        }
        $stages = $int($db->all('SELECT s.id, s.pipeline_id, s.name, s.position, s.probability, s.kind FROM pipeline_stages s WHERE s.tenant_id = ? ORDER BY s.pipeline_id, s.position', [$tid]),
            ['id', 'pipeline_id', 'position', 'probability']);
        $pipelines = $int($db->all('SELECT id, name, is_default FROM pipelines WHERE tenant_id = ? ORDER BY is_default DESC, name', [$tid]), ['id', 'is_default']);
        return Response::json([
            'pipelines' => array_map(fn($p) => $p + ['stages' => array_values(array_filter($stages, fn($s) => $s['pipeline_id'] === $p['id']))], $pipelines),
            'members' => $int($db->all("SELECT u.id, u.name, u.email FROM memberships m JOIN users u ON u.id = m.user_id WHERE m.tenant_id = ? AND m.status = 'active' AND u.status = 'active' ORDER BY u.name", [$tid]), ['id']),
            'teams' => $int($db->all('SELECT id, name FROM teams WHERE tenant_id = ? ORDER BY name', [$tid]), ['id']),
            'areas' => $int($db->all('SELECT id, name, kind FROM areas WHERE tenant_id = ? ORDER BY position, name', [$tid]), ['id']),
            'templates' => $int($db->all('SELECT id, name, subject FROM message_templates WHERE tenant_id = ? ORDER BY name', [$tid]), ['id']),
            'segments' => $int($db->all('SELECT id, name, entity FROM segments WHERE tenant_id = ? ORDER BY name', [$tid]), ['id']),
            'sla' => $int($db->all('SELECT priority, first_response_minutes, resolution_minutes FROM sla_policies WHERE tenant_id = ?', [$tid]), ['first_response_minutes', 'resolution_minutes']),
            'enums' => Registry::ENUMS,
        ]);
    }

    public function syncPull(Ctx $c): Response
    {
        $svc = new SyncService($c->db(), $c->authz(), $c->tenantId(), $c->userId());
        $snap = $c->req->q('snap');
        return Response::json($svc->pull((int)$c->req->q('cursor', '0'), $snap === '' ? null : $snap, (int)$c->req->q('limit', (string)SyncService::PAGE)));
    }

    public function syncPush(Ctx $c): Response
    {
        $in = $c->req->json();
        $svc = new SyncService($c->db(), $c->authz(), $c->tenantId(), $c->userId());
        return Response::json(['results' => $svc->push(is_array($in['mutations'] ?? null) ? $in['mutations'] : [], (int)$c->params['_token_id'])]);
    }

    // ----------------------------------------------------------- REST je Ressource (Web-Integrationen, Agenten, einfache Clients)

    /** Ressourcen, die Agenten-Schlüssel lesen und schreiben dürfen (E-030). Alles andere: 403. */
    public const AGENT_RESOURCES = ['company', 'contact', 'lead', 'activity'];

    /** Fachliche Sichten auf Aktivitäten: /notes = Notizen, /tasks = Aufgaben. */
    private const ACTIVITY_VIEWS = ['notes' => 'note', 'tasks' => 'task'];

    /** Verschachtelte Pfade /{eltern}/{uuid}/{notes|tasks|activities}: Eltern-Ressource und Verknüpfungsfeld der Aktivität. */
    private const PARENTS = ['leads' => ['lead', 'lead_id'], 'companies' => ['company', 'company_id'], 'contacts' => ['contact', 'contact_id']];

    /** Exakte Listenfilter (nur Felder, die die Ressource ausliefert). */
    private const FILTERS = ['email', 'status', 'type', 'priority', 'customer_status', 'lifecycle_stage', 'source'];

    private static function isAgent(Ctx $c): bool
    {
        return ($c->params['_token_kind'] ?? '') === 'agent';
    }

    /** Verweisfelder, deren Ziel für Agenten gesperrt ist (z. B. activity.case_id, lead.campaign_id). */
    private static function blockedRefs(string $res): array
    {
        return array_keys(array_filter(Registry::spec($res)['refs'], fn($target) => !in_array($target, self::AGENT_RESOURCES, true)));
    }

    /** Für Agenten: Verweise auf gesperrte Ressourcen aus der Ausgabe entfernen. */
    private static function redact(Ctx $c, string $res, ?array $rec): ?array
    {
        if ($rec === null || !self::isAgent($c) || !isset($rec['data']) || !is_array($rec['data'])) {
            return $rec;
        }
        foreach (self::blockedRefs($res) as $f) {
            unset($rec['data'][$f]);
        }
        return $rec;
    }

    private function resource(Ctx $c, ?string $segment = null): string
    {
        $map = ['companies' => 'company', 'contacts' => 'contact', 'leads' => 'lead', 'opportunities' => 'opportunity', 'activities' => 'activity',
            'notes' => 'activity', 'tasks' => 'activity',
            'quotes' => 'quote', 'orders' => 'order', 'projects' => 'project', 'campaigns' => 'campaign', 'campaign-members' => 'campaign_member',
            'cases' => 'case', 'case-messages' => 'case_message', 'contracts' => 'contract', 'products' => 'product', 'kb' => 'kb', 'notifications' => 'notification'];
        $res = $map[$segment ?? $c->params['resource'] ?? ''] ?? throw new HttpException(404, 'Unbekannte Ressource.');
        if (self::isAgent($c) && !in_array($res, self::AGENT_RESOURCES, true)) {
            throw new HttpException(403, 'Diese Ressource ist für Agenten-Schlüssel nicht freigegeben.');
        }
        return $res;
    }

    /** Aktivitätstyp der Sicht (/notes → note, /tasks → task), sonst null. */
    private function view(Ctx $c, ?string $segment = null): ?string
    {
        return self::ACTIVITY_VIEWS[$segment ?? $c->params['resource'] ?? ''] ?? null;
    }

    public function list(Ctx $c): Response
    {
        return $this->listing($c, $this->resource($c), $this->view($c));
    }

    /** Liste mit Sichtbereichsfilter, Suche, exakten Filtern und Seitenblättern. $fixed: zusätzliche Bedingungen (Spalte => Wert). */
    private function listing(Ctx $c, string $res, ?string $type, array $fixed = []): Response
    {
        $svc = new SyncService($c->db(), $c->authz(), $c->tenantId(), $c->userId());
        [$where, $params] = $svc->visibleWhere($res, 'x');
        $spec = Registry::spec($res);
        $limit = max(1, min(500, (int)$c->req->q('limit', '100')));
        $offset = max(0, (int)$c->req->q('offset', '0'));
        $q = $c->req->q('q');
        if ($q !== '') {
            $cols = array_values(array_intersect(['name', 'title', 'subject', 'last_name', 'first_name', 'email', 'number', 'company_name', 'contact_name', 'text'], $spec['read']));
            if ($cols) {
                $where .= ' AND (' . implode(' OR ', array_map(fn($col) => "LOWER(COALESCE(x.$col,'')) LIKE LOWER(?) ESCAPE '!'", $cols)) . ')';
                array_push($params, ...array_fill(0, count($cols), \App\Crm\Support::like($q)));
            }
        }
        if ($type !== null) {
            $fixed['type'] = $type;
        }
        foreach ($fixed as $col => $v) {
            $where .= " AND x.$col = ?";   // Spaltennamen nur aus Konstanten dieser Klasse
            $params[] = $v;
        }
        foreach (self::FILTERS as $f) {
            $v = $c->req->q($f);
            if ($v === '' || !in_array($f, $spec['read'], true) || isset($fixed[$f])) {
                continue;
            }
            $where .= $f === 'email' ? ' AND LOWER(x.email) = LOWER(?)' : " AND x.$f = ?";
            $params[] = $v;
        }
        foreach ($spec['refs'] as $f => $refRes) {
            $v = $c->req->q($f);
            if ($v === '' || isset($fixed[$f])) {
                continue;
            }
            if (self::isAgent($c) && !in_array($refRes, self::AGENT_RESOURCES, true)) {
                throw new HttpException(403, "Filter $f ist für Agenten-Schlüssel nicht freigegeben.");
            }
            if (!is_uuid($v)) {
                throw new HttpException(422, "Filter $f erwartet eine UUID.");
            }
            [$rw, $rp] = $svc->visibleWhere($refRes, 'r');
            $refId = $c->db()->value('SELECT r.id FROM ' . Registry::TABLES[$refRes] . " r WHERE $rw AND r.uuid = ?", [...$rp, strtolower($v)]);
            if (!$refId) {
                return Response::json(['items' => [], 'limit' => $limit, 'offset' => $offset]);   // unsichtbar = nicht vorhanden
            }
            $where .= " AND x.$f = ?";
            $params[] = (int)$refId;
        }
        if ($res === 'activity') {
            $open = $c->req->q('open');
            if ($open !== '') {
                $where .= $open === '1' || $open === 'true' ? ' AND x.done_at IS NULL' : ' AND x.done_at IS NOT NULL';
            }
            if (($due = $c->req->q('due_before')) !== '') {
                $where .= ' AND x.due_at IS NOT NULL AND x.due_at < ?';
                $params[] = self::utc($due, 'due_before');
            }
        }
        if (($since = $c->req->q('updated_since')) !== '') {
            $where .= ' AND x.updated_at >= ?';
            $params[] = self::utc($since, 'updated_since');
        }
        $rows = $c->db()->all("SELECT x.* FROM {$spec['table']} x WHERE $where ORDER BY x.id DESC LIMIT $limit OFFSET $offset", $params);
        $items = array_map(fn($r) => self::redact($c, $res, $r), $svc->serializeRows($res, $rows));
        return Response::json(['items' => $items, 'limit' => $limit, 'offset' => $offset]);
    }

    /** Zeitangabe ohne Offset gilt als UTC (Regel 6). */
    private static function utc(string $v, string $field): string
    {
        try {
            return (new \DateTimeImmutable($v, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        } catch (\Exception) {
            throw new HttpException(422, "Filter $field: ungültiger Zeitpunkt.");
        }
    }

    public function get(Ctx $c): Response
    {
        $res = $this->resource($c);
        $svc = new SyncService($c->db(), $c->authz(), $c->tenantId(), $c->userId());
        $row = $c->db()->one('SELECT id, ' . ($res === 'activity' ? 'type' : "'' AS type") . ' FROM ' . Registry::TABLES[$res] . ' WHERE tenant_id = ? AND uuid = ?',
            [$c->tenantId(), strtolower($c->params['uuid'] ?? '')]);
        $type = $this->view($c);
        $rec = $row && ($type === null || $row['type'] === $type) ? $svc->serializeOne($res, (int)$row['id']) : null;
        if (!$rec) {
            throw new HttpException(404, 'Datensatz nicht gefunden.');
        }
        return Response::json(self::redact($c, $res, $rec));
    }

    public function write(Ctx $c): Response
    {
        $res = $this->resource($c);
        $method = $c->req->method;
        $op = $method === 'POST' ? 'create' : ($method === 'DELETE' ? 'delete' : 'update');
        return $this->mutate($c, $res, $this->view($c), $op, $c->params['uuid'] ?? null, $c->req->json());
    }

    /** GET /api/v1/{leads|companies|contacts}/{uuid}/{notes|tasks|activities} – Aktivitäten eines sichtbaren Datensatzes. */
    public function childList(Ctx $c): Response
    {
        [$parentRes, $col, $parent, $type] = $this->nested($c);
        return $this->listing($c, 'activity', $type, [$col => (int)$parent['id']]);
    }

    /** POST /api/v1/{leads|companies|contacts}/{uuid}/{notes|tasks|activities} – Aktivität anlegen und verknüpfen. */
    public function childCreate(Ctx $c): Response
    {
        [$parentRes, $col, $parent, $type] = $this->nested($c);
        $in = $c->req->json();
        $data = is_array($in['data'] ?? null) ? $in['data'] : $in;
        $data[$col] = $parent['uuid'];
        return $this->mutate($c, 'activity', $type, 'create', null, ['id' => $in['id'] ?? null, 'data' => $data]);
    }

    /** @return array{0:string,1:string,2:array,3:?string} */
    private function nested(Ctx $c): array
    {
        [$parentRes, $col] = self::PARENTS[$c->params['parent'] ?? ''] ?? throw new HttpException(404, 'Unbekannte Ressource.');
        $sub = $c->params['sub'] ?? '';
        if ($sub !== 'activities' && !isset(self::ACTIVITY_VIEWS[$sub])) {
            throw new HttpException(404, 'Unbekannte Ressource.');
        }
        $this->resource($c, 'activities');    // Agenten-Freigabe prüfen
        $parent = $this->byUuid($c, $parentRes, 'read');
        return [$parentRes, $col, $parent, $this->view($c, $sub)];
    }

    /** POST /api/v1/tasks/{uuid}/complete bzw. /reopen – Aufgabe erledigen oder wieder öffnen. */
    public function taskComplete(Ctx $c): Response
    {
        $row = $c->db()->one("SELECT id, done_at FROM activities WHERE tenant_id = ? AND uuid = ? AND type = 'task' AND deleted_at IS NULL",
            [$c->tenantId(), strtolower($c->params['uuid'] ?? '')]);
        $rec = $row ? (new SyncService($c->db(), $c->authz(), $c->tenantId(), $c->userId()))->serializeOne('activity', (int)$row['id']) : null;
        if ($row && $row['done_at'] !== null && $rec) {
            return Response::json(['status' => 'applied', 'unchanged' => true, 'record' => self::redact($c, 'activity', $rec)]);   // Erledigt-Zeitpunkt bleibt
        }
        return $this->mutate($c, 'activity', 'task', 'update', $c->params['uuid'] ?? null,
            ['base_version' => $c->req->json()['base_version'] ?? null, 'data' => ['done_at' => utc_now()]]);
    }

    public function taskReopen(Ctx $c): Response
    {
        return $this->mutate($c, 'activity', 'task', 'update', $c->params['uuid'] ?? null,
            ['base_version' => $c->req->json()['base_version'] ?? null, 'data' => ['done_at' => null]]);
    }

    /**
     * Eine Änderung über denselben Weg wie die App (SyncService::push): Positivliste, Rechte, Statusregeln, Workflows, Versionen.
     * $type fixiert den Aktivitätstyp (Sicht /notes, /tasks). Idempotency-Key macht Wiederholungen ungefährlich.
     */
    private function mutate(Ctx $c, string $res, ?string $type, string $op, ?string $uuid, array $in): Response
    {
        if (self::isAgent($c)) {
            if (($c->params['_token_write'] ?? '0') !== '1') {
                throw new HttpException(403, 'Dieser Agenten-Schlüssel darf nur lesen.');
            }
            if ($op === 'delete' && ($c->params['_token_delete'] ?? '0') !== '1') {
                throw new HttpException(403, 'Dieser Agenten-Schlüssel darf nicht löschen.');
            }
        }
        $data = is_array($in['data'] ?? null) ? $in['data'] : $in;
        if (self::isAgent($c)) {
            foreach (self::blockedRefs($res) as $f) {
                if (array_key_exists($f, $data) && $data[$f] !== null && $data[$f] !== '') {
                    throw new HttpException(422, "Feld $f ist für Agenten-Schlüssel nicht freigegeben.");
                }
            }
        }
        if ($type !== null) {
            if ($op === 'create') {
                $data['type'] = $type;
            } else {
                $cur = $c->db()->value('SELECT type FROM activities WHERE tenant_id = ? AND uuid = ?', [$c->tenantId(), strtolower((string)$uuid)]);
                if ($cur !== $type) {
                    throw new HttpException(404, 'Datensatz nicht gefunden.');
                }
                if (isset($data['type']) && $data['type'] !== $type) {
                    throw new HttpException(422, 'Der Typ lässt sich hier nicht ändern – bitte /api/v1/activities verwenden.');
                }
            }
        }
        $tokenId = (int)$c->params['_token_id'];
        $mid = uuid_v4();
        $key = $c->req->header('idempotency-key');
        if ($key !== '') {
            if (!preg_match('/^[A-Za-z0-9._:-]{8,128}$/', $key)) {
                throw new HttpException(422, 'Idempotency-Key: 8 bis 128 Zeichen aus A–Z, a–z, 0–9, . _ : -');
            }
            $mid = self::hashUuid("mutation|$tokenId|$key");
        }
        if ($op === 'create') {
            $uuid = is_uuid($in['id'] ?? null) ? $in['id'] : ($key !== '' ? self::hashUuid("record|$tokenId|$key") : uuid_v4());
        }
        $ifMatch = $c->req->header('if-match');
        $svc = new SyncService($c->db(), $c->authz(), $c->tenantId(), $c->userId());
        $r = $svc->push([['mutation_id' => $mid, 'resource' => $res, 'op' => $op, 'id' => (string)$uuid,
            'base_version' => $ifMatch !== '' ? (int)trim($ifMatch, '"W/') : ($in['base_version'] ?? null), 'data' => $data]], $tokenId)[0];
        if (self::isAgent($c) && $r['status'] === 'applied' && empty($r['replayed'])) {
            $rid = $c->db()->value('SELECT id FROM ' . Registry::TABLES[$res] . ' WHERE tenant_id = ? AND uuid = ?', [$c->tenantId(), strtolower((string)$uuid)]);
            (new \App\Core\Audit($c->db()))->log($c->tenantId(), $c->userId(), "api.agent_$op", $res, $rid ? (int)$rid : null,
                ['key' => (string)($c->params['_token_name'] ?? ''), 'token_id' => $tokenId] + ($type ? ['type' => $type] : []));
        }
        if (isset($r['record'])) {
            $r['record'] = self::redact($c, $res, $r['record']);
        }
        $status = match ($r['status']) { 'applied' => $op === 'create' && empty($r['replayed']) ? 201 : 200, 'conflict' => 409, default => $r['code'] ?? 422 };
        return Response::json($r, $status);
    }

    /** Deterministische UUID aus einem Schlüssel (für Idempotenz). */
    private static function hashUuid(string $seed): string
    {
        $h = hash('sha256', $seed);
        return sprintf('%s-%s-5%s-%x%s-%s', substr($h, 0, 8), substr($h, 8, 4), substr($h, 13, 3), (hexdec($h[16]) & 0x3) | 0x8, substr($h, 17, 3), substr($h, 20, 12));
    }

    /** GET /api/v1/openapi.json – maschinenlesbare Beschreibung der Agenten-API (enthält keine Mandantendaten). */
    public function openapi(Ctx $c): Response
    {
        return Response::json(OpenApi::spec(rtrim((string)($c->app->cfg['url'] ?? ''), '/')));
    }

    // ----------------------------------------------------------- Fachaktionen

    public function caseReply(Ctx $c): Response
    {
        $case = $this->byUuid($c, 'case', 'update');
        $body = trim((string)($c->req->json()['body'] ?? ''));
        if ($body === '') {
            throw new HttpException(422, 'Bitte einen Text eingeben.');
        }
        Cases::reply($c->db(), $c->tenantId(), $case, $c->userId(), $body, (bool)($c->req->json()['wait_for_customer'] ?? true));
        return Response::json((new SyncService($c->db(), $c->authz(), $c->tenantId(), $c->userId()))->serializeOne('case', (int)$case['id']));
    }

    public function campaignEnroll(Ctx $c): Response
    {
        $camp = $this->byUuid($c, 'campaign', 'update');
        $in = $c->req->json();
        $contactIds = [];
        $leadIds = [];
        if (!empty($in['segment_id'])) {
            $seg = $c->db()->one('SELECT * FROM segments WHERE tenant_id = ? AND id = ?', [$c->tenantId(), (int)$in['segment_id']]);
            if (!$seg) {
                throw new HttpException(422, 'Unbekanntes Segment.');
            }
            $ids = Segments::ids($c->db(), $c->tenantId(), $seg, $c->authz()->scopeSql($seg['entity'], 'read', 'x'));
            $seg['entity'] === 'lead' ? $leadIds = $ids : $contactIds = $ids;
        }
        foreach (['contact_ids' => 'contact', 'lead_ids' => 'lead'] as $key => $res) {
            foreach ((array)($in[$key] ?? []) as $u) {
                $row = is_uuid($u) ? $c->db()->one('SELECT * FROM ' . Registry::TABLES[$res] . ' WHERE tenant_id = ? AND uuid = ?', [$c->tenantId(), strtolower($u)]) : null;
                if ($row && $c->authz()->can($res, 'read', $row)) {
                    $res === 'contact' ? $contactIds[] = (int)$row['id'] : $leadIds[] = (int)$row['id'];
                }
            }
        }
        $n = Campaigns::enroll($c->db(), $c->tenantId(), (int)$camp['id'], $contactIds, $leadIds, 'api');
        return Response::json(['enrolled' => $n]);
    }

    public function campaignActivate(Ctx $c): Response
    {
        $c->authz()->require('marketing.send');
        $camp = $this->byUuid($c, 'campaign', 'update');
        if (!in_array($camp['status'], ['planned', 'paused'], true)) {
            throw new HttpException(422, 'Nur geplante oder pausierte Kampagnen können gestartet werden.');
        }
        if (!Campaigns::steps($c->db(), $c->tenantId(), (int)$camp['id'])) {
            throw new HttpException(422, 'Bitte zuerst den Ablauf festlegen.');
        }
        Campaigns::activate($c->db(), $c->tenantId(), (int)$camp['id']);
        return Response::json(['ok' => true]);
    }

    public function campaignStats(Ctx $c): Response
    {
        $camp = $this->byUuid($c, 'campaign', 'read');
        return Response::json(Campaigns::stats($c->db(), $c->tenantId(), $camp, $c->authz()->scopeSql('opportunity', 'read', 'o')) + ['steps' => Campaigns::steps($c->db(), $c->tenantId(), (int)$camp['id'])]);
    }

    public function leadConvert(Ctx $c): Response
    {
        $lead = $this->byUuid($c, 'lead', 'update');
        $c->authz()->require('opportunity.create');
        $c->params['id'] = (string)$lead['id'];
        (new LeadController())->convert($c);
        $oppId = (int)$c->db()->value('SELECT converted_opportunity_id FROM leads WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $lead['id']]);
        return Response::json(['opportunity' => (new SyncService($c->db(), $c->authz(), $c->tenantId(), $c->userId()))->serializeOne('opportunity', $oppId)]);
    }

    /** Dateien eines Datensatzes (Liste). Sichtbarkeit wie in der Weboberfläche: über den Elterndatensatz. */
    public function files(Ctx $c): Response
    {
        $res = (string)($c->params['resource'] ?? '');
        if (!in_array($res, Attachments::RESOURCES, true)) {
            throw new HttpException(404, 'Unbekannte Ressource.');
        }
        $uuid = strtolower((string)($c->params['uuid'] ?? ''));
        $id = is_uuid($uuid) ? $c->db()->value('SELECT id FROM ' . Registry::TABLES[$res] . ' WHERE tenant_id = ? AND uuid = ?', [$c->tenantId(), $uuid]) : null;
        if (!$id) {
            throw new HttpException(404, 'Datensatz nicht gefunden.');
        }
        $row = $c->authz()->find($res, (int)$id);   // Sichtbereich wie überall (scopeSql), sonst 404
        $items = array_map(static fn(array $f) => ['id' => (int)$f['id'], 'filename' => $f['filename'], 'mime' => $f['mime'],
            'size_bytes' => (int)$f['size_bytes'], 'created_at' => $f['created_at'], 'uploader' => $f['uploader']], Attachments::list($c, $res, (int)$row['id']));
        return Response::json(['items' => $items, 'can_upload' => $c->authz()->can($res, 'update', $row)]);
    }

    /** Datei herunterladen. Fremder Mandant oder unsichtbarer Elterndatensatz → 404. */
    public function fileDownload(Ctx $c): Response
    {
        $id = (string)($c->params['id'] ?? '');
        $a = ctype_digit($id) ? $c->db()->one('SELECT * FROM attachments WHERE tenant_id = ? AND id = ? AND deleted_at IS NULL', [$c->tenantId(), (int)$id]) : null;
        if (!$a || !in_array($a['resource'], Attachments::RESOURCES, true)) {
            throw new HttpException(404, 'Datei nicht gefunden.');
        }
        $c->authz()->find($a['resource'], (int)$a['record_id']);   // Elterndatensatz nicht sichtbar → 404
        return Attachments::send($c, $a);
    }

    public function report(Ctx $c): Response
    {
        $c->authz()->require('reports.read');
        return Response::json(Reports::run($c, (string)($c->params['name'] ?? '')));
    }

    /** E-Mail-Eingang per Webhook (z. B. Weiterleitung von vertrieb@/info@ über einen Mail-Dienst). */
    public function inbound(Ctx $c): Response
    {
        $tenant = $c->db()->one("SELECT id, status FROM tenants WHERE slug = ?", [$c->params['tenant'] ?? '']);
        $secret = $tenant ? Settings::get($c->db(), (int)$tenant['id'], 'inbound_secret') : '';
        if (!$tenant || $secret === '' || !hash_equals($secret, (string)($c->params['secret'] ?? '')) || !in_array($tenant['status'], ['active', 'trial'], true)) {
            throw new HttpException(404, 'Nicht gefunden.');
        }
        if (!(new Auth($c->db()))->hit('inbound:' . $tenant['id'], 600, 3600)) {
            throw new HttpException(429, 'Zu viele Nachrichten.');
        }
        $in = $c->req->json();
        $r = Inbound::handle($c->db(), (int)$tenant['id'], (string)($in['from'] ?? ''), (string)($in['to'] ?? ''), (string)($in['subject'] ?? ''),
            mb_substr((string)($in['text'] ?? ''), 0, 50000), (string)($in['from_name'] ?? ''));
        return Response::json($r, 201);
    }

    private function byUuid(Ctx $c, string $res, string $action): array
    {
        $uuid = strtolower($c->params['uuid'] ?? '');
        $row = is_uuid($uuid) ? $c->db()->one('SELECT * FROM ' . Registry::TABLES[$res] . ' WHERE tenant_id = ? AND uuid = ? AND deleted_at IS NULL', [$c->tenantId(), $uuid]) : null;
        if (!$row || !$c->authz()->can($res, 'read', $row)) {
            throw new HttpException(404, 'Datensatz nicht gefunden.');
        }
        if ($action !== 'read' && !$c->authz()->can($res, $action, $row)) {
            throw new HttpException(403, 'Für diese Aktion fehlt die Berechtigung.');
        }
        return $row;
    }
}
