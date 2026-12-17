<?php
declare(strict_types=1);

use App\Core\Mailer;
use App\Marketing\NewsletterHtml;
use App\Ops\Tick;

/** Newsletter (E-037): Verteiler, Editor-HTML, Anhänge, Planung, Versand, Abmeldung, Isolation. */

function nl_setup(): array
{
    $env = new Env();
    $t = $env->tenant('Alpha', 'alpha');
    $b = $env->tenant('Beta', 'beta');
    foreach (['chef@alpha.de' => 'admin', 'marketing@alpha.de' => 'marketing', 'berater@alpha.de' => 'consultant', 'leser@alpha.de' => 'reader'] as $mail => $role) {
        $env->member($t, $env->user($mail), $role, $role === 'consultant' ? 'Vertrieb' : null);
    }
    $env->member($b, $env->user('chef@beta.de'), 'admin');
    $tick = fn() => Tick::run($env->db, new Mailer($env->cfg), $env->cfg);
    $contact = function (int $tid, string $first, string $email, string $consent = 'granted', ?int $owner = null, ?int $team = null) use ($env): int {
        $now = utc_now();
        return $env->db->insert('contacts', ['tenant_id' => $tid, 'first_name' => $first, 'last_name' => 'Muster', 'email' => $email, 'email_consent' => $consent,
            'owner_user_id' => $owner, 'team_id' => $team, 'city' => 'Kiel', 'created_at' => $now, 'updated_at' => $now]);
    };
    return compact('env', 't', 'b', 'tick', 'contact');
}

/** Gefangene Mail an eine Adresse: [Kopf, entschlüsselte Teile (Typ => Inhalt), Anhangnamen]. */
function nl_mail(Env $env, string $to): ?array
{
    foreach ($env->mails() as $f) {
        $raw = (string)file_get_contents($f);
        if (!str_contains($raw, "To: <$to>")) {
            continue;
        }
        [$head] = explode("\r\n\r\n", $raw, 2);
        $parts = [];
        preg_match_all('#Content-Type: (text/plain|text/html)[^\r\n]*\r\nContent-Transfer-Encoding: base64\r\n\r\n([A-Za-z0-9+/=\r\n]+)#', $raw, $m, PREG_SET_ORDER);
        foreach ($m as $p) {
            $parts[$p[1]] = base64_decode(str_replace("\r\n", '', $p[2]));
        }
        preg_match_all('#Content-Disposition: attachment; filename="([^"]+)"#', $raw, $a);
        return [$head, $parts, $a[1]];
    }
    return null;
}

