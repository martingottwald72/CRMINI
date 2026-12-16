<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Ctx;
use App\Core\Db;
use App\Core\HttpException;
use App\Core\Response;

/** Angebote mit unveränderlichen Versionen (docs/anforderungen/angebote-auftraege-projekte.md). */
final class QuoteController
{
    public const STATUS = ['draft' => 'Entwurf', 'sent' => 'Versendet', 'accepted' => 'Angenommen', 'rejected' => 'Abgelehnt'];
    public const TRANSITIONS = ['draft' => ['sent'], 'sent' => ['accepted', 'rejected', 'draft'], 'accepted' => [], 'rejected' => []];

    public function index(Ctx $c): Response
    {
        [$w, $p] = $c->authz()->scopeSql('quote', 'read', 'q');
        $status = $c->req->q('status', 'open');
        if ($status === 'open') {
            $w .= " AND q.status IN ('draft','sent')";
        } elseif (isset(self::STATUS[$status])) {
            $w .= ' AND q.status = ?';
            $p[] = $status;
        }
        $rows = $c->db()->all(
            "SELECT q.*, v.amount_cents, v.currency, v.valid_until, co.name AS company_name, o.title AS opp_title
             FROM quotes q
             JOIN quote_versions v ON v.tenant_id = q.tenant_id AND v.quote_id = q.id AND v.version_no = q.current_version
             JOIN opportunities o ON o.tenant_id = q.tenant_id AND o.id = q.opportunity_id
             LEFT JOIN companies co ON co.tenant_id = q.tenant_id AND co.id = q.company_id AND co.deleted_at IS NULL
             WHERE $w ORDER BY q.created_at DESC LIMIT 500", $p
        );
        return $c->render('crm/quotes/index', ['title' => 'Angebote', 'rows' => $rows, 'status' => $status]);
    }

    public function create(Ctx $c, array $row = [], ?string $error = null): Response
    {
        $opp = $c->authz()->find('opportunity', (int)($row['opportunity_id'] ?? $c->req->q('opportunity_id')));
        $row += ['title' => 'Angebot ' . $opp['title'], 'amount' => number_format((int)$opp['amount_cents'] / 100, 2, ',', '.'),
            'currency' => $opp['currency'], 'valid_until' => gmdate('Y-m-d', time() + 30 * 86400)];
        return $c->render('crm/quotes/form', ['title' => 'Angebot erstellen', 'row' => $row, 'opp' => $opp, 'error' => $error], $error ? 422 : 200);
    }

