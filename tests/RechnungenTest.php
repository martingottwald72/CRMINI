<?php
declare(strict_types=1);

/** E-039: Rechnungen aus Aufträgen, ZUGFeRD/XRechnung, Festschreibung, Storno, Versand, Isolation. */

function inv_setup(): array
{
    $env = new Env();
    $t = $env->tenant('Alpha', 'alpha');
    $b = $env->tenant('Beta', 'beta');
    $admin = $env->user('chef@alpha.de');
    $cons = $env->user('berater@alpha.de');
    $beta = $env->user('chef@beta.de');
    $env->member($t, $admin, 'admin');
    $env->member($t, $cons, 'consultant', 'Vertrieb');
    $env->member($b, $beta, 'admin');
    $team = $env->teamId($t, 'Vertrieb');
    $co = $env->company($t, 'Kunde Alpha GmbH', $cons, $team);
    $now = utc_now();
    $stage = (int)$env->db->value("SELECT id FROM pipeline_stages WHERE tenant_id = ? AND name = 'Gewonnen'", [$t]);
    $contact = $env->db->insert('contacts', ['tenant_id' => $t, 'company_id' => $co, 'first_name' => 'Erika', 'last_name' => 'Beispiel', 'email' => 'erika@kunde-alpha.de',
        'owner_user_id' => $cons, 'team_id' => $team, 'created_at' => $now, 'updated_at' => $now]);
    $opp = $env->db->insert('opportunities', ['tenant_id' => $t, 'title' => 'KI-Workshop', 'company_id' => $co, 'contact_id' => $contact,
        'pipeline_id' => (int)$env->db->value('SELECT pipeline_id FROM pipeline_stages WHERE id = ?', [$stage]), 'stage_id' => $stage,
        'amount_cents' => 500000, 'currency' => 'EUR', 'probability' => 100, 'owner_user_id' => $cons, 'team_id' => $team, 'created_at' => $now, 'updated_at' => $now]);
    $br = $env->browser();
    $br->login('chef@alpha.de');
    $br->post("/t/alpha/opportunities/$opp/order");
    $order = (int)$env->db->value('SELECT id FROM orders WHERE tenant_id = ?', [$t]);
    return compact('env', 't', 'b', 'admin', 'cons', 'beta', 'co', 'opp', 'order', 'br');
}

function inv_settings(Browser $br, array $extra = []): void
{
    $r = $br->post('/t/alpha/settings/invoicing', $extra + ['inv_name' => 'Alpha Beratung GmbH', 'inv_street' => 'Hafenstraße 1', 'inv_postcode' => '20457', 'inv_city' => 'Hamburg',
        'inv_country' => 'DE', 'inv_vat_id' => 'DE 123 456 789', 'inv_iban' => 'DE02 1203 0000 0000 2020 51', 'inv_bic' => 'BYLADEM1001', 'inv_bank' => 'Testbank',
        'inv_due_days' => '14', 'inv_format' => 'zugferd', 'inv_contact' => 'Max Chef', 'inv_phone' => '+49 40 1234', 'inv_email' => 'rechnung@alpha-beratung.de']);
    T::eq(303, $r->status, 'Rechnungsangaben gespeichert');
}

function inv_company(Env $env, Browser $br, int $co, array $extra = []): void
{
    $v = (string)$env->db->value('SELECT version FROM companies WHERE id = ?', [$co]);
    $r = $br->post("/t/alpha/companies/$co", $extra + ['version' => $v, 'name' => 'Kunde Alpha GmbH', 'street' => 'Musterweg 5', 'postal_code' => '10115', 'city' => 'Berlin',
        'country_code' => 'de', 'vat_id' => '', 'invoice_email' => 'buchhaltung@kunde-alpha.de', 'einvoice_format' => '', 'buyer_reference' => '', 'customer_status' => 'customer']);
    T::eq(303, $r->status, 'Kundenstamm gespeichert');
}

function inv_draft(Env $env, Browser $br, int $order): int
{
    T::eq(303, $br->post("/t/alpha/orders/$order/invoices")->status, 'Entwurf aus Auftrag');
    return (int)$env->db->value("SELECT id FROM invoices WHERE order_id = ? AND status = 'draft' ORDER BY id DESC", [$order]);
}

