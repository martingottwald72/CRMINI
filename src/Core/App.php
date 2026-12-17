<?php
declare(strict_types=1);

namespace App\Core;

use App\Authz\Authorizer;

/** Kernel: Routing, Sitzung, Mandantenkontext, Rechte, CSRF, Fehlerseiten, Sicherheitsheader. */
final class App
{
    public readonly Db $db;
    public readonly View $view;
    public readonly Mailer $mailer;
    /** @var array<int,array{0:string,1:string,2:callable|array,3:array}> */
    private array $routes = [];

    public function __construct(public readonly array $cfg, ?Db $db = null)
    {
        $this->db = $db ?? Db::fromConfig($cfg);
        $this->view = new View();
        $this->mailer = new Mailer($cfg);
        (require CRMINI_ROOT . '/src/routes.php')($this);
    }

    /**
     * Optionen: auth (bool, Standard true), perm (string), operator (bool),
     * agent (bool, Standard false: API-Endpunkt auch für Agenten-Schlüssel freigegeben, E-030),
     * csrf (bool, Standard true; false nur für das öffentliche Webformular, das auf fremden Websites eingebunden wird, E-032).
     * {tenant} im Muster aktiviert die Mandantenprüfung.
     */
    public function route(string $method, string $pattern, callable|array $handler, array $opts = []): void
    {
        $this->routes[] = [$method, $pattern, $handler, $opts + ['auth' => true, 'perm' => null, 'operator' => false, 'api' => false, 'agent' => false, 'csrf' => true]];
    }

    public function handle(Request $req, Session $session): Response
    {
        $ctx = new Ctx($this, $req, $session);
        $isApi = str_starts_with($req->path, '/api/');
        try {
            if (is_file($this->cfg['storage'] . '/ops/maintenance') && $req->path !== '/health' && !str_starts_with($req->path, '/_ops/') && !str_starts_with($req->path, '/logo/')) {
                throw new HttpException(503, 'Wartungsarbeiten – bitte in wenigen Minuten erneut versuchen.');
            }
            [$handler, $opts, $params] = $this->match($req);
            $ctx->params = $params;
            if ($isApi) {
                // API: zustandslos, Bearer-Token statt Sitzung, daher keine CSRF-Prüfung (kein Umgebungs-Credential)
                if ($opts['auth']) {
                    \App\Api\ApiController::authenticate($ctx);
                    // Agenten-Schlüssel nur an ausdrücklich freigegebenen Endpunkten (deny by default)
                    if (($ctx->params['_token_kind'] ?? '') === 'agent' && !$opts['agent']) {
                        throw new HttpException(403, 'Dieser Endpunkt ist für Agenten-Schlüssel nicht freigegeben.');
                    }
                }
                if ($opts['perm'] !== null) {
                    $ctx->authz()->require($opts['perm']);
                }
                $response = is_array($handler) ? (new $handler[0]())->{$handler[1]}($ctx) : $handler($ctx);
                return $this->finish($response, $req);
            }
            $this->loadUser($ctx);

            if ($opts['auth'] && !$ctx->user) {
                if ($req->method === 'GET') {
                    $session->set('after_login', $req->path);
                    return $this->finish(Response::redirect('/login'), $req);
                }
                throw new HttpException(401, 'Bitte erneut anmelden.');
            }
            if ($req->method === 'POST' && $opts['csrf']) {
                $sent = $req->post['_csrf'] ?? '';
                if (!is_string($sent) || !hash_equals($session->csrfToken(), $sent)) {
                    throw new HttpException(419, 'Das Formular ist abgelaufen. Bitte die Seite neu laden und erneut senden.');
                }
            }
            if ($opts['operator'] && empty($ctx->user['is_operator'])) {
                throw new HttpException(404, 'Seite nicht gefunden.');
            }
            if (isset($params['tenant'])) {
                $this->resolveTenant($ctx, $params['tenant']);
            }
            if ($opts['perm'] !== null) {
                if (!$ctx->authz) {
                    throw new HttpException(403, 'Für diese Aktion fehlt die Berechtigung.');
                }
                $ctx->authz->require($opts['perm']);
            }
            $response = is_array($handler) ? (new $handler[0]())->{$handler[1]}($ctx) : $handler($ctx);
        } catch (HttpException $e) {
            if (!$isApi && !$ctx->user && in_array($e->status, [404, 405], true)) {
                $this->loadUser($ctx);   // unbekannte Adresse: Fehlerseite mit Menü und Logo der angemeldeten Person (E-033)
            }
            $response = $isApi ? Response::json(['error' => ['status' => $e->status, 'message' => $e->getMessage()]], $e->status)
                : $ctx->render('error', ['status' => $e->status, 'message' => $e->getMessage()], $e->status);
        } catch (\Throwable $e) {
            $this->logError($e);
            $msg = $this->cfg['env'] === 'prod' ? 'Ein interner Fehler ist aufgetreten.' : get_class($e) . ': ' . $e->getMessage();
            $response = $isApi ? Response::json(['error' => ['status' => 500, 'message' => $msg]], 500) : $ctx->render('error', ['status' => 500, 'message' => $msg], 500);
        }
        return $this->finish($response, $req);
    }

