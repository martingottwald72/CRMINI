<?php
declare(strict_types=1);

namespace App\Sync;

use App\Authz\Authorizer;
use App\Core\Db;
use App\Core\HttpException;
use App\Crm\LeadController;
use App\Marketing\Campaigns;
use App\Sales\Contracts;
use App\Service\Cases;
use App\Workflow\Events;

/**
 * Synchronisation zwischen Server und Clients (Web-App ist Live-Client, native App ist Offline-Client).
 *
 * Pull: Änderungsprotokoll (change_log, per Trigger befüllt) ab Cursor; jeder Datensatz wird mit dem Sichtbereich der Person
 *       geprüft – nicht (mehr) sichtbare oder gelöschte Datensätze gehen als Tombstone (deleted=true) hinaus.
 * Push: Mutationen mit Client-UUID (Idempotenz über mutation_id), optimistische Sperre über base_version.
 *       Versionskonflikt → Status „conflict“ mit aktuellem Serverstand; der Client entscheidet (meins/Server).
 */
final class SyncService
{
    public const PAGE = 500;

    public function __construct(private Db $db, private Authorizer $authz, private int $tid, private int $uid)
    {
    }

    // ------------------------------------------------------------------ Pull

    /**
     * @param int $cursor letzter bestätigter Stand (0 = Erstabgleich)
     * @param string|null $snap Fortsetzungsmarke des Erstabgleichs "ressourcenIndex:letzteId"
     */
    public function pull(int $cursor, ?string $snap, int $limit = self::PAGE): array
    {
        $limit = max(1, min(1000, $limit));
        if ($cursor === 0 || $snap !== null) {
            return $this->snapshot($cursor, $snap, $limit);
        }
        $pruned = (int)$this->db->value("SELECT value FROM sync_state WHERE name = 'pruned_seq'");
        if ($cursor < $pruned) {
            return ['mode' => 'reset', 'cursor' => 0, 'changes' => [], 'has_more' => true, 'snap' => null];
        }
        $rows = $this->db->all('SELECT resource, record_id, MAX(seq) AS seq FROM change_log WHERE tenant_id = ? AND seq > ?
            GROUP BY resource, record_id ORDER BY MAX(seq) LIMIT ' . ($limit + 1), [$this->tid, $cursor]);
        $hasMore = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);
        $byRes = [];
        $next = $cursor;
        foreach ($rows as $r) {
            $byRes[$r['resource']][] = (int)$r['record_id'];
            $next = max($next, (int)$r['seq']);
        }
        $changes = [];
        foreach ($byRes as $res => $ids) {
            if (!isset(Registry::TABLES[$res])) {
                continue;
            }
            array_push($changes, ...$this->changesFor($res, $ids));
        }
        return ['mode' => 'delta', 'cursor' => $next, 'changes' => $changes, 'has_more' => $hasMore, 'snap' => null];
    }

    private function snapshot(int $cursor, ?string $snap, int $limit): array
    {
        if ($snap === null) {
            $cursor = (int)$this->db->value('SELECT COALESCE(MAX(seq), 0) FROM change_log');
            $snap = '0:0';
        }
        if (!preg_match('/^(\d{1,2}):(\d{1,12})$/', $snap, $m)) {
            throw new HttpException(422, 'Ungültige Fortsetzungsmarke.');
        }
        [$idx, $after] = [(int)$m[1], (int)$m[2]];
        $changes = [];
        while ($idx < count(Registry::ORDER) && count($changes) < $limit) {
            $res = Registry::ORDER[$idx];
            $spec = Registry::spec($res);
            [$where, $params] = $this->visibleWhere($res, 'x');
            $need = $limit - count($changes);
            $rows = $this->db->all("SELECT x.* FROM {$spec['table']} x WHERE $where AND x.id > ? ORDER BY x.id LIMIT $need", [...$params, $after]);
            array_push($changes, ...$this->serializeRows($res, $rows));
            if (count($rows) < $need) {
                $idx++;
                $after = 0;
            } else {
                $after = (int)end($rows)['id'];
            }
        }
        $done = $idx >= count(Registry::ORDER);
        return ['mode' => 'snapshot', 'cursor' => $cursor, 'changes' => $changes, 'has_more' => !$done, 'snap' => $done ? null : "$idx:$after"];
    }

