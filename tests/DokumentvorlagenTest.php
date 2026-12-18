<?php
declare(strict_types=1);

/** Vorlagen-Editor für Angebote (E-040): Gestaltung, Logo, Vorschau, Auswahl je Angebot, Rechte, Mandantengrenze, CSP. */

function dv_setup(): array
{
    $s = qop_setup();
    $s['env']->member($s['t'], $s['env']->user('admin2@alpha.de'), 'admin');
    $br = $s['env']->browser();
    $br->login('chef@alpha.de');
    $br->post('/t/alpha/quotes', ['opportunity_id' => (string)$s['open'], 'title' => 'Beratung Lager', 'currency' => 'EUR', 'valid_until' => '2027-01-31',
        'scope_text' => 'Leistung', 'item_desc' => ['Workshop'], 'item_qty' => ['2'], 'item_price' => ['1.000,00'], 'item_discount' => ['0'], 'item_tax' => ['19']]);
    $s['qid'] = (int)$s['env']->db->value('SELECT id FROM quotes WHERE tenant_id = ?', [$s['t']]);
    $s['br'] = $br;
    return $s;
}

function dv_form(array $over = []): array
{
    return $over + ['kind' => 'quote', 'name' => 'Standard mit Logo', 'logo_mode' => 'tenant', 'logo_position' => 'left', 'logo_width' => '50',
        'font' => 'serif', 'font_size' => '10', 'accent' => '#0b5394', 'heading' => 'Angebot', 'return_line' => 'Alpha · Kai 1 · 99999 Hafen',
        'sender' => 'Kai 1, 99999 Hafen', 'intro' => 'Guten Tag {{ansprechpartner}}, für die {{firma}} bieten wir an ({{nummer}}, {{summe_netto}}):',
        'terms' => 'Zahlbar in 14 Tagen.', 'closing' => 'Mit freundlichen Grüßen', 'footer_1' => 'Spalte A', 'footer_2' => 'Spalte B', 'footer_3' => '',
        'show_discount' => '1', 'show_tax' => '1'];
}

/** Nonce aus der CSP und aus dem Style-Block müssen übereinstimmen. */
function dv_nonce_ok(App\Core\Response $r): bool
{
    return preg_match("/style-src 'self' 'nonce-([A-Za-z0-9_-]+)'/", $r->headers['Content-Security-Policy'] ?? '', $m) === 1
        && str_contains($r->body, '<style nonce="' . $m[1] . '">');
}

