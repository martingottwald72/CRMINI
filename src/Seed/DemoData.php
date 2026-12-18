<?php
declare(strict_types=1);

namespace App\Seed;

use App\Core\Db;

/**
 * Vollständig frei erfundene Demo-Daten für den Testmandanten „Tom Kyle – der Fachmarkt für Piratenbedarf“.
 * Keine echten Personen oder Firmen; Adressen nur unter example.com.
 */
final class DemoData
{
    public function __construct(private Db $db)
    {
    }

    /**
     * Demo-Ergänzung (Schritt demo-quotes-v1): versioniertes Angebot, angenommenes Angebot mit Auftrag,
     * Beratungsprojekt mit Meilensteinen und Wiedervorlage vor Projektende. Fehlen die Bezugs-Chancen
     * (vom Nutzer gelöscht/umbenannt), wird der jeweilige Teil übersprungen – nichts wird wiederhergestellt.
     */
    public function fillQuotes(int $tid): void
    {
        if (!(int)$this->db->value('SELECT is_demo FROM tenants WHERE id = ?', [$tid])) {
            throw new \RuntimeException('Demo-Ergänzung nur im Testmandanten.');
        }
        $now = time();
        $ts = gmdate('Y-m-d H:i:s', $now);
        $day = static fn(int $d) => gmdate('Y-m-d', $now + $d * 86400);
        $at = static fn(int $d) => gmdate('Y-m-d 09:00:00', $now + $d * 86400);
        $year = gmdate('Y', $now);
        $opp = fn(string $title) => $this->db->one('SELECT * FROM opportunities WHERE tenant_id = ? AND title = ? AND deleted_at IS NULL', [$tid, $title]);
        $own = static fn(array $o) => ['owner_user_id' => $o['owner_user_id'], 'team_id' => $o['team_id']];
        $seq = 1;

        // 1) Versioniertes, versendetes Angebot
        if ($o = $opp('Neubesegelung „Schwarze Möwe“')) {
            $qid = $this->db->insert('quotes', ['tenant_id' => $tid, 'opportunity_id' => $o['id'], 'company_id' => $o['company_id'],
                'number' => sprintf('A-%s-%03d', $year, $seq++), 'title' => 'Neubesegelung Dreimaster „Schwarze Möwe“', 'status' => 'sent',
                'current_version' => 2, 'sent_at' => $at(-3), 'created_at' => $at(-9), 'updated_at' => $at(-3)] + $own($o));
            $this->db->insert('quote_versions', ['tenant_id' => $tid, 'quote_id' => $qid, 'version_no' => 1, 'amount_cents' => 1750000, 'currency' => 'EUR',
                'valid_until' => $day(10), 'scope_text' => "Vermessung der Takelage\nFertigung von 6 Segeln aus Leinen\nMontage im Hafen Port Kalmhafen", 'created_at' => $at(-9)]);
            $this->db->insert('quote_versions', ['tenant_id' => $tid, 'quote_id' => $qid, 'version_no' => 2, 'amount_cents' => 1850000, 'currency' => 'EUR',
                'valid_until' => $day(20), 'scope_text' => "Vermessung der Takelage\nFertigung von 6 Segeln aus doppeltem Leinen (Sturmausführung)\nMontage im Hafen Port Kalmhafen\nNachkontrolle nach der ersten Ausfahrt", 'created_at' => $at(-3)]);
        }

        // 2) Angenommenes Angebot → Auftrag → Beratungsprojekt
        if ($o = $opp('Werkstattorganisation Goldriegel')) {
            $scope = "Bestandsaufnahme der Werkstattabläufe\nNeues Werkstattlayout für die Schatzkistenfertigung\nSchulung des Werkstattteams";
            $qid = $this->db->insert('quotes', ['tenant_id' => $tid, 'opportunity_id' => $o['id'], 'company_id' => $o['company_id'],
                'number' => sprintf('A-%s-%03d', $year, $seq++), 'title' => 'Werkstattorganisation Schatzkisten-Manufaktur', 'status' => 'accepted',
                'current_version' => 1, 'sent_at' => $at(-20), 'decided_at' => $at(-11), 'created_at' => $at(-25), 'updated_at' => $at(-11)] + $own($o));
            $vid = $this->db->insert('quote_versions', ['tenant_id' => $tid, 'quote_id' => $qid, 'version_no' => 1, 'amount_cents' => (int)$o['amount_cents'],
                'currency' => 'EUR', 'valid_until' => $day(-5), 'scope_text' => $scope, 'created_at' => $at(-25)]);
            $orderId = $this->db->insert('orders', ['tenant_id' => $tid, 'opportunity_id' => $o['id'], 'quote_id' => $qid, 'quote_version_id' => $vid,
                'company_id' => $o['company_id'], 'number' => sprintf('AU-%s-001', $year), 'title' => $o['title'], 'amount_cents' => (int)$o['amount_cents'],
                'currency' => 'EUR', 'status' => 'in_progress', 'ordered_at' => $at(-10), 'created_at' => $at(-10), 'updated_at' => $at(-10)] + $own($o));
            $pid = $this->db->insert('projects', ['tenant_id' => $tid, 'order_id' => $orderId, 'company_id' => $o['company_id'], 'title' => $o['title'],
                'scope_text' => $scope, 'start_date' => $day(-8), 'end_date' => $day(21), 'status' => 'active', 'created_at' => $at(-10), 'updated_at' => $at(-8)] + $own($o));
            foreach ([['Bestandsaufnahme abgeschlossen', -2, true], ['Werkstattlayout abgestimmt', 8, false], ['Schulung Werkstattteam', 18, false]] as $i => [$t, $d, $done]) {
                $this->db->insert('milestones', ['tenant_id' => $tid, 'project_id' => $pid, 'title' => $t, 'due_date' => $day($d),
                    'done_at' => $done ? $at($d) : null, 'position' => $i + 1, 'created_at' => $ts]);
            }
            // Bestehende Demo-Aufgabe „Projektübergabe …“ dem Projekt zuordnen, Wiedervorlage vor Projektende ergänzen
            $this->db->run("UPDATE activities SET project_id = ? WHERE tenant_id = ? AND opportunity_id = ? AND type = 'task' AND subject LIKE 'Projektübergabe%'", [$pid, $tid, $o['id']]);
            $this->db->insert('activities', ['tenant_id' => $tid, 'type' => 'task', 'subject' => 'Wiedervorlage vor Projektende: Abschlussgespräch und Folgebedarf klären',
                'due_at' => $at(14), 'priority' => 'normal', 'project_id' => $pid, 'company_id' => $o['company_id'], 'team_id' => $o['team_id'],
                'created_at' => $ts, 'updated_at' => $ts]);
            $this->db->insert('activities', ['tenant_id' => $tid, 'type' => 'meeting', 'subject' => 'Kickoff in der Werkstatt Nebelbucht', 'done_at' => $at(-8),
                'project_id' => $pid, 'company_id' => $o['company_id'], 'team_id' => $o['team_id'], 'priority' => 'normal', 'created_at' => $ts, 'updated_at' => $ts]);
        }
    }

