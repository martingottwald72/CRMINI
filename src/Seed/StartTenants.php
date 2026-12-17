<?php
declare(strict_types=1);

namespace App\Seed;

use App\Core\Db;
use App\Core\Mailer;
use App\Tenancy\Invitations;
use App\Tenancy\Provisioner;

/**
 * Versionierter, wiederholbarer Initialisierungsschritt für die beiden Startmandanten.
 * - Sperre gegen parallele Ausführung (locks-Tabelle, PK-Konflikt).
 * - Jeder Teilschritt läuft genau einmal (seed_runs). Ein erneuter Lauf überschreibt nichts,
 *   stellt gelöschte Demo-Daten nicht wieder her und versendet keine bereits versandte Einladung erneut.
 */
final class StartTenants
{
    public const STEP_TENANTS = 'start-tenants-v1';
    public const STEP_DEMO = 'demo-data-v1';
    public const STEP_INVITES = 'start-invitations-v1';
    /** Ergänzt Angebote/Auftrag/Projekt im Testmandanten (neues Modul, keine Wiederherstellung gelöschter Daten). */
    public const STEP_DEMO_QUOTES = 'demo-quotes-v1';
    /** Ergänzt Kampagne, Zielgruppe, Produkte, Vertrag, Tickets, Wissensartikel im Testmandanten. */
    public const STEP_DEMO_FULL = 'demo-full-v1';
    /** Ergänzt Angebotspositionen, Dokumentangaben, Textbausteine, öffentliche Hilfe, eigene Felder im Testmandanten. */
    public const STEP_DEMO_LUECKEN = 'demo-luecken-v1';
    /** Ergänzt Textbausteine mit Gültigkeit, Bereich und automatischem Anhängen (E-036) im Testmandanten. */
    public const STEP_DEMO_SNIPPETS = 'demo-textbausteine-v1';

    public function __construct(private Db $db, private array $cfg, private Mailer $mailer)
    {
    }

    /** @return array<string,string> Protokoll je Schritt (ohne Tokens). */
    public function run(): array
    {
        $log = [];
        $start = $this->cfg['start'];
        if (!$this->acquireLock()) {
            return ['lock' => 'Initialisierung läuft bereits – abgebrochen.'];
        }
        try {
            // 1) Mandanten
            if (!$this->done(self::STEP_TENANTS)) {
                $this->db->tx(function () use ($start): void {
                    $prov = new Provisioner($this->db);
                    if (!$this->tenantId($start['consultancy_slug'])) {
                        $prov->create($start['consultancy_name'], $start['consultancy_slug'], false, 'intern');
                    }
                    if (!$this->tenantId($start['demo_slug'])) {
                        $prov->create($start['demo_name'], $start['demo_slug'], true, 'demo');
                    }
                    $this->mark(self::STEP_TENANTS);
                });
                $log[self::STEP_TENANTS] = 'angelegt';
            } else {
                $log[self::STEP_TENANTS] = 'bereits vorhanden – übersprungen';
            }
            $consultancy = $this->tenantId($start['consultancy_slug']);
            $demo = $this->tenantId($start['demo_slug']);

            // 2) Demo-Daten ausschließlich im Testmandanten
            if (!$this->done(self::STEP_DEMO)) {
                if (!(int)$this->db->value('SELECT is_demo FROM tenants WHERE id = ?', [$demo])) {
                    throw new \RuntimeException('Demo-Mandant ist nicht als Test markiert – Abbruch.');
                }
                $this->db->tx(function () use ($demo): void {
                    (new DemoData($this->db))->fill($demo);
                    $this->mark(self::STEP_DEMO);
                });
                $log[self::STEP_DEMO] = 'Demo-Daten im Testmandanten angelegt';
            } else {
                $log[self::STEP_DEMO] = 'bereits ausgeführt – keine Wiederherstellung';
            }

            // 2b) Demo-Ergänzung für Angebote, Aufträge, Projekte
            if ($demo && $this->done(self::STEP_DEMO) && !$this->done(self::STEP_DEMO_QUOTES)) {
                $this->db->tx(function () use ($demo): void {
                    (new DemoData($this->db))->fillQuotes($demo);
                    $this->mark(self::STEP_DEMO_QUOTES);
                });
                $log[self::STEP_DEMO_QUOTES] = 'Angebote, Auftrag und Projekt im Testmandanten ergänzt';
            } else {
                $log[self::STEP_DEMO_QUOTES] = 'bereits ausgeführt – übersprungen';
            }

            // 2c) Demo-Ergänzung Vollausbau (Marketing, Verträge, Service)
            if ($demo && $this->done(self::STEP_DEMO) && !$this->done(self::STEP_DEMO_FULL)) {
                $this->db->tx(function () use ($demo): void {
                    (new DemoData($this->db))->fillFull($demo);
                    $this->mark(self::STEP_DEMO_FULL);
                });
                $log[self::STEP_DEMO_FULL] = 'Kampagne, Produkte, Vertrag, Tickets und Wissensartikel im Testmandanten ergänzt';
            } else {
                $log[self::STEP_DEMO_FULL] = 'bereits ausgeführt – übersprungen';
            }

            // 2d) Demo-Ergänzung Lückenschluss
            if ($demo && $this->done(self::STEP_DEMO_FULL) && !$this->done(self::STEP_DEMO_LUECKEN)) {
                $this->db->tx(function () use ($demo): void {
                    (new DemoData($this->db))->fillLuecken($demo);
                    $this->mark(self::STEP_DEMO_LUECKEN);
                });
                $log[self::STEP_DEMO_LUECKEN] = 'Angebotspositionen, Textbausteine, öffentliche Hilfe und eigene Felder im Testmandanten ergänzt';
            } else {
                $log[self::STEP_DEMO_LUECKEN] = 'bereits ausgeführt – übersprungen';
            }

            // 2e) Demo-Ergänzung Textbausteine (E-036)
            if ($demo && $this->done(self::STEP_DEMO_LUECKEN) && !$this->done(self::STEP_DEMO_SNIPPETS)) {
                $this->db->tx(function () use ($demo): void {
                    (new DemoData($this->db))->fillTextbausteine($demo);
                    $this->mark(self::STEP_DEMO_SNIPPETS);
                });
                $log[self::STEP_DEMO_SNIPPETS] = 'Textbausteine mit Gültigkeit und Bereich im Testmandanten ergänzt';
            } else {
                $log[self::STEP_DEMO_SNIPPETS] = 'bereits ausgeführt – übersprungen';
            }

            // 3) Einladungen – vorher Isolation prüfen
            $email = mb_strtolower(trim((string)$start['admin_email']));
            if ($this->done(self::STEP_INVITES)) {
                $log[self::STEP_INVITES] = 'bereits ausgeführt – kein erneuter Versand';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $log[self::STEP_INVITES] = 'übersprungen: keine bestätigte Administratoradresse konfiguriert (start.admin_email)';
            } else {
                $this->assertIsolation($consultancy, $demo);
                $svc = new Invitations($this->db, $this->cfg, $this->mailer);
                $prov = new Provisioner($this->db);
                foreach ([$consultancy, $demo] as $tid) {
                    $already = $this->db->value(
                        "SELECT 1 FROM invitations WHERE tenant_id = ? AND email = ? AND (status = 'accepted' OR send_status = 'accepted')", [$tid, $email]
                    );
                    $name = $this->db->value('SELECT name FROM tenants WHERE id = ?', [$tid]);
                    if ($already) {
                        $log["invite:$name"] = 'bereits versendet/eingelöst – übersprungen';
                        continue;
                    }
                    $inv = $svc->create($tid, $email, $prov->roleId($tid, 'admin'), null);
                    $res = $svc->send($inv['id'], $inv['token']);
                    $log["invite:$name"] = $res['accepted'] ? 'vom Mailserver angenommen' : 'FEHLER: ' . $res['info'];
                }
                $this->mark(self::STEP_INVITES);
            }
        } finally {
            $this->releaseLock();
        }
        return $log;
    }

