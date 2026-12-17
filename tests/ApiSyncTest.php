<?php
declare(strict_types=1);

/** Client-Server: Geräte-Token, Erstabgleich, Deltas, Tombstones bei Rechteverlust, Push mit Idempotenz und Konflikten. */

function api_setup(): array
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
    $env->member($b, $admin, 'admin'); // eine Person in zwei Mandanten
    return compact('env', 't', 'b', 'admin', 'cons', 'other', 'beta');
}

return [
    'API: Anmeldung liefert Geräte-Token, Mandantenwahl bei mehreren Mitgliedschaften, falsches Passwort 401' => function () {
        extract(api_setup());
        $api = $env->api();
        [$st] = $api->login('chef@alpha.de', '', 'falsch-falsch-falsch');
        T::eq(401, $st, 'falsches Passwort');
        [$st, $body] = $api->login('chef@alpha.de');
        T::eq(409, $st, 'mehrere Mandanten → Auswahl nötig');
        T::eq(['alpha', 'beta'], array_column($body['tenants'], 'slug'), 'Mandantenliste');
        [$st, $body] = $api->login('chef@alpha.de', 'alpha');
        T::eq(201, $st, 'Token ausgestellt');
        T::ok(str_starts_with($body['token'], 'crm_'), 'Tokenformat');
        T::ok(!$env->db->value('SELECT 1 FROM api_tokens WHERE token_hash = ?', [$body['token']]), 'Token nur als Hash gespeichert');
        [$st, $me] = $api->call('GET', '/api/v1/me');
        T::eq(200, $st, 'me');
        T::eq('alpha', $me['tenant']['slug'], 'Token an Mandant gebunden');
        T::eq((string)$env->db->value("SELECT name FROM tenants WHERE slug = 'alpha'"), $me['tenant']['name'], 'Mandantenname, nicht Personenname');
        T::eq('tenant', $me['permissions']['case.read'] ?? null, 'Rechte geliefert');
        [$st] = $env->api('crm_ungueltigesTokenXXXXXXXXXXXXXXXX')->call('GET', '/api/v1/me');
        T::eq(401, $st, 'ungültiges Token');
        [$st] = $api->call('DELETE', '/api/v1/auth/token');
        T::eq(200, $st, 'abmelden');
        [$st] = $api->call('GET', '/api/v1/me');
        T::eq(401, $st, 'widerrufenes Token');
    },

    'Sync: Erstabgleich nur sichtbare Datensätze, keine fremden Mandanten; Delta nach Änderung im Web' => function () {
        extract(api_setup());
        $vt = $env->teamId($t, 'Vertrieb');
        $own = $env->company($t, 'Eigene GmbH', $cons, $vt);
        $foreign = $env->company($t, 'Projektteam AG', $other, $env->teamId($t, 'Projekte'));
        $betaCo = $env->company($b, 'Beta Geheim', $beta, null);
        $api = $env->api();
        $api->login('berater@alpha.de', 'alpha');
        $s = $api->syncAll();
        $names = array_map(fn($r) => $r['data']['name'] ?? null, array_filter($s['records'], fn($r) => $r['resource'] === 'company'));
        T::ok(in_array('Eigene GmbH', $names, true), 'eigenes Unternehmen');
        T::ok(!in_array('Projektteam AG', $names, true), 'fremdes Team unsichtbar');
        T::ok(!in_array('Beta Geheim', $names, true), 'fremder Mandant unsichtbar');
        T::ok(!empty($env->db->value('SELECT uuid FROM companies WHERE id = ?', [$own])), 'UUID vergeben');
        // Änderung über die Web-Oberfläche → erscheint im Delta
        $br = $env->browser();
        $br->login('berater@alpha.de');
        $v = (string)$env->db->value('SELECT version FROM companies WHERE id = ?', [$own]);
        T::eq(303, $br->post("/t/alpha/companies/$own", ['name' => 'Eigene GmbH & Co. KG', 'version' => $v])->status, 'Web-Änderung');
        [$st, $d] = $api->call('GET', '/api/v1/sync?cursor=' . $s['cursor']);
        T::eq('delta', $d['mode'], 'Delta-Modus');
        $chg = array_values(array_filter($d['changes'], fn($c) => $c['resource'] === 'company'));
        T::eq('Eigene GmbH & Co. KG', $chg[0]['data']['name'] ?? null, 'Web-Änderung im Delta');
        T::ok($d['cursor'] > $s['cursor'], 'Cursor rückt vor');
        // Zuständigkeit wechselt in fremdes Team → Tombstone
        $env->db->run('UPDATE companies SET owner_user_id = ?, team_id = ?, updated_at = ? WHERE id = ?', [$other, $env->teamId($t, 'Projekte'), utc_now(), $own]);
        [$st, $d2] = $api->call('GET', '/api/v1/sync?cursor=' . $d['cursor']);
        $tomb = array_values(array_filter($d2['changes'], fn($c) => $c['resource'] === 'company'));
        T::ok($tomb && $tomb[0]['deleted'] === true, 'nicht mehr sichtbar → Tombstone');
        T::notContains('Projektteam', json_encode($d2), 'keine Inhalte im Tombstone');
        // Änderung im fremden Mandanten erzeugt keinen Eintrag
        $env->db->run('UPDATE companies SET name = ?, updated_at = ? WHERE id = ?', ['Beta Neu', utc_now(), $betaCo]);
        [$st, $d3] = $api->call('GET', '/api/v1/sync?cursor=' . $d2['cursor']);
        T::eq([], $d3['changes'], 'kein Delta aus fremdem Mandanten');
    },

    'Sync-Push: Anlage offline (Client-UUID) idempotent, Verweise per UUID, Konflikt bei veralteter Version' => function () {
        extract(api_setup());
        $api = $env->api();
        $api->login('berater@alpha.de', 'alpha');
        $coId = uuid_v4();
        $ctId = uuid_v4();
        $m1 = uuid_v4();
        $muts = [
            ['mutation_id' => $m1, 'resource' => 'company', 'op' => 'create', 'id' => $coId, 'data' => ['name' => 'Offline AG', 'city' => 'Kiel']],
            ['mutation_id' => uuid_v4(), 'resource' => 'contact', 'op' => 'create', 'id' => $ctId, 'data' => ['first_name' => 'Ole', 'last_name' => 'Offline', 'email' => 'OLE@offline.example.com', 'company_id' => $coId]],
        ];
        [$st, $r] = $api->call('POST', '/api/v1/sync', ['mutations' => $muts]);
        T::eq(200, $st, 'push');
        T::eq(['applied', 'applied'], array_column($r['results'], 'status'), 'beide angewendet');
        T::eq($coId, $r['results'][1]['record']['data']['company_id'], 'Verweis als UUID zurück');
        T::eq('ole@offline.example.com', $r['results'][1]['record']['data']['email'], 'E-Mail normalisiert');
        $cid = (int)$env->db->value('SELECT id FROM companies WHERE uuid = ?', [$coId]);
        T::eq($cid, (int)$env->db->value('SELECT company_id FROM contacts WHERE uuid = ?', [$ctId]), 'Verweis intern aufgelöst');
        // Wiederholung (Netzabbruch) → keine Dublette
        [$st, $r2] = $api->call('POST', '/api/v1/sync', ['mutations' => [$muts[0]]]);
        T::ok(!empty($r2['results'][0]['replayed']), 'Wiederholung erkannt');
        T::eq(1, (int)$env->db->value("SELECT COUNT(*) FROM companies WHERE name = 'Offline AG'"), 'keine Dublette');
        // Workflow „Neuer Kontakt“? – Kontakt erhält Owner = Person
        T::eq((int)$cons, (int)$env->db->value('SELECT owner_user_id FROM contacts WHERE uuid = ?', [$ctId]), 'Zuständigkeit = Person');
        // Konflikt: Web ändert, App schickt alte Version
        $env->db->run('UPDATE companies SET city = ?, version = version + 1 WHERE id = ?', ['Lübeck', $cid]);
        [$st, $r3] = $api->call('POST', '/api/v1/sync', ['mutations' => [['mutation_id' => uuid_v4(), 'resource' => 'company', 'op' => 'update', 'id' => $coId, 'base_version' => 1, 'data' => ['city' => 'Hamburg']]]]);
        T::eq('conflict', $r3['results'][0]['status'], 'Konflikt erkannt');
        T::eq('Lübeck', $r3['results'][0]['record']['data']['city'], 'Serverstand zurückgeliefert');
        T::eq('Lübeck', $env->db->value('SELECT city FROM companies WHERE id = ?', [$cid]), 'Server unverändert');
        // Auflösung „meine Version“: erneut mit aktueller Version senden
        [$st, $r4] = $api->call('POST', '/api/v1/sync', ['mutations' => [['mutation_id' => uuid_v4(), 'resource' => 'company', 'op' => 'update', 'id' => $coId, 'base_version' => 2, 'data' => ['city' => 'Hamburg']]]]);
        T::eq('applied', $r4['results'][0]['status'], 'nach Auflösung angewendet');
        T::eq(3, $r4['results'][0]['record']['version'], 'Version hochgezählt');
    },

    'Sync-Push: Rechte und Mandantengrenze – fremde UUIDs, Leserolle, unbekannte Felder' => function () {
        extract(api_setup());
        $betaCo = $env->company($b, 'Beta Geheim', $beta, null);
        $betaUuid = (string)$env->db->value('SELECT uuid FROM companies WHERE id = ?', [$betaCo]);
        $foreign = $env->company($t, 'Projektteam AG', $other, $env->teamId($t, 'Projekte'));
        $foreignUuid = (string)$env->db->value('SELECT uuid FROM companies WHERE id = ?', [$foreign]);
        $api = $env->api();
        $api->login('berater@alpha.de', 'alpha');
        $push = fn(array $m) => $api->call('POST', '/api/v1/sync', ['mutations' => [$m + ['mutation_id' => uuid_v4()]]])[1]['results'][0];
        T::eq('rejected', $push(['resource' => 'company', 'op' => 'update', 'id' => $betaUuid, 'data' => ['name' => 'X']])['status'], 'fremder Mandant');
        T::eq('Beta Geheim', $env->db->value('SELECT name FROM companies WHERE id = ?', [$betaCo]), 'Beta unverändert');
        T::eq('rejected', $push(['resource' => 'company', 'op' => 'update', 'id' => $foreignUuid, 'data' => ['name' => 'X']])['status'], 'fremdes Team (update own)');
        T::eq('rejected', $push(['resource' => 'contact', 'op' => 'create', 'id' => uuid_v4(), 'data' => ['last_name' => 'X', 'company_id' => $betaUuid]])['status'], 'Verweis in fremden Mandanten');
        $r = $push(['resource' => 'company', 'op' => 'create', 'id' => uuid_v4(), 'data' => ['name' => 'Feldtest', 'tenant_id' => 2, 'owner_user_id' => 1, 'version' => 99]]);
        T::eq('applied', $r['status'], 'unbekannte Felder ignoriert');
        T::eq((int)$t, (int)$env->db->value("SELECT tenant_id FROM companies WHERE name = 'Feldtest'"), 'tenant_id nicht überschreibbar');
        T::eq('rejected', $push(['resource' => 'quote', 'op' => 'create', 'id' => uuid_v4(), 'data' => []])['status'], 'Angebote nur lesend');
        T::eq('rejected', $push(['resource' => 'company', 'op' => 'delete', 'id' => $r['record']['id']])['status'], 'Löschen ohne Recht');
        T::eq('rejected', $push(['resource' => 'lead', 'op' => 'create', 'id' => uuid_v4(), 'data' => ['title' => 'L', 'status' => 'gibtsnicht']])['status'], 'Aufzählungswert geprüft');
    },

    'Sync-Push: Fachlogik – Chance gewinnen löst Workflow aus, Ticket-Status setzt Zeitstempel, Antwort setzt Erstreaktion' => function () {
        extract(api_setup());
        $api = $env->api();
        $api->login('chef@alpha.de', 'alpha');
        $push = fn(array $m) => $api->call('POST', '/api/v1/sync', ['mutations' => [$m + ['mutation_id' => uuid_v4()]]])[1]['results'][0];
        $oid = uuid_v4();
        $r = $push(['resource' => 'opportunity', 'op' => 'create', 'id' => $oid, 'data' => ['title' => 'App-Chance', 'amount_cents' => 1250000]]);
        T::eq('applied', $r['status'], 'Chance angelegt (Standardphase)');
        $won = (int)$env->db->value("SELECT id FROM pipeline_stages WHERE tenant_id = ? AND kind = 'won'", [$t]);
        $r = $push(['resource' => 'opportunity', 'op' => 'update', 'id' => $oid, 'base_version' => $r['record']['version'], 'data' => ['stage_id' => $won]]);
        T::eq('applied', $r['status'], 'gewonnen');
        T::eq(100, $r['record']['data']['probability'], 'Wahrscheinlichkeit aus Phase');
        T::ok($r['record']['data']['won_at'] !== null, 'won_at gesetzt');
        T::eq(1, (int)$env->db->value("SELECT COUNT(*) FROM activities WHERE tenant_id = ? AND subject LIKE 'Projektübergabe vorbereiten%'", [$t]), 'Standard-Workflow „Chance gewonnen“ lief');
        $cid = uuid_v4();
        $r = $push(['resource' => 'case', 'op' => 'create', 'id' => $cid, 'data' => ['subject' => 'Drucker defekt', 'priority' => 'urgent', 'requester_email' => 'kunde@example.com']]);
        T::eq('applied', $r['status'], 'Ticket angelegt');
        T::ok(preg_match('/^T-\d{4}-001$/', $r['record']['data']['number']) === 1, 'Ticketnummer');
        T::ok($r['record']['data']['resolution_due_at'] !== null, 'SLA-Frist gesetzt');
        $r = $push(['resource' => 'case_message', 'op' => 'create', 'id' => uuid_v4(), 'data' => ['case_id' => $cid, 'direction' => 'out', 'body' => 'Wir kümmern uns.']]);
        T::eq('applied', $r['status'], 'Antwort');
        $case = $env->db->one('SELECT * FROM cases WHERE uuid = ?', [$cid]);
        T::ok($case['first_responded_at'] !== null, 'Erstreaktion festgehalten');
        T::eq('pending', $case['status'], 'wartet auf Kunde');
        T::eq(1, (int)$env->db->value("SELECT COUNT(*) FROM outbound_messages WHERE case_id = ? AND status = 'queued'", [$case['id']]), 'Antwortmail in Warteschlange');
        $r = $push(['resource' => 'case', 'op' => 'update', 'id' => $cid, 'base_version' => (int)$case['version'], 'data' => ['status' => 'resolved']]);
        T::eq('applied', $r['status'], 'gelöst');
        T::ok($r['record']['data']['resolved_at'] !== null, 'resolved_at');
        $r = $push(['resource' => 'case', 'op' => 'update', 'id' => $cid, 'data' => ['status' => 'new']]);
        T::eq('rejected', $r['status'], 'ungültiger Statuswechsel');
    },

    'REST: Liste mit Suche, Einzelabruf, PATCH mit If-Match, Berichte nur mit Recht' => function () {
        extract(api_setup());
        $env->company($t, 'Suchbar GmbH', $cons, $env->teamId($t, 'Vertrieb'));
        $api = $env->api();
        $api->login('berater@alpha.de', 'alpha');
        [$st, $l] = $api->call('GET', '/api/v1/companies?q=suchbar');
        T::eq(1, count($l['items']), 'Treffer');
        $u = $l['items'][0]['id'];
        [$st, $one] = $api->call('GET', "/api/v1/companies/$u");
        T::eq('Suchbar GmbH', $one['data']['name'], 'Einzelabruf');
        [$st, $p] = $api->call('PATCH', "/api/v1/companies/$u", ['industry' => 'IT'], ['if-match' => '"' . $one['version'] . '"']);
        T::eq(200, $st, 'PATCH');
        [$st] = $api->call('PATCH', "/api/v1/companies/$u", ['industry' => 'Handel'], ['if-match' => '"' . $one['version'] . '"']);
        T::eq(409, $st, 'If-Match veraltet');
        [$st, $rep] = $api->call('GET', '/api/v1/reports/sales');
        T::eq(200, $st, 'Bericht');
        T::ok(array_key_exists('win_rate', $rep), 'Kennzahlen');
        [$st] = $api->call('GET', '/api/v1/reports/unbekannt');
        T::eq(404, $st, 'unbekannter Bericht');
        [$st] = $api->call('GET', '/api/v1/gibtsnicht');
        T::eq(404, $st, 'unbekannte Ressource');
    },

    'App: Verlauf (Aktivitäten mit lead_id) und Dateien eines Leads nur im Sichtbereich' => function () {
        extract(api_setup());
        $vt = $env->teamId($t, 'Vertrieb');
        $lead = $env->lead($t, 'Anfrage Ahoi', $cons, $vt);
        $hidden = $env->lead($t, 'Fremdes Team', $other, $env->teamId($t, 'Projekte'));
        $br = $env->browser();
        $br->login('berater@alpha.de');
        T::eq(303, $br->post("/t/alpha/leads/$lead/status", ['status' => 'contacted'])->status, 'Status geändert (Verlaufseintrag)');
        T::eq(303, $br->upload('/t/alpha/files', ['resource' => 'lead', 'record_id' => (string)$lead], 'file', 'Angebot Entwurf.pdf', "%PDF-1.4 inhalt")->status, 'Datei am Lead');
        $fid = (int)$env->db->value('SELECT id FROM attachments WHERE tenant_id = ? AND record_id = ?', [$t, $lead]);
        $api = $env->api();
        $api->login('berater@alpha.de', 'alpha');
        $s = $api->syncAll();
        $uuid = (string)$env->db->value('SELECT uuid FROM leads WHERE id = ?', [$lead]);
        $hist = array_filter($s['records'], fn($r) => $r['resource'] === 'activity' && ($r['data']['lead_id'] ?? null) === $uuid);
        T::ok(count($hist) >= 1, 'Verlaufseintrag des Leads im Abgleich (lead_id als UUID)');
        [$st, $f] = $api->call('GET', "/api/v1/records/lead/$uuid/files");
        T::eq(200, $st, 'Dateiliste');
        T::eq('Angebot Entwurf.pdf', $f['items'][0]['filename'] ?? null, 'Dateiname');
        T::eq(true, $f['can_upload'], 'Bearbeitungsrecht gemeldet');
        [$st, $raw] = $api->call('GET', "/api/v1/files/$fid");
        T::eq(200, $st, 'Download');
        T::eq("%PDF-1.4 inhalt", $raw['_raw'] ?? null, 'Inhalt');
        // Sichtbereich und Mandant
        $hu = uuid_v4();
        $env->db->run('UPDATE leads SET uuid = ? WHERE id = ?', [$hu, $hidden]);
        [$st] = $api->call('GET', "/api/v1/records/lead/$hu/files");
        T::eq(404, $st, 'fremdes Team → 404');
        [$st] = $api->call('GET', "/api/v1/records/user/$uuid/files");
        T::eq(404, $st, 'unbekannte Ressource → 404');
        $o = $env->api();
        $o->login('fremdteam@alpha.de', 'alpha');
        [$st] = $o->call('GET', "/api/v1/files/$fid");
        T::eq(404, $st, 'Datei am unsichtbaren Lead → 404');
        $bApi = $env->api();
        $bApi->login('chef@beta.de', 'beta');
        [$st] = $bApi->call('GET', "/api/v1/files/$fid");
        T::eq(404, $st, 'fremder Mandant → 404');
        [$st] = $bApi->call('GET', "/api/v1/records/lead/$uuid/files");
        T::eq(404, $st, 'fremder Mandant, Liste → 404');
    },
];
