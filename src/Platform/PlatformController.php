<?php
declare(strict_types=1);

namespace App\Platform;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Response;
use App\Support\Logo;
use App\Tenancy\Invitations;
use App\Tenancy\Provisioner;
use App\Tenancy\TenantDeleter;

/**
 * Betreiberbereich: Mandanten anlegen, Status ändern. Zeigt nur technische Metadaten –
 * kein Zugriff auf CRM-Inhalte der Mandanten.
 */
final class PlatformController
{
    public const STATUS = ['trial' => 'Testphase', 'active' => 'Aktiv', 'suspended' => 'Gesperrt', 'cancelled' => 'Gekündigt'];

    public function index(Ctx $c): Response
    {
        $rows = $c->db()->all(
            "SELECT t.id, t.slug, t.name, t.status, t.is_demo, t.plan, t.created_at,
               (SELECT COUNT(*) FROM memberships m WHERE m.tenant_id = t.id AND m.status = 'active') AS members
             FROM tenants t ORDER BY t.created_at"
        );
        return $c->render('platform/index', ['title' => 'Plattformbetrieb', 'rows' => $rows]);
    }

    public function create(Ctx $c, array $row = [], ?string $error = null): Response
    {
        return $c->render('platform/form', ['title' => 'Mandant anlegen', 'row' => $row, 'error' => $error], $error ? 422 : 200);
    }

