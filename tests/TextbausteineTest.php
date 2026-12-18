<?php
declare(strict_types=1);

use App\Support\Snippets;

// Textbausteine mit Gültigkeit, Bereich, Einsatzbereich und automatischem Anhängen (E-036)

function tb_area(Env $env, int $tid, string $name): int
{
    $now = utc_now();
    return $env->db->insert('areas', ['tenant_id' => $tid, 'name' => $name, 'created_at' => $now, 'updated_at' => $now]);
}

function tb_snippet(Env $env, int $tid, array $d): int
{
    $now = utc_now();
    return $env->db->insert('text_snippets', $d + ['tenant_id' => $tid, 'title' => 'X', 'body' => 'X', 'mode' => 'insert', 'channel' => 'service', 'active' => 1, 'created_at' => $now, 'updated_at' => $now]);
}

return [
    'Textbausteine (E-036): anlegen mit Gültigkeit und Bereich, Prüfungen, Status, Versionskonflikt' => function () {
        extract(lk_setup());
        $db = $env->db;
        $werk = tb_area($env, $t, 'Werkstatt');
        $br = $env->browser();
        $br->login('chef@alpha.de');
        T::eq(200, $br->get('/t/alpha/snippets/new')->status, 'Formular');
        $r = $br->post('/t/alpha/snippets', ['title' => 'Urlaub', 'body' => 'Wir sind im Urlaub.', 'mode' => 'append', 'channel' => 'service', 'area_id' => (string)$werk,
            'valid_from' => '2030-01-10', 'valid_until' => '2030-01-01', 'active' => '1']);
        T::contains('liegt vor', $r->body, 'bis vor ab abgelehnt (Formular mit Meldung)');
        T::contains('Unbekannter Bereich', $br->post('/t/alpha/snippets', ['title' => 'A', 'body' => 'B', 'mode' => 'append', 'channel' => 'service', 'area_id' => '999999'])->body, 'fremder/unbekannter Bereich');
        T::contains('Verwendung wählen', $br->post('/t/alpha/snippets', ['title' => 'A', 'body' => 'B', 'mode' => 'drucken', 'channel' => 'service'])->body, 'unbekannte Verwendung');
        T::eq(0, (int)$db->value('SELECT COUNT(*) FROM text_snippets WHERE tenant_id = ?', [$t]), 'nichts gespeichert');
        $r = $br->post('/t/alpha/snippets', ['title' => 'Urlaub', 'body' => 'Wir sind im Urlaub, {{name}}.', 'mode' => 'append', 'channel' => 'service', 'area_id' => (string)$werk,
            'valid_from' => '2030-01-01', 'valid_until' => '2030-01-10', 'active' => '1']);
        T::eq(303, $r->status, 'gespeichert');
        $s = $db->one("SELECT * FROM text_snippets WHERE tenant_id = ? AND title = 'Urlaub'", [$t]);
        T::eq('2030-01-01', substr((string)$s['valid_from'], 0, 10), 'gültig ab');
        T::eq($werk, (int)$s['area_id'], 'Bereich');
        $list = $br->get('/t/alpha/snippets');
        T::contains('Geplant', $list->body, 'Status geplant');
        T::contains('Werkstatt', $list->body, 'Bereich in der Liste');
        T::contains('Urlaub', $br->get('/t/alpha/snippets?state=planned')->body, 'Filter geplant');
        T::notContains('Wir sind im Urlaub', $br->get('/t/alpha/snippets?state=valid')->body, 'Filter gültig');
        T::contains('Wir sind im Urlaub, Erika Muster.', $br->get('/t/alpha/snippets/' . $s['id'])->body, 'Vorschau mit Beispielwerten');
        // Versionskonflikt
        $upd = ['title' => 'Urlaub', 'body' => 'Neu', 'mode' => 'append', 'channel' => 'service', 'area_id' => '', 'valid_from' => '', 'valid_until' => '', 'active' => '1'];
        T::eq(303, $br->post('/t/alpha/snippets/' . $s['id'], $upd + ['version' => '1'])->status, 'geändert');
        T::eq(409, $br->post('/t/alpha/snippets/' . $s['id'], $upd + ['version' => '1'])->status, 'veraltete Version');
        T::eq(null, $db->value('SELECT area_id FROM text_snippets WHERE id = ?', [$s['id']]), 'Bereich entfernt');
        // Kopie als Vorlage
        T::contains('Urlaub (Kopie)', $br->get('/t/alpha/snippets/new?copy=' . $s['id'])->body, 'kopieren');
        // Löschen nur per POST
        T::eq(303, $br->post('/t/alpha/snippets/' . $s['id'] . '/delete')->status, 'gelöscht');
        T::eq(0, (int)$db->value('SELECT COUNT(*) FROM text_snippets WHERE id = ?', [$s['id']]), 'weg');
    },

    'Textbausteine (E-036): Rechte je Einsatzbereich und Mandantentrennung' => function () {
        extract(lk_setup());
        $db = $env->db;
        $mk = $env->user('marketing@alpha.de');
        $env->member($t, $mk, 'marketing', 'Marketing');
        $svcSn = tb_snippet($env, $t, ['title' => 'Service intern', 'channel' => 'service']);
        $betaSn = tb_snippet($env, $b, ['title' => 'Beta geheim', 'channel' => 'all']);
        $m = $env->browser();
        $m->login('marketing@alpha.de');
        T::eq(303, $m->post('/t/alpha/snippets', ['title' => 'Newsletter-Fuß', 'body' => 'Impressum', 'mode' => 'append', 'channel' => 'marketing', 'active' => '1'])->status, 'Marketing darf Marketing-Bausteine');
        T::eq(403, $m->post('/t/alpha/snippets', ['title' => 'S', 'body' => 'S', 'mode' => 'insert', 'channel' => 'service'])->status, 'aber keine Service-Bausteine');
        T::eq(403, $m->post('/t/alpha/snippets', ['title' => 'S', 'body' => 'S', 'mode' => 'append', 'channel' => 'all'])->status, 'und keine für alle Mails');
        T::eq(403, $m->post("/t/alpha/snippets/$svcSn", ['title' => 'S', 'body' => 'S', 'mode' => 'insert', 'channel' => 'marketing', 'version' => '1'])->status, 'fremden Einsatzbereich nicht umwidmen');
        T::eq(403, $m->post("/t/alpha/snippets/$svcSn/delete")->status, 'nicht löschen');
        T::notContains('/snippets/' . $svcSn . '/delete', $m->get('/t/alpha/snippets')->body, 'kein Löschknopf');
        $s = $env->browser();
        $s->login('service@alpha.de');
        T::eq(403, $s->get('/t/alpha/snippets')->status, 'Service-Rolle ohne Verwaltungsrecht');
        T::eq(403, $s->post('/t/alpha/snippets', ['title' => 'S', 'body' => 'S', 'mode' => 'insert', 'channel' => 'service'])->status, 'POST ebenso');
        $a = $env->browser();
        $a->login('chef@alpha.de');
        T::eq(404, $a->get("/t/alpha/snippets/$betaSn")->status, 'fremder Mandant 404');
        T::eq(404, $a->post("/t/alpha/snippets/$betaSn/delete")->status, 'fremder Mandant löschen 404');
        T::notContains('Beta geheim', $a->get('/t/alpha/snippets')->body, 'nicht in der Liste');
        T::eq(404, $a->get("/t/alpha/snippets/new?copy=$betaSn")->status, 'nicht kopierbar');
        T::eq(1, (int)$db->value('SELECT COUNT(*) FROM text_snippets WHERE id = ?', [$betaSn]), 'unverändert');
        T::eq([], Snippets::forUse($db, $t, 'append', 'sales', null), 'Bausteine anderer Mandanten werden nie angehängt');
    },

    'Textbausteine (E-036): Ticketantwort bietet nur gültige Bausteine des Bereichs an und hängt passende automatisch an' => function () {
        extract(lk_setup());
        $db = $env->db;
        $werk = tb_area($env, $t, 'Werkstatt');
        $buch = tb_area($env, $t, 'Buchhaltung');
        $today = Snippets::today($db, $t);
        $past = gmdate('Y-m-d', strtotime($today . ' -10 days'));
        $yest = gmdate('Y-m-d', strtotime($today . ' -1 day'));
        $future = gmdate('Y-m-d', strtotime($today . ' +5 days'));
        tb_snippet($env, $t, ['title' => 'Gruß allgemein', 'body' => 'Hallo {{name}} zu {{ticket}}']);
        tb_snippet($env, $t, ['title' => 'Werkstatt-Antwort', 'body' => 'Werkstatt hilft', 'area_id' => $werk]);
        tb_snippet($env, $t, ['title' => 'Buchhaltungs-Antwort', 'body' => 'Buchhaltung hilft', 'area_id' => $buch]);
        $old = tb_snippet($env, $t, ['title' => 'Alte Aktion', 'body' => 'Abgelaufen', 'valid_from' => $past, 'valid_until' => $yest]);
        tb_snippet($env, $t, ['title' => 'Vertriebstext', 'body' => 'Vertrieb', 'channel' => 'sales']);
        tb_snippet($env, $t, ['title' => 'Signatur', 'body' => '-- {{tenant}} Kundenservice', 'mode' => 'append', 'channel' => 'all', 'position' => 9]);
        tb_snippet($env, $t, ['title' => 'Werkstatt-Hinweis', 'body' => 'Werkstatt bis Freitag geschlossen.', 'mode' => 'append', 'area_id' => $werk, 'valid_until' => $today]);
        tb_snippet($env, $t, ['title' => 'Buchhaltung-Hinweis', 'body' => 'Buchhaltung-Fuß', 'mode' => 'append', 'area_id' => $buch]);
        tb_snippet($env, $t, ['title' => 'Künftig', 'body' => 'Noch nicht', 'mode' => 'append', 'channel' => 'all', 'valid_from' => $future]);
        tb_snippet($env, $t, ['title' => 'Pausiert', 'body' => 'Abgeschaltet', 'mode' => 'append', 'channel' => 'all', 'active' => 0]);
        tb_snippet($env, $t, ['title' => 'Werbefuß', 'body' => 'Nur Werbung', 'mode' => 'append', 'channel' => 'marketing']);
        $k = lk_contact($env, $t, ['first_name' => 'Wera', 'last_name' => 'Werk', 'email' => 'wera@example.com', 'owner_user_id' => $admin]);
        $case = App\Service\Cases::create($db, $t, $admin, ['subject' => 'Motor', 'contact_id' => $k, 'area_id' => $werk, 'owner_user_id' => $admin]);
        $c = $db->one('SELECT * FROM cases WHERE id = ?', [$case]);
        $br = $env->browser();
        $br->login('chef@alpha.de');
        $page = $br->get("/t/alpha/cases/$case")->body;
        T::contains('Hallo Wera Werk zu ' . $c['number'], $page, 'allgemeiner Baustein mit Platzhaltern');
        T::contains('Werkstatt-Antwort', $page, 'Baustein des Bereichs');
        T::notContains('Buchhaltungs-Antwort', $page, 'kein Baustein eines anderen Bereichs');
        T::notContains('Alte Aktion', $page, 'abgelaufen nicht angeboten');
        T::notContains('Vertriebstext', $page, 'anderer Einsatzbereich nicht angeboten');
        T::contains('automatisch angehängt: Werkstatt-Hinweis, Signatur', $page, 'Hinweis auf automatisch angehängte Bausteine');
        T::eq(422, $br->post("/t/alpha/cases/$case/messages", ['body' => 'x', 'snippet_id' => (string)$old, 'kind' => 'reply'])->status, 'abgelaufener Baustein abgelehnt');
        T::eq(303, $br->post("/t/alpha/cases/$case/messages", ['body' => 'Wir prüfen das.', 'kind' => 'reply'])->status, 'Antwort');
        $mail = (string)$db->value('SELECT body FROM outbound_messages WHERE tenant_id = ? AND case_id = ? ORDER BY id DESC LIMIT 1', [$t, $case]);
        T::contains("Wir prüfen das.\n\nWerkstatt bis Freitag geschlossen.\n\n-- Alpha Kundenservice\n\n--\nStatus und Verlauf", $mail, 'Bereichshinweis und Signatur in Reihenfolge, vor dem Ticket-Link');
        // Mail-Editor (E-038): dieselben Bausteine stehen auch in der HTML-Fassung, vor dem Ticket-Link
        $html = (string)$db->value('SELECT body_html FROM outbound_messages WHERE tenant_id = ? AND case_id = ? ORDER BY id DESC LIMIT 1', [$t, $case]);
        T::contains('<p>Wir prüfen das.</p><p>Werkstatt bis Freitag geschlossen.</p><p>-- Alpha Kundenservice</p><p>--<br>Status und Verlauf', $html, 'Bausteine in der HTML-Fassung vor dem Ticket-Link');
        foreach (['Buchhaltung-Fuß', 'Noch nicht', 'Abgeschaltet', 'Nur Werbung'] as $no) {
            T::notContains($no, $mail, "nicht angehängt: $no");
        }
        T::notContains('Werkstatt bis Freitag', (string)$db->value("SELECT body FROM case_messages WHERE case_id = ? AND direction = 'out'", [$case]), 'Verlauf bleibt ohne Anhang');
    },

    'Textbausteine (E-036): Einzelmail – Einfügen ohne JavaScript und Anhang für den Vertrieb' => function () {
        extract(lk_setup());
        $db = $env->db;
        $ins = tb_snippet($env, $t, ['title' => 'Nachfassen', 'body' => 'Haben Sie Fragen, {{first_name}}?', 'channel' => 'sales']);
        $svcOnly = tb_snippet($env, $t, ['title' => 'Nur Service', 'body' => 'Service', 'channel' => 'service']);
        tb_snippet($env, $t, ['title' => 'Vertriebsfuß', 'body' => 'Ihr Vertriebsteam {{tenant}}', 'mode' => 'append', 'channel' => 'sales']);
        tb_snippet($env, $t, ['title' => 'Servicefuß', 'body' => 'Ihr Serviceteam', 'mode' => 'append', 'channel' => 'service']);
        $k = lk_contact($env, $t, ['first_name' => 'Vera', 'last_name' => 'Verkauf', 'email' => 'vera@example.com', 'owner_user_id' => $admin, 'email_consent' => 'granted']);
        $br = $env->browser();
        $br->login('chef@alpha.de');
        $page = $br->get("/t/alpha/contacts/$k")->body;
        T::contains('Haben Sie Fragen, Vera?', $page, 'Baustein im Mailformular angeboten');
        T::notContains('Nur Service', $page, 'Servicebaustein nicht im Vertrieb');
        T::eq(422, $br->post("/t/alpha/mail/contact/$k", ['subject' => 'Hallo', 'body' => '', 'snippet_id' => (string)$svcOnly])->status, 'falscher Einsatzbereich abgelehnt');
        $br->post("/t/alpha/mail/contact/$k", ['subject' => 'Hallo', 'body' => '', 'snippet_id' => (string)$ins]);
        $mail = (string)$db->value('SELECT body FROM outbound_messages WHERE tenant_id = ? AND contact_id = ? ORDER BY id DESC LIMIT 1', [$t, $k]);
        T::eq("Haben Sie Fragen, Vera?\n\nIhr Vertriebsteam Alpha", $mail, 'eingefügt und Vertriebsfuß angehängt, kein Servicefuß');
    },
];
