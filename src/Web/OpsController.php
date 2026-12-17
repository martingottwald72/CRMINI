<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Auth;
use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Mailer;
use App\Core\Migrator;
use App\Core\Response;
use App\Ops\Tick;

/**
 * Betriebsaufrufe für Hosting ohne Kommandozeile (E-027).
 * Nur mit Betriebsschlüssel aus app.local.php; ohne Schlüssel abgeschaltet (404, fail closed).
 * - GET  /_ops/tick?key=…   Cronjob (ALL-INKL ruft nur Adressen per GET auf) – Ausnahme von Regel 5, siehe E-027
 * - GET  /_ops/migrate      Formular; POST führt ausstehende Migrationen aus (Schlüssel im Formular, CSRF)
 */
final class OpsController
{
    private function key(Ctx $c): string
    {
        $key = (string)($c->app->cfg['ops']['key'] ?? '');
        if (strlen($key) < 32) {
            throw new HttpException(404, 'Seite nicht gefunden.');
        }
        return $key;
    }

    private function check(Ctx $c, string $given): void
    {
        $key = $this->key($c);
        $auth = new Auth($c->db());
        if (!$auth->hit('ops:' . hash('sha256', $c->req->ip), 20, 600)) {
            throw new HttpException(429, 'Zu viele Anfragen. Bitte später erneut versuchen.');
        }
        if (!hash_equals(hash('sha256', $key), hash('sha256', $given))) {
            throw new HttpException(403, 'Betriebsschlüssel ungültig.');
        }
    }

    public function tick(Ctx $c): Response
    {
        $this->check($c, (string)($c->req->query['key'] ?? ''));
        $r = Tick::run($c->db(), new Mailer($c->app->cfg), $c->app->cfg);
        return new Response((string)json_encode(['status' => 'ok', 'result' => $r], JSON_UNESCAPED_UNICODE), 200,
            ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer']);
    }

    public function migrateForm(Ctx $c, ?string $result = null, int $status = 200): Response
    {
        $this->key($c);
        $pending = (new Migrator($c->db()))->pending();
        return $c->render('public/ops-migrate', ['title' => 'Datenbank aktualisieren', 'pending' => $pending, 'result' => $result], $status, 'layout-plain');
    }

    public function migrate(Ctx $c): Response
    {
        $this->check($c, (string)($c->req->post['key'] ?? ''));
        $done = (new Migrator($c->db()))->migrate();
        return $this->migrateForm($c, $done ? 'Ausgeführt: ' . implode(', ', $done) : 'Die Datenbank ist bereits aktuell.');
    }
}
