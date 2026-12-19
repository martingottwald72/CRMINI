<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Response;
use App\Crm\Support;
use App\Marketing\FormDesigner;
use App\Marketing\Forms;

/**
 * Formulare und Formulardesigner (E-032, E-042): Webformulare (Lead, Ticket), Umfragen und Tests mit eigenen Feldern,
 * Bereichen und Seitenumbrüchen, Mail-Catcher für den Newsletter, Auswertung und CSV-Export der Ergebnisse.
 * Alle Routen: marketing.admin; jede Abfrage mit tenant_id.
 */
final class WebFormController
{
    public const PRESETS = ['contact' => 'Kontaktformular (Name, E-Mail, Firma, Telefon, Nachricht)', 'survey' => 'Umfrage (Beispielfragen, zwei Seiten)',
        'test' => 'Test / Quiz (Beispielfrage mit richtiger Antwort)', 'empty' => 'Leeres Formular'];
    public const CATCHER_PRESETS = ['catcher' => 'Nur E-Mail-Adresse, Hinweistext und Absenden', 'catcher_name' => 'Vorname, Nachname und E-Mail-Adresse'];

    public function index(Ctx $c): Response
    {
        return $c->render('marketing/forms/index', ['title' => 'Formulare', 'rows' => $this->rows($c, false), 'base' => rtrim($c->app->cfg['url'], '/')]);
    }