    /** Vor dem Versand: Demo-Daten dürfen nur im Testmandanten liegen. */
    public function assertIsolation(int $consultancy, int $demo): void
    {
        $demoCompanies = array_column($this->db->all('SELECT name FROM companies WHERE tenant_id = ?', [$demo]), 'name');
        $checks = [
            'companies' => ['SELECT COUNT(*) FROM companies WHERE tenant_id = ? AND name IN (' . Db::placeholders(count($demoCompanies)) . ')', $demoCompanies],
            'contacts' => ["SELECT COUNT(*) FROM contacts WHERE tenant_id = ? AND email LIKE '%@example.com'", []],
            'leads' => ["SELECT COUNT(*) FROM leads WHERE tenant_id = ? AND email LIKE '%example.com'", []],
        ];
        foreach ($checks as $table => [$sql, $extra]) {
            if ((int)$this->db->value($sql, [$consultancy, ...$extra]) > 0) {
                throw new \RuntimeException("Isolationsprüfung fehlgeschlagen ($table) – Versand abgebrochen.");
            }
        }
        if (!(int)$this->db->value('SELECT COUNT(*) FROM companies WHERE tenant_id = ?', [$demo])) {
            throw new \RuntimeException('Demo-Daten fehlen im Testmandanten.');
        }
    }

    private function tenantId(string $slug): int
    {
        return (int)$this->db->value('SELECT id FROM tenants WHERE slug = ?', [$slug]);
    }

    private function done(string $step): bool
    {
        return (bool)$this->db->value('SELECT 1 FROM seed_runs WHERE name = ?', [$step]);
    }

    private function mark(string $step): void
    {
        $this->db->insert('seed_runs', ['name' => $step, 'applied_at' => utc_now()]);
    }

    private function acquireLock(): bool
    {
        // Verwaiste Sperren (> 10 min) freigeben
        $this->db->run('DELETE FROM locks WHERE name = ? AND acquired_at < ?', ['seed', gmdate('Y-m-d H:i:s', time() - 600)]);
        try {
            $this->db->insert('locks', ['name' => 'seed', 'acquired_at' => utc_now()]);
            return true;
        } catch (\PDOException) {
            return false;
        }
    }

    private function releaseLock(): void
    {
        $this->db->run('DELETE FROM locks WHERE name = ?', ['seed']);
    }
}
