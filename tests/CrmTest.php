<?php
declare(strict_types=1);

function crm_setup(): array
{
    $env = new Env();
    $t = $env->tenant('Alpha', 'alpha');
    $admin = $env->user('chef@alpha.de');
    $cons = $env->user('berater@alpha.de');
    $cons2 = $env->user('kollege@alpha.de');
    $other = $env->user('fremdteam@alpha.de');
    $reader = $env->user('leser@alpha.de');
    $env->member($t, $admin, 'admin');
    $env->member($t, $cons, 'consultant', 'Vertrieb');
    $env->member($t, $cons2, 'consultant', 'Vertrieb');
    $env->member($t, $other, 'consultant', 'Projekte');
    $env->member($t, $reader, 'reader', null);
    return compact('env', 't', 'admin', 'cons', 'cons2', 'other', 'reader');
}

return [
    'CRM: Lead erfassen → qualifizieren → überführen (idempotent)' => function () {
        extract(crm_setup());
        $br = $env->browser();
        $br->login('berater@alpha.de');
        $r = $br->post('/t/alpha/leads', ['title' => 'Prozessberatung Nordwerk', 'company_name' => 'Nordwerk AG', 'contact_name' => 'Eva Nord',
            'email' => 'eva@nordwerk.de', 'next_action' => 'Anrufen', 'next_action_at' => '2026-12-01T10:00']);
        T::eq(303, $r->status, 'Lead angelegt');
        $id = (int)$env->db->value('SELECT id FROM leads WHERE title = ?', ['Prozessberatung Nordwerk']);
        T::eq('2026-12-01 09:00:00', $env->db->value('SELECT next_action_at FROM leads WHERE id = ?', [$id]), 'Zeit in UTC gespeichert (Berlin −1h)');
        T::eq($cons, (int)$env->db->value('SELECT owner_user_id FROM leads WHERE id = ?', [$id]), 'Ersteller ist verantwortlich');
        T::eq(422, $br->post("/t/alpha/leads/$id/convert")->status, 'nicht qualifiziert → keine Überführung');
        T::eq(422, $br->post("/t/alpha/leads/$id/status", ['status' => 'converted'])->status, 'converted nicht direkt setzbar');
        T::eq(303, $br->post("/t/alpha/leads/$id/status", ['status' => 'qualified'])->status, 'qualifiziert');
        $r = $br->post("/t/alpha/leads/$id/convert");
        T::eq(303, $r->status, 'überführt');
        $opp = (int)$env->db->value('SELECT converted_opportunity_id FROM leads WHERE id = ?', [$id]);
        T::ok($opp > 0, 'Chance verknüpft');
        $r2 = $br->post("/t/alpha/leads/$id/convert");
        T::eq("/t/alpha/opportunities/$opp", $r2->headers['Location'], 'zweiter Aufruf liefert dieselbe Chance');
        T::eq(1, (int)$env->db->value('SELECT COUNT(*) FROM opportunities'), 'keine Duplikate');
        T::eq(1, (int)$env->db->value("SELECT COUNT(*) FROM companies WHERE name = 'Nordwerk AG'"), 'Unternehmen angelegt');
        T::eq(1, (int)$env->db->value("SELECT COUNT(*) FROM contacts WHERE last_name = 'Nord' AND first_name = 'Eva'"), 'Kontakt angelegt');
        T::contains('Lead in Verkaufschance überführt', $br->get("/t/alpha/opportunities/$opp")->body, 'Historie sichtbar');
    },
    'CRM: Sichtbereiche Team/eigene und Ändern nur eigener Datensätze' => function () {
        extract(crm_setup());
        $vertrieb = $env->teamId($t, 'Vertrieb');
        $projekte = $env->teamId($t, 'Projekte');
        $own = $env->lead($t, 'Eigener Lead', $cons, $vertrieb);
        $mate = $env->lead($t, 'Lead vom Kollegen', $cons2, $vertrieb);
        $foreign = $env->lead($t, 'Lead anderes Team', $other, $projekte);
        $br = $env->browser();
        $br->login('berater@alpha.de');
        $list = $br->get('/t/alpha/leads')->body;
        T::contains('Eigener Lead', $list, 'eigener sichtbar');
        T::contains('Lead vom Kollegen', $list, 'Team sichtbar');
        T::notContains('Lead anderes Team', $list, 'fremdes Team unsichtbar');
        T::eq(404, $br->get("/t/alpha/leads/$foreign")->status, 'fremdes Team per ID 404');
        T::eq(200, $br->get("/t/alpha/leads/$own/edit")->status, 'eigenen bearbeiten');
        T::eq(403, $br->get("/t/alpha/leads/$mate/edit")->status, 'Kollegen-Lead nur lesen');
        T::eq(403, $br->post("/t/alpha/leads/$mate", ['title' => 'x', 'version' => '1'])->status, 'Kollegen-Lead nicht änderbar');
        // explizite Freigabe
        $mid = (int)$env->db->value('SELECT id FROM memberships WHERE tenant_id = ? AND user_id = ?', [$t, $cons]);
        $env->db->insert('record_shares', ['tenant_id' => $t, 'resource' => 'lead', 'record_id' => $foreign, 'membership_id' => $mid, 'created_at' => utc_now()]);
        T::eq(200, $br->get("/t/alpha/leads/$foreign")->status, 'nach Freigabe lesbar');
        T::eq(200, $br->get("/t/alpha/leads/$foreign/edit")->status, 'nach Freigabe änderbar (Rolle hat update)');
    },
    'CRM: Leserolle darf nicht schreiben, Zuständigkeit nur mit assign-Recht' => function () {
        extract(crm_setup());
        $br = $env->browser();
        $br->login('leser@alpha.de');
        T::eq(200, $br->get('/t/alpha/leads')->status, 'Lesen erlaubt');
        T::eq(403, $br->get('/t/alpha/leads/new')->status, 'kein Erfassen');
        T::eq(403, $br->post('/t/alpha/leads', ['title' => 'x'])->status, 'kein Speichern');
        $b2 = $env->browser();
        $b2->login('berater@alpha.de');
        // Beratung hat assign=own: eigene neue Datensätze an Mitglieder übergeben ist erlaubt, Nicht-Mitglieder nicht
        $b2->post('/t/alpha/leads', ['title' => 'Übergeben', 'owner_user_id' => (string)$cons2]);
        T::eq($cons2, (int)$env->db->value("SELECT owner_user_id FROM leads WHERE title = 'Übergeben'"), 'Übergabe an Teammitglied');
        $b4 = $env->browser();
        $b4->login('leser@alpha.de');
        T::eq(403, $b4->post('/t/alpha/leads', ['title' => 'Leser', 'owner_user_id' => (string)$admin])->status, 'Leser ohne create/assign');
        // Ohne assign-Recht wird owner_user_id ignoriert
        $env->db->run("DELETE FROM role_permissions WHERE permission = 'lead.assign' AND role_id = (SELECT id FROM roles WHERE tenant_id = ? AND role_key = 'consultant')", [$t]);
        $b2->post('/t/alpha/leads', ['title' => 'Untergeschoben', 'owner_user_id' => (string)$admin]);
        T::eq($cons, (int)$env->db->value("SELECT owner_user_id FROM leads WHERE title = 'Untergeschoben'"), 'ohne assign nur eigene Zuständigkeit');
        $b3 = $env->browser();
        $b3->login('chef@alpha.de');
        T::eq(422, $b3->post('/t/alpha/leads', ['title' => 'Fremdzuweisung', 'owner_user_id' => '999'])->status, 'nur Mitglieder zuweisbar');
    },
    'CRM: parallele Bearbeitung wird erkannt (optimistische Sperre)' => function () {
        extract(crm_setup());
        $id = $env->company($t, 'Konflikt GmbH', $admin);
        $a = $env->browser();
        $a->login('chef@alpha.de');
        T::eq(303, $a->post("/t/alpha/companies/$id", ['name' => 'Fassung A', 'version' => '1'])->status, 'erste Änderung');
        $r = $a->post("/t/alpha/companies/$id", ['name' => 'Fassung B', 'version' => '1']);
        T::eq(422, $r->status, 'veraltete Version abgelehnt');
        T::contains('zwischenzeitlich', $r->body, 'Konflikthinweis');
        T::eq('Fassung A', $env->db->value('SELECT name FROM companies WHERE id = ?', [$id]), 'keine verlorene Änderung');
    },
    'CRM: Phasenwechsel, Verlustgrund Pflicht, Kennzahlen' => function () {
        extract(crm_setup());
        $br = $env->browser();
        $br->login('chef@alpha.de');
        $stages = [];
        foreach ($env->db->all('SELECT id, name FROM pipeline_stages WHERE tenant_id = ?', [$t]) as $s) {
            $stages[$s['name']] = $s['id'];
        }
        T::eq(303, $br->post('/t/alpha/opportunities', ['title' => 'Großauftrag', 'amount' => '12.500,50', 'currency' => 'EUR', 'stage_id' => (string)$stages['Angebot']])->status, 'Chance angelegt');
        $id = (int)$env->db->value("SELECT id FROM opportunities WHERE title = 'Großauftrag'");
        T::eq(1250050, (int)$env->db->value('SELECT amount_cents FROM opportunities WHERE id = ?', [$id]), 'Betrag exakt in Cent');
        $br->post("/t/alpha/opportunities/$id/stage", ['stage_id' => (string)$stages['Verloren']]);
        T::ok((int)$env->db->value('SELECT stage_id FROM opportunities WHERE id = ?', [$id]) === (int)$stages['Angebot'], 'ohne Verlustgrund kein Verloren');
        $br->post("/t/alpha/opportunities/$id/stage", ['stage_id' => (string)$stages['Gewonnen']]);
        T::ok($env->db->value('SELECT won_at FROM opportunities WHERE id = ?', [$id]) !== null, 'won_at gesetzt');
        T::contains('12.500,50', $br->get('/t/alpha/opportunities?state=won')->body, 'Summe angezeigt');
        T::eq(422, $br->post('/t/alpha/opportunities', ['title' => 'Falsch', 'amount' => 'zwölf', 'stage_id' => (string)$stages['Angebot']])->status, 'ungültiger Betrag');
    },
    'CRM: Aufgaben planen, Startseite, erledigen' => function () {
        extract(crm_setup());
        $lead = $env->lead($t, 'Lead mit Aufgabe', $cons, $env->teamId($t, 'Vertrieb'));
        $br = $env->browser();
        $br->login('berater@alpha.de');
        $past = (new DateTimeImmutable('-2 days', new DateTimeZone('Europe/Berlin')))->format('Y-m-d\TH:i');
        T::eq(303, $br->post('/t/alpha/activities', ['type' => 'task', 'subject' => 'Rückruf überfällig', 'due_at' => $past, 'lead_id' => (string)$lead, 'back' => "/t/alpha/leads/$lead"])->status, 'Aufgabe geplant');
        T::eq(303, $br->post('/t/alpha/activities', ['type' => 'call', 'subject' => 'Erstgespräch geführt', 'lead_id' => (string)$lead])->status, 'Anruf dokumentiert');
        $home = $br->get('/t/alpha')->body;
        T::contains('Rückruf überfällig', $home, 'überfällige Aufgabe auf Startseite');
        $aid = (int)$env->db->value("SELECT id FROM activities WHERE subject = 'Rückruf überfällig'");
        T::eq(303, $br->post("/t/alpha/activities/$aid/done", ['back' => 'https://boese.example.com'])->status, 'erledigt');
        T::ok($env->db->value('SELECT done_at FROM activities WHERE id = ?', [$aid]) !== null, 'done_at gesetzt');
        T::eq('/t/alpha/tasks', $br->post("/t/alpha/activities/$aid/done", ['back' => '//boese.example.com'])->headers['Location'], 'kein offener Redirect');
        T::contains('Erstgespräch geführt', $br->get("/t/alpha/leads/$lead")->body, 'Verlauf zeigt Anruf');
    },
    'Admin: letzte Administration ist geschützt, Rechteänderung wirkt sofort' => function () {
        extract(crm_setup());
        $br = $env->browser();
        $br->login('chef@alpha.de');
        $mid = (int)$env->db->value('SELECT id FROM memberships WHERE tenant_id = ? AND user_id = ?', [$t, $admin]);
        $readerRole = (int)$env->db->value("SELECT id FROM roles WHERE tenant_id = ? AND role_key = 'reader'", [$t]);
        $r = $br->post("/t/alpha/admin/members/$mid", ['role_ids' => [(string)$readerRole], 'status' => 'active']);
        T::eq(422, $r->status, 'letzte Administration nicht entfernbar');
        T::eq(422, $br->post("/t/alpha/admin/members/$mid", ['role_ids' => [], 'status' => 'suspended'])->status, 'nicht sperrbar');
        T::eq(200, $br->get('/t/alpha/admin/members')->status, 'Admin weiter aktiv');
        // Berater zum Leser machen → sofort keine Schreibrechte
        $consMid = (int)$env->db->value('SELECT id FROM memberships WHERE tenant_id = ? AND user_id = ?', [$t, $cons]);
        $b2 = $env->browser();
        $b2->login('berater@alpha.de');
        T::eq(200, $b2->get('/t/alpha/leads/new')->status, 'vorher Erfassen erlaubt');
        T::eq(303, $br->post("/t/alpha/admin/members/$consMid", ['role_ids' => [(string)$readerRole], 'status' => 'active'])->status, 'Rolle geändert');
        T::eq(403, $b2->get('/t/alpha/leads/new')->status, 'nachher sofort verweigert');
        // fremde Rolle (anderer Mandant) nicht zuweisbar
        $b = $env->tenant('Beta', 'beta');
        $betaAdmin = (int)$env->db->value("SELECT id FROM roles WHERE tenant_id = ? AND role_key = 'admin'", [$b]);
        T::eq(422, $br->post("/t/alpha/admin/members/$consMid", ['role_ids' => [(string)$betaAdmin], 'status' => 'active'])->status, 'mandantenfremde Rolle abgelehnt');
    },
    'UI: Seiten rendern mit Leerzuständen und ohne Fehler' => function () {
        extract(crm_setup());
        $br = $env->browser();
        $br->login('chef@alpha.de');
        foreach (['/t/alpha', '/t/alpha/leads', '/t/alpha/leads/new', '/t/alpha/opportunities', '/t/alpha/pipeline', '/t/alpha/opportunities/new',
                  '/t/alpha/companies', '/t/alpha/companies/new', '/t/alpha/contacts', '/t/alpha/contacts/new', '/t/alpha/tasks', '/t/alpha/search?q=ab',
                  '/t/alpha/admin/members', '/t/alpha/quotes', '/t/alpha/orders', '/t/alpha/projects', '/t/alpha/projects?view=ending'] as $p) {
            $r = $br->get($p);
            T::eq(200, $r->status, "Seite $p");
            T::notContains('style="', $r->body, "keine Inline-Styles (CSP) auf $p");
        }
        T::contains('Erfassen Sie Ihren ersten Lead', $br->get('/t/alpha/leads')->body, 'Leerzustand Leads');
        T::eq(404, $br->get('/t/alpha/gibtsnicht')->status, 'unbekannte Seite');
        T::contains('<html lang="de">', $br->get('/t/alpha')->body, 'Sprache Deutsch');
    },
];
