<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Response;
use App\Crm\Support;
use App\Marketing\Scoring;
use App\Service\Cases;
use App\Support\Settings;

/** Mandanteneinstellungen für Vertrieb, Marketing und Service: Bereiche, SLA, Lead-Scoring, Vertriebsziele, E-Mail-Eingang. */
final class SettingsController
{
    private static function guard(Ctx $c): void
    {
        $a = $c->authz();
        if (!$a->has('tenant.admin') && !$a->has('service.admin') && !$a->has('marketing.admin')) {
            throw new HttpException(403, 'Für diese Aktion fehlt die Berechtigung.');
        }
    }

    public function index(Ctx $c): Response
    {
        self::guard($c);
        $db = $c->db();
        $tid = $c->tenantId();
        $settings = [];
        foreach (array_keys(Settings::DEFAULTS) as $k) {
            $settings[$k] = Settings::get($db, $tid, $k);
        }
        $year = gmdate('Y');
        return $c->render('admin/settings', ['title' => 'Einstellungen', 'settings' => $settings,
            'areas' => $db->all('SELECT a.*, u.name AS assignee FROM areas a LEFT JOIN users u ON u.id = a.default_assignee_user_id WHERE a.tenant_id = ? ORDER BY a.position, a.name', [$tid]),
            'sla' => $db->all("SELECT * FROM sla_policies WHERE tenant_id = ? ORDER BY CASE priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END", [$tid]),
            'scoring' => $db->all('SELECT * FROM scoring_rules WHERE tenant_id = ? ORDER BY entity, points DESC', [$tid]),
            'snippets' => $db->all('SELECT * FROM text_snippets WHERE tenant_id = ? ORDER BY title', [$tid]),
            'targets' => $db->all('SELECT t.*, u.name FROM sales_targets t LEFT JOIN users u ON u.id = t.user_id WHERE t.tenant_id = ? AND t.period LIKE ? ORDER BY u.name, t.period', [$tid, "$year-%"]),
            'members' => Support::members($c), 'teams' => Support::teams($c), 'base' => rtrim($c->app->cfg['url'], '/'),
            'can' => ['tenant' => $c->authz()->has('tenant.admin'), 'service' => $c->authz()->has('service.admin'), 'marketing' => $c->authz()->has('marketing.admin')]]);
    }