    public function store(Ctx $c): Response
    {
        $opp = $c->authz()->find('opportunity', (int)$c->req->input('opportunity_id'));
        return Support::form($c, function () use ($c, $opp) {
            $title = $c->req->input('title');
            Support::required($title, 'Titel');
            $v = $this->versionInput($c);
            $tid = $c->tenantId();
            $create = fn() => $c->db()->tx(function (Db $db) use ($c, $opp, $title, $v, $tid): int {
                $now = utc_now();
                $qid = $db->insert('quotes', [
                    'tenant_id' => $tid, 'opportunity_id' => (int)$opp['id'], 'company_id' => $opp['company_id'],
                    'number' => Support::nextNumber($c, 'quotes', 'A'), 'title' => mb_substr($title, 0, 190),
                    'status' => 'draft', 'current_version' => 1,
                    'owner_user_id' => $opp['owner_user_id'] ?? $c->userId(), 'team_id' => $opp['team_id'],
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                $db->insert('quote_versions', $v + ['tenant_id' => $tid, 'quote_id' => $qid, 'version_no' => 1, 'created_by_user_id' => $c->userId(), 'created_at' => $now]);
                Support::history($c, ['opportunity_id' => $opp['id'], 'company_id' => $opp['company_id']], 'Angebot erstellt (Version 1)');
                return $qid;
            });
            try {
                $id = $create();
            } catch (\PDOException $e) {
                if (!$c->db()->isUniqueViolation($e)) {
                    throw $e;
                }
                $id = $create(); // gleichzeitige Nummernvergabe: einmal mit neuer Nummer wiederholen
            }
            Support::audit($c, 'quote.created', 'quote', $id);
            $c->flash('success', 'Angebot angelegt.');
            return $c->redirect($c->t("/quotes/$id"));
        }, fn($err) => $this->create($c, $c->req->post, $err));
    }

    public function show(Ctx $c, ?string $error = null): Response
    {
        $q = $c->authz()->find('quote', $c->id());
        $db = $c->db();
        $versions = $db->all('SELECT v.*, u.name AS author FROM quote_versions v LEFT JOIN users u ON u.id = v.created_by_user_id
                              WHERE v.tenant_id = ? AND v.quote_id = ? ORDER BY v.version_no DESC', [$c->tenantId(), $q['id']]);
        [$w, $p] = $c->authz()->scopeSql('opportunity', 'read', 'x');
        $opp = $db->one("SELECT x.id, x.title FROM opportunities x WHERE $w AND x.id = ?", [...$p, $q['opportunity_id']]);
        [$wco, $pco] = $c->authz()->scopeSql('company', 'read', 'x');
        $company = $q['company_id'] ? $db->value("SELECT x.name FROM companies x WHERE $wco AND x.id = ?", [...$pco, $q['company_id']]) : null;
        return $c->render('crm/quotes/show', [
            'title' => $q['number'] . ' · ' . $q['title'], 'q' => $q, 'versions' => $versions, 'current' => $versions[0],
            'opp' => $opp, 'company' => $company, 'error' => $error,
            'canEdit' => $c->authz()->can('quote', 'update', $q),
        ], $error ? 422 : 200);
    }

    /** Neue, unveränderliche Version. Nur in Entwurf/Versendet; setzt Status auf Entwurf. */
    public function addVersion(Ctx $c): Response
    {
        $q = $c->authz()->find('quote', $c->id(), 'update');
        if (!in_array($q['status'], ['draft', 'sent'], true)) {
            throw new HttpException(422, 'Ein angenommenes oder abgelehntes Angebot kann nicht mehr überarbeitet werden.');
        }
        try {
            $v = $this->versionInput($c);
        } catch (HttpException $e) {
            if ($e->status !== 422) {
                throw $e;
            }
            return $this->show($c, $e->getMessage());
        }
        $tid = $c->tenantId();
        try {
          $no = $c->db()->tx(function (Db $db) use ($c, $q, $v, $tid): int {
            $no = (int)$db->value('SELECT MAX(version_no) FROM quote_versions WHERE tenant_id = ? AND quote_id = ?', [$tid, $q['id']]) + 1;
            $db->insert('quote_versions', $v + ['tenant_id' => $tid, 'quote_id' => (int)$q['id'], 'version_no' => $no, 'created_by_user_id' => $c->userId(), 'created_at' => utc_now()]);
            $n = $db->run("UPDATE quotes SET current_version = ?, status = 'draft', version = version + 1, updated_at = ?
                           WHERE tenant_id = ? AND id = ? AND version = ? AND status IN ('draft','sent')",
                [$no, utc_now(), $tid, $q['id'], (int)$c->req->input('version')])->rowCount();
            if ($n !== 1) {
                throw new HttpException(409, 'Das Angebot wurde zwischenzeitlich geändert. Bitte neu laden.');
            }
            Support::history($c, ['opportunity_id' => $q['opportunity_id'], 'company_id' => $q['company_id']], "Angebot {$q['number']}: Version $no erstellt");
            return $no;
          });
        } catch (\PDOException $e) {
            if (!$c->db()->isUniqueViolation($e)) {
                throw $e;
            }
            throw new HttpException(409, 'Gleichzeitig wurde eine andere Version angelegt. Bitte neu laden.');
        }
        Support::audit($c, 'quote.version', 'quote', (int)$q['id'], ['version' => $no]);
        $c->flash('success', "Version $no angelegt.");
        return $c->redirect($c->t('/quotes/' . $q['id']));
    }

    public function status(Ctx $c): Response
    {
        $q = $c->authz()->find('quote', $c->id(), 'update');
        $to = $c->req->input('status');
        if (!in_array($to, self::TRANSITIONS[$q['status']] ?? [], true)) {
            throw new HttpException(422, 'Dieser Statuswechsel ist nicht möglich.');
        }
        $now = utc_now();
        $tid = $c->tenantId();
        // Annahme setzt die Chance automatisch auf „Gewonnen“ (Entscheidung Martin, E-010) – nur mit Änderungsrecht an der Chance
        $opp = $to === 'accepted' ? $c->db()->one('SELECT * FROM opportunities WHERE tenant_id = ? AND id = ? AND deleted_at IS NULL', [$tid, $q['opportunity_id']]) : null;
        $canWin = $opp && $c->authz()->can('opportunity', 'update', $opp);
        $won = $c->db()->tx(function (Db $db) use ($c, $q, $to, $now, $tid, $opp, $canWin): ?string {
            // Optimistische Sperre: Status gilt nur für die Fassung, die die Person gesehen hat
            $n = $db->update('quotes', [
                'status' => $to, 'sent_at' => $to === 'sent' ? $now : $q['sent_at'],
                'decided_at' => in_array($to, ['accepted', 'rejected'], true) ? $now : null,
                'version' => (int)$q['version'] + 1, 'updated_at' => $now,
            ], 'tenant_id = ? AND id = ? AND status = ? AND version = ?', [$tid, $q['id'], $q['status'], (int)$c->req->input('version')]);
            if ($n !== 1) {
                throw new HttpException(409, 'Das Angebot wurde zwischenzeitlich geändert. Bitte die aktuelle Version prüfen und erneut entscheiden.');
            }
            Support::history($c, ['opportunity_id' => $q['opportunity_id'], 'company_id' => $q['company_id']],
                "Angebot {$q['number']} (Version {$q['current_version']}): " . self::STATUS[$to]);
            if (!$canWin) {
                return null;
            }
            $current = $db->one('SELECT * FROM pipeline_stages WHERE tenant_id = ? AND id = ?', [$tid, $opp['stage_id']]);
            if ($current['kind'] !== 'open') {
                return $current['kind'];                      // bereits gewonnen oder verloren → unverändert lassen
            }
            $wonStage = $db->one("SELECT * FROM pipeline_stages WHERE tenant_id = ? AND pipeline_id = ? AND kind = 'won' ORDER BY position LIMIT 1", [$tid, $opp['pipeline_id']]);
            if (!$wonStage) {
                return null;
            }
            $db->run('UPDATE opportunities SET stage_id = ?, probability = ?, won_at = ?, closed_at = ?, lost_reason = NULL, version = version + 1, updated_at = ?
                      WHERE tenant_id = ? AND id = ?', [$wonStage['id'], (int)$wonStage['probability'], $now, $now, $now, $tid, $opp['id']]);
            Support::history($c, ['opportunity_id' => $opp['id'], 'company_id' => $opp['company_id']],
                'Phase: ' . $current['name'] . ' → ' . $wonStage['name'] . " (Angebot {$q['number']} angenommen)");
            Support::audit($c, 'opportunity.stage', 'opportunity', (int)$opp['id'], ['stage' => (int)$wonStage['id'], 'via' => 'quote.accepted']);
            return 'set';
        });
        Support::audit($c, 'quote.status', 'quote', (int)$q['id'], ['to' => $to]);
        if (in_array($to, ['accepted', 'rejected'], true)) {
            \App\Workflow\Events::emit($c->db(), $c->tenantId(), $c->userId(), 'quote.' . $to, 'quote', (int)$q['id']);
        }
        if ($won === 'set') {
            \App\Workflow\Events::emit($c->db(), $c->tenantId(), $c->userId(), 'opportunity.won', 'opportunity', (int)$opp['id']);
        }
        $msg = 'Status: ' . self::STATUS[$to] . '.';
        if ($to === 'accepted') {
            $msg .= match (true) {
                $won === 'set' => ' Die Verkaufschance wurde auf „Gewonnen“ gesetzt – Sie können jetzt Auftrag und Projekt anlegen.',
                $won === 'won' => ' Die Verkaufschance war bereits gewonnen.',
                $won === 'lost' => ' Hinweis: Die Verkaufschance steht auf „Verloren“ und wurde nicht geändert.',
                default => ' Die Verkaufschance konnte nicht automatisch gewonnen werden (fehlendes Recht oder keine Gewonnen-Phase).',
            };
        }
        $c->flash($won === 'lost' || ($to === 'accepted' && $won === null) ? 'info' : 'success', $msg);
        return $c->redirect($c->t('/quotes/' . $q['id']));
    }

    private function versionInput(Ctx $c): array
    {
        $amount = parse_money($c->req->input('amount'));
        if ($amount === null || $amount < 0) {
            throw new HttpException(422, 'Bitte einen gültigen Betrag angeben, z. B. 12.500,00.');
        }
        $currency = strtoupper($c->req->input('currency', 'EUR'));
        if (!preg_match('/^[A-Z]{3}$/', $currency)) {
            throw new HttpException(422, 'Ungültige Währung.');
        }
        return ['amount_cents' => $amount, 'currency' => $currency,
            'valid_until' => Support::optionalDate($c->req->input('valid_until'), 'gültig bis'),
            'scope_text' => Support::str($c, 'scope_text', 20000)];
    }
}
