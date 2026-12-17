<?php
declare(strict_types=1);

use App\Core\Mailer;
use App\Ops\Tick;

/** Regressionstests zu den Befunden der unabhängigen Prüfung (docs/pruefberichte/2026-12-16-vollausbau.md). */

function rf_setup(): array
{
    $env = new Env();
    $t = $env->tenant('Alpha', 'alpha');
    $b = $env->tenant('Beta', 'beta');
    $admin = $env->user('chef@alpha.de');
    $cons = $env->user('berater@alpha.de');
    $other = $env->user('fremdteam@alpha.de');
    $mkt = $env->user('marketing@alpha.de');
    $svc = $env->user('service@alpha.de');
    $beta = $env->user('chef@beta.de');
    $env->member($t, $admin, 'admin');
    $env->member($t, $cons, 'consultant', 'Vertrieb');
    $env->member($t, $other, 'consultant', 'Projekte');
    $env->member($t, $mkt, 'marketing', 'Marketing');
    $env->member($t, $svc, 'service', 'Service');
    $env->member($b, $beta, 'admin');
    $env->member($b, $admin, 'consultant');   // Person mit zwei Mitgliedschaften
    $tick = fn() => Tick::run($env->db, new Mailer($env->cfg), $env->cfg);
    return compact('env', 't', 'b', 'admin', 'cons', 'other', 'mkt', 'svc', 'beta', 'tick');
}

function rf_now(): array
{
    return ['created_at' => utc_now(), 'updated_at' => utc_now()];
}

