<?php
declare(strict_types=1);

use App\Seed\StartTenants;

return [
    'Seed: zwei getrennte Startmandanten, Demo-Daten nur im Testmandanten' => function () {
        $env = new Env();
        $log = (new StartTenants($env->db, $env->cfg, $env->app->mailer))->run();
        $cons = (int)$env->db->value('SELECT id FROM tenants WHERE slug = ?', ['beratung']);
        $demo = $env->db->one('SELECT * FROM tenants WHERE slug = ?', ['tom-kyle-demo']);
        T::ok($cons > 0 && $demo, 'beide Mandanten angelegt');
        T::eq('Tom Kyle - der Fachmarkt für Piratenbedarf', $demo['name'], 'exakter Name des Testmandanten');
        T::eq(1, (int)$demo['is_demo'], 'als Testmandant gekennzeichnet');
        foreach (['companies', 'contacts', 'leads', 'opportunities', 'activities'] as $tbl) {
            T::eq(0, (int)$env->db->value("SELECT COUNT(*) FROM $tbl WHERE tenant_id = ?", [$cons]), "Beratungshaus ohne $tbl");
            T::ok((int)$env->db->value("SELECT COUNT(*) FROM $tbl WHERE tenant_id = ?", [$demo['id']]) > 0, "Demo hat $tbl");
        }
        T::eq(0, (int)$env->db->value("SELECT COUNT(*) FROM contacts WHERE email NOT LIKE '%@example.com'"), 'nur reservierte Beispieladressen');
        $kinds = array_column($env->db->all('SELECT DISTINCT s.kind FROM opportunities o JOIN pipeline_stages s ON s.id = o.stage_id WHERE o.tenant_id = ?', [$demo['id']]), 'kind');
        sort($kinds);
        T::eq(['lost', 'open', 'won'], $kinds, 'offene, gewonnene und verlorene Chancen');
        T::eq(2, count($env->mails()), 'zwei getrennte Einladungen versendet');
        T::contains('vom Mailserver angenommen', implode(' ', $log), 'Versandstatus protokolliert');
    },
    'Seed: Wiederholung ohne Duplikate, ohne Wiederherstellung, ohne erneuten Versand' => function () {
        $env = new Env();
        $seed = new StartTenants($env->db, $env->cfg, $env->app->mailer);
        $seed->run();
        $demo = (int)$env->db->value('SELECT id FROM tenants WHERE slug = ?', ['tom-kyle-demo']);
        $env->db->run('UPDATE companies SET name = ? WHERE tenant_id = ? AND name = ?', ['Segelmacherei Sturmvogel (bearbeitet)', $demo, 'Segelmacherei Sturmvogel']);
        $env->db->run("DELETE FROM activities WHERE tenant_id = ? AND subject LIKE 'Notiz:%'", [$demo]);
        $counts = fn() => array_map(fn($t) => (int)$env->db->value("SELECT COUNT(*) FROM $t"), ['tenants', 'companies', 'activities', 'invitations', 'roles']);
        $before = $counts();
        $log = $seed->run();
        T::eq($before, $counts(), 'keine neuen Datensätze');
        T::eq(1, (int)$env->db->value("SELECT COUNT(*) FROM companies WHERE name = 'Segelmacherei Sturmvogel (bearbeitet)'"), 'Bearbeitung bleibt erhalten');
        T::eq(0, (int)$env->db->value("SELECT COUNT(*) FROM activities WHERE subject LIKE 'Notiz:%'"), 'gelöschte Demo-Daten nicht wiederhergestellt');
        T::eq(2, count($env->mails()), 'keine weiteren Mails');
        T::contains('kein erneuter Versand', implode(' ', $log), 'Protokoll nennt Überspringen');
    },
    'Seed: Sperre gegen parallele Ausführung' => function () {
        $env = new Env();
        $env->db->insert('locks', ['name' => 'seed', 'acquired_at' => utc_now()]);
        $log = (new StartTenants($env->db, $env->cfg, $env->app->mailer))->run();
        T::contains('läuft bereits', implode(' ', $log), 'zweiter Lauf bricht ab');
        T::eq(0, (int)$env->db->value('SELECT COUNT(*) FROM tenants'), 'nichts angelegt');
    },
    'Einladung: zwei Einladungen an dieselbe Adresse, einmalig, korrekte Mandantenrolle' => function () {
        $env = new Env();
        (new StartTenants($env->db, $env->cfg, $env->app->mailer))->run();
        $t1 = $env->inviteToken('Mein Beratungshaus');
        $t2 = $env->inviteToken('Tom Kyle');
        T::ok($t1 !== $t2, 'getrennte Tokens');
        T::eq(0, (int)$env->db->value('SELECT COUNT(*) FROM invitations WHERE token_hash = ? OR token_hash = ?', [$t1, $t2]), 'Token nicht im Klartext gespeichert');

        $br = $env->browser();
        T::eq(200, $br->get("/invite/$t1")->status, 'GET zeigt Formular');
        T::eq(200, $br->get("/invite/$t1")->status, 'GET verbraucht nichts (Mail-Scanner)');
        T::eq('pending', $env->db->value('SELECT status FROM invitations WHERE token_hash = ?', [hash('sha256', $t1)]), 'nach GET noch offen');
        T::eq(422, $br->post("/invite/$t1", ['name' => 'Martin', 'password' => 'kurz', 'password_confirm' => 'kurz'])->status, 'zu kurzes Passwort');
        $r = $br->post("/invite/$t1", ['name' => 'Martin', 'password' => 'ein-langes-passwort', 'password_confirm' => 'ein-langes-passwort']);
        T::eq('/t/beratung', $r->headers['Location'] ?? '', 'Beitritt Beratungshaus');
        T::eq(410, $br->post("/invite/$t1", [])->status, 'zweite Einlösung abgelehnt');
        T::eq(410, $br->get("/invite/$t1")->status, 'Link danach ungültig');

        // Zweite Einladung mit demselben (angemeldeten) Konto
        $r = $br->post("/invite/$t2", []);
        T::eq('/t/tom-kyle-demo', $r->headers['Location'] ?? '', 'Beitritt Testmandant mit demselben Konto');
        $uid = (int)$env->db->value('SELECT id FROM users WHERE email = ?', [$env->cfg['start']['admin_email']]);
        T::eq(2, (int)$env->db->value("SELECT COUNT(*) FROM memberships WHERE user_id = ? AND status = 'active'", [$uid]), 'zwei Mitgliedschaften');
        T::eq(0, (int)$env->db->value('SELECT is_operator FROM users WHERE id = ?', [$uid]), 'keine Plattformrechte');
        $roles = $env->db->all('SELECT t.slug, r.role_key FROM membership_roles mr JOIN roles r ON r.id = mr.role_id JOIN tenants t ON t.id = mr.tenant_id JOIN memberships m ON m.id = mr.membership_id WHERE m.user_id = ? ORDER BY t.slug', [$uid]);
        T::eq([['slug' => 'beratung', 'role_key' => 'admin'], ['slug' => 'tom-kyle-demo', 'role_key' => 'admin']], $roles, 'je Mandant Administration');
        T::eq(200, $br->get('/t/tom-kyle-demo/admin/members')->status, 'Admin im Testmandanten');
        T::notContains('Sturmvogel', $br->get('/t/beratung/companies')->body, 'Demo-Daten nicht im Beratungshaus sichtbar');
        T::contains('Sturmvogel', $br->get('/t/tom-kyle-demo/companies')->body, 'Demo-Daten im Testmandanten sichtbar');
    },
    'Einladung: bestehendes Konto muss zur Adresse gehören' => function () {
        $env = new Env();
        $t = $env->tenant('Alpha', 'alpha');
        $env->member($t, $env->user('chef@alpha.de'), 'admin');
        $env->user('fremd@andere.de');
        $env->user('neu@alpha.de');
        $chef = $env->browser();
        $chef->login('chef@alpha.de');
        $roleId = (int)$env->db->value("SELECT id FROM roles WHERE tenant_id = ? AND role_key = 'consultant'", [$t]);
        T::eq(303, $chef->post('/t/alpha/admin/invitations', ['email' => 'neu@alpha.de', 'role_id' => (string)$roleId])->status, 'Einladung erstellt');
        $token = $env->inviteToken('Alpha');
        $other = $env->browser();
        $other->login('fremd@andere.de');
        T::eq(403, $other->post("/invite/$token", [])->status, 'fremdes angemeldetes Konto abgelehnt');
        $anon = $env->browser();
        T::eq(422, $anon->post("/invite/$token", ['password' => 'falsches-passwort-xx'])->status, 'bestehendes Konto braucht sein Passwort');
        T::eq(303, $anon->post("/invite/$token", ['password' => 'ein-langes-passwort'])->status, 'mit Passwort angenommen');
        T::eq('consultant', $env->db->value("SELECT r.role_key FROM membership_roles mr JOIN roles r ON r.id = mr.role_id JOIN memberships m ON m.id = mr.membership_id JOIN users u ON u.id = m.user_id WHERE u.email = 'neu@alpha.de'"), 'eingeladene Rolle vergeben');
    },
    'Einladung: Widerruf, Ablauf und Mail-Sperre für Beispieladressen' => function () {
        $env = new Env();
        $t = $env->tenant('Alpha', 'alpha');
        $svc = new App\Tenancy\Invitations($env->db, $env->cfg, $env->app->mailer);
        $rid = (int)$env->db->value("SELECT id FROM roles WHERE tenant_id = ? AND role_key = 'reader'", [$t]);
        $inv = $svc->create($t, 'leser@alpha.de', $rid, null);
        $svc->revoke($t, $inv['id'], null);
        T::eq(null, $svc->findValid($inv['token']), 'widerrufen = ungültig');
        $inv2 = $svc->create($t, 'leser@alpha.de', $rid, null);
        $env->db->run('UPDATE invitations SET expires_at = ? WHERE id = ?', ['2000-01-01 00:00:00', $inv2['id']]);
        T::eq(null, $svc->findValid($inv2['token']), 'abgelaufen = ungültig');
        $res = $env->app->mailer->send('pirat@example.com', 'Test', 'x');
        T::ok(!$res['accepted'], 'kein Versand an example.com');
    },
];
