<?php
declare(strict_types=1);

use App\Core\Mailer;
use App\Marketing\FormDesigner;
use App\Marketing\Newsletters;
use App\Ops\Tick;

/** Formulardesigner und Mail-Catcher (E-042): Felder, Bereiche, Seiten, Umfrage/Test, Ergebnisse, Double-Opt-In mit Themenwahl, Newsletter-Ablauf. */

function fd_setup(): array
{
    $env = new Env();
    $t = $env->tenant('Alpha', 'alpha');
    $b = $env->tenant('Beta', 'beta');
    $env->member($t, $env->user('chef@alpha.de'), 'admin');
    $env->member($t, $env->user('marketing@alpha.de'), 'marketing', 'Marketing');
    $env->member($t, $env->user('berater@alpha.de'), 'consultant', 'Vertrieb');
    $env->member($b, $env->user('chef@beta.de'), 'admin');
    $br = $env->browser();
    $br->login('marketing@alpha.de');
    return compact('env', 't', 'b', 'br');
}

/** Formular über die Oberfläche anlegen; liefert die Zeile. */
function fd_form(Env $env, Browser $br, int $tid, string $name, string $preset, string $target = 'store'): array
{
    $r = $br->post('/t/alpha/forms', ['name' => $name, 'preset' => $preset, 'target' => $target]);
    T::eq(303, $r->status, "Formular „{$name}“ angelegt");
    return $env->db->one('SELECT * FROM web_forms WHERE tenant_id = ? AND name = ? ORDER BY id DESC', [$tid, $name]);
}

/** Designer-Felder als Post-Daten (wie die Seite sie schickt). */
function fd_post(Env $env, array $form): array
{
    $rows = [];
    foreach (FormDesigner::fields($env->db, $form) as $f) {
        $rows[] = ['id' => (string)($f['id'] ?? ''), 'type' => $f['type'], 'key' => $f['id'] ? '' : $f['field_key'], 'label' => $f['label'], 'help' => (string)$f['help'],
            'required' => $f['required'] ? '1' : '', 'maps_to' => (string)$f['maps_to'], 'points' => (string)$f['points'],
            'options' => $f['type'] === 'rating' ? (string)FormDesigner::ratingMax($f) : FormDesigner::optionsText($f['options'])];
    }
    return $rows;
}

function fd_version(Env $env, int $id): string
{
    return (string)$env->db->value('SELECT version FROM web_forms WHERE id = ?', [$id]);
}

function fd_confirm_token(Env $env, string $email): string
{
    $body = (string)$env->db->value('SELECT body FROM outbound_messages WHERE to_email = ? ORDER BY id DESC', [$email]);
    T::ok(preg_match('#/f/confirm/([A-Za-z0-9_-]+)#', $body, $m) === 1, "Bestätigungslink an $email");
    return $m[1];
}

