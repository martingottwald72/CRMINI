<?php
declare(strict_types=1);

return [
    'Auth: Anmeldung, falsches Passwort, Abmeldung' => function () {
        $env = new Env();
        $t = $env->tenant('Alpha', 'alpha');
        $env->member($t, $env->user('anna@alpha.de'), 'consultant');
        $br = $env->browser();
        T::eq(303, $br->get('/t/alpha')->status, 'ohne Anmeldung → Weiterleitung');
        T::eq(422, $br->login('anna@alpha.de', 'falsch-falsch-falsch')->status, 'falsches Passwort');
        T::eq(422, $br->login('niemand@alpha.de')->status, 'unbekanntes Konto gleiche Antwort');
        $r = $br->login('anna@alpha.de');
        T::eq(303, $r->status, 'Anmeldung erfolgreich');
        T::eq(200, $br->get('/t/alpha')->status, 'Dashboard erreichbar');
        $br->post('/logout');
        T::eq(303, $br->get('/t/alpha')->status, 'nach Abmeldung gesperrt');
    },
    'Auth: CSRF-Token ist Pflicht für POST' => function () {
        $env = new Env();
        $t = $env->tenant('Alpha', 'alpha');
        $env->member($t, $env->user('anna@alpha.de'), 'admin');
        $br = $env->browser();
        $br->login('anna@alpha.de');
        T::eq(419, $br->post('/t/alpha/leads', ['title' => 'X'], false)->status, 'ohne Token abgelehnt');
        T::eq(419, $br->post('/t/alpha/leads', ['title' => 'X', '_csrf' => 'falsch'], false)->status, 'falsches Token abgelehnt');
        T::eq(0, (int)$env->db->value('SELECT COUNT(*) FROM leads'), 'nichts angelegt');
    },
    'Auth: Ratenbegrenzung nach wiederholten Fehlversuchen' => function () {
        $env = new Env();
        $env->user('anna@alpha.de');
        $br = $env->browser();
        $codes = [];
        for ($i = 0; $i < 8; $i++) {
            $codes[] = $br->login('anna@alpha.de', 'falsch-falsch-' . $i)->status;
        }
        T::ok(in_array(429, $codes, true), 'nach mehreren Fehlversuchen 429');
        T::eq(429, $br->login('anna@alpha.de')->status, 'auch richtiges Passwort vorerst gesperrt');
    },
    'Auth: Kontosperre beendet bestehende Sitzungen' => function () {
        $env = new Env();
        $t = $env->tenant('Alpha', 'alpha');
        $uid = $env->user('anna@alpha.de');
        $env->member($t, $uid, 'consultant');
        $br = $env->browser();
        $br->login('anna@alpha.de');
        T::eq(200, $br->get('/t/alpha')->status, 'angemeldet');
        (new App\Core\Auth($env->db))->lock($uid);
        T::eq(303, $br->get('/t/alpha')->status, 'Sitzung nach Sperre beendet');
        T::eq(422, $br->login('anna@alpha.de')->status, 'gesperrtes Konto kann sich nicht anmelden');
    },
    'Auth: Sicherheitsheader und kein offener Redirect nach Login' => function () {
        $env = new Env();
        $env->user('anna@alpha.de');
        $br = $env->browser();
        $br->session->set('after_login', '//boese.example.com');
        $r = $br->login('anna@alpha.de');
        T::eq('/', $r->headers['Location'], 'externe Weiterleitung verhindert');
        $h = $br->get('/login')->headers;
        T::contains("frame-ancestors 'none'", $h['Content-Security-Policy'], 'CSP gesetzt');
        T::eq('nosniff', $h['X-Content-Type-Options'], 'nosniff gesetzt');
    },
];
