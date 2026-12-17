<?php
declare(strict_types=1);

/** Endgültiges Löschen von Test- und gesperrten Mandanten (E-034). */

use App\Seed\StartTenants;
use App\Tenancy\TenantDeleter;

/** @return array<string,int> Zeilen je Mandantentabelle */
function ml_counts(Env $env, int $tid): array
{
    $out = [];
    foreach (array_keys((new TenantDeleter($env->db, $env->dir))->schema()) as $t) {
        $out[$t] = (int)$env->db->value("SELECT COUNT(*) FROM $t WHERE tenant_id = ?", [$tid]);
    }
    return $out;
}

function ml_setup(): array
{
    $env = new Env();
    (new StartTenants($env->db, $env->cfg, $env->app->mailer))->run();
    $demo = (int)$env->db->value('SELECT id FROM tenants WHERE slug = ?', ['tom-kyle-demo']);
    $real = (int)$env->db->value('SELECT id FROM tenants WHERE slug = ?', ['beratung']);
    $key = str_repeat('Lö5_', 10);
    $env->app = new App\Core\App(array_replace_recursive($env->cfg, ['ops' => ['key' => $key]]), $env->db);
    $env->user('betrieb@example.com', 'ein-langes-passwort', true);
    $uid = $env->user('pirat@example.com');
    $env->member($demo, $uid, 'admin');
    return compact('env', 'demo', 'real', 'key');
}

