<?php
declare(strict_types=1);

use App\Seed\StartTenants;

/** Etappe 4.1 – Abnahmekriterien aus docs/anforderungen/angebote-auftraege-projekte.md */

/** Statuswechsel mit aktueller Version (wie das Formular). */
function qop_status(Env $env, Browser $br, int $qid, string $to): App\Core\Response
{
    return $br->post("/t/alpha/quotes/$qid/status", ['status' => $to, 'version' => (string)$env->db->value('SELECT version FROM quotes WHERE id = ?', [$qid])]);
}

function qop_setup(): array
{
    $env = new Env();
    $t = $env->tenant('Alpha', 'alpha');
    $b = $env->tenant('Beta', 'beta');
    $admin = $env->user('chef@alpha.de');
    $cons = $env->user('berater@alpha.de');
    $reader = $env->user('leser@alpha.de');
    $beta = $env->user('chef@beta.de');
    $env->member($t, $admin, 'admin');
    $env->member($t, $cons, 'consultant', 'Vertrieb');
    $env->member($t, $reader, 'reader', null);
    $env->member($b, $beta, 'admin');
    $stage = fn(int $tid, string $name) => (int)$env->db->value('SELECT id FROM pipeline_stages WHERE tenant_id = ? AND name = ?', [$tid, $name]);
    $co = $env->company($t, 'Kunde Alpha GmbH', $cons, $env->teamId($t, 'Vertrieb'));
    $now = utc_now();
    $mkOpp = fn(int $tid, string $title, string $stageName, ?int $company, ?int $owner, ?int $team) => $env->db->insert('opportunities', [
        'tenant_id' => $tid, 'title' => $title, 'company_id' => $company, 'pipeline_id' => (int)$env->db->value('SELECT pipeline_id FROM pipeline_stages WHERE id = ?', [$stage($tid, $stageName)]),
        'stage_id' => $stage($tid, $stageName), 'amount_cents' => 500000, 'currency' => 'EUR', 'probability' => 50,
        'owner_user_id' => $owner, 'team_id' => $team, 'created_at' => $now, 'updated_at' => $now]);
    $open = $mkOpp($t, 'Offene Chance', 'Angebot', $co, $cons, $env->teamId($t, 'Vertrieb'));
    $won = $mkOpp($t, 'Gewonnene Chance', 'Gewonnen', $co, $cons, $env->teamId($t, 'Vertrieb'));
    $betaWon = $mkOpp($b, 'Beta gewonnen', 'Gewonnen', null, $beta, null);
    return compact('env', 't', 'b', 'admin', 'cons', 'reader', 'beta', 'co', 'open', 'won', 'betaWon', 'stage');
}

