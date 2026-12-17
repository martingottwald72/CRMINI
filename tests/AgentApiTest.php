<?php
declare(strict_types=1);

/** Agenten-API (E-030): Agenten-Schlüssel, Ressourcen-Freigabe, Notizen/Aufgaben, Filter, Idempotenz, Protokoll. */

/** Agenten-Schlüssel über die Web-Oberfläche erstellen; liefert den Klartext-Schlüssel. */
function agent_key(Env $env, string $email, string $slug, string $access = 'write', bool $delete = false, string $name = 'Testagent'): string
{
    $br = $env->browser();
    $br->login($email);
    $data = ['name' => $name, 'days' => '90', 'access' => $access];
    if ($delete) {
        $data['can_delete'] = '1';
    }
    T::eq(303, $br->post("/t/$slug/devices/agent-key", $data)->status, 'Schlüssel erstellt');
    $page = $br->get("/t/$slug/devices")->body;
    T::ok((bool)preg_match('/id="agent-key"[^>]*value="(crm_[A-Za-z0-9_-]+)"/', $page, $m), 'Schlüssel einmalig angezeigt');
    T::notContains($m[1], $br->get("/t/$slug/devices")->body, 'beim zweiten Aufruf nicht mehr sichtbar');
    return $m[1];
}

function agent_setup(): array
{
    $env = new Env();
    $t = $env->tenant('Alpha', 'alpha');
    $b = $env->tenant('Beta', 'beta');
    $admin = $env->user('chef@alpha.de');
    $cons = $env->user('berater@alpha.de');
    $other = $env->user('fremdteam@alpha.de');
    $beta = $env->user('chef@beta.de');
    $env->member($t, $admin, 'admin');
    $env->member($t, $cons, 'consultant', 'Vertrieb');
    $env->member($t, $other, 'consultant', 'Projekte');
    $env->member($b, $beta, 'admin');
    return compact('env', 't', 'b', 'admin', 'cons', 'other', 'beta');
}

