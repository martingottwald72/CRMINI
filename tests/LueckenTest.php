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
        T::eq('unknown', $db->value('SELECT email_consent FROM contacts WHERE id = ?', [$k]), 'ohne Double-Opt-In keine Einwilligung für den bekannten Kontakt (L2)');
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
        T::ok($db->value('SELECT id FROM cases WHERE id = ?', [$case]) !== null && $db->value('SELECT subject FROM cases WHERE id = ?', [$case]) !== 'Rückfrage', 'Ticket bleibt für Kennzahlen, Inhalt entfernt');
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
        $br->post('/t/alpha/snippets', ['title' => 'Eingang', 'body' => 'Guten Tag {{name}}, wir kümmern uns um {{ticket}}.', 'mode' => 'insert', 'channel' => 'service', 'active' => '1']);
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
    'Laufzeit-Abnahme: angenommenes Angebot setzt Chancenwert, Online-Annahme, planbare Termine, Punkte bei Änderung' => function () {
        extract(lk_setup());
        $db = $env->db;
        $now = utc_now();
        $vt = $env->teamId($t, 'Vertrieb');
        $co = $env->company($t, 'Kunde W GmbH', $cons, $vt);
        $k = lk_contact($env, $t, ['email' => 'einkauf@kunde-w.de', 'company_id' => $co, 'owner_user_id' => $cons, 'team_id' => $vt]);
        $st = $db->one("SELECT id, pipeline_id FROM pipeline_stages WHERE tenant_id = ? AND kind = 'open' ORDER BY position LIMIT 1", [$t]);
        $mkOpp = fn(string $title) => $db->insert('opportunities', ['tenant_id' => $t, 'title' => $title, 'company_id' => $co, 'contact_id' => $k, 'pipeline_id' => $st['pipeline_id'],
            'stage_id' => $st['id'], 'currency' => 'EUR', 'amount_cents' => 0, 'probability' => 20, 'owner_user_id' => $cons, 'team_id' => $vt, 'created_at' => $now, 'updated_at' => $now]);
        $br = $env->browser();
        $br->login('berater@alpha.de');
        $mkQuote = function (int $opp, string $price) use ($br, $db, $t) {
            $r = $br->post('/t/alpha/quotes', ['opportunity_id' => (string)$opp, 'title' => 'Angebot', 'currency' => 'EUR', 'valid_until' => gmdate('Y-m-d', time() + 20 * 86400),
                'item_product' => [''], 'item_desc' => ['Beratung'], 'item_qty' => ['1'], 'item_price' => [$price], 'item_discount' => ['0'], 'item_tax' => ['19']]);
            T::eq(303, $r->status, 'Angebot angelegt');
            return $db->one('SELECT * FROM quotes WHERE tenant_id = ? AND opportunity_id = ?', [$t, $opp]);
        };
        // 1. intern angenommen → Chance gewonnen mit Angebotswert
        $o1 = $mkOpp('Intern');
        $q1 = $mkQuote($o1, '4.500,00');
        T::eq(303, $br->post("/t/alpha/quotes/{$q1['id']}/status", ['status' => 'sent', 'version' => (string)$q1['version']])->status, 'versendet');
        $q1 = $db->one('SELECT * FROM quotes WHERE id = ?', [$q1['id']]);
        T::eq(303, $br->post("/t/alpha/quotes/{$q1['id']}/status", ['status' => 'accepted', 'version' => (string)$q1['version']])->status, 'angenommen');
        $o = $db->one('SELECT o.amount_cents, s.kind FROM opportunities o JOIN pipeline_stages s ON s.id = o.stage_id WHERE o.id = ?', [$o1]);
        T::eq(450000, (int)$o['amount_cents'], 'Chancenwert = Netto des Angebots');
        T::eq('won', $o['kind'], 'gewonnen');
        T::contains('4.500', (string)$br->get('/t/alpha/reports')->body, 'Berichte zeigen den gewonnenen Umsatz');
        // 2. Online-Annahme durch den Kunden
        $o2 = $mkOpp('Online');
        $q2 = $mkQuote($o2, '1.234,56');
        T::eq(303, $br->post("/t/alpha/quotes/{$q2['id']}/send", ['to_email' => 'einkauf@kunde-w.de', 'version' => (string)$q2['version'], 'message' => 'Bitte prüfen.'])->status, 'per Mail versendet');
        $body = (string)$db->value("SELECT body FROM outbound_messages WHERE to_email = 'einkauf@kunde-w.de' ORDER BY id DESC");
        T::ok(preg_match('#/q/([A-Za-z0-9_-]+)#', $body, $m) === 1, 'Link in der Mail');
        $pub = $env->browser();
        T::contains('Verbindlich annehmen', $pub->get('/q/' . $m[1])->body, 'Annahme-Formular');
        T::eq(422, $pub->post('/q/' . $m[1] . '/accept', ['name' => 'Al'])->status, 'Name und Bestätigung nötig');
        T::eq(419, $pub->post('/q/' . $m[1] . '/accept', ['name' => 'Anna Einkauf', 'confirm' => '1'], false)->status, 'ohne CSRF abgelehnt');
        $r = $pub->post('/q/' . $m[1] . '/accept', ['name' => 'Anna Einkauf', 'confirm' => '1']);
        T::eq(200, $r->status, 'angenommen');
        T::contains('Vielen Dank', $r->body, 'Bestätigung');
        T::eq('accepted', $db->value('SELECT status FROM quotes WHERE id = ?', [$q2['id']]), 'Status angenommen');
        $o = $db->one('SELECT o.amount_cents, s.kind FROM opportunities o JOIN pipeline_stages s ON s.id = o.stage_id WHERE o.id = ?', [$o2]);
        T::eq(123456, (int)$o['amount_cents'], 'Chancenwert gesetzt');
        T::eq('won', $o['kind'], 'Chance gewonnen');
        T::eq(1, (int)$db->value("SELECT COUNT(*) FROM notifications WHERE tenant_id = ? AND user_id = ? AND text LIKE '%online angenommen%'", [$t, $cons]), 'Verantwortliche benachrichtigt');
        T::eq(1, (int)$db->value("SELECT COUNT(*) FROM audit_log WHERE tenant_id = ? AND action = 'quote.accepted_online'", [$t]), 'protokolliert');
        $meta = json_decode((string)$db->value("SELECT meta FROM audit_log WHERE tenant_id = ? AND action = 'quote.accepted_online'", [$t]), true);
        T::ok(strlen((string)($meta['doc_sha256'] ?? '')) === 64 && str_ends_with((string)($meta['ip'] ?? ''), '.0'), 'Nachweis mit Prüfsumme und gekürzter IP');
        T::eq(404, $pub->post('/q/' . $m[1] . '/accept', ['name' => 'Anna Einkauf', 'confirm' => '1'])->status, 'kein zweites Mal');
        T::notContains('Verbindlich annehmen', $pub->get('/q/' . $m[1])->body, 'Formular weg');
        // 3. Termine und Anrufe planen
        $r = $br->post('/t/alpha/activities', ['type' => 'meeting', 'subject' => 'Workshop-Termin vor Ort', 'due_at' => gmdate('Y-m-d\TH:i', time() + 3 * 86400), 'company_id' => (string)$co, 'back' => "/t/alpha/companies/$co"]);
        T::eq(303, $r->status, 'Termin gespeichert');
        $a = $db->one("SELECT * FROM activities WHERE tenant_id = ? AND subject = 'Workshop-Termin vor Ort'", [$t]);
        T::ok($a['due_at'] !== null && $a['done_at'] === null, 'Termin geplant, nicht erledigt');
        T::contains('Workshop-Termin vor Ort', $br->get('/t/alpha/tasks')->body, 'in Aufgaben');
        $br->post('/t/alpha/activities', ['type' => 'call', 'subject' => 'Anruf gerade geführt', 'company_id' => (string)$co, 'back' => "/t/alpha/companies/$co"]);
        T::ok($db->value("SELECT done_at FROM activities WHERE tenant_id = ? AND subject = 'Anruf gerade geführt'", [$t]) !== null, 'Anruf ohne Datum = dokumentiert');
        $br->post('/t/alpha/activities', ['type' => 'call', 'plan' => '1', 'subject' => 'Ohne Zeit', 'company_id' => (string)$co, 'back' => "/t/alpha/companies/$co"]);
        T::eq(0, (int)$db->value("SELECT COUNT(*) FROM activities WHERE tenant_id = ? AND subject = 'Ohne Zeit'", [$t]), 'geplanter Anruf braucht Zeitpunkt');
        // 4. Punkte bei Änderung neu, MQL-Aufgabe mit Namen
        $db->insert('workflow_rules', ['tenant_id' => $t, 'name' => 'MQL', 'trigger_event' => 'contact.lifecycle_changed', 'match_mode' => 'all',
            'conditions' => json_encode([['field' => 'lifecycle_stage', 'op' => 'eq', 'value' => 'mql']]), 'actions' => json_encode([['type' => 'create_task', 'subject' => 'MQL übernehmen: {{name}}', 'due_days' => 1]]),
            'is_active' => 1, 'priority' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $db->insert('scoring_rules', ['tenant_id' => $t, 'entity' => 'contact', 'field' => 'position', 'op' => 'contains', 'value' => 'Geschäftsführ', 'points' => 60, 'created_at' => $now, 'updated_at' => $now]);
        $p = lk_contact($env, $t, ['first_name' => 'Petra', 'last_name' => 'Punkt', 'email' => 'petra@kunde-w.de', 'lifecycle_stage' => 'lead', 'owner_user_id' => $cons, 'team_id' => $vt]);
        $ver = (int)$db->value('SELECT version FROM contacts WHERE id = ?', [$p]);
        $r = $br->post("/t/alpha/contacts/$p", ['first_name' => 'Petra', 'last_name' => 'Punkt', 'email' => 'petra@kunde-w.de', 'position' => 'Geschäftsführerin', 'lifecycle_stage' => 'lead', 'version' => (string)$ver]);
        T::eq(303, $r->status, 'Kontakt geändert');
        T::eq('mql', $db->value('SELECT lifecycle_stage FROM contacts WHERE id = ?', [$p]), 'MQL nach Änderung');
        T::eq(1, (int)$db->value("SELECT COUNT(*) FROM activities WHERE tenant_id = ? AND subject = 'MQL übernehmen: Petra Punkt'", [$t]), 'Aufgabe mit Namen');
    },
    'Prüfung Lückenschluss L1–L4: vollständige Anonymisierung, keine Fremd-Einwilligung, Sichtbereich bei Auto-Aufnahme, Warteliste' => function () {
        extract(lk_setup());
        $db = $env->db;
        $now = utc_now();
        // L1: Person mit Spuren in vielen Tabellen
        $k = lk_contact($env, $t, ['first_name' => 'Gerda', 'last_name' => 'Geheimnis', 'email' => 'gerda@geheim-mail.de', 'owner_user_id' => $admin]);
        $l = $env->lead($t, 'Anfrage', $admin);
        $db->run("UPDATE leads SET email = 'gerda.privat@andere-mail.de', contact_id = ? WHERE id = ?", [$k, $l]);
        $case = App\Service\Cases::create($db, $t, $admin, ['subject' => 'Gerda Geheimnis ruft an', 'description' => 'Bitte Gerda Geheimnis unter 0171 555 zurückrufen', 'contact_id' => $k, 'owner_user_id' => $admin]);
        $db->run("UPDATE cases SET csat_comment = 'Gerda Geheimnis war zufrieden' WHERE id = ?", [$case]);
        $db->insert('case_messages', ['tenant_id' => $t, 'case_id' => $case, 'direction' => 'in', 'from_email' => 'gerda@geheim-mail.de', 'body' => 'Gruß, Gerda Geheimnis, Tel. 0171 555', 'created_at' => $now, 'updated_at' => $now]);
        $db->insert('activities', ['tenant_id' => $t, 'type' => 'system', 'subject' => 'Angebot A-1 an gerda@geheim-mail.de versendet', 'done_at' => $now, 'owner_user_id' => $admin, 'created_at' => $now, 'updated_at' => $now]);
        App\Support\Notifications::add($db, $t, $admin, 'Neuer Lead: Gerda Geheimnis', '/leads/' . $l);
        $db->insert('audit_log', ['tenant_id' => $t, 'actor_user_id' => $admin, 'action' => 'quote.sent', 'resource' => 'quote', 'record_id' => 1, 'meta' => json_encode(['to' => 'gerda@geheim-mail.de']), 'created_at' => $now]);
        $db->insert('audit_log', ['tenant_id' => $t, 'actor_user_id' => $admin, 'action' => 'attachment.removed', 'resource' => 'contact', 'record_id' => $k, 'meta' => json_encode(['file' => 'Ausweis-Kopie.pdf']), 'created_at' => $now]);
        $db->insert('sync_mutations', ['tenant_id' => $t, 'token_id' => 1, 'mutation_id' => uuid_v4(), 'result' => json_encode(['email' => 'gerda@geheim-mail.de']), 'created_at' => $now]);
        App\Support\Privacy::anonymize($db, $t, 'contact', $k, $admin, sys_get_temp_dir());
        // Volltextsuche über alle Tabellen
        $tables = $db->driver === 'sqlite'
            ? array_column($db->all("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'"), 'name')
            : array_column($db->all('SELECT table_name AS name FROM information_schema.tables WHERE table_schema = DATABASE()'), 'name');
        $hits = [];
        foreach ($tables as $tbl) {
            $cols = $db->driver === 'sqlite'
                ? array_column($db->all("PRAGMA table_info($tbl)"), 'name')
                : array_column($db->all('SELECT column_name AS name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ?', [$tbl]), 'name');
            foreach ($db->all("SELECT * FROM $tbl") as $row) {
                foreach ($cols as $col) {
                    $v = (string)($row[$col] ?? $row[strtolower($col)] ?? '');
                    foreach (['geheim-mail', 'andere-mail', 'Geheimnis', 'Ausweis-Kopie', '0171 555'] as $needle) {
                        if (stripos($v, $needle) !== false) {
                            $hits[] = "$tbl.$col: $needle";
                        }
                    }
                }
            }
        }
        T::eq([], array_values(array_unique($hits)), 'keine Klartextreste der Person in irgendeiner Tabelle');
        T::ok($db->value('SELECT anonymized_at FROM leads WHERE id = ?', [$l]) !== null, 'verknüpfter Lead mit anderer Adresse anonymisiert');
        // L2: Formular ohne Double-Opt-In erteilt keine Einwilligung für Bestandskontakte
        $bk = lk_contact($env, $t, ['email' => 'bestand@kunde-l2.de', 'email_consent' => 'unknown', 'owner_user_id' => $admin]);
        $f = lk_form($env, $t, 'lead', 0);
        $pub = $env->browser();
        $pub->get('/f/' . $f['public_token']);
        $pub->post('/f/' . $f['public_token'], ['name' => 'Fremder', 'email' => 'bestand@kunde-l2.de', 'consent' => '1', 'message' => 'x']);
        T::eq('unknown', $db->value('SELECT email_consent FROM contacts WHERE id = ?', [$bk]), 'Bestandskontakt ohne Bestätigung unverändert');
        $fd = lk_form($env, $t, 'lead', 1);
        Forms::submit($db, $fd, ['name' => 'Bestand', 'email' => 'bestand@kunde-l2.de', 'consent' => '1']);
        $body = (string)$db->value("SELECT body FROM outbound_messages WHERE to_email = 'bestand@kunde-l2.de' ORDER BY id DESC");
        T::ok(preg_match('#/f/confirm/([A-Za-z0-9_-]+)#', $body, $mm) === 1, 'Bestätigungslink');
        Forms::confirm($db, $mm[1]);
        T::eq('granted', $db->value('SELECT email_consent FROM contacts WHERE id = ?', [$bk]), 'mit Double-Opt-In erteilt');
        // L3: Auto-Aufnahme nur im Sichtbereich der verantwortlichen Person
        $vt = $env->teamId($t, 'Vertrieb');
        $pt = $env->teamId($t, 'Projekte');
        $seg = $db->insert('segments', ['tenant_id' => $t, 'name' => 'Lübeck', 'entity' => 'contact', 'match_mode' => 'all', 'rules' => json_encode([['field' => 'city', 'op' => 'eq', 'value' => 'Lübeck']]), 'created_at' => $now, 'updated_at' => $now]);
        $mine = lk_contact($env, $t, ['email' => 'eigen@luebeck-kunde.de', 'city' => 'Lübeck', 'owner_user_id' => $cons, 'team_id' => $vt]);
        $foreign = lk_contact($env, $t, ['email' => 'fremd@luebeck-kunde.de', 'city' => 'Lübeck', 'owner_user_id' => $other, 'team_id' => $pt]);
        $camp = $db->insert('campaigns', ['tenant_id' => $t, 'name' => 'Auto', 'type' => 'email', 'status' => 'active', 'segment_id' => $seg, 'auto_enroll' => 1, 'auto_enroll_user_id' => $cons, 'owner_user_id' => $cons, 'team_id' => $vt, 'created_at' => $now, 'updated_at' => $now]);
        App\Marketing\Campaigns::autoEnroll($db);
        T::eq(1, (int)$db->value('SELECT COUNT(*) FROM campaign_members WHERE campaign_id = ? AND contact_id = ?', [$camp, $mine]), 'eigener Kontakt aufgenommen');
        T::eq(0, (int)$db->value('SELECT COUNT(*) FROM campaign_members WHERE campaign_id = ? AND contact_id = ?', [$camp, $foreign]), 'fremder Kontakt nicht aufgenommen');
        // L4: manuelle Anmeldung beachtet Kapazität, Absage lässt nachrücken
        $ev = $db->insert('campaigns', ['tenant_id' => $t, 'name' => 'Seminar', 'type' => 'event', 'status' => 'active', 'capacity' => 1, 'owner_user_id' => $admin, 'created_at' => $now, 'updated_at' => $now]);
        $p1 = lk_contact($env, $t, ['email' => 'p1@seminar-kunde.de', 'owner_user_id' => $admin]);
        $p2 = lk_contact($env, $t, ['email' => 'p2@seminar-kunde.de', 'owner_user_id' => $admin]);
        App\Marketing\Campaigns::enroll($db, $t, $ev, [$p1, $p2], [], 'manual');
        [$m1, $m2] = array_map('intval', array_column($db->all('SELECT id FROM campaign_members WHERE campaign_id = ? ORDER BY id', [$ev]), 'id'));
        $br = $env->browser();
        $br->login('chef@alpha.de');
        $br->post("/t/alpha/campaigns/$ev/members/$m1/status", ['status' => 'registered']);
        $br->post("/t/alpha/campaigns/$ev/members/$m2/status", ['status' => 'registered']);
        T::eq('registered', $db->value('SELECT status FROM campaign_members WHERE id = ?', [$m1]), 'erster Platz');
        T::eq('waitlisted', $db->value('SELECT status FROM campaign_members WHERE id = ?', [$m2]), 'manuell: bei voller Kapazität Warteliste');
        $br->post("/t/alpha/campaigns/$ev/members/$m1/status", ['status' => 'excluded']);
        T::eq('registered', $db->value('SELECT status FROM campaign_members WHERE id = ?', [$m2]), 'nach Absage nachgerückt');
        // L7–L9
        T::eq(404, $env->browser()->get('/hilfe/beta')->status, 'Hilfeseite ohne veröffentlichte Artikel verrät den Mandanten nicht');
        T::eq('Rechnungfdp.exe', App\Support\Attachments::cleanName("Rechnung\u{202E}fdp.exe"), 'Schreibrichtungszeichen entfernt');
        $fid = $db->insert('custom_fields', ['tenant_id' => $t, 'resource' => 'contact', 'field_key' => 'umsatz', 'label' => 'Umsatz', 'type' => 'number', 'position' => 1, 'created_at' => $now]);
        $r = $br->post("/t/alpha/custom/contact/$p1", ['cf' => [$fid => '1e999']]);
        T::eq(0, (int)$db->value('SELECT COUNT(*) FROM custom_values WHERE field_id = ?', [$fid]), 'unendliche Zahl abgelehnt');
    },
    'Laufzeit-Abnahme Rest: Leadansicht, Kundenpflege-Tage, Kündigungsquote, CSV in Euro, Angebotsexport, Firmenseite, Einzelmail, Dublettenwarnung' => function () {
        extract(lk_setup());
        $db = $env->db;
        $now = utc_now();
        $vt = $env->teamId($t, 'Vertrieb');
        $br = $env->browser();
        $br->login('chef@alpha.de');
        // Leadansicht
        $l = $env->lead($t, 'Anfrage Lübeck', $admin);
        $db->run("UPDATE leads SET score = 42, email = 'lead@kunde-r.de', email_consent = 'granted' WHERE id = ?", [$l]);
        $page = $br->get("/t/alpha/leads/$l")->body;
        T::contains('Punkte', $page, 'Punkte am Lead');
        T::contains('42', $page, 'Punktzahl');
        T::contains('erteilt', $page, 'Werbeeinwilligung am Lead');
        // Kundenpflege-Tage
        $r = $br->post('/t/alpha/settings', ['section' => 'sla', 'business_hours' => '', 'care_days' => '120',
            'first' => ['low' => '480', 'normal' => '240', 'high' => '60', 'urgent' => '30'], 'resolution' => ['low' => '4800', 'normal' => '2400', 'high' => '480', 'urgent' => '240']]);
        T::eq('120', App\Support\Settings::get($db, $t, 'care_days'), 'Kundenpflege-Tage einstellbar');
        // Kündigungsquote auch bei jungen Verträgen
        $co = $env->company($t, 'Kunde R GmbH', $admin);
        foreach ([['V-1', 'active', null], ['V-2', 'cancelled', $now]] as [$no, $st, $ca]) {
            $db->insert('contracts', ['tenant_id' => $t, 'number' => $no, 'title' => 'Wartung', 'company_id' => $co, 'status' => $st, 'start_date' => gmdate('Y-m-d', time() - 60 * 86400),
                'value_cents' => 10000, 'cancelled_at' => $ca, 'owner_user_id' => $admin, 'created_at' => $now, 'updated_at' => $now]);
        }
        T::ok(preg_match('#<div class="value">50 %</div><div class="label">Kündigungsquote#', (string)$br->get('/t/alpha/reports?r=customers')->body) === 1, 'Kündigungsquote 50 % statt „–“');
        // CSV in Euro, Angebots- und Auftragsexport
        $st = $db->one("SELECT id, pipeline_id FROM pipeline_stages WHERE tenant_id = ? AND kind = 'open' ORDER BY position LIMIT 1", [$t]);
        $db->insert('opportunities', ['tenant_id' => $t, 'title' => 'Chance R', 'company_id' => $co, 'pipeline_id' => $st['pipeline_id'], 'stage_id' => $st['id'], 'currency' => 'EUR',
            'amount_cents' => 123456, 'probability' => 20, 'owner_user_id' => $admin, 'created_at' => $now, 'updated_at' => $now]);
        $csv = $br->get('/t/alpha/export/opportunities')->body;
        T::contains('1234,56', $csv, 'Betrag in Euro');
        T::notContains('(Cent)', $csv, 'keine Cent-Spalte');
        T::eq(200, $br->get('/t/alpha/export/quotes')->status, 'Angebotsexport');
        T::eq(200, $br->get('/t/alpha/export/orders')->status, 'Auftragsexport');
        $ro = $env->browser();
        $ro->login('service@alpha.de');
        T::eq(403, $ro->get('/t/alpha/export/quotes')->status, 'ohne Exportrecht verweigert');
        // Firmenseite mit Geschäft und Kundenwert
        $cpage = $br->get("/t/alpha/companies/$co")->body;
        T::contains('Geschäft mit diesem Kunden', $cpage, 'Abschnitt Geschäft');
        T::contains('Kundenwert bisher', $cpage, 'Kundenwert');
        // Einzelmail
        $k = lk_contact($env, $t, ['first_name' => 'Rita', 'last_name' => 'Rund', 'email' => 'rita@kunde-r.de', 'owner_user_id' => $admin]);
        T::contains('E-Mail schreiben', $br->get("/t/alpha/contacts/$k")->body, 'Formular am Kontakt');
        T::eq(303, $br->post("/t/alpha/mail/contact/$k", ['subject' => 'Ihr Termin', 'body' => 'Guten Tag, anbei die Unterlagen.'])->status, 'gesendet');
        T::eq(1, (int)$db->value("SELECT COUNT(*) FROM outbound_messages WHERE tenant_id = ? AND to_email = 'rita@kunde-r.de' AND is_marketing = 0 AND contact_id = ?", [$t, $k]), 'in der Warteschlange');
        T::eq(1, (int)$db->value("SELECT COUNT(*) FROM activities WHERE tenant_id = ? AND contact_id = ? AND type = 'email' AND subject = 'E-Mail: Ihr Termin'", [$t, $k]), 'im Verlauf');
        $db->run('UPDATE contacts SET do_not_contact = 1 WHERE id = ?', [$k]);
        $br->post("/t/alpha/mail/contact/$k", ['subject' => 'Noch was', 'body' => 'x']);
        T::eq(1, (int)$db->value("SELECT COUNT(*) FROM outbound_messages WHERE tenant_id = ? AND to_email = 'rita@kunde-r.de'", [$t]), 'Sperrvermerk verhindert Versand');
        $bb = $env->browser();
        $bb->login('chef@beta.de');
        T::eq(404, $bb->post("/t/beta/mail/contact/$k", ['subject' => 'a', 'body' => 'b'])->status, 'fremder Mandant');
        // Dublettenwarnung
        $r = $br->post('/t/alpha/contacts', ['first_name' => 'Rita', 'last_name' => 'Rund', 'email' => 'RITA@kunde-r.de']);
        T::eq(422, $r->status, 'Warnung bei bekannter Adresse');
        T::contains('Trotzdem neu anlegen', $r->body, 'Ausweg angeboten');
        T::eq(303, $br->post('/t/alpha/contacts', ['first_name' => 'Rita', 'last_name' => 'Rund', 'email' => 'rita@kunde-r.de', 'allow_duplicate' => '1'])->status, 'bewusst angelegt');
    },
    'Nachprüfung N1–N5: Schwärzen nur bei der Person, Zuweisen nur im eigenen Team, Warteliste unter Gleichzeitigkeit' => function () {
        extract(lk_setup());
        $db = $env->db;
        $now = utc_now();
        // N1: Namensvetter und Allerweltswort bleiben unberührt
        $anna = lk_contact($env, $t, ['first_name' => 'Anna', 'last_name' => 'Schmidt', 'email' => 'anna1@kunde-n.de', 'phone' => '0431 111', 'owner_user_id' => $admin]);
        $vetter = lk_contact($env, $t, ['first_name' => 'Anna', 'last_name' => 'Schmidt', 'email' => 'anna2@andere-n.de', 'owner_user_id' => $admin]);
        $db->insert('activities', ['tenant_id' => $t, 'type' => 'call', 'subject' => 'Anruf Anna Schmidt wegen Angebot', 'body' => 'privat', 'contact_id' => $vetter, 'done_at' => $now, 'owner_user_id' => $admin, 'created_at' => $now, 'updated_at' => $now]);
        $db->insert('activities', ['tenant_id' => $t, 'type' => 'system', 'subject' => 'Angebot Q-1 versendet', 'done_at' => $now, 'owner_user_id' => $admin, 'created_at' => $now, 'updated_at' => $now]);
        App\Support\Notifications::add($db, $t, $admin, 'Neuer Kontakt: Anna Schmidt', '/contacts/' . $vetter);
        $st = $db->one("SELECT id, pipeline_id FROM pipeline_stages WHERE tenant_id = ? AND kind = 'open' ORDER BY position LIMIT 1", [$t]);
        $opp = $db->insert('opportunities', ['tenant_id' => $t, 'title' => 'Workshop', 'contact_id' => $anna, 'pipeline_id' => $st['pipeline_id'], 'stage_id' => $st['id'], 'currency' => 'EUR', 'probability' => 10, 'owner_user_id' => $admin, 'created_at' => $now, 'updated_at' => $now]);
        $act = $db->insert('activities', ['tenant_id' => $t, 'type' => 'call', 'subject' => 'Telefonat mit SCHMIDT, Tel. 0431 111', 'body' => 'Frau Schmidt wohnt in Kiel', 'contact_id' => $anna, 'opportunity_id' => $opp, 'done_at' => $now, 'owner_user_id' => $admin, 'created_at' => $now, 'updated_at' => $now]);
        // Angreifer nennt sich „Angebot“
        $troll = lk_contact($env, $t, ['first_name' => 'Angebot', 'last_name' => 'versendet', 'email' => 'troll@kunde-n.de', 'owner_user_id' => $admin]);
        App\Support\Privacy::anonymize($db, $t, 'contact', $troll, $admin, sys_get_temp_dir());
        App\Support\Privacy::anonymize($db, $t, 'contact', $anna, $admin, sys_get_temp_dir());
        T::eq('Anruf Anna Schmidt wegen Angebot', $db->value("SELECT subject FROM activities WHERE contact_id = ?", [$vetter]), 'Verlauf des Namensvetters unverändert');
        T::eq('privat', $db->value("SELECT body FROM activities WHERE contact_id = ?", [$vetter]), 'Notiz des Namensvetters unverändert');
        T::eq('Neuer Kontakt: Anna Schmidt', $db->value('SELECT text FROM notifications WHERE link = ?', ['/contacts/' . $vetter]), 'Benachrichtigung des Namensvetters unverändert');
        T::eq('Angebot Q-1 versendet', $db->value("SELECT subject FROM activities WHERE subject LIKE 'Angebot Q-1%'"), 'Allerweltswort bleibt');
        $a = $db->one('SELECT subject, body FROM activities WHERE id = ?', [$act]);
        T::ok(stripos($a['subject'], 'schmidt') === false && !str_contains($a['subject'], '0431') && $a['body'] === null, 'eigener Verlauf an der Chance geschwärzt (Großschreibung, Telefon), Notiz entfernt');
        // N3: Teamleitung kann keine Verantwortliche außerhalb des eigenen Teams eintragen
        $tl = $env->user('teamleitung@alpha.de');
        $env->member($t, $tl, 'teamlead', 'Vertrieb');
        $br = $env->browser();
        $br->login('teamleitung@alpha.de');
        $seg = $db->insert('segments', ['tenant_id' => $t, 'name' => 'Alle', 'entity' => 'contact', 'match_mode' => 'all', 'rules' => '[]', 'created_at' => $now, 'updated_at' => $now]);
        $r = $br->post('/t/alpha/campaigns', ['name' => 'Umgehung', 'type' => 'email', 'segment_id' => (string)$seg, 'auto_enroll' => '1', 'owner_user_id' => (string)$other,
            'team_id' => (string)$env->teamId($t, 'Projekte'), 'budget' => '', 'actual_cost' => '', 'expected_revenue' => '']);
        T::eq(422, $r->status, 'Verantwortliche außerhalb des eigenen Teams abgelehnt');
        T::eq(0, (int)$db->value("SELECT COUNT(*) FROM campaigns WHERE tenant_id = ? AND name = 'Umgehung'", [$t]), 'nicht angelegt');
        // Verantwortliche aus dem eigenen Team mit größerem Sichtbereich (Administration) erweitert die Auto-Aufnahme nicht
        $fremd = lk_contact($env, $t, ['email' => 'fremd@team-n.de', 'owner_user_id' => $other, 'team_id' => $env->teamId($t, 'Projekte')]);
        $eigen = lk_contact($env, $t, ['email' => 'eigen@team-n.de', 'owner_user_id' => $tl, 'team_id' => $env->teamId($t, 'Vertrieb')]);
        $r = $br->post('/t/alpha/campaigns', ['name' => 'Mit Chef', 'type' => 'email', 'segment_id' => (string)$seg, 'auto_enroll' => '1', 'owner_user_id' => (string)$admin,
            'team_id' => (string)$env->teamId($t, 'Vertrieb'), 'budget' => '', 'actual_cost' => '', 'expected_revenue' => '']);
        T::eq(303, $r->status, 'Person aus dem eigenen Team erlaubt');
        $cid = (int)$db->value("SELECT id FROM campaigns WHERE tenant_id = ? AND name = 'Mit Chef'", [$t]);
        T::eq($tl, (int)$db->value('SELECT auto_enroll_user_id FROM campaigns WHERE id = ?', [$cid]), 'eingeschaltet von der Teamleitung');
        $db->run("UPDATE campaigns SET status = 'active' WHERE id = ?", [$cid]);
        App\Marketing\Campaigns::autoEnroll($db);
        T::eq(1, (int)$db->value('SELECT COUNT(*) FROM campaign_members WHERE campaign_id = ? AND contact_id = ?', [$cid, $eigen]), 'Kontakt des eigenen Teams aufgenommen');
        T::eq(0, (int)$db->value('SELECT COUNT(*) FROM campaign_members WHERE campaign_id = ? AND contact_id = ?', [$cid, $fremd]), 'Kontakt eines fremden Teams nicht aufgenommen');
        // P1: unveränderte fremde Verantwortliche hindert die Teamleitung nicht am Speichern
        $k = lk_contact($env, $t, ['first_name' => 'Kim', 'last_name' => 'Kunde', 'email' => 'kim@kunde-p.de', 'owner_user_id' => $other, 'team_id' => $env->teamId($t, 'Vertrieb')]);
        $ver = (int)$db->value('SELECT version FROM contacts WHERE id = ?', [$k]);
        $r = $br->post("/t/alpha/contacts/$k", ['first_name' => 'Kim', 'last_name' => 'Kunde-Neu', 'email' => 'kim@kunde-p.de', 'lifecycle_stage' => 'lead', 'version' => (string)$ver,
            'owner_user_id' => (string)$other, 'team_id' => (string)$env->teamId($t, 'Vertrieb')]);
        T::eq(303, $r->status, 'Speichern mit unveränderter Zuständigkeit');
        T::eq('Kunde-Neu', $db->value('SELECT last_name FROM contacts WHERE id = ?', [$k]), 'gespeichert');
        // P2: Einzelmail nicht bei Widerruf oder Sperrliste
        $ba = $env->browser();
        $ba->login('chef@alpha.de');
        $rev = lk_contact($env, $t, ['email' => 'widerruf@kunde-p.de', 'email_consent' => 'revoked', 'owner_user_id' => $admin]);
        $sup = lk_contact($env, $t, ['email' => 'gesperrt@kunde-p.de', 'owner_user_id' => $admin]);
        $db->insert('suppressions', ['tenant_id' => $t, 'email_hash' => hash('sha256', 'gesperrt@kunde-p.de'), 'reason' => 'loeschung', 'created_at' => $now]);
        $ba->post("/t/alpha/mail/contact/$rev", ['subject' => 'Hallo', 'body' => 'x']);
        $ba->post("/t/alpha/mail/contact/$sup", ['subject' => 'Hallo', 'body' => 'x']);
        T::eq(0, (int)$db->value("SELECT COUNT(*) FROM outbound_messages WHERE tenant_id = ? AND to_email IN ('widerruf@kunde-p.de', 'gesperrt@kunde-p.de')", [$t]), 'kein Versand bei Widerruf oder Sperrliste');
        // N5: Ablauf/Workflow „angemeldet“ beachtet die Kapazität, Abmeldung lässt nachrücken
        $ev = $db->insert('campaigns', ['tenant_id' => $t, 'name' => 'Abend', 'type' => 'event', 'status' => 'active', 'capacity' => 1, 'owner_user_id' => $admin, 'created_at' => $now, 'updated_at' => $now]);
        $p1 = lk_contact($env, $t, ['email' => 'p1@abend-n.de', 'owner_user_id' => $admin]);
        $p2 = lk_contact($env, $t, ['email' => 'p2@abend-n.de', 'owner_user_id' => $admin]);
        App\Marketing\Campaigns::enroll($db, $t, $ev, [$p1, $p2], [], 'manual');
        [$m1, $m2] = array_map('intval', array_column($db->all('SELECT id FROM campaign_members WHERE campaign_id = ? ORDER BY id', [$ev]), 'id'));
        T::eq('registered', App\Marketing\Campaigns::changeStatus($db, $t, $m1, 'registered'), 'Platz 1');
        T::eq('waitlisted', App\Marketing\Campaigns::changeStatus($db, $t, $m2, 'registered'), 'automatisch: Warteliste');
        $tok = bin2hex(random_bytes(16));
        $db->insert('outbound_messages', ['tenant_id' => $t, 'to_email' => 'p1@abend-n.de', 'subject' => 'x', 'body' => 'x', 'status' => 'sent', 'is_marketing' => 1, 'token' => $tok,
            'campaign_id' => $ev, 'member_id' => $m1, 'contact_id' => $p1, 'created_at' => $now]);
        App\Marketing\Messages::unsubscribe($db, $tok);
        T::eq('registered', $db->value('SELECT status FROM campaign_members WHERE id = ?', [$m2]), 'nach Abmeldung nachgerückt');
        // N2: gleichzeitige Anmeldungen (MariaDB, sofern pcntl vorhanden)
        if ($db->driver === 'mysql' && function_exists('pcntl_fork')) {
            $ev2 = $db->insert('campaigns', ['tenant_id' => $t, 'name' => 'Ansturm', 'type' => 'event', 'status' => 'active', 'capacity' => 3, 'owner_user_id' => $admin, 'created_at' => $now, 'updated_at' => $now]);
            $ids = [];
            for ($i = 0; $i < 12; $i++) {
                $ids[] = lk_contact($env, $t, ['email' => "race$i@ansturm-n.de", 'owner_user_id' => $admin]);
            }
            App\Marketing\Campaigns::enroll($db, $t, $ev2, $ids, [], 'manual');
            $start = microtime(true) + 0.4;
            $pids = [];
            foreach (array_map('intval', array_column($db->all('SELECT id FROM campaign_members WHERE campaign_id = ?', [$ev2]), 'id')) as $mid) {
                $pid = pcntl_fork();
                if ($pid === 0) {
                    $cdb = App\Core\Db::fromConfig($env->cfg);
                    while (microtime(true) < $start) {
                        usleep(200);
                    }
                    try {
                        App\Marketing\Campaigns::register($cdb, $t, $mid);
                    } catch (Throwable) {
                    }
                    posix_kill(posix_getpid(), SIGKILL);
                }
                $pids[] = $pid;
            }
            foreach ($pids as $p) {
                pcntl_waitpid($p, $stt);
            }
            T::eq(3, (int)$db->value("SELECT COUNT(*) FROM campaign_members WHERE campaign_id = ? AND status = 'registered'", [$ev2]), 'keine Überbuchung bei 12 gleichzeitigen Anmeldungen');
            T::eq(9, (int)$db->value("SELECT COUNT(*) FROM campaign_members WHERE campaign_id = ? AND status = 'waitlisted'", [$ev2]), 'alle anderen auf der Warteliste');
        }
    },
    'Fachabnahme 2: Kosten je Lead, Prognose ab Versand, manueller MQL-Auslöser, Ticket-Zuweisung im Team, Auftragssuche, Fristen im Service-Bericht' => function () {
        extract(lk_setup());
        $db = $env->db;
        $now = utc_now();
        $vt = $env->teamId($t, 'Vertrieb');
        $br = $env->browser();
        $br->login('chef@alpha.de');
        // Kosten je Lead: überführter Lead zählt einmal
        $camp = $db->insert('campaigns', ['tenant_id' => $t, 'name' => 'Messe', 'type' => 'event', 'status' => 'active', 'actual_cost_cents' => 30000, 'owner_user_id' => $admin, 'created_at' => $now, 'updated_at' => $now]);
        $l = $env->lead($t, 'Messekontakt', $admin);
        $db->run('UPDATE leads SET campaign_id = ? WHERE id = ?', [$camp, $l]);
        App\Marketing\Campaigns::enroll($db, $t, $camp, [], [$l], 'manual');
        $db->run("UPDATE campaign_members SET status = 'converted' WHERE campaign_id = ?", [$camp]);
        $st = App\Marketing\Campaigns::stats($db, $t, $db->one('SELECT * FROM campaigns WHERE id = ?', [$camp]));
        T::eq(30000, $st['cost_per_lead_cents'], 'Kosten je Lead 300 € (nicht doppelt gezählt)');
        // Prognose ab Versand
        $co = $env->company($t, 'Kunde F GmbH', $admin);
        $stg = $db->one("SELECT id, pipeline_id FROM pipeline_stages WHERE tenant_id = ? AND kind = 'open' ORDER BY position LIMIT 1", [$t]);
        $opp = $db->insert('opportunities', ['tenant_id' => $t, 'title' => 'Wartung', 'company_id' => $co, 'pipeline_id' => $stg['pipeline_id'], 'stage_id' => $stg['id'], 'currency' => 'EUR',
            'amount_cents' => 0, 'probability' => 20, 'owner_user_id' => $admin, 'created_at' => $now, 'updated_at' => $now]);
        $br->post('/t/alpha/quotes', ['opportunity_id' => (string)$opp, 'title' => 'Wartung', 'currency' => 'EUR', 'valid_until' => gmdate('Y-m-d', time() + 20 * 86400),
            'item_product' => [''], 'item_desc' => ['Wartung'], 'item_qty' => ['1'], 'item_price' => ['2.000,00'], 'item_discount' => ['0'], 'item_tax' => ['19']]);
        $q = $db->one('SELECT * FROM quotes WHERE tenant_id = ? AND opportunity_id = ?', [$t, $opp]);
        T::eq(0, (int)$db->value('SELECT amount_cents FROM opportunities WHERE id = ?', [$opp]), 'Entwurf ändert den Chancenwert nicht');
        $br->post("/t/alpha/quotes/{$q['id']}/status", ['status' => 'sent', 'version' => (string)$q['version']]);
        T::eq(200000, (int)$db->value('SELECT amount_cents FROM opportunities WHERE id = ?', [$opp]), 'versendetes Angebot wird Chancenwert');
        // Auftragssuche
        $db->insert('orders', ['tenant_id' => $t, 'opportunity_id' => $opp, 'company_id' => $co, 'number' => 'AU-2026-077', 'title' => 'Wartung', 'amount_cents' => 200000,
            'ordered_at' => $now, 'owner_user_id' => $admin, 'created_at' => $now, 'updated_at' => $now]);
        T::contains('AU-2026-077', $br->get('/t/alpha/search?q=AU-2026-077')->body, 'Auftrag über Nummer auffindbar');
        // manueller MQL-Wechsel löst Workflow aus
        $db->insert('workflow_rules', ['tenant_id' => $t, 'name' => 'MQL', 'trigger_event' => 'contact.lifecycle_changed', 'match_mode' => 'all',
            'conditions' => json_encode([['field' => 'lifecycle_stage', 'op' => 'eq', 'value' => 'mql']]), 'actions' => json_encode([['type' => 'create_task', 'subject' => 'MQL von Hand: {{name}}', 'due_days' => 1]]),
            'is_active' => 1, 'priority' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $k = lk_contact($env, $t, ['first_name' => 'Clara', 'last_name' => 'Hand', 'email' => 'clara@kunde-f.de', 'lifecycle_stage' => 'lead', 'owner_user_id' => $admin]);
        $br->post("/t/alpha/contacts/$k", ['first_name' => 'Clara', 'last_name' => 'Hand', 'email' => 'clara@kunde-f.de', 'lifecycle_stage' => 'mql', 'version' => '1']);
        T::eq(1, (int)$db->value("SELECT COUNT(*) FROM activities WHERE tenant_id = ? AND subject = 'MQL von Hand: Clara Hand'", [$t]), 'Workflow auch bei manuellem Wechsel');
        // Ticket-Zuweisung durch Teamleitung nur im eigenen Team
        $tl = $env->user('tl@alpha.de');
        $env->member($t, $tl, 'teamlead', 'Vertrieb');
        $bt = $env->browser();
        $bt->login('tl@alpha.de');
        $r = $bt->post('/t/alpha/cases', ['subject' => 'Frage', 'priority' => 'normal', 'channel' => 'phone', 'assignee_user_id' => (string)$other]);
        T::eq(422, $r->status, 'Ticket nicht an Person außerhalb der eigenen Teams');
        // Fristen im Service-Bericht
        $case = App\Service\Cases::create($db, $t, $admin, ['subject' => 'Ohne Antwort', 'owner_user_id' => $admin]);
        $db->run('UPDATE cases SET first_response_due_at = ?, resolution_due_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() - 3600), gmdate('Y-m-d H:i:s', time() + 86400), $case]);
        $rep = $br->get('/t/alpha/reports?r=service')->body;
        T::ok(preg_match('#<div class="value">([1-9]\d*)</div><div class="label">[^<]*(Frist|überfällig)#u', $rep) === 1, 'verletzte Erstreaktionsfrist zählt als Frist überschritten');
    },
    'Fachabnahme 2 Rest: eigene Felder in Zielgruppe und Export, Dubletten über den Namen, Rundum-Verteilung, Kundenwert ohne Doppelzählung' => function () {
        extract(lk_setup());
        $db = $env->db;
        $now = utc_now();
        $br = $env->browser();
        $br->login('chef@alpha.de');
        // eigene Felder
        $fid = $db->insert('custom_fields', ['tenant_id' => $t, 'resource' => 'contact', 'field_key' => 'heimathafen', 'label' => 'Heimathafen', 'type' => 'text', 'position' => 1, 'created_at' => $now]);
        $k1 = lk_contact($env, $t, ['first_name' => 'Hanna', 'last_name' => 'Hafen', 'email' => 'hanna@kunde-r2.de', 'owner_user_id' => $admin]);
        $k2 = lk_contact($env, $t, ['first_name' => 'Ole', 'last_name' => 'Ost', 'email' => 'ole@kunde-r2.de', 'owner_user_id' => $admin]);
        $db->insert('custom_values', ['tenant_id' => $t, 'field_id' => $fid, 'record_id' => $k1, 'value' => 'Kiel', 'updated_at' => $now]);
        $db->insert('custom_values', ['tenant_id' => $t, 'field_id' => $fid, 'record_id' => $k2, 'value' => 'Lübeck', 'updated_at' => $now]);
        $rules = App\Marketing\Segments::validate('contact', [['field' => 'cf.heimathafen', 'op' => 'eq', 'value' => 'kiel']]);
        $ids = App\Marketing\Segments::ids($db, $t, ['entity' => 'contact', 'match_mode' => 'all', 'rules' => json_encode($rules)]);
        T::eq([$k1], $ids, 'Zielgruppe nach eigenem Feld');
        T::eq(422, (function () { try { App\Marketing\Segments::validate('contact', [['field' => "cf.x') OR 1=1 --", 'op' => 'eq', 'value' => '']]); return 200; } catch (App\Core\HttpException $e) { return $e->status; } })(), 'nur gültige Feldschlüssel');
        T::contains('Heimathafen (eigenes Feld)', $br->get('/t/alpha/segments/new')->body, 'Feld in der Auswahl');
        $csv = $br->get('/t/alpha/export/contacts')->body;
        T::contains('Heimathafen', $csv, 'Spalte im Export');
        T::contains('Lübeck', $csv, 'Wert im Export');
        T::notContains('_id', $csv, 'keine interne Kennung');
        $rep = $br->get("/t/alpha/reports/builder?run=1&source=contact&group=cf$fid&measure=count")->body;
        T::contains('Heimathafen (eigenes Feld)', $rep, 'eigenes Feld als Gruppierung im Berichtsbaukasten');
        T::contains('Lübeck', $rep, 'Gruppenwert');
        // Dubletten über den Namen
        $k3 = lk_contact($env, $t, ['first_name' => 'Hanna', 'last_name' => 'Hafen', 'email' => 'h.hafen@neue-firma-r2.de', 'owner_user_id' => $admin]);
        T::contains('Gleicher Name: Hanna Hafen', $br->get('/t/alpha/duplicates')->body, 'Namensdublette in der Liste');
        $r = $br->post('/t/alpha/contacts', ['first_name' => 'Hanna', 'last_name' => 'Hafen', 'email' => 'hanna.privat@mail-r2.de']);
        T::eq(422, $r->status, 'Warnung bei gleichem Namen');
        T::contains('Trotzdem neu anlegen', $r->body, 'Ausweg');
        // Rundum-Verteilung
        $vt = $env->teamId($t, 'Vertrieb');
        $area = $db->insert('areas', ['tenant_id' => $t, 'name' => 'Vertrieb Web', 'kind' => 'sales', 'default_team_id' => $vt, 'round_robin' => 1, 'position' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $areaRow = $db->one('SELECT * FROM areas WHERE id = ?', [$area]);
        $members = array_map('intval', array_column($db->all("SELECT m.user_id FROM team_members tm JOIN memberships m ON m.tenant_id = tm.tenant_id AND m.id = tm.membership_id WHERE tm.tenant_id = ? AND tm.team_id = ?", [$t, $vt]), 'user_id'));
        $got = [];
        for ($i = 0; $i < count($members); $i++) {
            $u = App\Crm\LeadRouting::assignee($db, $t, $areaRow);
            $got[] = $u;
            $db->insert('leads', ['tenant_id' => $t, 'title' => "RR $i", 'status' => 'new', 'priority' => 'normal', 'owner_user_id' => $u, 'created_at' => $now, 'updated_at' => $now]);
        }
        sort($got);
        sort($members);
        T::eq($members, $got, 'jedes Teammitglied bekommt reihum einen Lead');
        // Kundenwert: Vertrag aus Auftrag zählt die erste Laufzeit nicht doppelt
        $co = $env->company($t, 'Dampfer R2', $admin);
        $stg = $db->one("SELECT id, pipeline_id FROM pipeline_stages WHERE tenant_id = ? AND kind = 'won' LIMIT 1", [$t]);
        $opp = $db->insert('opportunities', ['tenant_id' => $t, 'title' => 'Wartung 12 Monate', 'company_id' => $co, 'pipeline_id' => $stg['pipeline_id'], 'stage_id' => $stg['id'], 'currency' => 'EUR',
            'amount_cents' => 1200000, 'probability' => 100, 'owner_user_id' => $admin, 'created_at' => $now, 'updated_at' => $now]);
        $ord = $db->insert('orders', ['tenant_id' => $t, 'opportunity_id' => $opp, 'company_id' => $co, 'number' => 'AU-R2-1', 'title' => 'Wartung', 'amount_cents' => 1200000, 'ordered_at' => $now, 'owner_user_id' => $admin, 'created_at' => $now, 'updated_at' => $now]);
        $db->insert('contracts', ['tenant_id' => $t, 'number' => 'V-R2-1', 'title' => 'Wartung', 'company_id' => $co, 'order_id' => $ord, 'status' => 'active', 'start_date' => gmdate('Y-m-d', time() - 150 * 86400),
            'renewal_term_months' => 12, 'value_cents' => 100000, 'billing_interval' => 'monthly', 'owner_user_id' => $admin, 'created_at' => $now, 'updated_at' => $now]);
        $biz = (function () use ($env, $t, $admin, $co) {
            $page = $env->browser();
            $page->login('chef@alpha.de');
            return $page->get("/t/alpha/companies/$co")->body;
        })();
        T::ok(preg_match('#<div class="value">12\.000,00 €</div><div class="label">Kundenwert bisher#u', $biz) === 1, 'Kundenwert = Auftrag, Vertrag in erster Laufzeit nicht zusätzlich');
    },
    'Grenzen geschlossen: Ticketstatus für Kunden über persönlichen Link, Kalender-Abo (ICS)' => function () {
        extract(lk_setup());
        $db = $env->db;
        $now = utc_now();
        // Kundenportal
        $case = App\Service\Cases::create($db, $t, $admin, ['subject' => 'Segel reißt', 'requester_email' => 'kapitaen@kunde-p2.de', 'requester_name' => 'Kapitän', 'owner_user_id' => $admin, 'assignee_user_id' => $admin]);
        App\Service\Cases::reply($db, $t, $db->one('SELECT * FROM cases WHERE id = ?', [$case]), $admin, 'Wir schicken morgen jemanden vorbei.');
        $body = (string)$db->value("SELECT body FROM outbound_messages WHERE to_email = 'kapitaen@kunde-p2.de' ORDER BY id DESC");
        T::ok(preg_match('#/ticket/([A-Za-z0-9_-]+)#', $body, $m) === 1, 'Link in der Antwortmail');
        T::notContains('/ticket/', (string)$db->value('SELECT body FROM case_messages WHERE case_id = ? ORDER BY id DESC', [$case]), 'Link nicht im gespeicherten Verlauf');
        $pub = $env->browser();
        $page = $pub->get('/ticket/' . $m[1]);
        T::eq(200, $page->status, 'Status ohne Anmeldung');
        T::contains('Wartet auf Kunde', $page->body, 'Status sichtbar');
        T::contains('morgen jemanden', $page->body, 'Verlauf sichtbar');
        $db->insert('case_messages', ['tenant_id' => $t, 'case_id' => $case, 'direction' => 'note', 'body' => 'INTERNE NOTIZ', 'created_at' => $now, 'updated_at' => $now]);
        T::notContains('INTERNE NOTIZ', $pub->get('/ticket/' . $m[1])->body, 'keine internen Notizen');
        T::eq(419, $pub->post('/ticket/' . $m[1], ['body' => 'x'], false)->status, 'CSRF');
        T::eq(303, $pub->post('/ticket/' . $m[1], ['body' => 'Danke, passt um 10 Uhr.'])->status, 'Antwort online');
        T::eq('open', $db->value('SELECT status FROM cases WHERE id = ?', [$case]), 'wieder in Bearbeitung');
        T::eq(1, (int)$db->value("SELECT COUNT(*) FROM notifications WHERE tenant_id = ? AND user_id = ? AND text LIKE 'Neue Kundennachricht%'", [$t, $admin]), 'Zuständige benachrichtigt');
        T::eq(404, $pub->get('/ticket/falsch' . $m[1])->status, 'falscher Link');
        $db->run('UPDATE cases SET portal_until = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() - 60), $case]);
        T::eq(404, $pub->get('/ticket/' . $m[1])->status, 'abgelaufen');
        // Kalender-Abo
        $db->insert('activities', ['tenant_id' => $t, 'type' => 'meeting', 'subject' => 'Werftbesuch; Abnahme', 'due_at' => gmdate('Y-m-d H:i:s', time() + 86400), 'assignee_user_id' => $admin, 'owner_user_id' => $admin, 'created_at' => $now, 'updated_at' => $now]);
        $db->insert('activities', ['tenant_id' => $t, 'type' => 'call', 'subject' => 'Fremder Anruf', 'due_at' => gmdate('Y-m-d H:i:s', time() + 86400), 'assignee_user_id' => $cons, 'owner_user_id' => $cons, 'created_at' => $now, 'updated_at' => $now]);
        $br = $env->browser();
        $br->login('chef@alpha.de');
        T::eq(303, $br->post('/t/alpha/devices/calendar')->status, 'Link erstellt');
        $dev = $br->get('/t/alpha/devices')->body;
        T::ok(preg_match('#/cal/([A-Za-z0-9_-]+)\.ics#', $dev, $cm) === 1, 'Link einmal angezeigt');
        T::notContains('/cal/', $br->get('/t/alpha/devices')->body, 'danach nicht mehr');
        $ics = $pub->get('/cal/' . $cm[1] . '.ics');
        T::eq(200, $ics->status, 'Abo abrufbar');
        T::contains('BEGIN:VCALENDAR', $ics->body, 'ICS-Format');
        T::contains('Termin: Werftbesuch\; Abnahme', $ics->body, 'eigener Termin, korrekt maskiert');
        T::notContains('Fremder Anruf', $ics->body, 'keine Termine anderer');
        $br->post('/t/alpha/devices/calendar', ['action' => 'stop']);
        T::eq(404, $pub->get('/cal/' . $cm[1] . '.ics')->status, 'nach Beenden ungültig');
    },
    'Prüfung Q1–Q5: Tickets verschiedener Personen nicht zusammenführen, Export-Spalten stabil und formelsicher, Kalender-Abo endet bei Sperre, Verteilung nur an aktive Konten' => function () {
        extract(lk_setup());
        $db = $env->db;
        $now = utc_now();
        $br = $env->browser();
        $br->login('chef@alpha.de');
        // Q1
        $a = App\Service\Cases::create($db, $t, $admin, ['subject' => 'Anna fragt', 'requester_email' => 'anna@kunde-q1.de', 'owner_user_id' => $admin]);
        $b = App\Service\Cases::create($db, $t, $admin, ['subject' => 'Bert fragt', 'requester_email' => 'bert@kunde-q1.de', 'owner_user_id' => $admin]);
        $an = $db->value('SELECT number FROM cases WHERE id = ?', [$a]);
        $br->post("/t/alpha/cases/$b/merge", ['target' => $an, 'version' => (string)$db->value('SELECT version FROM cases WHERE id = ?', [$b])]);
        T::eq(null, $db->value('SELECT merged_into_id FROM cases WHERE id = ?', [$b]), 'verschiedene Personen: nicht zusammengeführt');
        $b2 = App\Service\Cases::create($db, $t, $admin, ['subject' => 'Anna nochmal', 'requester_email' => 'ANNA@kunde-q1.de', 'owner_user_id' => $admin]);
        $br->post("/t/alpha/cases/$b2/merge", ['target' => $an, 'version' => (string)$db->value('SELECT version FROM cases WHERE id = ?', [$b2])]);
        T::eq($a, (int)$db->value('SELECT merged_into_id FROM cases WHERE id = ?', [$b2]), 'dieselbe Person: zusammengeführt');
        // Q2/Q3
        $db->insert('custom_fields', ['tenant_id' => $t, 'resource' => 'contact', 'field_key' => 'telefon2', 'label' => 'Telefon', 'type' => 'text', 'position' => 1, 'created_at' => $now]);
        $db->insert('custom_fields', ['tenant_id' => $t, 'resource' => 'contact', 'field_key' => 'formel', 'label' => '=HYPERLINK("http://x")', 'type' => 'text', 'position' => 2, 'created_at' => $now]);
        lk_contact($env, $t, ['first_name' => 'Ohne', 'last_name' => 'Telefon', 'email' => 'ohne@kunde-q1.de', 'owner_user_id' => $admin]);
        lk_contact($env, $t, ['first_name' => 'Mit', 'last_name' => 'Telefon', 'email' => 'mit@kunde-q1.de', 'phone' => '0431 1', 'owner_user_id' => $admin]);
        $lines = array_values(array_filter(explode("\n", trim(str_replace("\xEF\xBB\xBF", '', $br->get('/t/alpha/export/contacts')->body)))));
        $counts = array_unique(array_map(fn($l) => count(str_getcsv($l, ';', '"', '')), $lines));
        T::eq(1, count($counts), 'gleiche Spaltenzahl in allen Zeilen');
        T::notContains(';=HYPERLINK', ';' . $lines[0], 'Formel in der Kopfzeile neutralisiert');
        // Q4
        $br->post('/t/alpha/devices/calendar');
        $bc = $env->browser();
        $bc->login('berater@alpha.de');
        $bc->post('/t/alpha/devices/calendar');
        $mid = (int)$db->value('SELECT id FROM memberships WHERE tenant_id = ? AND user_id = ?', [$t, $cons]);
        T::ok($db->value('SELECT calendar_token_hash FROM memberships WHERE id = ?', [$mid]) !== null, 'Abo vorhanden');
        $roles = array_map('intval', array_column($db->all('SELECT role_id FROM membership_roles WHERE tenant_id = ? AND membership_id = ?', [$t, $mid]), 'role_id'));
        $br->post("/t/alpha/admin/members/$mid", ['status' => 'suspended', 'role_ids' => array_map('strval', $roles), 'team_ids' => [(string)$env->teamId($t, 'Vertrieb')]]);
        T::eq(null, $db->value('SELECT calendar_token_hash FROM memberships WHERE id = ?', [$mid]), 'Sperre beendet das Kalender-Abo');
        // Q5
        $vt = $env->teamId($t, 'Vertrieb');
        $locked = $env->user('gesperrt@alpha.de');
        $env->member($t, $locked, 'consultant', 'Vertrieb');
        $db->run("UPDATE users SET status = 'locked' WHERE id = ?", [$locked]);
        $area = ['round_robin' => 1, 'default_team_id' => $vt, 'default_assignee_user_id' => null];
        for ($i = 0; $i < 4; $i++) {
            $u = App\Crm\LeadRouting::assignee($db, $t, $area);
            T::ok($u !== $locked, 'kein Lead an gesperrtes Konto');
            $db->insert('leads', ['tenant_id' => $t, 'title' => "Q5 $i", 'status' => 'new', 'priority' => 'normal', 'owner_user_id' => $u, 'created_at' => $now, 'updated_at' => $now]);
        }
    },
    'Fachabnahme 3: Ticket erhält das Team des Bereichs, Verlängerungschance mit stimmigen Werten und Aufgabe an der Chance' => function () {
        extract(lk_setup());
        $db = $env->db;
        $now = utc_now();
        $st = $env->teamId($t, 'Service');
        $area = $db->insert('areas', ['tenant_id' => $t, 'name' => 'Service-Telefon F3', 'kind' => 'service', 'default_team_id' => $st, 'position' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $br = $env->browser();
        $br->login('berater@alpha.de');
        T::eq(303, $br->post('/t/alpha/cases', ['subject' => 'Telefonat Segel', 'priority' => 'normal', 'channel' => 'phone', 'area_id' => (string)$area])->status, 'Ticket angelegt');
        T::eq($st, (int)$db->value("SELECT team_id FROM cases WHERE tenant_id = ? AND subject = 'Telefonat Segel'", [$t]), 'Team des Bereichs');
        // Verlängerung
        $db->insert('workflow_rules', ['tenant_id' => $t, 'name' => 'Verlängerung', 'trigger_event' => 'contract.renewal_due', 'match_mode' => 'all', 'conditions' => '[]',
            'actions' => json_encode([['type' => 'create_task', 'subject' => 'Verlängerung besprechen', 'due_days' => 1]]), 'is_active' => 1, 'priority' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $co = $env->company($t, 'Kunde V3', $admin);
        $cid = $db->insert('contracts', ['tenant_id' => $t, 'number' => 'V-F3-1', 'title' => 'Wartung', 'company_id' => $co, 'status' => 'active', 'start_date' => gmdate('Y-m-d', time() - 330 * 86400),
            'end_date' => gmdate('Y-m-d', time() + 20 * 86400), 'notice_period_days' => 90, 'renewal_term_months' => 12, 'value_cents' => 10000, 'billing_interval' => 'monthly',
            'owner_user_id' => $admin, 'created_at' => $now, 'updated_at' => $now]);
        App\Ops\Tick::run($db, new App\Core\Mailer($env->cfg), $env->cfg);
        $opp = $db->one('SELECT o.*, s.probability AS stage_prob FROM opportunities o JOIN pipeline_stages s ON s.id = o.stage_id WHERE o.id = (SELECT renewal_opportunity_id FROM contracts WHERE id = ?)', [$cid]);
        T::ok($opp !== null, 'Verlängerungschance angelegt');
        T::eq((int)$opp['stage_prob'], (int)$opp['probability'], 'Wahrscheinlichkeit wie die Phase');
        T::ok($opp['expected_close_date'] >= gmdate('Y-m-d'), 'Abschlussdatum nicht in der Vergangenheit');
        T::eq((int)$opp['id'], (int)$db->value("SELECT opportunity_id FROM activities WHERE tenant_id = ? AND subject = 'Verlängerung besprechen'", [$t]), 'Aufgabe an der Chance');
    },
    'Öffnungsrate (E-026): nur mit Mandanten-Einstellung, nur Werbe-Mails, HTML-Alternative mit Zählpixel, Rate je Kampagne' => function () {
        extract(lk_setup());
        $db = $env->db;
        $now = utc_now();
        $k = lk_contact($env, $t, ['email' => 'leser@kunde-oe.de', 'email_consent' => 'granted', 'owner_user_id' => $admin]);
        $camp = $db->insert('campaigns', ['tenant_id' => $t, 'name' => 'Newsletter', 'type' => 'email', 'status' => 'active', 'owner_user_id' => $admin, 'created_at' => $now, 'updated_at' => $now]);
        App\Marketing\Campaigns::enroll($db, $t, $camp, [$k], [], 'manual');
        $mid = (int)$db->value('SELECT id FROM campaign_members WHERE campaign_id = ?', [$camp]);
        $person = ['email' => 'leser@kunde-oe.de', 'email_consent' => 'granted', 'contact_id' => $k];
        // Standard: aus
        App\Marketing\Messages::queue($db, $t, ['to_email' => 'leser@kunde-oe.de', 'subject' => 'Ohne', 'body' => 'Hallo', 'contact_id' => $k, 'campaign_id' => $camp, 'member_id' => $mid], true, $person);
        T::eq(0, (int)$db->value("SELECT track_open FROM outbound_messages WHERE subject = 'Ohne'"), 'ohne Einstellung keine Messung');
        App\Support\Settings::set($db, $t, 'open_tracking', '1');
        App\Marketing\Messages::queue($db, $t, ['to_email' => 'leser@kunde-oe.de', 'subject' => 'Mit', 'body' => 'Hallo https://kunde-oe.de/x', 'template_urls' => ['https://kunde-oe.de/x'], 'contact_id' => $k, 'campaign_id' => $camp, 'member_id' => $mid], true, $person);
        App\Marketing\Messages::queue($db, $t, ['to_email' => 'leser@kunde-oe.de', 'subject' => 'Service', 'body' => 'Ihr Ticket', 'contact_id' => $k], false);
        T::eq(1, (int)$db->value("SELECT track_open FROM outbound_messages WHERE subject = 'Mit'"), 'Werbe-Mail mit Messung');
        T::eq(0, (int)$db->value("SELECT track_open FROM outbound_messages WHERE subject = 'Service'"), 'Service-Mail nie gemessen');
        $dir = $env->cfg['storage'] . '/mail';
        foreach (glob("$dir/*.eml") ?: [] as $f) { @unlink($f); }
        App\Marketing\Messages::dispatch($db, new App\Core\Mailer($env->cfg), 'https://crm.example.de');
        $mails = array_map('file_get_contents', glob("$dir/*.eml") ?: []);
        $multi = array_values(array_filter($mails, fn($m) => str_contains($m, 'multipart/alternative')));
        T::eq(1, count($multi), 'genau eine Mail als Text + HTML');
        $html = '';
        if ($multi && preg_match_all('#\r\n\r\n([A-Za-z0-9+/=\r\n]+?)(?=\r\n--crmini-)#', $multi[0], $mm)) {
            $html = base64_decode(str_replace("\r\n", '', end($mm[1])));
        }
        T::ok(preg_match('#/o/([A-Za-z0-9_-]+)\.gif#', $html, $pm) === 1, 'Zählpixel im HTML-Teil');
        T::eq(0, (int)round(100 * App\Marketing\Campaigns::stats($db, $t, $db->one('SELECT * FROM campaigns WHERE id = ?', [$camp]))['open_rate']), 'noch keine Öffnung');
        $pub = $env->browser();
        $r = $pub->get('/o/' . $pm[1] . '.gif');
        T::eq(200, $r->status, 'Pixel geliefert');
        T::eq('image/gif', $r->headers['Content-Type'] ?? '', 'als GIF');
        $pub->get('/o/' . $pm[1] . '.gif');
        T::eq(1, (int)$db->value("SELECT COUNT(*) FROM campaign_events WHERE tenant_id = ? AND type = 'open'", [$t]), 'Öffnung einmal gezählt');
        T::eq(200, $pub->get('/o/unbekannt123.gif')->status, 'unbekannter Token: trotzdem Pixel, nichts gezählt');
        $st = App\Marketing\Campaigns::stats($db, $t, $db->one('SELECT * FROM campaigns WHERE id = ?', [$camp]));
        T::eq(100, (int)round(100 * $st['open_rate']), 'Öffnungsrate nur über gemessene Mails (1 von 1)');
        $br = $env->browser();
        $br->login('chef@alpha.de');
        T::contains('Öffnungsrate', $br->get("/t/alpha/campaigns/$camp")->body, 'auf der Kampagnenseite');
    },
    'Betriebsaufrufe (E-027): ohne Schlüssel abgeschaltet, Cron per Schlüssel, Migration mit Schlüssel + CSRF, HTTPS hinter Proxy' => function () {
        extract(lk_setup());
        $db = $env->db;
        // Standard: kein Schlüssel → 404 (fail closed)
        T::eq(404, $env->browser()->get('/_ops/tick?key=irgendwas')->status, 'ohne Schlüssel abgeschaltet');
        T::eq(404, $env->browser()->get('/_ops/migrate')->status, 'Migrationsseite abgeschaltet');
        $kurz = new App\Core\App(array_replace_recursive($env->cfg, ['ops' => ['key' => 'zu-kurz']]), $db);
        T::eq(404, (new Browser($kurz))->get('/_ops/tick?key=zu-kurz')->status, 'zu kurzer Schlüssel gilt als abgeschaltet');
        $key = str_repeat('Ab3_', 10);
        $env->app = new App\Core\App(array_replace_recursive($env->cfg, ['ops' => ['key' => $key]]), $db);
        $br = $env->browser();
        T::eq(403, $br->get('/_ops/tick?key=falsch')->status, 'falscher Schlüssel');
        T::eq(403, $br->get('/_ops/tick')->status, 'ohne Schlüssel');
        $r = $br->get('/_ops/tick?key=' . $key);
        T::eq(200, $r->status, 'Cron-Aufruf mit Schlüssel');
        T::contains('"status":"ok"', $r->body, 'Ergebnis als JSON');
        T::ok(is_file($env->cfg['storage'] . '/ops-heartbeat.txt'), 'Tick ist gelaufen');
        // Migration: Formular, POST nur mit CSRF und Schlüssel
        T::contains('Keine ausstehenden', $br->get('/_ops/migrate')->body, 'Schema aktuell');
        T::eq(419, $br->post('/_ops/migrate', ['key' => $key], false)->status, 'ohne CSRF abgelehnt');
        T::eq(403, $br->post('/_ops/migrate', ['key' => 'falsch'])->status, 'falscher Schlüssel abgelehnt');
        $m = $br->post('/_ops/migrate', ['key' => $key]);
        T::eq(200, $m->status, 'Migration ausgeführt');
        T::contains('bereits aktuell', $m->body, 'nichts ausstehend');
        // Wartungsmodus sperrt Betriebsaufrufe nicht
        @mkdir($env->cfg['storage'] . '/ops', 0700, true);
        touch($env->cfg['storage'] . '/ops/maintenance');
        T::eq(503, $br->get('/login')->status, 'Wartung aktiv');
        T::eq(200, $br->get('/_ops/tick?key=' . $key)->status, 'Cron läuft trotz Wartung');
        unlink($env->cfg['storage'] . '/ops/maintenance');
        // HTTPS-Erkennung hinter TLS-Proxy
        $save = $_SERVER;
        $_SERVER = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/health', 'HTTP_X_FORWARDED_PROTO' => 'https'];
        T::ok(App\Core\Request::fromGlobals()->https, 'X-Forwarded-Proto https');
        $_SERVER = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/health', 'SERVER_PORT' => '443'];
        T::ok(App\Core\Request::fromGlobals()->https, 'Port 443');
        $_SERVER = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/health', 'SERVER_PORT' => '80'];
        T::ok(!App\Core\Request::fromGlobals()->https, 'Port 80 ohne Header');
        $_SERVER = $save;
    },
    'Betreiberkonto ohne Kommandozeile (E-031): nur mit Schlüssel + CSRF, nur bestehende aktive Konten, protokolliert' => function () {
        extract(lk_setup());
        $db = $env->db;
        T::eq(404, $env->browser()->get('/_ops/operator')->status, 'ohne Schlüssel abgeschaltet');
        T::eq(404, $env->browser()->post('/_ops/operator', ['key' => 'x', 'email' => 'chef@alpha.de'])->status, 'POST ohne Schlüssel abgeschaltet');
        $key = str_repeat('Ab3_', 10);
        $env->app = new App\Core\App(array_replace_recursive($env->cfg, ['ops' => ['key' => $key]]), $db);
        $uid = (int)$db->value('SELECT id FROM users WHERE email = ?', ['chef@alpha.de']);
        $br = $env->browser();
        T::contains('Betriebsschlüssel', $br->get('/_ops/operator')->body, 'Formular erreichbar');
        T::eq(419, $br->post('/_ops/operator', ['key' => $key, 'email' => 'chef@alpha.de'], false)->status, 'ohne CSRF abgelehnt');
        T::eq(403, $br->post('/_ops/operator', ['key' => 'falsch', 'email' => 'chef@alpha.de'])->status, 'falscher Schlüssel abgelehnt');
        T::eq(0, (int)$db->value('SELECT is_operator FROM users WHERE id = ?', [$uid]), 'noch kein Betreiber');
        $r = $br->post('/_ops/operator', ['key' => $key, 'email' => 'niemand@example.com']);
        T::eq(422, $r->status, 'unbekannte Adresse');
        T::eq(0, (int)$db->value('SELECT COUNT(*) FROM users WHERE email = ?', ['niemand@example.com']), 'legt kein Konto an');
        $db->run("UPDATE users SET status = 'disabled' WHERE id = ?", [$uid]);
        T::eq(422, $br->post('/_ops/operator', ['key' => $key, 'email' => 'chef@alpha.de'])->status, 'gesperrtes Konto nicht freischaltbar');
        $db->run("UPDATE users SET status = 'active' WHERE id = ?", [$uid]);
        // vorher kein Zugriff auf die Plattformverwaltung
        $u = $env->browser();
        $u->login('chef@alpha.de');
        T::eq(404, $u->get('/platform')->status, 'vorher keine Plattformverwaltung');
        $r = $br->post('/_ops/operator', ['key' => $key, 'email' => ' Chef@Alpha.de ']);
        T::eq(200, $r->status, 'freigeschaltet');
        T::contains('jetzt Betreiberkonto', $r->body, 'Bestätigung');
        T::eq(1, (int)$db->value('SELECT is_operator FROM users WHERE id = ?', [$uid]), 'Betreiber gesetzt');
        T::eq(1, (int)$db->value("SELECT COUNT(*) FROM platform_audit WHERE action = 'operator.grant' AND actor_user_id IS NULL"), 'protokolliert');
        T::eq(200, $u->get('/platform')->status, 'Plattformverwaltung sofort erreichbar');
        T::contains('bereits Betreiberkonto', $br->post('/_ops/operator', ['key' => $key, 'email' => 'chef@alpha.de'])->body, 'zweiter Aufruf ändert nichts');
        T::eq(1, (int)$db->value("SELECT COUNT(*) FROM platform_audit WHERE action = 'operator.grant'"), 'nur einmal protokolliert');
    },
];
