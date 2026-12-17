<?php
declare(strict_types=1);

/** Eigenes Logo oben links (E-033): Hochladen, Prüfung, Anzeige auf allen Seiten, Mandantengrenze, Standardlogo. */

function logo_png(): string
{
    return (string)base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
}

function logo_src(string $html): ?string
{
    return preg_match('#<div class="brand brand-logo"><img src="(/logo/[a-f0-9]{40}-[a-z]+)"#', $html, $m) ? $m[1] : null;
}

return [
    'Logo (E-033): Mandantenlogo erscheint auf allen Seiten inkl. Fehlerseiten, nicht beim anderen Mandanten' => function () {
        $env = new Env();
        $a = $env->tenant('Alpha', 'alpha');
        $b = $env->tenant('Beta', 'beta');
        $env->member($a, $env->user('chef@alpha.de'), 'admin');
        $env->member($b, $env->user('chef@beta.de'), 'admin');
        $br = $env->browser();
        $br->login('chef@alpha.de');
        T::eq(null, logo_src($br->get('/t/alpha')->body), 'ohne Logo: Schriftzug');
        T::contains('enctype="multipart/form-data"', $br->get('/t/alpha/settings')->body, 'Upload-Formular');
        T::eq(303, $br->upload('/t/alpha/settings', ['section' => 'logo'], 'logo', 'Firmenlogo.PNG', logo_png())->status, 'hochgeladen');
        $src = logo_src($br->get('/t/alpha')->body);
        T::ok($src !== null, 'Logo auf der Startseite');
        T::contains('alt="Alpha"', $br->get('/t/alpha')->body, 'Alternativtext = Mandantenname');
        T::eq($src, logo_src($br->get('/t/alpha/companies')->body), 'Logo auf Listen');
        $err = $br->get('/t/alpha/companies/999999');
        T::eq(404, $err->status, 'Fehlerseite');
        T::eq($src, logo_src($err->body), 'Logo auf Fehlerseite im Mandanten');
        $err2 = $br->get('/gibt-es-nicht');
        T::eq(404, $err2->status, 'Fehlerseite ohne Mandant');
        T::eq($src, logo_src($err2->body), 'Fehlerseite ohne Mandantenkontext: Logo des zuletzt genutzten Mandanten');
        // Auslieferung
        $r = $br->get($src);
        T::eq(200, $r->status, 'Logo abrufbar');
        T::eq('image/png', $r->headers['Content-Type'], 'Inhaltstyp');
        T::eq(logo_png(), $r->body, 'Inhalt');
        T::contains('sandbox', $r->headers['Content-Security-Policy'], 'Sandbox');
        T::eq('nosniff', $r->headers['X-Content-Type-Options'], 'nosniff');
        T::eq(200, $env->browser()->get($src)->status, 'ohne Anmeldung abrufbar (Anmeldeseite, Formulare)');
        T::eq(404, $br->get('/logo/' . str_repeat('a', 40) . '-png')->status, 'unbekannter Schlüssel');
        T::eq(404, $br->get('/logo/platform-key')->status, 'Steuerdatei nicht abrufbar');
        // Anderer Mandant sieht das Logo nicht
        $other = $env->browser();
        $other->login('chef@beta.de');
        T::eq(null, logo_src($other->get('/t/beta')->body), 'Beta ohne Logo');
        T::eq(null, logo_src($other->get('/gibt-es-nicht')->body), 'Beta-Fehlerseite ohne Alpha-Logo');
        // Ersetzen löscht die alte Datei, Entfernen setzt zurück
        $br->upload('/t/alpha/settings', ['section' => 'logo'], 'logo', 'neu.png', logo_png());
        $src2 = logo_src($br->get('/t/alpha')->body);
        T::ok($src2 !== null && $src2 !== $src, 'neuer Schlüssel');
        T::eq(404, $br->get($src)->status, 'altes Logo gelöscht');
        $br->post('/t/alpha/settings', ['section' => 'logo', 'remove_logo' => '1']);
        T::eq(null, logo_src($br->get('/t/alpha')->body), 'entfernt');
        T::eq(404, $br->get($src2)->status, 'Datei gelöscht');
        T::eq([], glob($env->dir . '/logos/*.png') ?: [], 'keine Dateireste');
    },

    'Logo (E-033): Prüfung von Typ, Inhalt, SVG ohne aktiven Inhalt, nur mit tenant.admin, CSRF' => function () {
        $env = new Env();
        $a = $env->tenant('Alpha', 'alpha');
        $env->member($a, $env->user('chef@alpha.de'), 'admin');
        $env->member($a, $env->user('berater@alpha.de'), 'consultant');
        $br = $env->browser();
        $br->login('chef@alpha.de');
        $bad = [
            ['logo.exe', 'MZ...'], ['logo.html', '<html></html>'], ['logo.png', 'GIF89a nicht png'], ['logo.jpg', logo_png()],
            ['logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
            ['logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><rect/></svg>'],
            ['logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><a href="javascript:alert(1)"><rect/></a></svg>'],
            ['logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><image href="https://tracker.example.com/p.png"/></svg>'],
            ['logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><foreignObject><div>x</div></foreignObject></svg>'],
            ['logo.svg', '<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY x "y">]><svg xmlns="http://www.w3.org/2000/svg">&x;</svg>'],
            ['logo.svg', 'kein svg'],
            ['logo.png', ''],
        ];
        foreach ($bad as [$name, $content]) {
            $r = $br->upload('/t/alpha/settings', ['section' => 'logo'], 'logo', $name, $content);
            T::eq(303, $r->status, "$name abgewiesen mit Rückmeldung");
            T::eq('', $env->db->value("SELECT value FROM tenant_settings WHERE tenant_id = ? AND name = 'logo'", [$a]) ?? '', "$name nicht gespeichert");
        }
                // Sauberes SVG (z. B. Illustrator-Export mit schlichtem DOCTYPE und internem Verweis) wird angenommen
        $svg = '<?xml version="1.0" encoding="utf-8"?><!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd">'
            . '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 200 50"><defs><linearGradient id="g"><stop offset="0" stop-color="#1f5fbf"/></linearGradient></defs>'
            . '<rect width="200" height="50" fill="url(#g)"/><use xlink:href="#g"/><text x="10" y="30">Beratung</text></svg>';
        T::eq(303, $br->upload('/t/alpha/settings', ['section' => 'logo'], 'logo', 'logo.svg', $svg)->status, 'SVG hochgeladen');
        $src = logo_src($br->get('/t/alpha')->body);
        T::ok($src !== null && str_ends_with($src, '-svg'), 'SVG angenommen');
        $r = $br->get($src);
        T::eq('image/svg+xml', $r->headers['Content-Type'], 'SVG-Inhaltstyp');
        T::contains("default-src 'none'", $r->headers['Content-Security-Policy'], 'SVG ohne Skripte bei direktem Aufruf');
        // Rechte und CSRF
        $cons = $env->browser();
        $cons->login('berater@alpha.de');
        T::eq(403, $cons->upload('/t/alpha/settings', ['section' => 'logo'], 'logo', 'x.png', logo_png())->status, 'ohne tenant.admin verboten');
        T::eq(403, $cons->post('/t/alpha/settings', ['section' => 'logo', 'remove_logo' => '1'])->status, 'Entfernen ohne tenant.admin verboten');
        T::eq(419, $br->post('/t/alpha/settings', ['section' => 'logo', 'remove_logo' => '1'], false)->status, 'CSRF geprüft');
        T::eq($src, logo_src($br->get('/t/alpha')->body), 'Logo unverändert');
    },

    'Logo (E-033): öffentliche Seiten zeigen das Mandantenlogo, iframe nicht; Standardlogo nur ohne Mandant' => function () {
        $env = new Env();
        $a = $env->tenant('Alpha', 'alpha');
        $b = $env->tenant('Beta', 'beta');
        $env->member($a, $env->user('chef@alpha.de'), 'admin');
        $env->member($b, $env->user('chef@beta.de'), 'admin');
        $env->user('betrieb@example.org', 'ein-langes-passwort', true);
        $now = utc_now();
        $token = bin2hex(random_bytes(16));
        $env->db->insert('web_forms', ['tenant_id' => $a, 'name' => 'Kontakt', 'public_token' => $token, 'target' => 'lead',
            'double_opt_in' => 0, 'consent_text' => 'Ja', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $br = $env->browser();
        $br->login('chef@alpha.de');
        $br->upload('/t/alpha/settings', ['section' => 'logo'], 'logo', 'logo.png', logo_png());
        $src = logo_src($br->get('/t/alpha')->body);
        $pub = $env->browser();
        T::eq($src, logo_src($pub->get("/f/$token")->body), 'Webformular zeigt Mandantenlogo');
        T::eq(null, logo_src($pub->get("/f/$token?embed=1")->body), 'iframe-Einbettung ohne Logo');
        T::eq(null, logo_src($pub->get('/login')->body), 'Anmeldung ohne Standardlogo: Schriftzug');
        // Standardlogo nur durch Betreiber
        T::eq(404, $br->upload('/platform/logo', [], 'logo', 'p.png', logo_png())->status, 'Mandantenadmin darf kein Standardlogo setzen');
        $op = $env->browser();
        $op->login('betrieb@example.org');
        T::eq(303, $op->upload('/platform/logo', [], 'logo', 'p.png', logo_png())->status, 'Standardlogo gespeichert');
        $plat = logo_src($pub->get('/login')->body);
        T::ok($plat !== null && $plat !== $src, 'Anmeldeseite zeigt Standardlogo');
        T::ok(logo_src($env->browser()->get('/gibt-es-nicht')->body) === $plat, 'Fehlerseite vor der Anmeldung zeigt Standardlogo');
        $beta = $env->browser();
        $beta->login('chef@beta.de');
        T::eq(null, logo_src($beta->get('/t/beta')->body), 'Mandant ohne eigenes Logo zeigt nie das Standardlogo');
        T::eq($src, logo_src($br->get('/t/alpha')->body), 'Mandantenlogo hat Vorrang');
        $op->post('/platform/logo', ['remove_logo' => '1']);
        T::eq(null, logo_src($pub->get('/login')->body), 'Standardlogo entfernt');
        T::eq(1, (int)$env->db->value("SELECT COUNT(*) FROM platform_audit WHERE action = 'platform.logo'"), 'protokolliert');
    },
];