function inv_ver(Env $env, int $id): string
{
    return (string)$env->db->value('SELECT version FROM invoices WHERE id = ?', [$id]);
}

/** Erzeugte Dateien optional für den externen Validator ablegen: CRMINI_INVOICE_DUMP=/pfad */
function inv_dump(string $name, string $data): void
{
    if ($dir = getenv('CRMINI_INVOICE_DUMP')) {
        @mkdir($dir, 0700, true);
        file_put_contents("$dir/$name", $data);
    }
}

return [
    'Rechnung: Entwurf aus Auftrag, Pflichtangaben, Festschreiben mit Nummer, ZUGFeRD-PDF/A-3 mit XML, unveränderlich' => function () {
        extract(inv_setup());
        $id = inv_draft($env, $br, $order);
        $inv = $env->db->one('SELECT * FROM invoices WHERE id = ?', [$id]);
        T::eq(null, $inv['number'], 'Entwurf ohne Nummer');
        T::eq(500000, (int)$inv['net_cents'], 'Auftragswert als Position übernommen');
        T::eq(595000, (int)$inv['gross_cents'], '19 % USt');
        $page = $br->get("/t/alpha/invoices/$id")->body;
        T::contains('Straße fehlt', $page, 'fehlende Angaben werden genannt');
        T::eq(422, $br->post("/t/alpha/invoices/$id/issue", ['version' => inv_ver($env, $id)])->status, 'ohne Pflichtangaben nicht festschreibbar');
        inv_settings($br);
        T::eq('DE123456789', $env->db->value("SELECT value FROM tenant_settings WHERE tenant_id = ? AND name = 'inv_vat_id'", [$t]), 'USt-IdNr. normalisiert');
        T::eq(422, $br->post('/t/alpha/settings/invoicing', ['inv_iban' => 'DE00 1234'])->status, 'ungültige IBAN abgelehnt');
        inv_company($env, $br, $co);
        T::eq('DE', $env->db->value('SELECT country_code FROM companies WHERE id = ?', [$co]), 'Ländercode groß');
        // Entwurf bearbeiten: zwei Positionen, Leistungszeitraum
        $r = $br->post("/t/alpha/invoices/$id", ['version' => inv_ver($env, $id), 'title' => 'KI-Workshop', 'format' => 'zugferd', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30',
            'due_days' => '10', 'buyer_order_reference' => 'PO-4711', 'note' => 'Vielen Dank.',
            'item_desc' => ['Workshop „KI-Strategie“', 'Fachbuch'], 'item_product' => ['', ''], 'item_qty' => ['2,5', '2'], 'item_unit' => ['Tag', 'Stk'],
            'item_price' => ['1.200,00', '39,99'], 'item_discount' => ['10', '0'], 'item_tax' => ['19', '7']]);
        T::eq(303, $r->status, 'Entwurf gespeichert');
        $inv = $env->db->one('SELECT * FROM invoices WHERE id = ?', [$id]);
        T::eq(270000 + 7998, (int)$inv['net_cents'], 'Netto aus Positionen');
        T::eq(270000 + 7998 + 51300 + 560, (int)$inv['gross_cents'], 'Steuer je Satz');
        T::eq(200, $br->get("/t/alpha/invoices/$id/pdf")->status, 'Vorschau-PDF für Entwurf');
        T::eq(409, $br->post("/t/alpha/invoices/$id/issue", ['version' => '1'])->status, 'veraltete Version → Konflikt');
        T::eq(303, $br->post("/t/alpha/invoices/$id/issue", ['version' => inv_ver($env, $id)])->status, 'festgeschrieben');
        $inv = $env->db->one('SELECT * FROM invoices WHERE id = ?', [$id]);
        T::eq('RE-' . gmdate('Y') . '-001', $inv['number'], 'fortlaufende Nummer');
        T::eq('issued', $inv['status'], 'Status offen');
        $pdf = base64_decode($inv['pdf_doc']);
        T::eq($inv['pdf_sha256'], hash('sha256', $pdf), 'Prüfsumme PDF');
        T::ok(str_starts_with($pdf, '%PDF-1.7'), 'PDF');
        T::contains('pdfaid:part>3', $pdf, 'PDF/A-3 Kennung');
        T::contains('/AFRelationship /Alternative', $pdf, 'eingebettete Rechnungsdaten');
        T::contains('<ram:ID>urn:cen.eu:en16931:2017</ram:ID>', $inv['xml_doc'], 'Profil EN 16931');
        T::contains('<ram:BuyerReference>PO-4711</ram:BuyerReference>', $inv['xml_doc'], 'Käuferreferenz aus Bestellnummer');
        T::contains('<ram:IBANID>DE02120300000000202051</ram:IBANID>', $inv['xml_doc'], 'IBAN');
        T::contains('unitCode="DAY"', $inv['xml_doc'], 'Einheit Tag');
        T::contains('<ram:GrandTotalAmount>3298.58</ram:GrandTotalAmount>', $inv['xml_doc'], 'Bruttosumme');
        $xml = new DOMDocument();
        T::ok($xml->loadXML($inv['xml_doc']), 'wohlgeformtes XML');
        inv_dump('zugferd.pdf', $pdf);
        T::eq(422, $br->post("/t/alpha/invoices/$id", ['version' => inv_ver($env, $id), 'title' => 'geändert'])->status, 'festgeschrieben = unveränderlich');
        T::eq(422, $br->post("/t/alpha/invoices/$id/discard")->status, 'festgeschrieben nicht löschbar');
        T::eq($pdf, $br->get("/t/alpha/invoices/$id/pdf")->body, 'Archiv-PDF wird unverändert ausgeliefert');
        T::eq($inv['xml_doc'], $br->get("/t/alpha/invoices/$id/xml")->body, 'Archiv-XML');
        T::eq(1, (int)$env->db->value("SELECT COUNT(*) FROM audit_log WHERE action = 'invoice.issued'"), 'Audit');
        // Teilrechnung: weiterer Entwurf über den Restbetrag
        $id2 = inv_draft($env, $br, $order);
        T::eq(500000 - 277998, (int)$env->db->value('SELECT net_cents FROM invoices WHERE id = ?', [$id2]), 'Restbetrag des Auftrags');
        T::eq(303, $br->post("/t/alpha/invoices/$id2/discard")->status, 'Entwurf verworfen');
        T::eq(0, (int)$env->db->value('SELECT COUNT(*) FROM invoices WHERE id = ?', [$id2]), 'Entwurf gelöscht');
    },
    'Rechnung: Versand an Rechnungs-Mailadresse mit PDF, bezahlt, Storno mit Rechnungskorrektur' => function () {
        extract(inv_setup());
        inv_settings($br);
        inv_company($env, $br, $co);
        $id = inv_draft($env, $br, $order);
        $br->post("/t/alpha/invoices/$id/issue", ['version' => inv_ver($env, $id)]);
        T::contains('buchhaltung@kunde-alpha.de', $br->get("/t/alpha/invoices/$id")->body, 'Empfänger vorbelegt aus Kundenstamm');
        $before = count($env->mails());
        T::eq(303, $br->post("/t/alpha/invoices/$id/send", ['to_email' => 'buchhaltung@kunde-alpha.de', 'message' => ''])->status, 'versendet');
        $mails = $env->mails();
        T::eq($before + 1, count($mails), 'Mail sofort versendet');
        $raw = file_get_contents(end($mails));
        T::contains('multipart/mixed', $raw, 'mit Anhang');
        T::contains('filename="Rechnung_RE-' . gmdate('Y') . '-001.pdf"', $raw, 'PDF angehängt');
        T::ok($env->db->value('SELECT sent_at FROM invoices WHERE id = ?', [$id]) !== null, 'Versand vermerkt');
        T::eq(303, $br->post("/t/alpha/invoices/$id/paid", ['version' => inv_ver($env, $id), 'paid_at' => '2026-12-20'])->status, 'bezahlt');
        T::eq('2026-12-20', $env->db->value('SELECT paid_at FROM invoices WHERE id = ?', [$id]), 'Zahlungsdatum');
        T::eq(303, $br->post("/t/alpha/invoices/$id/cancel", ['version' => inv_ver($env, $id), 'reason' => 'Falscher Leistungszeitraum'])->status, 'storniert');
        T::eq('cancelled', $env->db->value('SELECT status FROM invoices WHERE id = ?', [$id]), 'Original storniert');
        $cn = $env->db->one('SELECT * FROM invoices WHERE cancels_invoice_id = ?', [$id]);
        T::eq(381, (int)$cn['type_code'], 'Rechnungskorrektur');
        T::eq('RE-' . gmdate('Y') . '-002', $cn['number'], 'eigene Nummer im selben Kreis');
        T::eq('issued', $cn['status'], 'sofort festgeschrieben');
        T::contains('<ram:TypeCode>381</ram:TypeCode>', $cn['xml_doc'], 'Typ 381');
        T::contains('<ram:IssuerAssignedID>RE-' . gmdate('Y') . '-001</ram:IssuerAssignedID>', $cn['xml_doc'], 'Bezug auf Originalrechnung');
        inv_dump('storno.pdf', base64_decode($cn['pdf_doc']));
        T::eq(422, $br->post("/t/alpha/invoices/{$cn['id']}/cancel", ['version' => (string)$cn['version']])->status, 'Korrektur nicht stornierbar');
        T::eq(0, \App\Billing\Invoices::invoicedNet($env->db, $t, $order), 'stornierte Rechnung zählt nicht als berechnet');
    },
    'Rechnung: XRechnung verlangt Kontaktangaben und verschickt die XML' => function () {
        extract(inv_setup());
        inv_settings($br, ['inv_contact' => '', 'inv_phone' => '']);
        inv_company($env, $br, $co, ['einvoice_format' => 'xrechnung', 'buyer_reference' => '04011000-12345-03']);
        $id = inv_draft($env, $br, $order);
        T::eq('xrechnung', $env->db->value('SELECT format FROM invoices WHERE id = ?', [$id]), 'Format aus Kundenstamm');
        $r = $br->post("/t/alpha/invoices/$id/issue", ['version' => inv_ver($env, $id)]);
        T::eq(422, $r->status, 'ohne Ansprechperson nicht festschreibbar');
        T::contains('XRechnung: Ansprechperson', $r->body, 'Hinweis');
        inv_settings($br);
        T::eq(303, $br->post("/t/alpha/invoices/$id/issue", ['version' => inv_ver($env, $id)])->status, 'festgeschrieben');
        $xml = (string)$env->db->value('SELECT xml_doc FROM invoices WHERE id = ?', [$id]);
        T::contains('urn:xeinkauf.de:kosit:xrechnung_3.0', $xml, 'XRechnung 3.0');
        T::contains('<ram:BuyerReference>04011000-12345-03</ram:BuyerReference>', $xml, 'Leitweg-ID');
        T::contains('<ram:URIID schemeID="EM">buchhaltung@kunde-alpha.de</ram:URIID>', $xml, 'elektronische Adresse Käufer');
        inv_dump('xrechnung.xml', $xml);
        $br->post("/t/alpha/invoices/$id/send", ['to_email' => 'buchhaltung@kunde-alpha.de']);
        $mails = $env->mails();
        T::contains('filename="Rechnung_RE-' . gmdate('Y') . '-001.xml"', file_get_contents(end($mails)), 'XML angehängt');
    },
    'Rechnung: 0 % braucht Befreiungshinweis, EU-Kunde mit USt-IdNr. wird Reverse Charge' => function () {
        extract(inv_setup());
        inv_settings($br);
        inv_company($env, $br, $co, ['country_code' => 'AT', 'vat_id' => 'ATU12345678']);
        $id = inv_draft($env, $br, $order);
        $br->post("/t/alpha/invoices/$id", ['version' => inv_ver($env, $id), 'format' => 'zugferd', 'due_days' => '14',
            'item_desc' => ['Beratung'], 'item_product' => [''], 'item_qty' => ['1'], 'item_unit' => ['pauschal'], 'item_price' => ['1.000,00'], 'item_discount' => ['0'], 'item_tax' => ['0']]);
        T::eq(303, $br->post("/t/alpha/invoices/$id/issue", ['version' => inv_ver($env, $id)])->status, 'Reverse Charge festgeschrieben');
        $xml = (string)$env->db->value('SELECT xml_doc FROM invoices WHERE id = ?', [$id]);
        T::contains('<ram:CategoryCode>AE</ram:CategoryCode>', $xml, 'Kategorie AE');
        T::contains('VATEX-EU-AE', $xml, 'Befreiungscode');
        inv_dump('reverse.pdf', base64_decode((string)$env->db->value('SELECT pdf_doc FROM invoices WHERE id = ?', [$id])));
        // Inland ohne Befreiungshinweis → nicht festschreibbar
        inv_company($env, $br, $co, ['country_code' => 'DE', 'vat_id' => '']);
        $br->post("/t/alpha/invoices/$id/cancel", ['version' => inv_ver($env, $id)]);
        $id2 = inv_draft($env, $br, $order);
        $br->post("/t/alpha/invoices/$id2", ['version' => inv_ver($env, $id2), 'format' => 'zugferd', 'due_days' => '14',
            'item_desc' => ['Seminar'], 'item_product' => [''], 'item_qty' => ['1'], 'item_unit' => [''], 'item_price' => ['500'], 'item_discount' => ['0'], 'item_tax' => ['0']]);
        T::eq(422, $br->post("/t/alpha/invoices/$id2/issue", ['version' => inv_ver($env, $id2)])->status, 'ohne Befreiungshinweis abgelehnt');
    },
    'Rechnung: Mandantentrennung und Rechte' => function () {
        extract(inv_setup());
        inv_settings($br);
        inv_company($env, $br, $co);
        $id = inv_draft($env, $br, $order);
        $br->post("/t/alpha/invoices/$id/issue", ['version' => inv_ver($env, $id)]);
        $other = $env->browser();
        $other->login('chef@beta.de');
        foreach (["/t/beta/invoices/$id", "/t/beta/invoices/$id/pdf", "/t/beta/invoices/$id/xml"] as $u) {
            T::eq(404, $other->get($u)->status, "fremder Mandant: $u");
        }
        T::eq(404, $other->post("/t/beta/invoices/$id/cancel", ['version' => '2'])->status, 'fremder Mandant: Storno');
        T::eq(404, $other->post("/t/beta/orders/$order/invoices")->status, 'fremder Mandant: Entwurf aus fremdem Auftrag');
        T::notContains('RE-', $other->get('/t/beta/invoices')->body, 'Liste ohne fremde Rechnungen');
        $cons = $env->browser();
        $cons->login('berater@alpha.de');
        T::eq(200, $cons->get("/t/alpha/invoices/$id")->status, 'Beratung liest Rechnungen im Team');
        T::eq(403, $cons->post("/t/alpha/orders/$order/invoices")->status, 'Beratung erstellt keine Rechnung');
        T::eq(403, $cons->post("/t/alpha/invoices/$id/cancel", ['version' => inv_ver($env, $id)])->status, 'Beratung storniert nicht');
        T::eq(403, $cons->get('/t/alpha/settings/invoicing')->status, 'Einstellungen nur mit Mandantenadministration');
        T::eq(419, $br->post("/t/alpha/invoices/$id/issue", ['version' => '9'], false)->status, 'ohne CSRF abgelehnt');
    },
    'Rechnung: Bausteine (IBAN-Prüfung, Beträge, Einheiten, Schrift)' => function () {
        T::ok(\App\Billing\Invoices::validIban('DE02120300000000202051'), 'gültige IBAN');
        T::ok(!\App\Billing\Invoices::validIban('DE02120300000000202052'), 'falsche Prüfziffer');
        T::eq('-12.05', \App\Billing\Cii::amount(-1205), 'negativer Betrag');
        T::eq('1080.00', \App\Billing\Cii::price(108000), 'Preis');
        T::eq('10.9995', \App\Billing\Cii::price(1099.95), 'Preis mit Bruchteil');
        T::eq('2.500', \App\Billing\Cii::qty(2500), 'Menge');
        T::eq('HUR', \App\Billing\Cii::unitCode('Std.'), 'Stunde');
        T::eq('C62', \App\Billing\Cii::unitCode(''), 'Stück (Standard)');
        T::eq("Gr\xFC\xDFe \x80", \App\Billing\TrueType::winAnsi('Grüße €'), 'WinAnsi');
        T::eq('?', \App\Billing\TrueType::winAnsi('✓'), 'nicht darstellbar');
        $icc = \App\Billing\PdfA::srgbProfile();
        T::eq(strlen($icc), unpack('N', $icc)[1], 'ICC-Größe im Kopf');
    },
];
