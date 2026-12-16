<?php
declare(strict_types=1);

use App\Core\Mailer;
use App\Marketing\Campaigns;
use App\Ops\Tick;
use App\Sales\Contracts;
use App\Service\Cases;

/** Regressionstests zur zweiten unabhängigen Prüfung (Q1–Q8, docs/pruefberichte/2026-12-16-vollausbau.md). */

function rf2_setup(): array
{
    $env = new Env();
    $t = $env->tenant('Alpha', 'alpha');
    $admin = $env->user('chef@alpha.de');
    $cons = $env->user('berater@alpha.de');
    $other = $env->user('fremd@alpha.de');
    $mkt = $env->user('marketing@alpha.de');
    $svc = $env->user('service@alpha.de');
    $env->member($t, $admin, 'admin');
    $env->member($t, $cons, 'consultant', 'Vertrieb');
    $env->member($t, $other, 'consultant', 'Projekte');
    $env->member($t, $mkt, 'marketing', 'Marketing');
    $env->member($t, $svc, 'service', 'Service');
    $tick = fn() => Tick::run($env->db, new Mailer($env->cfg), $env->cfg);
    return compact('env', 't', 'admin', 'cons', 'other', 'mkt', 'svc', 'tick');
}

function rf2_contact(Env $env, int $tid, string $email, ?int $owner, ?int $team = null, ?int $company = null): int
{
    $now = utc_now();
    return $env->db->insert('contacts', ['tenant_id' => $tid, 'first_name' => 'X', 'last_name' => 'Y', 'email' => $email, 'email_consent' => 'granted',
        'owner_user_id' => $owner, 'team_id' => $team, 'company_id' => $company, 'created_at' => $now, 'updated_at' => $now]);
}

