<?php
declare(strict_types=1);

/** E-041: Zahlungsbedingungen, Farben/Größen je Bereich, formatierte Textblöcke, Dokument je Angebot bearbeiten, Logo-Angaben. */

function da_term(Browser $br, array $over = []): App\Core\Response
{
    return $br->post('/t/alpha/settings/payment-terms', $over + ['name' => '14 Tage netto', 'due_days' => '14', 'text' => 'Zahlbar innerhalb von {{tage}} Tagen ohne Abzug.']);
}

return [
    'Zahlungsbedingungen (E-041): pflegen, Standard, Zuordnung im Unternehmen, Rechte und Mandantengrenze' => function () {
        extract(inv_setup());
        T::eq(200, $br->get('/t/alpha/settings/payment-terms')->status, 'Seite');
        T::eq(303, da_term($br)->status, 'angelegt');
        T::eq(303, da_term($br, ['name' => '30 Tage', 'due_days' => '30', 'text' => 'Zahlbar bis {{faellig_am}} ({{tage}} Tage).'])->status, 'zweite');
        T::eq(1, (int)$env->db->value("SELECT is_default FROM payment_terms WHERE name = '14 Tage netto'"), 'erste ist Standard');
        T::eq(0, (int)$env->db->value("SELECT is_default FROM payment_terms WHERE name = '30 Tage'"), 'zweite nicht');
        foreach ([['name' => ''], ['due_days' => '400'], ['due_days' => 'x'], ['text' => ''], ['name' => '30 Tage']] as $bad) {
            T::eq(422, da_term($br, $bad)->status, 'abgelehnt: ' . json_encode($bad));
        }
        $p30 = (int)$env->db->value("SELECT id FROM payment_terms WHERE name = '30 Tage'");
        $p14 = (int)$env->db->value("SELECT id FROM payment_terms WHERE name = '14 Tage netto'");
        // Unternehmen
        T::contains('name="payment_term_id"', $br->get("/t/alpha/companies/$co/edit")->body, 'Feld im Unternehmensstamm');
        inv_company($env, $br, $co, ['payment_term_id' => (string)$p30]);
        T::eq($p30, (int)$env->db->value('SELECT payment_term_id FROM companies WHERE id = ?', [$co]), 'zugeordnet');
        T::contains('Zahlbar bis  (30 Tage).', $br->get("/t/alpha/companies/$co")->body, 'Anzeige im Unternehmen');
        // fremde Bedingung
        $bb = $env->browser();
        $bb->login('chef@beta.de');
        da_term($bb, ['name' => 'Beta']);
        $betaTerm = (int)$env->db->value('SELECT id FROM payment_terms WHERE tenant_id = ?', [$b]);
        T::eq(0, (int)$env->db->value('SELECT COUNT(*) FROM payment_terms WHERE tenant_id = ?', [$b]), 'Beta-POST an Alpha-Pfad wirkt nicht');
        $bb->post('/t/beta/settings/payment-terms', ['name' => 'Beta', 'due_days' => '7', 'text' => 'Beta-Text']);
        $betaTerm = (int)$env->db->value('SELECT id FROM payment_terms WHERE tenant_id = ?', [$b]);
        $v = (string)$env->db->value('SELECT version FROM companies WHERE id = ?', [$co]);
        T::eq(422, $br->post("/t/alpha/companies/$co", ['version' => $v, 'name' => 'Kunde Alpha GmbH', 'street' => 'Musterweg 5', 'country_code' => 'DE', 'payment_term_id' => (string)$betaTerm])->status, 'fremde Bedingung abgelehnt');
        T::eq(404, $bb->post("/t/beta/settings/payment-terms/$p30", ['name' => 'x', 'due_days' => '1', 'text' => 'x', 'version' => '1'])->status, 'fremde Bedingung ändern');
        T::eq(404, $bb->post("/t/beta/settings/payment-terms/$p30/delete")->status, 'fremde Bedingung löschen');
        $cb = $env->browser();
        $cb->login('berater@alpha.de');
        T::eq(403, $cb->get('/t/alpha/settings/payment-terms')->status, 'Beratung ohne tenant.admin');
        T::eq(403, da_term($cb, ['name' => 'X'])->status, 'kein Anlegen');
        // Rechnung: Zahlungsziel und Text aus der Bedingung
        inv_settings($br);
        $inv = inv_draft($env, $br, $order);
        T::eq(30, (int)$env->db->value('SELECT due_days FROM invoices WHERE id = ?', [$inv]), 'Zahlungsziel aus Bedingung');
        $data = App\Billing\Invoices::assemble($env->db, $t, $env->db->one('SELECT * FROM invoices WHERE id = ?', [$inv]), null, '2027-01-04');
        T::eq('Zahlbar bis 03.02.2027 (30 Tage).', $data['payment_terms'], 'Zahlungshinweis mit Fälligkeit');
        // Löschen: Unternehmen fällt auf Standard zurück; Standard nicht löschbar
        T::eq(422, $br->post("/t/alpha/settings/payment-terms/$p14/delete")->status, 'Standard nicht löschbar');
        T::eq(303, $br->post("/t/alpha/settings/payment-terms/$p30/delete")->status, 'gelöscht');
        T::eq(null, $env->db->value('SELECT payment_term_id FROM companies WHERE id = ?', [$co]), 'Unternehmen zurück auf Standard');
        T::eq($p14, (int)App\Sales\PaymentTerms::forCompany($env->db, $t, $co)['id'], 'Standard greift');
        T::eq(419, $br->post('/t/alpha/settings/payment-terms', ['name' => 'Z', 'due_days' => '1', 'text' => 'z'], false)->status, 'CSRF');
    },

    'Dokumentvorlagen (E-041): Farben und Größen je Bereich, formatierte Texte, Platzhalter Zahlungsbedingung' => function () {
        extract(dv_setup());
        da_term($br, ['text' => 'Zahlbar in {{tage}} Tagen.']);
        $form = dv_form(['intro' => '<p>Guten Tag <strong>{{firma}}</strong>,</p><ul><li>Punkt <em>eins</em></li></ul><p onclick="x()">Klick <a href="javascript:alert(1)">böse</a> <a href="https://example.com/a">gut</a></p><img src="https://example.com/x.png"><style>body{}</style>',
            'terms' => '<p>{{zahlungsbedingung}}</p>',
            'style_color' => ['heading' => '#aa0000', 'footer' => '#00aa00', 'table' => '#123456'], 'style_size' => ['heading' => '20', 'footer' => '7,5', 'table' => '9.5']]);
        T::eq(303, $br->post('/t/alpha/document-templates', $form)->status, 'gespeichert');
        $cfg = json_decode((string)$env->db->value('SELECT config FROM document_templates'), true);
        T::eq(['color' => '#aa0000', 'size' => '20'], $cfg['styles']['heading'], 'Überschrift gespeichert');
        T::eq('7.5', $cfg['styles']['footer']['size'], 'halbe Punkte');
        T::notContains('onclick', $cfg['intro'], 'Ereignis-Attribute entfernt');
        T::notContains('javascript', $cfg['intro'], 'javascript-Link entfernt');
        T::notContains('<img', $cfg['intro'], 'keine Bilder');
        T::notContains('<style', $cfg['intro'], 'kein Style');
        $doc = $br->get("/t/alpha/quotes/$qid/document")->body;
        T::contains('.doc h1{color:#aa0000;font-size:20pt}', $doc, 'Überschrift-Stil');
        T::contains('.doc footer{color:#00aa00;font-size:7.5pt}', $doc, 'Fußzeilen-Stil');
        T::contains('.doc tbody th,.doc tbody td{color:#123456;font-size:9.5pt}', $doc, 'Positionen-Stil');
        T::contains('Guten Tag <strong>Kunde Alpha GmbH</strong>', $doc, 'formatiert mit Platzhalter');
        T::contains('<li>Punkt <em>eins</em></li>', $doc, 'Liste');
        T::contains('<a href="https://example.com/a">gut</a>', $doc, 'erlaubter Link');
        T::contains('Zahlbar in 14 Tagen.', $doc, 'Zahlungsbedingung im Angebot');
        foreach ([['style_color' => ['heading' => 'red;}*{']], ['style_size' => ['heading' => '99']], ['style_size' => ['heading' => '8.3']], ['style_color' => ['heading' => ['x']]]] as $bad) {
            T::eq(422, $br->post('/t/alpha/document-templates', dv_form(['name' => 'X'] + $bad))->status, 'abgelehnt: ' . json_encode($bad));
        }
        // Platzhalterwerte werden escaped
        $env->db->run("UPDATE companies SET name = '<script>x</script>' WHERE id = ?", [$co]);
        $doc = $br->get("/t/alpha/quotes/$qid/document")->body;
        T::notContains('<script>x', $doc, 'Firmenname escaped');
        // ältere Vorlage mit reinem Text und ohne Bereiche bleibt nutzbar
        $env->db->run('UPDATE document_templates SET config = ?', [json_encode(['heading' => 'Alt', 'intro' => "Zeile 1\nZeile 2", 'accent' => '#0b5394', 'font_size' => 11])]);
        $doc = $br->get("/t/alpha/quotes/$qid/document")->body;
        T::contains('Zeile 1<br>Zeile 2', $doc, 'reiner Text umgesetzt');
        T::contains('.doc h1{color:#0b5394;font-size:16pt}', $doc, 'Überschrift aus Akzentfarbe abgeleitet');
    },

    'Angebotsdokument (E-041): je Angebot bearbeiten, Vorschau, Zurücksetzen, beim Versand festgehalten, Rechte' => function () {
        extract(dv_setup());
        $br->post('/t/alpha/document-templates', dv_form(['intro' => 'Vorlagentext']));
        $tplId = (int)$env->db->value('SELECT id FROM document_templates');
        $page = $br->get("/t/alpha/quotes/$qid/document/edit");
        T::eq(200, $page->status, 'Bearbeiten-Seite');
        T::contains('data-rte', $page->body, 'Editor für Textblöcke');
        T::contains('name="style_color[heading]"', $page->body, 'Farben je Bereich');
        $ver = fn() => (string)$env->db->value('SELECT version FROM quotes WHERE id = ?', [$qid]);
        $p = $br->post("/t/alpha/quotes/$qid/document/preview", dv_form(['intro' => 'Nur Vorschau']));
        T::eq(200, $p->status, 'Vorschau');
        T::contains('Nur Vorschau', $p->body, 'Vorschau mit Eingaben');
        T::contains('Workshop', $p->body, 'echte Positionen');
        T::contains("frame-ancestors 'self'", $p->headers['Content-Security-Policy'], 'im Editor einbettbar');
        T::eq(null, $env->db->value('SELECT doc_config FROM quotes WHERE id = ?', [$qid]), 'Vorschau speichert nichts');
        T::eq(303, $br->post("/t/alpha/quotes/$qid/document/edit", dv_form(['intro' => 'Nur für dieses Angebot', 'version' => $ver()]))->status, 'gespeichert');
        T::contains('Nur für dieses Angebot', $br->get("/t/alpha/quotes/$qid/document")->body, 'eigene Fassung');
        T::eq(409, $br->post("/t/alpha/quotes/$qid/document/edit", dv_form(['version' => '1']))->status, 'veraltete Version');
        // Vorlage ändern wirkt nicht auf die eigene Fassung
        $tv = (string)$env->db->value('SELECT version FROM document_templates WHERE id = ?', [$tplId]);
        $br->post("/t/alpha/document-templates/$tplId", dv_form(['intro' => 'Neuer Vorlagentext', 'version' => $tv]));
        T::notContains('Neuer Vorlagentext', $br->get("/t/alpha/quotes/$qid/document")->body, 'eigene Fassung bleibt');
        T::eq(303, $br->post("/t/alpha/quotes/$qid/document/reset", ['version' => $ver()])->status, 'zurückgesetzt');
        T::contains('Neuer Vorlagentext', $br->get("/t/alpha/quotes/$qid/document")->body, 'folgt wieder der Vorlage');
        // Versand hält die Gestaltung fest
        $br->post("/t/alpha/quotes/$qid/send", ['to_email' => 'kunde@example.com', 'version' => $ver()]);
        T::ok($env->db->value('SELECT doc_config FROM quotes WHERE id = ?', [$qid]) !== null, 'beim Versand festgehalten');
        $tv = (string)$env->db->value('SELECT version FROM document_templates WHERE id = ?', [$tplId]);
        $br->post("/t/alpha/document-templates/$tplId", dv_form(['intro' => 'Später geändert', 'version' => $tv]));
        T::notContains('Später geändert', $br->get("/t/alpha/quotes/$qid/document")->body, 'versendetes Angebot unverändert');
        // Rechte und Status
        $cb = $env->browser();
        $cb->login('leser@alpha.de');
        T::eq(403, $cb->get("/t/alpha/quotes/$qid/document/edit")->status, 'Lesen reicht nicht');
        T::eq(403, $cb->post("/t/alpha/quotes/$qid/document/edit", dv_form(['version' => $ver()]))->status, 'kein Speichern');
        $bb = $env->browser();
        $bb->login('chef@beta.de');
        T::eq(404, $bb->get("/t/beta/quotes/$qid/document/edit")->status, 'fremder Mandant');
        T::eq(404, $bb->post("/t/beta/quotes/$qid/document/preview", dv_form())->status, 'fremde Vorschau');
        qop_status($env, $br, $qid, 'accepted');
        T::eq(422, $br->get("/t/alpha/quotes/$qid/document/edit")->status, 'angenommen: nicht mehr bearbeitbar');
    },

    'Logo-Angaben (E-041): Vorschau mit Rahmen, Name, Typ, Größe, Abmessung in Einstellungen und Vorlage' => function () {
        extract(dv_setup());
        $br->upload('/t/alpha/settings', ['section' => 'logo'], 'logo', 'Firmenlogo.png', logo_png());
        $s = $br->get('/t/alpha/settings')->body;
        T::contains('class="logo-frame"', $s, 'Rahmen');
        T::contains('Firmenlogo.png', $s, 'Dateiname');
        T::contains('1 × 1 px', $s, 'Abmessung');
        T::contains('PNG', $s, 'Typ');
        T::contains('data-logo-pick', $s, 'Vorschau vor dem Hochladen');
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 100"><rect width="400" height="100"/></svg>';
        $br->upload('/t/alpha/document-templates', dv_form(['logo_mode' => 'own']), 'doc_logo', 'Druck.svg', $svg);
        $id = (int)$env->db->value('SELECT id FROM document_templates');
        $f = $br->get("/t/alpha/document-templates/$id")->body;
        T::contains('Druck.svg', $f, 'Name des Dokumentlogos');
        T::contains('400 × 100 px (beliebig skalierbar)', $f, 'SVG-Abmessung aus viewBox');
        T::contains('Firmenlogo.png', $f, 'Mandantenlogo ebenfalls gezeigt');
        T::contains('für den Druck eher zu gering', $f, 'Hinweis bei zu geringer Auflösung');
        $br->upload('/t/alpha/settings', ['section' => 'logo'], 'logo', '<b>x</b>.png', logo_png());
        T::notContains('<b>x</b>.png', $br->get('/t/alpha/settings')->body, 'Dateiname escaped');
    },
];