    /** Sichtbarkeitsfilter je Ressource (Alias), inkl. Mandant; Löschungen werden für Deltas separat behandelt. */
    public function visibleWhere(string $res, string $a): array
    {
        $spec = Registry::spec($res);
        if ($res === 'notification') {
            return ["$a.tenant_id = ? AND $a.user_id = ?", [$this->tid, $this->uid]];
        }
        if ($spec['parent']) {
            [$col, $parentRes] = $spec['parent'];
            [$pw, $pp] = $this->authz->scopeSql($parentRes, 'read', 'p');
            $ptable = Registry::TABLES[$parentRes];
            return ["$a.tenant_id = ? AND EXISTS (SELECT 1 FROM $ptable p WHERE p.id = $a.$col AND $pw)", [$this->tid, ...$pp]];
        }
        return $this->authz->scopeSql($res, 'read', $a);
    }

    private function changesFor(string $res, array $ids): array
    {
        $spec = Registry::spec($res);
        [$where, $params] = $this->visibleWhere($res, 'x');
        $ph = Db::placeholders(count($ids));
        $visible = $this->db->all("SELECT x.* FROM {$spec['table']} x WHERE $where AND x.id IN ($ph)", [...$params, ...$ids]);
        $out = $this->serializeRows($res, $visible);
        $seen = array_column($visible, 'id');
        // Sichtbar ausgelieferter Elterndatensatz bringt seine sichtbaren Kinder mit (Verlauf eines übernommenen
        // oder wieder sichtbaren Tickets, Teilnehmer einer Kampagne); Upserts sind idempotent.
        foreach ($seen ? Registry::TABLES : [] as $child => $ctable) {
            $cspec = Registry::spec($child);
            if (($cspec['parent'][1] ?? null) !== $res) {
                continue;
            }
            [$cw, $cp] = $this->visibleWhere($child, 'c');
            $kids = $this->db->all("SELECT c.* FROM $ctable c WHERE $cw AND c.{$cspec['parent'][0]} IN (" . Db::placeholders(count($seen)) . ') ORDER BY c.id LIMIT 5000',
                [...$cp, ...array_map('intval', $seen)]);
            array_push($out, ...$this->serializeRows($child, $kids));
        }
        $missing = array_diff($ids, array_map('intval', $seen));
        if ($missing) {
            // Tombstones: gelöscht oder nicht (mehr) sichtbar – UUID nur, wenn Datensatz zu diesem Mandanten gehört
            $gone = [];
            foreach ($this->db->all("SELECT id, uuid FROM {$spec['table']} WHERE tenant_id = ? AND id IN (" . Db::placeholders(count($missing)) . ')', [$this->tid, ...$missing]) as $r) {
                if ($r['uuid']) {
                    $out[] = ['resource' => $res, 'id' => $r['uuid'], 'deleted' => true];
                    $gone[] = (int)$r['id'];
                }
            }
            // Abhängige Datensätze (Ticketnachrichten, Kampagnenteilnehmer) verschwinden mit dem Elterndatensatz vom Gerät
            foreach ($gone ? Registry::TABLES : [] as $child => $ctable) {
                $cspec = Registry::spec($child);
                if (($cspec['parent'][1] ?? null) !== $res) {
                    continue;
                }
                $col = $cspec['parent'][0];
                foreach ($this->db->all("SELECT uuid FROM $ctable WHERE tenant_id = ? AND $col IN (" . Db::placeholders(count($gone)) . ') AND uuid IS NOT NULL',
                    [$this->tid, ...$gone]) as $r) {
                    $out[] = ['resource' => $child, 'id' => $r['uuid'], 'deleted' => true];
                }
            }
        }
        return $out;
    }

