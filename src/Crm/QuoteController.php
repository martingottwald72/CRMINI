<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Ctx;
use App\Core\Db;
use App\Core\HttpException;
use App\Core\Response;
use App\Sales\DocTemplates;
use App\Sales\QuoteItems;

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
        return $c->render('crm/quotes/form', ['title' => 'Angebot erstellen', 'row' => $row, 'opp' => $opp, 'error' => $error,
            'products' => $this->products($c), 'items' => $this->postedItems($c)], $error ? 422 : 200);
    }

    public function store(Ctx $c): Response
    {
        $opp = $c->authz()->find('opportunity', (int)$c->req->input('opportunity_id'));
        return Support::form($c, function () use ($c, $opp) {
            $title = $c->req->input('title');
            Support::required($title, 'Titel');
            [$v, $items] = $this->versionInput($c);
            $tid = $c->tenantId();
            $create = fn() => $c->db()->tx(function (Db $db) use ($c, $opp, $title, $v, $items, $tid): int {
                $now = utc_now();
                $qid = $db->insert('quotes', [
                    'tenant_id' => $tid, 'opportunity_id' => (int)$opp['id'], 'company_id' => $opp['company_id'],
                    'number' => Support::nextNumber($c, 'quotes', 'A'), 'title' => mb_substr($title, 0, 190),
                    'status' => 'draft', 'current_version' => 1,
                    'owner_user_id' => $opp['owner_user_id'] ?? $c->userId(), 'team_id' => $opp['team_id'],
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                $vid = $db->insert('quote_versions', $v + ['tenant_id' => $tid, 'quote_id' => $qid, 'version_no' => 1, 'created_by_user_id' => $c->userId(), 'created_at' => $now]);
                QuoteItems::save($db, $tid, $vid, $items);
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
            'items' => QuoteItems::forVersion($db, $c->tenantId(), (int)$versions[0]['id']), 'products' => $this->products($c),
            'recipient' => $this->recipient($c, $q), 'templates' => DocTemplates::options($db, $c->tenantId(), 'quote'), 'attachments' => \App\Support\Attachments::list($c, 'quote', (int)$q['id']),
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
            [$v, $items] = $this->versionInput($c);
        } catch (HttpException $e) {
            if ($e->status !== 422) {
                throw $e;
            }
            return $this->show($c, $e->getMessage());
        }
        $tid = $c->tenantId();
        try {
          $no = $c->db()->tx(function (Db $db) use ($c, $q, $v, $items, $tid): int {
            $no = (int)$db->value('SELECT MAX(version_no) FROM quote_versions WHERE tenant_id = ? AND quote_id = ?', [$tid, $q['id']]) + 1;
            $vid = $db->insert('quote_versions', $v + ['tenant_id' => $tid, 'quote_id' => (int)$q['id'], 'version_no' => $no, 'created_by_user_id' => $c->userId(), 'created_at' => utc_now()]);
            QuoteItems::save($db, $tid, $vid, $items);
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
            if ($to === 'sent') {
                self::freezeDocument($db, $tid, (int)$q['id']);
                self::forecast($c, $q);
            }
            if (!$canWin) {
                return null;
            }
            $current = $db->one('SELECT * FROM pipeline_stages WHERE tenant_id = ? AND id = ?', [$tid, $opp['stage_id']]);
            if ($current['kind'] !== 'lost') {
                self::takeOverAmount($db, $tid, $q, (int)$opp['id']);
            }
            if ($current['kind'] !== 'open') {
                return $current['kind'];                      // bereits gewonnen oder verloren → Phase unverändert lassen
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

    /** Versendetes Angebot: Netto der Version wird Wert der noch offenen Chance (Pipeline und Prognose), nur mit Änderungsrecht an der Chance. */
    private static function forecast(Ctx $c, array $q): void
    {
        $tid = $c->tenantId();
        $opp = $c->db()->one('SELECT o.*, s.kind FROM opportunities o JOIN pipeline_stages s ON s.tenant_id = o.tenant_id AND s.id = o.stage_id
                              WHERE o.tenant_id = ? AND o.id = ? AND o.deleted_at IS NULL', [$tid, $q['opportunity_id']]);
        if ($opp && $opp['kind'] === 'open' && $c->authz()->can('opportunity', 'update', $opp)) {
            self::takeOverAmount($c->db(), $tid, $q, (int)$opp['id']);
        }
    }

    /** Der Nettobetrag der angenommenen Angebotsversion wird Wert der Verkaufschance (Prognose, Gewinnumsatz, ROI, Kundenwert). */
    public static function takeOverAmount(Db $db, int $tid, array $q, int $oppId): void
    {
        $v = $db->one('SELECT amount_cents, currency FROM quote_versions WHERE tenant_id = ? AND quote_id = ? AND version_no = ?', [$tid, $q['id'], $q['current_version']]);
        if ($v) {
            $db->run('UPDATE opportunities SET amount_cents = ?, currency = ?, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ?',
                [(int)$v['amount_cents'], $v['currency'], utc_now(), $tid, $oppId]);
        }
    }

    /**
     * Online-Annahme durch den Kunden (Link aus der Versandmail): Angebot angenommen, Chance gewonnen mit Angebotswert,
     * Verantwortliche benachrichtigt. Kein Nutzerkontext – alles im Mandanten des Angebots.
     */
    public static function acceptOnline(Db $db, array $q, string $name, array $evidence = []): void
    {
        $tid = (int)$q['tenant_id'];
        $now = utc_now();
        $won = $db->tx(function (Db $db) use ($tid, $q, $name, $now, $evidence): bool {
            $n = $db->run("UPDATE quotes SET status = 'accepted', decided_at = ?, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ? AND status = 'sent' AND version = ?",
                [$now, $now, $tid, $q['id'], $q['version']])->rowCount();
            if ($n !== 1) {
                throw new HttpException(409, 'Dieses Angebot wurde bereits entschieden oder zwischenzeitlich geändert.');
            }
            $opp = $db->one('SELECT * FROM opportunities WHERE tenant_id = ? AND id = ? AND deleted_at IS NULL', [$tid, $q['opportunity_id']]);
            $db->insert('activities', ['tenant_id' => $tid, 'type' => 'system', 'subject' => mb_substr("Angebot {$q['number']} (Version {$q['current_version']}) online angenommen von $name", 0, 190),
                'body' => $evidence ? 'Nachweis: Prüfsumme ' . ($evidence['doc_sha256'] ?? '') . ' · IP ' . ($evidence['ip'] ?? '') . ' · ' . ($evidence['user_agent'] ?? '') : null,
                'done_at' => $now, 'opportunity_id' => $q['opportunity_id'], 'company_id' => $q['company_id'], 'owner_user_id' => $opp['owner_user_id'] ?? null,
                'team_id' => $opp['team_id'] ?? null, 'created_at' => $now, 'updated_at' => $now]);
            if (!$opp) {
                return false;
            }
            $current = $db->one('SELECT * FROM pipeline_stages WHERE tenant_id = ? AND id = ?', [$tid, $opp['stage_id']]);
            if ($current['kind'] === 'lost') {
                return false;
            }
            self::takeOverAmount($db, $tid, $q, (int)$opp['id']);
            if ($current['kind'] !== 'open') {
                return false;
            }
            $wonStage = $db->one("SELECT * FROM pipeline_stages WHERE tenant_id = ? AND pipeline_id = ? AND kind = 'won' ORDER BY position LIMIT 1", [$tid, $opp['pipeline_id']]);
            if (!$wonStage) {
                return false;
            }
            $db->run('UPDATE opportunities SET stage_id = ?, probability = ?, won_at = ?, closed_at = ?, lost_reason = NULL, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ?',
                [$wonStage['id'], (int)$wonStage['probability'], $now, $now, $now, $tid, $opp['id']]);
            return true;
        });
        $owner = $db->value('SELECT owner_user_id FROM quotes WHERE tenant_id = ? AND id = ?', [$tid, $q['id']]);
        if ($owner) {
            \App\Support\Notifications::add($db, $tid, (int)$owner, "Angebot {$q['number']} wurde online angenommen ($name)", '/quotes/' . $q['id']);
        }
        $db->insert('audit_log', ['tenant_id' => $tid, 'actor_user_id' => null, 'action' => 'quote.accepted_online', 'resource' => 'quote', 'record_id' => (int)$q['id'],
            'meta' => json_encode(['name' => $name] + $evidence, JSON_UNESCAPED_UNICODE), 'created_at' => $now]);
        \App\Workflow\Events::emit($db, $tid, null, 'quote.accepted', 'quote', (int)$q['id']);
        if ($won) {
            \App\Workflow\Events::emit($db, $tid, null, 'opportunity.won', 'opportunity', (int)$q['opportunity_id']);
        }
    }

    /** @return array{0: array, 1: list<array>} Versionsdaten und Positionen */
    private function versionInput(Ctx $c): array
    {
        $items = QuoteItems::parse($c->req->post, $this->products($c));
        // Mit Positionen ergibt sich der Nettobetrag aus der Summe; ohne Positionen gilt der Pauschalbetrag
        $amount = $items ? QuoteItems::totals($items)['net'] : parse_money($c->req->input('amount'));
        if ($amount === null || $amount < 0) {
            throw new HttpException(422, 'Bitte einen gültigen Betrag angeben, z. B. 12.500,00.');
        }
        $currency = strtoupper($c->req->input('currency', 'EUR'));
        if (!preg_match('/^[A-Z]{3}$/', $currency)) {
            throw new HttpException(422, 'Ungültige Währung.');
        }
        return [['amount_cents' => $amount, 'currency' => $currency,
            'valid_until' => Support::optionalDate($c->req->input('valid_until'), 'gültig bis'),
            'scope_text' => Support::str($c, 'scope_text', 20000)], $items];
    }

    /** Aktive Produkte (für Positionen); Produkte sind mandantenweit, Lesen über product.read. */
    private function products(Ctx $c): array
    {
        if (!$c->authz()->scope('product', 'read')) {
            return [];
        }
        [$w, $p] = $c->authz()->scopeSql('product', 'read', 'x');
        $out = [];
        foreach ($c->db()->all("SELECT x.id, x.name, x.unit, x.price_cents, x.tax_rate FROM products x WHERE $w AND x.is_active = 1 ORDER BY x.name", $p) as $r) {
            $out[(int)$r['id']] = $r;
        }
        return $out;
    }

    /** Eingaben nach Fehler erneut anzeigen. */
    private function postedItems(Ctx $c): array
    {
        $out = [];
        foreach ((array)($c->req->post['item_desc'] ?? []) as $i => $d) {
            $out[] = ['description' => (string)$d, 'product_id' => (int)($c->req->post['item_product'][$i] ?? 0) ?: null,
                'qty' => (string)($c->req->post['item_qty'][$i] ?? ''), 'price' => (string)($c->req->post['item_price'][$i] ?? ''),
                'discount_pct' => (int)($c->req->post['item_discount'][$i] ?? 0), 'tax_rate' => (string)($c->req->post['item_tax'][$i] ?? '')];
        }
        return $out;
    }

    /** Empfänger für den Versand: Ansprechpartner der Chance, falls sichtbar. */
    private function recipient(Ctx $c, array $q): ?string
    {
        $contactId = $c->db()->value('SELECT contact_id FROM opportunities WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $q['opportunity_id']]);
        if (!$contactId) {
            return null;
        }
        $k = Support::visible($c, 'contact', $contactId, 'x.email');
        return $k['email'] ?? null;
    }

    /** Druckfähiges Angebotsdokument (Browser: Drucken → PDF). */
    public function document(Ctx $c): Response
    {
        $q = $c->authz()->find('quote', $c->id());
        return self::renderDocument($c, self::documentData($c->db(), $c->tenantId(), $q, (int)$c->req->q('v', '0')) + ['public' => false]);
    }

    /** Dokument mit Vorlagen-Stil ausgeben (Style-Block nur mit CSP-Nonce, E-040). */
    public static function renderDocument(Ctx $c, array $data, bool $preview = false): Response
    {
        $nonce = DocTemplates::nonce();
        $r = $c->render('crm/quotes/document', $data + ['styleNonce' => $nonce, 'preview' => $preview], 200, 'layout-document');
        return DocTemplates::secure($r, $nonce, $preview);
    }

    /** Daten für Dokument (intern und öffentlich): nur Angebotsinhalt, Empfänger, Absender – keine internen Notizen. */
    public static function documentData(Db $db, int $tid, array $q, int $versionNo = 0, ?int $templateId = null): array
    {
        $versionNo = $versionNo ?: (int)$q['current_version'];
        $v = $db->one('SELECT * FROM quote_versions WHERE tenant_id = ? AND quote_id = ? AND version_no = ?', [$tid, $q['id'], $versionNo])
            ?? throw new HttpException(404, 'Version nicht gefunden.');
        $items = QuoteItems::forVersion($db, $tid, (int)$v['id']);
        $opp = $db->one('SELECT contact_id FROM opportunities WHERE tenant_id = ? AND id = ?', [$tid, $q['opportunity_id']]);
        $company = $q['company_id'] ? $db->one('SELECT name, city FROM companies WHERE tenant_id = ? AND id = ?', [$tid, $q['company_id']]) : null;
        $contact = !empty($opp['contact_id']) ? $db->one('SELECT first_name, last_name FROM contacts WHERE tenant_id = ? AND id = ? AND deleted_at IS NULL', [$tid, $opp['contact_id']]) : null;
        $tenant = $db->one('SELECT name FROM tenants WHERE id = ?', [$tid]);
        $tpl = $templateId !== null ? DocTemplates::resolve($db, $tid, 'quote', $templateId) : DocTemplates::forQuote($db, $tid, $q);
        $term = \App\Sales\PaymentTerms::forCompany($db, $tid, $q['company_id'] ? (int)$q['company_id'] : null);
        return self::documentVars(['q' => $q, 'v' => $v, 'items' => $items, 'company' => $company, 'contact' => $contact, 'tenant' => $tenant, 'tenantId' => $tid, 'tpl' => $tpl, 'term' => $term]);
    }

    /** Ergänzt Summen und Platzhalterwerte (auch für die Vorschau im Vorlagen-Editor mit Beispieldaten). */
    public static function documentVars(array $d): array
    {
        $totals = $d['items'] ? QuoteItems::totals($d['items']) : null;
        $cur = (string)$d['v']['currency'];
        $d['ph'] = [
            'firma' => (string)($d['company']['name'] ?? ''),
            'ansprechpartner' => $d['contact'] ? trim($d['contact']['first_name'] . ' ' . $d['contact']['last_name']) : '',
            'nummer' => (string)$d['q']['number'], 'titel' => (string)$d['q']['title'], 'version' => (string)$d['v']['version_no'],
            'datum' => fmt_date(substr((string)$d['v']['created_at'], 0, 10)), 'gueltig_bis' => $d['v']['valid_until'] ? fmt_date($d['v']['valid_until']) : '',
            'summe_netto' => fmt_money($totals['net'] ?? (int)$d['v']['amount_cents'], $cur), 'summe_brutto' => $totals ? fmt_money($totals['gross'], $cur) : '',
            'mandant' => (string)($d['tenant']['name'] ?? ''),
            'zahlungsbedingung' => !empty($d['term']) ? \App\Sales\PaymentTerms::text($d['term']) : '',
            'zahlungsziel' => !empty($d['term']) ? (string)(int)$d['term']['due_days'] : '',
        ];
        return $d + ['title' => $d['tpl']['config']['heading'] . ' ' . $d['q']['number'], 'totals' => $totals];
    }

    /** Dokument eines Angebots bearbeiten (E-041): eigene Fassung von Texten, Farben und Größen – nur offene Angebote. */
    public function documentEdit(Ctx $c, ?array $cfg = null, ?string $error = null): Response
    {
        $q = $this->editableDoc($c);
        $tpl = DocTemplates::forQuote($c->db(), $c->tenantId(), $q);
        return $c->render('crm/quotes/document-edit', ['title' => 'Dokument bearbeiten · ' . $q['number'], 'q' => $q, 'tpl' => $tpl, 'cfg' => $cfg ?? $tpl['config'],
            'error' => $error, 'ownLogo' => \App\Web\DocTemplateController::ownLogo($c, ['logo_key' => $tpl['logo_key'],
                'logo_name' => $tpl['id'] ? $c->db()->value('SELECT logo_name FROM document_templates WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $tpl['id']]) : '']),
            'tenantLogo' => \App\Web\DocTemplateController::tenantLogo($c)], $error ? 422 : 200);
    }

    public function documentSave(Ctx $c): Response
    {
        $q = $this->editableDoc($c);
        try {
            $cfg = DocTemplates::parse($c->req->post);
        } catch (HttpException $e) {
            if ($e->status !== 422) {
                throw $e;
            }
            $base = DocTemplates::forQuote($c->db(), $c->tenantId(), $q)['config'];
            return $this->documentEdit($c, DocTemplates::redisplay($base, $c->req->post), $e->getMessage());
        }
        $n = $c->db()->run("UPDATE quotes SET doc_config = ?, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ? AND version = ? AND status IN ('draft','sent')",
            [json_encode($cfg, JSON_UNESCAPED_UNICODE), utc_now(), $c->tenantId(), $q['id'], (int)$c->req->input('version')])->rowCount();
        if ($n !== 1) {
            throw new HttpException(409, 'Das Angebot wurde zwischenzeitlich geändert. Bitte neu laden.');
        }
        Support::audit($c, 'quote.document', 'quote', (int)$q['id']);
        $c->flash('success', 'Dokument gespeichert. Diese Fassung gilt nur für dieses Angebot.');
        return $c->redirect($c->t('/quotes/' . $q['id']));
    }

    /** Vorschau des echten Angebots mit ungespeicherten Eingaben; ändert nichts. */
    public function documentPreview(Ctx $c): Response
    {
        $q = $this->editableDoc($c);
        try {
            $cfg = DocTemplates::parse($c->req->post);
        } catch (HttpException $e) {
            if ($e->status !== 422) {
                throw $e;
            }
            $r = new Response('<!doctype html><html lang="de"><meta charset="utf-8"><title>Vorschau</title><p>' . e($e->getMessage()) . '</p></html>', 422, ['Content-Type' => 'text/html; charset=utf-8']);
            $r->headers['Content-Security-Policy'] = "default-src 'none'; frame-ancestors 'self'; base-uri 'none'";
            return $r;
        }
        $data = self::documentData($c->db(), $c->tenantId(), $q);
        $data['tpl']['config'] = $cfg;
        $data['tpl']['custom'] = true;
        return self::renderDocument($c, self::documentVars(array_diff_key($data, ['ph' => 1, 'title' => 1, 'totals' => 1])) + ['public' => false], true);
    }

    /** Eigene Fassung verwerfen: wieder die gewählte bzw. Standardvorlage. */
    public function documentReset(Ctx $c): Response
    {
        $q = $this->editableDoc($c);
        $n = $c->db()->run('UPDATE quotes SET doc_config = NULL, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ? AND version = ?',
            [utc_now(), $c->tenantId(), $q['id'], (int)$c->req->input('version')])->rowCount();
        if ($n !== 1) {
            throw new HttpException(409, 'Das Angebot wurde zwischenzeitlich geändert. Bitte neu laden.');
        }
        Support::audit($c, 'quote.document_reset', 'quote', (int)$q['id']);
        $c->flash('success', 'Das Dokument folgt wieder der Vorlage.');
        return $c->redirect($c->t('/quotes/' . $q['id']));
    }

    private function editableDoc(Ctx $c): array
    {
        $q = $c->authz()->find('quote', $c->id(), 'update');
        if (!in_array($q['status'], ['draft', 'sent'], true)) {
            throw new HttpException(422, 'Ein angenommenes oder abgelehntes Angebot lässt sich nicht mehr bearbeiten.');
        }
        return $q;
    }

    /** Beim Versand wird die Gestaltung am Angebot festgehalten, damit spätere Vorlagenänderungen es nicht verändern (E-041). */
    private static function freezeDocument(Db $db, int $tid, int $quoteId): void
    {
        $q = $db->one('SELECT * FROM quotes WHERE tenant_id = ? AND id = ?', [$tid, $quoteId]);
        if ($q && empty($q['doc_config'])) {
            $db->run('UPDATE quotes SET doc_config = ? WHERE tenant_id = ? AND id = ? AND doc_config IS NULL',
                [json_encode(DocTemplates::forQuote($db, $tid, $q)['config'], JSON_UNESCAPED_UNICODE), $tid, $quoteId]);
        }
    }

    /** Dokumentvorlage eines Angebots wählen (leer = Standardvorlage). */
    public function template(Ctx $c): Response
    {
        $q = $c->authz()->find('quote', $c->id(), 'update');
        $raw = $c->req->input('template_id');
        $tid = $c->tenantId();
        $id = $raw === '' ? null : (int)$raw;
        if ($id !== null && !$c->db()->value("SELECT 1 FROM document_templates WHERE tenant_id = ? AND kind = 'quote' AND id = ?", [$tid, $id])) {
            throw new HttpException(422, 'Vorlage nicht gefunden.');
        }
        // Eine andere Vorlage ersetzt eine eigene Fassung des Dokuments (E-041)
        $n = $c->db()->run('UPDATE quotes SET template_id = ?, doc_config = NULL, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ? AND version = ?',
            [$id, utc_now(), $tid, $q['id'], (int)$c->req->input('version')])->rowCount();
        if ($n !== 1) {
            throw new HttpException(409, 'Das Angebot wurde zwischenzeitlich geändert. Bitte neu laden.');
        }
        Support::audit($c, 'quote.template', 'quote', (int)$q['id'], ['template' => $id]);
        $c->flash('success', 'Dokumentvorlage gespeichert.');
        return $c->redirect($c->t('/quotes/' . $q['id']));
    }

    /** Angebot per E-Mail mit Link zur Online-Ansicht senden (Transaktionsmail, keine Werbung). */
    public function send(Ctx $c): Response
    {
        $q = $c->authz()->find('quote', $c->id(), 'update');
        if (!in_array($q['status'], ['draft', 'sent'], true)) {
            throw new HttpException(422, 'Nur offene Angebote können versendet werden.');
        }
        $to = Support::optionalEmail($c->req->input('to_email')) ?? throw new HttpException(422, 'Bitte eine Empfängeradresse angeben.');
        $tid = $c->tenantId();
        $note = trim($c->req->input('message'));
        if ($sid = (int)$c->req->input('snippet_id')) {
            // Ohne JavaScript: gewählten Textbaustein anhängen (nur heute gültige Vertriebsbausteine, E-036)
            $usable = array_column(\App\Support\Snippets::forUse($c->db(), $tid, 'insert', 'sales', null), 'body', 'id');
            $sn = \App\Support\Snippets::render((string)($usable[$sid] ?? throw new HttpException(422, 'Dieser Textbaustein ist nicht (mehr) gültig.')),
                ['agent' => (string)($c->user['name'] ?? '')] + \App\Support\Snippets::vars($c->db(), $tid, []));
            if (!str_contains($note, trim($sn))) {
                $note = trim($note . "\n\n" . $sn);
            }
        }
        $token = random_token();
        $v = $c->db()->one('SELECT valid_until FROM quote_versions WHERE tenant_id = ? AND quote_id = ? AND version_no = ?', [$tid, $q['id'], $q['current_version']]);
        $until = $v['valid_until'] ? $v['valid_until'] . ' 23:59:59' : gmdate('Y-m-d H:i:s', time() + 60 * 86400);
        if ($until < utc_now()) {
            $until = gmdate('Y-m-d H:i:s', time() + 14 * 86400);
        }
        // Persönliche Nachricht aus dem Editor (E-038), dazu Dateien am Angebot als Anhang
        ['html' => $noteHtml, 'text' => $note] = \App\Support\RichText::fromInput($note);   // inkl. ohne JavaScript angehängtem Textbaustein
        if (mb_strlen($note) > 20000 || strlen($noteHtml) > 200000) {
            throw new HttpException(422, 'Die Nachricht ist zu lang.');
        }
        $files = \App\Support\MailAttachments::collect($c, 'quote', (int)$q['id']);
        $now = utc_now();
        $n = $c->db()->run("UPDATE quotes SET public_token_hash = ?, public_until = ?, status = 'sent', sent_at = ?, version = version + 1, updated_at = ?
                            WHERE tenant_id = ? AND id = ? AND version = ? AND status IN ('draft','sent')",
            [hash('sha256', $token), $until, $now, $now, $tid, $q['id'], (int)$c->req->input('version')])->rowCount();
        if ($n !== 1) {
            throw new HttpException(409, 'Das Angebot wurde zwischenzeitlich geändert. Bitte neu laden.');
        }
        $sender = \App\Support\Settings::get($c->db(), $tid, 'sender_name') ?: (string)$c->tenant['name'];
        $intro = "Ihr Angebot {$q['number']} (Version {$q['current_version']}) können Sie hier ansehen und ausdrucken:";
        $valid = 'Der Link ist gültig bis ' . fmt_date(substr($until, 0, 10)) . '.';
        \App\Marketing\Messages::queue($c->db(), $tid, ['to_email' => $to, 'subject' => "Ihr Angebot {$q['number']}: {$q['title']}",
            'body' => "Guten Tag,\n\n" . ($note !== '' ? $note . "\n\n" : '') . "$intro\n{{base}}/q/$token\n\n$valid\n\nMit freundlichen Grüßen\n$sender",
            'body_html' => '<p>Guten Tag,</p>' . $noteHtml . '<p>' . e($intro) . '<br><a href="{{base}}/q/' . $token . '">{{base}}/q/' . $token . '</a></p><p>' . e($valid) . '</p>'
                . '<p>Mit freundlichen Grüßen<br>' . e($sender) . '</p>',
            'attachment_ids' => $files, 'is_human' => true], false);
        Support::history($c, ['opportunity_id' => $q['opportunity_id'], 'company_id' => $q['company_id']], "Angebot {$q['number']} (Version {$q['current_version']}) an $to versendet");
        self::freezeDocument($c->db(), $tid, (int)$q['id']);
        self::forecast($c, $q);
        Support::audit($c, 'quote.sent', 'quote', (int)$q['id'], ['to' => $to] + ($files ? ['attachments' => count($files)] : []));
        $c->flash('success', "Angebot an $to versendet. Der Kunde erhält einen Link zur Online-Ansicht.");
        return $c->redirect($c->t('/quotes/' . $q['id']));
    }
}
