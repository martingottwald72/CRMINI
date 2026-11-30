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
}
