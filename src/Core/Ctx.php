<?php
declare(strict_types=1);

namespace App\Core;

use App\Authz\Authorizer;

/** Anfragekontext für Handler. */
final class Ctx
{
    public ?array $user = null;
    public ?array $tenant = null;
    public ?Authorizer $authz = null;
    public array $params = [];

    public function __construct(public readonly App $app, public readonly Request $req, public readonly Session $session)
    {
    }

    public function db(): Db
    {
        return $this->app->db;
    }

    public function tenantId(): int
    {
        if (!$this->tenant) {
            throw new \LogicException('Kein Mandantenkontext'); // fail closed
        }
        return (int)$this->tenant['id'];
    }

    public function userId(): int
    {
        return (int)$this->user['id'];
    }

    public function authz(): Authorizer
    {
        return $this->authz ?? throw new \LogicException('Kein Mandantenkontext');
    }

    public function tz(): string
    {
        return $this->tenant['timezone'] ?? $this->app->cfg['timezone_default'];
    }

    public function id(string $name = 'id'): int
    {
        return (int)($this->params[$name] ?? 0);
    }

    /** Pfad im aktiven Mandanten. */
    public function t(string $path = ''): string
    {
        return '/t/' . rawurlencode($this->tenant['slug']) . $path;
    }

    public function redirect(string $to): Response
    {
        return Response::redirect($to);
    }

    public function flash(string $type, string $msg): void
    {
        $this->session->flash($type, $msg);
    }

    /** Mitgliedschaften des Nutzers für den Mandantenwechsler. */
    public function memberships(): array
    {
        if (!$this->user) {
            return [];
        }
        return $this->db()->all(
            "SELECT t.slug, t.name, t.is_demo, t.status FROM memberships m JOIN tenants t ON t.id = m.tenant_id
             WHERE m.user_id = ? AND m.status = 'active' ORDER BY t.name", [$this->userId()]
        );
    }

    public function render(string $template, array $vars = [], int $status = 200, ?string $layout = 'layout'): Response
    {
        $vars += ['title' => '', 'c' => $this, 'flash' => $this->session->takeFlash()];
        try {
            $html = $this->app->view->render($template, $vars, $layout);
        } catch (\Throwable $e) {
            if ($template === 'error') {
                $html = '<!doctype html><title>Fehler</title><p>Ein Fehler ist aufgetreten.</p>';
            } else {
                throw $e;
            }
        }
        return new Response($html, $status);
    }

    public function csrf(): string
    {
        return '<input type="hidden" name="_csrf" value="' . e($this->session->csrfToken()) . '">';
    }
}