    private function match(Request $req): array
    {
        $allowed = false;
        foreach ($this->routes as [$method, $pattern, $handler, $opts]) {
            $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[A-Za-z0-9_-]+)', $pattern) . '$#';
            if (preg_match($regex, $req->path, $m)) {
                if ($method !== $req->method) {
                    $allowed = true;
                    continue;
                }
                return [$handler, $opts, array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY)];
            }
        }
        throw new HttpException($allowed ? 405 : 404, $allowed ? 'Methode nicht erlaubt.' : 'Seite nicht gefunden.');
    }

    private function loadUser(Ctx $ctx): void
    {
        $s = $ctx->session;
        $uid = $s->get('uid');
        if (!$uid) {
            return;
        }
        $now = time();
        $user = $this->db->one('SELECT id, email, name, status, is_operator, session_epoch FROM users WHERE id = ?', [(int)$uid]);
        $expired = $now - (int)$s->get('last_seen', 0) > $this->cfg['session']['idle_seconds']
            || $now - (int)$s->get('login_at', 0) > $this->cfg['session']['absolute_seconds'];
        if (!$user || $user['status'] !== 'active' || (int)$user['session_epoch'] !== (int)$s->get('epoch') || $expired) {
            $s->destroy();
            $s->flash('info', 'Die Sitzung wurde beendet. Bitte erneut anmelden.');
            return;
        }
        $s->set('last_seen', $now);
        $ctx->user = $user;
    }

    /** Mandant aus URL ist nur ein Wunsch – Zugriff erst nach Prüfung der aktiven Mitgliedschaft. */
    private function resolveTenant(Ctx $ctx, string $slug): void
    {
        if (!$ctx->user) {
            throw new HttpException(404, 'Seite nicht gefunden.');
        }
        $row = $this->db->one(
            "SELECT t.*, m.id AS membership_id FROM tenants t
             JOIN memberships m ON m.tenant_id = t.id AND m.user_id = ? AND m.status = 'active'
             WHERE t.slug = ?", [(int)$ctx->user['id'], $slug]
        );
        if (!$row) {
            throw new HttpException(404, 'Seite nicht gefunden.');
        }
        if (in_array($row['status'], ['suspended', 'cancelled'], true)) {
            throw new HttpException(403, 'Dieser Mandant ist gesperrt. Bitte wenden Sie sich an den Betreiber.');
        }
        $ctx->tenant = $row;
        $ctx->authz = new Authorizer($this->db, (int)$row['id'], (int)$ctx->user['id'], (int)$row['membership_id']);
        $ctx->session->set('last_tenant', $slug);
    }

    private function finish(Response $r, Request $req): Response
    {
        $r->headers += [
            'Content-Security-Policy' => "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'; object-src 'none'",
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'same-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
            'Cache-Control' => 'no-store',
        ];
        if ($this->cfg['env'] === 'prod') {
            $r->headers['Strict-Transport-Security'] = 'max-age=31536000';
        }
        return $r;
    }

    private function logError(\Throwable $e): void
    {
        $dir = $this->cfg['storage'] . '/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        @file_put_contents($dir . '/error-' . gmdate('Y-m-d') . '.log',
            gmdate('c') . ' ' . get_class($e) . ' ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() . "\n", FILE_APPEND);
    }
}