    public function save(Ctx $c): Response
    {
        self::guard($c);
        $db = $c->db();
        $tid = $c->tenantId();
        $section = $c->req->input('section');
        $now = utc_now();
        try {
            switch ($section) {
                case 'area':
                    $c->authz()->require('tenant.admin');
                    $name = $c->req->input('name');
                    Support::required($name, 'Name');
                    $kind = in_array($c->req->input('kind'), ['sales', 'service', 'both'], true) ? $c->req->input('kind') : 'both';
                    $alias = Support::optionalEmail($c->req->input('email_alias'));
                    $data = ['name' => mb_substr($name, 0, 100), 'kind' => $kind, 'email_alias' => $alias, 'keywords' => Support::str($c, 'keywords', 2000),
                        'default_assignee_user_id' => Support::member($c, $c->req->input('default_assignee_user_id')), 'default_team_id' => Support::team($c, $c->req->input('default_team_id')),
                        'round_robin' => (int)!empty($c->req->post['round_robin']), 'updated_at' => $now];
                    $id = (int)$c->req->input('id');
                    if ($id) {
                        $db->update('areas', $data, 'tenant_id = ? AND id = ?', [$tid, $id]);
                    } else {
                        $db->insert('areas', $data + ['tenant_id' => $tid, 'position' => 1 + (int)$db->value('SELECT MAX(position) FROM areas WHERE tenant_id = ?', [$tid]), 'created_at' => $now]);
                    }
                    break;
                case 'sla':
                    $c->authz()->require('service.admin');
                    $bh = trim($c->req->input('business_hours'));
                    if ($bh !== '' && Cases::businessHours($bh) === null) {
                        throw new HttpException(422, 'Geschäftszeiten im Format „1-5 08:00-17:00“ (Wochentage 1 = Montag) oder leer lassen.');
                    }
                    Settings::set($db, $tid, 'business_hours', $bh);
                    $care = (int)$c->req->input('care_days', '90');
                    if ($care < 7 || $care > 730) {
                        throw new HttpException(422, 'Kundenpflege: zwischen 7 und 730 Tagen angeben.');
                    }
                    Settings::set($db, $tid, 'care_days', (string)$care);
                    foreach (array_keys(Cases::PRIORITY) as $prio) {
                        $first = (int)($c->req->post['first'][$prio] ?? 0);
                        $res = (int)($c->req->post['resolution'][$prio] ?? 0);
                        if ($first < 5 || $res < $first) {
                            throw new HttpException(422, 'SLA: Erstreaktion mind. 5 Minuten, Lösung nicht kürzer als Erstreaktion.');
                        }
                        $db->run('UPDATE sla_policies SET first_response_minutes = ?, resolution_minutes = ?, updated_at = ? WHERE tenant_id = ? AND priority = ?', [$first, $res, $now, $tid, $prio]);
                    }
                    break;
                case 'scoring':
                    $c->authz()->require('marketing.admin');
                    $entity = $c->req->input('entity') === 'contact' ? 'contact' : 'lead';
                    $field = $c->req->input('field');
                    if (!in_array($field, Scoring::FIELDS[$entity], true) || !isset(\App\Workflow\Catalog::OPS[$c->req->input('op')])) {
                        throw new HttpException(422, 'Ungültige Scoring-Regel.');
                    }
                    $db->insert('scoring_rules', ['tenant_id' => $tid, 'entity' => $entity, 'field' => $field, 'op' => $c->req->input('op'),
                        'value' => Support::str($c, 'value'), 'points' => max(-100, min(100, (int)$c->req->input('points'))), 'created_at' => $now, 'updated_at' => $now]);
                    break;
                case 'scoring_delete':
                    $c->authz()->require('marketing.admin');
                    $db->run('DELETE FROM scoring_rules WHERE tenant_id = ? AND id = ?', [$tid, (int)$c->req->input('id')]);
                    break;
                case 'target':
                    $c->authz()->require('tenant.admin');
                    $period = $c->req->input('period');
                    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) {
                        throw new HttpException(422, 'Zeitraum als JJJJ-MM.');
                    }
                    $uid = Support::member($c, $c->req->input('user_id'));
                    $amount = parse_money($c->req->input('amount')) ?? throw new HttpException(422, 'Ungültiger Betrag.');
                    $db->run('DELETE FROM sales_targets WHERE tenant_id = ? AND period = ? AND ' . ($uid ? 'user_id = ?' : 'user_id IS NULL'), $uid ? [$tid, $period, $uid] : [$tid, $period]);
                    $db->insert('sales_targets', ['tenant_id' => $tid, 'user_id' => $uid, 'period' => $period, 'amount_cents' => $amount, 'created_at' => $now, 'updated_at' => $now]);
                    break;
                case 'design':
                    $c->authz()->require('tenant.admin');
                    Settings::set($db, $tid, 'color_set', \App\Support\Themes::valid($c->req->input('color_set')));
                    break;
                case 'logo':
                    $c->authz()->require('tenant.admin');
                    if ($c->req->input('remove_logo') === '1') {
                        \App\Support\Logo::setTenant($c, $db, $tid, '');
                    } else {
                        \App\Support\Logo::setTenant($c, $db, $tid, \App\Support\Logo::store($c, (array)($c->req->files['logo'] ?? [])));
                    }
                    break;
                case 'general':
                    $c->authz()->require('tenant.admin');
                    Settings::set($db, $tid, 'click_tracking', $c->req->input('click_tracking') === '1' ? '1' : '0');
                    Settings::set($db, $tid, 'open_tracking', $c->req->input('open_tracking') === '1' ? '1' : '0');
                    Settings::set($db, $tid, 'survey_after_resolve', $c->req->input('survey_after_resolve') === '1' ? '1' : '0');
                    Settings::set($db, $tid, 'inbound_default', $c->req->input('inbound_default') === 'lead' ? 'lead' : 'case');
                    Settings::set($db, $tid, 'mql_threshold', (string)max(1, min(1000, (int)$c->req->input('mql_threshold', '50'))));
                    Settings::set($db, $tid, 'renewal_lead_days', (string)max(0, min(365, (int)$c->req->input('renewal_lead_days', '30'))));
                    if ($c->req->input('rotate_inbound') === '1') {
                        Settings::set($db, $tid, 'inbound_secret', bin2hex(random_bytes(20)));
                    }
                    break;
                case 'snippet':
                    $c->authz()->require('service.admin');
                    Support::required($c->req->input('title'), 'Titel');
                    Support::required($c->req->input('body'), 'Text');
                    $db->insert('text_snippets', ['tenant_id' => $tid, 'title' => mb_substr($c->req->input('title'), 0, 120), 'body' => mb_substr($c->req->input('body'), 0, 10000),
                        'created_at' => $now, 'updated_at' => $now]);
                    break;
                case 'snippet_delete':
                    $c->authz()->require('service.admin');
                    $db->run('DELETE FROM text_snippets WHERE tenant_id = ? AND id = ?', [$tid, (int)$c->req->input('id')]);
                    break;
                case 'documents':
                    $c->authz()->require('tenant.admin');
                    foreach (['doc_sender' => 1000, 'doc_footer' => 1000, 'quote_terms' => 4000] as $k => $max) {
                        Settings::set($db, $tid, $k, mb_substr(trim((string)($c->req->post[$k] ?? '')), 0, $max));
                    }
                    break;
                default:
                    throw new HttpException(422, 'Unbekannter Bereich.');
            }
        } catch (HttpException $e) {
            if ($e->status !== 422) {
                throw $e;
            }
            $c->flash('error', $e->getMessage());
            return $c->redirect($c->t('/settings') . '#' . $section);
        }
        Support::audit($c, 'settings.' . $section, 'tenant', $tid);
        $c->flash('success', 'Gespeichert.');
        return $c->redirect($c->t('/settings') . '#' . $section);
    }
}