return [
    'Dokumentvorlagen (E-040): anlegen mit eigenem Logo, wird Standard, gilt für Druckansicht und Online-Link' => function () {
        extract(dv_setup());
        T::eq(200, $br->get('/t/alpha/document-templates')->status, 'Übersicht');
        $new = $br->get('/t/alpha/document-templates/new');
        T::contains('enctype="multipart/form-data"', $new->body, 'Upload möglich');
        T::contains('data-live-preview', $new->body, 'Live-Vorschau');
        $r = $br->upload('/t/alpha/document-templates', dv_form(['logo_mode' => 'own']), 'doc_logo', 'druck.png', logo_png());
        T::eq(303, $r->status, 'gespeichert');
        $tpl = $env->db->one('SELECT * FROM document_templates WHERE tenant_id = ?', [$t]);
        T::eq(1, (int)$tpl['is_default'], 'erste Vorlage ist Standard');
        T::ok(is_file($env->dir . '/logos/' . $tpl['logo_key']), 'Dokumentlogo abgelegt');
        $doc = $br->get("/t/alpha/quotes/$qid/document");
        T::eq(200, $doc->status, 'Dokument');
        T::ok(dv_nonce_ok($doc), 'Style-Block nur mit passender Nonce');
        T::contains("frame-ancestors 'none'", $doc->headers['Content-Security-Policy'], 'nicht einbettbar');
        T::contains('/logo/' . str_replace('.', '-', $tpl['logo_key']), $doc->body, 'eigenes Dokumentlogo');
        T::contains('doc-logo-left', $doc->body, 'Logo links');
        T::contains('Georgia', $doc->body, 'Schrift');
        T::contains('#0b5394', $doc->body, 'Akzentfarbe');
        T::contains('Guten Tag , für die Kunde Alpha GmbH bieten wir an (A-' . gmdate('Y') . '-001, 2.000,00', $doc->body, 'Platzhalter ersetzt (ohne Ansprechperson leer)');
        T::contains('Alpha · Kai 1 · 99999 Hafen', $doc->body, 'Rücksendezeile');
        T::contains('doc-cols-2', $doc->body, 'Fuß zweispaltig (leere Spalte entfällt)');
        T::contains('Mit freundlichen Grüßen', $doc->body, 'Schlusstext');
        // Online-Ansicht beim Kunden nutzt dieselbe Vorlage
        $br->post("/t/alpha/quotes/$qid/send", ['to_email' => 'kunde@example.com', 'version' => (string)$env->db->value('SELECT version FROM quotes WHERE id = ?', [$qid])]);
        preg_match('#/q/([A-Za-z0-9_-]+)#', (string)$env->db->value('SELECT body FROM outbound_messages ORDER BY id DESC LIMIT 1'), $m);
        $pub = $env->browser()->get('/q/' . $m[1]);
        T::eq(200, $pub->status, 'öffentliche Ansicht');
        T::ok(dv_nonce_ok($pub), 'öffentlich mit Nonce');
        T::contains('Guten Tag', $pub->body, 'Vorlage auch öffentlich');
        T::contains('Verbindlich annehmen', $pub->body, 'Annahme bleibt');
        // Logo ersetzen löscht alte Datei, Entfernen nur zusammen mit anderer Logo-Einstellung
        $v = (string)$env->db->value('SELECT version FROM document_templates WHERE id = ?', [$tpl['id']]);
        T::eq(422, $br->post("/t/alpha/document-templates/{$tpl['id']}", dv_form(['logo_mode' => 'own', 'remove_logo' => '1', 'version' => $v]))->status, 'eigenes Logo ohne Datei abgelehnt');
        T::eq(303, $br->post("/t/alpha/document-templates/{$tpl['id']}", dv_form(['logo_mode' => 'none', 'remove_logo' => '1', 'version' => $v]))->status, 'Logo entfernt');
        T::ok(!is_file($env->dir . '/logos/' . $tpl['logo_key']), 'Datei gelöscht');
        T::notContains('class="doc-logo"', $br->get("/t/alpha/quotes/$qid/document")->body, 'kein Logo');
        T::eq(409, $br->post("/t/alpha/document-templates/{$tpl['id']}", dv_form(['version' => $v]))->status, 'veraltete Version → Konflikt');
    },

    'Dokumentvorlagen (E-040): ohne Vorlage wie bisher, Vorschau mit Beispieldaten im eigenen Rahmen' => function () {
        extract(dv_setup());
        App\Support\Settings::set($env->db, $t, 'doc_sender', 'Alter Absender');
        App\Support\Settings::set($env->db, $t, 'doc_footer', 'Alte Fußzeile');
        $doc = $br->get("/t/alpha/quotes/$qid/document");
        T::contains('Alter Absender', $doc->body, 'Absender aus Einstellungen');
        T::contains('Alte Fußzeile', $doc->body, 'Fußzeile aus Einstellungen');
        T::contains('Angebot A-', $doc->body, 'Überschrift');
        T::contains('Alter Absender', $br->get('/t/alpha/document-templates/new')->body, 'neue Vorlage vorbelegt');
        $br->post('/t/alpha/document-templates', dv_form());
        $id = (int)$env->db->value('SELECT id FROM document_templates WHERE tenant_id = ?', [$t]);
        $p = $br->get("/t/alpha/document-templates/$id/preview");
        T::eq(200, $p->status, 'Vorschau');
        T::contains('Musterkunde GmbH', $p->body, 'Beispieldaten');
        T::contains("frame-ancestors 'self'", $p->headers['Content-Security-Policy'], 'im Editor einbettbar');
        T::notContains('data-print', $p->body, 'ohne Druckleiste');
        T::ok(dv_nonce_ok($p), 'Nonce');
        $d = $br->post('/t/alpha/document-templates/preview', dv_form(['id' => (string)$id, 'heading' => 'Kostenvoranschlag', 'accent' => '#ffff00']));
        T::eq(200, $d->status, 'ungespeicherte Vorschau');
        T::contains('Kostenvoranschlag A-', $d->body, 'Eingaben übernommen');
        T::contains('.doc h1{color:#111111', $d->body, 'helle Akzentfarbe nicht für Text');
        T::eq('Angebot', json_decode((string)$env->db->value('SELECT config FROM document_templates WHERE id = ?', [$id]), true)['heading'], 'Vorschau speichert nichts');
        T::eq(422, $br->post('/t/alpha/document-templates/preview', dv_form(['accent' => 'red']))->status, 'ungültige Vorschau');
        T::eq(419, $br->post('/t/alpha/document-templates/preview', dv_form(), false)->status, 'CSRF');
    },

    'Dokumentvorlagen (E-040): Prüfung der Werte, kein CSS/HTML aus Eingaben' => function () {
        extract(dv_setup());
        foreach ([['accent' => '#000;}body{x'], ['accent' => 'red'], ['logo_width' => '999'], ['font_size' => '3'], ['font' => 'comic'], ['logo_mode' => 'x'],
                  ['logo_position' => 'top'], ['heading' => ''], ['name' => ''], ['intro' => str_repeat('x', 20001)]] as $bad) {
            T::eq(422, $br->post('/t/alpha/document-templates', dv_form($bad))->status, 'abgelehnt: ' . json_encode($bad));
        }
        T::eq(0, (int)$env->db->value('SELECT COUNT(*) FROM document_templates'), 'nichts gespeichert');
        $br->post('/t/alpha/document-templates', dv_form(['intro' => '<script>alert(1)</script> </style><b>x</b>', 'heading' => '<i>Angebot</i>']));
        $doc = $br->get("/t/alpha/quotes/$qid/document")->body;
        T::notContains('<script>alert', $doc, 'Text maskiert');
        T::contains('<b>x</b>', $doc, 'erlaubte Formatierung bleibt');
        T::notContains('<i>Angebot', $doc, 'Überschrift maskiert');
        T::eq(422, $br->post('/t/alpha/document-templates', dv_form())->status, 'Name doppelt');
        // Manipulierter Datenbankinhalt landet nicht im CSS
        $css = App\Sales\DocTemplates::css(['accent' => '#000;}*{x', 'font' => 'x', 'font_size' => 99, 'logo_width' => -5]);
        T::notContains('}*{', $css, 'Farbe geprüft');
        T::contains('font-size:12pt', $css, 'Größe begrenzt');
        T::contains('width:20mm', $css, 'Breite begrenzt');
    },

    'Dokumentvorlagen (E-040): mehrere Vorlagen, Auswahl je Angebot, Standard wechseln, Kopie, Löschen' => function () {
        extract(dv_setup());
        $br->post('/t/alpha/document-templates', dv_form(['name' => 'Eins', 'heading' => 'Angebot Eins']));
        $br->post('/t/alpha/document-templates', dv_form(['name' => 'Zwei', 'heading' => 'Angebot Zwei']));
        $one = (int)$env->db->value("SELECT id FROM document_templates WHERE name = 'Eins'");
        $two = (int)$env->db->value("SELECT id FROM document_templates WHERE name = 'Zwei'");
        T::eq(1, (int)$env->db->value('SELECT is_default FROM document_templates WHERE id = ?', [$one]), 'erste bleibt Standard');
        T::contains('Angebot Eins', $br->get("/t/alpha/quotes/$qid/document")->body, 'Standard gilt');
        T::contains('name="template_id"', $br->get("/t/alpha/quotes/$qid")->body, 'Auswahl im Angebot');
        $ver = fn() => (string)$env->db->value('SELECT version FROM quotes WHERE id = ?', [$qid]);
        T::eq(303, $br->post("/t/alpha/quotes/$qid/template", ['template_id' => (string)$two, 'version' => $ver()])->status, 'Vorlage gewählt');
        T::contains('Angebot Zwei', $br->get("/t/alpha/quotes/$qid/document")->body, 'gewählte Vorlage');
        T::eq(409, $br->post("/t/alpha/quotes/$qid/template", ['template_id' => '', 'version' => '1'])->status, 'veraltete Version');
        T::eq(303, $br->post("/t/alpha/document-templates/$two/default")->status, 'Standard wechseln');
        T::eq(1, (int)$env->db->value('SELECT COUNT(*) FROM document_templates WHERE is_default = 1'), 'genau ein Standard');
        T::eq(303, $br->post("/t/alpha/document-templates/$two/copy")->status, 'Kopie');
        T::eq('Kopie von Zwei', $env->db->value('SELECT name FROM document_templates ORDER BY id DESC LIMIT 1'), 'Name der Kopie');
        T::eq(303, $br->post("/t/alpha/document-templates/$two/delete")->status, 'gelöscht');
        T::eq(null, $env->db->value('SELECT template_id FROM quotes WHERE id = ?', [$qid]), 'Angebot zurück auf Standard');
        T::contains('Angebot Eins', $br->get("/t/alpha/quotes/$qid/document")->body, 'gelöschter Standard geht an die älteste Vorlage');
        T::eq($one, (int)$env->db->value('SELECT id FROM document_templates WHERE is_default = 1'), 'neuer Standard');
    },

    'Dokumentvorlagen (E-040): nur tenant.admin, Mandantengrenze bei Editor, Vorschau und Auswahl' => function () {
        extract(dv_setup());
        $br->post('/t/alpha/document-templates', dv_form());
        $id = (int)$env->db->value('SELECT id FROM document_templates WHERE tenant_id = ?', [$t]);
        $cb = $env->browser();
        $cb->login('berater@alpha.de');
        foreach (['/t/alpha/document-templates', '/t/alpha/document-templates/new', "/t/alpha/document-templates/$id", "/t/alpha/document-templates/$id/preview"] as $u) {
            T::eq(403, $cb->get($u)->status, "Beratung ohne Recht: $u");
        }
        T::eq(403, $cb->post("/t/alpha/document-templates/$id", dv_form(['version' => '1']))->status, 'kein Ändern');
        T::eq(403, $cb->post("/t/alpha/document-templates/$id/delete")->status, 'kein Löschen');
        T::notContains('/document-templates', $cb->get('/t/alpha')->body, 'kein Menüpunkt');
        $bb = $env->browser();
        $bb->login('chef@beta.de');
        T::eq(404, $bb->get("/t/beta/document-templates/$id")->status, 'fremde Vorlage');
        T::eq(404, $bb->get("/t/beta/document-templates/$id/preview")->status, 'fremde Vorschau');
        T::eq(404, $bb->post('/t/beta/document-templates/preview', dv_form(['id' => (string)$id]))->status, 'fremde Vorlage in Vorschau');
        T::eq(404, $bb->post("/t/beta/document-templates/$id/delete")->status, 'fremde Vorlage löschen');
        T::eq(404, $bb->post("/t/beta/document-templates/$id/copy")->status, 'fremde Vorlage kopieren');
        // Beta-Vorlage darf nicht an Alpha-Angebot
        $bb->post('/t/beta/document-templates', dv_form(['name' => 'Beta']));
        $betaTpl = (int)$env->db->value('SELECT id FROM document_templates WHERE tenant_id = ?', [$b]);
        T::eq(422, $br->post("/t/alpha/quotes/$qid/template", ['template_id' => (string)$betaTpl, 'version' => (string)$env->db->value('SELECT version FROM quotes WHERE id = ?', [$qid])])->status, 'fremde Vorlage abgelehnt');
        // Auch ein manipulierter Verweis zieht keine fremde Vorlage
        $env->db->run('UPDATE quotes SET template_id = NULL WHERE id = ?', [$qid]);
        $tpl = App\Sales\DocTemplates::resolve($env->db, $t, 'quote', $betaTpl);
        T::eq($id, $tpl['id'], 'fremde ID fällt auf eigene Standardvorlage zurück');
    },
];