    // ------------------------------------------------------------------ Serialisierung

    public function serializeRows(string $res, array $rows): array
    {
        if (!$rows) {
            return [];
        }
        $spec = Registry::spec($res);
        $uuidMaps = [];
        foreach ($spec['refs'] as $field => $refRes) {
            $ids = array_values(array_unique(array_filter(array_map(fn($r) => (int)($r[$field] ?? 0), $rows))));
            $uuidMaps[$field] = $ids ? array_column($this->db->all('SELECT id, uuid FROM ' . Registry::TABLES[$refRes] . ' WHERE tenant_id = ? AND id IN (' . Db::placeholders(count($ids)) . ')', [$this->tid, ...$ids]), 'uuid', 'id') : [];
        }
        $out = [];
        foreach ($rows as $r) {
            if (!empty($r['deleted_at'])) {
                $out[] = ['resource' => $res, 'id' => $r['uuid'], 'deleted' => true];
                continue;
            }
            $data = [];
            foreach ($spec['read'] as $f) {
                $v = $r[$f] ?? null;
                if (isset($spec['refs'][$f])) {
                    $v = $v ? ($uuidMaps[$f][(int)$v] ?? null) : null;
                } elseif ($v !== null && (in_array($f, Registry::INT_FIELDS, true) || in_array($f, ['owner_user_id', 'team_id', 'pipeline_id', 'score', 'step_position', 'current_version',
                        'sla_breached', 'csat_score', 'feedback_score', 'views', 'helpful_yes', 'helpful_no', 'is_public', 'author_user_id', 'segment_id', 'area_id'], true))) {
                    $v = (int)$v;
                }
                $data[$f] = $v;
            }
            $out[] = ['resource' => $res, 'id' => $r['uuid'], 'deleted' => false, 'version' => (int)($r['version'] ?? 1),
                'updated_at' => $r['updated_at'] ?? $r['created_at'] ?? null, 'data' => $data];
        }
        return $out;
    }

    public function serializeOne(string $res, int $id): ?array
    {
        $spec = Registry::spec($res);
        [$where, $params] = $this->visibleWhere($res, 'x');
        $row = $this->db->one("SELECT x.* FROM {$spec['table']} x WHERE $where AND x.id = ?", [...$params, $id]);
        return $row ? ($this->serializeRows($res, [$row])[0] ?? null) : null;
    }

    // ------------------------------------------------------------------ Push

    /** @return array<int,array> Ergebnisse in Eingangsreihenfolge */
    public function push(array $mutations, int $tokenId): array
    {
        if (count($mutations) > 200) {
            throw new HttpException(413, 'Höchstens 200 Änderungen je Anfrage.');
        }
        $results = [];
        foreach ($mutations as $m) {
            $mid = (string)($m['mutation_id'] ?? '');
            if (!is_uuid($mid)) {
                $results[] = ['mutation_id' => $mid, 'status' => 'rejected', 'error' => 'mutation_id muss eine UUID sein'];
                continue;
            }
            $prev = $this->db->one('SELECT result, token_id FROM sync_mutations WHERE tenant_id = ? AND mutation_id = ?', [$this->tid, $mid]);
            if ($prev) {
                // Wiederholung nur für dasselbe Gerät – fremde mutation_ids verraten keine Ergebnisse
                $results[] = (int)$prev['token_id'] === $tokenId ? json_decode($prev['result'], true) + ['replayed' => true]
                    : ['mutation_id' => $mid, 'status' => 'rejected', 'error' => 'mutation_id bereits verwendet'];
                continue;
            }
            $events = [];
            try {
                $result = $this->db->tx(function () use ($m, &$events) {
                    return $this->apply($m, $events);
                });
            } catch (HttpException $e) {
                $events = [];   // Transaktion zurückgerollt → keine Ereignisse auslösen
                $result = ['status' => $e->status === 409 ? 'conflict' : 'rejected', 'error' => $e->getMessage(), 'code' => $e->status];
            }
            $result = ['mutation_id' => $mid] + $result;
            foreach ($events as $ev) {
                Events::emit($this->db, $this->tid, $this->uid, ...$ev);
            }
            if (in_array($result['status'], ['applied', 'rejected'], true)) {
                // Serverstand nach Workflows neu laden
                if (isset($result['record']['id'], $result['_rid'])) {
                    $result['record'] = $this->serializeOne($m['resource'], (int)$result['_rid']) ?? $result['record'];
                }
                unset($result['_rid']);
                try {
                    $this->db->insert('sync_mutations', ['tenant_id' => $this->tid, 'token_id' => $tokenId, 'mutation_id' => $mid,
                        'result' => json_encode($result, JSON_UNESCAPED_UNICODE), 'created_at' => utc_now()]);
                } catch (\PDOException $e) {
                    if (!$this->db->isUniqueViolation($e)) {
                        throw $e;
                    }
                }
            }
            unset($result['_rid']);
            $results[] = $result;
        }
        return $results;
    }