    public function fill(int $tid): void
    {
        $now = time();
        $at = static fn(int $days, int $hour = 10) => gmdate('Y-m-d H:i:s', strtotime(gmdate('Y-m-d', $now + $days * 86400) . sprintf(' %02d:00:00', $hour)));
        $date = static fn(int $days) => gmdate('Y-m-d', $now + $days * 86400);
        $ts = gmdate('Y-m-d H:i:s', $now);
        $team = (int)$this->db->value('SELECT id FROM teams WHERE tenant_id = ? ORDER BY id LIMIT 1', [$tid]);
        $stages = [];
        foreach ($this->db->all('SELECT id, name, probability, pipeline_id FROM pipeline_stages WHERE tenant_id = ?', [$tid]) as $s) {
            $stages[$s['name']] = $s;
        }
        $base = ['tenant_id' => $tid, 'team_id' => $team, 'created_at' => $ts, 'updated_at' => $ts];

        $co = [];
        foreach ([
            ['Segelmacherei Sturmvogel', 'Segel & Takelage', 'Port Kalmhafen', 'https://sturmvogel.example.com'],
            ['Kartenservice Kompassrose', 'Seekarten & Navigation', 'Nebelbucht', 'https://kompassrose.example.com'],
            ['Hafenlogistik Ankerplatz', 'Logistik', 'Port Kalmhafen', 'https://ankerplatz.example.com'],
            ['Kombüse Salzhering', 'Proviant', 'Schildkröteninsel', null],
            ['Schatzkisten-Manufaktur Goldriegel', 'Handwerk', 'Nebelbucht', 'https://goldriegel.example.com'],
        ] as [$name, $industry, $city, $web]) {
            $co[$name] = $this->db->insert('companies', $base + ['name' => $name, 'industry' => $industry, 'city' => $city, 'website' => $web]);
        }

        $ct = [];
        foreach ([
            ['Anne', 'Salzwasser', 'Segelmacherei Sturmvogel', 'Meisterin der Segelmacherei'],
            ['Jakob', 'Krähennest', 'Segelmacherei Sturmvogel', 'Ausguck & Einkauf'],
            ['Greta', 'Planke', 'Kartenservice Kompassrose', 'Kartografin'],
            ['Hein', 'Tauwerk', 'Hafenlogistik Ankerplatz', 'Hafenmeister'],
            ['Mareike', 'Kielholer', 'Kombüse Salzhering', 'Smutje'],
            ['Ole', 'Backbord', 'Schatzkisten-Manufaktur Goldriegel', 'Werkstattleiter'],
        ] as [$first, $last, $company, $pos]) {
            $email = strtolower(strtr($first . '.' . $last, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue'])) . '@example.com';
            $ct[$last] = $this->db->insert('contacts', $base + ['first_name' => $first, 'last_name' => $last, 'email' => $email,
                'phone' => '+49 000 0000' . random_int(100, 999), 'position' => $pos, 'company_id' => $co[$company]]);
        }

        // Leads: neu und qualifiziert
        $leadNew1 = $this->db->insert('leads', $base + ['title' => 'Entersicherung für die Flotte der Möwenbucht', 'company_name' => 'Reederei Möwenbucht',
            'contact_name' => 'Kapitänin Ida Wellenreiter', 'email' => 'ida@moewenbucht.example.com', 'source' => 'Hafenmesse', 'status' => 'new',
            'priority' => 'high', 'next_action' => 'Erstgespräch vereinbaren', 'next_action_at' => $at(1)]);
        $this->db->insert('leads', $base + ['title' => 'Papageien-Pflegeschulung für Bordpersonal', 'company_name' => 'Vogelwarte Kreischfels',
            'contact_name' => 'Pit Federbusch', 'email' => 'pit@kreischfels.example.com', 'source' => 'Empfehlung', 'status' => 'new',
            'priority' => 'normal']);
        $leadQual = $this->db->insert('leads', $base + ['title' => 'Schatzkarten-Digitalisierung', 'company_name' => 'Kartenservice Kompassrose',
            'contact_name' => 'Greta Planke', 'email' => 'greta.planke@example.com', 'source' => 'Website', 'status' => 'qualified',
            'priority' => 'high', 'next_action' => 'Angebot skizzieren', 'next_action_at' => $at(3), 'company_id' => $co['Kartenservice Kompassrose'],
            'contact_id' => $ct['Planke']]);
        $this->db->insert('leads', $base + ['title' => 'Kanonenpolitur im Abo', 'company_name' => 'Fort Donnerhall', 'source' => 'Kaltakquise',
            'status' => 'disqualified', 'priority' => 'low', 'notes' => 'Kein Bedarf – Fort setzt auf Diplomatie.']);

        // Chancen: offen, gewonnen, verloren
        $opp = static fn(string $title, string $stage, int $amount, ?int $company, ?int $contact, array $extra = []) => [
            'title' => $title, 'stage' => $stage, 'amount' => $amount, 'company' => $company, 'contact' => $contact, 'extra' => $extra];
        $opps = [];
        foreach ([
            $opp('Neubesegelung „Schwarze Möwe“', 'Angebot', 1850000, $co['Segelmacherei Sturmvogel'], $ct['Salzwasser'],
                ['expected_close_date' => $date(14), 'next_action' => 'Angebotsversion 2 nachfassen', 'next_action_at' => $at(2)]),
            $opp('Lagerberatung Rumfässer', 'Bedarfsanalyse', 620000, $co['Hafenlogistik Ankerplatz'], $ct['Tauwerk'],
                ['expected_close_date' => $date(30)]),
            $opp('Prozessberatung Kombüse', 'Erstgespräch', 240000, $co['Kombüse Salzhering'], $ct['Kielholer'],
                ['expected_close_date' => $date(45), 'next_action' => 'Bestandsaufnahme an Bord', 'next_action_at' => $at(-3)]),
            $opp('Werkstattorganisation Goldriegel', 'Gewonnen', 980000, $co['Schatzkisten-Manufaktur Goldriegel'], $ct['Backbord'],
                ['expected_close_date' => $date(-10), 'won_at' => $at(-10), 'closed_at' => $at(-10)]),
            $opp('Routenoptimierung Nebelbucht', 'Verloren', 450000, $co['Kartenservice Kompassrose'], $ct['Planke'],
                ['expected_close_date' => $date(-20), 'closed_at' => $at(-20), 'lost_reason' => 'Budget in die Kanonenreparatur geflossen']),
        ] as $o) {
            $s = $stages[$o['stage']];
            $opps[$o['title']] = $this->db->insert('opportunities', $base + [
                'title' => $o['title'], 'company_id' => $o['company'], 'contact_id' => $o['contact'], 'pipeline_id' => $s['pipeline_id'],
                'stage_id' => $s['id'], 'amount_cents' => $o['amount'], 'currency' => 'EUR', 'probability' => $s['probability'],
            ] + $o['extra']);
        }

        // Aktivitäten: abgeschlossen, überfällig, kommend, Wiedervorlage Folgegeschäft
        $act = function (array $a) use ($base): void {
            $this->db->insert('activities', $base + ['priority' => 'normal'] + $a);
        };
        $act(['type' => 'call', 'subject' => 'Telefonat: Segeltuchqualitäten besprochen', 'body' => 'Kundin wünscht Sturmsegel aus doppeltem Leinen.',
            'done_at' => $at(-5), 'company_id' => $co['Segelmacherei Sturmvogel'], 'contact_id' => $ct['Salzwasser'], 'opportunity_id' => $opps['Neubesegelung „Schwarze Möwe“']]);
        $act(['type' => 'meeting', 'subject' => 'Werkstattbegehung Goldriegel', 'done_at' => $at(-15),
            'company_id' => $co['Schatzkisten-Manufaktur Goldriegel'], 'opportunity_id' => $opps['Werkstattorganisation Goldriegel']]);
        $act(['type' => 'note', 'subject' => 'Notiz: Entscheider ist der Quartiermeister', 'done_at' => $at(-2),
            'company_id' => $co['Hafenlogistik Ankerplatz'], 'opportunity_id' => $opps['Lagerberatung Rumfässer']]);
        $act(['type' => 'email', 'subject' => 'Angebotsversion 1 per Flaschenpost bestätigt', 'done_at' => $at(-7),
            'company_id' => $co['Segelmacherei Sturmvogel'], 'opportunity_id' => $opps['Neubesegelung „Schwarze Möwe“']]);
        $act(['type' => 'task', 'subject' => 'Bestandsaufnahme Kombüse vorbereiten', 'due_at' => $at(-3), 'priority' => 'high',
            'company_id' => $co['Kombüse Salzhering'], 'opportunity_id' => $opps['Prozessberatung Kombüse']]);
        $act(['type' => 'task', 'subject' => 'Lead qualifizieren: Möwenbucht', 'due_at' => $at(-1), 'lead_id' => $leadNew1]);
        $act(['type' => 'task', 'subject' => 'Angebotsskizze Schatzkarten-Digitalisierung', 'due_at' => $at(0, 15), 'lead_id' => $leadQual]);
        $act(['type' => 'task', 'subject' => 'Projektübergabe Werkstattorganisation', 'due_at' => $at(4),
            'company_id' => $co['Schatzkisten-Manufaktur Goldriegel'], 'opportunity_id' => $opps['Werkstattorganisation Goldriegel']]);
        $act(['type' => 'task', 'subject' => 'Wiedervorlage Folgegeschäft: Werkzeugschränke für Goldriegel', 'due_at' => $at(60), 'priority' => 'low',
            'body' => 'Nach Projektabschluss Bedarf an weiterer Werkstattberatung prüfen.', 'company_id' => $co['Schatzkisten-Manufaktur Goldriegel']]);
    }

    /**
     * Demo-Ergänzung (Schritt demo-full-v1) für Marketing, Vertrieb und Service. Nur Testmandant, nur example.com-Adressen;
     * der Testmandant versendet ohnehin keine Mails (E-016).
     */
    public function fillFull(int $tid): void
    {
        if (!(int)$this->db->value('SELECT is_demo FROM tenants WHERE id = ?', [$tid])) {
            throw new \RuntimeException('Demo-Ergänzung nur im Testmandanten.');
        }
        $db = $this->db;
        $now = time();
        $ts = gmdate('Y-m-d H:i:s', $now);
        $at = static fn(int $d, int $h = 9) => gmdate('Y-m-d H:i:s', $now + $d * 86400 + ($h - 9) * 3600);
        $day = static fn(int $d) => gmdate('Y-m-d', $now + $d * 86400);
        $std = ['created_at' => $ts, 'updated_at' => $ts];
        $owner = $db->value('SELECT owner_user_id FROM companies WHERE tenant_id = ? AND owner_user_id IS NOT NULL ORDER BY id LIMIT 1', [$tid]);
        $team = $db->value('SELECT id FROM teams WHERE tenant_id = ? ORDER BY id LIMIT 1', [$tid]);
        $own = ['owner_user_id' => $owner ? (int)$owner : null, 'team_id' => $team ? (int)$team : null];

        // Einwilligungen für einige Demo-Kontakte (synthetisch, Herkunft dokumentiert)
        $contacts = $db->all('SELECT id FROM contacts WHERE tenant_id = ? AND deleted_at IS NULL ORDER BY id', [$tid]);
        foreach (array_slice($contacts, 0, max(1, intdiv(count($contacts), 2))) as $c) {
            \App\Marketing\Consent::set($db, $tid, (int)$c['id'], null, 'granted', 'Demo: Anmeldung am Messestand Hafenfest', null);
        }
        $db->run("UPDATE contacts SET city = 'Port Kalmhafen' WHERE tenant_id = ? AND city IS NULL", [$tid]);

        // Produkte
        $products = [];
        foreach ([['Takelage-Check (Pauschale)', 'TK-01', 49000, 'none'], ['Segelwartung im Abo', 'SW-12', 12900, 'monthly'], ['Kanonen-Sicherheitsprüfung', 'KS-01', 89000, 'yearly']] as [$n, $sku, $p, $rec]) {
            $products[$sku] = $db->insert('products', ['tenant_id' => $tid, 'name' => $n, 'sku' => $sku, 'unit' => 'Stück', 'price_cents' => $p, 'currency' => 'EUR',
                'tax_rate' => 19, 'recurring' => $rec, 'is_active' => 1] + $own + $std);
        }

        // Zielgruppe, Vorlage, Kampagne mit Ablauf
        $seg = $db->insert('segments', ['tenant_id' => $tid, 'name' => 'Kapitäne mit Einwilligung', 'entity' => 'contact', 'match_mode' => 'all',
            'rules' => json_encode([['field' => 'email_consent', 'op' => 'eq', 'value' => 'granted']]), 'description' => 'Demo-Zielgruppe'] + $std);
        $tpl = $db->insert('message_templates', ['tenant_id' => $tid, 'name' => 'Einladung Hafenfest', 'channel' => 'email', 'subject' => 'Ahoi {{first_name}} – Einladung zum Hafenfest',
            'body' => "Ahoi {{first_name}} {{last_name}},\n\nwir laden Sie zum Hafenfest mit Segelvorführung ein.\nAnmeldung: https://example.com/hafenfest\n\nIhr Team von {{tenant}}"] + $std);
        $camp = $db->insert('campaigns', ['tenant_id' => $tid, 'name' => 'Hafenfest Frühjahr', 'type' => 'event', 'status' => 'planned',
            'objective' => '10 Termine für Segelwartung im Abo', 'start_date' => $day(7), 'end_date' => $day(60), 'budget_cents' => 150000,
            'expected_revenue_cents' => 1200000, 'currency' => 'EUR', 'segment_id' => $seg] + $own + $std);
        foreach ([['Einladung', 'email', ['template_id' => $tpl]], ['Bedenkzeit', 'wait', ['days' => 5]],
                  ['Reagiert?', 'condition', ['if_status' => ['responded', 'registered'], 'then' => 'continue', 'else' => 'stop']],
                  ['Termin vereinbaren', 'task', ['subject' => '{{name}} anrufen: Termin Segelwartung', 'due_days' => 2]]] as $i => [$name, $type, $cfg]) {
            $db->insert('campaign_steps', ['tenant_id' => $tid, 'campaign_id' => $camp, 'position' => $i + 1, 'name' => $name, 'type' => $type, 'config' => json_encode($cfg)] + $std);
        }
        $ids = \App\Marketing\Segments::ids($db, $tid, $db->one('SELECT * FROM segments WHERE id = ?', [$seg]));
        \App\Marketing\Campaigns::enroll($db, $tid, $camp, $ids, [], 'segment');

        // Vertrag mit Verlängerung in ~2 Monaten
        $co = $db->one('SELECT id, name FROM companies WHERE tenant_id = ? AND deleted_at IS NULL ORDER BY id LIMIT 1', [$tid]);
        if ($co) {
            $db->run("UPDATE companies SET customer_status = 'customer' WHERE tenant_id = ? AND id = ?", [$tid, $co['id']]);
            $db->insert('contracts', ['tenant_id' => $tid, 'number' => 'V-' . gmdate('Y') . '-001', 'title' => 'Segelwartung im Abo – ' . $co['name'],
                'company_id' => $co['id'], 'product_id' => $products['SW-12'], 'status' => 'active', 'start_date' => $day(-300), 'end_date' => $day(65),
                'auto_renew' => 1, 'renewal_term_months' => 12, 'notice_period_days' => 30, 'billing_interval' => 'monthly', 'value_cents' => 12900, 'currency' => 'EUR'] + $own + $std);
        }

        // Tickets und Wissensartikel
        $contact = $db->one('SELECT id, company_id, email FROM contacts WHERE tenant_id = ? AND deleted_at IS NULL ORDER BY id LIMIT 1', [$tid]);
        $n = 1;
        foreach ([['Segel reißt bei Windstärke 6', 'high', 'open', -1], ['Frage zur Rechnung Takelage-Check', 'normal', 'pending', -3], ['Kanonenrohr klemmt', 'urgent', 'new', 0]] as [$subj, $prio, $status, $d]) {
            [$first, $res] = \App\Service\Cases::dueDates($db, $tid, $prio, $at($d));
            $cid = $db->insert('cases', ['tenant_id' => $tid, 'number' => sprintf('T-%s-%03d', gmdate('Y'), $n++), 'subject' => $subj, 'description' => 'Demo-Anliegen: ' . $subj,
                'status' => $status, 'priority' => $prio, 'channel' => 'email', 'company_id' => $contact['company_id'] ?? null, 'contact_id' => $contact['id'] ?? null,
                'requester_email' => $contact['email'] ?? 'kunde@example.com', 'assignee_user_id' => $own['owner_user_id'], 'first_response_due_at' => $first, 'resolution_due_at' => $res,
                'first_responded_at' => $status === 'new' ? null : $at($d, 11), 'created_at' => $at($d), 'updated_at' => $at($d)] + $own);
            $db->insert('case_messages', ['tenant_id' => $tid, 'case_id' => $cid, 'direction' => 'in', 'from_email' => $contact['email'] ?? 'kunde@example.com',
                'body' => 'Ahoi, ' . $subj . '. Bitte um schnelle Hilfe!', 'created_at' => $at($d), 'updated_at' => $at($d)]);
        }
        foreach ([['Segelriss: Sofortmaßnahmen an Bord', 'Segel', "1. Segel bergen.\n2. Riss mit Segelflicken sichern.\n3. Termin für Reparatur in der Werkstatt vereinbaren."],
                  ['Rechnungsfragen: Ansprechpartner und Fristen', 'Abrechnung', 'Rechnungen sind innerhalb von 14 Tagen zahlbar. Rückfragen beantwortet die Buchhaltung.']] as [$t, $cat, $body]) {
            $db->insert('kb_articles', ['tenant_id' => $tid, 'title' => $t, 'body' => $body, 'category' => $cat, 'status' => 'published'] + $own + $std);
        }
    }

    /**
     * Demo-Ergänzung (Schritt demo-luecken-v1): Angebotspositionen, Dokumentangaben, Textbausteine, öffentliche Hilfe, eigene Felder,
     * zweite Pipeline. Nur Testmandant, nur erfundene Daten.
     */
    public function fillLuecken(int $tid): void
    {
        if (!(int)$this->db->value('SELECT is_demo FROM tenants WHERE id = ?', [$tid])) {
            throw new \RuntimeException('Demo-Ergänzung nur im Testmandanten.');
        }
        $db = $this->db;
        $now = gmdate('Y-m-d H:i:s');
        foreach (['doc_sender' => "Tom Kyle – der Fachmarkt für Piratenbedarf\nKai 7, 99999 Port Kalmhafen\nangebote@example.com",
                  'doc_footer' => "Bankverbindung: Piratenbank Kalmhafen · IBAN DE00 0000 0000 0000 0000 00 (Beispiel)\nUSt-IdNr.: DE000000000 (Beispiel)",
                  'quote_terms' => "Zahlbar innerhalb von 14 Tagen ohne Abzug. Lieferung nach Absprache. Es gelten unsere Liefer- und Zahlungsbedingungen.",
                  'business_hours' => '1-5 08:00-17:00'] as $k => $v) {
            \App\Support\Settings::set($db, $tid, $k, $v);
        }
        // Positionen für die aktuelle Version des ersten Angebots
        $q = $db->one('SELECT q.id, v.id AS vid FROM quotes q JOIN quote_versions v ON v.tenant_id = q.tenant_id AND v.quote_id = q.id AND v.version_no = q.current_version
                       WHERE q.tenant_id = ? ORDER BY q.id LIMIT 1', [$tid]);
        if ($q && !$db->value('SELECT 1 FROM quote_items WHERE tenant_id = ? AND quote_version_id = ?', [$tid, $q['vid']])) {
            $items = [['Vermessung der Takelage', 1000, 120000, 0, 19], ['Segel aus doppeltem Leinen (Sturmausführung)', 6000, 260000, 5, 19],
                      ['Montage im Hafen', 2000, 85000, 0, 19], ['Seekarte „Port Kalmhafen“ (Druckwerk)', 1000, 4990, 0, 7]];
            $rows = [];
            foreach ($items as [$d, $qty, $price, $disc, $tax]) {
                $rows[] = ['product_id' => null, 'description' => $d, 'unit' => null, 'quantity_milli' => $qty, 'unit_price_cents' => $price, 'discount_pct' => $disc, 'tax_rate' => $tax,
                    'total_cents' => \App\Sales\QuoteItems::lineTotal($qty, $price, $disc)];
            }
            \App\Sales\QuoteItems::save($db, $tid, (int)$q['vid'], $rows);
            $db->run('UPDATE quote_versions SET amount_cents = ? WHERE tenant_id = ? AND id = ?', [\App\Sales\QuoteItems::totals($rows)['net'], $tid, $q['vid']]);
        }
        foreach ([['Eingangsbestätigung', "Ahoi {{name}},\n\nvielen Dank für Ihre Nachricht zu {{ticket}}. Wir melden uns innerhalb eines Werktags.\n\nMit seemännischen Grüßen\n{{agent}}"],
                  ['Rückfrage Foto', "Ahoi {{name}},\n\nkönnten Sie uns ein Foto der Schadstelle schicken? Antworten Sie einfach auf diese Mail.\n\n{{agent}}"]] as [$t, $b]) {
            $db->insert('text_snippets', ['tenant_id' => $tid, 'title' => $t, 'body' => $b, 'created_at' => $now, 'updated_at' => $now]);
        }
        $db->run("UPDATE kb_articles SET is_public = 1 WHERE tenant_id = ? AND category = 'Segel'", [$tid]);
        $db->insert('custom_fields', ['tenant_id' => $tid, 'resource' => 'company', 'field_key' => 'heimathafen', 'label' => 'Heimathafen', 'type' => 'text', 'position' => 1, 'created_at' => $now]);
        $db->insert('custom_fields', ['tenant_id' => $tid, 'resource' => 'company', 'field_key' => 'flottengroesse', 'label' => 'Flottengröße', 'type' => 'select',
            'options' => "1 Schiff\n2–5 Schiffe\nmehr als 5", 'position' => 2, 'created_at' => $now]);
    }

    /** E-036: Textbausteine mit Gültigkeit und Bereich im Testmandanten (Signatur, befristeter Hinweis, Vertriebsbaustein). */
    public function fillTextbausteine(int $tid): void
    {
        $db = $this->db;
        $now = utc_now();
        $year = (int)gmdate('Y');
        $firstArea = $db->value("SELECT id FROM areas WHERE tenant_id = ? AND kind IN ('service', 'both') ORDER BY kind = 'service' DESC, position, id LIMIT 1", [$tid]);
        foreach ([['Signatur', "{{tenant}} · Hafenstraße 1 · 00000 Kalmhafen\nhttps://www.example.com", 'all', null, null, null, 10],
                  ['Hinweis Betriebsferien', "Bitte beachten Sie: Vom 24.12.$year bis 06.01." . ($year + 1) . " sind wir nur eingeschränkt erreichbar.", 'service', $firstArea, "$year-12-01", ($year + 1) . '-01-06', 0],
                  ['Angebot nachfassen', "Guten Tag {{name}},\n\nhaben Sie unser Angebot schon prüfen können? Gern beantworte ich Ihre Fragen.\n\nViele Grüße\n{{agent}}", 'sales', null, null, null, 0]] as [$t, $b, $ch, $area, $from, $until, $pos]) {
            $db->insert('text_snippets', ['tenant_id' => $tid, 'title' => $t, 'body' => $b, 'mode' => $t === 'Angebot nachfassen' ? 'insert' : 'append', 'channel' => $ch,
                'area_id' => $area ?: null, 'valid_from' => $from, 'valid_until' => $until, 'position' => $pos, 'created_at' => $now, 'updated_at' => $now]);
        }
    }
}