return [
    'Newsletter: HTML-Bereinigung (Allowlist) und Textfassung' => function () {
        $dirty = '<p onclick="x()">Hallo <b>{{first_name}}</b><script>alert(1)</script></p><div>Zeile</div><img src="javascript:alert(1)"><img src="/nl/bild/' . str_repeat('a', 40) . '" onerror="x" width="900">'
            . '<a href="javascript:alert(1)">böse</a> <a href="https://example.org/a?b=1&c=2" target="_blank">gut</a><a href="https://x.de/{{email}}">pl</a>'
            . '<style>p{}</style><iframe src="https://x"></iframe><span style="color:red">farbig</span><table><tr><td>Zelle</td></tr></table><h2>Titel</h2><ul><li>eins</li></ul>';
        $h = NewsletterHtml::sanitize($dirty);
        foreach (['onclick', 'script', 'alert', 'onerror', 'style', 'iframe', 'target', 'javascript', '<span', '<table', '<div'] as $bad) {
            T::notContains($bad, $h, "entfernt: $bad");
        }
        T::contains('<p>Hallo <b>{{first_name}}</b></p>', $h, 'Absatz + Fett bleiben');
        T::contains('<p>Zeile</p>', $h, 'div → p');
        T::contains('<img src="/nl/bild/' . str_repeat('a', 40) . '" width="600">', $h, 'eigenes Bild, Breite begrenzt');
        T::contains('<a href="https://example.org/a?b=1&amp;c=2">gut</a>', $h, 'Link escaped');
        T::contains('böse', $h, 'Text eines unsicheren Links bleibt');
        T::notContains('href="https://x.de/', $h, 'Platzhalter im Linkziel verworfen');
        T::contains('farbig', $h, 'span ausgepackt');
        T::contains('<h2>Titel</h2><ul><li>eins</li></ul>', $h, 'Überschrift + Liste');
        T::eq(['https://example.org/a?b=1&c=2'], NewsletterHtml::urls($h), 'Linkziele für Klickzählung');
        $r = NewsletterHtml::render('<p>{{first_name}}</p>', ['first_name' => '<script>x</script>']);
        T::eq('<p>&lt;script&gt;x&lt;/script&gt;</p>', $r, 'Platzhalterwerte escaped');
        $txt = NewsletterHtml::toText('<h2>Neu</h2><p>Hallo <a href="https://a.de">hier</a></p><ul><li>eins</li><li>zwei</li></ul>');
        T::contains('NEU', $txt, 'Überschrift im Text');
        T::contains('hier (https://a.de)', $txt, 'Link im Text');
        T::contains('• zwei', $txt, 'Liste im Text');
    },

    'Newsletter: Verteiler wählen, planen, nur mit Einwilligung versenden, Anhänge, Bilder, Abmelden (Verteiler/ganz/Ein-Klick)' => function () {
        extract(nl_setup());
        $anna = $contact($t, 'Anna', 'anna@nordlicht-kiel.de');
        $bert = $contact($t, 'Bert', 'bert@nordlicht-kiel.de');
        $carl = $contact($t, 'Carl', 'carl@nordlicht-kiel.de', 'unknown');
        $dora = $contact($t, 'Dora', 'dora@hamburg-firma.de');
        $dup = $contact($t, 'Anna2', 'ANNA@nordlicht-kiel.de');   // Dublette derselben Adresse
        $fremd = $contact($b, 'Fremd', 'fremd@beta-firma.de');
        $br = $env->browser();
        $br->login('marketing@alpha.de');
        T::eq(303, $br->post('/t/alpha/lists', ['name' => 'Kunden-Info'])->status, 'Verteiler angelegt');
        $list = (int)$env->db->value("SELECT id FROM mailing_lists WHERE tenant_id = ? AND name = 'Kunden-Info'", [$t]);
        $page = $br->get("/t/alpha/lists/$list?pick=1&q=nordlicht&consent=all")->body;
        T::contains('carl@nordlicht-kiel.de', $page, 'Auswahl zeigt Kontakte');
        T::notContains('fremd@beta-firma.de', $page, 'kein fremder Mandant in der Auswahl');
        $br->post("/t/alpha/lists/$list/members", ['contact_ids' => [(string)$anna, (string)$bert, (string)$carl, (string)$dup, (string)$fremd]]);
        T::eq(4, (int)$env->db->value('SELECT COUNT(*) FROM mailing_list_members WHERE list_id = ?', [$list]), 'nur eigene Kontakte aufgenommen');
        // Dora über eine dynamische Zielgruppe (Hamburg)
        $br->post('/t/alpha/segments', ['name' => 'Hamburger', 'entity' => 'contact', 'match_mode' => 'all', 'rules' => [['field' => 'email', 'op' => 'contains', 'value' => 'hamburg']]]);
        $seg = (int)$env->db->value("SELECT id FROM segments WHERE tenant_id = ? AND name = 'Hamburger'", [$t]);
        $v = (int)$env->db->value('SELECT version FROM mailing_lists WHERE id = ?', [$list]);
        T::eq(303, $br->post("/t/alpha/lists/$list", ['name' => 'Kunden-Info', 'segment_id' => (string)$seg, 'version' => (string)$v])->status, 'Zielgruppe verknüpft');
        T::eq(422, $br->post("/t/alpha/lists/$list", ['name' => 'X', 'version' => (string)$v])->status, 'veraltete Version → Konflikt');
        $lp = $br->get("/t/alpha/lists/$list")->body;
        T::contains('4</div><div class="label">Empfänger', $lp, '4 Adressen (Dublette einmal, Dora über Zielgruppe)');
        T::contains('3</div><div class="label">mit Werbeeinwilligung', $lp, 'Anna, Bert, Dora erreichbar');

        // Newsletter anlegen: HTML wird bereinigt
        $r = $br->post('/t/alpha/newsletters', ['name' => 'Januar', 'subject' => 'Neues für {{first_name}}', 'preheader' => 'Kurz notiert',
            'body_html' => '<h2>Hallo {{first_name}}</h2><p>Mehr <a href="https://nordlicht-event.de/info">Infos</a><script>x()</script></p>', 'list_ids' => [(string)$list]]);
        T::eq(303, $r->status, 'Newsletter angelegt');
        $nid = (int)$env->db->value('SELECT id FROM newsletters WHERE tenant_id = ?', [$t]);
        $nl = $env->db->one('SELECT * FROM newsletters WHERE id = ?', [$nid]);
        T::notContains('script', $nl['body_html'], 'Skript entfernt');
        T::eq('draft', $nl['status'], 'Entwurf');
        T::eq(200, $br->get("/t/alpha/newsletters/$nid")->status, 'Bearbeiten-Seite');
        $pv = $br->get("/t/alpha/newsletters/$nid/preview");
        T::contains('sandbox', $pv->headers['Content-Security-Policy'], 'Vorschau mit eigener strenger CSP');
        T::contains('Hallo Marketing', $pv->body, 'Vorschau mit eigenen Daten');

        // Dateien: PDF als Anhang, PNG als Bild im Text
        $png = "\x89PNG\r\n\x1a\n" . str_repeat("\0", 40);
        T::eq(303, $br->upload("/t/alpha/newsletters/$nid/files", [], 'file', 'Programm.pdf', "%PDF-1.4\n%Test")->status, 'PDF hochgeladen');
        $br->upload("/t/alpha/newsletters/$nid/files", [], 'file', 'Bild.png', $png);
        $img = $env->db->one("SELECT * FROM attachments WHERE tenant_id = ? AND resource = 'newsletter' AND filename = 'Bild.png'", [$t]);
        T::eq(200, $env->browser()->get('/nl/bild/' . $img['storage_key'])->status, 'Bild öffentlich abrufbar (für Mailprogramme)');
        $pdf = (int)$env->db->value("SELECT id FROM attachments WHERE filename = 'Programm.pdf'");
        T::eq(404, $env->browser()->get('/nl/bild/' . $env->db->value('SELECT storage_key FROM attachments WHERE id = ?', [$pdf]))->status, 'PDF nicht öffentlich');
        T::eq(404, $br->get("/t/alpha/files/$pdf")->status, 'Newsletter-Datei nicht über allgemeine Dateiroute');
        T::eq(200, $br->get("/t/alpha/newsletters/$nid/files/$pdf")->status, 'Download über den Newsletter');
        $v = (int)$env->db->value('SELECT version FROM newsletters WHERE id = ?', [$nid]);
        $br->post("/t/alpha/newsletters/$nid", ['name' => 'Januar', 'subject' => 'Neues für {{first_name}}', 'version' => (string)$v, 'list_ids' => [(string)$list],
            'body_html' => $nl['body_html'] . '<p><img src="/nl/bild/' . $img['storage_key'] . '" alt="Team"></p>']);
        T::contains('/nl/bild/' . $img['storage_key'], (string)$env->db->value('SELECT body_html FROM newsletters WHERE id = ?', [$nid]), 'Bild im Text');

        // Testversand an die eigene Adresse
        T::eq(303, $br->post("/t/alpha/newsletters/$nid/test")->status, 'Testversand');
        [$head, $parts] = nl_mail($env, 'marketing@alpha.de');
        T::contains('Hallo Marketing', $parts['text/html'], 'Test-HTML personalisiert');

        // Planung in der Zukunft → noch kein Versand
        $br->post("/t/alpha/newsletters/$nid/schedule", ['when' => 'later', 'send_at' => utc_to_local_input(gmdate('Y-m-d H:i:s', time() + 7200))]);
        T::eq('scheduled', $env->db->value('SELECT status FROM newsletters WHERE id = ?', [$nid]), 'geplant');
        $tick();
        T::eq(0, (int)$env->db->value('SELECT COUNT(*) FROM outbound_messages WHERE newsletter_id = ?', [$nid]), 'vor dem Zeitpunkt nichts eingereiht');
        $env->db->run('UPDATE newsletters SET scheduled_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() - 60), $nid]);
        $tick();
        T::eq(4, (int)$env->db->value('SELECT COUNT(*) FROM outbound_messages WHERE newsletter_id = ?', [$nid]), '4 Adressen (Dublette einmal)');
        T::eq(3, (int)$env->db->value("SELECT COUNT(*) FROM outbound_messages WHERE newsletter_id = ? AND status = 'sent'", [$nid]), 'nur 3 mit Einwilligung versendet');
        T::eq('keine Einwilligung für Werbung', $env->db->value("SELECT reason FROM outbound_messages WHERE newsletter_id = ? AND to_email = 'carl@nordlicht-kiel.de'", [$nid]), 'Carl unterdrückt');
        T::eq('sent', $env->db->value('SELECT status FROM newsletters WHERE id = ?', [$nid]), 'Newsletter abgeschlossen');
        T::ok((bool)$env->db->value("SELECT 1 FROM outbound_messages WHERE newsletter_id = ? AND to_email = 'dora@hamburg-firma.de' AND status = 'sent'", [$nid]), 'Dora über Zielgruppe');
        [$head, $parts, $files] = nl_mail($env, 'anna@nordlicht-kiel.de');
        T::contains('List-Unsubscribe: <https://crm.example.org/u/', $head, 'Ein-Klick-Abmeldung im Kopf');
        T::contains('List-Unsubscribe-Post: List-Unsubscribe=One-Click', $head, 'RFC 8058');
        T::contains('Hallo Anna', $parts['text/html'], 'HTML personalisiert');
        T::contains('src="https://crm.example.org/nl/bild/' . $img['storage_key'] . '"', $parts['text/html'], 'Bild mit absoluter Adresse');
        T::contains('/u/', $parts['text/html'], 'Abmeldelink im HTML');
        T::contains('HALLO ANNA', $parts['text/plain'], 'Textfassung');
        T::eq(['Programm.pdf'], $files, 'PDF angehängt, eingebettetes Bild nicht');
        T::eq(422, $br->post("/t/alpha/newsletters/$nid", ['name' => 'X', 'subject' => 'Y'])->status, 'versendet → nicht mehr änderbar');

        // Abmeldung nur vom Verteiler (Bert): Einwilligung bleibt
        $tok = (string)$env->db->value("SELECT token FROM outbound_messages WHERE newsletter_id = ? AND to_email = 'bert@nordlicht-kiel.de'", [$nid]);
        $pub = $env->browser();
        T::contains('Kunden-Info', $pub->get("/u/$tok")->body, 'Abmeldeseite nennt den Verteiler');
        T::eq(200, $pub->post("/u/$tok", ['scope' => 'list'])->status, 'vom Verteiler abgemeldet');
        T::ok((bool)$env->db->value('SELECT unsubscribed_at FROM mailing_list_members WHERE list_id = ? AND contact_id = ?', [$list, $bert]), 'Mitglied abgemeldet');
        T::eq('granted', $env->db->value('SELECT email_consent FROM contacts WHERE id = ?', [$bert]), 'Einwilligung bleibt');
        // Abmeldung von der Zielgruppe (Dora) wirkt auch gegen die Zielgruppe
        $tokD = (string)$env->db->value("SELECT token FROM outbound_messages WHERE newsletter_id = ? AND to_email = 'dora@hamburg-firma.de'", [$nid]);
        $pub->post("/u/$tokD", ['scope' => 'list']);
        // Ein-Klick (Anna): ohne CSRF, widerruft Einwilligung
        $tokA = (string)$env->db->value("SELECT token FROM outbound_messages WHERE newsletter_id = ? AND to_email = 'anna@nordlicht-kiel.de'", [$nid]);
        T::eq(200, $env->browser()->post("/u/$tokA/1click", ['List-Unsubscribe' => 'One-Click'], false)->status, 'Ein-Klick-Abmeldung');
        T::eq('revoked', $env->db->value('SELECT email_consent FROM contacts WHERE id = ?', [$anna]), 'Anna widerrufen');
        $s = App\Marketing\Newsletters::stats($env->db, $t, $nid);
        T::eq(3, $s['unsubscribed'], 'Abmeldungen gezählt');

        // Kopie → zweite Ausgabe erreicht niemanden mehr außer … niemandem (Bert/Dora vom Verteiler ab, Anna gesperrt, Carl ohne Einwilligung)
        $br->post("/t/alpha/newsletters/$nid/copy");
        $copy = (int)$env->db->value('SELECT MAX(id) FROM newsletters WHERE tenant_id = ?', [$t]);
        T::ok($copy !== $nid && $env->db->value('SELECT status FROM newsletters WHERE id = ?', [$copy]) === 'draft', 'Kopie als Entwurf');
        T::eq(2, (int)$env->db->value("SELECT COUNT(*) FROM attachments WHERE resource = 'newsletter' AND record_id = ? AND deleted_at IS NULL", [$copy]), 'Dateien mitkopiert');
        T::notContains($img['storage_key'], (string)$env->db->value('SELECT body_html FROM newsletters WHERE id = ?', [$copy]), 'Bildverweis auf Kopie umgestellt');
        $br->post("/t/alpha/newsletters/$copy/schedule", ['when' => 'now']);
        T::eq('draft', $env->db->value('SELECT status FROM newsletters WHERE id = ?', [$copy]), 'niemand erreichbar → keine Planung');
    },

    'Newsletter: Rechte, Sichtbereich, Mandantentrennung, Abbruch, Testmandant' => function () {
        extract(nl_setup());
        $vertrieb = $env->teamId($t, 'Vertrieb');
        $own = $contact($t, 'Team', 'team@kunde-eins.de', 'granted', null, $vertrieb);
        $other = $contact($t, 'Andere', 'andere@kunde-zwei.de');
        $env->db->insert('mailing_lists', ['tenant_id' => $t, 'name' => 'Alle', 'created_at' => utc_now(), 'updated_at' => utc_now()]);
        $list = (int)$env->db->value('SELECT id FROM mailing_lists WHERE tenant_id = ?', [$t]);
        foreach ([$own, $other] as $cid) {
            $env->db->insert('mailing_list_members', ['tenant_id' => $t, 'list_id' => $list, 'contact_id' => $cid, 'created_at' => utc_now()]);
        }
        $rd = $env->browser();
        $rd->login('leser@alpha.de');
        T::eq(403, $rd->get('/t/alpha/newsletters')->status, 'Leserolle: keine Newsletter');
        T::eq(403, $rd->get('/t/alpha/lists')->status, 'Leserolle: keine Verteiler');
        $be = $env->browser();
        $be->login('chef@beta.de');
        T::eq(404, $be->get('/t/alpha/newsletters')->status, 'fremder Mandant: kein Zugang');
        T::eq(404, $be->get("/t/beta/lists/$list")->status, 'Verteiler-ID des anderen Mandanten unsichtbar');
        $ch = $env->browser();
        $ch->login('chef@alpha.de');
        foreach (['/newsletters', '/newsletters/new', '/lists', '/lists/new', "/lists/$list"] as $p) {
            T::eq(200, $ch->get('/t/alpha' . $p)->status, "Seite $p");
        }
        $ch->post('/t/alpha/newsletters', ['name' => 'N', 'subject' => 'S', 'body_html' => '<p>Text</p>', 'list_ids' => [(string)$list]]);
        $nid = (int)$env->db->value('SELECT id FROM newsletters WHERE tenant_id = ?', [$t]);
        T::eq(404, $be->get("/t/beta/newsletters/$nid")->status, 'Newsletter-ID des anderen Mandanten unsichtbar');
        T::eq(404, $be->post("/t/beta/newsletters/$nid/schedule", ['when' => 'now'])->status, 'kein fremdes Planen');
        // Versand im Sichtbereich der planenden Person: eine Beraterin (Team Vertrieb) hätte nur „Team“ – hier plant der Admin (alle)
        $ch->post("/t/alpha/newsletters/$nid/schedule", ['when' => 'now']);
        // Sichtbereich enger machen: planende Person verliert Versandrecht → zurück in den Entwurf
        $admin = (int)$env->db->value("SELECT id FROM users WHERE email = 'chef@alpha.de'");
        $env->db->run("UPDATE memberships SET status = 'suspended' WHERE user_id = ? AND tenant_id = ?", [$admin, $t]);
        $tick();
        T::eq('draft', $env->db->value('SELECT status FROM newsletters WHERE id = ?', [$nid]), 'ohne Recht kein Versand');
        T::eq(0, (int)$env->db->value('SELECT COUNT(*) FROM outbound_messages WHERE newsletter_id = ?', [$nid]), 'nichts eingereiht');
        $env->db->run("UPDATE memberships SET status = 'active' WHERE user_id = ? AND tenant_id = ?", [$admin, $t]);
        // Berater-Sichtbereich (Team): planen über Datenbank simulieren
        $cons = (int)$env->db->value("SELECT id FROM users WHERE email = 'berater@alpha.de'");
        $env->db->run("INSERT INTO role_permissions (tenant_id, role_id, permission, scope) SELECT tenant_id, id, 'marketing.send', 'tenant' FROM roles WHERE tenant_id = ? AND role_key = 'consultant'", [$t]);
        $env->db->run("UPDATE newsletters SET status = 'scheduled', scheduled_at = ?, scheduled_by_user_id = ? WHERE id = ?", [gmdate('Y-m-d H:i:s', time() - 60), $cons, $nid]);
        App\Marketing\Newsletters::processDue($env->db);
        T::eq(['team@kunde-eins.de'], array_column($env->db->all('SELECT to_email FROM outbound_messages WHERE newsletter_id = ?', [$nid]), 'to_email'), 'nur Kontakte im Sichtbereich der planenden Person');
        // Abbruch: wartende Nachrichten gehen nicht mehr hinaus
        $ch->post("/t/alpha/newsletters/$nid/cancel");
        T::eq('cancelled', $env->db->value('SELECT status FROM newsletters WHERE id = ?', [$nid]), 'abgebrochen');
        T::eq('Versand abgebrochen', $env->db->value('SELECT reason FROM outbound_messages WHERE newsletter_id = ?', [$nid]), 'Nachricht unterdrückt');
        // Testmandant versendet nichts
        $d = $env->tenant('Demo', 'demo', true);
        $env->member($d, $admin, 'admin');
        $dc = $contact($d, 'Demo', 'demo@example.com');
        $env->db->insert('mailing_lists', ['tenant_id' => $d, 'name' => 'D', 'created_at' => utc_now(), 'updated_at' => utc_now()]);
        $dl = (int)$env->db->value('SELECT id FROM mailing_lists WHERE tenant_id = ?', [$d]);
        $env->db->insert('mailing_list_members', ['tenant_id' => $d, 'list_id' => $dl, 'contact_id' => $dc, 'created_at' => utc_now()]);
        $ch->post('/t/demo/newsletters', ['name' => 'D', 'subject' => 'D', 'body_html' => '<p>x</p>', 'list_ids' => [(string)$dl]]);
        $dn = (int)$env->db->value('SELECT id FROM newsletters WHERE tenant_id = ?', [$d]);
        $ch->post("/t/demo/newsletters/$dn/schedule", ['when' => 'now']);
        $tick();
        T::eq('Testmandant – kein Versand', $env->db->value('SELECT reason FROM outbound_messages WHERE newsletter_id = ?', [$dn]), 'Testmandant unterdrückt');
    },
];