    /** Eine Mutation anwenden (innerhalb einer Transaktion). Ereignisse werden gesammelt und danach ausgelöst. */
    public function apply(array $m, array &$events): array
    {
        $res = (string)($m['resource'] ?? '');
        if (!isset(Registry::TABLES[$res])) {
            throw new HttpException(422, 'Unbekannte Ressource.');
        }
        $spec = Registry::spec($res);
        $op = (string)($m['op'] ?? '');
        if (!in_array($op, $spec['ops'], true)) {
            throw new HttpException(403, 'Diese Änderung ist für ' . $res . ' nicht erlaubt.');
        }
        $uuid = (string)($m['id'] ?? '');
        if (!is_uuid($uuid)) {
            throw new HttpException(422, 'id muss eine UUID sein.');
        }
        $uuid = strtolower($uuid);
        $data = is_array($m['data'] ?? null) ? $m['data'] : [];
        $table = $spec['table'];
        $existing = $this->db->one("SELECT * FROM $table WHERE tenant_id = ? AND uuid = ?", [$this->tid, $uuid]);

        if ($op === 'create') {
            if ($existing) {
                $rec = $this->serializeOne($res, (int)$existing['id']);
                if ($rec) {
                    return ['status' => 'applied', 'record' => $rec, '_rid' => (int)$existing['id']];
                }
                throw new HttpException(409, 'Die Kennung ist bereits vergeben.');
            }
            $id = $this->create($res, $spec, $uuid, $data, $events);
            return ['status' => 'applied', 'record' => $this->serializeOne($res, $id), '_rid' => $id];
        }

        if (!$existing || !empty($existing['deleted_at'])) {
            throw new HttpException(404, 'Datensatz nicht gefunden.');
        }
        $id = (int)$existing['id'];
        if (!$this->canWrite($res, $spec, $existing, $op === 'delete' ? 'delete' : 'update')) {
            throw new HttpException(403, 'Für diese Änderung fehlt die Berechtigung.');
        }
        $hasVersion = array_key_exists('version', $existing);
        if ($hasVersion && isset($m['base_version']) && (int)$m['base_version'] !== (int)$existing['version']) {
            return ['status' => 'conflict', 'error' => 'Der Datensatz wurde zwischenzeitlich geändert.', 'record' => $this->serializeOne($res, $id), '_rid' => $id];
        }
        if ($op === 'delete') {
            $this->db->run("UPDATE $table SET deleted_at = ?, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ?", [utc_now(), utc_now(), $this->tid, $id]);
            return ['status' => 'applied', 'record' => ['resource' => $res, 'id' => $uuid, 'deleted' => true]];
        }
        $this->update($res, $spec, $existing, $data, $events);
        return ['status' => 'applied', 'record' => $this->serializeOne($res, $id), '_rid' => $id];
    }

