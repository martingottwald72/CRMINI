<?php
declare(strict_types=1);

use App\Ops\Tick;
use App\Core\Mailer;

/** Vollausbau: Kampagne → Lead → Abschluss → Kundenpflege; Service; Workflows; Isolation. */

function ms_setup(): array
{
    $env = new Env();
    $t = $env->tenant('Alpha', 'alpha');
    $b = $env->tenant('Beta', 'beta');
    $admin = $env->user('chef@alpha.de');
    $mkt = $env->user('marketing@alpha.de');
    $svc = $env->user('service@alpha.de');
    $cons = $env->user('berater@alpha.de');
    $reader = $env->user('leser@alpha.de');
    $beta = $env->user('chef@beta.de');
    $env->member($t, $admin, 'admin');
    $env->member($t, $mkt, 'marketing', 'Marketing');
    $env->member($t, $svc, 'service', 'Service');
    $env->member($t, $cons, 'consultant', 'Vertrieb');
    $env->member($t, $reader, 'reader', null);
    $env->member($b, $beta, 'admin');
    $tick = fn() => Tick::run($env->db, new Mailer($env->cfg), $env->cfg);
    return compact('env', 't', 'b', 'admin', 'mkt', 'svc', 'cons', 'reader', 'beta', 'tick');
}

/** Anfragekontext einer Person im Mandanten alpha (für Berichte ohne HTTP). */
function ms_ctx(Env $env, string $email, string $slug = 'alpha'): App\Core\Ctx
{
    $c = new App\Core\Ctx($env->app, new App\Core\Request('GET', '/'), App\Core\Session::memory());
    $u = $env->db->one('SELECT * FROM users WHERE email = ?', [$email]);
    $tn = $env->db->one('SELECT t.*, m.id AS membership_id FROM tenants t JOIN memberships m ON m.tenant_id = t.id AND m.user_id = ? WHERE t.slug = ?', [$u['id'], $slug]);
    $c->user = $u;
    $c->tenant = $tn;
    $c->authz = new App\Authz\Authorizer($env->db, (int)$tn['id'], (int)$u['id'], (int)$tn['membership_id']);
    return $c;
}

function ms_contact(Env $env, int $tid, string $first, string $last, string $email, string $consent = 'unknown', ?int $companyId = null, string $city = 'Kiel'): int
{
    $now = utc_now();
    return $env->db->insert('contacts', ['tenant_id' => $tid, 'first_name' => $first, 'last_name' => $last, 'email' => $email, 'email_consent' => $consent,
        'company_id' => $companyId, 'city' => $city, 'created_at' => $now, 'updated_at' => $now]);
}

