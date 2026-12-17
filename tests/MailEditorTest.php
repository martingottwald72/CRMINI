<?php
declare(strict_types=1);

use App\Core\Mailer;
use App\Core\Request;
use App\Marketing\Messages;
use App\Support\RichText;

/** E-036: gemeinsamer Mail-Editor (formatierter Text) mit Dateianhängen. */

function me_setup(): array
{
    $env = new Env();
    $t = $env->tenant('Alpha', 'alpha');
    $b = $env->tenant('Beta', 'beta');
    $admin = $env->user('chef@alpha.de');
    $beta = $env->user('chef@beta.de');
    $env->member($t, $admin, 'admin');
    $env->member($b, $beta, 'admin');
    $br = $env->browser();
    $br->login('chef@alpha.de');
    return compact('env', 't', 'b', 'admin', 'beta', 'br');
}

function me_contact(Env $env, int $tid, string $email, int $owner): int
{
    $now = utc_now();
    return $env->db->insert('contacts', ['tenant_id' => $tid, 'first_name' => 'Rita', 'last_name' => 'Rund', 'email' => $email, 'owner_user_id' => $owner,
        'created_at' => $now, 'updated_at' => $now]);
}

/** POST mit mehreren Dateien im Feld attachments[] (Testumgebung: Markierung _test). */
function me_post(Browser $br, App\Core\App $app, string $path, array $data, array $files = []): App\Core\Response
{
    $data['_csrf'] = $br->session->csrfToken();
    $f = ['name' => [], 'type' => [], 'tmp_name' => [], 'error' => [], 'size' => [], '_test' => true];
    foreach ($files as $name => $content) {
        $tmp = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($tmp, $content);
        $f['name'][] = $name;
        $f['type'][] = 'application/octet-stream';
        $f['tmp_name'][] = $tmp;
        $f['error'][] = UPLOAD_ERR_OK;
        $f['size'][] = strlen($content);
    }
    return $app->handle(new Request('POST', $path, [], $data, '127.0.0.1', false, [], '', $files ? ['attachments' => $f] : []), $br->session);
}

function me_dispatch(Env $env): array
{
    return Messages::dispatch($env->db, new Mailer($env->cfg), 'https://crm.test', 100);
}

/** Gefangene Mail, deren Rohtext $needle enthält (Dateinamen sortieren innerhalb einer Sekunde zufällig). */
function me_mail(Env $env, string $needle): string
{
    foreach ($env->mails() as $f) {
        $raw = (string)file_get_contents($f);
        if (str_contains($raw, $needle)) {
            return $raw;
        }
    }
    return '';
}

/** Alle Base64-Teile einer gefangenen Mail dekodieren. */
function me_decoded(string $raw): string
{
    $out = '';
    foreach (preg_split('/\r\n--crmini-[a-z]+-[0-9a-f]+(--)?\r\n/', $raw) ?: [] as $part) {
        $p = explode("\r\n\r\n", $part, 2);
        if (count($p) === 2 && str_contains($p[0], 'base64')) {
            $out .= base64_decode(str_replace("\r\n", '', $p[1])) . "\n";
        }
    }
    return $out;
}

const ME_PDF = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";
const ME_PNG = "\x89PNG\r\n\x1a\n0000IHDR";