    private function canWrite(string $res, array $spec, array $row, string $action): bool
    {
        if ($res === 'notification') {
            return (int)$row['user_id'] === $this->uid;
        }
        if ($spec['parent']) {
            [$col, $parentRes] = $spec['parent'];
            $parent = $this->db->one('SELECT * FROM ' . Registry::TABLES[$parentRes] . ' WHERE tenant_id = ? AND id = ?', [$this->tid, $row[$col]]);
            return $parent && $this->authz->can($parentRes, 'update', $parent);
        }
        return $this->authz->can($res, $action, $row);
    }

    /** Eingabefelder prüfen und in Spaltenwerte übersetzen (Verweise: UUID → interne ID, nur sichtbare Datensätze). */
    private function fields(string $res, array $spec, array $data, bool $isCreate): array
    {
        $out = [];
        foreach ($data as $f => $v) {
            if (!in_array($f, $spec['write'], true)) {
                continue; // nicht schreibbare Felder werden ignoriert (z. B. score, number)
            }
            if (isset($spec['refs'][$f])) {
                $out[$f] = $v === null || $v === '' ? null : $this->resolveRef($spec['refs'][$f], (string)$v);
                continue;
            }
            if ($v === null || $v === '') {
                $out[$f] = in_array($f, ['amount_cents', 'budget_cents', 'actual_cost_cents', 'expected_revenue_cents', 'value_cents', 'price_cents'], true) ? 0 : null;
                continue;
            }
            if (in_array($f, Registry::INT_FIELDS, true)) {
                if (!is_numeric($v)) {
                    throw new HttpException(422, "Feld $f muss eine Zahl sein.");
                }
                $out[$f] = (int)$v;
            } elseif (in_array($f, Registry::DATETIME_FIELDS, true)) {
                $d = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', (string)$v) ?: (strtotime((string)$v) ? new \DateTimeImmutable('@' . strtotime((string)$v)) : null);
                if (!$d) {
                    throw new HttpException(422, "Feld $f: ungültiger Zeitpunkt.");
                }
                $out[$f] = $d->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            } elseif (in_array($f, Registry::DATE_FIELDS, true)) {
                if (!\DateTimeImmutable::createFromFormat('!Y-m-d', (string)$v)) {
                    throw new HttpException(422, "Feld $f: Datum im Format JJJJ-MM-TT erwartet.");
                }
                $out[$f] = (string)$v;
            } else {
                $s = trim((string)$v);
                $enum = Registry::ENUMS["$res.$f"] ?? null;
                if ($enum !== null && !in_array($s, $enum, true)) {
                    throw new HttpException(422, "Ungültiger Wert für $f.");
                }
                if ($f === 'email' || $f === 'requester_email') {
                    if (!filter_var($s, FILTER_VALIDATE_EMAIL)) {
                        throw new HttpException(422, 'Ungültige E-Mail-Adresse.');
                    }
                    $s = mb_strtolower($s);
                }
                if ($f === 'website') {
                    if (!preg_match('#^[a-z][a-z0-9+.-]*:#i', $s)) {
                        $s = 'https://' . $s;
                    }
                    if (!preg_match('#^https?://[^\s]+$#i', $s)) {
                        throw new HttpException(422, 'Website muss mit http:// oder https:// beginnen.');
                    }
                }
                if ($f === 'currency' && !preg_match('/^[A-Z]{3}$/', $s)) {
                    throw new HttpException(422, 'Währung als ISO-Code (z. B. EUR).');
                }
                $out[$f] = mb_substr($s, 0, in_array($f, ['notes', 'body', 'description', 'scope_text'], true) ? 20000 : 190);
            }
        }
        // Wertebereiche wie im Web (Vertragslaufzeit, Kündigungsfrist, Wahrscheinlichkeit)
        foreach (['renewal_term_months' => [1, 120], 'notice_period_days' => [0, 730], 'probability' => [0, 100]] as $f => [$min, $max]) {
            if (isset($out[$f]) && ($out[$f] < $min || $out[$f] > $max)) {
                throw new HttpException(422, "Wert für $f muss zwischen $min und $max liegen.");
            }
        }
        foreach (['assignee_user_id'] as $f) {
            if (!empty($out[$f]) && !$this->db->value("SELECT 1 FROM memberships WHERE tenant_id = ? AND user_id = ? AND status = 'active'", [$this->tid, $out[$f]])) {
                throw new HttpException(422, 'Die gewählte Person gehört nicht zu diesem Mandanten.');
            }
        }
        if (!empty($out['area_id']) && !$this->db->value('SELECT 1 FROM areas WHERE tenant_id = ? AND id = ?', [$this->tid, $out['area_id']])) {
            throw new HttpException(422, 'Unbekannter Bereich.');
        }
        if ($isCreate) {
            foreach ($spec['required'] as $f) {
                if (($out[$f] ?? null) === null || $out[$f] === '') {
                    throw new HttpException(422, "Pflichtfeld fehlt: $f.");
                }
            }
        }
        return $out;
    }