return [
    'Befund 1: Kampagnenstatus nicht per API setzbar; Start per API nur mit marketing.send und Ablauf' => function () {
        extract(rf_setup());
        $api = $env->api();
        $api->login('berater@alpha.de', 'alpha');
        $id = uuid_v4();
        [$st, $r] = $api->call('POST', '/api/v1/sync', ['mutations' => [['mutation_id' => uuid_v4(), 'resource' => 'campaign', 'op' => 'create', 'id' => $id, 'data' => ['name' => 'X', 'status' => 'active']]]]);
        T::eq('applied', $r['results'][0]['status'], 'angelegt');
        T::eq('planned', $env->db->value('SELECT status FROM campaigns WHERE uuid = ?', [$id]), 'Status ignoriert → geplant');
        [$st] = $api->call('PATCH', "/api/v1/campaigns/$id", ['status' => 'active']);
        T::eq('planned', $env->db->value('SELECT status FROM campaigns WHERE uuid = ?', [$id]), 'PATCH ändert Status nicht');
        [$st] = $api->call('POST', "/api/v1/campaigns/$id/activate", []);
        T::eq(403, $st, 'Start ohne marketing.send verweigert');
        $m = $env->api();
        $m->login('marketing@alpha.de', 'alpha');
        [$st] = $m->call('POST', "/api/v1/campaigns/$id/activate", []);
        T::eq(422, $st, 'Start ohne Ablauf verweigert');
    },

    'Befund 3: Abmeldung nach dem Einreihen verhindert den Versand' => function () {
        extract(rf_setup());
        $db = $env->db;
        $k = $db->insert('contacts', ['tenant_id' => $t, 'first_name' => 'A', 'last_name' => 'B', 'email' => 'ab@kunde-ab.de', 'email_consent' => 'granted'] + rf_now());
        $tpl = ['subject' => 'S', 'body' => 'B https://kunde-ab.de/x'];
        $person = $db->one('SELECT id AS contact_id, first_name, last_name, email, email_consent, do_not_contact FROM contacts WHERE id = ?', [$k]);
        App\Marketing\Messages::queueTemplate($db, $t, $tpl, $person, ['marketing' => true]);
        App\Marketing\Messages::queueTemplate($db, $t, $tpl, $person, ['marketing' => true]);
        $token = (string)$db->value('SELECT token FROM outbound_messages ORDER BY id LIMIT 1');
        App\Marketing\Messages::unsubscribe($db, $token);
        $tick();
        T::eq(0, (int)$db->value("SELECT COUNT(*) FROM outbound_messages WHERE status = 'sent'"), 'nichts versendet');
        // auch ohne Abmeldelink: Widerruf am Kontakt stoppt wartende Mails
        $db->run("DELETE FROM suppressions");
        $db->run("UPDATE contacts SET email_consent = 'granted' WHERE id = ?", [$k]);
        App\Marketing\Messages::queueTemplate($db, $t, $tpl, $person, ['marketing' => true]);
        $db->run("UPDATE contacts SET email_consent = 'revoked' WHERE id = ?", [$k]);
        $tick();
        T::eq(0, (int)$db->value("SELECT COUNT(*) FROM outbound_messages WHERE status = 'sent'"), 'Widerruf vor Versand greift');
    },

    'Befund 4: Import und Formular ohne Bestätigung heben eine Abmeldung nicht auf, Double-Opt-In schon' => function () {
        extract(rf_setup());
        $db = $env->db;
        $db->insert('suppressions', ['tenant_id' => $t, 'email_hash' => hash('sha256', 'weg@kunde-weg.de'), 'reason' => 'unsubscribe', 'created_at' => utc_now()]);
        $br = $env->browser();
        $br->login('marketing@alpha.de');
        $br->post('/t/alpha/import', ['entity' => 'lead', 'csv' => "Vorname;Nachname;E-Mail;Einwilligung\nW;Eg;weg@kunde-weg.de;ja\n", 'consent_source' => 'Messe']);
        T::eq('unknown', $db->value("SELECT email_consent FROM leads WHERE email = 'weg@kunde-weg.de'"), 'Import setzt keine Einwilligung');
        T::eq(1, (int)$db->value('SELECT COUNT(*) FROM suppressions WHERE tenant_id = ?', [$t]), 'Sperre bleibt');
        T::ok((bool)$db->value("SELECT 1 FROM consent_log WHERE action = 'blocked'"), 'Ablehnung protokolliert');
        $br->post('/t/alpha/forms', ['name' => 'F', 'target' => 'lead', 'consent_text' => 'Ja', 'is_active' => '1']);
        $form = $db->one('SELECT * FROM web_forms WHERE tenant_id = ?', [$t]);
        $pub = $env->browser();
        $pub->post('/f/' . $form['public_token'], ['name' => 'Weg', 'email' => 'weg@kunde-weg.de', 'consent' => '1']);
        preg_match('#/f/confirm/([A-Za-z0-9_-]+)#', (string)$db->value("SELECT body FROM outbound_messages WHERE to_email = 'weg@kunde-weg.de' ORDER BY id DESC"), $m);
        $pub->post('/f/confirm/' . $m[1]);
        T::eq(0, (int)$db->value('SELECT COUNT(*) FROM suppressions WHERE tenant_id = ?', [$t]), 'bestätigte Neuanmeldung hebt Sperre auf');
        // Dublettenprüfung: die Anmeldung ergänzt den bereits importierten Lead statt einen zweiten anzulegen
        T::eq(1, (int)$db->value("SELECT COUNT(*) FROM leads WHERE email = 'weg@kunde-weg.de'"), 'keine Dublette');
        T::eq('granted', $db->value("SELECT email_consent FROM leads WHERE email = 'weg@kunde-weg.de'"), 'Einwilligung per DOI');
    },

    'Befund 5: Import verändert keine Dubletten außerhalb des Bearbeitungsbereichs' => function () {
        extract(rf_setup());
        $db = $env->db;
        $k = $db->insert('contacts', ['tenant_id' => $t, 'first_name' => '', 'last_name' => 'Fremd', 'email' => 'fremd@kunde-fremd.de', 'owner_user_id' => $other,
            'team_id' => $env->teamId($t, 'Projekte')] + rf_now());
        $br = $env->browser();
        $br->login('berater@alpha.de');
        $db->run("INSERT INTO role_permissions (tenant_id, role_id, permission, scope) SELECT tenant_id, id, 'import.run', 'tenant' FROM roles WHERE tenant_id = ? AND role_key = 'consultant'", [$t]);
        $r = $br->post('/t/alpha/import', ['entity' => 'contact', 'csv' => "Vorname;Nachname;E-Mail;Telefon;Einwilligung\nNeu;Fremd;fremd@kunde-fremd.de;0431 1;ja\n", 'consent_source' => 'Messe']);
        T::contains('nicht in Ihrem Bearbeitungsbereich', $r->body, 'Hinweis');
        $row = $db->one('SELECT * FROM contacts WHERE id = ?', [$k]);
        T::eq('', $row['first_name'], 'Vorname unverändert');
        T::eq(null, $row['phone'], 'Telefon unverändert');
        T::eq('unknown', $row['email_consent'], 'Einwilligung unverändert');
    },

    'Befund 6/12/13: API – Zuweisen nur mit assign, Website nur http(s), mutation_id je Gerät' => function () {
        extract(rf_setup());
        $db = $env->db;
        $api = $env->api();
        $api->login('berater@alpha.de', 'alpha');
        $cid = uuid_v4();
        $push = fn($m) => $api->call('POST', '/api/v1/sync', ['mutations' => [$m + ['mutation_id' => uuid_v4()]]])[1]['results'][0];
        T::eq('applied', $push(['resource' => 'case', 'op' => 'create', 'id' => $cid, 'data' => ['subject' => 'S']])['status'], 'Ticket eigen');
        $db->run("DELETE FROM role_permissions WHERE permission = 'case.assign' AND role_id IN (SELECT id FROM roles WHERE role_key = 'consultant')");
        T::eq('rejected', $push(['resource' => 'case', 'op' => 'update', 'id' => $cid, 'data' => ['assignee_user_id' => $admin]])['status'], 'ohne assign-Recht verweigert');
        T::eq('rejected', $push(['resource' => 'case', 'op' => 'create', 'id' => uuid_v4(), 'data' => ['subject' => 'S2', 'assignee_user_id' => $admin]])['status'], 'Anlage mit fremder Zuständigkeit verweigert');
        T::eq('rejected', $push(['resource' => 'company', 'op' => 'create', 'id' => uuid_v4(), 'data' => ['name' => 'X', 'website' => 'javascript:alert(1)']])['status'], 'javascript:-URL abgelehnt');
        $r = $push(['resource' => 'company', 'op' => 'create', 'id' => uuid_v4(), 'data' => ['name' => 'Y', 'website' => 'firma-y.de']]);
        T::eq('https://firma-y.de', $r['record']['data']['website'], 'Website normalisiert');
        // fremde mutation_id (anderes Gerät) verrät nichts
        $mid = uuid_v4();
        $api->call('POST', '/api/v1/sync', ['mutations' => [['mutation_id' => $mid, 'resource' => 'company', 'op' => 'create', 'id' => uuid_v4(), 'data' => ['name' => 'Geheim', 'notes' => 'vertraulich']]]]);
        $o = $env->api();
        $o->login('fremdteam@alpha.de', 'alpha');
        [$st, $rr] = $o->call('POST', '/api/v1/sync', ['mutations' => [['mutation_id' => $mid, 'resource' => 'company', 'op' => 'create', 'id' => uuid_v4(), 'data' => ['name' => 'Z']]]]);
        T::eq('rejected', $rr['results'][0]['status'], 'Replay fremder mutation_id abgelehnt');
        T::notContains('vertraulich', json_encode($rr), 'kein Datenabfluss');
    },

    'Befund 7/8/9: Detailseiten und Kennzahlen zeigen nur Sichtbares' => function () {
        extract(rf_setup());
        $db = $env->db;
        $pt = $env->teamId($t, 'Projekte');
        $hidden = $db->insert('contacts', ['tenant_id' => $t, 'first_name' => 'Heimlich', 'last_name' => 'Geheim', 'phone' => '0999 123', 'owner_user_id' => $other, 'team_id' => $pt] + rf_now());
        $case = App\Service\Cases::create($db, $t, $cons, ['subject' => 'Sichtbar', 'contact_id' => $hidden, 'owner_user_id' => $cons, 'team_id' => $env->teamId($t, 'Vertrieb')]);
        $camp = $db->insert('campaigns', ['tenant_id' => $t, 'name' => 'K', 'type' => 'email', 'status' => 'planned', 'owner_user_id' => $cons, 'team_id' => $env->teamId($t, 'Vertrieb')] + rf_now());
        App\Marketing\Campaigns::enroll($db, $t, $camp, [$hidden], []);
        $stage = (int)$db->value("SELECT id FROM pipeline_stages WHERE tenant_id = ? AND kind = 'won'", [$t]);
        $db->insert('opportunities', ['tenant_id' => $t, 'title' => 'Fremd', 'pipeline_id' => (int)$db->value('SELECT pipeline_id FROM pipeline_stages WHERE id = ?', [$stage]), 'stage_id' => $stage,
            'amount_cents' => 9999900, 'campaign_id' => $camp, 'owner_user_id' => $other, 'team_id' => $pt, 'closed_at' => utc_now()] + rf_now());
        $br = $env->browser();
        $br->login('berater@alpha.de');
        $page = $br->get("/t/alpha/cases/$case")->body;
        T::notContains('0999 123', $page, 'Telefon des unsichtbaren Kontakts');
        T::notContains('Heimlich', $page, 'Name des unsichtbaren Kontakts');
        $cp = $br->get("/t/alpha/campaigns/$camp")->body;
        T::notContains('Heimlich', $cp, 'Teilnehmerliste maskiert');
        T::contains('nicht in Ihrem Sichtbereich', $cp, 'Hinweis statt Name');
        T::notContains('99.999,00', $br->get('/t/alpha/reports?r=marketing')->body, 'fremder Umsatz nicht im Marketingbericht');
    },

    'Befund 10/11: E-Mail-Antwort nur vom bekannten Absender; Workflow respektiert Statusübergänge' => function () {
        extract(rf_setup());
        $db = $env->db;
        App\Support\Settings::set($db, $t, 'inbound_secret', 'geheimnis-geheimnis-123');
        $case = App\Service\Cases::create($db, $t, $svc, ['subject' => 'S', 'requester_email' => 'kunde@kunde-k.de']);
        $num = $db->value('SELECT number FROM cases WHERE id = ?', [$case]);
        $v = (int)$db->value('SELECT version FROM cases WHERE id = ?', [$case]);
        App\Service\Cases::setStatus($db, $t, $db->one('SELECT * FROM cases WHERE id = ?', [$case]), 'resolved', $svc, $v);
        [$st, $r] = $env->api()->call('POST', '/api/v1/inbound/alpha/geheimnis-geheimnis-123', ['from' => 'angreifer@boese-firma.de', 'subject' => "Re: [$num]", 'text' => 'x']);
        T::ok($r['type'] !== 'case_message', 'fremder Absender → nicht ins Ticket');
        T::eq('resolved', $db->value('SELECT status FROM cases WHERE id = ?', [$case]), 'Ticket bleibt gelöst');
        [$st, $r] = $env->api()->call('POST', '/api/v1/inbound/alpha/geheimnis-geheimnis-123', ['from' => 'Kunde@kunde-k.de', 'subject' => "Re: [$num]", 'text' => 'noch eine Frage']);
        T::eq('case_message', $r['type'], 'bekannter Absender → ins Ticket');
        // Workflow darf überführten Lead nicht zurücksetzen
        $lead = $env->lead($t, 'L', $cons, null, 'converted');
        $db->insert('workflow_rules', ['tenant_id' => $t, 'name' => 'Reset', 'trigger_event' => 'lead.status_changed', 'match_mode' => 'all', 'conditions' => '[]',
            'actions' => json_encode([['type' => 'set_field', 'field' => 'status', 'value' => 'new']]), 'is_active' => 1, 'priority' => 1] + rf_now());
        App\Workflow\Events::emit($db, $t, $cons, 'lead.status_changed', 'lead', $lead);
        T::eq('converted', $db->value('SELECT status FROM leads WHERE id = ?', [$lead]), 'Statusregeln gelten auch für Workflows');
    },

    'Befund 14: Klickzählung nur für Links aus der Vorlage' => function () {
        extract(rf_setup());
        $db = $env->db;
        $person = ['contact_id' => null, 'lead_id' => null, 'first_name' => 'https://phishing.example.net/x', 'last_name' => '', 'email' => 'p@kunde-p.de', 'email_consent' => 'granted'];
        App\Marketing\Messages::queueTemplate($db, $t, ['subject' => 'S', 'body' => "Hallo {{first_name}}\nhttps://seriös.de/a"], $person, ['marketing' => true]);
        $links = json_decode((string)$db->value('SELECT links FROM outbound_messages'), true);
        T::eq(['https://seriös.de/a'], $links, 'nur Vorlagenlink gezählt');
    },

    'Befund 2: Verweigerte Zugriffe – fremder Mandant auf alle neuen Bereiche (GET und POST), Rollen ohne Recht' => function () {
        extract(rf_setup());
        $db = $env->db;
        $n = rf_now();
        $ids = [
            'segments' => $db->insert('segments', ['tenant_id' => $b, 'name' => 'B', 'entity' => 'contact', 'match_mode' => 'all', 'rules' => '[]'] + $n),
            'templates' => $db->insert('message_templates', ['tenant_id' => $b, 'name' => 'B', 'channel' => 'email', 'subject' => 'B', 'body' => 'Bgeheim'] + $n),
            'forms' => $db->insert('web_forms', ['tenant_id' => $b, 'name' => 'B', 'public_token' => bin2hex(random_bytes(16)), 'target' => 'lead', 'consent_text' => 'x'] + $n),
            'workflows' => (int)$db->value('SELECT id FROM workflow_rules WHERE tenant_id = ? LIMIT 1', [$b]),
            'kb' => $db->insert('kb_articles', ['tenant_id' => $b, 'title' => 'B', 'body' => 'Bgeheim', 'status' => 'published'] + $n),
            'products' => $db->insert('products', ['tenant_id' => $b, 'name' => 'B'] + $n),
            'campaigns' => $db->insert('campaigns', ['tenant_id' => $b, 'name' => 'B', 'type' => 'email', 'status' => 'planned'] + $n),
            'contracts' => App\Sales\Contracts::create($db, $b, $beta, ['title' => 'B']),
            'cases' => App\Service\Cases::create($db, $b, $beta, ['subject' => 'B']),
        ];
        $br = $env->browser();
        $br->login('chef@alpha.de');   // Admin in Alpha, Beratung in Beta
        $get = ['segments' => '', 'templates' => '', 'forms' => '', 'workflows' => '', 'kb' => '', 'products' => '/edit', 'campaigns' => '', 'contracts' => '', 'cases' => ''];
        foreach ($get as $path => $suffix) {
            T::eq(404, $br->get("/t/alpha/$path/{$ids[$path]}$suffix")->status, "GET fremd $path");
            T::eq(404, $br->post("/t/alpha/$path/{$ids[$path]}", ['name' => 'Übernommen', 'title' => 'Übernommen', 'subject' => 'Übernommen', 'body' => 'x', 'version' => '1'])->status, "POST fremd $path");
        }
        foreach (['/status' => ['status' => 'active'], '/steps' => ['type' => 'wait', 'days' => '1'], '/enroll' => ['segment_id' => (string)$ids['segments']]] as $sub => $data) {
            T::eq(404, $br->post("/t/alpha/campaigns/{$ids['campaigns']}$sub", $data)->status, "Kampagnen-Aktion $sub");
        }
        T::eq(404, $br->post("/t/alpha/contracts/{$ids['contracts']}/cancel", ['cancel_reason' => 'x'])->status, 'Kündigung fremd');
        T::eq(404, $br->post("/t/alpha/kb/{$ids['kb']}/vote", ['helpful' => '1'])->status, 'KB-Bewertung fremd');
        T::eq(404, $br->post('/t/alpha/tags', ['resource' => 'campaign', 'record_id' => (string)$ids['campaigns'], 'tag' => 'x', 'remove' => ''])->status, 'Tag an fremdem Datensatz');
        $wfA = (int)$db->value('SELECT id FROM workflow_rules WHERE tenant_id = ? LIMIT 1', [$t]);
        T::contains('nicht gefunden', $br->post("/t/alpha/workflows/$wfA/preview", ['record_id' => (string)$ids['cases']])->body, 'Vorschau mit fremdem Datensatz');
        T::eq(0, (int)$db->value("SELECT COUNT(*) FROM segments WHERE name = 'Übernommen'"), 'nichts geändert');
        T::eq('B', $db->value('SELECT name FROM campaigns WHERE id = ?', [$ids['campaigns']]), 'Kampagne unverändert');
        // In Beta ist dieselbe Person nur Beratung: keine Administration
        T::eq(403, $br->get('/t/beta/workflows')->status, 'Rolle je Mandant (Beta: keine Workflows)');
        T::eq(403, $br->get('/t/beta/segments')->status, 'Beta: keine Zielgruppen');
        // Inbound: Geheimnis von Alpha öffnet Beta nicht
        App\Support\Settings::set($db, $t, 'inbound_secret', 'alpha-geheimnis-123456');
        [$st] = $env->api()->call('POST', '/api/v1/inbound/beta/alpha-geheimnis-123456', ['from' => 'x@y.de', 'subject' => 's', 'text' => 't']);
        T::eq(404, $st, 'Inbound-Geheimnis mandantengebunden');
        // Rollen: Marketing ohne Tickets, Service ohne Kampagnen/Import, Beratung ohne Workflows/Einstellungen
        $mb = $env->browser();
        $mb->login('marketing@alpha.de');
        T::eq(403, $mb->get('/t/alpha/cases')->status, 'Marketing: keine Tickets');
        T::eq(403, $mb->get('/t/alpha/workflows')->status, 'Marketing: keine Workflows');
        $cb = $env->browser();
        $cb->login('berater@alpha.de');
        T::eq(403, $cb->get('/t/alpha/settings')->status, 'Beratung: keine Einstellungen');
        T::eq(403, $cb->post('/t/alpha/settings', ['section' => 'general'])->status, 'Beratung: Einstellungen nicht speicherbar');
        T::eq(403, $cb->get('/t/alpha/forms')->status, 'Beratung: keine Formulare');
    },
];
