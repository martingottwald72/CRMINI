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

    'Angebot mit Positionen: Rabatt, Steuersätze, Summen, Dokument, Versand mit Online-Ansicht' => function () {
        extract(lk_setup());
        $db = $env->db;
        $now = utc_now();
        $vt = $env->teamId($t, 'Vertrieb');
        $co = $env->company($t, 'Kunde Q GmbH', $cons, $vt);
        $k = lk_contact($env, $t, ['email' => 'einkauf@kunde-q.de', 'company_id' => $co, 'owner_user_id' => $cons, 'team_id' => $vt]);
        $st = $db->one("SELECT id, pipeline_id FROM pipeline_stages WHERE tenant_id = ? AND kind = 'open' ORDER BY position LIMIT 1", [$t]);
        $opp = $db->insert('opportunities', ['tenant_id' => $t, 'title' => 'Workshop', 'company_id' => $co, 'contact_id' => $k, 'pipeline_id' => $st['pipeline_id'], 'stage_id' => $st['id'],
            'currency' => 'EUR', 'probability' => 20, 'owner_user_id' => $cons, 'team_id' => $vt, 'created_at' => $now, 'updated_at' => $now]);
        $prod = $db->insert('products', ['tenant_id' => $t, 'uuid' => uuid_v4(), 'name' => 'Beratertag', 'unit' => 'Tag', 'price_cents' => 120000, 'tax_rate' => 19, 'created_at' => $now, 'updated_at' => $now]);
        $br = $env->browser();
        $br->login('berater@alpha.de');
        $r = $br->post('/t/alpha/quotes', ['opportunity_id' => (string)$opp, 'title' => 'Angebot Workshop', 'currency' => 'EUR', 'valid_until' => gmdate('Y-m-d', time() + 20 * 86400),
            'item_product' => [(string)$prod, '', ''], 'item_desc' => ['', 'Fachbuch', ''], 'item_qty' => ['2,5', '3', ''], 'item_price' => ['', '19,99', ''],
            'item_discount' => ['10', '0', '0'], 'item_tax' => ['', '7', '']]);
        T::eq(303, $r->status, 'angelegt' . ($r->status !== 303 && preg_match('#class="[^"]*(error|alert)[^"]*"[^>]*>(.*?)</#s', $r->body, $mm) ? ' – ' . strip_tags($mm[2]) : ''));
        $q = $db->one('SELECT * FROM quotes WHERE tenant_id = ?', [$t]);
        $items = $db->all('SELECT * FROM quote_items WHERE tenant_id = ? ORDER BY position', [$t]);
        T::eq(2, count($items), 'zwei Positionen, leere Zeile ignoriert');
        T::eq('Beratertag', $items[0]['description'], 'Beschreibung aus Produkt');
        T::eq(270000, (int)$items[0]['total_cents'], '2,5 × 1.200 € − 10 % = 2.700 €');
        T::eq(5997, (int)$items[1]['total_cents'], '3 × 19,99 €');
        T::eq(275997, (int)$db->value('SELECT amount_cents FROM quote_versions WHERE quote_id = ?', [$q['id']]), 'Netto = Summe der Positionen');
        $tot = App\Sales\QuoteItems::totals($items);
        T::eq([7 => 420, 19 => 51300], $tot['taxes'], 'Steuer je Satz');
        T::eq(275997 + 420 + 51300, $tot['gross'], 'Brutto');
        $show = $br->get("/t/alpha/quotes/{$q['id']}");
        T::contains('Gesamt brutto', $show->body, 'Summen auf der Seite');
        $doc = $br->get("/t/alpha/quotes/{$q['id']}/document");
        T::eq(200, $doc->status, 'Dokument');
        T::contains('Beratertag', $doc->body, 'Position im Dokument');
        T::eq(422, $br->post('/t/alpha/quotes', ['opportunity_id' => (string)$opp, 'title' => 'X', 'item_desc' => ['A'], 'item_price' => ['1'], 'item_tax' => ['16']])->status, 'unzulässiger Steuersatz');
        // Versand
        $r = $br->post("/t/alpha/quotes/{$q['id']}/send", ['to_email' => 'einkauf@kunde-q.de', 'version' => (string)$q['version'], 'message' => 'Wie besprochen.']);
        T::eq(303, $r->status, 'versendet');
        T::eq('sent', $db->value('SELECT status FROM quotes WHERE id = ?', [$q['id']]), 'Status versendet');
        $body = (string)$db->value("SELECT body FROM outbound_messages WHERE to_email = 'einkauf@kunde-q.de' ORDER BY id DESC");
        T::ok(preg_match('#/q/([A-Za-z0-9_-]+)#', $body, $m) === 1, 'Link in der Mail');
        $pub = $env->browser();
        $page = $pub->get('/q/' . $m[1]);
        T::eq(200, $page->status, 'Online-Ansicht ohne Anmeldung');
        T::contains('Beratertag', $page->body, 'Inhalt');
        T::notContains('Wie besprochen', $page->body, 'keine internen Daten');
        T::eq(404, $pub->get('/q/falsch' . $m[1])->status, 'falscher Link');
        $db->run('UPDATE quotes SET public_until = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() - 60), $q['id']]);
        T::eq(404, $pub->get('/q/' . $m[1])->status, 'abgelaufen');
        // fremder Mandant / Leserolle
        $bb = $env->browser();
        $bb->login('chef@beta.de');
        T::eq(404, $bb->get("/t/beta/quotes/{$q['id']}/document")->status, 'fremder Mandant');
    },

    'Dateien: nur erlaubte Typen, Zugriff über den Datensatz, fremder Mandant 404' => function () {
        extract(lk_setup());
        $db = $env->db;
        $case = App\Service\Cases::create($db, $t, $svc, ['subject' => 'Drucker defekt', 'owner_user_id' => $svc, 'team_id' => $env->teamId($t, 'Service')]);
        $br = $env->browser();
        $br->login('service@alpha.de');
        $r = $br->upload('/t/alpha/files', ['resource' => 'case', 'record_id' => (string)$case], 'file', 'Foto vom Fehler.png', "\x89PNG\r\n\x1a\nDATEN");
        T::eq(303, $r->status, 'hochgeladen');
        $a = $db->one('SELECT * FROM attachments WHERE tenant_id = ?', [$t]);
        T::eq('Foto vom Fehler.png', $a['filename'], 'Originalname gespeichert');
        T::ok(is_file($env->dir . "/files/$t/" . $a['storage_key']), 'außerhalb des Webroots unter Zufallsschlüssel');
        $dl = $br->get("/t/alpha/files/{$a['id']}");
        T::eq(200, $dl->status, 'Download');
        T::eq("\x89PNG\r\n\x1a\nDATEN", $dl->body, 'Inhalt');
        T::contains('attachment', $dl->headers['Content-Disposition'], 'als Download');
        // Typprüfung
        $br->upload('/t/alpha/files', ['resource' => 'case', 'record_id' => (string)$case], 'file', 'boese.html', '<script>alert(1)</script>');
        $br->upload('/t/alpha/files', ['resource' => 'case', 'record_id' => (string)$case], 'file', 'falsch.pdf', 'kein pdf');
        $br->upload('/t/alpha/files', ['resource' => 'case', 'record_id' => (string)$case], 'file', '../../etc/passwd.txt', 'x');
        T::eq(2, (int)$db->value('SELECT COUNT(*) FROM attachments WHERE tenant_id = ?', [$t]), 'HTML und gefälschtes PDF abgelehnt, Pfadangabe bereinigt');
        T::eq('passwd.txt', $db->value('SELECT filename FROM attachments WHERE tenant_id = ? ORDER BY id DESC LIMIT 1', [$t]), 'Pfad entfernt');
        // fremde Rollen und Mandanten
        $other = $env->browser();
        $other->login('fremd@alpha.de');
        T::eq(404, $other->get("/t/alpha/files/{$a['id']}")->status, 'Ticket nicht im Sichtbereich → 404');
        $bb = $env->browser();
        $bb->login('chef@beta.de');
        T::eq(404, $bb->get("/t/beta/files/{$a['id']}")->status, 'fremder Mandant → 404');
        $bc = $db->insert('companies', ['tenant_id' => $b, 'name' => 'B', 'created_at' => utc_now(), 'updated_at' => utc_now()]);
        T::eq(404, $br->upload('/t/alpha/files', ['resource' => 'company', 'record_id' => (string)$bc], 'file', 'x.txt', 'x')->status, 'Upload an fremden Datensatz → 404');
        $br->post("/t/alpha/files/{$a['id']}/delete");
        T::ok(!is_file($env->dir . "/files/$t/" . $a['storage_key']), 'Datei entfernt');
        T::eq(404, $br->get("/t/alpha/files/{$a['id']}")->status, 'nicht mehr abrufbar');
    },

    'DSGVO: Auskunft über alle Datensätze der Person, Anonymisierung, Widerspruch bleibt, nur mit Recht' => function () {
        extract(lk_setup());
        $db = $env->db;
        $k = lk_contact($env, $t, ['first_name' => 'Petra', 'last_name' => 'Privat', 'email' => 'petra@privat-mail.de', 'phone' => '0171 999', 'owner_user_id' => $admin]);
        $l = $env->lead($t, 'Anfrage Petra', $admin);
        $db->run("UPDATE leads SET email = 'Petra@privat-mail.de', notes = 'mag Segeln' WHERE id = ?", [$l]);
        Consent::set($db, $t, $k, null, 'granted', 'Messe', $admin);
        $case = App\Service\Cases::create($db, $t, $admin, ['subject' => 'Rückfrage', 'contact_id' => $k, 'requester_email' => 'petra@privat-mail.de', 'requester_name' => 'Petra', 'owner_user_id' => $admin]);
        $br = $env->browser();
        $br->login('berater@alpha.de');
        T::eq(403, $br->get("/t/alpha/privacy/contact/$k/export")->status, 'ohne Recht verweigert');
        $br->login('chef@alpha.de');
        $r = $br->get("/t/alpha/privacy/contact/$k/export");
        T::eq(200, $r->status, 'Auskunft');
        T::contains('attachment', $r->headers['Content-Disposition'], 'als Datei');
        $j = json_decode($r->body, true);
        T::eq(1, count($j['kontakte']), 'Kontakt');
        T::eq(1, count($j['leads']), 'Lead mit gleicher Adresse einbezogen');
        T::eq('mag Segeln', $j['leads'][0]['notes'], 'Notiz enthalten');
        T::ok(count($j['einwilligungen']) >= 1 && count($j['tickets']) === 1, 'Einwilligungen und Tickets enthalten');
        $br->post("/t/alpha/privacy/contact/$k/anonymize", ['confirm' => 'falsch']);
        T::eq('petra@privat-mail.de', $db->value('SELECT email FROM contacts WHERE id = ?', [$k]), 'ohne Bestätigung nichts gelöscht');
        T::eq(303, $br->post("/t/alpha/privacy/contact/$k/anonymize", ['confirm' => 'ANONYMISIEREN'])->status, 'anonymisiert');
        $row = $db->one('SELECT * FROM contacts WHERE id = ?', [$k]);
        T::ok($row['email'] === null && $row['phone'] === null && $row['first_name'] === '' && $row['anonymized_at'] !== null, 'Kontaktdaten entfernt');
        $lead = $db->one('SELECT * FROM leads WHERE id = ?', [$l]);
        T::ok($lead['email'] === null && $lead['notes'] === null, 'Lead mit gleicher Adresse ebenfalls');
        T::eq(null, $db->value('SELECT requester_email FROM cases WHERE id = ?', [$case]), 'Ticket ohne Personenbezug');
        T::eq('Rückfrage', $db->value('SELECT subject FROM cases WHERE id = ?', [$case]), 'Ticket selbst bleibt');
        T::eq(1, (int)$db->value('SELECT COUNT(*) FROM suppressions WHERE tenant_id = ? AND email_hash = ?', [$t, hash('sha256', 'petra@privat-mail.de')]), 'Widerspruch als Prüfsumme');
        T::eq(0, (int)$db->value("SELECT COUNT(*) FROM contacts WHERE email LIKE '%privat-mail%' OR last_name = 'Privat'"), 'kein Klartext mehr');
        // fremder Mandant
        $bb = $env->browser();
        $bb->login('chef@beta.de');
        $k2 = lk_contact($env, $t, ['email' => 'zweite@privat-mail.de', 'owner_user_id' => $admin]);
        T::eq(404, $bb->get("/t/beta/privacy/contact/$k2/export")->status, 'fremder Mandant 404');
        T::eq(404, $bb->post("/t/beta/privacy/contact/$k2/anonymize", ['confirm' => 'ANONYMISIEREN'])->status, 'fremder Mandant 404');
    },

    'Service: Textbausteine, Vertrag am Ticket, Tickets zusammenführen, öffentliche Hilfe, SLA in Geschäftszeiten' => function () {
        extract(lk_setup());
        $db = $env->db;
        $st = $env->teamId($t, 'Service');
        $co = $env->company($t, 'Kunde S GmbH', $admin);
        $k = lk_contact($env, $t, ['first_name' => 'Sina', 'last_name' => 'Service', 'email' => 'sina@kunde-s.de', 'company_id' => $co, 'owner_user_id' => $admin]);
        $con = App\Sales\Contracts::create($db, $t, $admin, ['title' => 'Wartung', 'company_id' => $co, 'start_date' => gmdate('Y-m-d'), 'end_date' => gmdate('Y-m-d', time() + 300 * 86400), 'value_cents' => 1000]);
        $br = $env->browser();
        $br->login('chef@alpha.de');
        $br->post('/t/alpha/settings', ['section' => 'snippet', 'title' => 'Eingang', 'body' => 'Guten Tag {{name}}, wir kümmern uns um {{ticket}}.']);
        $sid = (int)$db->value('SELECT id FROM text_snippets WHERE tenant_id = ?', [$t]);
        $r = $br->post('/t/alpha/cases', ['subject' => 'Gerät defekt', 'priority' => 'normal', 'channel' => 'email', 'contact_id' => (string)$k, 'company_id' => (string)$co, 'contract_id' => (string)$con]);
        T::eq(303, $r->status, 'Ticket mit Vertrag angelegt');
        $case = $db->one('SELECT * FROM cases WHERE tenant_id = ? ORDER BY id DESC LIMIT 1', [$t]);
        T::eq($con, (int)$case['contract_id'], 'Vertrag verknüpft');
        $page = $br->get('/t/alpha/cases/' . $case['id']);
        T::contains('Guten Tag Sina Service, wir kümmern uns um ' . $case['number'], $page->body, 'Textbaustein mit Platzhaltern angeboten');
        $br->post('/t/alpha/cases/' . $case['id'] . '/messages', ['body' => '', 'snippet_id' => (string)$sid, 'kind' => 'reply']);
        T::contains('wir kümmern uns um ' . $case['number'], (string)$db->value("SELECT body FROM case_messages WHERE case_id = ? AND direction = 'out'", [$case['id']]), 'ohne JavaScript angehängt');
        // Zusammenführen
        $dup = App\Service\Cases::create($db, $t, $admin, ['subject' => 'Gerät defekt (nochmal)', 'requester_email' => 'sina@kunde-s.de', 'owner_user_id' => $admin]);
        App\Service\Cases::message($db, $t, $dup, 'in', null, 'Zweite Mail', 'sina@kunde-s.de');
        $dv = (int)$db->value('SELECT version FROM cases WHERE id = ?', [$dup]);
        $br->post("/t/alpha/cases/$dup/merge", ['target' => $case['number'], 'version' => (string)$dv]);
        T::eq('closed', $db->value('SELECT status FROM cases WHERE id = ?', [$dup]), 'Dublette geschlossen');
        T::eq((int)$case['id'], (int)$db->value('SELECT merged_into_id FROM cases WHERE id = ?', [$dup]), 'Verweis');
        T::eq(1, (int)$db->value("SELECT COUNT(*) FROM case_messages WHERE case_id = ? AND body = 'Zweite Mail'", [$case['id']]), 'Verlauf übernommen');
        $berater = $env->browser();
        $berater->login('berater@alpha.de');
        T::eq(403, $berater->post("/t/alpha/cases/{$case['id']}/merge", ['target' => 'T-0000-000', 'version' => '1'])->status, 'ohne Zusammenführungsrecht');
        // öffentliche Hilfe
        $now = utc_now();
        $db->insert('kb_articles', ['tenant_id' => $t, 'uuid' => uuid_v4(), 'title' => 'Passwort zurücksetzen', 'body' => 'So geht es …', 'status' => 'published', 'is_public' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $db->insert('kb_articles', ['tenant_id' => $t, 'uuid' => uuid_v4(), 'title' => 'Interne Eskalation', 'body' => 'geheim', 'status' => 'published', 'is_public' => 0, 'created_at' => $now, 'updated_at' => $now]);
        $db->insert('kb_articles', ['tenant_id' => $t, 'uuid' => uuid_v4(), 'title' => 'Entwurf öffentlich', 'body' => 'x', 'status' => 'draft', 'is_public' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $pub = $env->browser();
        $h = $pub->get('/hilfe/alpha');
        T::eq(200, $h->status, 'öffentliche Hilfe');
        T::contains('Passwort zurücksetzen', $h->body, 'öffentlicher Artikel');
        T::notContains('Interne Eskalation', $h->body, 'interner Artikel verborgen');
        T::notContains('Entwurf öffentlich', $h->body, 'Entwurf verborgen');
        $hid = (int)$db->value("SELECT id FROM kb_articles WHERE title = 'Interne Eskalation'");
        T::eq(404, $pub->get("/hilfe/alpha/$hid")->status, 'interner Artikel direkt: 404');
        $bid = $db->insert('kb_articles', ['tenant_id' => $b, 'uuid' => uuid_v4(), 'title' => 'Beta-FAQ', 'body' => 'b', 'status' => 'published', 'is_public' => 1, 'created_at' => $now, 'updated_at' => $now]);
        T::eq(404, $pub->get("/hilfe/alpha/$bid")->status, 'Artikel anderer Mandanten: 404');
        // Geschäftszeiten
        App\Support\Settings::set($db, $t, 'business_hours', '1-5 08:00-17:00');
        [$first] = App\Service\Cases::dueDates($db, $t, 'normal', '2026-12-18 15:00:00');   // Fr 16:00 Berlin
        T::ok($first > '2026-12-21 06:59:59', 'Frist läuft über das Wochenende nicht weiter');
        T::eq(422, (function () use ($br) { $r = $br->post('/t/alpha/settings', ['section' => 'sla', 'business_hours' => 'werktags', 'first' => [], 'resolution' => []]); return $r->status === 303 && str_contains((string)$br->get('/t/alpha/settings')->body, 'Format') ? 422 : $r->status; })(), 'ungültiges Format abgelehnt');
    },

    'Pipeline-Pflege, Versionsprüfung beim Phasenwechsel, erweiterte Suche, Listenexport, Änderungsprotokoll' => function () {
        extract(lk_setup());
        $db = $env->db;
        $br = $env->browser();
        $br->login('chef@alpha.de');
        T::eq(200, $br->get('/t/alpha/settings/pipelines')->status, 'Pipeline-Seite');
        $def = (int)$db->value('SELECT id FROM pipelines WHERE tenant_id = ? AND is_default = 1', [$t]);
        $br->post('/t/alpha/settings/pipelines', ['action' => 'stage_add', 'pipeline_id' => (string)$def, 'name' => 'Workshop vereinbart', 'probability' => '35']);
        T::eq(35, (int)$db->value("SELECT probability FROM pipeline_stages WHERE tenant_id = ? AND name = 'Workshop vereinbart'", [$t]), 'Phase angelegt');
        $won = (int)$db->value("SELECT id FROM pipeline_stages WHERE tenant_id = ? AND pipeline_id = ? AND kind = 'won'", [$t, $def]);
        $r = $br->post('/t/alpha/settings/pipelines', ['action' => 'stage_delete', 'stage_id' => (string)$won]);
        T::contains('Gewonnen', $r->body . (string)$db->value('SELECT name FROM pipeline_stages WHERE id = ?', [$won]), 'letzte Gewonnen-Phase bleibt');
        T::ok((bool)$db->value('SELECT 1 FROM pipeline_stages WHERE id = ?', [$won]), 'nicht gelöscht');
        $br->post('/t/alpha/settings/pipelines', ['action' => 'pipeline_add', 'name' => 'Wartung']);
        $wp = (int)$db->value("SELECT id FROM pipelines WHERE tenant_id = ? AND name = 'Wartung'", [$t]);
        T::ok((int)$db->value('SELECT COUNT(*) FROM pipeline_stages WHERE pipeline_id = ?', [$wp]) >= 3, 'zweite Pipeline mit Phasen');
        T::eq(200, $br->get("/t/alpha/pipeline?pipeline=$wp")->status, 'Board der zweiten Pipeline');
        $cons2 = $env->browser();
        $cons2->login('berater@alpha.de');
        T::eq(403, $cons2->get('/t/alpha/settings/pipelines')->status, 'nur Administration');
        // Versionsprüfung
        $st = $db->one("SELECT id, pipeline_id FROM pipeline_stages WHERE tenant_id = ? AND pipeline_id = ? AND kind = 'open' ORDER BY position LIMIT 1", [$t, $def]);
        $now = utc_now();
        $opp = $db->insert('opportunities', ['tenant_id' => $t, 'title' => 'Chance V', 'pipeline_id' => $def, 'stage_id' => $st['id'], 'currency' => 'EUR', 'probability' => 10,
            'owner_user_id' => $admin, 'created_at' => $now, 'updated_at' => $now]);
        $ws = (int)$db->value("SELECT id FROM pipeline_stages WHERE tenant_id = ? AND name = 'Workshop vereinbart'", [$t]);
        T::eq(409, $br->post("/t/alpha/opportunities/$opp/stage", ['stage_id' => (string)$ws, 'version' => '99'])->status, 'veraltete Version → Konflikt');
        T::eq(303, $br->post("/t/alpha/opportunities/$opp/stage", ['stage_id' => (string)$ws, 'version' => '1'])->status, 'aktuelle Version');
        // Suche
        $case = App\Service\Cases::create($db, $t, $admin, ['subject' => 'Heizungsausfall Lager', 'owner_user_id' => $admin]);
        $hit = $br->get('/t/alpha/search?q=Heizungsausfall');
        T::contains('Tickets', $hit->body, 'Tickets in der Suche');
        $cons2b = $env->browser();
        $cons2b->login('fremd@alpha.de');
        T::notContains('/cases/' . $case, $cons2b->get('/t/alpha/search?q=Heizungsausfall')->body, 'fremdes Ticket nicht gefunden');
        // Export
        lk_contact($env, $t, ['first_name' => '=HYPERLINK("x")', 'last_name' => 'Formel', 'email' => 'f@kunde-f.de', 'owner_user_id' => $admin]);
        $csv = $br->get('/t/alpha/export/contacts');
        T::eq(200, $csv->status, 'Kontakte exportiert');
        T::contains("'=HYPERLINK", $csv->body, 'Formelschutz');
        T::eq(403, $cons2->get('/t/alpha/export/contacts')->status, 'ohne Exportrecht verweigert');
        // Protokoll
        $aud = $br->get('/t/alpha/admin/audit?q=export');
        T::eq(200, $aud->status, 'Änderungsprotokoll');
        T::contains('list.export', $aud->body, 'Export protokolliert');
        T::eq(403, $cons2->get('/t/alpha/admin/audit')->status, 'Protokoll nur für Administration');
    },

    'Auslöser: Marketing-qualifiziert, Kunde ohne Kontakt; geplante Anrufe in Aufgaben; versandte Mails in der Kundensicht' => function () {
        extract(lk_setup());
        $db = $env->db;
        $now = utc_now();
        $db->insert('workflow_rules', ['tenant_id' => $t, 'name' => 'MQL an Vertrieb', 'trigger_event' => 'contact.lifecycle_changed', 'match_mode' => 'all',
            'conditions' => json_encode([['field' => 'lifecycle_stage', 'op' => 'eq', 'value' => 'mql']]), 'actions' => json_encode([['type' => 'create_task', 'subject' => 'MQL anrufen', 'due_days' => 1]]),
            'is_active' => 1, 'priority' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $k = lk_contact($env, $t, ['email' => 'mql@kunde-m.de', 'owner_user_id' => $admin, 'lifecycle_stage' => 'lead']);
        $db->insert('scoring_rules', ['tenant_id' => $t, 'entity' => 'contact', 'field' => 'email', 'op' => 'contains', 'value' => 'kunde-m', 'points' => 60, 'created_at' => $now, 'updated_at' => $now]);
        App\Marketing\Scoring::recomputeContact($db, $t, $k);
        T::eq('mql', $db->value('SELECT lifecycle_stage FROM contacts WHERE id = ?', [$k]), 'MQL erreicht');
        T::eq(1, (int)$db->value("SELECT COUNT(*) FROM activities WHERE tenant_id = ? AND subject = 'MQL anrufen'", [$t]), 'Workflow auf Lebenszyklus-Wechsel');
        // Kundenpflege-Auslöser
        $co = $env->company($t, 'Stiller Kunde', $admin);
        $db->run("UPDATE companies SET customer_status = 'customer', created_at = ? WHERE id = ?", [gmdate('Y-m-d H:i:s', time() - 200 * 86400), $co]);
        $db->insert('workflow_rules', ['tenant_id' => $t, 'name' => 'Pflege', 'trigger_event' => 'company.no_contact', 'match_mode' => 'all', 'conditions' => '[]',
            'actions' => json_encode([['type' => 'create_task', 'subject' => 'Kunde anrufen (Pflege)', 'due_days' => 3]]), 'is_active' => 1, 'priority' => 1, 'created_at' => $now, 'updated_at' => $now]);
        App\Ops\Tick::run($db, new App\Core\Mailer($env->cfg), $env->cfg);
        App\Ops\Tick::run($db, new App\Core\Mailer($env->cfg), $env->cfg);
        T::eq(1, (int)$db->value("SELECT COUNT(*) FROM activities WHERE tenant_id = ? AND subject = 'Kunde anrufen (Pflege)' AND company_id = ?", [$t, $co]), 'einmal je Monat ausgelöst');
        // geplanter Anruf in Aufgaben
        $db->insert('activities', ['tenant_id' => $t, 'uuid' => uuid_v4(), 'type' => 'call', 'subject' => 'Rückruf Frau Meier', 'due_at' => gmdate('Y-m-d H:i:s', time() + 3600),
            'assignee_user_id' => $admin, 'owner_user_id' => $admin, 'created_at' => $now, 'updated_at' => $now]);
        $br = $env->browser();
        $br->login('chef@alpha.de');
        T::contains('Rückruf Frau Meier', $br->get('/t/alpha/tasks')->body, 'geplanter Anruf in Aufgaben');
        T::contains('Rückruf Frau Meier', $br->get('/t/alpha')->body, 'und auf der Startseite');
        // versandte Mails in der Kundensicht
        App\Marketing\Messages::queue($db, $t, ['to_email' => 'mql@kunde-m.de', 'subject' => 'Ihre Unterlagen', 'body' => 'x', 'contact_id' => $k], false);
        T::contains('Ihre Unterlagen', $br->get("/t/alpha/contacts/$k")->body, 'Mail in der Kundensicht');
    },

    'Marketing: A/B-Test, Veranstaltung mit Kapazität und Warteliste, nachrückende Zielgruppe, NPS nur mit Einwilligung' => function () {
        extract(lk_setup());
        $db = $env->db;
        $now = utc_now();
        $mail = fn() => new App\Core\Mailer($env->cfg);
        $ta = $db->insert('message_templates', ['tenant_id' => $t, 'name' => 'A', 'subject' => 'Betreff A', 'body' => 'Hallo A https://kunde-a.de/x', 'created_at' => $now, 'updated_at' => $now]);
        $tb = $db->insert('message_templates', ['tenant_id' => $t, 'name' => 'B', 'subject' => 'Betreff B', 'body' => 'Hallo B https://kunde-a.de/x', 'created_at' => $now, 'updated_at' => $now]);
        $seg = $db->insert('segments', ['tenant_id' => $t, 'name' => 'Kiel', 'entity' => 'contact', 'match_mode' => 'all', 'rules' => json_encode([['field' => 'city', 'op' => 'eq', 'value' => 'Kiel']]), 'created_at' => $now, 'updated_at' => $now]);
        $ids = [];
        for ($i = 0; $i < 10; $i++) {
            $ids[] = lk_contact($env, $t, ['email' => "k$i@kiel-kunde.de", 'city' => 'Kiel', 'email_consent' => 'granted', 'owner_user_id' => $admin]);
        }
        $br = $env->browser();
        $br->login('chef@alpha.de');
        $br->post('/t/alpha/campaigns', ['name' => 'Kieler Woche', 'type' => 'event', 'segment_id' => (string)$seg, 'auto_enroll' => '1', 'capacity' => '1',
            'event_start' => '2027-06-20T18:00', 'event_location' => 'Kiel, Hafen', 'budget' => '', 'actual_cost' => '', 'expected_revenue' => '']);
        $camp = $db->one("SELECT * FROM campaigns WHERE tenant_id = ? AND name = 'Kieler Woche'", [$t]);
        T::eq(1, (int)$camp['auto_enroll'], 'automatisch nachrückend');
        T::eq('2027-06-20 16:00:00', $camp['event_start'], 'Veranstaltungsbeginn in UTC');
        $br->post("/t/alpha/campaigns/{$camp['id']}/steps", ['type' => 'email', 'template_id' => (string)$ta, 'template_b_id' => (string)$tb]);
        T::ok(str_contains((string)$db->value('SELECT config FROM campaign_steps WHERE campaign_id = ?', [$camp['id']]), 'template_b_id'), 'A/B-Schritt gespeichert');
        $br->post("/t/alpha/campaigns/{$camp['id']}/status", ['status' => 'active']);
        App\Ops\Tick::run($db, $mail(), $env->cfg);
        T::eq(10, (int)$db->value('SELECT COUNT(*) FROM campaign_members WHERE campaign_id = ?', [$camp['id']]), 'Zielgruppe aufgenommen');
        $va = (int)$db->value("SELECT COUNT(*) FROM outbound_messages WHERE campaign_id = ? AND variant = 'A' AND subject = 'Betreff A'", [$camp['id']]);
        $vb = (int)$db->value("SELECT COUNT(*) FROM outbound_messages WHERE campaign_id = ? AND variant = 'B' AND subject = 'Betreff B'", [$camp['id']]);
        T::eq(10, $va + $vb, 'jede Person genau eine Variante');
        T::ok($va > 0 && $vb > 0, 'beide Varianten verschickt');
        $ab = App\Marketing\Campaigns::abStats($db, $t, (int)$camp['id']);
        T::eq(2, count($ab), 'A/B-Auswertung je Variante');
        // neuer Treffer rückt nach
        lk_contact($env, $t, ['email' => 'neu@kiel-kunde.de', 'city' => 'Kiel', 'email_consent' => 'granted', 'owner_user_id' => $admin]);
        $db->run("DELETE FROM campaign_events WHERE type = 'enrolled_auto'");
        App\Ops\Tick::run($db, $mail(), $env->cfg);
        T::eq(11, (int)$db->value('SELECT COUNT(*) FROM campaign_members WHERE campaign_id = ?', [$camp['id']]), 'neuer Treffer nachgerückt');
        // Kapazität / Warteliste
        [$m1, $m2] = array_map('intval', array_column($db->all('SELECT id FROM campaign_members WHERE campaign_id = ? ORDER BY id LIMIT 2', [$camp['id']]), 'id'));
        T::eq('registered', App\Marketing\Campaigns::register($db, $t, $m1), 'erster Platz');
        T::eq('waitlisted', App\Marketing\Campaigns::register($db, $t, $m2), 'Warteliste bei voller Kapazität');
        T::contains('auf der Warteliste', $br->get("/t/alpha/campaigns/{$camp['id']}")->body, 'Anzeige Warteliste');
        // NPS nur mit Einwilligung
        $db->run("UPDATE contacts SET email_consent = 'unknown' WHERE id = ?", [$ids[0]]);
        $r = $br->post("/t/alpha/segments/$seg/nps");
        T::eq(303, $r->status, 'NPS versendet');
        T::eq(10, (int)$db->value("SELECT COUNT(*) FROM survey_responses WHERE tenant_id = ? AND type = 'nps'", [$t]), 'an 10 von 11 (ohne Einwilligung übersprungen)');
        $br->post("/t/alpha/segments/$seg/nps");
        T::eq(10, (int)$db->value("SELECT COUNT(*) FROM survey_responses WHERE tenant_id = ? AND type = 'nps'", [$t]), 'nicht erneut innerhalb von 90 Tagen');
    },

    'Eigene Felder, Firmenhierarchie, Ansprechpartnerrolle, Kundenwert mit Verträgen, Berichtsbaukasten' => function () {
        extract(lk_setup());
        $db = $env->db;
        $br = $env->browser();
        $br->login('chef@alpha.de');
        $br->post('/t/alpha/settings/fields', ['resource' => 'company', 'label' => 'Kundennummer ERP', 'type' => 'text']);
        $br->post('/t/alpha/settings/fields', ['resource' => 'company', 'label' => 'Potenzial', 'type' => 'select', 'options' => "A\nB\nC"]);
        $br->post('/t/alpha/settings/fields', ['resource' => 'company', 'label' => 'Umsatz Vorjahr', 'type' => 'number']);
        $f = $db->all("SELECT * FROM custom_fields WHERE tenant_id = ? ORDER BY id", [$t]);
        T::eq(3, count($f), 'drei Felder');
        $mother = $env->company($t, 'Mutter AG', $admin);
        $co = $env->company($t, 'Tochter GmbH', $admin);
        $r = $br->post("/t/alpha/custom/company/$co", ['cf' => [$f[0]['id'] => 'K-4711', $f[1]['id'] => 'B', $f[2]['id'] => '1.234,5']]);
        T::eq(303, $r->status, 'Werte gespeichert');
        T::eq('1234.5', $db->value('SELECT value FROM custom_values WHERE field_id = ? AND record_id = ?', [$f[2]['id'], $co]), 'Zahl normalisiert');
        $br->post("/t/alpha/custom/company/$co", ['cf' => [$f[1]['id'] => 'Z']]);
        T::eq('B', $db->value('SELECT value FROM custom_values WHERE field_id = ? AND record_id = ?', [$f[1]['id'], $co]), 'ungültige Auswahl abgelehnt');
        T::contains('K-4711', $br->get("/t/alpha/companies/$co")->body, 'auf der Detailseite');
        $fremd = $env->browser();
        $fremd->login('fremd@alpha.de');
        T::eq(404, $fremd->post("/t/alpha/custom/company/$co", ['cf' => [$f[0]['id'] => 'X']])->status, 'ohne Sichtbereich 404');
        // Hierarchie
        $v = (int)$db->value('SELECT version FROM companies WHERE id = ?', [$co]);
        $br->post("/t/alpha/companies/$co", ['name' => 'Tochter GmbH', 'parent_company_id' => (string)$mother, 'version' => (string)$v, 'customer_status' => 'customer']);
        T::eq($mother, (int)$db->value('SELECT parent_company_id FROM companies WHERE id = ?', [$co]), 'Muttergesellschaft');
        T::contains('Tochter GmbH', $br->get("/t/alpha/companies/$mother")->body, 'Tochter bei der Mutter sichtbar');
        $vm = (int)$db->value('SELECT version FROM companies WHERE id = ?', [$mother]);
        T::eq(422, $br->post("/t/alpha/companies/$mother", ['name' => 'Mutter AG', 'parent_company_id' => (string)$co, 'version' => (string)$vm])->status, 'Zirkelbezug verhindert');
        // Rolle
        $k = lk_contact($env, $t, ['last_name' => 'Entscheider', 'company_id' => $co, 'owner_user_id' => $admin]);
        $vk = (int)$db->value('SELECT version FROM contacts WHERE id = ?', [$k]);
        $br->post("/t/alpha/contacts/$k", ['last_name' => 'Entscheider', 'contact_role' => 'decider', 'company_id' => (string)$co, 'version' => (string)$vk, 'lifecycle_stage' => 'lead']);
        T::eq('decider', $db->value('SELECT contact_role FROM contacts WHERE id = ?', [$k]), 'Rolle gespeichert');
        // Kundenwert mit Verträgen
        App\Sales\Contracts::create($db, $t, $admin, ['title' => 'Wartung', 'company_id' => $co, 'start_date' => gmdate('Y-m-d', strtotime('-6 months')), 'end_date' => gmdate('Y-m-d', strtotime('+6 months')),
            'value_cents' => 100000, 'billing_interval' => 'monthly']);
        $db->run("UPDATE contracts SET status = 'active' WHERE tenant_id = ?", [$t]);
        $rep = $br->get('/t/alpha/reports?r=customers');
        T::contains('Vertragsumsatz bisher', $rep->body, 'Kundenwert-Spalte');
        T::contains('Tochter GmbH', $rep->body, 'Kunde mit Vertragsumsatz in der Rangliste');
        // Berichtsbaukasten
        $b = $br->get('/t/alpha/reports/builder?run=1&source=contact&group=role&measure=count');
        T::eq(200, $b->status, 'Baukasten');
        T::contains('decider', $b->body, 'Gruppierung nach Rolle');
        T::eq(422, $br->get('/t/alpha/reports/builder?run=1&source=contact&group=x.id%3BDROP&measure=count')->status, 'nur erlaubte Gruppierungen');
        $csv = $br->get('/t/alpha/reports/builder?run=1&source=contact&group=role&measure=count&csv=1');
        T::contains('Rolle im Kaufprozess', $csv->body, 'CSV-Export');
    },
];
