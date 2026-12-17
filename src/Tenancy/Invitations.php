<?php
declare(strict_types=1);

namespace App\Tenancy;

use App\Core\Audit;
use App\Core\Db;
use App\Core\HttpException;
use App\Core\Mailer;

/**
 * Einladungen: an E-Mail + Mandant + Rolle gebunden, Token zufällig (32 Byte), nur SHA-256 gespeichert,
 * einmalig einlösbar, widerrufbar, befristet. Einlösung nur per POST (Schutz vor Mail-Scannern).
 */
final class Invitations
{
    public function __construct(private Db $db, private array $cfg, private Mailer $mailer)
    {
    }

    /** @return array{id:int, token:string} Token nur für den Versand – nie speichern oder loggen. */
    public function create(int $tenantId, string $email, int $roleId, ?int $invitedBy): array
    {
        $email = mb_strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new HttpException(422, 'Bitte eine gültige E-Mail-Adresse angeben.');
        }
        if (!$this->db->value('SELECT 1 FROM roles WHERE tenant_id = ? AND id = ?', [$tenantId, $roleId])) {
            throw new HttpException(422, 'Unbekannte Rolle.');
        }
        $token = random_token(32);
        $expires = gmdate('Y-m-d H:i:s', time() + 3600 * (int)$this->cfg['invitation_ttl_hours']);
        $id = $this->db->insert('invitations', [
            'tenant_id' => $tenantId, 'email' => $email, 'role_id' => $roleId,
            'token_hash' => hash('sha256', $token), 'status' => 'pending', 'expires_at' => $expires,
            'invited_by_user_id' => $invitedBy, 'send_status' => 'pending', 'created_at' => utc_now(),
        ]);
        (new Audit($this->db))->log($tenantId, $invitedBy, 'invitation.created', 'invitation', $id);
        return ['id' => $id, 'token' => $token];
    }

    /** Versendet die Einladung; protokolliert Status ohne Token. */
    public function send(int $invitationId, string $token): array
    {
        $inv = $this->db->one(
            'SELECT i.*, t.name AS tenant_name, r.name AS role_name FROM invitations i
             JOIN tenants t ON t.id = i.tenant_id JOIN roles r ON r.tenant_id = i.tenant_id AND r.id = i.role_id
             WHERE i.id = ?', [$invitationId]
        );
        $link = rtrim($this->cfg['url'], '/') . '/invite/' . $token;
        $subject = 'Einladung zu CRMini: ' . $inv['tenant_name'];
        $text = "Hallo,\n\nSie wurden in CRMini zum Mandanten „{$inv['tenant_name']}“ eingeladen (Rolle: {$inv['role_name']}).\n\n"
            . "Einladung öffnen und aktiv annehmen:\n$link\n\n"
            . 'Der Link ist bis ' . fmt_dt($inv['expires_at']) . " Uhr gültig und nur einmal verwendbar.\n"
            . "Er berechtigt ausschließlich zum Beitritt zu „{$inv['tenant_name']}“.\n\n"
            . "Falls Sie diese Einladung nicht erwartet haben, ignorieren Sie diese Nachricht.\n";
        $result = $this->mailer->send($inv['email'], $subject, $text);
        $this->db->run('UPDATE invitations SET send_status = ?, sent_at = ? WHERE id = ?', [
            $result['accepted'] ? 'accepted' : 'failed', $result['accepted'] ? utc_now() : null, $invitationId,
        ]);
        return $result;
    }

    /** Neuausstellung (z. B. nach Versandfehler): alter Token wird ungültig. */
    public function reissue(int $tenantId, int $invitationId, ?int $actor): array
    {
        $inv = $this->db->one("SELECT * FROM invitations WHERE tenant_id = ? AND id = ? AND status = 'pending'", [$tenantId, $invitationId]);
        if (!$inv) {
            throw new HttpException(404, 'Einladung nicht gefunden.');
        }
        $this->revoke($tenantId, $invitationId, $actor);
        $new = $this->create($tenantId, $inv['email'], (int)$inv['role_id'], $actor);
        return $new + ['result' => $this->send($new['id'], $new['token'])];
    }

    public function revoke(int $tenantId, int $invitationId, ?int $actor): void
    {
        $this->db->run("UPDATE invitations SET status = 'revoked' WHERE tenant_id = ? AND id = ? AND status = 'pending'", [$tenantId, $invitationId]);
        (new Audit($this->db))->log($tenantId, $actor, 'invitation.revoked', 'invitation', $invitationId);
    }

    /** Gültige, offene Einladung zum Token – sonst null. Löst NICHT ein. */
    public function findValid(string $token): ?array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{40,60}$/', $token)) {
            return null;
        }
        $inv = $this->db->one(
            "SELECT i.*, t.name AS tenant_name, t.slug AS tenant_slug, t.status AS tenant_status, r.name AS role_name
             FROM invitations i JOIN tenants t ON t.id = i.tenant_id
             JOIN roles r ON r.tenant_id = i.tenant_id AND r.id = i.role_id
             WHERE i.token_hash = ?", [hash('sha256', $token)]
        );
        if (!$inv || $inv['status'] !== 'pending' || $inv['expires_at'] < utc_now() || in_array($inv['tenant_status'], ['suspended', 'cancelled'], true)) {
            return null;
        }
        return $inv;
    }

    /**
     * Löst die Einladung für ein Konto ein, dessen E-Mail der Einladung entspricht.
     * Atomar: Statuswechsel pending→accepted nur einmal möglich.
     */
    public function accept(string $token, int $userId): array
    {
        return $this->db->tx(function (Db $db) use ($token, $userId): array {
            $inv = $this->findValid($token);
            if (!$inv) {
                throw new HttpException(410, 'Diese Einladung ist ungültig, abgelaufen oder bereits verwendet.');
            }
            $user = $db->one('SELECT * FROM users WHERE id = ?', [$userId]);
            if (!$user || $user['email'] !== $inv['email'] || $user['status'] !== 'active') {
                throw new HttpException(403, 'Diese Einladung gehört zu einer anderen E-Mail-Adresse.');
            }
            $changed = $db->run(
                "UPDATE invitations SET status = 'accepted', accepted_by_user_id = ?, accepted_at = ? WHERE id = ? AND status = 'pending'",
                [$userId, utc_now(), $inv['id']]
            )->rowCount();
            if ($changed !== 1) {
                throw new HttpException(410, 'Diese Einladung wurde bereits verwendet.');
            }
            $tid = (int)$inv['tenant_id'];
            $mid = $db->value('SELECT id FROM memberships WHERE tenant_id = ? AND user_id = ?', [$tid, $userId]);
            if (!$mid) {
                $mid = $db->insert('memberships', ['tenant_id' => $tid, 'user_id' => $userId, 'status' => 'active', 'created_at' => utc_now()]);
            } else {
                $db->run("UPDATE memberships SET status = 'active', calendar_token_hash = NULL WHERE tenant_id = ? AND id = ?", [$tid, $mid]);
            }
            $hasRole = $db->value('SELECT 1 FROM membership_roles WHERE tenant_id = ? AND membership_id = ? AND role_id = ?', [$tid, $mid, $inv['role_id']]);
            if (!$hasRole) {
                $db->insert('membership_roles', ['tenant_id' => $tid, 'membership_id' => (int)$mid, 'role_id' => (int)$inv['role_id']]);
            }
            $team = $db->value('SELECT id FROM teams WHERE tenant_id = ? ORDER BY id LIMIT 1', [$tid]);
            if ($team && !$db->value('SELECT 1 FROM team_members WHERE tenant_id = ? AND membership_id = ?', [$tid, $mid])) {
                $db->insert('team_members', ['tenant_id' => $tid, 'team_id' => (int)$team, 'membership_id' => (int)$mid]);
            }
            (new Audit($db))->log($tid, $userId, 'invitation.accepted', 'invitation', (int)$inv['id']);
            return ['tenant_slug' => $inv['tenant_slug'], 'tenant_id' => $tid];
        });
    }
}