    /** Geführte Anlage: Mandant + Standardrollen/Pipeline/Team + Einladung der ersten Administration. */
    public function store(Ctx $c): Response
    {
        $name = $c->req->input('name');
        $slug = $c->req->input('slug') ?: slugify($name);
        $email = $c->req->input('admin_email');
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->create($c, $c->req->post, 'Bitte Namen und eine gültige E-Mail-Adresse der ersten Administration angeben.');
        }
        if ($c->db()->value('SELECT 1 FROM tenants WHERE slug = ?', [$slug])) {
            return $this->create($c, $c->req->post, 'Dieses Kürzel ist bereits vergeben.');
        }
        $status = $c->req->input('status') === 'trial' ? 'trial' : 'active';
        try {
            $prov = new Provisioner($c->db());
            $tid = $prov->create(mb_substr($name, 0, 190), $slug, $c->req->input('is_demo') === '1', 'pilot', $status);
        } catch (\InvalidArgumentException) {
            return $this->create($c, $c->req->post, 'Das Kürzel darf nur Kleinbuchstaben, Ziffern und Bindestriche enthalten (2–59 Zeichen).');
        }
        $svc = new Invitations($c->db(), $c->app->cfg, $c->app->mailer);
        $inv = $svc->create($tid, $email, $prov->roleId($tid, 'admin'), $c->userId());
        $res = $svc->send($inv['id'], $inv['token']);
        (new Audit($c->db()))->platform($c->userId(), 'tenant.created', $tid, ['slug' => $slug, 'invite_send' => $res['accepted'] ? 'accepted' : 'failed']);
        $c->flash($res['accepted'] ? 'success' : 'error', $res['accepted']
            ? "Mandant „{$name}“ angelegt. Einladung an den Mailserver übergeben."
            : "Mandant „{$name}“ angelegt, Einladung konnte nicht versendet werden ({$res['info']}).");
        return $c->redirect('/platform');
    }

    public function status(Ctx $c): Response
    {
        $status = $c->req->input('status');
        if (!isset(self::STATUS[$status])) {
            throw new HttpException(422, 'Unbekannter Status.');
        }
        $n = $c->db()->run('UPDATE tenants SET status = ?, updated_at = ? WHERE id = ?', [$status, utc_now(), $c->id()])->rowCount();
        if ($n !== 1) {
            throw new HttpException(404, 'Mandant nicht gefunden.');
        }
        (new Audit($c->db()))->platform($c->userId(), 'tenant.status', $c->id(), ['status' => $status]);
        $c->flash('success', 'Status geändert: ' . self::STATUS[$status] . '.');
        return $c->redirect('/platform');
    }

    /**
     * Bestätigungsseite für das endgültige Löschen (E-034). Zeigt nur Metadaten (Zeilen je Tabelle, Dateien),
     * keine Inhalte. Nur Testmandanten sowie gesperrte oder gekündigte Mandanten.
     */
    public function deleteForm(Ctx $c, ?string $error = null, int $status = 200): Response
    {
        $tenant = $c->db()->one('SELECT id, slug, name, status, is_demo, created_at FROM tenants WHERE id = ?', [$c->id()]);
        if (!$tenant) {
            throw new HttpException(404, 'Mandant nicht gefunden.');
        }
        $del = new TenantDeleter($c->db(), (string)$c->app->cfg['storage']);
        return $c->render('platform/delete', ['title' => 'Mandant endgültig löschen', 'tenant' => $tenant, 'error' => $error,
            'blocker' => TenantDeleter::blocker($tenant), 'keySet' => strlen($this->opsKey($c)) >= 32,
            'counts' => $del->counts((int)$tenant['id']), 'files' => $del->fileCount((int)$tenant['id']),
            'days' => $this->backupDays($c)], $status);
    }

    /** Doppelte Bestätigung: Kürzel eintippen + Betriebsschlüssel, dazu die Bestätigung der Unumkehrbarkeit. */
    public function destroy(Ctx $c): Response
    {
        $db = $c->db();
        $tenant = $db->one('SELECT id, slug, name, status, is_demo FROM tenants WHERE id = ?', [$c->id()]);
        if (!$tenant) {
            throw new HttpException(404, 'Mandant nicht gefunden.');
        }
        if ($why = TenantDeleter::blocker($tenant)) {
            return $this->deleteForm($c, $why, 422);
        }
        $key = $this->opsKey($c);
        if (strlen($key) < 32) {
            return $this->deleteForm($c, 'Ohne Betriebsschlüssel in config/app.local.php ist Löschen abgeschaltet.', 422);
        }
        if (!(new Auth($db))->hit('tenant-delete:' . $c->userId(), 5, 600)) {
            throw new HttpException(429, 'Zu viele Versuche. Bitte in zehn Minuten erneut versuchen.');
        }
        $audit = new Audit($db);
        $given = (string)($c->req->post['key'] ?? '');
        if (!hash_equals(hash('sha256', $key), hash('sha256', $given))) {
            $audit->platform($c->userId(), 'tenant.delete_denied', (int)$tenant['id'], ['reason' => 'key']);
            return $this->deleteForm($c, 'Betriebsschlüssel ungültig. Es wurde nichts gelöscht.', 403);
        }
        if (!hash_equals((string)$tenant['slug'], trim((string)($c->req->post['confirm_slug'] ?? '')))) {
            $audit->platform($c->userId(), 'tenant.delete_denied', (int)$tenant['id'], ['reason' => 'slug']);
            return $this->deleteForm($c, 'Das eingetippte Kürzel stimmt nicht. Es wurde nichts gelöscht.', 422);
        }
        if (($c->req->post['confirm_final'] ?? '') !== '1') {
            return $this->deleteForm($c, 'Bitte bestätigen, dass das Löschen nicht rückgängig zu machen ist.', 422);
        }
        try {
            $r = (new TenantDeleter($db, (string)$c->app->cfg['storage']))->delete((int)$tenant['id']);
        } catch (\DomainException $e) {
            return $this->deleteForm($c, $e->getMessage(), 422);
        }
        $audit->platform($c->userId(), 'tenant.deleted', (int)$tenant['id'], ['slug' => $tenant['slug'], 'name' => $tenant['name'],
            'status' => $tenant['status'], 'is_demo' => (int)$tenant['is_demo'], 'rows' => $r['total'], 'tables' => $r['rows'],
            'files' => $r['files'], 'files_moved' => $r['files_moved'], 'backup' => $r['backup'], 'backup_sha256' => $r['sha256'],
            'backup_days' => $this->backupDays($c)]);
        $c->flash('success', "Mandant „{$tenant['name']}“ endgültig gelöscht ({$r['total']} Datensätze, {$r['files']} Dateien). "
            . "Sicherung: storage/backups/tenants/{$r['backup']} (SHA-256 " . substr($r['sha256'], 0, 16) . "…), wird nach "
            . $this->backupDays($c) . ' Tagen automatisch entfernt.' . ($r['files_moved'] ? '' : ' Achtung: Dateien konnten nicht verschoben werden, bitte per FTP prüfen.'));
        return $c->redirect('/platform');
    }

    private function opsKey(Ctx $c): string
    {
        return (string)($c->app->cfg['ops']['key'] ?? '');
    }

    private function backupDays(Ctx $c): int
    {
        return max(1, (int)($c->app->cfg['ops']['tenant_backup_days'] ?? TenantDeleter::BACKUP_DAYS));
    }

    /** Standardlogo der Plattform für Seiten ohne Mandant und für Mandanten ohne eigenes Logo (E-033). */
    public function logo(Ctx $c): Response
    {
        try {
            $key = $c->req->input('remove_logo') === '1' ? '' : Logo::store($c, (array)($c->req->files['logo'] ?? []));
        } catch (HttpException $e) {
            if ($e->status !== 422) {
                throw $e;
            }
            $c->flash('error', $e->getMessage());
            return $c->redirect('/platform#logo');
        }
        Logo::setPlatform($c, $key);
        (new Audit($c->db()))->platform($c->userId(), $key === '' ? 'platform.logo_removed' : 'platform.logo', null);
        $c->flash('success', $key === '' ? 'Standardlogo entfernt.' : 'Standardlogo gespeichert.');
        return $c->redirect('/platform#logo');
    }
}
