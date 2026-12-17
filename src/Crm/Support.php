<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Audit;
use App\Core\Ctx;
use App\Core\HttpException;

/** Gemeinsame Bausteine der CRM-Module: Referenzen nur im aktiven Mandanten, Konfliktprüfung, Historie. */
final class Support
{
    /** Aktive Mitglieder des Mandanten (für Zuständigkeit). */
    public static function members(Ctx $c): array
    {
        return $c->db()->all(
            "SELECT u.id, u.name, u.email FROM memberships m JOIN users u ON u.id = m.user_id
             WHERE m.tenant_id = ? AND m.status = 'active' AND u.status = 'active' ORDER BY u.name",
            [$c->tenantId()]
        );
    }

    public static function teams(Ctx $c): array
    {
        return $c->db()->all('SELECT id, name FROM teams WHERE tenant_id = ? ORDER BY name', [$c->tenantId()]);
    }

    /** Verantwortliche nur aus aktiven Mitgliedern dieses Mandanten. */
    public static function member(Ctx $c, string $raw): ?int
    {
        $id = (int)$raw;
        if ($id <= 0) {
            return null;
        }
        $ok = $c->db()->value(
            "SELECT 1 FROM memberships WHERE tenant_id = ? AND user_id = ? AND status = 'active'", [$c->tenantId(), $id]
        );
        if (!$ok) {
            throw new HttpException(422, 'Die gewählte Person gehört nicht zu diesem Mandanten.');
        }
        return $id;
    }

