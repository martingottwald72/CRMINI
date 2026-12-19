<?php
declare(strict_types=1);

namespace App\Marketing;

use App\Core\Db;
use App\Core\HttpException;
use App\Service\Cases;
use App\Workflow\Events;

/**
 * Öffentliche Webformulare (Web-to-Lead / Kontaktformular).
 * Lead-Formulare mit Double-Opt-In: erst der Klick auf den Bestätigungslink legt den Lead an und setzt die Einwilligung.
 */
final class Forms
{
    public const FIELDS = ['name' => 'Name', 'email' => 'E-Mail', 'company' => 'Firma', 'phone' => 'Telefon', 'message' => 'Nachricht'];

    /**
     * Eingang eines öffentlichen Formulars (Standardfelder oder Felder aus dem Designer, E-042).
     * @param callable(int):void|null $sendNow versendet eine eingereihte Transaktionsmail sofort (Opt-In-Bestätigung), statt auf den Cronjob zu warten
     * @param array|null $result erhält Punktzahl und Höchstpunktzahl (Test)
     * @return string Ergebnis: confirm_sent | created | case_created | stored
     */
    public static function submit(Db $db, array $form, array $in, ?callable $sendNow = null, ?array &$result = null): string
    {
        $tid = (int)$form['tenant_id'];
        $target = (string)$form['target'];
        $fields = FormDesigner::fields($db, $form);
        $col = FormDesigner::collect($fields, $in, ($form['mode'] ?? 'form') === 'test');
        $m = $col['mapped'];
        $email = mb_strtolower(trim((string)($m['email'] ?? '')));
        if (in_array($target, ['lead', 'case', 'newsletter'], true)) {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new HttpException(422, $target === 'lead' && FormDesigner::mapped($fields, 'name') ? 'Bitte Name und eine gültige E-Mail-Adresse angeben.' : 'Bitte geben Sie eine gültige E-Mail-Adresse an.');
            }
        }
        $consent = !empty($in['consent']);
        if (in_array($target, ['lead', 'newsletter'], true) && !$consent) {
            throw new HttpException(422, 'Bitte bestätigen Sie die Einwilligung.');
        }
        $topics = [];
        if ($target === 'newsletter') {
            $offered = self::offeredLists($db, $form);
            if (!$offered) {
                throw new HttpException(422, 'Diese Anmeldung ist noch nicht eingerichtet.');
            }
            $choice = $form['topic_choice'] ?? 'confirm';
            if ($choice === 'form' && count($offered) > 1) {
                $picked = array_map('intval', is_array($in['topics'] ?? null) ? $in['topics'] : []);
                $topics = array_values(array_intersect(array_column($offered, 'list_id'), $picked));
                if (!$topics) {
                    throw new HttpException(422, 'Bitte wählen Sie mindestens ein Thema.');
                }
            } elseif ($choice === 'fixed' || count($offered) === 1) {
                $topics = array_column($offered, 'list_id');
            } else {
                $topics = array_column(array_filter($offered, fn($l) => (int)$l['preselected']), 'list_id') ?: [(int)$offered[0]['list_id']];
            }
            $topics = array_map('intval', $topics);
        }
        $name = trim((string)($m['name'] ?? ''));
        $data = ['name' => mb_substr($name, 0, 190), 'email' => $email, 'company' => mb_substr((string)($m['company'] ?? ''), 0, 190),
            'phone' => mb_substr((string)($m['phone'] ?? ''), 0, 60), 'message' => mb_substr((string)($m['message'] ?? ''), 0, 4000),
            'first_name' => mb_substr((string)($m['first_name'] ?? ''), 0, 120), 'last_name' => mb_substr((string)($m['last_name'] ?? ''), 0, 120)];
        $extra = FormDesigner::summary($fields, $col['values']);
        if ($extra !== '') {
            $data['extra'] = mb_substr($extra, 0, 8000);
        }
        $now = utc_now();
        $token = random_token();
        $doi = $target === 'newsletter' || ($target === 'lead' && $form['double_opt_in']);
        $json = ['consent' => $consent, 'fields' => $col['values']] + $data;
        $subId = $db->insert('form_submissions', ['tenant_id' => $tid, 'form_id' => (int)$form['id'], 'data' => json_encode($json, JSON_UNESCAPED_UNICODE),
            'email' => $email !== '' ? $email : null, 'confirm_token_hash' => $doi ? hash('sha256', $token) : null, 'created_at' => $now,
            'score' => $col['score'], 'max_score' => $col['max'], 'topics' => $topics ? json_encode($topics) : null]);
        FormDesigner::storeAnswers($db, $tid, $subId, $fields, $col);
        $result = ['score' => $col['score'], 'max' => $col['max']];
        if ($target === 'store') {
            $db->run('UPDATE form_submissions SET confirmed_at = ? WHERE tenant_id = ? AND id = ?', [$now, $tid, $subId]);
            return 'stored';
        }
        if ($target === 'case') {
            $desc = trim($data['message'] . ($extra !== '' ? "\n\n" . $extra : ''));
            $caseId = Cases::create($db, $tid, null, ['subject' => mb_substr($data['message'] !== '' ? (string)strtok($data['message'], "\n") : 'Kontaktanfrage', 0, 120),
                'description' => $desc, 'channel' => 'web', 'requester_email' => $data['email'], 'requester_name' => $data['name'] !== '' ? $data['name'] : $data['email'],
                'area_id' => $form['area_id'] ? (int)$form['area_id'] : null]);
            $db->run('UPDATE form_submissions SET case_id = ?, confirmed_at = ? WHERE tenant_id = ? AND id = ?', [$caseId, $now, $tid, $subId]);
            return 'case_created';
        }
        if ($doi) {
            $tenant = (string)$db->value('SELECT name FROM tenants WHERE id = ?', [$tid]);
            $hello = $data['name'] !== '' ? "Guten Tag {$data['name']}," : 'Guten Tag,';
            $mail = $target === 'newsletter'
                ? ['subject' => 'Bitte bestätigen Sie Ihre Newsletter-Anmeldung', 'body' => "$hello\n\nSie haben sich für den Newsletter von $tenant angemeldet. "
                    . "Bitte bestätigen Sie Ihre Anmeldung mit einem Klick:\n{{base}}/f/confirm/$token\n\nErst nach Ihrer Bestätigung erhalten Sie den Newsletter. "
                    . "Wenn Sie sich nicht angemeldet haben, ignorieren Sie diese Nachricht einfach – dann passiert nichts."]
                : ['subject' => 'Bitte bestätigen Sie Ihre Anmeldung', 'body' => "$hello\n\nbitte bestätigen Sie Ihre Anfrage und Ihre Einwilligung mit einem Klick:\n{{base}}/f/confirm/$token\n\n"
                    . 'Wenn Sie diese Anfrage nicht gestellt haben, ignorieren Sie diese Nachricht einfach.'];
            Messages::queue($db, $tid, ['to_email' => $data['email'], 'channel' => 'marketing'] + $mail, false, [], $msgId);
            if ($sendNow !== null && $msgId) {
                $sendNow($msgId);
            }
            return 'confirm_sent';
        }
        self::createLead($db, $form, $subId, $data, $consent);
        return 'created';
    }

    /**
     * Angebotene Newsletter-Kategorien eines Mail-Catchers (ohne gelöschte Verteiler).
     * @return list<array{list_id:int, preselected:int, name:string, description:?string}>
     */
    public static function offeredLists(Db $db, array $form): array
    {
        return $db->all('SELECT w.list_id, w.preselected, COALESCE(NULLIF(l.public_name, \'\'), l.name) AS name, l.public_description AS description
            FROM web_form_lists w JOIN mailing_lists l ON l.tenant_id = w.tenant_id AND l.id = w.list_id AND l.deleted_at IS NULL
            WHERE w.tenant_id = ? AND w.form_id = ? ORDER BY w.position, l.name', [$form['tenant_id'], $form['id']]);
    }

    public const EMBED_VARIANTS = ['plain' => 'Reines HTML ohne Gestaltung', 'styled' => 'HTML mit schlichter Gestaltung', 'iframe' => 'Eingebettetes Fenster (iframe, CRMini-Gestaltung)'];

    /** Breite für die Einbindung: Zahl mit px, %, rem oder em; Zahl ohne Einheit gilt als px. Ungültig oder leer → 100 %. */
    public static function embedWidth(string $w): string
    {
        $w = strtolower(str_replace(' ', '', trim($w)));
        if (!preg_match('/^(\d{1,4})(px|%|rem|em)?$/', $w, $m) || (int)$m[1] === 0) {
            return '100%';
        }
        $unit = $m[2] ?? '';
        $n = (int)$m[1];
        return $unit === '%' ? min($n, 100) . '%' : $n . ($unit ?: 'px');
    }

    /** Höhe des iframes in px (200–3000, Standard 720). */
    public static function embedHeight(string $h): int
    {
        $n = (int)preg_replace('/\D/', '', $h);
        return $n >= 200 && $n <= 3000 ? $n : 720;
    }

    /**
     * HTML zum Kopieren auf eine fremde Website (E-032). Alle Werte escaped; keine Skripte.
     * plain: ohne jede Gestaltung (übernimmt das Aussehen der Website), styled: schlichte Inline-Stile, iframe: CRMini-Seite im Rahmen.
     * Ohne Skript gibt es keine Seiten: Seitenumbrüche erscheinen als Zwischenüberschrift (blättern nur im iframe).
     * @param array|null $fields Felder aus dem Designer (null: Standardfelder)
     * @param array $lists angebotene Kategorien (Mail-Catcher mit Themenwahl im Formular)
     */
    public static function embedCode(array $form, string $base, string $variant, string $width, int $height = 720, ?array $fields = null, array $lists = []): string
    {
        $h = fn(string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $url = rtrim($base, '/') . '/f/' . $form['public_token'];
        $width = self::embedWidth($width);
        if ($variant === 'iframe') {
            return '<iframe src="' . $h($url . '?embed=1') . '" title="' . $h((string)$form['name']) . '" loading="lazy" style="width:100%;max-width:' . $width
                . ';height:' . $height . 'px;border:0"></iframe>';
        }
        $fields ??= FormDesigner::defaultFields();
        $styled = $variant === 'styled';
        $st = fn(string $css) => $styled ? ' style="' . $css . '"' : '';
        $input = 'display:block;width:100%;box-sizing:border-box;padding:8px 10px;margin-top:4px;border:1px solid #b8c0cc;border-radius:6px;font:inherit';
        $p = fn(string $inner) => '  <p' . $st('margin:0 0 14px') . '>' . $inner . "</p>\n";
        $out = '<form action="' . $h($url) . '" method="post" accept-charset="UTF-8" style="max-width:' . $width . ($styled ? ';font-family:inherit' : '') . "\">\n";
        if (trim((string)($form['intro'] ?? '')) !== '') {
            $out .= $p(nl2br($h(trim((string)$form['intro'])), false));
        }
        foreach ($fields as $f) {
            $key = (string)$f['field_key'];
            $id = 'crmini-' . $key;
            $label = $h((string)$f['label']);
            $req = (int)$f['required'] ? ' required' : '';
            $star = (int)$f['required'] ? ' *' : '';
            $help = trim((string)($f['help'] ?? '')) !== '' ? '<br><small>' . $h(trim((string)$f['help'])) . '</small>' : '';
            $lab = '<label for="' . $id . '"' . $st('display:block;font-weight:600') . '>' . $label . $star . '</label>';
            switch ($f['type']) {
                case 'page':
                case 'section':
                    $out .= ($f['type'] === 'page' ? '  <hr' . $st('margin:20px 0;border:0;border-top:1px solid #d5dae1') . ">\n" : '')
                        . ($label !== '' ? '  <h3' . $st('margin:18px 0 6px') . '>' . $label . "</h3>\n" : '')
                        . (trim((string)($f['help'] ?? '')) !== '' ? $p(nl2br($h(trim((string)$f['help'])), false)) : '');
                    break;
                case 'divider':
                    $out .= '  <hr' . $st('margin:20px 0;border:0;border-top:1px solid #d5dae1') . ">\n";
                    break;
                case 'info':
                    $out .= $p(nl2br($h(trim((string)$f['label'] . ((string)($f['help'] ?? '') !== '' ? "\n" . $f['help'] : ''))), false));
                    break;
                case 'textarea':
                    $out .= $p($lab . '<textarea id="' . $id . '" name="' . $key . '" rows="5"' . $req . $st($input) . '></textarea>' . $help);
                    break;
                case 'select':
                    $opts = '<option value="">– bitte wählen –</option>';
                    foreach ($f['options'] as $o) {
                        $opts .= '<option>' . $h($o['label']) . '</option>';
                    }
                    $out .= $p($lab . '<select id="' . $id . '" name="' . $key . '"' . $req . $st($input) . '>' . $opts . '</select>' . $help);
                    break;
                case 'radio':
                case 'checkbox':
                case 'rating':
                    $items = $f['type'] === 'rating' ? array_map(fn($n) => ['label' => (string)$n], range(1, FormDesigner::ratingMax($f))) : $f['options'];
                    $inner = '';
                    foreach ($items as $i => $o) {
                        $inner .= '<label' . $st($f['type'] === 'rating' ? 'display:inline-block;margin-right:12px' : 'display:block;margin:4px 0') . '><input type="'
                            . ($f['type'] === 'checkbox' ? 'checkbox' : 'radio') . '" name="' . $key . ($f['type'] === 'checkbox' ? '[]' : '') . '" value="' . $h($o['label']) . '"'
                            . ($f['type'] !== 'checkbox' && $i === 0 ? $req : '') . '> ' . $h($o['label']) . '</label>';
                    }
                    $out .= '  <fieldset' . $st('margin:0 0 14px;border:0;padding:0') . '><legend' . $st('font-weight:600;padding:0') . '>' . $label . $star . '</legend>' . $inner . $help . "</fieldset>\n";
                    break;
                case 'check':
                    $out .= $p('<label><input type="checkbox" name="' . $key . '" value="1"' . $req . '> ' . $label . $star . '</label>' . $help);
                    break;
                default:
                    $attr = ['email' => ' type="email" autocomplete="email"', 'phone' => ' type="tel" maxlength="60" autocomplete="tel"', 'number' => ' type="text" inputmode="decimal"',
                        'date' => ' type="date"'][$f['type']] ?? ' maxlength="190"';
                    $attr .= ['name' => ' autocomplete="name"', 'first_name' => ' autocomplete="given-name"', 'last_name' => ' autocomplete="family-name"',
                        'company' => ' autocomplete="organization"'][$f['maps_to'] ?? ''] ?? '';
                    $out .= $p($lab . '<input id="' . $id . '" name="' . $key . '"' . $attr . $req . $st($input) . '>' . $help);
            }
        }
        if ($form['target'] === 'newsletter' && ($form['topic_choice'] ?? '') === 'form' && count($lists) > 1) {
            $inner = '';
            foreach ($lists as $l) {
                $inner .= '<label' . $st('display:block;margin:4px 0') . '><input type="checkbox" name="topics[]" value="' . (int)$l['list_id'] . '"' . ((int)$l['preselected'] ? ' checked' : '') . '> '
                    . $h((string)$l['name']) . '</label>';
            }
            $out .= '  <fieldset' . $st('margin:0 0 14px;border:0;padding:0') . '><legend' . $st('font-weight:600;padding:0') . '>Themen</legend>' . $inner . "</fieldset>\n";
        }
        $out .= "  <div hidden aria-hidden=\"true\"><label>Website <input name=\"website\" tabindex=\"-1\" autocomplete=\"off\"></label></div>\n";
        if (in_array($form['target'], ['lead', 'newsletter'], true)) {
            $out .= $p('<label><input type="checkbox" name="consent" value="1" required> ' . $h((string)$form['consent_text']) . '</label>');
        }
        $label = trim((string)($form['submit_label'] ?? '')) ?: 'Absenden';
        $out .= '  <p' . $st('margin:0') . '><button type="submit"' . $st('padding:10px 18px;border:0;border-radius:6px;background:#1f5f99;color:#fff;font:inherit;font-weight:600;cursor:pointer') . '>' . $h($label) . "</button></p>\n";
        return $out . '</form>';
    }

    /** Eingang zu einem Bestätigungslink (mit Formular), oder null. */
    public static function pending(Db $db, string $token): ?array
    {
        $sub = $db->one('SELECT * FROM form_submissions WHERE confirm_token_hash = ?', [hash('sha256', $token)]);
        if (!$sub) {
            return null;
        }
        $form = $db->one("SELECT f.*, t.name AS tenant_name FROM web_forms f JOIN tenants t ON t.id = f.tenant_id AND t.status IN ('active','trial')
            WHERE f.tenant_id = ? AND f.id = ?", [$sub['tenant_id'], $sub['form_id']]);
        return $form ? ['sub' => $sub, 'form' => $form] : null;
    }

    /**
     * Bestätigungslink (Double-Opt-In). Mehrfaches Klicken ist unschädlich.
     * @param int[]|null $topics beim Mail-Catcher: auf der Bestätigungsseite gewählte Kategorien (nur aus den angebotenen)
     */
    public static function confirm(Db $db, string $token, ?array $topics = null): ?array
    {
        $p = self::pending($db, $token);
        if (!$p) {
            return null;
        }
        ['sub' => $sub, 'form' => $form] = $p;
        if (!$sub['confirmed_at']) {
            if (strtotime($sub['created_at'] . ' UTC') < time() - 14 * 86400) {
                return null; // Link nach 14 Tagen verfallen
            }
            $data = json_decode($sub['data'], true) ?: [];
            if ($form['target'] === 'newsletter') {
                $offered = array_map('intval', array_column(self::offeredLists($db, $form), 'list_id'));
                $chosen = $topics !== null ? array_values(array_intersect($offered, array_map('intval', $topics)))
                    : array_values(array_intersect($offered, array_map('intval', json_decode((string)$sub['topics'], true) ?: [])));
                if (!$chosen) {
                    throw new HttpException(422, 'Bitte wählen Sie mindestens ein Thema.');
                }
            }
            $claimed = $db->run('UPDATE form_submissions SET confirmed_at = ? WHERE id = ? AND confirmed_at IS NULL', [utc_now(), $sub['id']])->rowCount();
            if ($claimed) {
                if ($form['target'] === 'newsletter') {
                    self::subscribe($db, $form, (int)$sub['id'], $data, $chosen);
                } else {
                    self::createLead($db, $form, (int)$sub['id'], $data, !empty($data['consent']), 'Double-Opt-In bestätigt');
                }
            }
        }
        return $form;
    }

    /**
     * Bestätigte Newsletter-Anmeldung (Mail-Catcher, E-042): Kontakt finden oder anlegen, Einwilligung mit Double-Opt-In-Nachweis setzen,
     * in die gewählten Kategorien (Verteiler) aufnehmen – eine frühere Abmeldung von diesen Verteilern wird damit aufgehoben.
     * @param int[] $lists
     */
    public static function subscribe(Db $db, array $form, int $subId, array $data, array $lists): int
    {
        $tid = (int)$form['tenant_id'];
        $now = utc_now();
        $email = mb_strtolower((string)($data['email'] ?? ''));
        $contact = \App\Crm\Duplicates::contactByEmail($db, $tid, $email);
        $new = false;
        if ($contact) {
            $cid = (int)$contact['id'];
            $fill = [];
            foreach (['first_name' => 120, 'phone' => 60] as $k => $max) {
                if (($data[$k] ?? '') !== '' && (string)$contact[$k] === '') {
                    $fill[$k] = mb_substr((string)$data[$k], 0, $max);
                }
            }
            if ($fill) {
                $db->update('contacts', $fill + ['version' => (int)$contact['version'] + 1, 'updated_at' => $now], 'tenant_id = ? AND id = ?', [$tid, $cid]);
            }
        } else {
            $area = $form['area_id'] ? $db->one('SELECT * FROM areas WHERE tenant_id = ? AND id = ?', [$tid, $form['area_id']]) : null;
            $first = (string)($data['first_name'] ?? '');
            $last = (string)($data['last_name'] ?? '');
            if ($first === '' && $last === '' && ($data['name'] ?? '') !== '') {
                $parts = preg_split('/\s+/u', trim((string)$data['name'])) ?: [];
                $last = (string)array_pop($parts);
                $first = implode(' ', $parts);
            }
            $cid = $db->insert('contacts', ['tenant_id' => $tid, 'first_name' => mb_substr($first, 0, 120), 'last_name' => mb_substr($last !== '' ? $last : $email, 0, 120),
                'email' => $email, 'phone' => ($data['phone'] ?? '') !== '' ? mb_substr((string)$data['phone'], 0, 60) : null,
                'source' => mb_substr('Mail-Catcher „' . $form['name'] . '“', 0, 80), 'lifecycle_stage' => 'subscriber',
                'owner_user_id' => \App\Crm\LeadRouting::assignee($db, $tid, $area), 'team_id' => $area['default_team_id'] ?? null,
                'created_at' => $now, 'updated_at' => $now]);
            $new = true;
        }
        Consent::set($db, $tid, $cid, null, 'granted', 'Mail-Catcher „' . $form['name'] . '“ – Double-Opt-In bestätigt', null, true);
        $names = [];
        foreach ($lists as $lid) {
            $m = $db->one('SELECT id, unsubscribed_at FROM mailing_list_members WHERE tenant_id = ? AND list_id = ? AND contact_id = ?', [$tid, $lid, $cid]);
            if (!$m) {
                $db->insert('mailing_list_members', ['tenant_id' => $tid, 'list_id' => $lid, 'contact_id' => $cid, 'created_at' => $now]);
            } elseif ($m['unsubscribed_at']) {
                $db->run('UPDATE mailing_list_members SET unsubscribed_at = NULL WHERE tenant_id = ? AND id = ?', [$tid, $m['id']]);
            }
            $names[] = (string)$db->value('SELECT name FROM mailing_lists WHERE tenant_id = ? AND id = ?', [$tid, $lid]);
        }
        $db->insert('consent_log', ['tenant_id' => $tid, 'contact_id' => $cid, 'lead_id' => null, 'channel' => 'email', 'action' => 'list_optin',
            'source' => mb_substr('Newsletter-Anmeldung: ' . implode(', ', $names), 0, 120), 'actor_user_id' => null, 'created_at' => $now]);
        $db->run('UPDATE form_submissions SET contact_id = ?, topics = ? WHERE tenant_id = ? AND id = ?', [$cid, json_encode(array_values($lists)), $tid, $subId]);
        if ($form['campaign_id']) {
            Campaigns::enroll($db, $tid, (int)$form['campaign_id'], [$cid], [], 'form');
        }
        if ($new) {
            Events::emit($db, $tid, null, 'contact.created', 'contact', $cid);
        }
        Events::emit($db, $tid, null, 'newsletter.subscribed', 'contact', $cid);
        return $cid;
    }

    private static function createLead(Db $db, array $form, int $subId, array $data, bool $consent, string $how = 'Formular'): void
    {
        $tid = (int)$form['tenant_id'];
        $now = utc_now();
        $area = $form['area_id'] ? $db->one('SELECT * FROM areas WHERE tenant_id = ? AND id = ?', [$tid, $form['area_id']]) : null;
        $owner = \App\Crm\LeadRouting::assignee($db, $tid, $area);
        $source = 'Webformular „' . $form['name'] . '“ – ' . $how;
        // Dublettenprüfung: offener Lead mit derselben Adresse wird ergänzt statt neu angelegt
        $existing = \App\Crm\Duplicates::openLeadByEmail($db, $tid, (string)$data['email']);
        $contact = \App\Crm\Duplicates::contactByEmail($db, $tid, (string)$data['email']);
        if ($existing) {
            $leadId = (int)$existing['id'];
            $db->insert('activities', ['tenant_id' => $tid, 'type' => 'note', 'subject' => 'Webformular „' . mb_substr($form['name'], 0, 80) . '“ erneut ausgefüllt',
                'body' => implode("\n\n", array_filter([trim((string)($data['message'] ?? '')), ($data['phone'] ?? '') !== '' ? 'Telefon: ' . $data['phone'] : '', (string)($data['extra'] ?? '')])) ?: null, 'lead_id' => $leadId,
                'done_at' => $now, 'owner_user_id' => $existing['owner_user_id'], 'team_id' => $existing['team_id'], 'uuid' => uuid_v4(), 'created_at' => $now, 'updated_at' => $now]);
            if ($existing['owner_user_id']) {
                \App\Support\Notifications::add($db, $tid, (int)$existing['owner_user_id'], 'Erneute Anfrage zu Lead: ' . $existing['title'], '/leads/' . $leadId);
            }
        } else {
            $notes = trim(($data['message'] ?? '') . "\n\n" . ($data['extra'] ?? ''));
            $leadId = $db->insert('leads', ['tenant_id' => $tid, 'title' => mb_substr(($data['company'] ?? '') ?: (($data['name'] ?? '') ?: $data['email']), 0, 190),
                'company_name' => ($data['company'] ?? '') ?: null, 'contact_name' => ($data['name'] ?? '') ?: null, 'email' => $data['email'], 'phone' => ($data['phone'] ?? '') ?: null,
                'source' => 'Webformular', 'status' => 'new', 'priority' => 'normal', 'notes' => $notes !== '' ? $notes : null,
                'campaign_id' => $form['campaign_id'] ? (int)$form['campaign_id'] : null, 'area_id' => $form['area_id'] ? (int)$form['area_id'] : null,
                'contact_id' => $contact ? (int)$contact['id'] : null, 'company_id' => $contact && $contact['company_id'] ? (int)$contact['company_id'] : null,
                'owner_user_id' => $contact['owner_user_id'] ?? $owner, 'team_id' => $contact['team_id'] ?? ($area['default_team_id'] ?? null), 'created_at' => $now, 'updated_at' => $now]);
        }
        $db->run('UPDATE form_submissions SET lead_id = ? WHERE tenant_id = ? AND id = ?', [$leadId, $tid, $subId]);
        // Ohne Double-Opt-In ist nicht belegt, dass die Adresse der eintragenden Person gehört: dann nur für den neu angelegten Lead,
        // nie für bereits bekannte Personen (bestehender Lead oder Kontakt) – sonst könnten Dritte deren Werbeeinwilligung erteilen.
        $confirmed = $how === 'Double-Opt-In bestätigt';
        if ($consent && ($confirmed || !$existing)) {
            Consent::set($db, $tid, null, $leadId, 'granted', $source, null, $confirmed);
        }
        if ($consent && $contact && $confirmed) {
            Consent::set($db, $tid, (int)$contact['id'], null, 'granted', $source, null, true);
        }
        if ($form['campaign_id']) {
            Campaigns::enroll($db, $tid, (int)$form['campaign_id'], [], [$leadId], 'form');
            $mid = $db->value('SELECT id FROM campaign_members WHERE tenant_id = ? AND campaign_id = ? AND lead_id = ?', [$tid, $form['campaign_id'], $leadId]);
            if ($mid) {
                Campaigns::register($db, $tid, (int)$mid);
            }
        }
        if (!$existing) {
            Events::emit($db, $tid, null, 'lead.created', 'lead', $leadId);
        }
        Events::emit($db, $tid, null, 'form.submitted', 'lead', $leadId);
    }
}