    private function resolveRef(string $res, string $uuid): int
    {
        if (!is_uuid($uuid)) {
            throw new HttpException(422, 'Verweis muss eine UUID sein.');
        }
        [$where, $params] = $this->visibleWhere($res, 'x');
        $id = $this->db->value('SELECT x.id FROM ' . Registry::TABLES[$res] . " x WHERE $where AND x.uuid = ?", [...$params, strtolower($uuid)]);
        if (!$id) {
            throw new HttpException(422, 'Der verknüpfte Datensatz wurde nicht gefunden.');
        }
        return (int)$id;
    }

    private function create(string $res, array $spec, string $uuid, array $data, array &$events): int
    {
        if ($res === 'case_message') {
            $f = $this->fields($res, $spec, $data, true);
            $case = $this->db->one('SELECT * FROM cases WHERE tenant_id = ? AND id = ?', [$this->tid, $f['case_id']]);
            if (!$case || !$this->authz->can('case', 'update', $case)) {
                throw new HttpException(403, 'Für dieses Ticket fehlt die Berechtigung.');
            }
            return $f['direction'] === 'out'
                ? Cases::reply($this->db, $this->tid, $case, $this->uid, $f['body'], true, $uuid)
                : Cases::message($this->db, $this->tid, (int)$case['id'], 'note', $this->uid, $f['body'], null, $uuid);
        }
        $this->authz->require("$res.create");
        $f = $this->fields($res, $spec, $data, true);
        $now = utc_now();
        $own = ['owner_user_id' => $this->uid, 'team_id' => $this->authz->teamIds()[0] ?? null];
        switch ($res) {
            case 'case':
                if (!empty($f['assignee_user_id']) && (int)$f['assignee_user_id'] !== $this->uid && $this->authz->scope('case', 'assign') === 0) {
                    throw new HttpException(403, 'Für das Zuweisen fehlt die Berechtigung.');
                }
                return Cases::create($this->db, $this->tid, $this->uid, $f + $own + ['uuid' => $uuid, 'channel' => $f['channel'] ?? 'phone']);
            case 'contract':
                return Contracts::create($this->db, $this->tid, $this->uid, $f + $own + ['uuid' => $uuid]);
            case 'opportunity':
                $stage = $this->stage($f['stage_id'] ?? null, true);
                $f['stage_id'] = (int)$stage['id'];
                $f['pipeline_id'] = (int)$stage['pipeline_id'];
                $f['probability'] ??= (int)$stage['probability'];
                $f['currency'] ??= 'EUR';
                break;
            case 'lead':
                $f['status'] ??= 'new';
                break;
            case 'activity':
                if (!empty($f['assignee_user_id']) && (int)$f['assignee_user_id'] !== $this->uid && $this->authz->scope('activity', 'assign') === 0) {
                    throw new HttpException(403, 'Für das Zuweisen fehlt die Berechtigung.');
                }
                if (empty($f['done_at']) && ($f['type'] ?? '') === 'note') {
                    $f['done_at'] = $now;
                }
                $f['assignee_user_id'] ??= $this->uid;
                break;
        }
        $id = $this->db->insert($spec['table'], $f + $own + ['tenant_id' => $this->tid, 'uuid' => $uuid, 'created_at' => $now, 'updated_at' => $now]);
        if (in_array($res, ['lead', 'contact', 'company', 'opportunity'], true)) {
            $events[] = ["$res.created", $res, $id];
        }
        return $id;
    }