return [
    'Formulardesigner: Felder hinzufügen, verschieben, entfernen; Bereiche, Trennlinie, Seitenumbruch; Feldnamen bleiben fest; optimistische Sperre' => function () {
        extract(fd_setup());
        $form = fd_form($env, $br, $t, 'Anlass-Erfassung', 'empty');
        T::eq(200, $br->get('/t/alpha/forms/' . $form['id'])->status, 'Designer-Seite');
        foreach (['section', 'text', 'radio', 'page', 'checkbox', 'divider', 'rating', 'info', 'date'] as $type) {
            $r = $br->post('/t/alpha/forms/' . $form['id'] . '/fields', ['version' => fd_version($env, (int)$form['id']), 'op' => 'add', 'new_type' => $type, 'fields' => fd_post($env, $form)]);
            T::eq(303, $r->status, "Element $type hinzugefügt");
        }
        $fields = FormDesigner::fields($env->db, $form);
        T::eq(['section', 'text', 'radio', 'page', 'checkbox', 'divider', 'rating', 'info', 'date'], array_column($fields, 'type'), 'Reihenfolge wie hinzugefügt');
        // Beschriften und speichern
        $post = fd_post($env, $form);
        $post[0]['label'] = 'Ihre Angaben';
        $post[1]['label'] = 'Abteilung';
        $post[1]['required'] = '1';
        $post[2]['label'] = 'Teilnahme vor Ort?';
        $post[2]['options'] = "Ja\nNein\nVielleicht";
        $post[3]['label'] = 'Seite 2: Themen';
        $post[4]['label'] = 'Interessen';
        $post[4]['options'] = "KI\nDatenschutz\nVertrieb";
        $post[6]['label'] = 'Wie wichtig ist Ihnen das Thema?';
        $post[6]['options'] = '10';
        $post[7]['help'] = 'Ihre Angaben werden nur intern ausgewertet.';
        $post[8]['label'] = 'Wunschtermin';
        T::eq(303, $br->post('/t/alpha/forms/' . $form['id'] . '/fields', ['version' => fd_version($env, (int)$form['id']), 'op' => 'save', 'fields' => $post])->status, 'gespeichert');
        $fields = FormDesigner::fields($env->db, $form);
        T::eq('abteilung', $fields[1]['field_key'], 'Feldname aus der Bezeichnung (Platzhalter „Neue Frage“ wird ersetzt, solange keine Antworten da sind)');
        T::eq(['Ja', 'Nein', 'Vielleicht'], array_column($fields[2]['options'], 'label'), 'Optionen je Zeile');
        T::eq(10, FormDesigner::ratingMax($fields[6]), 'Skala bis 10');
        $keys = array_column($fields, 'field_key');
        T::eq(count($keys), count(array_unique($keys)), 'Feldnamen eindeutig');
        // Verschieben: Datum nach oben
        $post = fd_post($env, $form);
        $br->post('/t/alpha/forms/' . $form['id'] . '/fields', ['version' => fd_version($env, (int)$form['id']), 'op' => 'up:8', 'fields' => $post]);
        T::eq('date', FormDesigner::fields($env->db, $form)[7]['type'], 'nach oben verschoben');
        T::eq($fields[8]['field_key'], FormDesigner::fields($env->db, $form)[7]['field_key'], 'Feldname bleibt beim Verschieben');
        // Entfernen (Trennlinie)
        $post = fd_post($env, $form);
        $br->post('/t/alpha/forms/' . $form['id'] . '/fields', ['version' => fd_version($env, (int)$form['id']), 'op' => 'del:5', 'fields' => $post]);
        T::ok(!in_array('divider', array_column(FormDesigner::fields($env->db, $form), 'type'), true), 'Trennlinie entfernt');
        // Konflikt: alte Version
        $r = $br->post('/t/alpha/forms/' . $form['id'] . '/fields', ['version' => '1', 'op' => 'save', 'fields' => fd_post($env, $form)]);
        T::contains('zwischenzeitlich geändert', $r->body, 'Konfliktmeldung bei veralteter Version');
        // Ungültig: Auswahl ohne Optionen → Eingaben bleiben stehen
        $post = fd_post($env, $form);
        $post[2]['options'] = '';
        $post[1]['label'] = 'Abteilung (geändert)';
        $r = $br->post('/t/alpha/forms/' . $form['id'] . '/fields', ['version' => fd_version($env, (int)$form['id']), 'op' => 'save', 'fields' => $post]);
        T::eq(422, $r->status, 'Auswahl ohne Optionen abgelehnt');
        T::contains('Abteilung (geändert)', $r->body, 'Eingaben bleiben beim Fehler erhalten');
        // Fremde Feld-ID wird abgelehnt
        $post = fd_post($env, $form);
        $post[0]['id'] = '999999';
        T::eq(422, $br->post('/t/alpha/forms/' . $form['id'] . '/fields', ['version' => fd_version($env, (int)$form['id']), 'op' => 'save', 'fields' => $post])->status, 'fremde Feld-ID abgelehnt');
        // Öffentliche Seite: Seiten, Bereich, Hinweis
        $pub = $env->browser();
        $page = $pub->get('/f/' . $form['public_token'])->body;
        T::contains('data-paged', $page, 'mehrseitig');
        T::contains('Seite 2 von 2', $page, 'Seitenzählung');
        T::contains('Ihre Angaben', $page, 'Bereichsüberschrift');
        T::contains('Ihre Angaben werden nur intern ausgewertet.', $page, 'Hinweistext');
        T::contains('name="interessen[]"', $page, 'Mehrfachauswahl');
        // Vorschau auch inaktiv, Absenden gesperrt
        $env->db->run('UPDATE web_forms SET is_active = 0 WHERE id = ?', [$form['id']]);
        $pv = $br->get('/t/alpha/forms/' . $form['id'] . '/preview');
        T::eq(200, $pv->status, 'Vorschau inaktiver Formulare');
        T::contains("form-action 'none'", $pv->headers['Content-Security-Policy'], 'Vorschau sendet nicht');
        T::eq(404, $pub->get('/f/' . $form['public_token'])->status, 'inaktiv öffentlich nicht erreichbar');
    },

    'Formulardesigner: Umfrage speichert Antworten je Feld, prüft Pflicht/Optionen, Auswertung und CSV-Export mit Formelschutz' => function () {
        extract(fd_setup());
        $form = fd_form($env, $br, $t, 'Kundenumfrage', 'survey');
        $fields = FormDesigner::fields($env->db, $form);
        T::eq('survey', $form['mode'], 'Art Umfrage');
        T::ok(in_array('page', array_column($fields, 'type'), true), 'Vorlage mit Seitenumbruch');
        $by = array_column($fields, null, 'type');
        $rating = $by['rating']['field_key'];
        $radio = $by['radio']['field_key'];
        $text = $by['textarea']['field_key'];
        $pub = $env->browser();
        T::eq(422, $pub->post('/f/' . $form['public_token'], [$radio => 'Empfehlung'])->status, 'Pflichtfrage fehlt');
        T::eq(422, $pub->post('/f/' . $form['public_token'], [$rating => '9'])->status, 'Bewertung außerhalb der Skala');
        T::eq(422, $pub->post('/f/' . $form['public_token'], [$rating => '4', $radio => 'Erfunden'])->status, 'unbekannte Option');
        $r = $pub->post('/f/' . $form['public_token'], [$rating => '4', $radio => 'Empfehlung', $text => '=HYPERLINK("http://x")']);
        T::eq(200, $r->status, 'Umfrage abgesendet');
        T::contains('Ihre Angaben sind eingegangen', $r->body, 'Dank');
        $pub->post('/f/' . $form['public_token'], [$rating => '2', $radio => 'Suchmaschine']);
        T::eq(2, (int)$env->db->value('SELECT COUNT(*) FROM form_submissions WHERE tenant_id = ? AND form_id = ?', [$t, $form['id']]), 'zwei Eingänge');
        T::eq(0, (int)$env->db->value('SELECT COUNT(*) FROM leads WHERE tenant_id = ?', [$t]), 'Umfrage legt keinen Lead an');
        T::eq(5, (int)$env->db->value('SELECT COUNT(*) FROM form_answers WHERE tenant_id = ?', [$t]), 'eine Zeile je beantwortetem Feld');
        T::eq(3.0, (float)$env->db->value('SELECT AVG(value_num) FROM form_answers WHERE tenant_id = ? AND field_id = ?', [$t, $by['rating']['id']]), 'Zahlenwert für Bewertung');
        $res = $br->get('/t/alpha/forms/' . $form['id'] . '/results');
        T::eq(200, $res->status, 'Ergebnisseite');
        T::contains('Durchschnitt 3,0', $res->body, 'Mittelwert');
        $csv = $br->get('/t/alpha/forms/' . $form['id'] . '/results.csv');
        T::eq(200, $csv->status, 'CSV-Export');
        T::contains('Wie zufrieden sind Sie insgesamt?', $csv->body, 'Spalte je Frage');
        T::contains("'=HYPERLINK", $csv->body, 'Formelschutz');
        T::ok((bool)$env->db->value("SELECT 1 FROM audit_log WHERE tenant_id = ? AND action = 'web_form.export'", [$t]), 'Export protokolliert');
        // Feld mit Antworten entfernen: Ergebnisse bleiben, Formular zeigt es nicht mehr
        $post = fd_post($env, $form);
        $idx = array_search('rating', array_column($post, 'type'), true);
        $br->post('/t/alpha/forms/' . $form['id'] . '/fields', ['version' => fd_version($env, (int)$form['id']), 'op' => 'del:' . $idx, 'fields' => $post]);
        T::ok((bool)$env->db->value('SELECT deleted_at FROM form_fields WHERE id = ?', [$by['rating']['id']]), 'nur ausgeblendet');
        T::notContains('Wie zufrieden', $pub->get('/f/' . $form['public_token'])->body, 'nicht mehr im Formular');
        T::contains('Wie zufrieden sind Sie insgesamt? (entfernt)', $br->get('/t/alpha/forms/' . $form['id'] . '/results.csv')->body, 'im Export als entfernt');
        // Rechte und Mandantentrennung
        $cons = $env->browser();
        $cons->login('berater@alpha.de');
        T::eq(403, $cons->get('/t/alpha/forms/' . $form['id'] . '/results')->status, 'ohne marketing.admin keine Ergebnisse');
        T::eq(403, $cons->get('/t/alpha/forms/' . $form['id'] . '/results.csv')->status, 'ohne marketing.admin kein Export');
        $beta = $env->browser();
        $beta->login('chef@beta.de');
        T::eq(404, $beta->get('/t/beta/forms/' . $form['id'] . '/results')->status, 'fremder Mandant: nicht gefunden');
        T::eq(404, $beta->post('/t/beta/forms/' . $form['id'] . '/fields', ['version' => '1', 'op' => 'save', 'fields' => []])->status, 'fremder Mandant: Designer gesperrt');
    },

    'Formulardesigner: Test mit Punktwertung, Ergebnis nach dem Absenden, Lead-Formular übernimmt zugeordnete Felder und Zusatzangaben' => function () {
        extract(fd_setup());
        $form = fd_form($env, $br, $t, 'Wissenstest', 'test');
        T::eq('test', $form['mode'], 'Art Test');
        $post = fd_post($env, $form);
        $post[] = ['id' => '', 'type' => 'checkbox', 'label' => 'Welche sind Städte?', 'options' => "* Kiel\n* Hamburg\nSylt", 'points' => '3', 'required' => '', 'maps_to' => '', 'help' => ''];
        T::eq(303, $br->post('/t/alpha/forms/' . $form['id'] . '/fields', ['version' => fd_version($env, (int)$form['id']), 'op' => 'save', 'fields' => $post])->status, 'Frage ergänzt');
        $fields = array_values(array_filter(FormDesigner::fields($env->db, $form), fn($f) => FormDesigner::isInput($f['type'])));
        [$q1, $q2] = $fields;
        $pub = $env->browser();
        $r = $pub->post('/f/' . $form['public_token'], [$q1['field_key'] => 'Richtige Antwort', $q2['field_key'] => ['Kiel', 'Hamburg']]);
        T::contains('4 von 4 Punkten', $r->body, 'volle Punktzahl angezeigt');
        $r = $pub->post('/f/' . $form['public_token'], [$q1['field_key'] => 'Richtige Antwort', $q2['field_key'] => ['Kiel']]);
        T::contains('1 von 4 Punkten', $r->body, 'Mehrfachauswahl nur ganz richtig zählt');
        T::eq(1, (int)$env->db->value('SELECT score FROM form_submissions WHERE tenant_id = ? ORDER BY id DESC', [$t]), 'Punktzahl gespeichert');
        T::eq(0, (int)$env->db->value('SELECT is_correct FROM form_answers WHERE tenant_id = ? AND field_id = ? ORDER BY id DESC', [$t, $q2['id']]), 'Antwort als falsch markiert');
        T::contains('richtig: 50', $br->get('/t/alpha/forms/' . $form['id'] . '/results')->body, 'Anteil richtig in der Auswertung');
        // Lead-Formular mit eigenen Feldern
        $lead = fd_form($env, $br, $t, 'Workshop-Anfrage', 'empty', 'lead');
        $fl = FormDesigner::fields($env->db, $lead);
        T::eq('email', $fl[0]['maps_to'] ?? null, 'Lead-Formular bekommt automatisch ein E-Mail-Feld');
        $post = fd_post($env, $lead);
        $post[] = ['id' => '', 'type' => 'text', 'label' => 'Ihr Name', 'maps_to' => 'name', 'required' => '1', 'options' => '', 'points' => '0', 'help' => ''];
        $post[] = ['id' => '', 'type' => 'select', 'label' => 'Teilnehmerzahl', 'maps_to' => '', 'required' => '', 'options' => "1–5\n6–10\nmehr", 'points' => '0', 'help' => ''];
        $post[] = ['id' => '', 'type' => 'text', 'label' => 'Doppelt', 'maps_to' => 'name', 'required' => '', 'options' => '', 'points' => '0', 'help' => ''];
        T::eq(422, $br->post('/t/alpha/forms/' . $lead['id'] . '/fields', ['version' => fd_version($env, (int)$lead['id']), 'op' => 'save', 'fields' => $post])->status, 'Zuordnung doppelt abgelehnt');
        array_pop($post);
        $br->post('/t/alpha/forms/' . $lead['id'] . '/fields', ['version' => fd_version($env, (int)$lead['id']), 'op' => 'save', 'fields' => $post]);
        // E-Mail-Feld entfernen ist bei Lead-Formularen nicht erlaubt
        $p2 = fd_post($env, $lead);
        T::eq(422, $br->post('/t/alpha/forms/' . $lead['id'] . '/fields', ['version' => fd_version($env, (int)$lead['id']), 'op' => 'del:0', 'fields' => $p2])->status, 'E-Mail-Feld bleibt Pflicht');
        $fl = FormDesigner::fields($env->db, $lead);
        $k = array_column($fl, 'field_key', 'label');
        $pub->post('/f/' . $lead['public_token'], [$k['E-Mail-Adresse'] => 'Wiebke@Kunde-W.de', $k['Ihr Name'] => 'Wiebke Wissbegierig', $k['Teilnehmerzahl'] => '6–10', 'consent' => '1']);
        $pub->post('/f/confirm/' . fd_confirm_token($env, 'wiebke@kunde-w.de'));
        $l = $env->db->one('SELECT * FROM leads WHERE tenant_id = ? AND email = ?', [$t, 'wiebke@kunde-w.de']);
        T::ok((bool)$l, 'Lead nach Bestätigung');
        T::eq('Wiebke Wissbegierig', $l['contact_name'], 'Name übernommen');
        T::contains('Teilnehmerzahl: 6–10', (string)$l['notes'], 'Zusatzangaben in der Notiz');
    },

    'Mail-Catcher: nur E-Mail, Double-Opt-In Pflicht, Themenwahl auf der Bestätigungsseite (Standard allgemeiner Newsletter), Kontakt mit Einwilligung im Verteiler, Newsletter erreicht nur Interessierte' => function () {
        extract(fd_setup());
        $tick = fn() => Tick::run($env->db, new Mailer($env->cfg), $env->cfg);
        // 1. Kategorie anlegen
        T::eq(303, $br->post('/t/alpha/lists', ['name' => 'Veranstaltungen', 'public_name' => 'Termine & Veranstaltungen', 'public_description' => 'Einladungen zu Webinaren'])->status, 'Kategorie angelegt');
        $events = (int)$env->db->value("SELECT id FROM mailing_lists WHERE tenant_id = ? AND name = 'Veranstaltungen'", [$t]);
        // 2. Mail-Catcher bauen (legt „Allgemeiner Newsletter“ an)
        T::eq(200, $br->get('/t/alpha/newsletters/catchers')->status, 'Mail-Catcher-Seite mit Wegweiser');
        T::eq(200, $br->get('/t/alpha/forms/new?preset=catcher')->status, 'Neuer Mail-Catcher');
        $form = fd_form($env, $br, $t, 'Newsletter Startseite', 'catcher', 'newsletter');
        T::eq('newsletter', $form['target'], 'Ziel Newsletter');
        T::eq(1, (int)$form['double_opt_in'], 'Double-Opt-In');
        $general = (int)$env->db->value("SELECT id FROM mailing_lists WHERE tenant_id = ? AND name = 'Allgemeiner Newsletter'", [$t]);
        T::ok($general > 0, 'allgemeiner Newsletter angelegt');
        $fields = FormDesigner::fields($env->db, $form);
        T::eq(['email'], array_column($fields, 'type'), 'nur E-Mail-Feld');
        // Kategorien anbieten: allgemein (Standard) + Veranstaltungen
        $r = $br->post('/t/alpha/forms/' . $form['id'], ['version' => fd_version($env, (int)$form['id']), 'name' => $form['name'], 'consent_text' => 'Ja, Newsletter bitte.',
            'intro' => 'Bleiben Sie informiert.', 'lists' => [(string)$general, (string)$events], 'preselected' => [(string)$general], 'topic_choice' => 'confirm', 'is_active' => '1',
            'target' => 'lead']);
        T::eq(303, $r->status, 'Einstellungen gespeichert');
        T::eq('newsletter', $env->db->value('SELECT target FROM web_forms WHERE id = ?', [$form['id']]), 'Mail-Catcher bleibt Mail-Catcher');
        $form = $env->db->one('SELECT * FROM web_forms WHERE id = ?', [$form['id']]);
        $emailKey = $fields[0]['field_key'];
        // 3. Öffentlich: Hinweistext, Einwilligung Pflicht
        $pub = $env->browser();
        $page = $pub->get('/f/' . $form['public_token'])->body;
        T::contains('Bleiben Sie informiert.', $page, 'Hinweistext');
        T::contains('Ja, Newsletter bitte.', $page, 'Einwilligungstext');
        T::eq(422, $pub->post('/f/' . $form['public_token'], [$emailKey => 'nina@kunde-n.de'])->status, 'ohne Einwilligung abgelehnt');
        T::eq(422, $pub->post('/f/' . $form['public_token'], [$emailKey => 'kein-mail', 'consent' => '1'])->status, 'ungültige Adresse');
        $r = $pub->post('/f/' . $form['public_token'], [$emailKey => 'Nina@Kunde-N.de', 'consent' => '1']);
        T::contains('Bitte bestätigen Sie Ihre Anmeldung', $r->body, 'Bestätigung angefordert');
        T::eq('sent', $env->db->value("SELECT status FROM outbound_messages WHERE to_email = 'nina@kunde-n.de'"), 'Bestätigungsmail sofort');
        T::eq('Bitte bestätigen Sie Ihre Newsletter-Anmeldung', $env->db->value("SELECT subject FROM outbound_messages WHERE to_email = 'nina@kunde-n.de'"), 'Betreff Newsletter');
        T::eq(0, (int)$env->db->value("SELECT COUNT(*) FROM contacts WHERE tenant_id = ? AND email = 'nina@kunde-n.de'", [$t]), 'vor Bestätigung kein Kontakt');
        // 4. Bestätigungsseite mit Themenwahl
        $token = fd_confirm_token($env, 'nina@kunde-n.de');
        $cp = $pub->get('/f/confirm/' . $token);
        T::eq(200, $cp->status, 'Bestätigungsseite');
        T::contains('Termine &amp; Veranstaltungen', $cp->body, 'Themen mit Namen für Abonnenten');
        T::contains('Einladungen zu Webinaren', $cp->body, 'Beschreibung');
        T::ok((bool)preg_match('#value="' . $general . '" checked#', $cp->body), 'allgemeiner Newsletter vorausgewählt');
        T::eq(422, $pub->post('/f/confirm/' . $token, ['topics_shown' => '1'])->status, 'mindestens ein Thema');
        T::eq(0, (int)$env->db->value("SELECT COUNT(*) FROM contacts WHERE tenant_id = ? AND email = 'nina@kunde-n.de'", [$t]), 'ohne Thema nichts bestätigt');
        $foreign = $env->db->insert('mailing_lists', ['tenant_id' => $t, 'name' => 'Intern', 'created_at' => utc_now(), 'updated_at' => utc_now()]);
        T::eq(200, $pub->post('/f/confirm/' . $token, ['topics_shown' => '1', 'topics' => [(string)$events, (string)$foreign]])->status, 'bestätigt');
        $c = $env->db->one("SELECT * FROM contacts WHERE tenant_id = ? AND email = 'nina@kunde-n.de'", [$t]);
        T::ok((bool)$c, 'Kontakt angelegt');
        T::eq('granted', $c['email_consent'], 'Einwilligung erteilt');
        T::eq('subscriber', $c['lifecycle_stage'], 'Lebenszyklus Abonnent');
        T::ok((bool)$env->db->value("SELECT 1 FROM consent_log WHERE tenant_id = ? AND contact_id = ? AND source LIKE '%Double-Opt-In bestätigt%'", [$t, $c['id']]), 'Nachweis protokolliert');
        T::eq([$events], array_map('intval', array_column($env->db->all('SELECT list_id FROM mailing_list_members WHERE tenant_id = ? AND contact_id = ? AND unsubscribed_at IS NULL', [$t, $c['id']]), 'list_id')), 'nur gewähltes Thema, nicht angebotene Liste ignoriert');
        $pub->post('/f/confirm/' . $token, ['topics_shown' => '1', 'topics' => [(string)$general]]);
        T::eq(1, (int)$env->db->value('SELECT COUNT(*) FROM mailing_list_members WHERE tenant_id = ? AND contact_id = ?', [$t, $c['id']]), 'zweiter Klick ändert nichts');
        // Zweite Person: nur bestätigt, ohne Auswahl zu ändern → Standard
        $pub->post('/f/' . $form['public_token'], [$emailKey => 'otto@kunde-o.de', 'consent' => '1']);
        $pub->post('/f/confirm/' . fd_confirm_token($env, 'otto@kunde-o.de'), ['topics_shown' => '1', 'topics' => [(string)$general]]);
        // Dritte Person bestätigt nie
        $pub->post('/f/' . $form['public_token'], [$emailKey => 'paul@kunde-p.de', 'consent' => '1']);
        // 5./6. Newsletter an die Kategorie „Veranstaltungen“
        $admin = $env->browser();
        $admin->login('chef@alpha.de');
        $people = Newsletters::recipients($env->db, $t, [$events], ['x.tenant_id = ? AND x.deleted_at IS NULL', [$t]]);
        T::eq(['nina@kunde-n.de'], array_column($people, 'email'), 'Kategorie Veranstaltungen: nur Nina');
        $people = Newsletters::recipients($env->db, $t, [$general], ['x.tenant_id = ? AND x.deleted_at IS NULL', [$t]]);
        T::eq(['otto@kunde-o.de'], array_column($people, 'email'), 'allgemeiner Newsletter: nur Otto, unbestätigte fehlen');
        T::eq(1, Newsletters::reach($env->db, $t, $people)['reachable'], 'erreichbar mit Einwilligung');
        // Ergebnisse: Anmeldungen mit Themen
        $csv = $br->get('/t/alpha/forms/' . $form['id'] . '/results.csv')->body;
        T::contains('Veranstaltungen', $csv, 'Themen im Export');
        T::contains('Anmeldungen', $br->get('/t/alpha/forms/' . $form['id'] . '/results')->body, 'Anmeldungsseite');
        // Einbindung wie bei Formularen
        $emb = $br->get('/t/alpha/forms/' . $form['id'] . '/embed?variant=plain');
        T::eq(200, $emb->status, 'Einbindungscode');
        T::contains('name=&quot;' . $emailKey . '&quot;', $emb->body, 'E-Mail-Feld im Code');
        T::contains('name=&quot;consent&quot;', $emb->body, 'Einwilligung im Code');
        unset($tick, $admin);
    },

    'Mail-Catcher: Themenwahl im Formular, frühere Abmeldung nur durch neue Bestätigung aufgehoben, Workflow-Auslöser, Mandantentrennung' => function () {
        extract(fd_setup());
        $form = fd_form($env, $br, $t, 'Themen-Anmeldung', 'catcher_name', 'newsletter');
        $general = (int)$env->db->value("SELECT id FROM mailing_lists WHERE tenant_id = ? AND name = 'Allgemeiner Newsletter'", [$t]);
        $br->post('/t/alpha/lists', ['name' => 'Fachartikel']);
        $art = (int)$env->db->value("SELECT id FROM mailing_lists WHERE tenant_id = ? AND name = 'Fachartikel'", [$t]);
        $betaList = $env->db->insert('mailing_lists', ['tenant_id' => $b, 'name' => 'Beta-Liste', 'created_at' => utc_now(), 'updated_at' => utc_now()]);
        T::eq(422, $br->post('/t/alpha/forms/' . $form['id'], ['version' => fd_version($env, (int)$form['id']), 'name' => 'Themen-Anmeldung', 'consent_text' => 'Ja',
            'lists' => [(string)$betaList], 'topic_choice' => 'form', 'is_active' => '1'])->status, 'Verteiler eines anderen Mandanten abgelehnt');
        $br->post('/t/alpha/forms/' . $form['id'], ['version' => fd_version($env, (int)$form['id']), 'name' => 'Themen-Anmeldung', 'consent_text' => 'Ja',
            'lists' => [(string)$general, (string)$art], 'preselected' => [(string)$general], 'topic_choice' => 'form', 'is_active' => '1']);
        $form = $env->db->one('SELECT * FROM web_forms WHERE id = ?', [$form['id']]);
        $k = array_column(FormDesigner::fields($env->db, $form), 'field_key', 'maps_to');
        $pub = $env->browser();
        T::contains('name="topics[]"', $pub->get('/f/' . $form['public_token'])->body, 'Themen im Formular');
        T::eq(422, $pub->post('/f/' . $form['public_token'], [$k['email'] => 'rita@kunde-r.de', 'consent' => '1'])->status, 'Thema Pflicht');
        // Bekannte, früher abgemeldete Person
        $now = utc_now();
        $cid = $env->db->insert('contacts', ['tenant_id' => $t, 'first_name' => '', 'last_name' => 'Rot', 'email' => 'rita@kunde-r.de', 'email_consent' => 'revoked', 'created_at' => $now, 'updated_at' => $now]);
        $env->db->insert('suppressions', ['tenant_id' => $t, 'email_hash' => hash('sha256', 'rita@kunde-r.de'), 'reason' => 'unsubscribe', 'created_at' => $now]);
        $env->db->insert('mailing_list_members', ['tenant_id' => $t, 'list_id' => $art, 'contact_id' => $cid, 'unsubscribed_at' => $now, 'created_at' => $now]);
        $env->db->insert('workflow_rules', ['tenant_id' => $t, 'name' => 'Begrüßung', 'trigger_event' => 'newsletter.subscribed', 'match_mode' => 'all', 'conditions' => '[]',
            'actions' => json_encode([['type' => 'add_tag', 'tag' => 'Abonnent']]), 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $pub->post('/f/' . $form['public_token'], [$k['email'] => 'rita@kunde-r.de', $k['first_name'] => 'Rita', 'topics' => [(string)$art], 'consent' => '1']);
        T::eq('revoked', $env->db->value('SELECT email_consent FROM contacts WHERE id = ?', [$cid]), 'Absenden allein hebt Abmeldung nicht auf');
        $token = fd_confirm_token($env, 'rita@kunde-r.de');
        $cp = $pub->get('/f/confirm/' . $token)->body;
        T::notContains('topics_shown', $cp, 'Themen schon im Formular gewählt – keine zweite Auswahl');
        $pub->post('/f/confirm/' . $token);
        $c = $env->db->one('SELECT * FROM contacts WHERE id = ?', [$cid]);
        T::eq('granted', $c['email_consent'], 'bestätigte Anmeldung erteilt Einwilligung neu');
        T::eq('Rita', $c['first_name'], 'leerer Vorname ergänzt');
        T::eq(0, (int)$env->db->value('SELECT COUNT(*) FROM suppressions WHERE tenant_id = ? AND email_hash = ?', [$t, hash('sha256', 'rita@kunde-r.de')]), 'Sperre aufgehoben (Double-Opt-In)');
        T::eq(null, $env->db->value('SELECT unsubscribed_at FROM mailing_list_members WHERE tenant_id = ? AND list_id = ? AND contact_id = ?', [$t, $art, $cid]), 'wieder im Verteiler');
        T::eq(1, (int)$env->db->value('SELECT COUNT(*) FROM contacts WHERE tenant_id = ? AND email = ?', [$t, 'rita@kunde-r.de']), 'keine Dublette');
        T::ok((bool)$env->db->value("SELECT 1 FROM tags g JOIN taggings x ON x.tenant_id = g.tenant_id AND x.tag_id = g.id WHERE g.tenant_id = ? AND g.name = 'Abonnent' AND x.record_id = ?", [$t, $cid]), 'Workflow „Newsletter-Anmeldung bestätigt“ ausgelöst');
        // Mandantentrennung
        $beta = $env->browser();
        $beta->login('chef@beta.de');
        T::eq(404, $beta->get('/t/beta/forms/' . $form['id'])->status, 'fremder Mandant sieht den Mail-Catcher nicht');
        T::eq(0, (int)$env->db->value('SELECT COUNT(*) FROM contacts WHERE tenant_id = ?', [$b]), 'nichts im fremden Mandanten');
    },

    'Formulare: ältere Formulare mit Standardfeldern laufen unverändert, werden beim ersten Speichern zu eigenen Feldern mit gleichen Feldnamen; Kopie für neuen Anlass' => function () {
        extract(fd_setup());
        $now = utc_now();
        $id = $env->db->insert('web_forms', ['tenant_id' => $t, 'name' => 'Alt', 'public_token' => bin2hex(random_bytes(16)), 'target' => 'lead', 'double_opt_in' => 1,
            'consent_text' => 'Ja', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $form = $env->db->one('SELECT * FROM web_forms WHERE id = ?', [$id]);
        $html = Forms_embed($form);
        T::contains('name="email"', $html, 'Standardcode wie bisher');
        $page = $br->get('/t/alpha/forms/' . $id)->body;
        T::contains('nutzt noch die Standardfelder', $page, 'Hinweis im Designer');
        $br->post('/t/alpha/forms/' . $id . '/fields', ['version' => fd_version($env, $id), 'op' => 'save', 'fields' => fd_post($env, $form)]);
        T::eq(['name', 'email', 'company', 'phone', 'message'], array_column(FormDesigner::fields($env->db, $form), 'field_key'), 'Feldnamen bleiben (alter Einbindungscode funktioniert weiter)');
        $pub = $env->browser();
        $pub->post('/f/' . $form['public_token'], ['name' => 'Alma Alt', 'email' => 'alma@kunde-a.de', 'message' => 'Hallo', 'consent' => '1']);
        T::eq(1, (int)$env->db->value("SELECT COUNT(*) FROM form_submissions WHERE email = 'alma@kunde-a.de'"), 'alter Code wird angenommen');
        T::eq(303, $br->post('/t/alpha/forms/' . $id . '/copy')->status, 'kopiert');
        $copy = $env->db->one("SELECT * FROM web_forms WHERE tenant_id = ? AND name = 'Kopie von Alt'", [$t]);
        T::eq(0, (int)$copy['is_active'], 'Kopie inaktiv');
        T::ok($copy['public_token'] !== $form['public_token'], 'eigener Link');
        T::eq(5, count(FormDesigner::fields($env->db, $copy)), 'Felder kopiert');
        T::eq(0, (int)$env->db->value('SELECT COUNT(*) FROM form_submissions WHERE form_id = ?', [$copy['id']]), 'ohne Eingänge');
    },
];

function Forms_embed(array $form): string
{
    return \App\Marketing\Forms::embedCode($form, 'https://crm.example.com', 'plain', '100%');
}