return [
    'Q1: Aufgaben per API nur mit activity.assign anderen Personen zuweisen' => function () {
        extract(rf2_setup());
        $api = $env->api();
        $api->login('marketing@alpha.de', 'alpha');
        [$st] = $api->call('POST', '/api/v1/activities', ['type' => 'task', 'subject' => 'Für Chef', 'assignee_user_id' => $admin]);
        T::eq(403, $st, 'Anlegen mit fremder Zuständigkeit verweigert');
        [$st, $r] = $api->call('POST', '/api/v1/activities', ['type' => 'task', 'subject' => 'Eigene']);
        T::eq(201, $st, 'eigene Aufgabe angelegt');
        $row = $env->db->one("SELECT id, uuid, assignee_user_id FROM activities WHERE subject = 'Eigene'");
        T::eq($mkt, (int)$row['assignee_user_id'], 'selbst zuständig');
        [$st] = $api->call('PATCH', '/api/v1/activities/' . $row['uuid'], ['assignee_user_id' => $svc]);
        T::eq(403, $st, 'Umhängen verweigert');
        T::eq($mkt, (int)$env->db->value('SELECT assignee_user_id FROM activities WHERE id = ?', [$row['id']]), 'Zuständigkeit unverändert');
        $boss = $env->api();
        $boss->login('chef@alpha.de', 'alpha');
        [$st] = $boss->call('POST', '/api/v1/activities', ['type' => 'task', 'subject' => 'Für Service', 'assignee_user_id' => $svc]);
        T::eq(201, $st, 'mit Zuweisungsrecht erlaubt');
    },

    'Q2: Kundenbericht zählt nur Tickets, Verträge und Bewertungen im Sichtbereich' => function () {
        extract(rf2_setup());
        $co = $env->company($t, 'Kunde GmbH', $mkt, $env->teamId($t, 'Marketing'));
        $env->db->run("UPDATE companies SET customer_status = 'customer' WHERE id = ?", [$co]);
        Cases::create($env->db, $t, $admin, ['subject' => 'Eskalation', 'priority' => 'urgent', 'company_id' => $co, 'owner_user_id' => $admin]);
        $mApi = $env->api();
        $mApi->login('marketing@alpha.de', 'alpha');
        [$st, $r] = $mApi->call('GET', '/api/v1/reports/customers');
        T::eq(200, $st, 'Bericht erreichbar');
        T::eq([], array_values(array_filter($r['at_risk'], fn($x) => (int)$x['id'] === $co)), 'ohne Ticket-Leserecht kein Gefährdungseintrag');
        $aApi = $env->api();
        $aApi->login('chef@alpha.de', 'alpha');
        [, $r] = $aApi->call('GET', '/api/v1/reports/customers');
        $hit = array_values(array_filter($r['at_risk'], fn($x) => (int)$x['id'] === $co));
        T::eq(1, (int)($hit[0]['urgent_cases'] ?? 0), 'mit Leserecht gezählt');
    },

    'Q3: Sichtverlust am Ticket entfernt auch die Ticketnachrichten vom Gerät' => function () {
        extract(rf2_setup());
        $cid = Cases::create($env->db, $t, $cons, ['subject' => 'Mein Ticket', 'owner_user_id' => $cons, 'team_id' => $env->teamId($t, 'Vertrieb')]);
        Cases::message($env->db, $t, $cid, 'note', $cons, 'Vertrauliche Notiz', null);
        $api = $env->api();
        $api->login('berater@alpha.de', 'alpha');
        $s1 = $api->syncAll(0);
        T::eq(1, count(array_filter($s1['records'], fn($c) => $c['resource'] === 'case_message' && !$c['deleted'])), 'Nachricht zunächst auf dem Gerät');
        $env->db->run('UPDATE cases SET owner_user_id = ?, team_id = ?, assignee_user_id = NULL, version = version + 1, updated_at = ? WHERE id = ?',
            [$other, $env->teamId($t, 'Projekte'), utc_now(), $cid]);
        $s2 = $api->syncAll($s1['cursor']);
        T::eq(1, count(array_filter($s2['records'], fn($c) => $c['resource'] === 'case' && $c['deleted'])), 'Ticket-Löschvermerk');
        T::eq(1, count(array_filter($s2['records'], fn($c) => $c['resource'] === 'case_message' && $c['deleted'])), 'Nachrichten-Löschvermerk');
    },

    'Q4: Teilnehmerstatus nur von Hand setzbare Werte und nur bei sichtbarer Person' => function () {
        extract(rf2_setup());
        $now = utc_now();
        $vt = $env->teamId($t, 'Vertrieb');
        $camp = $env->db->insert('campaigns', ['tenant_id' => $t, 'uuid' => uuid_v4(), 'name' => 'K', 'type' => 'email', 'status' => 'planned',
            'owner_user_id' => $cons, 'team_id' => $vt, 'currency' => 'EUR', 'created_at' => $now, 'updated_at' => $now]);
        $hidden = rf2_contact($env, $t, 'geheim@example.com', $other, $env->teamId($t, 'Projekte'));
        $mine = rf2_contact($env, $t, 'meins@example.com', $cons, $vt);
        Campaigns::enroll($env->db, $t, $camp, [$hidden, $mine], [], 'test');
        $mh = $env->db->one('SELECT id, uuid FROM campaign_members WHERE contact_id = ?', [$hidden]);
        $mm = $env->db->one('SELECT id, uuid FROM campaign_members WHERE contact_id = ?', [$mine]);
        $br = $env->browser();
        $br->login('berater@alpha.de');
        T::eq(404, $br->post("/t/alpha/campaigns/$camp/members/{$mh['id']}/status", ['status' => 'attended'])->status, 'Web: verborgener Teilnehmer 404');
        $api = $env->api();
        $api->login('berater@alpha.de', 'alpha');
        [$st] = $api->call('PATCH', '/api/v1/campaign-members/' . $mh['uuid'], ['status' => 'responded']);
        T::eq(404, $st, 'API: verborgener Teilnehmer 404');
        [$st] = $api->call('PATCH', '/api/v1/campaign-members/' . $mm['uuid'], ['status' => 'converted']);
        T::eq(422, $st, 'API: „konvertiert“ nicht von Hand setzbar');
        [$st] = $api->call('PATCH', '/api/v1/campaign-members/' . $mm['uuid'], ['status' => 'responded']);
        T::eq(200, $st, 'API: Reaktion erfassen erlaubt');
        T::eq('planned', $env->db->value('SELECT status FROM campaign_members WHERE id = ?', [$mh['id']]), 'verborgener Teilnehmer unverändert');
    },

    'Q6: Manuelle Einwilligung bei abgemeldeter Adresse meldet die Ablehnung' => function () {
        extract(rf2_setup());
        $k = rf2_contact($env, $t, 'ab@example.com', $admin);
        $env->db->run("UPDATE contacts SET email_consent = 'revoked' WHERE id = ?", [$k]);
        $env->db->insert('suppressions', ['tenant_id' => $t, 'email_hash' => hash('sha256', 'ab@example.com'), 'reason' => 'unsubscribe', 'created_at' => utc_now()]);
        $br = $env->browser();
        $br->login('chef@alpha.de');
        $br->post("/t/alpha/contacts/$k/consent", ['status' => 'granted', 'source' => 'Telefonat']);
        $page = $br->get("/t/alpha/contacts/$k")->body;
        T::notContains('Einwilligung erfasst', $page, 'keine Erfolgsmeldung');
        T::contains('abgemeldet', $page, 'Hinweis auf Abmeldung');
        T::eq('revoked', $env->db->value('SELECT email_consent FROM contacts WHERE id = ?', [$k]), 'Einwilligung nicht erteilt');
    },

    'Q7: Kündigung nach Ablauf der Frist wirkt erst zum nächsten Laufzeitende' => function () {
        extract(rf2_setup());
        $end = gmdate('Y-m-d', strtotime('+30 days'));
        $id = Contracts::create($env->db, $t, $admin, ['title' => 'Betreuung', 'start_date' => gmdate('Y-m-d', strtotime('-335 days')), 'end_date' => $end,
            'notice_period_days' => 90, 'auto_renew' => 1, 'renewal_term_months' => 12, 'value_cents' => 100000]);
        $br = $env->browser();
        $br->login('chef@alpha.de');
        $br->post("/t/alpha/contracts/$id/cancel", ['cancel_reason' => 'zu teuer', 'immediate' => '0']);
        $y = $env->db->one('SELECT status, end_date FROM contracts WHERE id = ?', [$id]);
        $next = (new DateTimeImmutable($end))->modify('+12 months')->format('Y-m-d');
        T::eq('notice_given', $y['status'], 'gekündigt');
        T::eq($next, $y['end_date'], 'endet zum nächsten Laufzeitende');
        Contracts::daily($env->db, gmdate('Y-m-d', strtotime('+31 days')));
        T::eq('notice_given', $env->db->value('SELECT status FROM contracts WHERE id = ?', [$id]), 'läuft nach altem Ende weiter');
        // Rechtzeitige Kündigung: Ende bleibt
        $end2 = gmdate('Y-m-d', strtotime('+200 days'));
        $id2 = Contracts::create($env->db, $t, $admin, ['title' => 'B2', 'start_date' => gmdate('Y-m-d', strtotime('-100 days')), 'end_date' => $end2,
            'notice_period_days' => 90, 'auto_renew' => 1, 'renewal_term_months' => 12, 'value_cents' => 1000]);
        $br->post("/t/alpha/contracts/$id2/cancel", ['cancel_reason' => 'Wechsel', 'immediate' => '0']);
        T::eq($end2, $env->db->value('SELECT end_date FROM contracts WHERE id = ?', [$id2]), 'fristgerecht: Ende unverändert');
    },

    'Q8: Pausierte Kampagne hält eingereihte Mails zurück, Abbruch verwirft sie' => function () {
        extract(rf2_setup());
        $now = utc_now();
        $tpl = $env->db->insert('message_templates', ['tenant_id' => $t, 'name' => 'T', 'subject' => 'Angebot', 'body' => 'Hallo {{first_name}}', 'created_at' => $now, 'updated_at' => $now]);
        $camp = $env->db->insert('campaigns', ['tenant_id' => $t, 'uuid' => uuid_v4(), 'name' => 'K', 'type' => 'email', 'status' => 'planned',
            'owner_user_id' => $admin, 'currency' => 'EUR', 'created_at' => $now, 'updated_at' => $now]);
        $env->db->insert('campaign_steps', ['tenant_id' => $t, 'campaign_id' => $camp, 'position' => 0, 'name' => 'Mail', 'type' => 'email',
            'config' => json_encode(['template_id' => $tpl]), 'created_at' => $now, 'updated_at' => $now]);
        $ids = [];
        for ($i = 0; $i < 150; $i++) {
            $ids[] = rf2_contact($env, $t, "p$i@beispielkunde.de", $admin);
        }
        Campaigns::enroll($env->db, $t, $camp, $ids, [], 'test');
        $br = $env->browser();
        $br->login('chef@alpha.de');
        $br->post("/t/alpha/campaigns/$camp/status", ['status' => 'active']);
        $sent = fn() => (int)$env->db->value("SELECT COUNT(*) FROM outbound_messages WHERE campaign_id = ? AND status = 'sent'", [$camp]);
        $tick();
        $first = $sent();
        T::ok($first > 0 && $first < 150, 'erster Lauf versendet einen Teil');
        $br->post("/t/alpha/campaigns/$camp/status", ['status' => 'paused']);
        $tick();
        T::eq($first, $sent(), 'pausiert: nichts weiter versendet');
        T::eq(150 - $first, (int)$env->db->value("SELECT COUNT(*) FROM outbound_messages WHERE campaign_id = ? AND status = 'queued'", [$camp]), 'Rest wartet');
        $br->post("/t/alpha/campaigns/$camp/status", ['status' => 'cancelled']);
        $tick();
        T::eq($first, $sent(), 'abgebrochen: nichts weiter versendet');
        T::eq(0, (int)$env->db->value("SELECT COUNT(*) FROM outbound_messages WHERE campaign_id = ? AND status = 'queued'", [$camp]), 'Warteschlange geleert');
    },
    'R2/R9: Wieder oder neu sichtbares Ticket bringt seine Nachrichten im Delta mit' => function () {
        extract(rf2_setup());
        $cid = Cases::create($env->db, $t, $other, ['subject' => 'Fremd', 'owner_user_id' => $other, 'team_id' => $env->teamId($t, 'Projekte')]);
        Cases::message($env->db, $t, $cid, 'note', $other, 'Verlauf', null);
        $api = $env->api();
        $api->login('berater@alpha.de', 'alpha');
        $s1 = $api->syncAll(0);
        T::eq(0, count(array_filter($s1['records'], fn($c) => $c['resource'] === 'case_message')), 'vorher nicht sichtbar');
        $env->db->run('UPDATE cases SET owner_user_id = ?, team_id = ?, version = version + 1, updated_at = ? WHERE id = ?', [$cons, $env->teamId($t, 'Vertrieb'), utc_now(), $cid]);
        $s2 = $api->syncAll($s1['cursor']);
        T::eq(1, count(array_filter($s2['records'], fn($c) => $c['resource'] === 'case_message' && !$c['deleted'])), 'Verlauf kommt mit dem übernommenen Ticket');
        $env->db->run('UPDATE cases SET owner_user_id = ?, team_id = ?, version = version + 1, updated_at = ? WHERE id = ?', [$other, $env->teamId($t, 'Projekte'), utc_now(), $cid]);
        $s3 = $api->syncAll($s2['cursor']);
        $env->db->run('UPDATE cases SET owner_user_id = ?, team_id = ?, version = version + 1, updated_at = ? WHERE id = ?', [$cons, $env->teamId($t, 'Vertrieb'), utc_now(), $cid]);
        $s4 = $api->syncAll($s3['cursor']);
        T::eq(1, count(array_filter($s4['records'], fn($c) => $c['resource'] === 'case_message' && !$c['deleted'])), 'nach Rückgabe wieder da');
    },

    'R4: Gelöschte Kampagne versendet keine eingereihten Werbe-Mails' => function () {
        extract(rf2_setup());
        $now = utc_now();
        $camp = $env->db->insert('campaigns', ['tenant_id' => $t, 'uuid' => uuid_v4(), 'name' => 'K', 'type' => 'email', 'status' => 'active',
            'owner_user_id' => $admin, 'currency' => 'EUR', 'created_at' => $now, 'updated_at' => $now]);
        $k = rf2_contact($env, $t, 'r4@beispielkunde.de', $admin);
        App\Marketing\Messages::queueTemplate($env->db, $t, ['subject' => 'S', 'body' => 'B'], $env->db->one('SELECT id AS contact_id, first_name, last_name, email, email_consent, do_not_contact FROM contacts WHERE id = ?', [$k]),
            ['marketing' => true, 'campaign_id' => $camp]);
        $env->db->run('UPDATE outbound_messages SET campaign_id = ? WHERE campaign_id IS NULL', [$camp]);
        $api = $env->api();
        $api->login('chef@alpha.de', 'alpha');
        [$st] = $api->call('DELETE', '/api/v1/campaigns/' . $env->db->value('SELECT uuid FROM campaigns WHERE id = ?', [$camp]));
        T::eq(200, $st, 'gelöscht');
        $tick();
        T::eq(0, (int)$env->db->value("SELECT COUNT(*) FROM outbound_messages WHERE status IN ('sent','queued')"), 'nichts versendet, nichts wartet');
    },

    'R7: Verlängerung am Monatsende ohne Überlauf' => function () {
        T::eq('2027-02-28', Contracts::addMonths('2027-01-31', 1), '31.01. + 1 Monat');
        T::eq('2028-02-29', Contracts::addMonths('2028-01-31', 1), 'Schaltjahr');
        T::eq('2028-01-31', Contracts::addMonths('2027-01-31', 12), '12 Monate');
    },
    'Apple 5.1.1(i): Öffentliche Datenschutzseite ohne Anmeldung' => function () {
        $env = new Env();
        $r = $env->browser()->get('/datenschutz');
        T::eq(200, $r->status, 'erreichbar');
        T::contains('kein Tracking', $r->body, 'App-Angaben enthalten');
    },
    'T3: Vertragslaufzeit und Kündigungsfrist per API begrenzt' => function () {
        extract(rf2_setup());
        $api = $env->api();
        $api->login('chef@alpha.de', 'alpha');
        [$st] = $api->call('POST', '/api/v1/contracts', ['title' => 'V', 'start_date' => gmdate('Y-m-d'), 'end_date' => gmdate('Y-m-d', strtotime('+1 year')), 'value_cents' => 100]);
        T::eq(201, $st, 'angelegt');
        $uuid = $env->db->value("SELECT uuid FROM contracts WHERE title = 'V'");
        foreach ([0, -3, 500] as $v) {
            [$st] = $api->call('PATCH', "/api/v1/contracts/$uuid", ['renewal_term_months' => $v]);
            T::eq(422, $st, "Laufzeit $v abgelehnt");
        }
        [$st] = $api->call('PATCH', "/api/v1/contracts/$uuid", ['notice_period_days' => 9999]);
        T::eq(422, $st, 'Frist zu lang abgelehnt');
        [$st] = $api->call('PATCH', "/api/v1/contracts/$uuid", ['renewal_term_months' => 24]);
        T::eq(200, $st, 'gültiger Wert erlaubt');
    },
];