    private function update(string $res, array $spec, array $row, array $data, array &$events): void
    {
        $f = $this->fields($res, $spec, $data, false);
        if (!$f) {
            return;
        }
        $id = (int)$row['id'];
        $now = utc_now();
        switch ($res) {
            case 'lead':
                if (isset($f['status']) && $f['status'] !== $row['status']) {
                    if (!in_array($f['status'], LeadController::TRANSITIONS[$row['status']] ?? [], true)) {
                        throw new HttpException(422, 'Dieser Statuswechsel ist nicht möglich.');
                    }
                    $events[] = ['lead.status_changed', 'lead', $id, ['field' => 'status', 'from' => $row['status'], 'to' => $f['status']]];
                }
                break;
            case 'opportunity':
                if (isset($f['stage_id']) && (int)$f['stage_id'] !== (int)$row['stage_id']) {
                    $stage = $this->stage($f['stage_id'], false);
                    $old = $this->stage((int)$row['stage_id'], false);
                    if ((int)$stage['pipeline_id'] !== (int)$row['pipeline_id']) {
                        throw new HttpException(422, 'Die Phase gehört zu einer anderen Pipeline.');
                    }
                    if ($stage['kind'] === 'lost' && ($f['lost_reason'] ?? $row['lost_reason']) === null) {
                        throw new HttpException(422, 'Bitte einen Verlustgrund angeben.');
                    }
                    $f['probability'] = (int)$stage['probability'];
                    $f['won_at'] = $stage['kind'] === 'won' ? ($row['won_at'] ?? $now) : null;
                    $f['closed_at'] = $stage['kind'] === 'open' ? null : ($row['closed_at'] ?? $now);
                    if ($stage['kind'] !== 'lost') {
                        $f['lost_reason'] = null;
                    }
                    $events[] = ['opportunity.stage_changed', 'opportunity', $id, ['field' => 'stage_id', 'from' => (string)$row['stage_id'], 'to' => (string)$stage['id']]];
                    if ($stage['kind'] !== 'open' && $old['kind'] === 'open') {
                        $events[] = ['opportunity.' . $stage['kind'], 'opportunity', $id];
                    }
                }
                break;
            case 'company':
                if (!empty($f['parent_company_id']) && (int)$f['parent_company_id'] === $id) {
                    throw new HttpException(422, 'Ein Unternehmen kann nicht unter sich selbst hängen.');
                }
                break;
            case 'activity':
                if (array_key_exists('assignee_user_id', $f) && (int)$f['assignee_user_id'] !== (int)$row['assignee_user_id'] && !$this->authz->can('activity', 'assign', $row)) {
                    throw new HttpException(403, 'Für das Zuweisen fehlt die Berechtigung.');
                }
                break;
            case 'case':
                if (array_key_exists('assignee_user_id', $f) && (int)$f['assignee_user_id'] !== (int)$row['assignee_user_id'] && !$this->authz->can('case', 'assign', $row)) {
                    throw new HttpException(403, 'Für das Zuweisen fehlt die Berechtigung.');
                }
                if (isset($f['status']) && $f['status'] !== $row['status']) {
                    $to = $f['status'];
                    unset($f['status']);
                    if (!Cases::setStatus($this->db, $this->tid, $row, $to, $this->uid)) {
                        throw new HttpException(409, 'Das Ticket wurde zwischenzeitlich geändert.');
                    }
                    $row = $this->db->one('SELECT * FROM cases WHERE tenant_id = ? AND id = ?', [$this->tid, $id]);
                    if (!$f) {
                        return;
                    }
                }
                if (isset($f['priority']) && $f['priority'] !== $row['priority']) {
                    [$f['first_response_due_at'], $f['resolution_due_at']] = Cases::dueDates($this->db, $this->tid, $f['priority'], $row['created_at']);
                }
                break;
            case 'contract':
                if (isset($f['status']) && $f['status'] !== $row['status']) {
                    if ($f['status'] === 'notice_given' || $f['status'] === 'cancelled') {
                        Contracts::cancel($this->db, $this->tid, $row, $this->uid, (string)($f['cancel_reason'] ?? ''), $f['status'] === 'cancelled');
                        return;
                    }
                    if (!($row['status'] === 'draft' && $f['status'] === 'active')) {
                        throw new HttpException(422, 'Dieser Statuswechsel ist nicht möglich.');
                    }
                }
                break;
            case 'campaign_member':
                if (!Campaigns::memberVisible($this->authz, $this->tid, $row)) {
                    throw new HttpException(404, 'Der Datensatz wurde nicht gefunden.');
                }
                if (!in_array($f['status'], Campaigns::MANUAL_STATUS, true)) {
                    throw new HttpException(422, 'Dieser Status ergibt sich aus Versand, Klick, Abmeldung oder Konversion und lässt sich nicht von Hand setzen.');
                }
                $was = (string)$row['status'];
                if ($f['status'] === 'registered' && !in_array($was, ['registered', 'attended'], true)) {
                    Campaigns::register($this->db, $this->tid, $id, $this->uid);          // Kapazität gilt auch über die API
                } else {
                    Campaigns::setStatus($this->db, $this->tid, $id, (string)$f['status'], true, $this->uid);
                }
                if (in_array($was, ['registered', 'attended'], true) && !in_array($f['status'], ['registered', 'attended'], true)) {
                    Campaigns::promoteWaitlist($this->db, $this->tid, (int)$row['campaign_id'], $this->uid);
                }
                return;
            case 'notification':
                $this->db->run('UPDATE notifications SET read_at = ?, updated_at = ? WHERE tenant_id = ? AND id = ? AND user_id = ?',
                    [$f['read_at'] ?? null, $now, $this->tid, $id, $this->uid]);
                return;
        }
        $f['updated_at'] = $now;
        $f['version'] = (int)$row['version'] + 1;
        $n = $this->db->update($spec['table'], $f, 'tenant_id = ? AND id = ? AND version = ?', [$this->tid, $id, (int)$row['version']]);
        if ($n !== 1) {
            throw new HttpException(409, 'Der Datensatz wurde zwischenzeitlich geändert.');
        }
        if ($res === 'contact') {
            \App\Marketing\Scoring::recomputeContact($this->db, $this->tid, $id);
        } elseif ($res === 'lead') {
            \App\Marketing\Scoring::recomputeLead($this->db, $this->tid, $id);
        }
    }

    private function stage(?int $id, bool $defaultOpen): array
    {
        if ($id) {
            $s = $this->db->one('SELECT * FROM pipeline_stages WHERE tenant_id = ? AND id = ?', [$this->tid, $id]);
            if (!$s) {
                throw new HttpException(422, 'Unbekannte Phase.');
            }
            if ($defaultOpen && $s['kind'] !== 'open') {
                throw new HttpException(422, 'Neue Chancen beginnen in einer offenen Phase.');
            }
            return $s;
        }
        $s = $this->db->one("SELECT s.* FROM pipeline_stages s JOIN pipelines p ON p.tenant_id = s.tenant_id AND p.id = s.pipeline_id
            WHERE s.tenant_id = ? AND p.is_default = 1 AND s.kind = 'open' ORDER BY s.position LIMIT 1", [$this->tid]);
        return $s ?? throw new HttpException(422, 'Keine Pipeline vorhanden.');
    }
}
