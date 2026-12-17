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
     * @param callable(int):void|null $sendNow versendet eine eingereihte Transaktionsmail sofort (Opt-In-Bestätigung), statt auf den Cronjob zu warten
     * @return string Ergebnis: confirm_sent | created | case_created
     */
    public static function submit(Db $db, array $form, array $in, ?callable $sendNow = null): string
    {
        $tid = (int)$form['tenant_id'];
        $data = [];
        foreach (self::FIELDS as $k => $_) {
            $data[$k] = mb_substr(trim((string)($in[$k] ?? '')), 0, $k === 'message' ? 4000 : 190);
        }
        $data['email'] = mb_strtolower($data['email']);
        if ($data['name'] === '' || !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            throw new HttpException(422, 'Bitte Name und eine gültige E-Mail-Adresse angeben.');
        }
        $consent = !empty($in['consent']);
        if ($form['target'] === 'lead' && !$consent) {
            throw new HttpException(422, 'Bitte bestätigen Sie die Einwilligung.');
        }
        $now = utc_now();
        $token = random_token();
        $subId = $db->insert('form_submissions', ['tenant_id' => $tid, 'form_id' => (int)$form['id'], 'data' => json_encode($data + ['consent' => $consent], JSON_UNESCAPED_UNICODE),
            'email' => $data['email'], 'confirm_token_hash' => $form['target'] === 'lead' && $form['double_opt_in'] ? hash('sha256', $token) : null, 'created_at' => $now]);
        if ($form['target'] === 'case') {
            $caseId = Cases::create($db, $tid, null, ['subject' => mb_substr($data['message'] !== '' ? strtok($data['message'], "\n") : 'Kontaktanfrage', 0, 120),
                'description' => $data['message'], 'channel' => 'web', 'requester_email' => $data['email'], 'requester_name' => $data['name'],
                'area_id' => $form['area_id'] ? (int)$form['area_id'] : null]);
            $db->run('UPDATE form_submissions SET case_id = ?, confirmed_at = ? WHERE tenant_id = ? AND id = ?', [$caseId, $now, $tid, $subId]);
            return 'case_created';
        }
        if ($form['double_opt_in']) {
            Messages::queue($db, $tid, ['to_email' => $data['email'], 'subject' => 'Bitte bestätigen Sie Ihre Anmeldung',
                'body' => "Guten Tag {$data['name']},\n\nbitte bestätigen Sie Ihre Anfrage und Ihre Einwilligung mit einem Klick:\n{{base}}/f/confirm/$token\n\n"
                    . "Wenn Sie diese Anfrage nicht gestellt haben, ignorieren Sie diese Nachricht einfach.", 'channel' => 'marketing'], false, [], $msgId);
            if ($sendNow !== null && $msgId) {
                $sendNow($msgId);
            }
            return 'confirm_sent';
        }
        self::createLead($db, $form, $subId, $data, $consent);
        return 'created';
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
     */
    public static function embedCode(array $form, string $base, string $variant, string $width, int $height = 720): string
    {
        $h = fn(string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $url = rtrim($base, '/') . '/f/' . $form['public_token'];
        $width = self::embedWidth($width);
        if ($variant === 'iframe') {
            return '<iframe src="' . $h($url . '?embed=1') . '" title="' . $h((string)$form['name']) . '" loading="lazy" style="width:100%;max-width:' . $width
                . ';height:' . $height . 'px;border:0"></iframe>';
        }
        $styled = $variant === 'styled';
        $st = fn(string $css) => $styled ? ' style="' . $css . '"' : '';
        $input = 'display:block;width:100%;box-sizing:border-box;padding:8px 10px;margin-top:4px;border:1px solid #b8c0cc;border-radius:6px;font:inherit';
        $field = fn(string $name, string $label, string $tag, bool $req = false, string $extra = '') =>
            '  <p' . $st('margin:0 0 14px') . '><label for="crmini-' . $name . '"' . $st('display:block;font-weight:600') . '>' . $h($label) . ($req ? ' *' : '') . '</label>'
            . ($tag === 'textarea'
                ? '<textarea id="crmini-' . $name . '" name="' . $name . '" rows="5"' . $st($input) . '></textarea>'
                : '<input id="crmini-' . $name . '" name="' . $name . '"' . $extra . ($req ? ' required' : '') . $st($input) . '>')
            . "</p>\n";
        $out = '<form action="' . $h($url) . '" method="post" accept-charset="UTF-8" style="max-width:' . $width . ($styled ? ';font-family:inherit' : '') . "\">\n";
        $out .= $field('name', 'Name', 'input', true, ' maxlength="190" autocomplete="name"');
        $out .= $field('email', 'E-Mail', 'input', true, ' type="email" autocomplete="email"');
        $out .= $field('company', 'Firma', 'input', false, ' maxlength="190" autocomplete="organization"');
        $out .= $field('phone', 'Telefon', 'input', false, ' type="tel" maxlength="60" autocomplete="tel"');
        $out .= $field('message', 'Ihre Nachricht', 'textarea');
        $out .= "  <div hidden aria-hidden=\"true\"><label>Website <input name=\"website\" tabindex=\"-1\" autocomplete=\"off\"></label></div>\n";
        if ($form['target'] === 'lead') {
            $out .= '  <p' . $st('margin:0 0 14px') . '><label><input type="checkbox" name="consent" value="1" required> ' . $h((string)$form['consent_text']) . "</label></p>\n";
        }
        $out .= '  <p' . $st('margin:0') . '><button type="submit"' . $st('padding:10px 18px;border:0;border-radius:6px;background:#1f5f99;color:#fff;font:inherit;font-weight:600;cursor:pointer') . ">Absenden</button></p>\n";
        return $out . '</form>';
    }

    /** Bestätigungslink (Double-Opt-In). Mehrfaches Klicken ist unschädlich. */
    public static function confirm(Db $db, string $token): ?array
    {
        $sub = $db->one('SELECT * FROM form_submissions WHERE confirm_token_hash = ?', [hash('sha256', $token)]);
        if (!$sub) {
            return null;
        }
        $form = $db->one('SELECT * FROM web_forms WHERE tenant_id = ? AND id = ?', [$sub['tenant_id'], $sub['form_id']]);
        if (!$sub['confirmed_at'] && $form) {
            if (strtotime($sub['created_at'] . ' UTC') < time() - 14 * 86400) {
                return null; // Link nach 14 Tagen verfallen
            }
            $claimed = $db->run('UPDATE form_submissions SET confirmed_at = ? WHERE id = ? AND confirmed_at IS NULL', [utc_now(), $sub['id']])->rowCount();
            if ($claimed) {
                $data = json_decode($sub['data'], true) ?: [];
                self::createLead($db, $form, (int)$sub['id'], $data, !empty($data['consent']), 'Double-Opt-In bestätigt');
            }
        }
        return $form;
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
                'body' => trim(($data['message'] ?? '') . "\n\n" . ($data['phone'] ? 'Telefon: ' . $data['phone'] : '')) ?: null, 'lead_id' => $leadId,
                'done_at' => $now, 'owner_user_id' => $existing['owner_user_id'], 'team_id' => $existing['team_id'], 'uuid' => uuid_v4(), 'created_at' => $now, 'updated_at' => $now]);
            if ($existing['owner_user_id']) {
                \App\Support\Notifications::add($db, $tid, (int)$existing['owner_user_id'], 'Erneute Anfrage zu Lead: ' . $existing['title'], '/leads/' . $leadId);
            }
        } else {
            $leadId = $db->insert('leads', ['tenant_id' => $tid, 'title' => mb_substr($data['company'] ?: $data['name'], 0, 190),
                'company_name' => $data['company'] ?: null, 'contact_name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'] ?: null,
                'source' => 'Webformular', 'status' => 'new', 'priority' => 'normal', 'notes' => $data['message'] ?: null,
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