return [
    'Mandant löschen (E-034): nur Betreiber, nur Test- oder gesperrte Mandanten, doppelte Bestätigung, Sicherung, Protokoll' => function () {
        extract(ml_setup());
        $db = $env->db;
        T::ok(array_sum(ml_counts($env, $demo)) > 100, 'Testmandant hat Demo-Daten');
        // Datei und Logo des Testmandanten
        mkdir("{$env->dir}/files/$demo", 0700, true);
        file_put_contents("{$env->dir}/files/$demo/" . str_repeat('b', 40), 'datei');
        mkdir("{$env->dir}/logos", 0700, true);
        $logo = str_repeat('c', 40) . '.png';
        file_put_contents("{$env->dir}/logos/$logo", 'logo');
        $db->run("DELETE FROM tenant_settings WHERE tenant_id = ? AND name = 'logo'", [$demo]);
        $db->insert('tenant_settings', ['tenant_id' => $demo, 'name' => 'logo', 'value' => $logo]);
        $realBefore = ml_counts($env, $real);

        // Mitglied ohne Betreiberrecht: nicht erreichbar
        $pirat = $env->browser();
        $pirat->login('pirat@example.com');
        T::eq(200, $pirat->get('/t/tom-kyle-demo')->status, 'Mitglied erreicht den Testmandanten');
        T::eq(404, $pirat->get("/platform/tenants/$demo/delete")->status, 'kein Betreiber → 404');
        T::eq(404, $pirat->post("/platform/tenants/$demo/delete", ['key' => $key, 'confirm_slug' => 'tom-kyle-demo', 'confirm_final' => '1'])->status, 'POST ohne Betreiberrecht');

        $op = $env->browser();
        $op->login('betrieb@example.com');
        $list = $op->get('/platform')->body;
        T::contains("/platform/tenants/$demo/delete", $list, 'Löschlink beim Testmandanten');
        T::notContains("/platform/tenants/$real/delete", $list, 'kein Löschlink beim aktiven echten Mandanten');

        // Aktiver echter Mandant: gesperrt
        T::contains('zuerst sperren', $op->get("/platform/tenants/$real/delete")->body, 'Hinweis statt Formular');
        T::eq(422, $op->post("/platform/tenants/$real/delete", ['key' => $key, 'confirm_slug' => 'beratung', 'confirm_final' => '1'])->status, 'aktiver Mandant nicht löschbar');
        T::eq($realBefore, ml_counts($env, $real), 'echter Mandant unverändert');

        // Bestätigungsseite: nur Metadaten
        $form = $op->get("/platform/tenants/$demo/delete");
        T::eq(200, $form->status, 'Bestätigungsseite');
        T::contains('name="confirm_slug"', $form->body, 'Kürzel-Feld');
        T::contains('name="key"', $form->body, 'Schlüsselfeld');
        $mail = (string)$db->value('SELECT email FROM contacts WHERE tenant_id = ? AND email IS NOT NULL ORDER BY id LIMIT 1', [$demo]);
        $firm = (string)$db->value('SELECT name FROM companies WHERE tenant_id = ? ORDER BY id LIMIT 1', [$demo]);
        T::ok($mail !== '' && $firm !== '', 'Demo-Kontakt vorhanden');
        T::notContains($mail, $form->body, 'keine Kontaktadressen auf der Seite');
        T::notContains(e($firm), $form->body, 'keine Firmennamen auf der Seite');

        // Fehlversuche
        T::eq(419, $op->post("/platform/tenants/$demo/delete", ['key' => $key, 'confirm_slug' => 'tom-kyle-demo', 'confirm_final' => '1'], false)->status, 'ohne CSRF');
        T::eq(403, $op->post("/platform/tenants/$demo/delete", ['key' => 'falsch', 'confirm_slug' => 'tom-kyle-demo', 'confirm_final' => '1'])->status, 'falscher Schlüssel');
        T::eq(422, $op->post("/platform/tenants/$demo/delete", ['key' => $key, 'confirm_slug' => 'tom-kyle', 'confirm_final' => '1'])->status, 'falsches Kürzel');
        T::eq(422, $op->post("/platform/tenants/$demo/delete", ['key' => $key, 'confirm_slug' => 'tom-kyle-demo'])->status, 'ohne Häkchen');
        T::eq(2, (int)$db->value("SELECT COUNT(*) FROM platform_audit WHERE action = 'tenant.delete_denied' AND tenant_id = ?", [$demo]), 'Fehlversuche protokolliert');
        T::eq(1, (int)$db->value('SELECT COUNT(*) FROM tenants WHERE id = ?', [$demo]), 'noch nichts gelöscht');
        $before = array_filter(ml_counts($env, $demo));

        // Löschen
        $r = $op->post("/platform/tenants/$demo/delete", ['key' => $key, 'confirm_slug' => ' tom-kyle-demo ', 'confirm_final' => '1']);
        T::eq(303, $r->status, 'gelöscht');
        T::eq(0, (int)$db->value('SELECT COUNT(*) FROM tenants WHERE id = ?', [$demo]), 'Mandant weg');
        T::eq(0, array_sum(ml_counts($env, $demo)), 'keine Zeile mit dieser tenant_id mehr');
        T::eq($realBefore, ml_counts($env, $real), 'anderer Mandant unverändert');
        T::eq(1, (int)$db->value('SELECT COUNT(*) FROM users WHERE email = ?', ['pirat@example.com']), 'Benutzerkonto bleibt');
        T::ok(in_array($pirat->get('/t/tom-kyle-demo')->status, [403, 404], true), 'kein Zugang mehr');
        $home = $pirat->get('/');
        T::eq('/tenants', $home->headers['Location'] ?? '', 'Startseite führt zur Mandantenwahl');
        T::eq(200, $pirat->get('/tenants')->status, 'Mandantenwahl ohne Fehler');
        T::contains('endgültig gelöscht', $op->get('/platform')->body, 'Erfolgsmeldung');

        // Protokoll außerhalb des Mandanten
        $a = $db->one("SELECT * FROM platform_audit WHERE action = 'tenant.deleted' AND tenant_id = ?", [$demo]);
        T::ok($a !== null, 'Löschung protokolliert');
        $meta = json_decode((string)$a['meta'], true);
        T::eq('tom-kyle-demo', $meta['slug'], 'Kürzel im Protokoll');
        T::eq(array_sum($before), $meta['rows'], 'Zeilenzahl im Protokoll');

        // Sicherung
        $file = "{$env->dir}/backups/tenants/{$meta['backup']}";
        T::ok(is_file($file), 'Sicherung vorhanden');
        T::eq($meta['backup_sha256'], hash_file('sha256', $file), 'Prüfsumme stimmt');
        $raw = str_ends_with($file, '.gz') ? gzdecode((string)file_get_contents($file)) : file_get_contents($file);
        $data = json_decode((string)$raw, true);
        T::eq('crmini-tenant-backup-1', $data['format'], 'Format');
        T::eq('tom-kyle-demo', $data['tenant']['slug'], 'Mandant in der Sicherung');
        foreach ($before as $t => $n) {
            T::eq($n, count($data['tables'][$t]), "Sicherung enthält alle Zeilen aus $t");
        }
        T::ok(!is_dir("{$env->dir}/files/$demo"), 'Dateiordner nicht mehr unter files/');
        T::ok(!is_file("{$env->dir}/logos/$logo"), 'Logo nicht mehr abrufbar');
        $base = substr($meta['backup'], 0, (int)strpos($meta['backup'], '.json'));
        T::ok(is_file("{$env->dir}/backups/tenants/$base-files/" . str_repeat('b', 40)), 'Datei in der Sicherung');
        T::ok(is_file("{$env->dir}/backups/tenants/$base-logo.png"), 'Logo in der Sicherung');

        // Frist: tick entfernt alte Sicherungen
        T::eq(0, TenantDeleter::pruneBackups($env->dir), 'frische Sicherung bleibt');
        foreach (glob("{$env->dir}/backups/tenants/$base*") as $p) {
            touch($p, time() - 31 * 86400);
        }
        $out = App\Ops\Tick::run($db, $env->app->mailer, $env->cfg);
        T::eq(3, $out['tenant_backups_pruned'], 'Sicherung, Dateien und Logo nach 30 Tagen entfernt');
        T::eq([], glob("{$env->dir}/backups/tenants/$base*"), 'nichts übrig');
    },

    'Mandant löschen (E-034): gesperrter echter Mandant löschbar, ohne Betriebsschlüssel abgeschaltet' => function () {
        extract(ml_setup());
        $db = $env->db;
        $op = $env->browser();
        $op->login('betrieb@example.com');
        T::eq(303, $op->post("/platform/tenants/$real/status", ['status' => 'suspended'])->status, 'gesperrt');
        T::contains("/platform/tenants/$real/delete", $op->get('/platform')->body, 'jetzt mit Löschlink');
        // ohne Schlüssel abgeschaltet
        $app = $env->app;
        $env->app = new App\Core\App(array_replace_recursive($env->cfg, ['ops' => ['key' => '']]), $db);
        $noKey = $env->browser();
        $noKey->login('betrieb@example.com');
        T::contains('abgeschaltet', $noKey->get("/platform/tenants/$real/delete")->body, 'Hinweis ohne Schlüssel');
        T::eq(422, $noKey->post("/platform/tenants/$real/delete", ['key' => '', 'confirm_slug' => 'beratung', 'confirm_final' => '1'])->status, 'ohne Schlüssel kein Löschen');
        $env->app = $app;
        T::eq(303, $op->post("/platform/tenants/$real/delete", ['key' => $key, 'confirm_slug' => 'beratung', 'confirm_final' => '1'])->status, 'gelöscht');
        T::eq(0, (int)$db->value('SELECT COUNT(*) FROM tenants WHERE id = ?', [$real]), 'weg');
        T::eq(1, (int)$db->value('SELECT COUNT(*) FROM tenants WHERE id = ?', [$demo]), 'Testmandant bleibt');
        T::eq(404, $op->get("/platform/tenants/$real/delete")->status, 'gelöschter Mandant → 404');
    },

    'Mandant löschen (E-034): Reihenfolge deckt alle Mandantentabellen ab' => function () {
        $env = new Env();
        $del = new TenantDeleter($env->db, $env->dir);
        $schema = $del->schema();
        $order = $del->deleteOrder($schema);
        T::eq(count($schema), count($order), 'jede Tabelle genau einmal');
        T::ok(!isset($schema['platform_audit']), 'Plattformprotokoll bleibt');
        foreach (['memberships', 'companies', 'audit_log', 'change_log', 'tenant_settings', 'api_tokens'] as $t) {
            T::ok(in_array($t, $order, true), "$t erfasst");
        }
        T::ok(array_search('membership_roles', $order, true) < array_search('memberships', $order, true), 'Kinder vor Eltern');
        T::ok(array_search('pipeline_stages', $order, true) < array_search('pipelines', $order, true), 'Pflichtverweis vor Ziel');
    },
];
