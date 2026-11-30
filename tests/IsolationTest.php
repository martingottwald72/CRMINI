<?php
declare(strict_types=1);

/** Mandantenisolation – jeder Fehlschlag ist ein Release-Blocker. */

function iso_setup(): array
{
    $env = new Env();
    $a = $env->tenant('Alpha Beratung', 'alpha');
    $b = $env->tenant('Beta Beratung', 'beta');
    $ua = $env->user('anna@alpha.de');
    $ub = $env->user('bert@beta.de');
    $both = $env->user('beide@firma.de');
    $env->member($a, $ua, 'admin');
    $env->member($b, $ub, 'admin');
    $env->member($a, $both, 'admin');
    $env->member($b, $both, 'reader');
    $leadA = $env->lead($a, 'Lead von Alpha');
    $leadB = $env->lead($b, 'Geheimer Lead von Beta');
    $coB = $env->company($b, 'Beta-Kunde GmbH');
    return compact('env', 'a', 'b', 'ua', 'ub', 'both', 'leadA', 'leadB', 'coB');
}

return [
    'Isolation: fremder Mandant per URL → 404' => function () {
        extract(iso_setup());
        $br = $env->browser();
        $br->login('anna@alpha.de');
        T::eq(200, $br->get('/t/alpha/leads')->status, 'eigener Mandant erreichbar');
        T::eq(404, $br->get('/t/beta/leads')->status, 'fremder Mandant verweigert');
        T::eq(404, $br->get('/t/beta')->status, 'fremdes Dashboard verweigert');
    },
    'Isolation: fremde ID im eigenen Mandantenpfad → 404 (lesen und schreiben)' => function () {
        extract(iso_setup());
        $br = $env->browser();
        $br->login('anna@alpha.de');
        T::eq(404, $br->get("/t/alpha/leads/$leadB")->status, 'fremden Lead nicht lesbar');
        T::eq(404, $br->get("/t/alpha/companies/$coB")->status, 'fremdes Unternehmen nicht lesbar');
        $r = $br->post("/t/alpha/leads/$leadB", ['title' => 'gehackt', 'version' => '1']);
        T::eq(404, $r->status, 'fremden Lead nicht änderbar');
        T::eq('Geheimer Lead von Beta', $env->db->value('SELECT title FROM leads WHERE id = ?', [$leadB]), 'Daten unverändert');
        T::eq(404, $br->post("/t/alpha/leads/$leadB/status", ['status' => 'contacted'])->status, 'kein Statuswechsel');
    },
    'Isolation: Verknüpfung mit fremdem Datensatz wird abgelehnt (App + DB)' => function () {
        extract(iso_setup());
        $br = $env->browser();
        $br->login('anna@alpha.de');
        $r = $br->post('/t/alpha/contacts', ['last_name' => 'Muster', 'company_id' => (string)$coB]);
        T::eq(422, $r->status, 'Formular lehnt fremde company_id ab');
        T::eq(0, (int)$env->db->value('SELECT COUNT(*) FROM contacts WHERE tenant_id = ?', [$a]), 'kein Kontakt angelegt');
        $threw = false;
        try {
            $env->db->insert('contacts', ['tenant_id' => $a, 'company_id' => $coB, 'last_name' => 'X', 'created_at' => utc_now(), 'updated_at' => utc_now()]);
        } catch (PDOException) {
            $threw = true;
        }
        T::ok($threw, 'zusammengesetzter Fremdschlüssel verhindert mandantenübergreifende Verknüpfung');
        $r = $br->post('/t/alpha/activities', ['type' => 'note', 'subject' => 'x', 'lead_id' => (string)$leadB]);
        T::eq(422, $r->status, 'Aktivität an fremdem Lead abgelehnt');
    },
    'Isolation: Suche und Listen zeigen nur eigenen Mandanten' => function () {
        extract(iso_setup());
        $br = $env->browser();
        $br->login('anna@alpha.de');
        $html = $br->get('/t/alpha/search?q=Lead')->body;
        T::contains('Lead von Alpha', $html, 'eigener Treffer');
        T::notContains('Geheimer Lead', $html, 'kein fremder Treffer');
        T::notContains('Beta-Kunde', $br->get('/t/alpha/companies')->body, 'Liste ohne fremde Daten');
        T::notContains('Geheimer Lead', $br->get('/t/alpha')->body, 'Dashboard ohne fremde Daten');
    },
    'Isolation: Konto in zwei Mandanten – Kontext je URL, Rechte je Mitgliedschaft' => function () {
        extract(iso_setup());
        $br = $env->browser();
        $br->login('beide@firma.de');
        T::eq(303, $br->get('/')->status, 'Startseite leitet weiter');
        T::contains('Lead von Alpha', $br->get('/t/alpha/leads')->body, 'Alpha-Daten in Alpha');
        $betaList = $br->get('/t/beta/leads')->body;
        T::contains('Geheimer Lead von Beta', $betaList, 'Beta-Daten in Beta');
        T::notContains('Lead von Alpha', $betaList, 'keine Alpha-Daten in Beta');
        T::eq(403, $br->get('/t/beta/leads/new')->status, 'in Beta nur Leserechte');
        T::eq(200, $br->get('/t/alpha/leads/new')->status, 'in Alpha Admin');
        T::eq(403, $br->get('/t/beta/admin/members')->status, 'keine Admin-Rechte in Beta');
        // Mandantenwechsel: beide Tabs gleichzeitig nutzbar, da Kontext in der URL
        T::eq(200, $br->get('/t/alpha')->status, 'zurück nach Alpha');
        T::eq(200, $br->get("/t/beta/leads/$leadB")->status, 'Beta-Link funktioniert weiter');
        T::eq(404, $br->get("/t/beta/leads/$leadA")->status, 'Alpha-ID unter Beta-Pfad nicht erreichbar');
    },
    'Isolation: Betreiber ohne Mitgliedschaft sieht keine CRM-Daten' => function () {
        extract(iso_setup());
        $env->user('ops@betrieb.de', 'ein-langes-passwort', true);
        $br = $env->browser();
        $br->login('ops@betrieb.de');
        T::eq(200, $br->get('/platform')->status, 'Plattformbereich erreichbar');
        T::eq(404, $br->get('/t/alpha/leads')->status, 'kein Zugriff auf Mandantendaten');
        T::notContains('Lead von Alpha', $br->get('/platform')->body, 'Plattformseite zeigt keine CRM-Inhalte');
    },
    'Isolation: Nicht-Betreiber erreicht Plattformbereich nicht' => function () {
        extract(iso_setup());
        $br = $env->browser();
        $br->login('anna@alpha.de');
        T::eq(404, $br->get('/platform')->status, 'Plattform verborgen');
        T::eq(404, $br->post('/platform/tenants', ['name' => 'X', 'admin_email' => 'x@y.de'])->status, 'Anlage verweigert');
    },
    'Isolation: gesperrter Mandant und gesperrte Mitgliedschaft' => function () {
        extract(iso_setup());
        $br = $env->browser();
        $br->login('beide@firma.de');
        $env->db->run("UPDATE tenants SET status = 'suspended' WHERE id = ?", [$b]);
        T::eq(403, $br->get('/t/beta/leads')->status, 'gesperrter Mandant blockiert');
        T::eq(200, $br->get('/t/alpha/leads')->status, 'anderer Mandant unberührt');
        $env->db->run("UPDATE memberships SET status = 'suspended' WHERE tenant_id = ? AND user_id = ?", [$a, $both]);
        T::eq(404, $br->get('/t/alpha/leads')->status, 'Mitgliedschaft entzogen → sofort kein Zugriff');
    },
];