    /** Mail-Catcher (Newsletter-Anmeldeformulare) mit Wegweiser durch den Ablauf. */
    public function catchers(Ctx $c): Response
    {
        $db = $c->db();
        $tid = $c->tenantId();
        $steps = [
            'lists' => (int)$db->value('SELECT COUNT(*) FROM mailing_lists WHERE tenant_id = ? AND deleted_at IS NULL', [$tid]),
            'catchers' => (int)$db->value("SELECT COUNT(*) FROM web_forms WHERE tenant_id = ? AND target = 'newsletter'", [$tid]),
            'subscribers' => (int)$db->value("SELECT COUNT(*) FROM form_submissions s JOIN web_forms f ON f.tenant_id = s.tenant_id AND f.id = s.form_id
                WHERE s.tenant_id = ? AND f.target = 'newsletter' AND s.confirmed_at IS NOT NULL", [$tid]),
            'newsletters' => (int)$db->value('SELECT COUNT(*) FROM newsletters WHERE tenant_id = ? AND deleted_at IS NULL', [$tid]),
            'sent' => (int)$db->value("SELECT COUNT(*) FROM newsletters WHERE tenant_id = ? AND deleted_at IS NULL AND status IN ('sending','sent')", [$tid]),
        ];
        return $c->render('marketing/forms/catchers', ['title' => 'Mail-Catcher', 'rows' => $this->rows($c, true), 'steps' => $steps, 'base' => rtrim($c->app->cfg['url'], '/')]);
    }

    private function rows(Ctx $c, bool $catchers): array
    {
        return $c->db()->all('SELECT f.*, (SELECT COUNT(*) FROM form_submissions s WHERE s.tenant_id = f.tenant_id AND s.form_id = f.id) AS submissions,
            (SELECT COUNT(*) FROM form_submissions s WHERE s.tenant_id = f.tenant_id AND s.form_id = f.id AND s.confirmed_at IS NOT NULL) AS confirmed,
            ca.name AS campaign_name FROM web_forms f LEFT JOIN campaigns ca ON ca.tenant_id = f.tenant_id AND ca.id = f.campaign_id
            WHERE f.tenant_id = ? AND ' . ($catchers ? "f.target = 'newsletter'" : "f.target <> 'newsletter'") . ' ORDER BY f.name', [$c->tenantId()]);
    }

    public function create(Ctx $c, array $row = [], ?string $error = null): Response
    {
        $catcher = ($row['target'] ?? '') === 'newsletter' || str_starts_with((string)($row['preset'] ?? $c->req->q('preset', '')), 'catcher');
        $preset = (string)($row['preset'] ?? $c->req->q('preset', $catcher ? 'catcher' : 'contact'));
        $presets = $catcher ? self::CATCHER_PRESETS : self::PRESETS;
        $row += ['preset' => isset($presets[$preset]) ? $preset : array_key_first($presets), 'target' => $catcher ? 'newsletter' : ($preset === 'contact' ? 'lead' : 'store'),
            'name' => $catcher ? 'Newsletter-Anmeldung' : ''];
        return $c->render('marketing/forms/new', ['title' => $catcher ? 'Neuer Mail-Catcher' : 'Neues Formular', 'row' => $row, 'error' => $error, 'catcher' => $catcher,
            'presets' => $presets, 'targets' => array_diff_key(FormDesigner::TARGETS, $catcher ? [] : ['newsletter' => 1])], $error ? 422 : 200);
    }

    public function store(Ctx $c): Response
    {
        return Support::form($c, function () use ($c) {
            $db = $c->db();
            $tid = $c->tenantId();
            Support::required($c->req->input('name'), 'Name');
            $preset = $c->req->input('preset', 'contact');
            $catcher = isset(self::CATCHER_PRESETS[$preset]);
            if (!$catcher && !isset(self::PRESETS[$preset])) {
                throw new HttpException(422, 'Bitte eine Vorlage wählen.');
            }
            $target = $catcher ? 'newsletter' : $c->req->input('target');
            if (!isset(FormDesigner::TARGETS[$target])) {
                throw new HttpException(422, 'Bitte wählen Sie, was mit den Eingängen geschieht.');
            }
            $starter = FormDesigner::starterFields($preset);
            if (in_array($target, ['lead', 'case'], true) && !FormDesigner::mapped($starter, 'email')) {
                $starter = array_merge([['id' => null, 'type' => 'email', 'field_key' => '', 'label' => 'E-Mail-Adresse', 'help' => null, 'required' => 1, 'options' => [], 'points' => 0, 'maps_to' => 'email']], $starter);
            }
            $tenant = (string)$c->tenant['name'];
            $now = utc_now();
            $mode = $preset === 'survey' ? 'survey' : ($preset === 'test' ? 'test' : 'form');
            $id = $db->insert('web_forms', ['tenant_id' => $tid, 'name' => mb_substr($c->req->input('name'), 0, 120), 'public_token' => bin2hex(random_bytes(16)),
                'target' => $target, 'mode' => $mode, 'show_score' => (int)($mode === 'test'), 'double_opt_in' => (int)in_array($target, ['lead', 'newsletter'], true),
                'is_active' => 1, 'topic_choice' => 'confirm',
                'consent_text' => $target === 'newsletter'
                    ? "Ja, ich möchte den Newsletter von $tenant per E-Mail erhalten. Die Einwilligung kann ich jederzeit über den Abmeldelink widerrufen."
                    : "Ich willige ein, dass mich $tenant per E-Mail zu Angeboten informiert. Die Einwilligung kann ich jederzeit widerrufen.",
                'intro' => $target === 'newsletter' ? 'Melden Sie sich für unseren Newsletter an. Sie erhalten eine E-Mail mit einem Bestätigungslink – erst danach sind Sie angemeldet.' : null,
                'submit_label' => $target === 'newsletter' ? 'Anmelden' : null,
                'success_text' => in_array($target, ['lead', 'newsletter'], true) ? 'Vielen Dank! Bitte bestätigen Sie Ihre Anmeldung über den Link in der E-Mail, die wir Ihnen gerade gesendet haben.'
                    : 'Vielen Dank! Ihre Angaben sind eingegangen.',
                'confirm_text' => $target === 'newsletter' ? 'Welche Themen interessieren Sie? Sie können Ihre Auswahl mit jedem Newsletter über den Abmeldelink ändern.' : null,
                'created_at' => $now, 'updated_at' => $now]);
            // Optional gleich mitgegebene Einstellungen (Kampagne, Bereich, Texte)
            $extra = [];
            foreach (['campaign_id' => 'campaigns', 'area_id' => 'areas'] as $col => $table) {
                $ref = (int)$c->req->input($col) ?: null;
                if ($ref && !$db->value("SELECT 1 FROM $table WHERE tenant_id = ? AND id = ?", [$tid, $ref])) {
                    throw new HttpException(422, 'Unbekannte Zuordnung.');
                }
                if ($ref) {
                    $extra[$col] = $ref;
                }
            }
            foreach (['consent_text' => 500, 'success_text' => 500] as $col => $max) {
                if ($c->req->input($col) !== '') {
                    $extra[$col] = mb_substr($c->req->input($col), 0, $max);
                }
            }
            if ($extra) {
                $db->update('web_forms', $extra, 'tenant_id = ? AND id = ?', [$tid, $id]);
            }
            $form = $db->one('SELECT * FROM web_forms WHERE tenant_id = ? AND id = ?', [$tid, $id]);
            FormDesigner::save($db, $form, $starter);
            if ($catcher) {
                // Standard: allgemeiner Newsletter, vorausgewählt; fehlt er, wird er angelegt
                $list = $db->value("SELECT id FROM mailing_lists WHERE tenant_id = ? AND deleted_at IS NULL AND name = 'Allgemeiner Newsletter'", [$tid]);
                if (!$list) {
                    $list = $db->insert('mailing_lists', ['tenant_id' => $tid, 'name' => 'Allgemeiner Newsletter', 'public_name' => 'Allgemeiner Newsletter',
                        'description' => 'Angelegt mit dem ersten Mail-Catcher', 'created_by_user_id' => $c->userId(), 'created_at' => $now, 'updated_at' => $now]);
                }
                $db->insert('web_form_lists', ['tenant_id' => $tid, 'form_id' => $id, 'list_id' => (int)$list, 'preselected' => 1, 'position' => 0]);
            }
            Support::audit($c, 'web_form.created', 'web_form', $id);
            $c->flash('success', $catcher ? 'Mail-Catcher angelegt. Passen Sie Felder, Hinweistext und Themen an und binden Sie ihn auf Ihrer Website ein.' : 'Formular angelegt. Gestalten Sie jetzt die Felder.');
            return $c->redirect($c->t("/forms/$id"));
        }, fn($err) => $this->create($c, $c->req->post, $err));
    }

    /** Designer-Seite: Einstellungen, Felder, Vorschau. */
    public function edit(Ctx $c, ?array $override = null, ?string $error = null, ?array $fieldsOverride = null): Response
    {
        $form = $this->find($c);
        $db = $c->db();
        $tid = $c->tenantId();
        $fields = $fieldsOverride ?? FormDesigner::fields($db, $form);
        $offered = [];
        foreach ($db->all('SELECT list_id, preselected FROM web_form_lists WHERE tenant_id = ? AND form_id = ?', [$tid, $form['id']]) as $l) {
            $offered[(int)$l['list_id']] = (int)$l['preselected'];
        }
        $warnings = [];
        if (in_array($form['target'], ['lead', 'case', 'newsletter'], true) && !FormDesigner::mapped($fields, 'email')) {
            $warnings[] = 'Es fehlt ein Feld mit der Zuordnung „E-Mail“. Ohne E-Mail-Adresse kann niemand das Formular absenden.';
        }
        if ($form['target'] === 'newsletter' && !$offered) {
            $warnings[] = 'Es ist keine Newsletter-Kategorie ausgewählt. Wählen Sie unter „Einstellungen“ mindestens einen Verteiler.';
        }
        return $c->render('marketing/forms/form', [
            'title' => $form['name'], 'form' => $form, 'row' => ($override ?? []) + $form, 'error' => $error, 'fields' => $fields, 'warnings' => $warnings,
            'designed' => FormDesigner::hasDesign($db, $form), 'offered' => $offered,
            'lists' => $db->all('SELECT id, name, public_name FROM mailing_lists WHERE tenant_id = ? AND deleted_at IS NULL ORDER BY name', [$tid]),
            'campaigns' => array_column($db->all("SELECT id, name FROM campaigns WHERE tenant_id = ? AND deleted_at IS NULL AND status IN ('planned','active','paused') ORDER BY name", [$tid]), 'name', 'id'),
            'areas' => array_column($db->all('SELECT id, name FROM areas WHERE tenant_id = ? ORDER BY position', [$tid]), 'name', 'id'),
            'answered' => array_flip(array_map('intval', array_column($db->all('SELECT DISTINCT a.field_id FROM form_answers a JOIN form_fields f ON f.tenant_id = a.tenant_id AND f.id = a.field_id
                WHERE a.tenant_id = ? AND f.form_id = ?', [$tid, $form['id']]), 'field_id'))),
            'base' => rtrim($c->app->cfg['url'], '/'),
        ], $error ? 422 : 200);
    }

    /** Einstellungen speichern (Name, Ziel, Texte, Kategorien). */
    public function update(Ctx $c): Response
    {
        $form = $this->find($c);
        return Support::form($c, function () use ($c, $form) {
            $data = $this->input($c, $form);
            $lists = $data['_lists'];
            unset($data['_lists']);
            $db = $c->db();
            if (in_array($data['target'], ['lead', 'case', 'newsletter'], true) && !FormDesigner::mapped(FormDesigner::fields($db, $form), 'email')) {
                throw new HttpException(422, 'Für dieses Ziel braucht das Formular ein Feld mit der Zuordnung „E-Mail“. Fügen Sie es unten im Designer hinzu (Feldtyp E-Mail).');
            }
            $ok = $db->tx(function () use ($c, $db, $form, $data, $lists) {
                if (!Support::updateVersioned($c, 'web_forms', $form, $data)) {
                    return false;
                }
                if ($lists !== null) {
                    $db->run('DELETE FROM web_form_lists WHERE tenant_id = ? AND form_id = ?', [$c->tenantId(), $form['id']]);
                    $pos = 0;
                    foreach ($lists as $lid => $pre) {
                        $db->insert('web_form_lists', ['tenant_id' => $c->tenantId(), 'form_id' => (int)$form['id'], 'list_id' => $lid, 'preselected' => $pre, 'position' => $pos++]);
                    }
                }
                return true;
            });
            if (!$ok) {
                return $this->edit($c, $c->req->post, 'Das Formular wurde zwischenzeitlich geändert. Bitte prüfen und erneut speichern.');
            }
            Support::audit($c, 'web_form.updated', 'web_form', (int)$form['id']);
            $c->flash('success', 'Einstellungen gespeichert.');
            return $c->redirect($c->t('/forms/' . $form['id']));
        }, fn($err) => $this->edit($c, $c->req->post, $err));
    }

    /** Designer: Felder speichern, hinzufügen, verschieben, entfernen (ohne JavaScript bedienbar). */
    public function fields(Ctx $c): Response
    {
        $form = $this->find($c);
        $posted = is_array($c->req->post['fields'] ?? null) ? $c->req->post['fields'] : [];
        $op = (string)($c->req->post['op'] ?? 'save');
        if ($op === 'add') {
            $op = 'add:' . (string)($c->req->post['new_type'] ?? '');
        }
        try {
            $db = $c->db();
            $focus = $db->tx(function () use ($c, $db, $form, $posted, $op) {
                // optimistische Sperre über die Formularversion
                if ($db->run('UPDATE web_forms SET version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ? AND version = ?',
                    [utc_now(), $c->tenantId(), $form['id'], (int)$c->req->input('version', '0')])->rowCount() !== 1) {
                    throw new HttpException(409, 'Konflikt');
                }
                $focus = FormDesigner::apply($db, $form, $posted, $op);
                if (in_array($form['target'], ['lead', 'case', 'newsletter'], true) && !FormDesigner::mapped(FormDesigner::fields($db, $form), 'email')) {
                    throw new HttpException(422, 'Dieses Formular braucht ein Feld mit der Zuordnung „E-Mail“ – sonst kann niemand es absenden. Ordnen Sie einem Feld „E-Mail“ zu.');
                }
                return $focus;
            });
        } catch (HttpException $e) {
            if ($e->status === 409) {
                return $this->edit($c, null, 'Das Formular wurde zwischenzeitlich geändert. Bitte prüfen Sie die Felder und speichern Sie erneut.');
            }
            if ($e->status !== 422) {
                throw $e;
            }
            return $this->edit($c, null, $e->getMessage(), $this->echoFields($posted));
        }
        Support::audit($c, 'web_form.fields_saved', 'web_form', (int)$form['id'], ['op' => substr($op, 0, 20)]);
        if (str_starts_with($op, 'save')) {
            $c->flash('success', 'Felder gespeichert.');
        }
        return $c->redirect($c->t('/forms/' . $form['id']) . ($focus !== null ? '#feld-' . $focus : '#designer'));
    }

    /** Fehlerfall: übermittelte Felder unverändert wieder anzeigen. */
    private function echoFields(array $posted): array
    {
        $out = [];
        foreach ($posted as $p) {
            if (!is_array($p) || (!FormDesigner::isInput((string)($p['type'] ?? '')) && !isset(FormDesigner::LAYOUT[(string)($p['type'] ?? '')]))) {
                continue;
            }
            $type = (string)$p['type'];
            $out[] = ['id' => (int)($p['id'] ?? 0) ?: null, 'type' => $type, 'field_key' => '', 'label' => (string)($p['label'] ?? ''), 'help' => (string)($p['help'] ?? ''),
                'required' => (int)!empty($p['required']), 'points' => (int)($p['points'] ?? 0), 'maps_to' => (string)($p['maps_to'] ?? '') ?: null,
                'options' => $type === 'rating' ? [['label' => (string)($p['options'] ?? '5'), 'correct' => false]] : FormDesigner::parseOptions((string)($p['options'] ?? ''))];
        }
        return $out;
    }

    /** Formular kopieren (z. B. für einen neuen Anlass): Einstellungen und Felder, ohne Eingänge; die Kopie ist inaktiv. */
    public function copy(Ctx $c): Response
    {
        $form = $this->find($c);
        $db = $c->db();
        $tid = $c->tenantId();
        $now = utc_now();
        $data = array_diff_key($form, array_flip(['id', 'public_token', 'created_at', 'updated_at', 'version']));
        $id = $db->insert('web_forms', ['name' => mb_substr('Kopie von ' . $form['name'], 0, 120), 'public_token' => bin2hex(random_bytes(16)), 'is_active' => 0,
            'created_at' => $now, 'updated_at' => $now] + $data);
        $copy = $db->one('SELECT * FROM web_forms WHERE tenant_id = ? AND id = ?', [$tid, $id]);
        $fields = array_map(fn($f) => ['id' => null] + $f, FormDesigner::fields($db, $form, !FormDesigner::hasDesign($db, $form)));
        if ($fields) {
            FormDesigner::save($db, $copy, $fields);
        }
        foreach ($db->all('SELECT list_id, preselected, position FROM web_form_lists WHERE tenant_id = ? AND form_id = ?', [$tid, $form['id']]) as $l) {
            $db->insert('web_form_lists', ['tenant_id' => $tid, 'form_id' => $id] + $l);
        }
        Support::audit($c, 'web_form.copied', 'web_form', $id, ['from' => (int)$form['id']]);
        $c->flash('success', 'Kopie angelegt (inaktiv). Passen Sie sie an und aktivieren Sie sie in den Einstellungen.');
        return $c->redirect($c->t("/forms/$id"));
    }

    /** Vorschau des öffentlichen Formulars (auch inaktiv) – Absenden gesperrt. */
    public function preview(Ctx $c): Response
    {
        $form = $this->find($c);
        $fields = FormDesigner::fields($c->db(), $form);
        $r = $c->render('public/form', ['title' => $form['name'], 'f' => $form + ['tenant_name' => $c->tenant['name']], 'fields' => $fields, 'embed' => true, 'preview' => true,
            'lists' => Forms::offeredLists($c->db(), $form), 'error' => null, 'old' => [], 'done' => null, 'result' => null], 200, 'layout-embed');
        $r->headers['Content-Security-Policy'] = "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; form-action 'none'; frame-ancestors 'self'; base-uri 'none'; object-src 'none'";
        return $r;
    }

    /** Ergebnisse: Auswertung je Feld und Liste der Eingänge. */
    public function results(Ctx $c): Response
    {
        $form = $this->find($c);
        $db = $c->db();
        $fields = $this->resultFields($c, $form);
        $subs = $db->all('SELECT * FROM form_submissions WHERE tenant_id = ? AND form_id = ? ORDER BY id DESC LIMIT 200', [$c->tenantId(), $form['id']]);
        $total = (int)$db->value('SELECT COUNT(*) FROM form_submissions WHERE tenant_id = ? AND form_id = ?', [$c->tenantId(), $form['id']]);
        $avg = $db->one('SELECT AVG(score) AS s, AVG(max_score) AS m FROM form_submissions WHERE tenant_id = ? AND form_id = ? AND score IS NOT NULL', [$c->tenantId(), $form['id']]);
        return $c->render('marketing/forms/results', ['title' => 'Ergebnisse', 'form' => $form, 'fields' => $fields, 'stats' => FormDesigner::stats($db, $form, $fields),
            'subs' => $subs, 'total' => $total, 'avg' => $avg, 'answers' => $this->answers($c, $subs, $fields)]);
    }

    /** CSV-Export der Eingänge (eine Spalte je Feld), Formelschutz, protokolliert. */
    public function export(Ctx $c): Response
    {
        $form = $this->find($c);
        $db = $c->db();
        $fields = array_values(array_filter($this->resultFields($c, $form), fn($f) => FormDesigner::isInput($f['type'])));
        $subs = $db->all('SELECT * FROM form_submissions WHERE tenant_id = ? AND form_id = ? ORDER BY id LIMIT 50000', [$c->tenantId(), $form['id']]);
        $answers = $this->answers($c, $subs, $fields);
        $out = fopen('php://temp', 'w+');
        fwrite($out, "\xEF\xBB\xBF");
        $head = ['Nr.', 'Eingang (' . $c->tz() . ')', 'Bestätigt'];
        foreach ($fields as $f) {
            $head[] = $f['label'] . ($f['deleted_at'] ?? null ? ' (entfernt)' : '');
        }
        if ($form['mode'] === 'test') {
            array_push($head, 'Punkte', 'Höchstpunktzahl');
        }
        if ($form['target'] === 'newsletter') {
            $head[] = 'Themen';
        }
        fputcsv($out, array_map('csv_safe', $head), ';', '"', '');
        $listNames = array_column($db->all('SELECT id, name FROM mailing_lists WHERE tenant_id = ?', [$c->tenantId()]), 'name', 'id');
        foreach ($subs as $s) {
            $row = [$s['id'], fmt_dt($s['created_at'], $c->tz()), $s['confirmed_at'] ? fmt_dt($s['confirmed_at'], $c->tz()) : ''];
            foreach ($fields as $f) {
                $row[] = str_replace("\n", ', ', (string)($answers[(int)$s['id']][$f['field_key']] ?? ''));
            }
            if ($form['mode'] === 'test') {
                array_push($row, $s['score'], $s['max_score']);
            }
            if ($form['target'] === 'newsletter') {
                $row[] = implode(', ', array_map(fn($id) => $listNames[$id] ?? '', json_decode((string)$s['topics'], true) ?: []));
            }
            fputcsv($out, array_map('csv_safe', $row), ';', '"', '');
        }
        rewind($out);
        Support::audit($c, 'web_form.export', 'web_form', (int)$form['id'], ['rows' => count($subs)]);
        return new Response((string)stream_get_contents($out), 200, ['Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="crmini-formular-' . (int)$form['id'] . '-' . gmdate('Y-m-d') . '.csv"']);
    }

    /** Felder für die Auswertung: aktuelle und entfernte mit Antworten (Ergebnisse bleiben erhalten). */
    private function resultFields(Ctx $c, array $form): array
    {
        $db = $c->db();
        if (!FormDesigner::hasDesign($db, $form)) {
            return FormDesigner::defaultFields();
        }
        $rows = $db->all('SELECT * FROM form_fields WHERE tenant_id = ? AND form_id = ? AND (deleted_at IS NULL OR id IN (SELECT field_id FROM form_answers WHERE tenant_id = ?))
            ORDER BY deleted_at IS NOT NULL, position, id', [$c->tenantId(), $form['id'], $c->tenantId()]);
        foreach ($rows as &$r) {
            $r['options'] = FormDesigner::decodeOptions($r['options']);
        }
        return $rows;
    }

    /** Antworten je Eingang: aus form_answers, für ältere Eingänge aus den gespeicherten Formulardaten. */
    private function answers(Ctx $c, array $subs, array $fields): array
    {
        $out = [];
        $byId = [];
        foreach ($fields as $f) {
            if ($f['id']) {
                $byId[(int)$f['id']] = $f['field_key'];
            }
        }
        foreach (array_chunk(array_map('intval', array_column($subs, 'id')), 500) as $chunk) {
            foreach ($c->db()->all('SELECT submission_id, field_id, value FROM form_answers WHERE tenant_id = ? AND submission_id IN (' . \App\Core\Db::placeholders(count($chunk)) . ')',
                [$c->tenantId(), ...$chunk]) as $a) {
                if (isset($byId[(int)$a['field_id']])) {
                    $out[(int)$a['submission_id']][$byId[(int)$a['field_id']]] = $a['value'];
                }
            }
        }
        foreach ($subs as $s) {
            if (isset($out[(int)$s['id']])) {
                continue;
            }
            $d = json_decode((string)$s['data'], true) ?: [];
            foreach ($fields as $f) {
                $v = $d['fields'][$f['field_key']] ?? $d[$f['field_key']] ?? null;
                if ($v !== null && $v !== '') {
                    $out[(int)$s['id']][$f['field_key']] = is_array($v) ? implode("\n", $v) : (string)$v;
                }
            }
        }
        return $out;
    }

    /** Einbindung auf der eigenen Website: Variante und Breite wählen, HTML kopieren (E-032). Nur Lesen – GET. */
    public function embed(Ctx $c): Response
    {
        $row = $this->find($c);
        $o = $this->embedOptions($c);
        $code = $this->code($c, $row, $o);
        return $c->render('marketing/forms/embed', ['title' => 'Auf Website einbinden', 'row' => $row, 'code' => $code, 'variants' => Forms::EMBED_VARIANTS,
            'paged' => count(FormDesigner::pages(FormDesigner::fields($c->db(), $row))) > 1] + $o);
    }

    /** Vorschau des erzeugten HTML als eigenes Dokument (nur für den Vorschaurahmen; Absenden per CSP und sandbox gesperrt). */
    public function embedPreview(Ctx $c): Response
    {
        $row = $this->find($c);
        $o = $this->embedOptions($c);
        $code = $this->code($c, $row, $o);
        $html = '<!doctype html><html lang="de"><head><meta charset="utf-8"><title>Vorschau</title></head><body style="margin:16px;font-family:system-ui,sans-serif;background:#fff">'
            . $code . '</body></html>';
        return new Response($html, 200, ['Content-Type' => 'text/html; charset=utf-8',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; frame-src 'self'; form-action 'none'; frame-ancestors 'self'; base-uri 'none'"]);
    }

    private function code(Ctx $c, array $row, array $o): string
    {
        return Forms::embedCode($row, (string)$c->app->cfg['url'], $o['variant'], $o['width'], $o['height'], FormDesigner::fields($c->db(), $row), Forms::offeredLists($c->db(), $row));
    }

    /** @return array{variant: string, width: string, height: int} */
    private function embedOptions(Ctx $c): array
    {
        $v = $c->req->q('variant', 'plain');
        return ['variant' => isset(Forms::EMBED_VARIANTS[$v]) ? $v : 'plain', 'width' => Forms::embedWidth($c->req->q('width', '100%')),
            'height' => Forms::embedHeight($c->req->q('height', '720'))];
    }

    private function find(Ctx $c): array
    {
        return $c->db()->one('SELECT * FROM web_forms WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $c->id()]) ?? throw new HttpException(404, 'Formular nicht gefunden.');
    }

    private function input(Ctx $c, array $form): array
    {
        Support::required($c->req->input('name'), 'Name');
        $target = $c->req->input('target', (string)$form['target']);
        if (!isset(FormDesigner::TARGETS[$target])) {
            throw new HttpException(422, 'Unbekanntes Ziel.');
        }
        // Mail-Catcher bleibt Mail-Catcher (eigener Bereich im Newsletter); andere Formulare werden nicht zum Mail-Catcher
        if (($form['target'] === 'newsletter') !== ($target === 'newsletter')) {
            $target = (string)$form['target'];
        }
        $consent = $c->req->input('consent_text');
        if (in_array($target, ['lead', 'newsletter'], true)) {
            Support::required($consent, 'Einwilligungstext');
        }
        $tid = $c->tenantId();
        $camp = (int)$c->req->input('campaign_id') ?: null;
        if ($camp && !$c->db()->value('SELECT 1 FROM campaigns WHERE tenant_id = ? AND id = ?', [$tid, $camp])) {
            throw new HttpException(422, 'Unbekannte Kampagne.');
        }
        $area = (int)$c->req->input('area_id') ?: null;
        if ($area && !$c->db()->value('SELECT 1 FROM areas WHERE tenant_id = ? AND id = ?', [$tid, $area])) {
            throw new HttpException(422, 'Unbekannter Bereich.');
        }
        $mode = $c->req->input('mode', 'form');
        $lists = null;
        if ($target === 'newsletter') {
            $lists = [];
            $pre = array_flip($c->req->inputIds('preselected'));
            foreach ($c->req->inputIds('lists') as $lid) {
                if (!$c->db()->value('SELECT 1 FROM mailing_lists WHERE tenant_id = ? AND id = ? AND deleted_at IS NULL', [$tid, $lid])) {
                    throw new HttpException(422, 'Unbekannter Verteiler.');
                }
                $lists[$lid] = (int)isset($pre[$lid]);
            }
            if (!$lists) {
                throw new HttpException(422, 'Bitte wählen Sie mindestens eine Newsletter-Kategorie (Verteiler).');
            }
            if (!array_filter($lists)) {
                $lists[array_key_first($lists)] = 1;   // mindestens eine Kategorie ist Standard
            }
        }
        $choice = $c->req->input('topic_choice', 'confirm');
        return ['name' => mb_substr($c->req->input('name'), 0, 120), 'target' => $target, 'campaign_id' => $camp, 'area_id' => $area,
            'mode' => isset(FormDesigner::MODES[$mode]) && $target !== 'newsletter' ? $mode : 'form',
            'show_score' => (int)(!empty($c->req->post['show_score']) && $mode === 'test'),
            'double_opt_in' => in_array($target, ['lead', 'newsletter'], true) ? 1 : (int)!empty($c->req->post['double_opt_in']),
            'is_active' => (int)!empty($c->req->post['is_active']),
            'consent_text' => mb_substr($consent ?: '–', 0, 500), 'success_text' => Support::str($c, 'success_text', 500),
            'intro' => Support::str($c, 'intro', 4000), 'submit_label' => Support::str($c, 'submit_label', 60),
            'topic_choice' => isset(FormDesigner::TOPIC_CHOICE[$choice]) ? $choice : 'confirm', 'confirm_text' => Support::str($c, 'confirm_text', 500),
            '_lists' => $lists];
    }
}