return [
    'Angebot: anlegen, neue Version lässt Version 1 unverändert, Status zurück auf Entwurf' => function () {
        extract(qop_setup());
        $br = $env->browser();
        $br->login('berater@alpha.de');
        T::eq(200, $br->get("/t/alpha/quotes/new?opportunity_id=$open")->status, 'Formular');
        $r = $br->post('/t/alpha/quotes', ['opportunity_id' => (string)$open, 'title' => 'Angebot Beratung', 'amount' => '4.000,00', 'currency' => 'EUR', 'valid_until' => '2027-01-31', 'scope_text' => 'Leistung V1']);
        T::eq(303, $r->status, 'angelegt');
        $q = $env->db->one('SELECT * FROM quotes WHERE tenant_id = ?', [$t]);
        T::eq('A-' . gmdate('Y') . '-001', $q['number'], 'Nummer je Mandant');
        T::eq((int)$co, (int)$q['company_id'], 'Unternehmen von Chance übernommen');
        qop_status($env, $br, (int)$q['id'], 'sent');
        $v = (int)$env->db->value('SELECT version FROM quotes WHERE id = ?', [$q['id']]);
        T::eq(303, $br->post("/t/alpha/quotes/{$q['id']}/versions", ['version' => (string)$v, 'amount' => '4.500,00', 'currency' => 'EUR', 'scope_text' => 'Leistung V2'])->status, 'Version 2');
        $q2 = $env->db->one('SELECT * FROM quotes WHERE id = ?', [$q['id']]);
        T::eq(2, (int)$q2['current_version'], 'aktuelle Version 2');
        T::eq('draft', $q2['status'], 'Status Entwurf nach Überarbeitung');
        T::eq(400000, (int)$env->db->value('SELECT amount_cents FROM quote_versions WHERE quote_id = ? AND version_no = 1', [$q['id']]), 'Version 1 unverändert');
        T::eq('Leistung V1', $env->db->value('SELECT scope_text FROM quote_versions WHERE quote_id = ? AND version_no = 1', [$q['id']]), 'Leistung V1 unverändert');
        T::eq(409, $br->post("/t/alpha/quotes/{$q['id']}/versions", ['version' => (string)$v, 'amount' => '1,00'])->status, 'veraltete Version → Konflikt');
        $page = $br->get("/t/alpha/quotes/{$q['id']}")->body;
        T::contains('4.500,00', $page, 'aktueller Betrag');
        T::contains('4.000,00', $page, 'alte Version sichtbar');
    },
    'Angebot: angenommen ist endgültig, keine neue Version, ungültige Übergänge abgelehnt' => function () {
        extract(qop_setup());
        $br = $env->browser();
        $br->login('chef@alpha.de');
        $br->post('/t/alpha/quotes', ['opportunity_id' => (string)$open, 'title' => 'A', 'amount' => '1.000', 'currency' => 'EUR']);
        $qid = (int)$env->db->value('SELECT id FROM quotes');
        T::eq(422, qop_status($env, $br, $qid, 'accepted')->status, 'Entwurf kann nicht direkt angenommen werden');
        qop_status($env, $br, $qid, 'sent');
        // veraltete Seite: jemand legt inzwischen eine neue Version an → Annahme mit alter Version greift nicht
        $stale = (string)$env->db->value('SELECT version FROM quotes WHERE id = ?', [$qid]);
        $br->post("/t/alpha/quotes/$qid/versions", ['version' => $stale, 'amount' => '1.100', 'currency' => 'EUR']);
        qop_status($env, $br, $qid, 'sent');
        $br->post("/t/alpha/quotes/$qid/status", ['status' => 'accepted', 'version' => $stale]);
        T::eq('sent', $env->db->value('SELECT status FROM quotes WHERE id = ?', [$qid]), 'Annahme einer veralteten Fassung wird abgelehnt');
        T::eq(0, (int)$env->db->value("SELECT COUNT(*) FROM audit_log WHERE action = 'quote.status' AND meta LIKE '%accepted%'"), 'kein falscher Audit-Eintrag');
        T::eq(303, qop_status($env, $br, $qid, 'accepted')->status, 'angenommen');
        T::eq(422, $br->post("/t/alpha/quotes/$qid/versions", ['version' => '3', 'amount' => '2.000'])->status, 'keine Version nach Annahme');
        T::eq(422, qop_status($env, $br, $qid, 'draft')->status, 'kein Zurück nach Annahme');
        T::eq(422, $br->post('/t/alpha/quotes', ['opportunity_id' => (string)$open, 'title' => 'B', 'amount' => 'viel'])->status, 'ungültiger Betrag');
    },
    'Auftrag: nur aus gewonnener Chance, idempotent, Projekt + Übergabeaufgaben, Werte aus angenommenem Angebot' => function () {
        extract(qop_setup());
        $br = $env->browser();
        $br->login('chef@alpha.de');
        T::eq(422, $br->post("/t/alpha/opportunities/$open/order")->status, 'offene Chance → abgelehnt');
        T::eq(0, (int)$env->db->value('SELECT COUNT(*) FROM orders'), 'kein Auftrag');
        // angenommenes Angebot an der gewonnenen Chance
        $br->post('/t/alpha/quotes', ['opportunity_id' => (string)$won, 'title' => 'Final', 'amount' => '7.250,00', 'currency' => 'EUR', 'scope_text' => 'Workshop + Umsetzung']);
        $qid = (int)$env->db->value('SELECT id FROM quotes WHERE opportunity_id = ?', [$won]);
        qop_status($env, $br, $qid, 'sent');
        qop_status($env, $br, $qid, 'accepted');
        $r1 = $br->post("/t/alpha/opportunities/$won/order");
        $r2 = $br->post("/t/alpha/opportunities/$won/order");
        T::eq(303, $r1->status, 'Auftrag angelegt');
        T::eq($r1->headers['Location'], $r2->headers['Location'], 'zweiter Aufruf → derselbe Auftrag');
        T::eq(1, (int)$env->db->value('SELECT COUNT(*) FROM orders'), 'genau ein Auftrag');
        T::eq(1, (int)$env->db->value('SELECT COUNT(*) FROM projects'), 'genau ein Projekt');
        $o = $env->db->one('SELECT * FROM orders');
        T::eq(725000, (int)$o['amount_cents'], 'Betrag aus angenommenem Angebot');
        T::eq('Workshop + Umsetzung', $env->db->value('SELECT scope_text FROM projects'), 'Leistungsumfang übernommen');
        T::eq(2, (int)$env->db->value("SELECT COUNT(*) FROM activities WHERE type = 'task' AND project_id IS NOT NULL"), 'zwei Übergabeaufgaben');
        T::eq($cons, (int)$env->db->value("SELECT assignee_user_id FROM activities WHERE type = 'task' AND project_id IS NOT NULL LIMIT 1"), 'Übergabe an Verantwortliche der Chance');
        $threw = false;
        try {
            $env->db->insert('orders', ['tenant_id' => $t, 'opportunity_id' => $won, 'number' => 'X', 'title' => 'dup', 'ordered_at' => utc_now(), 'created_at' => utc_now(), 'updated_at' => utc_now()]);
        } catch (PDOException) {
            $threw = true;
        }
        T::ok($threw, 'DB verhindert zweiten Auftrag je Chance');
        $page = $br->get("/t/alpha/opportunities/$won")->body;
        T::contains('Beratungsprojekt öffnen', $page, 'Chance verlinkt Projekt');
    },
    'Projekt: Meilensteine, Zeitraum, Abschluss, Feedback, Folgechance' => function () {
        extract(qop_setup());
        $br = $env->browser();
        $br->login('chef@alpha.de');
        $br->post("/t/alpha/opportunities/$won/order");
        $pid = (int)$env->db->value('SELECT id FROM projects');
        T::eq(303, $br->post("/t/alpha/projects/$pid/milestones", ['title' => 'Workshop', 'due_date' => '2027-01-15'])->status, 'Meilenstein');
        $mid = (int)$env->db->value('SELECT id FROM milestones');
        T::eq(303, $br->post("/t/alpha/projects/$pid/milestones/$mid/done")->status, 'erreicht');
        T::ok($env->db->value('SELECT done_at FROM milestones WHERE id = ?', [$mid]) !== null, 'done_at gesetzt');
        $v = (int)$env->db->value('SELECT version FROM projects WHERE id = ?', [$pid]);
        T::eq(422, $br->post("/t/alpha/projects/$pid", ['version' => (string)$v, 'title' => 'P', 'status' => 'active', 'start_date' => '2027-02-01', 'end_date' => '2027-01-01'])->status, 'Ende vor Start abgelehnt');
        T::eq(303, $br->post("/t/alpha/projects/$pid", ['version' => (string)$v, 'title' => 'P', 'status' => 'completed', 'start_date' => '2027-01-01', 'end_date' => '2027-02-01'])->status, 'abgeschlossen');
        T::ok($env->db->value('SELECT completed_at FROM projects WHERE id = ?', [$pid]) !== null, 'completed_at gesetzt');
        T::eq(422, $br->post("/t/alpha/projects/$pid/feedback", ['feedback_score' => '7'])->status, 'Bewertung 1–5');
        T::eq(303, $br->post("/t/alpha/projects/$pid/feedback", ['feedback_score' => '5', 'feedback_text' => 'Sehr gut'])->status, 'Feedback');
        T::eq(303, $br->post('/t/alpha/activities', ['type' => 'task', 'subject' => 'Wiedervorlage', 'due_at' => '2027-05-01T09:00', 'project_id' => (string)$pid])->status, 'Wiedervorlage am Projekt');
        $r = $br->post("/t/alpha/projects/$pid/followup", ['title' => 'Verlängerung 2027']);
        T::eq(303, $r->status, 'Folgechance');
        $f = $env->db->one("SELECT * FROM opportunities WHERE title = 'Verlängerung 2027'");
        T::eq($pid, (int)$f['source_project_id'], 'Herkunftsprojekt gesetzt');
        T::eq((int)$co, (int)$f['company_id'], 'Unternehmen übernommen');
        $page = $br->get("/t/alpha/projects/$pid")->body;
        T::contains('Verlängerung 2027', $page, 'Folgechance am Projekt');
        T::contains('Wiedervorlage', $page, 'Wiedervorlage im Verlauf');
        T::contains('5 von 5', $page, 'Feedback angezeigt');
    },
    'Isolation: Angebote, Aufträge, Projekte, Meilensteine anderer Mandanten unerreichbar' => function () {
        extract(qop_setup());
        $bb = $env->browser();
        $bb->login('chef@beta.de');
        $bb->post("/t/beta/opportunities/$betaWon/order");
        $bOrder = (int)$env->db->value('SELECT id FROM orders WHERE tenant_id = ?', [$b]);
        $bProject = (int)$env->db->value('SELECT id FROM projects WHERE tenant_id = ?', [$b]);
        T::ok($bOrder > 0 && $bProject > 0, 'Beta hat Auftrag und Projekt');
        $bb->post("/t/beta/projects/$bProject/milestones", ['title' => 'Beta-Meilenstein']);
        $bMs = (int)$env->db->value('SELECT id FROM milestones WHERE tenant_id = ?', [$b]);
        $a = $env->browser();
        $a->login('chef@alpha.de');
        T::eq(404, $a->get("/t/alpha/orders/$bOrder")->status, 'fremder Auftrag');
        T::eq(404, $a->get("/t/alpha/projects/$bProject")->status, 'fremdes Projekt');
        T::eq(404, $a->post("/t/alpha/projects/$bProject/milestones", ['title' => 'x'])->status, 'kein Meilenstein in fremdem Projekt');
        T::eq(404, $a->post("/t/alpha/projects/$bProject/milestones/$bMs/done")->status, 'fremder Meilenstein');
        T::eq(404, $a->post("/t/alpha/opportunities/$betaWon/order")->status, 'kein Auftrag aus fremder Chance');
        T::eq(404, $a->get("/t/alpha/quotes/new?opportunity_id=$betaWon")->status, 'kein Angebot zu fremder Chance');
        T::eq(404, $a->post('/t/alpha/quotes', ['opportunity_id' => (string)$betaWon, 'title' => 'x', 'amount' => '1'])->status, 'kein Angebot zu fremder Chance (POST)');
        T::eq(422, $a->post('/t/alpha/activities', ['type' => 'note', 'subject' => 'x', 'project_id' => (string)$bProject])->status, 'keine Aktivität an fremdem Projekt');
        // eigenes Projekt, fremder Meilenstein-ID
        $a->post("/t/alpha/opportunities/$won/order");
        $aProject = (int)$env->db->value('SELECT id FROM projects WHERE tenant_id = ?', [$t]);
        T::eq(404, $a->post("/t/alpha/projects/$aProject/milestones/$bMs/done")->status, 'fremde Meilenstein-ID unter eigenem Projekt');
        T::eq(null, $env->db->value('SELECT done_at FROM milestones WHERE id = ?', [$bMs]), 'Beta-Meilenstein unverändert');
        foreach (['/t/alpha/quotes?status=all', '/t/alpha/orders', '/t/alpha/projects?view=open', '/t/alpha'] as $p) {
            T::notContains('Beta gewonnen', $a->get($p)->body, "keine Beta-Daten auf $p");
        }
        T::eq('AU-' . gmdate('Y') . '-001', $env->db->value('SELECT number FROM orders WHERE tenant_id = ?', [$t]), 'Nummernkreis je Mandant unabhängig');
    },
    'Rechte: Leserolle sieht, ändert nicht; Beratung ändert nur eigene' => function () {
        extract(qop_setup());
        $admin_ = $env->browser();
        $admin_->login('chef@alpha.de');
        $admin_->post("/t/alpha/opportunities/$won/order");
        $pid = (int)$env->db->value('SELECT id FROM projects');
        $r = $env->browser();
        $r->login('leser@alpha.de');
        T::eq(200, $r->get("/t/alpha/projects/$pid")->status, 'Leser sieht Projekt');
        T::eq(403, $r->post("/t/alpha/projects/$pid/milestones", ['title' => 'x'])->status, 'Leser ändert nicht');
        T::eq(403, $r->post("/t/alpha/opportunities/$won/order")->status, 'Leser legt keinen Auftrag an');
        T::eq(403, $r->get("/t/alpha/quotes/new?opportunity_id=$open")->status, 'Leser erstellt kein Angebot');
        $c2 = $env->browser();
        $c2->login('berater@alpha.de');
        T::eq(200, $c2->get("/t/alpha/projects/$pid/edit")->status, 'Berater bearbeitet Projekt seiner Chance (Eigentümer)');
        $env->db->run('UPDATE projects SET owner_user_id = ? WHERE id = ?', [$admin, $pid]);
        T::eq(403, $c2->get("/t/alpha/projects/$pid/edit")->status, 'nach Eigentümerwechsel nur noch lesen');
    },
    'Seed: Demo-Angebote/Auftrag/Projekt nur im Testmandanten, idempotent' => function () {
        $env = new Env();
        $seed = new StartTenants($env->db, $env->cfg, $env->app->mailer);
        $seed->run();
        $demo = (int)$env->db->value("SELECT id FROM tenants WHERE slug = 'tom-kyle-demo'");
        $cons = (int)$env->db->value("SELECT id FROM tenants WHERE slug = 'beratung'");
        T::eq(2, (int)$env->db->value('SELECT COUNT(*) FROM quotes WHERE tenant_id = ?', [$demo]), 'zwei Demo-Angebote');
        T::eq(1, (int)$env->db->value('SELECT COUNT(*) FROM quotes WHERE tenant_id = ? AND current_version = 2', [$demo]), 'ein versioniertes Angebot');
        T::eq(1, (int)$env->db->value('SELECT COUNT(*) FROM orders WHERE tenant_id = ?', [$demo]), 'ein Auftrag');
        T::eq(3, (int)$env->db->value('SELECT COUNT(*) FROM milestones WHERE tenant_id = ?', [$demo]), 'Meilensteine');
        T::ok((int)$env->db->value("SELECT COUNT(*) FROM activities WHERE tenant_id = ? AND subject LIKE 'Wiedervorlage vor Projektende%'", [$demo]) === 1, 'Wiedervorlage vor Projektende');
        foreach (['quotes', 'quote_versions', 'orders', 'projects', 'milestones'] as $tbl) {
            T::eq(0, (int)$env->db->value("SELECT COUNT(*) FROM $tbl WHERE tenant_id = ?", [$cons]), "Beratungshaus ohne $tbl");
        }
        $seed->run();
        T::eq(2, (int)$env->db->value('SELECT COUNT(*) FROM quotes'), 'keine Duplikate bei Wiederholung');
    },
    'Migration: bestehende Mandanten erhalten Rechte für neue Ressourcen' => function () {
        $env = new Env();
        $t = $env->tenant('Alt', 'alt');
        $env->db->run("DELETE FROM role_permissions WHERE permission LIKE 'quote.%' OR permission LIKE 'order.%' OR permission LIKE 'project.%'");
        $fn = (require CRMINI_ROOT . '/migrations/2026_11_30_0002_quotes_orders_projects.php');
        end($fn)($env->db);
        T::eq('tenant', $env->db->value("SELECT rp.scope FROM role_permissions rp JOIN roles r ON r.id = rp.role_id WHERE r.tenant_id = ? AND r.role_key = 'admin' AND rp.permission = 'project.update'", [$t]), 'Admin: project.update tenant');
        T::eq(0, (int)$env->db->value("SELECT COUNT(*) FROM role_permissions rp JOIN roles r ON r.id = rp.role_id WHERE r.role_key = 'reader' AND rp.permission = 'quote.update'"), 'Leser ohne quote.update');
        end($fn)($env->db);
        T::eq(19, (int)$env->db->value("SELECT COUNT(*) FROM role_permissions WHERE tenant_id = ? AND permission LIKE 'quote.%'", [$t]), 'Nachziehen ist idempotent');
    },
    'Nummernkreis: numerisch korrekt auch ab 1000' => function () {
        extract(qop_setup());
        $y = gmdate('Y');
        $now = utc_now();
        foreach (['999', '1000'] as $n) {
            $env->db->insert('quotes', ['tenant_id' => $t, 'opportunity_id' => $open, 'number' => "A-$y-$n", 'title' => 'x', 'created_at' => $now, 'updated_at' => $now]);
        }
        $br = $env->browser();
        $br->login('chef@alpha.de');
        T::eq(303, $br->post('/t/alpha/quotes', ['opportunity_id' => (string)$open, 'title' => 'Neu', 'amount' => '1'])->status, 'Anlage nach 1000 funktioniert');
        T::eq(1, (int)$env->db->value("SELECT COUNT(*) FROM quotes WHERE number = ?", ["A-$y-1001"]), 'nächste Nummer 1001');
    },
    'Kundenpflege: Übergabeaufgaben zählen nicht als Wiedervorlage; Startseite und Projektliste einheitlich' => function () {
        extract(qop_setup());
        $br = $env->browser();
        $br->login('chef@alpha.de');
        $br->post("/t/alpha/opportunities/$won/order");
        $pid = (int)$env->db->value('SELECT id FROM projects');
        $env->db->run('UPDATE projects SET status = ?, end_date = ? WHERE id = ?', ['active', gmdate('Y-m-d', time() + 10 * 86400), $pid]);
        T::contains("/t/alpha/projects/$pid\"", $br->get('/t/alpha/projects?view=ending')->body, 'trotz Übergabeaufgaben in Liste');
        T::contains('ohne geplante Wiedervorlage', $br->get('/t/alpha')->body, 'Hinweis auf Startseite');
        $br->post('/t/alpha/activities', ['type' => 'task', 'subject' => 'Wiedervorlage Folgebedarf', 'due_at' => gmdate('Y-m-d', time() + 20 * 86400) . 'T09:00', 'project_id' => (string)$pid]);
        T::notContains("/t/alpha/projects/$pid\"", $br->get('/t/alpha/projects?view=ending')->body, 'mit Wiedervorlage nicht mehr in Liste');
        T::notContains('ohne geplante Wiedervorlage', $br->get('/t/alpha')->body, 'kein Hinweis mehr');
    },
    'Sichtbereich: Auftragsnummer und Firmenname nur mit Leserecht' => function () {
        extract(qop_setup());
        $a = $env->browser();
        $a->login('chef@alpha.de');
        $a->post("/t/alpha/opportunities/$won/order");
        $pid = (int)$env->db->value('SELECT id FROM projects');
        $env->db->run("DELETE FROM role_permissions WHERE permission IN ('order.read', 'company.read') AND role_id = (SELECT id FROM roles WHERE tenant_id = ? AND role_key = 'reader')", [$t]);
        $r = $env->browser();
        $r->login('leser@alpha.de');
        $page = $r->get("/t/alpha/projects/$pid")->body;
        T::notContains('AU-' . gmdate('Y'), $page, 'keine Auftragsnummer ohne order.read');
        T::notContains('Kunde Alpha GmbH', $page, 'kein Firmenname ohne company.read');
        T::notContains('AU-' . gmdate('Y'), $r->get("/t/alpha/opportunities/$won")->body, 'auch nicht auf der Chance');
    },
    'Angebotsannahme setzt Chance auf Gewonnen; danach Auftrag direkt möglich' => function () {
        extract(qop_setup());
        $br = $env->browser();
        $br->login('chef@alpha.de');
        $br->post('/t/alpha/quotes', ['opportunity_id' => (string)$open, 'title' => 'A', 'amount' => '3.000', 'currency' => 'EUR']);
        $qid = (int)$env->db->value('SELECT id FROM quotes');
        qop_status($env, $br, $qid, 'sent');
        T::eq((int)$stage($t, 'Angebot'), (int)$env->db->value('SELECT stage_id FROM opportunities WHERE id = ?', [$open]), 'Versand ändert Phase nicht');
        qop_status($env, $br, $qid, 'accepted');
        $o = $env->db->one('SELECT * FROM opportunities WHERE id = ?', [$open]);
        T::eq((int)$stage($t, 'Gewonnen'), (int)$o['stage_id'], 'Chance gewonnen');
        T::eq(100, (int)$o['probability'], 'Wahrscheinlichkeit 100 %');
        T::ok($o['won_at'] !== null && $o['closed_at'] !== null, 'won_at/closed_at gesetzt');
        T::contains('angenommen', $br->get("/t/alpha/opportunities/$open")->body, 'Verlauf nennt Annahme');
        T::eq(303, $br->post("/t/alpha/opportunities/$open/order")->status, 'Auftrag direkt anlegbar');
        T::eq(300000, (int)$env->db->value('SELECT amount_cents FROM orders WHERE opportunity_id = ?', [$open]), 'Auftragswert aus Angebot');
    },
    'Angebotsannahme: verlorene Chance bleibt verloren, ohne Recht an der Chance keine Änderung' => function () {
        extract(qop_setup());
        $br = $env->browser();
        $br->login('chef@alpha.de');
        // verlorene Chance
        $br->post('/t/alpha/quotes', ['opportunity_id' => (string)$open, 'title' => 'A', 'amount' => '1', 'currency' => 'EUR']);
        $qid = (int)$env->db->value('SELECT id FROM quotes');
        qop_status($env, $br, $qid, 'sent');
        $env->db->run('UPDATE opportunities SET stage_id = ?, lost_reason = ? WHERE id = ?', [$stage($t, 'Verloren'), 'Preis', $open]);
        qop_status($env, $br, $qid, 'accepted');
        T::eq((int)$stage($t, 'Verloren'), (int)$env->db->value('SELECT stage_id FROM opportunities WHERE id = ?', [$open]), 'verloren bleibt verloren');
        // Berater: Angebot gehört ihm, Chance nicht → Angebot angenommen, Chance unverändert
        $env->db->run('UPDATE opportunities SET stage_id = ?, lost_reason = NULL, owner_user_id = ? WHERE id = ?', [$stage($t, 'Angebot'), $admin, $open]);
        $br->post('/t/alpha/quotes', ['opportunity_id' => (string)$open, 'title' => 'B', 'amount' => '1', 'currency' => 'EUR']);
        $q2 = (int)$env->db->value("SELECT id FROM quotes WHERE title = 'B'");
        $env->db->run('UPDATE quotes SET owner_user_id = ? WHERE id = ?', [$cons, $q2]);
        $cb = $env->browser();
        $cb->login('berater@alpha.de');
        qop_status($env, $cb, $q2, 'sent');
        $r = qop_status($env, $cb, $q2, 'accepted');
        T::eq(303, $r->status, 'Annahme erfolgreich');
        T::eq('accepted', $env->db->value('SELECT status FROM quotes WHERE id = ?', [$q2]), 'Angebot angenommen');
        T::eq((int)$stage($t, 'Angebot'), (int)$env->db->value('SELECT stage_id FROM opportunities WHERE id = ?', [$open]), 'Chance ohne Recht unverändert');
    },
];