return [
    'Agenten-API: Schlüssel nur als Hash, eingeschränkte Endpunkte und Ressourcen, Widerruf wirkt sofort' => function () {
        extract(agent_setup());
        $key = agent_key($env, 'berater@alpha.de', 'alpha');
        T::ok(str_starts_with($key, 'crm_'), 'Format');
        T::ok(!$env->db->value('SELECT 1 FROM api_tokens WHERE token_hash = ?', [$key]), 'nur Hash gespeichert');
        T::eq('agent', $env->db->value('SELECT kind FROM api_tokens WHERE token_hash = ?', [hash('sha256', $key)]), 'Art agent');
        $api = $env->api($key);
        [$st, $me] = $api->call('GET', '/api/v1/me');
        T::eq(200, $st, 'me');
        T::eq('agent', $me['key']['kind'], 'Schlüsselart in me');
        T::eq(false, $me['key']['can_delete'], 'Löschen standardmäßig aus');
        foreach (['/api/v1/sync?cursor=0', '/api/v1/reports/pipeline', '/api/v1/opportunities', '/api/v1/cases', '/api/v1/quotes', '/api/v1/campaigns'] as $path) {
            [$st] = $api->call('GET', $path);
            T::eq(403, $st, "gesperrt: $path");
        }
        [$st] = $api->call('POST', '/api/v1/sync', ['mutations' => []]);
        T::eq(403, $st, 'Push gesperrt');
        [$st] = $api->call('POST', '/api/v1/opportunities', ['title' => 'X']);
        T::eq(403, $st, 'Chancen anlegen gesperrt');
        [$st, $spec] = $env->api()->call('GET', '/api/v1/openapi.json');
        T::eq(200, $st, 'OpenAPI ohne Anmeldung');
        T::eq('3.1.0', $spec['openapi'] ?? null, 'OpenAPI-Version');
        T::ok(isset($spec['paths']['/api/v1/leads/{id}/notes']['post'], $spec['paths']['/api/v1/tasks/{id}/complete']['post']), 'Pfade beschrieben');
        T::eq(['title'], $spec['components']['schemas']['LeadInput']['required'], 'Pflichtfelder aus der Positivliste');
        // Geräte-Token (App) bleiben unverändert
        $dev = $env->api();
        $dev->login('berater@alpha.de', 'alpha');
        [$st] = $dev->call('GET', '/api/v1/sync?cursor=0');
        T::eq(200, $st, 'App-Abgleich weiterhin möglich');
        // Widerruf über die Web-Oberfläche
        $br = $env->browser();
        $br->login('berater@alpha.de');
        $id = (int)$env->db->value('SELECT id FROM api_tokens WHERE token_hash = ?', [hash('sha256', $key)]);
        T::eq(303, $br->post("/t/alpha/devices/$id/revoke")->status, 'widerrufen');
        [$st] = $api->call('GET', '/api/v1/me');
        T::eq(401, $st, 'widerrufener Schlüssel');
        // Fremde Person kann den Schlüssel nicht widerrufen
        $k2 = agent_key($env, 'berater@alpha.de', 'alpha', 'write', false, 'Zweiter');
        $id2 = (int)$env->db->value('SELECT id FROM api_tokens WHERE token_hash = ?', [hash('sha256', $k2)]);
        $br2 = $env->browser();
        $br2->login('fremdteam@alpha.de');
        T::eq(404, $br2->post("/t/alpha/devices/$id2/revoke")->status, 'fremder Schlüssel nicht widerrufbar');
    },

    'Agenten-API: Lead, Unternehmen, Kontakt anlegen und ändern; Sichtbereich und Mandant bleiben Grenze' => function () {
        extract(agent_setup());
        $api = $env->api(agent_key($env, 'berater@alpha.de', 'alpha'));
        [$st, $co] = $api->call('POST', '/api/v1/companies', ['name' => 'Werft Nord GmbH', 'city' => 'Kiel', 'website' => 'werft.example.com']);
        T::eq(201, $st, 'Unternehmen angelegt');
        $coId = $co['record']['id'];
        T::eq('https://werft.example.com', $co['record']['data']['website'], 'Website normalisiert');
        [$st, $ct] = $api->call('POST', '/api/v1/contacts', ['first_name' => 'Ada', 'last_name' => 'Kapitän', 'email' => 'Ada@Example.com', 'company_id' => $coId]);
        T::eq(201, $st, 'Kontakt angelegt');
        T::eq($coId, $ct['record']['data']['company_id'], 'mit Unternehmen verknüpft');
        [$st, $ld] = $api->call('POST', '/api/v1/leads', ['title' => 'Anfrage Schulung', 'email' => 'lead@example.org', 'priority' => 'high']);
        T::eq(201, $st, 'Lead angelegt');
        T::eq('new', $ld['record']['data']['status'], 'Status neu');
        $owner = (int)$env->db->value('SELECT owner_user_id FROM leads WHERE uuid = ?', [$ld['record']['id']]);
        T::eq($cons, $owner, 'Schlüsselinhaber ist verantwortlich');
        // Ändern mit If-Match
        [$st, $up] = $api->call('PATCH', '/api/v1/leads/' . $ld['record']['id'], ['status' => 'qualified', 'next_action' => 'Angebot schicken'], ['if-match' => (string)$ld['record']['version']]);
        T::eq(200, $st, 'Lead geändert');
        T::eq('qualified', $up['record']['data']['status'], 'Status gewechselt');
        [$st] = $api->call('PATCH', '/api/v1/leads/' . $ld['record']['id'], ['title' => 'Alt'], ['if-match' => (string)$ld['record']['version']]);
        T::eq(409, $st, 'veraltete Version → Konflikt');
        [$st] = $api->call('PATCH', '/api/v1/leads/' . $ld['record']['id'], ['status' => 'new']);
        T::eq(422, $st, 'unzulässiger Statuswechsel');
        [$st] = $api->call('POST', '/api/v1/leads', ['email' => 'ohne-titel@example.org']);
        T::eq(422, $st, 'Pflichtfeld fehlt');
        [$st, $c2] = $api->call('PATCH', "/api/v1/companies/$coId", ['customer_status' => 'customer', 'owner_user_id' => $other]);
        T::eq(200, $st, 'Unternehmen geändert');
        T::eq($cons, (int)$env->db->value('SELECT owner_user_id FROM companies WHERE uuid = ?', [$coId]), 'Zuständigkeit nicht über API änderbar (Positivliste)');
        // Filter
        [$st, $l] = $api->call('GET', '/api/v1/contacts?email=ada@example.com');
        T::eq(1, count($l['items']), 'Dublettensuche per E-Mail');
        [$st, $l] = $api->call('GET', "/api/v1/contacts?company_id=$coId");
        T::eq('Kapitän', $l['items'][0]['data']['last_name'] ?? null, 'Filter nach Unternehmen');
        [$st, $l] = $api->call('GET', '/api/v1/leads?status=qualified');
        T::eq(1, count($l['items']), 'Filter nach Status');
        // Fremdes Team und fremder Mandant unsichtbar
        $foreign = $env->company($t, 'Projektteam AG', $other, $env->teamId($t, 'Projekte'));
        $fu = uuid_v4();
        $env->db->run('UPDATE companies SET uuid = ? WHERE id = ?', [$fu, $foreign]);
        [$st] = $api->call('GET', "/api/v1/companies/$fu");
        T::eq(404, $st, 'fremdes Team unsichtbar');
        [$st] = $api->call('PATCH', "/api/v1/companies/$fu", ['name' => 'Gekapert']);
        T::eq(403, $st, 'fremdes Team nicht änderbar');
        [$st, $l] = $api->call('GET', "/api/v1/contacts?company_id=$fu");
        T::eq([], $l['items'], 'Filter auf unsichtbaren Verweis liefert nichts');
        [$st] = $api->call('POST', '/api/v1/contacts', ['last_name' => 'X', 'company_id' => $fu]);
        T::eq(422, $st, 'Verknüpfung mit unsichtbarem Unternehmen abgelehnt');
        $betaCo = $env->company($b, 'Beta Geheim', $beta, null);
        $bu = uuid_v4();
        $env->db->run('UPDATE companies SET uuid = ? WHERE id = ?', [$bu, $betaCo]);
        [$st] = $api->call('GET', "/api/v1/companies/$bu");
        T::eq(404, $st, 'fremder Mandant unsichtbar');
        [$st] = $api->call('POST', "/api/v1/companies/$bu/notes", ['subject' => 'x']);
        T::eq(404, $st, 'keine Notiz an fremden Mandanten');
        T::eq('Beta Geheim', $env->db->value('SELECT name FROM companies WHERE id = ?', [$betaCo]), 'fremder Mandant unverändert');
        // Verweise auf gesperrte Ressourcen (Tickets, Chancen, Kampagnen) weder schreibbar noch filterbar noch sichtbar
        [$st] = $api->call('POST', '/api/v1/tasks', ['subject' => 'X', 'case_id' => uuid_v4()]);
        T::eq(422, $st, 'case_id für Agenten gesperrt');
        [$st] = $api->call('PATCH', '/api/v1/leads/' . $ld['record']['id'], ['campaign_id' => uuid_v4()]);
        T::eq(422, $st, 'campaign_id für Agenten gesperrt');
        [$st] = $api->call('GET', '/api/v1/activities?opportunity_id=' . uuid_v4());
        T::eq(403, $st, 'Filter auf Chancen gesperrt');
        [$st, $l] = $api->call('GET', '/api/v1/leads');
        T::ok(!array_key_exists('campaign_id', $l['items'][0]['data']), 'Kampagnenverweis nicht ausgegeben');
        [$st, $meta] = $api->call('GET', '/api/v1/meta');
        T::ok(isset($meta['members'][0]['name']) && !isset($meta['members'][0]['email']) && !isset($meta['templates']), 'meta für Agenten reduziert');
        // Protokoll mit Schlüsselname
        $log = $env->db->all("SELECT action, meta FROM audit_log WHERE tenant_id = ? AND action LIKE 'api.agent_%' ORDER BY id", [$t]);
        T::ok(count($log) >= 5, 'Agenten-Änderungen im Änderungsprotokoll');
        T::contains('Testagent', (string)$log[0]['meta'], 'mit Schlüsselname');
    },

    'Agenten-API: Notizen und Aufgaben zu Lead, Unternehmen, Kontakt; erledigen, wieder öffnen, Typ fest' => function () {
        extract(agent_setup());
        $api = $env->api(agent_key($env, 'berater@alpha.de', 'alpha'));
        [, $co] = $api->call('POST', '/api/v1/companies', ['name' => 'Reederei Süd']);
        [, $ct] = $api->call('POST', '/api/v1/contacts', ['last_name' => 'Lotse', 'company_id' => $co['record']['id']]);
        [, $ld] = $api->call('POST', '/api/v1/leads', ['title' => 'Messeanfrage']);
        $lu = $ld['record']['id'];
        [$st, $n] = $api->call('POST', "/api/v1/leads/$lu/notes", ['subject' => 'Telefonat', 'body' => 'Interesse an Workshop im Februar.']);
        T::eq(201, $st, 'Notiz zum Lead');
        T::eq('note', $n['record']['data']['type'], 'Typ Notiz');
        T::eq($lu, $n['record']['data']['lead_id'], 'mit Lead verknüpft');
        T::ok($n['record']['data']['done_at'] !== null, 'Notiz gilt als erledigt');
        [$st, $tk] = $api->call('POST', "/api/v1/leads/$lu/tasks", ['subject' => 'Angebot senden', 'due_at' => '2026-12-24T09:00:00+01:00', 'type' => 'note']);
        T::eq(201, $st, 'Aufgabe zum Lead');
        T::eq('task', $tk['record']['data']['type'], 'Typ aus dem Pfad, nicht aus dem Body');
        T::eq('2026-12-24 08:00:00', $tk['record']['data']['due_at'], 'Fälligkeit in UTC');
        T::eq(null, $tk['record']['data']['done_at'], 'Aufgabe offen');
        [$st] = $api->call('POST', '/api/v1/companies/' . $co['record']['id'] . '/notes', ['subject' => 'Firmennotiz']);
        T::eq(201, $st, 'Notiz zum Unternehmen');
        [$st] = $api->call('POST', '/api/v1/contacts/' . $ct['record']['id'] . '/tasks', ['subject' => 'Rückruf']);
        T::eq(201, $st, 'Aufgabe zum Kontakt');
        [$st, $l] = $api->call('GET', "/api/v1/leads/$lu/notes");
        T::eq(['Telefonat'], array_map(fn($i) => $i['data']['subject'], $l['items']), 'nur Notizen des Leads');
        $subjects = fn(array $l) => array_map(fn($i) => $i['data']['subject'], $l['items']);
        [$st, $l] = $api->call('GET', "/api/v1/leads/$lu/activities");
        T::ok(in_array('Telefonat', $subjects($l), true) && in_array('Angebot senden', $subjects($l), true), 'alle Aktivitäten des Leads');
        T::ok(!in_array('Firmennotiz', $subjects($l), true), 'keine Aktivitäten anderer Datensätze');
        T::contains('Lead qualifizieren', implode('|', $subjects($l)), 'Workflow „Neuer Lead“ lief auch bei Anlage per API');
        [$st, $l] = $api->call('GET', '/api/v1/tasks?open=1');
        T::ok(in_array('Rückruf', $subjects($l), true) && !in_array('Telefonat', $subjects($l), true), 'offene Aufgaben, keine Notizen');
        [$st, $l] = $api->call('GET', '/api/v1/tasks?due_before=2026-12-25');
        T::ok(in_array('Angebot senden', $subjects($l), true) && !in_array('Rückruf', $subjects($l), true), 'fällig vor (ohne Fälligkeit nicht enthalten)');
        // Notiz bearbeiten; Aufgabe über /notes nicht erreichbar
        [$st, $n2] = $api->call('PATCH', '/api/v1/notes/' . $n['record']['id'], ['body' => 'Workshop am 12.02. bestätigt.']);
        T::eq(200, $st, 'Notiz bearbeitet');
        T::eq('Workshop am 12.02. bestätigt.', $n2['record']['data']['body'], 'Text geändert');
        [$st] = $api->call('GET', '/api/v1/notes/' . $tk['record']['id']);
        T::eq(404, $st, 'Aufgabe ist keine Notiz');
        [$st] = $api->call('PATCH', '/api/v1/notes/' . $tk['record']['id'], ['body' => 'x']);
        T::eq(404, $st, 'Aufgabe nicht über /notes änderbar');
        [$st] = $api->call('PATCH', '/api/v1/notes/' . $n['record']['id'], ['type' => 'task']);
        T::eq(422, $st, 'Typwechsel über /notes abgelehnt');
        // Erledigen und wieder öffnen
        [$st, $d] = $api->call('POST', '/api/v1/tasks/' . $tk['record']['id'] . '/complete');
        T::eq(200, $st, 'erledigt');
        T::ok($d['record']['data']['done_at'] !== null, 'done_at gesetzt');
        $doneAt = $d['record']['data']['done_at'];
        $env->db->run("UPDATE activities SET done_at = '2026-01-01 00:00:00' WHERE uuid = ?", [$tk['record']['id']]);
        [$st, $d] = $api->call('POST', '/api/v1/tasks/' . $tk['record']['id'] . '/complete');
        T::eq('2026-01-01 00:00:00', $d['record']['data']['done_at'], 'erneutes Erledigen ändert den Zeitpunkt nicht');
        [$st, $d] = $api->call('POST', '/api/v1/tasks/' . $tk['record']['id'] . '/reopen');
        T::eq(null, $d['record']['data']['done_at'], 'wieder offen');
        [$st] = $api->call('POST', '/api/v1/tasks/' . $n['record']['id'] . '/complete');
        T::eq(404, $st, 'Notiz ist keine Aufgabe');
        // Zuweisung an andere Person nur mit Recht; Beraterin hat activity.assign nicht zwingend → Ergebnis wie im Web
        $assign = $env->db->value("SELECT 1 FROM role_permissions rp JOIN membership_roles mr ON mr.tenant_id = rp.tenant_id AND mr.role_id = rp.role_id
            JOIN memberships m ON m.tenant_id = mr.tenant_id AND m.id = mr.membership_id WHERE m.tenant_id = ? AND m.user_id = ? AND rp.permission = 'activity.assign'", [$t, $cons]);
        [$st] = $api->call('POST', '/api/v1/tasks', ['subject' => 'Für Kollegen', 'assignee_user_id' => $other]);
        T::eq($assign ? 201 : 403, $st, 'Zuweisen nach Rolle');
    },

    'Agenten-API: Nur-lesen, Löschrecht, Idempotency-Key gegen Dubletten' => function () {
        extract(agent_setup());
        $ro = $env->api(agent_key($env, 'chef@alpha.de', 'alpha', 'read', true, 'Leser'));
        [$st, $me] = $ro->call('GET', '/api/v1/me');
        T::eq(false, $me['key']['can_write'], 'nur lesen');
        T::eq(false, $me['key']['can_delete'], 'Löschen ohne Schreibrecht nie');
        [$st] = $ro->call('POST', '/api/v1/leads', ['title' => 'Nein']);
        T::eq(403, $st, 'Nur-lesen-Schlüssel legt nichts an');
        [$st] = $ro->call('GET', '/api/v1/leads');
        T::eq(200, $st, 'lesen erlaubt');
        $rw = $env->api(agent_key($env, 'chef@alpha.de', 'alpha', 'write', false, 'Schreiber'));
        $h = ['idempotency-key' => 'lauf-42-lead-anlegen'];
        [$st1, $a] = $rw->call('POST', '/api/v1/leads', ['title' => 'Einmalig'], $h);
        [$st2, $b2] = $rw->call('POST', '/api/v1/leads', ['title' => 'Einmalig'], $h);
        T::eq(201, $st1, 'erste Anlage');
        T::eq(200, $st2, 'Wiederholung');
        T::eq(true, $b2['replayed'] ?? false, 'als Wiederholung gekennzeichnet');
        T::eq($a['record']['id'], $b2['record']['id'], 'gleicher Datensatz');
        T::eq(1, (int)$env->db->value("SELECT COUNT(*) FROM leads WHERE tenant_id = ? AND title = 'Einmalig'", [$t]), 'keine Dublette');
        [$st] = $rw->call('POST', '/api/v1/leads', ['title' => 'x'], ['idempotency-key' => 'kurz']);
        T::eq(422, $st, 'ungültiger Idempotency-Key');
        [$st] = $rw->call('DELETE', '/api/v1/leads/' . $a['record']['id']);
        T::eq(403, $st, 'Löschen ohne Löschrecht abgelehnt');
        $del = $env->api(agent_key($env, 'chef@alpha.de', 'alpha', 'write', true, 'Aufräumer'));
        [$st] = $del->call('DELETE', '/api/v1/leads/' . $a['record']['id']);
        T::eq(200, $st, 'Löschen mit Löschrecht');
        T::ok($env->db->value('SELECT deleted_at FROM leads WHERE uuid = ?', [$a['record']['id']]) !== null, 'weich gelöscht');
        [$st] = $del->call('GET', '/api/v1/leads/' . $a['record']['id']);
        T::eq(404, $st, 'gelöscht nicht mehr abrufbar');
    },

    'Agenten-Schlüssel: Eingaben geprüft, höchstens 10 aktive je Person, nur eigene Liste' => function () {
        extract(agent_setup());
        $br = $env->browser();
        $br->login('berater@alpha.de');
        $br->post('/t/alpha/devices/agent-key', ['name' => '', 'days' => '90', 'access' => 'write']);
        $br->post('/t/alpha/devices/agent-key', ['name' => 'X', 'days' => '9999', 'access' => 'write']);
        $br->post('/t/alpha/devices/agent-key', ['name' => 'X', 'days' => '90', 'access' => 'admin']);
        T::eq(0, (int)$env->db->value("SELECT COUNT(*) FROM api_tokens WHERE kind = 'agent'"), 'ungültige Eingaben abgelehnt');
        for ($i = 0; $i < 11; $i++) {
            $br->post('/t/alpha/devices/agent-key', ['name' => "Agent $i", 'days' => '30', 'access' => 'read']);
        }
        T::eq(10, (int)$env->db->value("SELECT COUNT(*) FROM api_tokens WHERE kind = 'agent'"), 'Obergrenze 10');
        $br2 = $env->browser();
        $br2->login('fremdteam@alpha.de');
        T::notContains('Agent 3', $br2->get('/t/alpha/devices')->body, 'fremde Schlüssel unsichtbar');
        T::eq(419, $br2->post('/t/alpha/devices/agent-key', ['name' => 'ohne', 'days' => '30', 'access' => 'read'], false)->status, 'CSRF geprüft');
    },
];