return [
    'Web: alle neuen Seiten erreichbar (Admin), Rechte greifen (Leserolle, Service, fremder Mandant)' => function () {
        extract(ms_setup());
        $br = $env->browser();
        $br->login('chef@alpha.de');
        foreach (['/campaigns', '/campaigns/new', '/segments', '/segments/new', '/templates', '/templates/new', '/forms', '/forms/new', '/import',
                  '/cases', '/cases/new', '/kb', '/kb/new', '/contracts', '/contracts/new', '/products', '/products/new', '/workflows', '/workflows/new',
                  '/reports?r=marketing', '/reports?r=sales', '/reports?r=service', '/reports?r=customers', '/reports?r=activities',
                  '/settings', '/notifications', '/devices', ''] as $p) {
            $r = $br->get('/t/alpha' . $p);
            T::eq(200, $r->status, "Seite $p");
            T::notContains('Fehler', mb_substr(strip_tags($r->body), 0, 300), "kein Fehler auf $p");
        }
        $wf = (int)$env->db->value('SELECT id FROM workflow_rules WHERE tenant_id = ? LIMIT 1', [$t]);
        T::eq(200, $br->get("/t/alpha/workflows/$wf")->status, 'Workflow-Editor');
        $rd = $env->browser();
        $rd->login('leser@alpha.de');
        T::eq(403, $rd->get('/t/alpha/segments')->status, 'Leserolle: keine Zielgruppen');
        T::eq(403, $rd->get('/t/alpha/workflows')->status, 'Leserolle: keine Workflows');
        T::eq(403, $rd->get('/t/alpha/import')->status, 'Leserolle: kein Import');
        T::eq(403, $rd->get('/t/alpha/settings')->status, 'Leserolle: keine Einstellungen');
        T::eq(403, $rd->get('/t/alpha/cases/new')->status, 'Leserolle: kein Ticket anlegen');
        $sv = $env->browser();
        $sv->login('service@alpha.de');
        T::eq(200, $sv->get('/t/alpha/cases')->status, 'Service: Tickets');
        T::eq(403, $sv->get('/t/alpha/campaigns')->status, 'Service: keine Kampagnen');
        T::eq(404, $br->get('/t/beta/campaigns')->status, 'fremder Mandant unsichtbar');
    },

    'Kampagne: Zielgruppe → Ablauf → Versand nur mit Einwilligung → Klick → Abmeldung → Verzweigung → Chance → ROI' => function () {
        extract(ms_setup());
        $co = $env->company($t, 'Nordlicht GmbH', $mkt, null);
        $anna = ms_contact($env, $t, 'Anna', 'Ahrens', 'anna@nordlicht-kiel.de', 'granted', $co);
        $bert = ms_contact($env, $t, 'Bert', 'Brandt', 'bert@nordlicht-kiel.de', 'granted', $co);
        $carl = ms_contact($env, $t, 'Carl', 'Claussen', 'carl@nordlicht-kiel.de', 'unknown', $co);
        ms_contact($env, $t, 'Dora', 'Dahl', 'dora@hamburg-firma.de', 'granted', null, 'Hamburg');
        $br = $env->browser();
        $br->login('marketing@alpha.de');
        $r = $br->post('/t/alpha/segments', ['name' => 'Kiel', 'entity' => 'contact', 'match_mode' => 'all', 'rules' => [['field' => 'city', 'op' => 'eq', 'value' => 'kiel']]]);
        T::eq(303, $r->status, 'Segment gespeichert');
        $seg = (int)$env->db->value('SELECT id FROM segments WHERE tenant_id = ? AND name = ?', [$t, 'Kiel']);
        T::contains('3 Treffer', $br->get("/t/alpha/segments/$seg")->body, 'Vorschau zählt 3 Kieler');
        $br->post('/t/alpha/templates', ['name' => 'Einladung', 'subject' => 'Hallo {{first_name}}', 'body' => "Guten Tag {{first_name}},\nAnmeldung: https://nordlicht-event.de/anmelden"]);
        $tpl = (int)$env->db->value("SELECT id FROM message_templates WHERE tenant_id = ? AND name = 'Einladung'", [$t]);
        T::eq(303, $br->post('/t/alpha/campaigns', ['name' => 'Frühjahrs-Event', 'type' => 'event', 'budget' => '1.000,00', 'actual_cost' => '800', 'expected_revenue' => '', 'segment_id' => (string)$seg])->status, 'Kampagne angelegt');
        $cid = (int)$env->db->value('SELECT id FROM campaigns WHERE tenant_id = ?', [$t]);
        T::eq(303, $br->post("/t/alpha/campaigns/$cid/status", ['status' => 'active'])->status, 'Start ohne Ablauf …');
        T::eq('planned', $env->db->value('SELECT status FROM campaigns WHERE id = ?', [$cid]), '… wird verhindert');
        $br->post("/t/alpha/campaigns/$cid/steps", ['type' => 'email', 'name' => 'Einladung', 'template_id' => (string)$tpl]);
        $br->post("/t/alpha/campaigns/$cid/steps", ['type' => 'wait', 'days' => '3']);
        $br->post("/t/alpha/campaigns/$cid/steps", ['type' => 'condition', 'if_status' => ['responded'], 'then' => 'continue', 'else' => 'stop']);
        $br->post("/t/alpha/campaigns/$cid/steps", ['type' => 'task', 'subject' => '{{name}} anrufen', 'due_days' => '1']);
        T::eq(4, (int)$env->db->value('SELECT COUNT(*) FROM campaign_steps WHERE campaign_id = ?', [$cid]), '4 Schritte');
        T::eq(303, $br->post("/t/alpha/campaigns/$cid/enroll", ['segment_id' => (string)$seg])->status, 'Teilnehmer aus Segment');
        T::eq(3, (int)$env->db->value('SELECT COUNT(*) FROM campaign_members WHERE campaign_id = ?', [$cid]), '3 Teilnehmer');
        $br->post("/t/alpha/campaigns/$cid/enroll", ['segment_id' => (string)$seg]);
        T::eq(3, (int)$env->db->value('SELECT COUNT(*) FROM campaign_members WHERE campaign_id = ?', [$cid]), 'keine Dubletten');
        $br->post("/t/alpha/campaigns/$cid/status", ['status' => 'active']);
        T::eq('active', $env->db->value('SELECT status FROM campaigns WHERE id = ?', [$cid]), 'aktiv');
        $tick();
        T::eq(2, (int)$env->db->value("SELECT COUNT(*) FROM outbound_messages WHERE campaign_id = ? AND status = 'sent'", [$cid]), 'nur 2 mit Einwilligung versendet');
        T::eq('keine Einwilligung für Werbung', $env->db->value("SELECT reason FROM outbound_messages WHERE campaign_id = ? AND to_email = 'carl@nordlicht-kiel.de'", [$cid]), 'Carl unterdrückt');
        $msg = $env->db->one("SELECT * FROM outbound_messages WHERE to_email = 'anna@nordlicht-kiel.de'");
        T::contains('Hallo Anna', $msg['subject'], 'Platzhalter ersetzt');
        T::contains('/u/' . $msg['token'], $msg['body'], 'Abmeldelink in Werbe-Mail');
        T::notContains('https://nordlicht-event.de', $msg['body'], 'Link über Zähllink');
        $mails = $env->mails();
        $mail = file_get_contents(end($mails));
        T::ok(!str_contains($mail, '{{base}}'), 'Basis-URL im Versand eingesetzt');
        // Klick → Status „geklickt“, Punkte
        $r = $env->browser()->get('/r/' . $msg['token'] . '/0');
        T::eq(302, $r->status, 'Weiterleitung');
        T::eq('https://nordlicht-event.de/anmelden', $r->headers['Location'], 'nur Ziel aus der Nachricht');
        T::eq(404, $env->browser()->get('/r/' . $msg['token'] . '/5')->status, 'kein offener Redirect');
        T::eq('clicked', $env->db->value('SELECT status FROM campaign_members WHERE campaign_id = ? AND contact_id = ?', [$cid, $anna]), 'geklickt');
        T::ok((int)$env->db->value('SELECT score FROM contacts WHERE id = ?', [$anna]) >= 5, 'Punkte für Klick');
        // Abmeldung (Bert)
        $bmsg = $env->db->one("SELECT * FROM outbound_messages WHERE to_email = 'bert@nordlicht-kiel.de'");
        $pub = $env->browser();
        T::eq(200, $pub->get('/u/' . $bmsg['token'])->status, 'Abmeldeseite (GET ändert nichts)');
        T::eq('granted', $env->db->value('SELECT email_consent FROM contacts WHERE id = ?', [$bert]), 'GET ohne Wirkung');
        T::eq(200, $pub->post('/u/' . $bmsg['token'])->status, 'Abmelden');
        T::eq('revoked', $env->db->value('SELECT email_consent FROM contacts WHERE id = ?', [$bert]), 'Einwilligung widerrufen');
        T::eq('unsubscribed', $env->db->value('SELECT status FROM campaign_members WHERE campaign_id = ? AND contact_id = ?', [$cid, $bert]), 'Teilnehmer abgemeldet');
        T::ok((bool)$env->db->value('SELECT 1 FROM consent_log WHERE contact_id = ? AND action = ?', [$bert, 'revoked']), 'Widerruf protokolliert');
        // Anna reagiert (manuell erfasst), Wartezeit vorbei → Verzweigung → Aufgabe; Carl ohne Reaktion → Ende
        $annaMember = (int)$env->db->value('SELECT id FROM campaign_members WHERE campaign_id = ? AND contact_id = ?', [$cid, $anna]);
        $br->post("/t/alpha/campaigns/$cid/members/$annaMember/status", ['status' => 'responded']);
        $env->db->run('UPDATE campaign_members SET next_step_at = ? WHERE campaign_id = ? AND next_step_at IS NOT NULL', [gmdate('Y-m-d H:i:s', time() - 60), $cid]);
        $tick();
        T::eq(1, (int)$env->db->value('SELECT COUNT(*) FROM activities WHERE campaign_id = ? AND subject = ?', [$cid, 'Anna Ahrens anrufen']), 'Aufgabe nur für reagierende Person');
        T::eq(4, (int)$env->db->value('SELECT step_position FROM campaign_members WHERE id = ?', [$annaMember]), 'Anna am Ende des Ablaufs');
        T::eq(0, (int)$env->db->value('SELECT COUNT(*) FROM activities WHERE campaign_id = ? AND contact_id = ?', [$cid, $carl]), 'Carl: Ablauf beendet ohne Aufgabe');
        // Konversion → Chance → gewonnen → ROI
        $br2 = $env->browser();
        $br2->login('chef@alpha.de');
        T::eq(303, $br2->post("/t/alpha/campaigns/$cid/members/$annaMember/convert")->status, 'Chance aus Reaktion');
        $opp = $env->db->one('SELECT * FROM opportunities WHERE campaign_id = ?', [$cid]);
        T::ok($opp !== null, 'Chance der Kampagne zugerechnet');
        T::eq('converted', $env->db->value('SELECT status FROM campaign_members WHERE id = ?', [$annaMember]), 'Teilnehmer konvertiert');
        $env->db->run('UPDATE opportunities SET amount_cents = 500000 WHERE id = ?', [$opp['id']]);
        $won = (int)$env->db->value("SELECT id FROM pipeline_stages WHERE tenant_id = ? AND kind = 'won'", [$t]);
        $br2->post('/t/alpha/opportunities/' . $opp['id'] . '/stage', ['stage_id' => (string)$won]);
        T::eq('customer', $env->db->value('SELECT lifecycle_stage FROM contacts WHERE id = ?', [$anna]), 'Lebenszyklus: Kunde');
        T::eq('customer', $env->db->value('SELECT customer_status FROM companies WHERE id = ?', [$co]), 'Firma: Kunde');
        $stats = App\Marketing\Campaigns::stats($env->db, $t, $env->db->one('SELECT * FROM campaigns WHERE id = ?', [$cid]));
        T::eq(500000, $stats['won_cents'], 'Umsatz der Kampagne');
        T::eq(80000, $stats['cost_cents'], 'Ist-Kosten');
        T::eq(5.25, round($stats['roi'], 2), 'ROI (5000−800)/800');
        T::contains('Frühjahrs-Event', $br2->get('/t/alpha/reports?r=marketing')->body, 'Kampagne im Marketingbericht');
    },

    'Testmandant: Kampagnen- und Servicemails werden nie versendet' => function () {
        $env = new Env();
        $d = $env->tenant('Demo', 'demo', true);
        $u = $env->user('demo@alpha.de');
        $env->member($d, $u, 'admin');
        $k = ms_contact($env, $d, 'Max', 'Muster', 'max@echte-firma.de', 'granted');
        $now = utc_now();
        $tpl = $env->db->insert('message_templates', ['tenant_id' => $d, 'name' => 'T', 'channel' => 'email', 'subject' => 'S', 'body' => 'B', 'created_at' => $now, 'updated_at' => $now]);
        $st = App\Marketing\Messages::queueTemplate($env->db, $d, $env->db->one('SELECT * FROM message_templates WHERE id = ?', [$tpl]),
            $env->db->one('SELECT id AS contact_id, first_name, last_name, email, email_consent, do_not_contact FROM contacts WHERE id = ?', [$k]), ['marketing' => true]);
        T::contains('Testmandant', $st, 'unterdrückt');
        App\Marketing\Messages::dispatch($env->db, new Mailer($env->cfg), 'https://x.de');
        T::eq([], $env->mails(), 'keine Mail');
    },

    'Import: CSV mit BOM/Semikolon, Dubletten ergänzen, Einwilligung nur mit Herkunft, direkt in Kampagne' => function () {
        extract(ms_setup());
        ms_contact($env, $t, '', 'Bestand', 'bestand@firma-a.de');
        $now = utc_now();
        $camp = $env->db->insert('campaigns', ['tenant_id' => $t, 'name' => 'Messe', 'type' => 'trade_fair', 'status' => 'planned', 'created_at' => $now, 'updated_at' => $now]);
        $csv = "\xEF\xBB\xBFVorname;Nachname;E-Mail;Firma;Telefon;Einwilligung;Tags\n"
            . "Bea;Bestand;bestand@firma-a.de;Firma A;0431 123;ja;Messe\n"
            . "Neu;Kunde;neu@firma-b.de;Firma B;;ja;Messe, VIP\n"
            . "Ohne;Mail;;Firma C;;nein;\n"
            . "Kaputt;X;keine-mail;Firma D;;ja;\n";
        $br = $env->browser();
        $br->login('marketing@alpha.de');
        $r = $br->post('/t/alpha/import', ['entity' => 'contact', 'csv' => $csv, 'campaign_id' => (string)$camp, 'consent_source' => '']);
        T::eq(200, $r->status, 'Import');
        T::contains('Import abgeschlossen', $r->body, 'Ergebnis');
        T::eq('0431 123', $env->db->value("SELECT phone FROM contacts WHERE email = 'bestand@firma-a.de'"), 'Bestand ergänzt');
        T::eq(1, (int)$env->db->value("SELECT COUNT(*) FROM contacts WHERE email = 'bestand@firma-a.de'"), 'keine Dublette');
        T::eq('unknown', $env->db->value("SELECT email_consent FROM contacts WHERE email = 'neu@firma-b.de'"), 'ohne Herkunft keine Einwilligung');
        T::eq(1, (int)$env->db->value("SELECT COUNT(*) FROM contacts WHERE last_name = 'Mail'"), 'Kontakt ohne E-Mail angelegt');
        T::eq(0, (int)$env->db->value("SELECT COUNT(*) FROM contacts WHERE first_name = 'Kaputt'"), 'ungültige E-Mail übersprungen');
        T::eq(3, (int)$env->db->value('SELECT COUNT(*) FROM campaign_members WHERE campaign_id = ?', [$camp]), 'in Kampagne eingetragen');
        T::ok((bool)$env->db->value("SELECT 1 FROM companies WHERE name = 'Firma B' AND tenant_id = ?", [$t]), 'Firma angelegt');
        $nid = (int)$env->db->value("SELECT id FROM contacts WHERE email = 'neu@firma-b.de'");
        T::eq(['Messe', 'VIP'], array_column(App\Support\Tags::of($env->db, $t, 'contact', $nid), 'name'), 'Schlagwörter');
        $r = $br->post('/t/alpha/import', ['entity' => 'lead', 'csv' => "Vorname;Nachname;E-Mail;Firma;Einwilligung\nLea;Lead;lea@firma-e.de;Firma E;ja\n", 'consent_source' => 'Messe Kiel 2026, Formular']);
        T::eq('granted', $env->db->value("SELECT email_consent FROM leads WHERE email = 'lea@firma-e.de'"), 'mit Herkunft: Einwilligung');
        T::contains('Messe Kiel 2026', (string)$env->db->value("SELECT source FROM consent_log WHERE lead_id IS NOT NULL ORDER BY id DESC LIMIT 1"), 'Herkunft protokolliert');
        T::ok((int)$env->db->value("SELECT COUNT(*) FROM activities WHERE subject LIKE 'Lead qualifizieren%'") >= 1, 'Workflow „Neuer Lead“ auch für Importe');
        T::contains('Keine bekannte Spalte', $br->post('/t/alpha/import', ['entity' => 'contact', 'csv' => "a,b\n1,2"])->body, 'unbekannte Spalten → Hinweis');
        $sv = $env->browser();
        $sv->login('service@alpha.de');
        T::eq(403, $sv->post('/t/alpha/import', ['entity' => 'contact', 'csv' => $csv])->status, 'Service darf nicht importieren');
    },

    'Webformular: Double-Opt-In legt Lead erst nach Bestätigung an, Bestätigungsmail sofort, Kampagnenanmeldung, Wiederholung unschädlich, Honeypot' => function () {
        extract(ms_setup());
        $now = utc_now();
        $camp = $env->db->insert('campaigns', ['tenant_id' => $t, 'name' => 'Webinar', 'type' => 'webinar', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $br = $env->browser();
        $br->login('marketing@alpha.de');
        $br->post('/t/alpha/forms', ['name' => 'Webinar-Anmeldung', 'target' => 'lead', 'campaign_id' => (string)$camp, 'consent_text' => 'Ich willige ein …', 'is_active' => '1']);
        $form = $env->db->one('SELECT * FROM web_forms WHERE tenant_id = ?', [$t]);
        $pub = $env->browser();
        T::eq(200, $pub->get('/f/' . $form['public_token'])->status, 'Formular öffentlich');
        T::eq(422, $pub->post('/f/' . $form['public_token'], ['name' => 'Ina', 'email' => 'ina@kunde-ina.de'])->status, 'Einwilligung Pflicht');
        $r = $pub->post('/f/' . $form['public_token'], ['name' => 'Ina Interessiert', 'email' => 'ina@kunde-ina.de', 'company' => 'Ina GmbH', 'consent' => '1']);
        T::contains('bestätigen', $r->body, 'Bestätigung angefordert');
        T::eq(0, (int)$env->db->value('SELECT COUNT(*) FROM leads WHERE tenant_id = ?', [$t]), 'noch kein Lead');
        T::eq('sent', $env->db->value("SELECT status FROM outbound_messages WHERE to_email = 'ina@kunde-ina.de'"), 'Bestätigungsmail sofort versendet, ohne Cronjob');
        $body = $env->db->value("SELECT body FROM outbound_messages WHERE to_email = 'ina@kunde-ina.de'");
        preg_match('#/f/confirm/([A-Za-z0-9_-]+)#', (string)$body, $m);
        T::eq(200, $pub->get('/f/confirm/' . $m[1])->status, 'Bestätigungsseite');
        T::eq(0, (int)$env->db->value('SELECT COUNT(*) FROM leads WHERE tenant_id = ?', [$t]), 'GET (Mail-Scanner) bestätigt nicht');
        T::eq(200, $pub->post('/f/confirm/' . $m[1])->status, 'bestätigt');
        $pub->post('/f/confirm/' . $m[1]);
        $lead = $env->db->one('SELECT * FROM leads WHERE tenant_id = ?', [$t]);
        T::eq(1, (int)$env->db->value('SELECT COUNT(*) FROM leads WHERE tenant_id = ?', [$t]), 'genau ein Lead');
        T::eq('granted', $lead['email_consent'], 'Einwilligung erteilt');
        T::eq('Webformular', $lead['source'], 'Quelle');
        T::eq((int)$camp, (int)$lead['campaign_id'], 'Kampagne am Lead');
        T::eq('registered', $env->db->value('SELECT status FROM campaign_members WHERE lead_id = ?', [$lead['id']]), 'als angemeldet geführt');
        T::ok((int)$lead['score'] > 0 || (int)$env->db->value('SELECT score FROM leads WHERE id = ?', [$lead['id']]) > 0, 'Punkte vergeben');
        T::eq(404, $pub->get('/f/confirm/ungueltig123')->status, 'ungültiger Link');
        $pub->post('/f/' . $form['public_token'], ['name' => 'Bot', 'email' => 'bot@spam-bot.de', 'consent' => '1', 'website' => 'http://spam']);
        T::eq(0, (int)$env->db->value("SELECT COUNT(*) FROM form_submissions WHERE email = 'bot@spam-bot.de'"), 'Honeypot');
        $env->db->run('UPDATE web_forms SET is_active = 0 WHERE id = ?', [$form['id']]);
        T::eq(404, $pub->get('/f/' . $form['public_token'])->status, 'inaktives Formular');
    },

    'Webformular einbinden (E-032): HTML-Code mit Breite, ohne CSRF von fremden Seiten, iframe erlaubt, Vorschau sendet nicht' => function () {
        extract(ms_setup());
        $br = $env->browser();
        $br->login('marketing@alpha.de');
        $br->post('/t/alpha/forms', ['name' => 'Kontakt <Web>', 'target' => 'lead', 'consent_text' => 'Ich willige ein "ja"', 'is_active' => '1']);
        $form = $env->db->one('SELECT * FROM web_forms WHERE tenant_id = ?', [$t]);
        $r = $br->get('/t/alpha/forms/' . $form['id'] . '/embed?variant=plain&width=600');
        T::eq(200, $r->status, 'Einbindungsseite');
        T::contains('max-width:600px', $r->body, 'Breite übernommen (Zahl → px)');
        T::contains('/f/' . $form['public_token'], $r->body, 'Formularadresse im Code');
        T::contains('Ich willige ein &amp;quot;ja&amp;quot;', $r->body, 'Einwilligungstext doppelt escaped (Code im Textfeld)');
        T::notContains('<script', \App\Marketing\Forms::embedCode($form, 'https://crm.example.com', 'styled', '40rem'), 'kein Skript im Code');
        T::contains('max-width:40rem', \App\Marketing\Forms::embedCode($form, 'https://crm.example.com', 'styled', '40rem'), 'rem-Breite');
        T::eq('100%', \App\Marketing\Forms::embedWidth('1px;background:url(x)'), 'ungültige Breite → 100 %');
        T::eq('100%', \App\Marketing\Forms::embedWidth('250%'), 'Prozent höchstens 100');
        T::contains('<iframe src="https://crm.example.com/f/' . $form['public_token'] . '?embed=1"', \App\Marketing\Forms::embedCode($form, 'https://crm.example.com', 'iframe', '80%', 900), 'iframe-Code');
        $p = $br->get('/t/alpha/forms/' . $form['id'] . '/embed/preview?variant=styled');
        T::contains("form-action 'none'", $p->headers['Content-Security-Policy'], 'Vorschau kann nicht absenden');
        T::contains("frame-ancestors 'self'", $p->headers['Content-Security-Policy'], 'Vorschau nur im eigenen Rahmen');
        $sv = $env->browser();
        $sv->login('service@alpha.de');
        T::eq(403, $sv->get('/t/alpha/forms/' . $form['id'] . '/embed')->status, 'ohne marketing.admin kein Einbindungscode');
        // Fremde Website: kein Sitzungs-Token, trotzdem angenommen
        $pub = $env->browser();
        $r = $pub->post('/f/' . $form['public_token'], ['name' => 'Wanda Web', 'email' => 'wanda@example.com', 'consent' => '1'], false);
        T::eq(200, $r->status, 'Absenden ohne CSRF-Token von fremder Seite');
        T::eq(1, (int)$env->db->value("SELECT COUNT(*) FROM form_submissions WHERE email = 'wanda@example.com'"), 'Eingang gespeichert');
        T::contains('frame-ancestors *', $pub->get('/f/' . $form['public_token'] . '?embed=1')->headers['Content-Security-Policy'], 'Formular darf eingebettet werden');
        $e = $pub->get('/f/' . $form['public_token'] . '?embed=1');
        T::contains('name="embed" value="1"', $e->body, 'iframe-Modus bleibt beim Absenden erhalten');
        T::notContains('class="brand"', $e->body, 'iframe ohne CRMini-Rahmen');
        T::contains("frame-ancestors 'none'", $pub->get('/login')->headers['Content-Security-Policy'], 'andere Seiten weiter nicht einbettbar');
        T::eq(419, $pub->post('/f/confirm/irgendwas', [], false)->status, 'andere öffentliche POST-Routen prüfen CSRF weiter');
    },

    'Service: E-Mail-Eingang klassifiziert (Ticket/Lead), Antwort mit Ticketnummer, SLA-Verstoß, CSAT, NPS-Kritiker' => function () {
        extract(ms_setup());
        $db = $env->db;
        App\Support\Settings::set($db, $t, 'inbound_secret', 'geheim-geheim-geheim-1');
        $service = (int)$db->value("SELECT id FROM areas WHERE tenant_id = ? AND kind = 'service'", [$t]);
        $db->run('UPDATE areas SET default_assignee_user_id = ? WHERE id = ?', [$svc, $service]);
        $kco = $env->company($t, 'Kunde KG', $admin, null);
        $db->run("UPDATE companies SET customer_status = 'customer' WHERE id = ?", [$kco]);
        $kunde = ms_contact($env, $t, 'Klaus', 'Kunde', 'klaus@kunde-klaus.de', 'granted', $kco);
        $api = $env->api();
        [$st] = $api->call('POST', '/api/v1/inbound/alpha/falsch', ['from' => 'x@y.de', 'subject' => 'x', 'text' => 'y']);
        T::eq(404, $st, 'falsches Geheimnis');
        [$st, $r] = $api->call('POST', '/api/v1/inbound/alpha/geheim-geheim-geheim-1', ['from' => 'klaus@kunde-klaus.de', 'to' => 'info@alpha.de', 'subject' => 'Fehler bei der Rechnung', 'text' => 'Die Rechnung ist falsch, bitte Hilfe.']);
        T::eq(201, $st, 'Eingang');
        T::eq('case', $r['type'], 'Service-Anliegen → Ticket');
        $case = $db->one('SELECT * FROM cases WHERE id = ?', [$r['id']]);
        T::eq($service, (int)$case['area_id'], 'Bereich Kundenservice');
        T::eq($kunde, (int)$case['contact_id'], 'Kontakt über Absender erkannt');
        T::eq($svc, (int)$case['assignee_user_id'], 'Standard-Zuständige');
        T::ok((bool)$db->value('SELECT 1 FROM notifications WHERE user_id = ? AND link = ?', [$svc, '/cases/' . $case['id']]), 'Benachrichtigung');
        [$st, $r2] = $api->call('POST', '/api/v1/inbound/alpha/geheim-geheim-geheim-1', ['from' => 'neu@interessent-neu.de', 'subject' => 'Anfrage Angebot Beratung', 'text' => 'Was kostet eine Beratung?']);
        T::eq('lead', $r2['type'], 'Vertriebsanfrage → Lead');
        $sb = $env->browser();
        $sb->login('service@alpha.de');
        T::eq(303, $sb->post('/t/alpha/cases/' . $case['id'] . '/messages', ['body' => 'Wir prüfen das.', 'kind' => 'reply', 'wait' => '1'])->status, 'Antwort');
        $out = $db->one("SELECT * FROM outbound_messages WHERE case_id = ? ORDER BY id DESC", [$case['id']]);
        T::contains('[' . $case['number'] . ']', $out['subject'], 'Ticketnummer im Betreff');
        T::notContains('/u/', $out['body'], 'Service-Mail ohne Werbe-Abmeldelink');
        T::eq('pending', $db->value('SELECT status FROM cases WHERE id = ?', [$case['id']]), 'wartet auf Kunde');
        [$st, $r3] = $api->call('POST', '/api/v1/inbound/alpha/geheim-geheim-geheim-1', ['from' => 'klaus@kunde-klaus.de', 'subject' => 'AW: [' . $case['number'] . '] Fehler', 'text' => 'Danke, hier die Details.']);
        T::eq('case_message', $r3['type'], 'Antwort landet im Ticket');
        T::eq('open', $db->value('SELECT status FROM cases WHERE id = ?', [$case['id']]), 'wieder offen');
        // SLA-Verstoß
        $db->run('UPDATE cases SET resolution_due_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() - 60), $case['id']]);
        $tick();
        T::eq(1, (int)$db->value('SELECT sla_breached FROM cases WHERE id = ?', [$case['id']]), 'SLA verletzt markiert');
        T::ok((bool)$db->value("SELECT 1 FROM workflow_runs WHERE resource = 'case' AND record_id = ? AND event_key LIKE 'case.sla_breached%'", [$case['id']]), 'Workflow SLA lief');
        $tick();
        T::eq(1, (int)$db->value("SELECT COUNT(*) FROM workflow_runs WHERE record_id = ? AND event_key LIKE 'case.sla_breached%'", [$case['id']]), 'nur einmal');
        // Lösen → CSAT
        $v = (string)$db->value('SELECT version FROM cases WHERE id = ?', [$case['id']]);
        T::eq(303, $sb->post('/t/alpha/cases/' . $case['id'] . '/status', ['status' => 'resolved', 'version' => $v])->status, 'gelöst');
        $sv = $db->one("SELECT * FROM survey_responses WHERE case_id = ? AND type = 'csat'", [$case['id']]);
        T::ok($sv !== null, 'Zufriedenheitsumfrage verschickt');
        $mailBody = (string)$db->value("SELECT body FROM outbound_messages WHERE case_id = ? AND subject = 'Wie zufrieden waren Sie?'", [$case['id']]);
        preg_match('#/s/([A-Za-z0-9_-]+)#', $mailBody, $m);
        $pub = $env->browser();
        T::eq(200, $pub->get('/s/' . $m[1])->status, 'Umfrageseite');
        T::eq(422, $pub->post('/s/' . $m[1], ['score' => '9'])->status, 'CSAT nur 1–5');
        $pub->post('/s/' . $m[1], ['score' => '4', 'comment' => 'Schnell geholfen']);
        T::eq(4, (int)$db->value('SELECT csat_score FROM cases WHERE id = ?', [$case['id']]), 'CSAT am Ticket');
        // NPS-Kritiker → Rückruf-Aufgabe (Standard-Workflow)
        App\Service\Surveys::send($db, $t, 'nps', $kunde);
        $mb = (string)$db->value("SELECT body FROM outbound_messages WHERE subject = 'Ihre Meinung ist uns wichtig' ORDER BY id DESC");
        preg_match('#/s/([A-Za-z0-9_-]+)#', $mb, $m);
        $pub->post('/s/' . $m[1], ['score' => '3', 'comment' => 'Zu teuer']);
        T::eq(1, (int)$db->value("SELECT COUNT(*) FROM activities WHERE tenant_id = ? AND subject LIKE 'Rückruf: kritische Bewertung%'", [$t]), 'Rückruf bei NPS ≤ 6');
        $rep = App\Reports\Reports::customers(ms_ctx($env, 'chef@alpha.de'));
        T::eq(-100, $rep['nps'], 'NPS = −100 bei einem Kritiker');
        T::eq(1, count($rep['at_risk']), 'Kunde gefährdet');
    },

    'Verträge: Verlängerungs-Chance vor Kündigungsfrist (idempotent), automatische Verlängerung, Kündigung → ehemaliger Kunde' => function () {
        extract(ms_setup());
        $db = $env->db;
        $co = $env->company($t, 'Dauerkunde AG', $cons, $env->teamId($t, 'Vertrieb'));
        $br = $env->browser();
        $br->login('chef@alpha.de');
        $start = gmdate('Y-m-d', time() - 300 * 86400);
        $end = gmdate('Y-m-d', time() + 150 * 86400);   // Kündigungsfrist in 60 Tagen, Erinnerung 30 Tage davor
        T::eq(303, $br->post('/t/alpha/contracts', ['title' => 'Betreuung', 'company_id' => (string)$co, 'value' => '1.200,00', 'billing_interval' => 'monthly',
            'start_date' => $start, 'end_date' => $end, 'renewal_term_months' => '12', 'notice_period_days' => '90', 'auto_renew' => '1', 'owner_user_id' => (string)$cons, 'team_id' => (string)$env->teamId($t, 'Vertrieb')])->status, 'Vertrag');
        $k = $db->one('SELECT * FROM contracts WHERE tenant_id = ?', [$t]);
        T::ok(preg_match('/^V-\d{4}-001$/', $k['number']) === 1, 'Vertragsnummer');
        T::eq('customer', $db->value('SELECT customer_status FROM companies WHERE id = ?', [$co]), 'Kunde');
        $tick();
        T::eq(null, $db->value('SELECT renewal_opportunity_id FROM contracts WHERE id = ?', [$k['id']]), 'noch zu früh');
        T::eq(0, (int)App\Sales\Contracts::daily($db, gmdate('Y-m-d', time() + 25 * 86400))['renewal_due'], 'noch nicht fällig');
        $stats = App\Sales\Contracts::daily($db, gmdate('Y-m-d', time() + 31 * 86400));
        T::eq(1, $stats['renewal_due'], 'Verlängerung fällig innerhalb Vorlauf');
        $k = $db->one('SELECT * FROM contracts WHERE id = ?', [$k['id']]);
        $opp = $db->one('SELECT * FROM opportunities WHERE id = ?', [$k['renewal_opportunity_id']]);
        T::eq(120000 * 12, (int)$opp['amount_cents'], 'Chance = 12 × MRR');
        T::eq($cons, (int)$opp['owner_user_id'], 'Chance bei Vertragsverantwortlichem');
        T::eq(1, (int)$db->value("SELECT COUNT(*) FROM activities WHERE subject LIKE 'Verlängerungsgespräch%'"), 'Workflow-Aufgabe');
        App\Sales\Contracts::daily($db, gmdate('Y-m-d', time() + 32 * 86400));
        T::eq(1, (int)$db->value('SELECT COUNT(*) FROM opportunities WHERE title LIKE ?', ['Verlängerung%']), 'idempotent');
        // automatische Verlängerung nach Laufzeitende
        App\Sales\Contracts::daily($db, gmdate('Y-m-d', time() + 151 * 86400));
        T::eq(gmdate('Y-m-d', strtotime($end . ' +12 months')), $db->value('SELECT end_date FROM contracts WHERE id = ?', [$k['id']]), 'verlängert um 12 Monate');
        // Kündigung
        $v = (string)$db->value('SELECT version FROM contracts WHERE id = ?', [$k['id']]);
        T::contains('Kündigungsgrund', $br->post('/t/alpha/contracts/' . $k['id'] . '/cancel', ['cancel_reason' => ''])->body, 'Grund Pflicht');
        T::eq(303, $br->post('/t/alpha/contracts/' . $k['id'] . '/cancel', ['cancel_reason' => 'Budget gestrichen', 'immediate' => '1'])->status, 'gekündigt');
        T::eq('cancelled', $db->value('SELECT status FROM contracts WHERE id = ?', [$k['id']]), 'beendet');
        T::eq('former', $db->value('SELECT customer_status FROM companies WHERE id = ?', [$co]), 'ehemaliger Kunde');
        $rep = App\Reports\Reports::customers(ms_ctx($env, 'chef@alpha.de'));
        T::eq(1, $rep['churned_12m'], 'Abwanderung gezählt');
        T::eq(120000, $rep['churned_mrr'], 'entgangener MRR');
    },

    'Workflow-Editor: Regel per Web, Bedingung, Verzögerung über tick, Positivliste, Mandantengrenze, Schleifenschutz' => function () {
        extract(ms_setup());
        $db = $env->db;
        $br = $env->browser();
        $br->login('chef@alpha.de');
        $r = $br->post('/t/alpha/workflows', ['name' => 'Messe-Leads', 'trigger_event' => 'lead.created', 'match_mode' => 'all', 'is_active' => '1', 'priority' => '10',
            'conditions' => [['field' => 'source', 'op' => 'eq', 'value' => 'Messe']],
            'actions' => [['type' => 'add_tag', 'text' => 'Messe 2026'], ['type' => 'create_task', 'text' => 'Messekontakt nachfassen: {{title}}', 'days' => '1', 'person' => 'owner', 'delay_days' => '2'],
                ['type' => 'set_field', 'field' => 'priority', 'value' => 'high']]]);
        T::eq(303, $r->status, 'Regel gespeichert');
        $bad = $br->post('/t/alpha/workflows', ['name' => 'Böse', 'trigger_event' => 'lead.created', 'actions' => [['type' => 'set_field', 'field' => 'owner_user_id', 'value' => '1']]]);
        T::eq(422, $bad->status, 'Feld außerhalb der Positivliste abgelehnt');
        $br->post('/t/alpha/leads', ['title' => 'Stand-Besucher', 'source' => 'Messe']);
        $br->post('/t/alpha/leads', ['title' => 'Website-Anfrage', 'source' => 'Website']);
        $messe = (int)$db->value("SELECT id FROM leads WHERE title = 'Stand-Besucher'");
        $web = (int)$db->value("SELECT id FROM leads WHERE title = 'Website-Anfrage'");
        T::eq(['Messe 2026'], array_column(App\Support\Tags::of($db, $t, 'lead', $messe), 'name'), 'Schlagwort gesetzt');
        T::eq([], App\Support\Tags::of($db, $t, 'lead', $web), 'Bedingung greift');
        T::eq('high', $db->value('SELECT priority FROM leads WHERE id = ?', [$messe]), 'Feld gesetzt');
        T::eq(0, (int)$db->value("SELECT COUNT(*) FROM activities WHERE subject LIKE 'Messekontakt nachfassen%'"), 'verzögerte Aufgabe noch nicht da');
        $db->run("UPDATE workflow_queue SET run_at = ? WHERE status = 'pending'", [gmdate('Y-m-d H:i:s', time() - 1)]);
        $tick();
        T::eq(1, (int)$db->value("SELECT COUNT(*) FROM activities WHERE subject = 'Messekontakt nachfassen: Stand-Besucher'"), 'verzögerte Aufgabe nach tick');
        $tick();
        T::eq(1, (int)$db->value("SELECT COUNT(*) FROM activities WHERE subject LIKE 'Messekontakt nachfassen%'"), 'keine Doppelausführung');
        // Mandantengrenze: Lead in Beta löst Alpha-Regel nicht aus
        $bb = $env->browser();
        $bb->login('chef@beta.de');
        $bb->post('/t/beta/leads', ['title' => 'Beta-Messe', 'source' => 'Messe']);
        $bl = (int)$db->value("SELECT id FROM leads WHERE title = 'Beta-Messe'");
        T::eq([], App\Support\Tags::of($db, $b, 'lead', $bl), 'Regel wirkt nicht im fremden Mandanten');
        // Testlauf
        $wid = (int)$db->value("SELECT id FROM workflow_rules WHERE name = 'Messe-Leads'");
        T::contains('Bedingungen treffen nicht zu', $br->post("/t/alpha/workflows/$wid/preview", ['record_id' => (string)$web])->body, 'Testlauf negativ');
        T::contains('Bedingungen treffen zu', $br->post("/t/alpha/workflows/$wid/preview", ['record_id' => (string)$messe])->body, 'Testlauf positiv');
        T::contains('nicht gefunden', $br->post("/t/alpha/workflows/$wid/preview", ['record_id' => (string)$bl])->body, 'Testlauf: fremder Datensatz unsichtbar');
        // Schleifenschutz: Regel, die bei Statuswechsel den Status wieder ändert, endet nach Kettentiefe
        $now = utc_now();
        $db->insert('workflow_rules', ['tenant_id' => $t, 'name' => 'Ping', 'trigger_event' => 'case.created', 'match_mode' => 'all', 'conditions' => '[]',
            'actions' => json_encode([['type' => 'create_case', 'subject' => 'Kette']]), 'is_active' => 1, 'priority' => 1, 'created_at' => $now, 'updated_at' => $now]);
        App\Service\Cases::create($db, $t, $admin, ['subject' => 'Start']);
        T::ok((int)$db->value("SELECT COUNT(*) FROM cases WHERE tenant_id = ? AND subject = 'Kette'", [$t]) <= 3, 'Kettentiefe begrenzt');
    },

    'Auswertungen: Kennzahlen korrekt, Sichtbereich in Berichten, CSV mit Formelschutz nur mit Export-Recht' => function () {
        extract(ms_setup());
        $db = $env->db;
        $vt = $env->teamId($t, 'Vertrieb');
        $stage = fn(string $kind) => (int)$db->value('SELECT id FROM pipeline_stages WHERE tenant_id = ? AND kind = ? ORDER BY position LIMIT 1', [$t, $kind]);
        $pid = (int)$db->value('SELECT id FROM pipelines WHERE tenant_id = ?', [$t]);
        $now = utc_now();
        $mk = fn(string $title, string $kind, int $amount, ?int $owner, ?int $team, ?string $reason = null) => $db->insert('opportunities', ['tenant_id' => $t, 'title' => $title,
            'pipeline_id' => $pid, 'stage_id' => $stage($kind), 'amount_cents' => $amount, 'probability' => $kind === 'won' ? 100 : ($kind === 'lost' ? 0 : 50),
            'closed_at' => $kind === 'open' ? null : $now, 'won_at' => $kind === 'won' ? $now : null, 'lost_reason' => $reason, 'expected_close_date' => gmdate('Y-m-d', time() + 20 * 86400),
            'owner_user_id' => $owner, 'team_id' => $team, 'created_at' => gmdate('Y-m-d H:i:s', time() - 10 * 86400), 'updated_at' => $now]);
        $mk('=HYPERLINK("http://evil")', 'won', 1000000, $cons, $vt);
        $mk('Gewonnen 2', 'won', 500000, $admin, null);
        $mk('Verloren', 'lost', 300000, $cons, $vt, 'Preis');
        $mk('Offen', 'open', 400000, $cons, $vt);
        $db->insert('sales_targets', ['tenant_id' => $t, 'user_id' => $cons, 'period' => gmdate('Y-m'), 'amount_cents' => 2000000, 'created_at' => $now, 'updated_at' => $now]);
        $rep = App\Reports\Reports::sales(ms_ctx($env, 'chef@alpha.de'));
        T::eq(2, $rep['won'], 'gewonnen');
        T::eq(1, $rep['lost'], 'verloren');
        T::eq(round(2 / 3, 4), round($rep['win_rate'], 4), 'Abschlussquote');
        T::eq(750000, $rep['avg_deal'], 'Ø Auftragswert');
        T::eq(200000, $rep['weighted_amount'], 'gewichtete Pipeline');
        T::eq(10.0, (float)$rep['avg_cycle_days'], 'Ø Zyklus 10 Tage');
        $mine = array_values(array_filter($rep['by_owner'], fn($o) => (int)$o['user_id'] === $cons))[0];
        T::eq(0.5, $mine['attainment'], 'Zielerreichung 50 %');
        T::eq('Preis', $rep['lost_reasons'][0]['reason'], 'Verlustgrund');
        $f = array_sum(array_column($rep['forecast'], 'n'));
        T::eq(1, $f, 'Prognose enthält offene Chance');
        // Sichtbereich: Beratung (Team Vertrieb) sieht die Admin-Chance nicht
        $repC = App\Reports\Reports::sales(ms_ctx($env, 'berater@alpha.de'));
        T::eq(1, $repC['won'], 'Beratung sieht nur eigenen Teamumsatz');
        // CSV: Export-Recht und Formelschutz
        $br = $env->browser();
        $br->login('chef@alpha.de');
        $csv = $br->get('/t/alpha/reports/export?r=sales&t=pipeline')->body;
        T::contains('Gewonnen', $csv, 'CSV-Inhalt');
        $cb = $env->browser();
        $cb->login('berater@alpha.de');
        T::eq(403, $cb->get('/t/alpha/reports/export?r=sales&t=pipeline')->status, 'Beratung ohne Export-Recht');
        T::eq('\'=HYPERLINK("http://evil")', csv_safe('=HYPERLINK("http://evil")'), 'Formelschutz');
        // Service-Kennzahlen
        $c1 = App\Service\Cases::create($db, $t, $svc, ['subject' => 'A', 'priority' => 'high']);
        $db->run('UPDATE cases SET created_at = ?, first_responded_at = ?, resolved_at = ?, status = ? WHERE id = ?',
            [gmdate('Y-m-d H:i:s', time() - 7200), gmdate('Y-m-d H:i:s', time() - 6600), gmdate('Y-m-d H:i:s', time() - 3600), 'resolved', $c1]);
        App\Service\Cases::create($db, $t, $svc, ['subject' => 'B', 'priority' => 'urgent']);
        $s = App\Reports\Reports::service(ms_ctx($env, 'service@alpha.de'));
        T::eq(1, $s['open'], 'offen');
        T::eq(10, $s['avg_first_response_min'], 'Ø Erstreaktion 10 Min');
        T::eq(1.0, (float)$s['avg_resolution_h'], 'Ø Lösung 1 Std');
        T::eq(1.0, $s['sla_compliance'], 'SLA eingehalten');
    },

    'Isolation: Kampagnen, Tickets, Verträge, Formulare, Benachrichtigungen fremder Mandanten unerreichbar' => function () {
        extract(ms_setup());
        $db = $env->db;
        $now = utc_now();
        $bc = $db->insert('campaigns', ['tenant_id' => $b, 'name' => 'Beta geheim', 'type' => 'email', 'status' => 'planned', 'created_at' => $now, 'updated_at' => $now]);
        $bcase = App\Service\Cases::create($db, $b, $beta, ['subject' => 'Beta-Ticket']);
        $bk = App\Sales\Contracts::create($db, $b, $beta, ['title' => 'Beta-Vertrag']);
        $br = $env->browser();
        $br->login('chef@alpha.de');
        T::eq(404, $br->get("/t/alpha/campaigns/$bc")->status, 'Kampagne');
        T::eq(404, $br->get("/t/alpha/cases/$bcase")->status, 'Ticket');
        T::eq(404, $br->get("/t/alpha/contracts/$bk")->status, 'Vertrag');
        T::eq(404, $br->post("/t/alpha/cases/$bcase/messages", ['body' => 'x', 'kind' => 'note'])->status, 'Notiz in fremdes Ticket');
        T::eq(0, (int)$db->value('SELECT COUNT(*) FROM case_messages WHERE case_id = ?', [$bcase]), 'nichts geschrieben');
        $acamp = $db->insert('campaigns', ['tenant_id' => $t, 'name' => 'A', 'type' => 'email', 'status' => 'planned', 'created_at' => $now, 'updated_at' => $now]);
        $bcontact = ms_contact($env, $b, 'Beta', 'Person', 'beta@beta-firma.de', 'granted');
        $br->post("/t/alpha/campaigns/$acamp/enroll", ['contact_ids' => [(string)$bcontact]]);
        T::eq(0, (int)$db->value('SELECT COUNT(*) FROM campaign_members WHERE campaign_id = ?', [$acamp]), 'fremder Kontakt nicht eintragbar');
        T::eq(0, App\Marketing\Campaigns::enroll($db, $t, $acamp, [$bcontact], []), 'auch nicht per Dienst');
        App\Support\Notifications::add($db, $b, $beta, 'Beta-Hinweis');
        T::notContains('Beta-Hinweis', $br->get('/t/alpha/notifications')->body, 'fremde Benachrichtigung');
        $seg = $db->insert('segments', ['tenant_id' => $t, 'name' => 'alle', 'entity' => 'contact', 'match_mode' => 'all', 'rules' => '[]', 'created_at' => $now, 'updated_at' => $now]);
        T::eq([], App\Marketing\Segments::ids($db, $t, $db->one('SELECT * FROM segments WHERE id = ?', [$seg])), 'Segment nur eigener Mandant');
    },
];