return [
    'Mail-Editor (E-036): Bereinigung entfernt aktive Inhalte, Textfassung und reiner Text' => function () {
        $dirty = '<p onclick="x()">Hallo <b>Welt</b><script>alert(1)</script></p><a href="javascript:alert(1)">böse</a> <a href="https://ok.de/a?b=1&c=2" target="_blank">gut</a>'
            . '<img src="https://bild.de/x.png" onerror="x()"><div style="color:red">Absatz</div><iframe src="https://x.de"></iframe><table><tr><td>Zelle</td></tr></table>';
        $clean = RichText::sanitize($dirty);
        T::notContains('script', $clean, 'Skript entfernt');
        T::notContains('alert', $clean, 'Skriptinhalt entfernt');
        T::notContains('onclick', $clean, 'Ereignis-Attribut entfernt');
        T::notContains('javascript:', $clean, 'javascript-Link entfernt');
        T::notContains('style=', $clean, 'Stil entfernt');
        T::notContains('iframe', $clean, 'iframe entfernt');
        T::notContains('<img', $clean, 'Bilder nur im Newsletter');
        T::notContains('target', $clean, 'nur erlaubte Attribute');
        T::contains('<p>Hallo <b>Welt</b></p>', $clean, 'Fettung bleibt');
        T::contains('<a href="https://ok.de/a?b=1&amp;c=2">gut</a>', $clean, 'sicherer Link bleibt, escaped');
        T::contains('<p>Absatz</p>', $clean, 'div wird Absatz');
        T::contains('Zelle', $clean, 'Tabelleninhalt bleibt als Text');
        T::contains('<img src="https://bild.de/x.png">', RichText::sanitize($dirty, true), 'Bilder mit Option');
        $in = RichText::fromInput("Guten Tag,\n\nsiehe https://kunde.de/plan.\nZeile 2");
        T::contains('<p>Guten Tag,</p>', $in['html'], 'ohne JavaScript: Absätze');
        T::contains('<a href="https://kunde.de/plan.">', $in['html'], 'Link klickbar');
        T::contains("Zeile 2", $in['text'], 'Textfassung');
        $h = RichText::fromInput('<p>Liste:</p><ul><li>eins</li><li><a href="https://a.de">zwei</a></li></ul>');
        T::contains('• eins', $h['text'], 'Liste in der Textfassung');
        T::contains('zwei (https://a.de)', $h['text'], 'Link in der Textfassung');
        T::eq(['html' => '', 'text' => ''], RichText::fromInput('<p><br></p>'), 'leerer Editor');
    },
    'Mail-Editor (E-036): Mailer baut multipart/mixed mit Anhängen, verwirft Kopfzeilen-Injektion' => function () {
        $env = new Env();
        $mailer = new Mailer($env->cfg);
        $p = $env->dir . '/a.pdf';
        file_put_contents($p, ME_PDF);
        $r = $mailer->send('kunde@kunde-m.de', 'Test', 'Text', '<p>HTML</p>', ['attachments' => [['Angebot ä.pdf', 'application/pdf', $p], ['name' => 'notiz.txt', 'mime' => 'text/plain', 'data' => 'Hallo']],
            'headers' => ["X-Test: ja", "X-Böse: a\r\nBcc: fremd@x.de"]]);
        T::ok($r['accepted'], 'angenommen');
        $raw = me_mail($env, 'X-Test: ja');
        T::contains('multipart/mixed', $raw, 'Anhänge umschließen den Inhalt');
        T::contains('multipart/alternative', $raw, 'Text und HTML als Alternativen');
        T::contains("filename*=UTF-8''Angebot%20%C3%A4.pdf", $raw, 'Dateiname UTF-8');
        T::contains('X-Test: ja', $raw, 'erlaubte Kopfzeile');
        T::notContains('Bcc:', $raw, 'keine Kopfzeilen-Injektion');
        $dec = me_decoded($raw);
        T::contains('%PDF-1.4', $dec, 'PDF-Inhalt');
        T::contains('Hallo', $dec, 'Inhalt aus Daten');
        $mailer->send('kunde@kunde-m.de', 'Ohne', 'Nur Text', null, ['headers' => ['X-Fall: zwei']]);
        T::contains('Content-Type: text/plain', me_mail($env, 'X-Fall: zwei'), 'ohne HTML und Anhänge bleibt es einfacher Text');
    },
    'Mail-Editor (E-036): Einzelmail an Kontakt mit Format, neuen und vorhandenen Dateien' => function () {
        extract(me_setup());
        $db = $env->db;
        $k = me_contact($env, $t, 'rita@kunde-r.de', $admin);
        $page = $br->get("/t/alpha/contacts/$k")->body;
        T::contains('data-rte', $page, 'Editor am Kontakt');
        T::contains('enctype="multipart/form-data"', $page, 'Formular mit Dateien');
        T::contains('name="attachments[]"', $page, 'Dateiauswahl');
        // vorhandene Datei am Kontakt
        T::eq(303, $br->upload('/t/alpha/files', ['resource' => 'contact', 'record_id' => (string)$k], 'file', 'Vertrag.pdf', ME_PDF)->status, 'Datei am Kontakt');
        $existing = (int)$db->value("SELECT id FROM attachments WHERE tenant_id = ? AND filename = 'Vertrag.pdf'", [$t]);
        T::contains('name="attach_existing[]" value="' . $existing . '"', $br->get("/t/alpha/contacts/$k")->body, 'vorhandene Datei wählbar');
        $r = me_post($br, $env->app, "/t/alpha/mail/contact/$k", ['subject' => 'Unterlagen', 'body' => '<p>Guten Tag,</p><p>anbei <strong>alles</strong>.<script>x</script></p>',
            'attach_existing' => [(string)$existing]], ['Plan.pdf' => ME_PDF, 'Foto.png' => ME_PNG]);
        T::eq(303, $r->status, 'gesendet');
        $om = $db->one("SELECT * FROM outbound_messages WHERE tenant_id = ? AND contact_id = ?", [$t, $k]);
        T::eq('<p>Guten Tag,</p><p>anbei <strong>alles</strong>.</p>', $om['body_html'], 'HTML bereinigt gespeichert');
        T::contains('anbei alles.', $om['body'], 'Textfassung');
        T::eq(1, (int)$om['is_human'], 'persönliche Mail');
        T::eq(3, (int)$db->value('SELECT COUNT(*) FROM outbound_attachments WHERE tenant_id = ? AND message_id = ?', [$t, $om['id']]), 'drei Anhänge verknüpft');
        T::eq(3, (int)$db->value("SELECT COUNT(*) FROM attachments WHERE tenant_id = ? AND resource = 'contact' AND record_id = ?", [$t, $k]), 'neue Dateien am Kontakt abgelegt');
        T::eq(['sent' => 1, 'failed' => 0], me_dispatch($env), 'versendet');
        $raw = me_mail($env, 'filename="Plan.pdf"');
        T::contains('multipart/mixed', $raw, 'mit Anhängen');
        T::notContains('Auto-Submitted', $raw, 'keine automatische Mail');
        foreach (['Plan.pdf', 'Foto.png', 'Vertrag.pdf'] as $n) {
            T::contains('filename="' . $n . '"', $raw, "Anhang $n");
        }
        T::contains('<strong>alles</strong>', me_decoded($raw), 'formatierte Fassung');
        $page = $br->get("/t/alpha/contacts/$k")->body;
        T::contains('<strong>alles</strong>', $page, 'Verlauf zeigt Formatierung');
        T::contains('Anhänge: Vertrag.pdf, Plan.pdf, Foto.png', $page, 'Verlauf nennt die Anhänge');
        T::notContains('<script>x</script>', $page, 'nichts Aktives im Verlauf');
        // ohne JavaScript: reiner Text
        T::eq(303, $br->post("/t/alpha/mail/contact/$k", ['subject' => 'Kurz', 'body' => "Zeile eins\nZeile zwei"])->status, 'Text ohne Editor');
        T::eq('<p>Zeile eins<br>Zeile zwei</p>', $db->value("SELECT body_html FROM outbound_messages WHERE tenant_id = ? AND subject = 'Kurz'", [$t]), 'Text wird zu Absätzen');
    },
    'Mail-Editor (E-036): Anhänge nur vom selben Datensatz und Mandanten, Typ und Menge geprüft' => function () {
        extract(me_setup());
        $db = $env->db;
        $k = me_contact($env, $t, 'rita@kunde-r.de', $admin);
        $k2 = me_contact($env, $t, 'otto@kunde-r.de', $admin);
        $br->upload('/t/alpha/files', ['resource' => 'contact', 'record_id' => (string)$k2], 'file', 'Fremd.pdf', ME_PDF);
        $other = (int)$db->value("SELECT id FROM attachments WHERE filename = 'Fremd.pdf'");
        $bb = $env->browser();
        $bb->login('chef@beta.de');
        $kb = me_contact($env, $b, 'beta@kunde-b.de', $beta);
        $bb->upload('/t/beta/files', ['resource' => 'contact', 'record_id' => (string)$kb], 'file', 'Beta.pdf', ME_PDF);
        $betaFile = (int)$db->value("SELECT id FROM attachments WHERE filename = 'Beta.pdf'");
        T::eq(422, me_post($br, $env->app, "/t/alpha/mail/contact/$k", ['subject' => 'a', 'body' => 'b', 'attach_existing' => [(string)$other]])->status, 'Datei eines anderen Kontakts');
        T::eq(422, me_post($br, $env->app, "/t/alpha/mail/contact/$k", ['subject' => 'a', 'body' => 'b', 'attach_existing' => [(string)$betaFile]])->status, 'Datei eines fremden Mandanten');
        T::eq(422, me_post($br, $env->app, "/t/alpha/mail/contact/$k", ['subject' => 'a', 'body' => 'b'], ['boese.html' => '<script>x</script>'])->status, 'HTML-Datei abgelehnt');
        T::eq(422, me_post($br, $env->app, "/t/alpha/mail/contact/$k", ['subject' => 'a', 'body' => 'b'], ['falsch.pdf' => 'kein pdf'])->status, 'Inhalt passt nicht zur Endung');
        $many = [];
        for ($i = 0; $i < 11; $i++) {
            $many["d$i.txt"] = "Datei $i";
        }
        T::eq(422, me_post($br, $env->app, "/t/alpha/mail/contact/$k", ['subject' => 'a', 'body' => 'b'], $many)->status, 'höchstens 10 Anhänge');
        T::eq(0, (int)$db->value('SELECT COUNT(*) FROM outbound_messages WHERE tenant_id = ?', [$t]), 'nichts versendet');
        T::ok(in_array(me_post($bb, $env->app, "/t/alpha/mail/contact/$k", ['subject' => 'a', 'body' => 'b'], ['x.txt' => 'x'])->status, [403, 404], true), 'fremder Mandant abgewiesen');
        T::eq(0, (int)$db->value("SELECT COUNT(*) FROM attachments WHERE tenant_id = ? AND filename = 'x.txt'", [$t]), 'keine Datei beim fremden Mandanten abgelegt');
        T::ok($br->post("/t/alpha/mail/contact/$k", ['subject' => 'a', 'body' => 'b'], false)->status >= 400, 'ohne CSRF-Token abgewiesen');
        T::eq(0, (int)$db->value('SELECT COUNT(*) FROM outbound_messages WHERE tenant_id = ?', [$t]), 'auch dann nichts versendet');
    },
    'Mail-Editor (E-036): Ticketantwort und Angebotsversand mit Format und Anhang' => function () {
        extract(me_setup());
        $db = $env->db;
        $k = me_contact($env, $t, 'rita@kunde-r.de', $admin);
        T::eq(303, $br->post('/t/alpha/cases', ['subject' => 'Gerät defekt', 'priority' => 'normal', 'channel' => 'email', 'contact_id' => (string)$k])->status, 'Ticket angelegt');
        $case = (int)$db->value('SELECT id FROM cases WHERE tenant_id = ?', [$t]);
        $page = $br->get("/t/alpha/cases/$case")->body;
        T::contains('data-rte', $page, 'Editor im Ticket');
        T::eq(303, me_post($br, $env->app, "/t/alpha/cases/$case/messages", ['body' => '<p>Bitte <em>neu starten</em>.</p>', 'kind' => 'reply', 'then' => 'wait'], ['Anleitung.pdf' => ME_PDF])->status, 'Antwort');
        $om = $db->one('SELECT * FROM outbound_messages WHERE tenant_id = ? AND case_id = ?', [$t, $case]);
        T::contains('<em>neu starten</em>', (string)$om['body_html'], 'HTML in der Mail');
        T::contains('/ticket/', (string)$om['body_html'], 'Portal-Link auch in der HTML-Fassung');
        T::eq(1, (int)$db->value('SELECT COUNT(*) FROM outbound_attachments WHERE tenant_id = ? AND message_id = ?', [$t, $om['id']]), 'Anhang verknüpft');
        T::ok(me_mail($env, 'filename="Anleitung.pdf"') !== '', 'Anhang verschickt (sofortiger Versand)');
        $page = $br->get("/t/alpha/cases/$case")->body;
        T::contains('<em>neu starten</em>', $page, 'Ticketverlauf formatiert');
        T::contains('>Anleitung.pdf</a>', $page, 'Anhang im Ticketverlauf verlinkt');
        // interne Notiz: Datei nur am Ticket, keine Mail
        $before = count($env->mails());
        T::eq(303, me_post($br, $env->app, "/t/alpha/cases/$case/messages", ['body' => 'intern', 'kind' => 'note'], ['Log.txt' => 'Protokoll'])->status, 'Notiz');
        T::eq($before, count($env->mails()), 'Notiz verschickt nichts');
        T::eq(1, (int)$db->value("SELECT COUNT(*) FROM attachments WHERE tenant_id = ? AND resource = 'case' AND filename = 'Log.txt'", [$t]), 'Datei am Ticket');
        // Angebot
        $now = utc_now();
        $co = $env->company($t, 'Kunde Q', $admin);
        $st = $db->one('SELECT s.id, s.pipeline_id FROM pipeline_stages s JOIN pipelines p ON p.id = s.pipeline_id WHERE p.tenant_id = ? ORDER BY s.position LIMIT 1', [$t]);
        $opp = $db->insert('opportunities', ['tenant_id' => $t, 'title' => 'Chance', 'company_id' => $co, 'pipeline_id' => $st['pipeline_id'], 'stage_id' => $st['id'],
            'currency' => 'EUR', 'owner_user_id' => $admin, 'created_at' => $now, 'updated_at' => $now]);
        T::eq(303, $br->post('/t/alpha/quotes', ['opportunity_id' => (string)$opp, 'title' => 'Angebot Workshop', 'currency' => 'EUR', 'valid_until' => gmdate('Y-m-d', time() + 20 * 86400),
            'item_desc' => ['Workshop'], 'item_qty' => ['1'], 'item_price' => ['1000'], 'item_tax' => ['19']])->status, 'Angebot angelegt');
        $q = $db->one('SELECT * FROM quotes WHERE tenant_id = ?', [$t]);
        $br->upload('/t/alpha/files', ['resource' => 'quote', 'record_id' => (string)$q['id']], 'file', 'Angebot.pdf', ME_PDF);
        $pdf = (int)$db->value("SELECT id FROM attachments WHERE tenant_id = ? AND filename = 'Angebot.pdf'", [$t]);
        T::contains('data-rte', $br->get("/t/alpha/quotes/{$q['id']}")->body, 'Editor beim Angebotsversand');
        T::eq(303, me_post($br, $env->app, "/t/alpha/quotes/{$q['id']}/send", ['to_email' => 'einkauf@kunde-q.de', 'version' => (string)$q['version'],
            'message' => '<p>Wie <strong>besprochen</strong>.</p>', 'attach_existing' => [(string)$pdf]])->status, 'Angebot versendet');
        $om = $db->one("SELECT * FROM outbound_messages WHERE tenant_id = ? AND to_email = 'einkauf@kunde-q.de'", [$t]);
        T::contains('<strong>besprochen</strong>', (string)$om['body_html'], 'Nachricht formatiert');
        T::contains('/q/', (string)$om['body_html'], 'Link zur Online-Ansicht');
        T::contains('Wie besprochen.', (string)$om['body'], 'Textfassung');
        me_dispatch($env);
        T::ok(me_mail($env, 'filename="Angebot.pdf"') !== '', 'PDF angehängt');
    },
];
