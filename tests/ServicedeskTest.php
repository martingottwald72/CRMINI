<?php
declare(strict_types=1);

use App\Core\Mailer;
use App\Service\Cases;
use App\Service\Imap;
use App\Service\MailParser;
use App\Service\Mailboxes;
use App\Service\Metrics;
use App\Support\Secrets;

/** Servicedesk (E-035): Mail-Eingang per IMAP, Zuordnung, Wiedereröffnung, Antworten, Kennzahlen, KI-Export, Isolation. */

function sd_setup(): array
{
    $env = new Env();
    $t = $env->tenant('Alpha', 'alpha');
    $b = $env->tenant('Beta', 'beta');
    $admin = $env->user('chef@alpha.de');
    $svc = $env->user('service@alpha.de');
    $svc2 = $env->user('service2@alpha.de');
    $reader = $env->user('leser@alpha.de');
    $beta = $env->user('chef@beta.de');
    $env->member($t, $admin, 'admin');
    $env->member($t, $svc, 'service', 'Service');
    $env->member($t, $svc2, 'service', 'Service');
    $env->member($t, $reader, 'reader', null);
    $env->member($b, $beta, 'admin');
    $now = utc_now();
    $area = $env->db->insert('areas', ['tenant_id' => $t, 'name' => 'Support', 'kind' => 'service', 'default_assignee_user_id' => $svc2, 'position' => 1, 'created_at' => $now, 'updated_at' => $now]);
    $mb = sd_mailbox($env, $t, 'service@alpha-firma.de', $area);
    $mbB = sd_mailbox($env, $b, 'service@beta-firma.de', null);
    return compact('env', 't', 'b', 'admin', 'svc', 'svc2', 'reader', 'beta', 'area', 'mb', 'mbB');
}

function sd_mailbox(Env $env, int $tid, string $email, ?int $area, string $pass = 'imap-geheim'): array
{
    $now = utc_now();
    $id = $env->db->insert('service_mailboxes', ['tenant_id' => $tid, 'name' => 'Kundenservice', 'email' => $email, 'imap_host' => '127.0.0.1', 'imap_port' => 1,
        'imap_encryption' => 'none', 'imap_user' => 'svc', 'imap_secret' => Secrets::fromConfig($env->cfg)->encrypt($pass, Mailboxes::context($tid, 'imap')),
        'folder' => 'INBOX', 'area_id' => $area, 'created_at' => $now, 'updated_at' => $now]);
    return $env->db->one('SELECT * FROM service_mailboxes WHERE id = ?', [$id]);
}

function sd_raw(string $from, string $subject, string $text, array $extra = []): string
{
    $h = ["From: Klaus Kunde <$from>", 'To: <service@alpha-firma.de>', 'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
        'Message-ID: <' . ($extra['mid'] ?? bin2hex(random_bytes(8)) . '@kunde-klaus.de') . '>', 'Date: ' . gmdate('D, d M Y H:i:s') . ' +0000', 'MIME-Version: 1.0'];
    if (!empty($extra['in_reply_to'])) {
        $h[] = 'In-Reply-To: <' . $extra['in_reply_to'] . '>';
    }
    foreach ($extra['headers'] ?? [] as $x) {
        $h[] = $x;
    }
    if (!empty($extra['attach'])) {
        $b = 'b-' . bin2hex(random_bytes(4));
        $body = "--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n" . quoted_printable_encode($text) . "\r\n";
        foreach ($extra['attach'] as $name => $data) {
            $body .= "--$b\r\nContent-Type: application/octet-stream; name=\"$name\"\r\nContent-Disposition: attachment; filename=\"$name\"\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($data)) . "\r\n";
        }
        $body .= "--$b--\r\n";
        return implode("\r\n", $h) . "\r\nContent-Type: multipart/mixed; boundary=\"$b\"\r\n\r\n" . $body;
    }
    return implode("\r\n", $h) . "\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n" . $text;
}

function sd_process(Env $env, int $tid, array $mb, string $raw): array
{
    return Mailboxes::process($env->db, $tid, $mb, $raw, $env->cfg['storage']);
}

