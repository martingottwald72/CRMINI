<?php
declare(strict_types=1);

use App\Crm\Duplicates;
use App\Marketing\Consent;
use App\Marketing\Forms;
use App\Service\Inbound;

/** Lückenschluss nach der unabhängigen Fachabnahme (docs/pruefberichte/2026-12-16-fachabnahme-unabhaengig.md). */

function lk_setup(): array
{
    $env = new Env();
    $t = $env->tenant('Alpha', 'alpha');
    $b = $env->tenant('Beta', 'beta');
    $admin = $env->user('chef@alpha.de');
    $cons = $env->user('berater@alpha.de');
    $other = $env->user('fremd@alpha.de');
    $svc = $env->user('service@alpha.de');
    $beta = $env->user('chef@beta.de');
    $env->member($t, $admin, 'admin');
    $env->member($t, $cons, 'consultant', 'Vertrieb');
    $env->member($t, $other, 'consultant', 'Projekte');
    $env->member($t, $svc, 'service', 'Service');
    $env->member($b, $beta, 'admin');
    return compact('env', 't', 'b', 'admin', 'cons', 'other', 'svc', 'beta');
}

function lk_contact(Env $env, int $tid, array $d): int
{
    $now = utc_now();
    return $env->db->insert('contacts', $d + ['tenant_id' => $tid, 'first_name' => 'X', 'last_name' => 'Y', 'created_at' => $now, 'updated_at' => $now]);
}