    public static function team(Ctx $c, string $raw): ?int
    {
        $id = (int)$raw;
        if ($id <= 0) {
            return null;
        }
        if (!$c->db()->value('SELECT 1 FROM teams WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $id])) {
            throw new HttpException(422, 'Unbekanntes Team.');
        }
        return $id;
    }

    /** Fremd-ID aus Formular: muss im aktiven Mandanten existieren UND sichtbar sein. */
    public static function ref(Ctx $c, string $resource, string $raw): ?int
    {
        $id = (int)$raw;
        if ($id <= 0) {
            return null;
        }
        try {
            $c->authz()->find($resource, $id);
        } catch (HttpException) {
            throw new HttpException(422, 'Der verknüpfte Datensatz wurde nicht gefunden.');
        }
        return $id;
    }

    /** Bezugsdatensatz nur laden, wenn er im Sichtbereich liegt (für Anzeigen auf fremden Detailseiten). */
    public static function visible(Ctx $c, string $resource, mixed $id, string $cols = 'x.*'): ?array
    {
        if (!$id || !$c->authz()->scope($resource, 'read')) {
            return null;
        }
        [$w, $p] = $c->authz()->scopeSql($resource, 'read', 'x');
        return $c->db()->one("SELECT $cols FROM " . \App\Authz\Authorizer::table($resource) . " x WHERE $w AND x.id = ?", [...$p, (int)$id]);
    }

    /** Standard-Team des Nutzers (erstes Team) für neue Datensätze. */
    public static function defaultTeam(Ctx $c): ?int
    {
        return $c->authz()->teamIds()[0] ?? null;
    }

    /**
     * Zuweisen mit Team-Sichtbereich nur an sich selbst oder an Mitglieder der eigenen Teams – sonst ließe sich der
     * eigene Sichtbereich über eine fremde Person ausweiten. Mandantenweites Zuweisrecht: jedes aktive Mitglied.
     */
    public static function assertAssignable(Ctx $c, string $resource, ?int $uid): void
    {
        if ($uid === null || $uid === $c->userId() || $c->authz()->scope($resource, 'assign') >= \App\Authz\Permissions::SCOPES['tenant']) {
            return;
        }
        $mine = $c->authz()->teamIds();
        $ok = $mine && $c->db()->value(
            'SELECT 1 FROM team_members tm JOIN memberships m ON m.tenant_id = tm.tenant_id AND m.id = tm.membership_id
             WHERE tm.tenant_id = ? AND m.user_id = ? AND m.status = \'active\' AND tm.team_id IN (' . \App\Core\Db::placeholders(count($mine)) . ')', [$c->tenantId(), $uid, ...$mine]);
        if (!$ok) {
            throw new HttpException(422, 'Zuweisen ist nur an Personen aus den eigenen Teams möglich.');
        }
    }

    /**
     * Zuständigkeit setzen: nur mit assign-Recht frei wählbar, sonst eigene Person.
     * @return array{owner_user_id:?int, team_id:?int}
     */
    public static function ownership(Ctx $c, string $resource, ?array $existing = null): array
    {
        $canAssign = $existing ? $c->authz()->can($resource, 'assign', $existing) : $c->authz()->scope($resource, 'assign') > 0;
        if ($canAssign && isset($c->req->post['owner_user_id'])) {
            $owner = self::member($c, $c->req->input('owner_user_id'));
            $team = self::team($c, $c->req->input('team_id'));
            // Zuweisen mit Team-Sichtbereich nur innerhalb der eigenen Teams – sonst ließe sich der eigene Sichtbereich
            // über eine fremde verantwortliche Person (z. B. für die automatische Kampagnenaufnahme) ausweiten.
            $level = $c->authz()->scope($resource, 'assign');
            $changed = !$existing || $owner !== ($existing['owner_user_id'] !== null ? (int)$existing['owner_user_id'] : null)
                || $team !== ($existing['team_id'] !== null ? (int)$existing['team_id'] : null);
            if ($changed && $level < \App\Authz\Permissions::SCOPES['tenant']) {
                if ($team !== null && !in_array($team, $c->authz()->teamIds(), true)) {
                    throw new HttpException(422, 'Zuweisen ist nur an eigene Teams möglich.');
                }
                self::assertAssignable($c, $resource, $owner);
            }
            return ['owner_user_id' => $owner, 'team_id' => $team];
        }
        return $existing
            ? ['owner_user_id' => $existing['owner_user_id'], 'team_id' => $existing['team_id']]
            : ['owner_user_id' => $c->userId(), 'team_id' => self::defaultTeam($c)];
    }

    /** Update mit optimistischer Sperre. false = Konflikt. */
    public static function updateVersioned(Ctx $c, string $table, array $row, array $data): bool
    {
        $sent = (int)$c->req->input('version', '0');
        $data['version'] = (int)$row['version'] + 1;
        $data['updated_at'] = utc_now();
        $n = $c->db()->update($table, $data, 'tenant_id = ? AND id = ? AND version = ?', [$c->tenantId(), (int)$row['id'], $sent]);
        return $n === 1;
    }

    public static function history(Ctx $c, array $refs, string $text): void
    {
        $c->db()->insert('activities', [
            'tenant_id' => $c->tenantId(), 'type' => 'system', 'subject' => mb_substr($text, 0, 190),
            'done_at' => utc_now(), 'owner_user_id' => $c->userId(), 'team_id' => self::defaultTeam($c),
            'company_id' => $refs['company_id'] ?? null, 'contact_id' => $refs['contact_id'] ?? null,
            'lead_id' => $refs['lead_id'] ?? null, 'opportunity_id' => $refs['opportunity_id'] ?? null,
            'project_id' => $refs['project_id'] ?? null,
            'created_at' => utc_now(), 'updated_at' => utc_now(),
        ]);
    }

    /** Verlauf (Aktivitäten) zu einem Datensatz, gefiltert nach Sichtbereich. */
    public static function timeline(Ctx $c, string $column, int $id): array
    {
        [$w, $p] = $c->authz()->scopeSql('activity', 'read', 'a');
        if (!in_array($column, ['company_id', 'contact_id', 'lead_id', 'opportunity_id', 'project_id'], true)) {
            throw new \InvalidArgumentException();
        }
        return $c->db()->all(
            "SELECT a.*, u.name AS assignee_name, o.name AS owner_name FROM activities a
             LEFT JOIN users u ON u.id = a.assignee_user_id LEFT JOIN users o ON o.id = a.owner_user_id
             WHERE $w AND a.$column = ? ORDER BY COALESCE(a.done_at, a.due_at, a.created_at) DESC, a.id DESC LIMIT 100",
            [...$p, $id]
        );
    }

    /**
     * Nächste fortlaufende Nummer je Mandant und Jahr, z. B. A-2026-007. Innerhalb einer Transaktion aufrufen;
     * die UNIQUE-Bedingung (tenant_id, number) fängt parallele Vergabe ab.
     */
    public static function nextNumber(Ctx $c, string $table, string $prefix): string
    {
        if (!in_array($table, ['quotes', 'orders'], true)) {
            throw new \InvalidArgumentException();
        }
        $base = $prefix . '-' . gmdate('Y') . '-';
        $last = $c->db()->value("SELECT number FROM $table WHERE tenant_id = ? AND number LIKE ? ORDER BY LENGTH(number) DESC, number DESC LIMIT 1", [$c->tenantId(), $base . '%']);
        $n = $last ? (int)substr((string)$last, strlen($base)) + 1 : 1;
        return $base . str_pad((string)$n, 3, '0', STR_PAD_LEFT);
    }

    public static function optionalDate(string $v, string $label): ?string
    {
        if ($v === '') {
            return null;
        }
        if (!\DateTimeImmutable::createFromFormat('!Y-m-d', $v)) {
            throw new HttpException(422, "Ungültiges Datum: {$label}.");
        }
        return $v;
    }

    /** Muster für "LIKE ? ESCAPE '!'" (portabel SQLite/MariaDB). */
    public static function like(string $q): string
    {
        return '%' . strtr($q, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
    }

    /**
     * Formularablauf: Validierungsfehler (422) rendern das Formular erneut mit Eingaben statt Fehlerseite.
     */
    public static function form(Ctx $c, callable $action, callable $rerender): \App\Core\Response
    {
        try {
            return $action();
        } catch (HttpException $e) {
            if ($e->status !== 422) {
                throw $e;
            }
            return $rerender($e->getMessage());
        }
    }

    public static function audit(Ctx $c, string $action, string $resource, int $id, array $meta = []): void
    {
        (new Audit($c->db()))->log($c->tenantId(), $c->userId(), $action, $resource, $id, $meta);
    }

    public static function required(string $value, string $label): void
    {
        if ($value === '') {
            throw new HttpException(422, "Bitte „{$label}“ ausfüllen.");
        }
    }

    public static function optionalEmail(string $v): ?string
    {
        if ($v === '') {
            return null;
        }
        if (!filter_var($v, FILTER_VALIDATE_EMAIL)) {
            throw new HttpException(422, 'Die E-Mail-Adresse ist ungültig.');
        }
        return mb_strtolower($v);
    }

    public static function str(Ctx $c, string $key, int $max = 190): ?string
    {
        $v = $c->req->input($key);
        return $v === '' ? null : mb_substr($v, 0, $max);
    }
}