/** Startet den IMAP-Testserver; liefert [Port, Prozess, Zustandsdatei]. */
function sd_imap_server(Env $env, array $state): array
{
    $file = $env->dir . '/imap-state.json';
    file_put_contents($file, json_encode($state));
    $p = proc_open([PHP_BINARY, __DIR__ . '/fixtures/fake_imap.php', $file], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $port = (int)trim((string)fgets($pipes[1]));
    return [$port, $p, $file];
}

return [
    'Servicedesk: MIME-Zerlegung (Kodierungen, Anhänge, Zitate, automatische Mails)' => function () {
        $raw = "From: =?ISO-8859-1?Q?J=FCrgen_M=FCller?= <Juergen@Kunde-Klaus.de>\r\nTo: service@alpha-firma.de\r\nSubject: =?UTF-8?B?" . base64_encode('Störung: Drucker') . "?=\r\n"
            . "Message-ID: <abc@kunde>\r\nIn-Reply-To: <crmini.1@alpha-firma.de>\r\nReferences: <x@y> <crmini.1@alpha-firma.de>\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"XX\"\r\n\r\n"
            . "--XX\r\nContent-Type: multipart/alternative; boundary=\"YY\"\r\n\r\n--YY\r\nContent-Type: text/plain; charset=iso-8859-1\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n"
            . "Gr=FC=DFe, der Drucker geht nicht.\r\n\r\nAm 17.12.2026 um 10:00 schrieb Service:\r\n> alte Nachricht\r\n--YY\r\nContent-Type: text/html; charset=utf-8\r\n\r\n<p>HTML</p>\r\n--YY--\r\n"
            . "--XX\r\nContent-Type: application/pdf\r\nContent-Disposition: attachment; filename*=UTF-8''Rechnung%20M%C3%A4rz.pdf\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode('%PDF-1.4 test')) . "--XX--\r\n";
        $m = MailParser::parse($raw);
        T::eq('juergen@kunde-klaus.de', $m['from'], 'Absender klein');
        T::eq('Jürgen Müller', $m['from_name'], 'Name aus Q-Kodierung (Latin-1)');
        T::eq('Störung: Drucker', $m['subject'], 'Betreff aus B-Kodierung');
        T::eq('abc@kunde', $m['message_id'], 'Message-ID');
        T::eq(['crmini.1@alpha-firma.de'], $m['in_reply_to'], 'In-Reply-To');
        T::contains('Grüße, der Drucker geht nicht.', $m['text'], 'Text aus Quoted-Printable (Latin-1)');
        T::notContains('HTML', $m['text'], 'text/plain bevorzugt');
        T::eq('Rechnung März.pdf', $m['attachments'][0]['name'], 'Dateiname nach RFC 2231');
        T::eq('%PDF-1.4 test', $m['attachments'][0]['data'], 'Anhang dekodiert');
        T::eq('Grüße, der Drucker geht nicht.', MailParser::stripQuoted($m['text']), 'Zitat entfernt');
        T::eq('Drucker defekt', MailParser::cleanSubject('AW: WG: Re: Drucker defekt'), 'Vorsilben entfernt');
        T::ok(!$m['auto'], 'keine automatische Mail');
        $auto = MailParser::parse("From: a@b.de\r\nSubject: Abwesend\r\nAuto-Submitted: auto-replied\r\n\r\nBin weg");
        T::ok($auto['auto'], 'Abwesenheitsnotiz erkannt');
        $html = MailParser::parse("From: a@b.de\r\nSubject: x\r\nContent-Type: text/html; charset=utf-8\r\n\r\n<p>Zeile&nbsp;1<br>Zeile 2</p><script>alert(1)</script>");
        T::contains("Zeile\u{a0}1\nZeile 2", $html['text'], 'HTML in Text umgewandelt');
        T::notContains('alert', $html['text'], 'kein Skript');
    },

    'Servicedesk: Zugangsdaten verschlüsselt, an Mandanten gebunden, nie angezeigt' => function () {
        extract(sd_setup());
        $s = Secrets::fromConfig($env->cfg);
        $enc = $s->encrypt('p@ss wört', Mailboxes::context($t, 'imap'));
        T::eq('p@ss wört', $s->decrypt($enc, Mailboxes::context($t, 'imap')), 'entschlüsselt');
        T::eq(null, $s->decrypt($enc, Mailboxes::context($b, 'imap')), 'anderer Mandant: nicht entschlüsselbar');
        T::ok(is_file($env->dir . '/keys/secret.key'), 'Schlüsseldatei angelegt');
        $br = $env->browser();
        $br->login('chef@alpha.de');
        $r = $br->post('/t/alpha/service/mailboxes', ['name' => 'Support', 'email' => 'hilfe@alpha-firma.de', 'imap_host' => 'imap.alpha-firma.de', 'imap_encryption' => 'ssl',
            'imap_port' => '993', 'imap_user' => 'hilfe', 'imap_pass' => 'Sehr-Geheim-123', 'folder' => 'INBOX', 'default_priority' => 'normal', 'send_ack' => '1', 'is_active' => '1']);
        T::eq(303, $r->status, 'Postfach angelegt');
        $row = $env->db->one("SELECT * FROM service_mailboxes WHERE email = 'hilfe@alpha-firma.de'");
        T::notContains('Sehr-Geheim', (string)$row['imap_secret'], 'Passwort nicht im Klartext');
        $page = $br->get('/t/alpha/service/mailboxes/' . $row['id'])->body;
        T::notContains('Sehr-Geheim', $page, 'Passwort nicht im Formular');
        T::notContains((string)$row['imap_secret'], $page, 'auch nicht verschlüsselt');
        // leeres Passwortfeld behält das gespeicherte
        $br->post('/t/alpha/service/mailboxes/' . $row['id'], ['version' => (string)$row['version'], 'name' => 'Support 2', 'email' => 'hilfe@alpha-firma.de', 'imap_host' => 'imap.alpha-firma.de',
            'imap_encryption' => 'ssl', 'imap_port' => '993', 'imap_user' => 'hilfe', 'imap_pass' => '', 'folder' => 'INBOX', 'default_priority' => 'normal', 'is_active' => '1']);
        $row2 = $env->db->one('SELECT * FROM service_mailboxes WHERE id = ?', [$row['id']]);
        T::eq('Support 2', $row2['name'], 'gespeichert');
        T::eq('Sehr-Geheim-123', $s->decrypt($row2['imap_secret'], Mailboxes::context($t, 'imap')), 'Passwort unverändert');
        T::eq(422, $br->post('/t/alpha/service/mailboxes', ['name' => 'X', 'email' => 'x@alpha-firma.de', 'imap_host' => 'bad host!', 'imap_encryption' => 'ssl', 'imap_user' => 'x', 'imap_pass' => 'y'])->status, 'Servername geprüft');
        // Rechte und Isolation
        $rb = $env->browser();
        $rb->login('leser@alpha.de');
        T::eq(403, $rb->get('/t/alpha/service/mailboxes')->status, 'Leserolle: keine Postfachverwaltung');
        $bb = $env->browser();
        $bb->login('chef@beta.de');
        T::eq(404, $bb->get('/t/beta/service/mailboxes/' . $row['id'])->status, 'fremdes Postfach: 404');
        T::eq(404, $bb->post('/t/beta/service/mailboxes/' . $row['id'] . '/fetch')->status, 'fremdes Postfach abrufen: 404');
        T::ok(Imap::class !== '', 'Klasse vorhanden');
        try {
            (new Imap(2))->connect('imap.example.org', 143, 'none', 'u', 'p');
            T::ok(false, 'unverschlüsselt nach außen muss scheitern');
        } catch (RuntimeException $e) {
            T::contains('nicht erlaubt', $e->getMessage(), 'unverschlüsselt nur lokal');
        }
    },

    'Servicedesk: Eingang → Ticket mit Bestätigung, Antwort aus dem Ticket, Verlauf per Message-ID und Ticketnummer' => function () {
        extract(sd_setup());
        $db = $env->db;
        $r = sd_process($env, $t, $mb, sd_raw('klaus@kunde-klaus.de', 'Drucker druckt nicht', "Hallo,\nder Drucker geht nicht.\n\n-- \nKlaus Kunde\nTel. 0431 1234567", ['mid' => 'm1@kunde-klaus.de',
            'attach' => ['Fehler.pdf' => '%PDF-1.4 x', 'virus.exe' => 'MZ...']]));
        T::eq('case', $r['type'], 'neues Ticket');
        $case = $db->one('SELECT * FROM cases WHERE id = ?', [$r['id']]);
        T::eq('email', $case['channel'], 'Kanal E-Mail');
        T::eq((int)$mb['id'], (int)$case['mailbox_id'], 'Postfach gemerkt');
        T::eq((int)$area, (int)$case['area_id'], 'Bereich des Postfachs');
        T::eq((int)$svc2, (int)$case['assignee_user_id'], 'Standard-Zuständige des Bereichs');
        T::eq('Hallo,' . "\n" . 'der Drucker geht nicht.', $db->value("SELECT body FROM case_messages WHERE case_id = ? AND direction = 'in'", [$case['id']]) !== null
            ? trim((string)strtok((string)$db->value("SELECT body FROM case_messages WHERE case_id = ? AND direction = 'in'", [$case['id']]), "[")) : '', 'Signatur abgetrennt');
        T::eq(1, (int)$db->value("SELECT COUNT(*) FROM attachments WHERE resource = 'case' AND record_id = ?", [$case['id']]), 'PDF übernommen, EXE nicht');
        T::contains('virus.exe', (string)$db->value("SELECT body FROM case_messages WHERE case_id = ? AND direction = 'in'", [$case['id']]), 'abgelehnter Anhang vermerkt');
        $ack = $db->one('SELECT * FROM outbound_messages WHERE case_id = ? ORDER BY id', [$case['id']]);
        T::contains('[' . $case['number'] . '] Eingangsbestätigung', $ack['subject'], 'Eingangsbestätigung mit Nummer');
        T::eq('queued', $ack['status'], 'Bestätigung eingeplant (Abruf versendet sie sofort, siehe IMAP-Test)');
        T::eq('m1@kunde-klaus.de', $ack['in_reply_to'], 'Bestätigung im Gesprächsfaden');
        T::eq('duplicate', sd_process($env, $t, $mb, sd_raw('klaus@kunde-klaus.de', 'Drucker druckt nicht', 'x', ['mid' => 'm1@kunde-klaus.de']))['type'], 'gleiche Mail nur einmal');

        // Antwort als Rückfrage aus dem Ticket: Absender Servicepostfach, sofort versendet
        $sb = $env->browser();
        $sb->login('service2@alpha.de');
        T::eq(303, $sb->post('/t/alpha/cases/' . $case['id'] . '/messages', ['body' => 'Welches Modell?', 'kind' => 'reply', 'then' => 'question'])->status, 'Rückfrage gesendet');
        $out = $db->one("SELECT * FROM case_messages WHERE case_id = ? AND direction = 'out'", [$case['id']]);
        T::eq(1, (int)$out['is_question'], 'als Rückfrage markiert');
        T::eq('pending', $db->value('SELECT status FROM cases WHERE id = ?', [$case['id']]), 'wartet auf Kunde');
        $om = $db->one('SELECT * FROM outbound_messages WHERE id = ?', [$out['outbound_message_id']]);
        T::eq('sent', $om['status'], 'Antwort sofort versendet');
        T::eq((int)$mb['id'], (int)$om['mailbox_id'], 'über das Servicepostfach');
        T::eq($out['message_id'], $om['message_id'], 'Message-ID gemerkt');
        $eml = '';
        foreach ($env->mails() as $f) {
            if (str_contains((string)file_get_contents($f), $om['message_id'])) {
                $eml = (string)file_get_contents($f);
            }
        }
        T::contains('Reply-To: <service@alpha-firma.de>', $eml, 'Antwortadresse = Servicepostfach');
        T::contains('In-Reply-To: <m1@kunde-klaus.de>', $eml, 'im Gesprächsfaden des Kunden');
        T::notContains('Auto-Submitted', $eml, 'persönliche Antwort ohne Auto-Submitted');

        // Kundenantwort ohne Ticketnummer, aber mit In-Reply-To auf unsere Antwort → Verlauf
        $r2 = sd_process($env, $t, $mb, sd_raw('klaus@kunde-klaus.de', 'AW: Drucker', "Modell X200.\n\nAm 17.12.2026 schrieb Service:\n> Welches Modell?", ['in_reply_to' => $om['message_id']]));
        T::eq('case_message', $r2['type'], 'über Message-ID zugeordnet');
        T::eq('open', $db->value('SELECT status FROM cases WHERE id = ?', [$case['id']]), 'wieder in Bearbeitung');
        T::eq('Modell X200.', $db->value("SELECT body FROM case_messages WHERE case_id = ? AND direction = 'in' ORDER BY id DESC", [$case['id']]), 'Zitat entfernt');
        // Ticketnummer im Betreff von fremdem Absender → kein Anhängen (Nummern sind erratbar)
        $r3 = sd_process($env, $t, $mb, sd_raw('fremd@andere-firma.de', 'AW: [' . $case['number'] . '] Drucker', 'Ich auch'));
        T::eq('case', $r3['type'], 'fremder Absender: neues Ticket statt Verlauf');
        // Ticketnummer vom bekannten Absender → Verlauf
        T::eq('case_message', sd_process($env, $t, $mb, sd_raw('klaus@kunde-klaus.de', 'AW: [' . $case['number'] . '] Drucker', 'Noch etwas'))['type'], 'Nummer + bekannter Absender');
        // Abwesenheitsnotiz: ignoriert, kein Ticket, keine Bestätigung
        $before = (int)$db->value('SELECT COUNT(*) FROM outbound_messages');
        $r4 = sd_process($env, $t, $mb, sd_raw('urlaub@kunde-klaus.de', 'Abwesend', 'Bin im Urlaub', ['headers' => ['Auto-Submitted: auto-replied']]));
        T::eq('ignored', $r4['type'], 'automatische Antwort ignoriert');
        T::eq($before, (int)$db->value('SELECT COUNT(*) FROM outbound_messages'), 'keine Bestätigung an Autoresponder');
        T::eq('ignored', sd_process($env, $t, $mb, sd_raw('service@alpha-firma.de', 'Schleife', 'eigene Mail'))['type'], 'eigene Adresse ignoriert');
        // Mandantentrennung: Mail im Postfach von Beta mit Alpha-Nummer und Alpha-Message-ID landet nicht bei Alpha
        $rb = sd_process($env, $b, $mbB, sd_raw('klaus@kunde-klaus.de', 'AW: [' . $case['number'] . '] Drucker', 'x', ['in_reply_to' => $om['message_id']]));
        T::eq('case', $rb['type'], 'Beta: eigenes neues Ticket');
        T::eq($b, (int)$db->value('SELECT tenant_id FROM cases WHERE id = ?', [$rb['id']]), 'Ticket gehört Beta');
        T::eq($case['number'], $db->value('SELECT number FROM cases WHERE id = ?', [$case['id']]), 'Alpha-Ticket unverändert');
        T::eq(0, (int)$db->value('SELECT COUNT(*) FROM case_messages WHERE case_id = ? AND tenant_id = ?', [$case['id'], $b]), 'keine Beta-Nachricht im Alpha-Ticket');
        // Eingangsprotokoll
        $sa = $env->browser();
        $sa->login('chef@alpha.de');
        $log = $sa->get('/t/alpha/service/mailboxes')->body;
        T::contains('Neues Ticket', $log, 'Protokoll zeigt Ergebnis');
        T::contains('automatische Nachricht', $log, 'Protokoll zeigt Grund');
    },

    'Servicedesk: geschlossenes Ticket öffnet sich wieder – an letzte Bearbeitung, sonst wie neu' => function () {
        extract(sd_setup());
        $db = $env->db;
        $id = sd_process($env, $t, $mb, sd_raw('klaus@kunde-klaus.de', 'Zugang gesperrt', 'Bitte entsperren'))['id'];
        $db->run('UPDATE cases SET assignee_user_id = ? WHERE id = ?', [$svc, $id]);
        $case = $db->one('SELECT * FROM cases WHERE id = ?', [$id]);
        T::ok(Cases::setStatus($db, $t, $case, 'closed', $svc, null, 'Konto entsperrt'), 'geschlossen');
        T::eq('Konto entsperrt', $db->value('SELECT resolution FROM cases WHERE id = ?', [$id]), 'Lösung gespeichert');
        sd_process($env, $t, $mb, sd_raw('klaus@kunde-klaus.de', 'AW: [' . $case['number'] . '] Zugang gesperrt', 'Geht wieder nicht'));
        $c1 = $db->one('SELECT * FROM cases WHERE id = ?', [$id]);
        T::eq('open', $c1['status'], 'wieder geöffnet');
        T::eq($svc, (int)$c1['assignee_user_id'], 'zurück an die letzte Bearbeitung');
        T::eq(1, (int)$c1['reopen_count'], 'Wiedereröffnung gezählt');
        T::eq(null, $c1['closed_at'], 'Abschluss zurückgesetzt');
        T::ok((bool)$db->value("SELECT 1 FROM notifications WHERE user_id = ? AND text LIKE 'Ticket wieder geöffnet%'", [$svc]), 'Bearbeitung benachrichtigt');
        // Bearbeitung nicht mehr aktiv → Eingang wie neu (Status neu, Standard-Zuständige des Bereichs)
        T::ok(Cases::setStatus($db, $t, $c1, 'closed', $svc), 'wieder geschlossen');
        $db->run("UPDATE memberships SET status = 'disabled' WHERE tenant_id = ? AND user_id = ?", [$t, $svc]);
        sd_process($env, $t, $mb, sd_raw('klaus@kunde-klaus.de', 'AW: [' . $case['number'] . '] Zugang', 'Und nochmal'));
        $c2 = $db->one('SELECT * FROM cases WHERE id = ?', [$id]);
        T::eq('new', $c2['status'], 'wie neu: Status neu');
        T::eq($svc2, (int)$c2['assignee_user_id'], 'wie neu: Zuständigkeit nach Bereich');
        T::eq(2, (int)$c2['reopen_count'], 'zweite Wiedereröffnung');
        T::contains('nicht mehr aktiv', (string)$db->value("SELECT body FROM case_messages WHERE case_id = ? AND direction = 'note' ORDER BY id DESC", [$id]), 'Vermerk im Verlauf');
        // Ohne Bereichszuständige → unzugewiesen
        T::ok(Cases::setStatus($db, $t, $c2, 'closed', $svc2), 'geschlossen');
        $db->run("UPDATE memberships SET status = 'disabled' WHERE tenant_id = ? AND user_id = ?", [$t, $svc2]);
        sd_process($env, $t, $mb, sd_raw('klaus@kunde-klaus.de', 'AW: [' . $case['number'] . '] Zugang', 'Dritter Versuch'));
        T::eq(null, $db->value('SELECT assignee_user_id FROM cases WHERE id = ?', [$id]), 'niemand aktiv → nicht zugewiesen');
        // Zusammengeführtes Ticket: Antwort landet im Ziel
        $db->run("UPDATE memberships SET status = 'active' WHERE tenant_id = ?", [$t]);
        $other = sd_process($env, $t, $mb, sd_raw('klaus@kunde-klaus.de', 'Doppelt', 'gleiches Problem'))['id'];
        $o = $db->one('SELECT * FROM cases WHERE id = ?', [$other]);
        $db->run("UPDATE cases SET status = 'closed', merged_into_id = ? WHERE id = ?", [$id, $other]);
        $r = sd_process($env, $t, $mb, sd_raw('klaus@kunde-klaus.de', 'AW: [' . $o['number'] . '] Doppelt', 'Antwort aufs Duplikat'));
        T::eq($id, $r['id'], 'Zusammenführung: Verlauf im Zielticket');
    },

    'Servicedesk: IMAP-Abruf (Testserver) – nur neue Mails, genau einmal, als gelesen markiert, Fehler ohne Zugangsdaten' => function () {
        extract(sd_setup());
        $db = $env->db;
        [$port, $proc, $file] = sd_imap_server($env, ['user' => 'svc', 'pass' => 'imap-geheim', 'uidvalidity' => 7,
            'messages' => ['1' => sd_raw('alt@kunde-klaus.de', 'Alte Mail', 'vor dem Einrichten')], 'seen' => []]);
        try {
            $db->run('UPDATE service_mailboxes SET imap_port = ? WHERE id = ?', [$port, $mb['id']]);
            $mbx = fn() => $db->one('SELECT * FROM service_mailboxes WHERE id = ?', [$mb['id']]);
            $mailer = new Mailer($env->cfg);
            T::eq(null, Mailboxes::test($env->cfg, $mbx()), 'Verbindung prüfen');
            $r = Mailboxes::fetch($db, $mailer, $env->cfg, $mbx());
            T::eq(null, $r['error'], 'erster Abruf ohne Fehler');
            T::eq(0, $r['processed'], 'vorhandene Mails werden nicht übernommen');
            T::eq(1, (int)$mbx()['last_uid'], 'Startpunkt gemerkt');
            $st = json_decode((string)file_get_contents($file), true);
            $st['messages']['2'] = sd_raw('neu@kunde-klaus.de', 'Neue Anfrage', 'Bitte um Rückruf', ['attach' => ['foto.png' => "\x89PNG\r\n\x1a\nxx"]]);
            $st['messages']['3'] = sd_raw('neu2@kunde-klaus.de', 'Zweite Anfrage', 'Noch eine');
            file_put_contents($file, json_encode($st));
            $r = Mailboxes::fetch($db, $mailer, $env->cfg, $mbx());
            T::eq(2, $r['processed'], 'zwei neue Mails');
            T::eq(2, $r['created'], 'zwei Tickets');
            T::eq(3, (int)$mbx()['last_uid'], 'letzte UID');
            $nc = (int)$db->value("SELECT id FROM cases WHERE tenant_id = ? AND subject = 'Neue Anfrage'", [$t]);
            T::ok($nc > 0, 'Ticket aus IMAP');
            T::eq('sent', $db->value('SELECT status FROM outbound_messages WHERE case_id = ?', [$nc]), 'Eingangsbestätigung beim Abruf sofort versendet');
            T::eq(1, (int)$db->value("SELECT COUNT(*) FROM attachments WHERE resource = 'case' AND record_id = ?", [$nc]), 'Bild-Anhang übernommen');
            T::ok(!$db->value("SELECT 1 FROM cases WHERE subject = 'Alte Mail'"), 'alte Mail nicht übernommen');
            T::eq([2, 3], json_decode((string)file_get_contents($file), true)['seen'], 'als gelesen markiert');
            $r = Mailboxes::fetch($db, $mailer, $env->cfg, $mbx());
            T::eq(0, $r['processed'], 'nichts doppelt');
            // falsches Passwort: Fehlermeldung ohne Zugangsdaten
            $db->run('UPDATE service_mailboxes SET imap_secret = ? WHERE id = ?', [Secrets::fromConfig($env->cfg)->encrypt('falsch-123', Mailboxes::context($t, 'imap')), $mb['id']]);
            $r = Mailboxes::fetch($db, $mailer, $env->cfg, $mbx());
            T::contains('Anmeldung am Postfach fehlgeschlagen', (string)$r['error'], 'Anmeldefehler');
            T::notContains('falsch-123', (string)$mbx()['last_error'], 'kein Passwort in der Meldung');
            // über tick (Cronjob)
            $db->run('UPDATE service_mailboxes SET imap_secret = ?, last_fetch_at = NULL WHERE id = ?', [Secrets::fromConfig($env->cfg)->encrypt('imap-geheim', Mailboxes::context($t, 'imap')), $mb['id']]);
            $st = json_decode((string)file_get_contents($file), true);
            $st['messages']['4'] = sd_raw('tick@kunde-klaus.de', 'Per Cron', 'über tick');
            file_put_contents($file, json_encode($st));
            $out = App\Ops\Tick::run($db, $mailer, $env->cfg);
            T::ok(($out['service_mailboxes']['processed'] ?? 0) >= 1, 'tick ruft Postfächer ab');
            T::ok((bool)$db->value("SELECT 1 FROM cases WHERE subject = 'Per Cron'"), 'Ticket per tick');
            // Testmandant ruft nie ab
            $db->run('UPDATE tenants SET is_demo = 1 WHERE id = ?', [$t]);
            $r = Mailboxes::fetch($db, $mailer, $env->cfg, $mbx());
            T::contains('Testmandant', (string)$r['error'], 'Testmandant: kein Abruf');
        } finally {
            proc_terminate($proc);
        }
    },

    'Servicedesk: Kennzahlen (Rückfragen, Erstlösung, Wiedereröffnung, Zeiten) und Seite' => function () {
        extract(sd_setup());
        $db = $env->db;
        $mk = function (string $subject, int $questions, int $replies, int $reopen, int $hours, ?int $csat) use ($env, $db, $t, $mb, $svc) {
            $id = sd_process($env, $t, $mb, sd_raw('k' . bin2hex(random_bytes(3)) . '@kunde-klaus.de', $subject, 'Text'))['id'];
            $created = gmdate('Y-m-d H:i:s', time() - 86400);
            for ($i = 0; $i < $replies; $i++) {
                Cases::message($db, $t, $id, 'out', $svc, 'Antwort ' . $i, null, null, ['is_question' => $i < $questions]);
            }
            $db->run("UPDATE cases SET created_at = ?, first_responded_at = ?, resolved_at = ?, status = 'resolved', reopen_count = ?, csat_score = ?, assignee_user_id = ? WHERE id = ?",
                [$created, gmdate('Y-m-d H:i:s', strtotime($created . ' UTC') + 1800), gmdate('Y-m-d H:i:s', strtotime($created . ' UTC') + $hours * 3600), $reopen, $csat, $svc, $id]);
        };
        $mk('A', 0, 1, 0, 2, 5);   // Erstlösung
        $mk('B', 2, 3, 0, 10, 3);
        $mk('C', 1, 2, 1, 20, null);
        sd_process($env, $t, $mb, sd_raw('offen@kunde-klaus.de', 'D offen', 'noch offen'));
        $d = Metrics::compute(ms_ctx_sd($env, 'chef@alpha.de'), []);
        $T = $d['total'];
        T::eq(4, $T['created'], 'Eingang');
        T::eq(3, $T['resolved'], 'gelöst');
        T::eq(3, $T['questions'], 'Rückfragen gesamt');
        T::eq(0.75, round($T['questions_per_ticket'], 2), 'Rückfragen je Ticket');
        T::eq(0.5, $T['with_question_rate'], 'Anteil mit Rückfrage');
        T::eq(round(1 / 3, 4), round($T['fcr_rate'], 4), 'Erstlösungsquote');
        T::eq(round(1 / 3, 4), round($T['reopen_rate'], 4), 'Wiedereröffnungsquote');
        T::eq(600.0, round($T['resolution_median']), 'Median Lösungszeit 10 Std.');
        T::eq(30.0, round($T['first_response_median']), 'Median Erstreaktion 30 Min.');
        T::eq(4.0, $T['csat_avg'], 'Zufriedenheit');
        T::eq('10,0 Std.', Metrics::duration(600), 'Dauer lesbar');
        $br = $env->browser();
        $br->login('chef@alpha.de');
        $page = $br->get('/t/alpha/service/kennzahlen?range=30');
        T::eq(200, $page->status, 'Kennzahlen-Seite');
        T::contains('Rückfragen je Ticket', $page->body, 'Qualität');
        T::contains('Erstreaktion (Median)', $page->body, 'Geschwindigkeit');
        T::contains('Je Bearbeitung', $page->body, 'je Bearbeitung');
        T::eq(200, $br->get('/t/alpha/cases?view=reopened')->status, 'Ansicht wieder geöffnet');
        $rb = $env->browser();
        $rb->login('leser@alpha.de');
        T::eq(403, $rb->get('/t/alpha/service/ki-export')->status, 'KI-Export nur mit Exportrecht');
        // Sichtbereich: Beta sieht keine Alpha-Kennzahlen
        $bd = Metrics::compute(ms_ctx_sd($env, 'chef@beta.de', 'beta'), []);
        T::eq(0, $bd['total']['created'], 'Kennzahlen mandantengetrennt');
    },

    'Servicedesk: KI-Export als vollständiger Verlauf und Chat-Format, pseudonymisiert' => function () {
        extract(sd_setup());
        $db = $env->db;
        $id = sd_process($env, $t, $mb, sd_raw('klaus@kunde-klaus.de', 'VPN bricht ab', "Seit heute bricht das VPN ab. Ruf mich an: 0431 9876543.\nKlaus Kunde"))['id'];
        $case = $db->one('SELECT * FROM cases WHERE id = ?', [$id]);
        $sb = $env->browser();
        $sb->login('service2@alpha.de');
        $sb->post('/t/alpha/cases/' . $id . '/messages', ['body' => 'Welche Version nutzen Sie?', 'kind' => 'reply', 'then' => 'question']);
        sd_process($env, $t, $mb, sd_raw('klaus@kunde-klaus.de', 'AW: [' . $case['number'] . '] VPN', 'Version 5.1'));
        $sb->post('/t/alpha/cases/' . $id . '/messages', ['body' => 'Bitte auf 5.2 aktualisieren, dann ist es behoben.', 'kind' => 'reply', 'then' => 'resolved']);
        $sb->post('/t/alpha/cases/' . $id . '/messages', ['body' => 'interne Info', 'kind' => 'note']);
        T::eq('resolved', $db->value('SELECT status FROM cases WHERE id = ?', [$id]), 'Antwort als Lösung → gelöst');
        T::eq('Bitte auf 5.2 aktualisieren, dann ist es behoben.', $db->value('SELECT resolution FROM cases WHERE id = ?', [$id]), 'Lösungstext aus der Antwort');
        $br = $env->browser();
        $br->login('chef@alpha.de');
        T::eq(200, $br->get('/t/alpha/service/ki-export')->status, 'Exportseite');
        $r = $br->get('/t/alpha/service/ki-export/download?format=stream&pseudonymize=1');
        T::eq(200, $r->status, 'Download');
        T::contains('application/x-ndjson', $r->headers['Content-Type'] ?? '', 'JSON Lines');
        $lines = array_values(array_filter(explode("\n", $r->body)));
        T::eq(1, count($lines), 'ein gelöstes Ticket');
        $j = json_decode($lines[0], true);
        T::eq('VPN bricht ab', $j['betreff'], 'Betreff');
        T::eq(1, $j['rueckfragen'], 'Rückfragen gezählt');
        T::eq('Bitte auf 5.2 aktualisieren, dann ist es behoben.', $j['loesung'], 'Lösung');
        T::eq(['kunde', 'service', 'kunde', 'service'], array_column($j['verlauf'], 'rolle'), 'vollständiger Verlauf ohne interne Notiz');
        T::notContains('klaus@kunde-klaus.de', $r->body, 'keine E-Mail-Adresse');
        T::notContains('9876543', $r->body, 'keine Telefonnummer');
        T::notContains('Klaus Kunde', $r->body, 'kein Kundenname');
        T::notContains($case['number'], $r->body, 'keine echte Ticketnummer');
        $chat = $br->get('/t/alpha/service/ki-export/download?format=chat');
        $cj = json_decode(trim($chat->body), true);
        T::eq(['system', 'user', 'assistant', 'user', 'assistant'], array_column($cj['messages'], 'role'), 'Chat-Rollen');
        T::eq('Bitte auf 5.2 aktualisieren, dann ist es behoben.', end($cj['messages'])['content'], 'endet mit der Lösung');
        $raw = $br->get('/t/alpha/service/ki-export/download?format=stream&pseudonymize=0&notes=1');
        T::contains('Klaus Kunde', $raw->body, 'ohne Ersetzung auf Wunsch');
        T::contains('interne Info', $raw->body, 'interne Notizen auf Wunsch');
        T::ok((bool)$db->value("SELECT 1 FROM audit_log WHERE action = 'case.ai_export'"), 'Export protokolliert');
        $bb = $env->browser();
        $bb->login('chef@beta.de');
        T::eq('', trim($bb->get('/t/beta/service/ki-export/download')->body), 'Beta exportiert keine Alpha-Tickets');
    },
];

function ms_ctx_sd(Env $env, string $email, string $slug = 'alpha'): App\Core\Ctx
{
    $c = new App\Core\Ctx($env->app, new App\Core\Request('GET', '/'), App\Core\Session::memory());
    $u = $env->db->one('SELECT * FROM users WHERE email = ?', [$email]);
    $tn = $env->db->one('SELECT t.*, m.id AS membership_id FROM tenants t JOIN memberships m ON m.tenant_id = t.id AND m.user_id = ? WHERE t.slug = ?', [$u['id'], $slug]);
    $c->user = $u;
    $c->tenant = $tn;
    $c->authz = new App\Authz\Authorizer($env->db, (int)$tn['id'], (int)$u['id'], (int)$tn['membership_id']);
    return $c;
}