function lk_form(Env $env, int $tid, string $target = 'lead', int $doi = 0): array
{
    $now = utc_now();
    $id = $env->db->insert('web_forms', ['tenant_id' => $tid, 'name' => 'Kontakt', 'public_token' => bin2hex(random_bytes(16)), 'target' => $target,
        'double_opt_in' => $doi, 'consent_text' => 'Ja', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
    return $env->db->one('SELECT * FROM web_forms WHERE id = ?', [$id]);
}

return [
    'Einwilligung geht bei der Lead-Überführung auf den Kontakt über, vorhandener Kontakt wird verwendet' => function () {
        extract(lk_setup());
        $db = $env->db;
        $vt = $env->teamId($t, 'Vertrieb');
        $k = lk_contact($env, $t, ['email' => 'ida@kunde-ida.de', 'last_name' => 'Ida', 'owner_user_id' => $cons, 'team_id' => $vt]);
        $l = $env->lead($t, 'Anfrage Ida', $cons, $vt, 'qualified');
        $db->run("UPDATE leads SET email = 'IDA@kunde-ida.de', contact_name = 'Ida Neu' WHERE id = ?", [$l]);
        Consent::set($db, $t, null, $l, 'granted', 'Messe', null);
        $br = $env->browser();
        $br->login('berater@alpha.de');
        $br->post("/t/alpha/leads/$l/convert");
        T::eq($k, (int)$db->value('SELECT contact_id FROM leads WHERE id = ?', [$l]), 'vorhandener Kontakt verwendet');
        T::eq(1, (int)$db->value("SELECT COUNT(*) FROM contacts WHERE tenant_id = ? AND LOWER(email) = 'ida@kunde-ida.de'", [$t]), 'keine Dublette');
        T::eq('granted', $db->value('SELECT email_consent FROM contacts WHERE id = ?', [$k]), 'Einwilligung übernommen');
        T::contains('übernommen aus Lead', (string)$db->value('SELECT source FROM consent_log WHERE contact_id = ? ORDER BY id DESC LIMIT 1', [$k]), 'Nachweis protokolliert');
    },

    'Manueller Widerruf sperrt die Adresse auch für Dubletten und spätere Neuanlage' => function () {
        extract(lk_setup());
        $db = $env->db;
        $k = lk_contact($env, $t, ['email' => 'weg@kunde-weg.de', 'email_consent' => 'granted', 'owner_user_id' => $admin]);
        $br = $env->browser();
        $br->login('chef@alpha.de');
        $br->post("/t/alpha/contacts/$k/consent", ['status' => 'revoked', 'source' => '']);
        T::eq(1, (int)$db->value('SELECT COUNT(*) FROM suppressions WHERE tenant_id = ? AND email_hash = ?', [$t, hash('sha256', 'weg@kunde-weg.de')]), 'Sperrliste');
        $k2 = lk_contact($env, $t, ['email' => 'weg@kunde-weg.de', 'owner_user_id' => $admin]);
        T::ok(!Consent::set($db, $t, $k2, null, 'granted', 'Telefon', $admin), 'neue Erteilung ohne Double-Opt-In abgelehnt');
    },

    'Formular und E-Mail-Eingang legen bei bekannter Adresse keine Dubletten an' => function () {
        extract(lk_setup());
        $db = $env->db;
        $form = lk_form($env, $t);
        Forms::submit($db, $form, ['name' => 'Olaf', 'email' => 'olaf@kunde-olaf.de', 'consent' => '1', 'message' => 'Erste Anfrage']);
        Forms::submit($db, $form, ['name' => 'Olaf', 'email' => 'Olaf@kunde-olaf.de', 'consent' => '1', 'message' => 'Zweite Anfrage']);
        T::eq(1, (int)$db->value("SELECT COUNT(*) FROM leads WHERE tenant_id = ? AND LOWER(email) = 'olaf@kunde-olaf.de'", [$t]), 'ein Lead');
        $lead = (int)$db->value("SELECT id FROM leads WHERE tenant_id = ? AND LOWER(email) = 'olaf@kunde-olaf.de'", [$t]);
        T::contains('Zweite Anfrage', (string)$db->value('SELECT body FROM activities WHERE lead_id = ? ORDER BY id DESC LIMIT 1', [$lead]), 'zweite Anfrage als Notiz');
        $r = Inbound::handle($db, $t, 'olaf@kunde-olaf.de', 'vertrieb@alpha.de', 'Noch eine Frage', 'Was kostet das?', 'Olaf');
        if ($r['type'] !== 'case') {
            T::eq('lead_message', $r['type'], 'E-Mail an bestehenden Lead angehängt');
            T::eq(1, (int)$db->value("SELECT COUNT(*) FROM leads WHERE tenant_id = ? AND LOWER(email) = 'olaf@kunde-olaf.de'", [$t]), 'weiterhin ein Lead');
        }
        // bekannter Kontakt: neuer Lead wird mit dem Kontakt verknüpft
        $k = lk_contact($env, $t, ['email' => 'kai@kunde-kai.de', 'owner_user_id' => $cons]);
        Forms::submit($db, $form, ['name' => 'Kai', 'email' => 'kai@kunde-kai.de', 'consent' => '1']);
        T::eq($k, (int)$db->value("SELECT contact_id FROM leads WHERE tenant_id = ? AND email = 'kai@kunde-kai.de'", [$t]), 'Lead mit Kontakt verknüpft');
        T::eq('granted', $db->value('SELECT email_consent FROM contacts WHERE id = ?', [$k]), 'Einwilligung auch am Kontakt');
    },

    'Kontakte zusammenführen: Bezüge wandern, Widerruf bleibt, Dublette verschwindet' => function () {
        extract(lk_setup());
        $db = $env->db;
        $co = $env->company($t, 'Muster GmbH', $admin);
        $p = lk_contact($env, $t, ['email' => 'm@muster-gmbh.de', 'last_name' => 'Muster', 'email_consent' => 'granted', 'owner_user_id' => $admin]);
        $d = lk_contact($env, $t, ['email' => 'M@muster-gmbh.de', 'last_name' => 'Muster', 'phone' => '0431 123', 'company_id' => $co, 'email_consent' => 'revoked', 'owner_user_id' => $admin]);
        $case = App\Service\Cases::create($db, $t, $admin, ['subject' => 'Frage', 'contact_id' => $d, 'owner_user_id' => $admin]);
        $br = $env->browser();
        $br->login('berater@alpha.de');
        T::eq(403, $br->get('/t/alpha/duplicates?kind=contact')->status, 'ohne Zusammenführungsrecht verweigert');
        $br->login('chef@alpha.de');
        $page = $br->get('/t/alpha/duplicates?kind=contact');
        T::contains('m@muster-gmbh.de', $page->body, 'Dublette gefunden');
        $r = $br->post('/t/alpha/duplicates/merge', ['kind' => 'contact', 'primary_id' => (string)$p, 'ids' => [(string)$d]]);
        T::eq(303, $r->status, 'zusammengeführt');
        T::eq($p, (int)$db->value('SELECT contact_id FROM cases WHERE id = ?', [$case]), 'Ticket umgehängt');
        $row = $db->one('SELECT * FROM contacts WHERE id = ?', [$p]);
        T::eq('revoked', $row['email_consent'], 'Widerruf hat Vorrang');
        T::eq('0431 123', $row['phone'], 'leeres Feld ergänzt');
        T::eq($co, (int)$row['company_id'], 'Unternehmen ergänzt');
        $dup = $db->one('SELECT deleted_at, merged_into_id FROM contacts WHERE id = ?', [$d]);
        T::ok($dup['deleted_at'] !== null && (int)$dup['merged_into_id'] === $p, 'Dublette gelöscht mit Verweis');
        T::eq(404, $br->get("/t/alpha/contacts/$d")->status, 'Dublette nicht mehr erreichbar');
        // fremder Mandant
        $bk = lk_contact($env, $b, ['email' => 'm@muster-gmbh.de', 'owner_user_id' => $beta]);
        T::eq(404, $br->post('/t/alpha/duplicates/merge', ['kind' => 'contact', 'primary_id' => (string)$p, 'ids' => [(string)$bk]])->status, 'Kontakt aus anderem Mandanten: 404');
        T::eq(null, $db->value('SELECT deleted_at FROM contacts WHERE id = ?', [$bk]), 'fremder Kontakt unverändert');
    },

    'Unternehmen zusammenführen: Kontakte, Chancen und Verträge wandern mit' => function () {
        extract(lk_setup());
        $db = $env->db;
        $a = $env->company($t, 'Nordwind GmbH', $admin);
        $b2 = $env->company($t, 'Nordwind', $admin);
        $db->run("UPDATE companies SET customer_status = 'customer', city = 'Kiel' WHERE id = ?", [$b2]);
        $k = lk_contact($env, $t, ['company_id' => $b2, 'owner_user_id' => $admin]);
        $groups = Duplicates::candidates($db, 'company', ['x.tenant_id = ? AND x.deleted_at IS NULL', [$t]]);
        T::eq(1, count($groups), 'Namensdublette erkannt (Rechtsform ignoriert)');
        $br = $env->browser();
        $br->login('chef@alpha.de');
        $br->post('/t/alpha/duplicates/merge', ['kind' => 'company', 'primary_id' => (string)$a, 'ids' => [(string)$b2]]);
        T::eq($a, (int)$db->value('SELECT company_id FROM contacts WHERE id = ?', [$k]), 'Kontakt umgehängt');
        $row = $db->one('SELECT * FROM companies WHERE id = ?', [$a]);
        T::eq('customer', $row['customer_status'], 'Kundenstatus übernommen');
        T::eq('Kiel', $row['city'], 'Ort ergänzt');
    },
];
