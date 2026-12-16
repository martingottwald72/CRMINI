<?php
declare(strict_types=1);

use App\Core\App;
use App\Core\Auth;
use App\Core\Db;
use App\Core\Migrator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Tenancy\Provisioner;

/** Minimaler Testrahmen ohne Abhängigkeiten. */
final class T
{
    public static int $assertions = 0;

    public static function ok(bool $cond, string $msg): void
    {
        self::$assertions++;
        if (!$cond) {
            throw new AssertionError($msg);
        }
    }

    public static function eq(mixed $expected, mixed $actual, string $msg): void
    {
        self::ok($expected == $actual, $msg . ' – erwartet ' . var_export($expected, true) . ', erhalten ' . var_export($actual, true));
    }

    public static function contains(string $needle, string $hay, string $msg): void
    {
        self::ok(str_contains($hay, $needle), $msg . " – „{$needle}“ fehlt");
    }

    public static function notContains(string $needle, string $hay, string $msg): void
    {
        self::ok(!str_contains($hay, $needle), $msg . " – „{$needle}“ darf nicht vorkommen");
    }
}

/** Frische Umgebung je Test: eigene SQLite-Datei, eigener Storage, Mail-Fänger. */
final class Env
{
    public App $app;
    public Db $db;
    public array $cfg;
    public string $dir;
    private ?string $mysqlDb = null;
    private array $mysql = [];

    public function __construct()
    {
        $this->dir = sys_get_temp_dir() . '/crmini-test-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0700, true);
        $cfg = crmini_config('/nonexistent');
        $cfg['env'] = 'test';
        $cfg['db']['dsn'] = 'sqlite:' . $this->dir . '/test.sqlite';
        // Optional gegen MariaDB/MySQL testen (CI): CRMINI_TEST_MYSQL="host;port;user;pass" → eigene Datenbank je Test
        if ($my = getenv('CRMINI_TEST_MYSQL')) {
            [$host, $port, $user, $pass] = explode(';', $my) + [null, '3306', 'root', ''];
            $this->mysqlDb = 'crmini_t_' . bin2hex(random_bytes(5));
            $root = new \PDO("mysql:host=$host;port=$port", $user, $pass);
            $root->exec("CREATE DATABASE {$this->mysqlDb} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $this->mysql = [$host, $port, $user, $pass];
            $cfg['db'] = ['dsn' => "mysql:host=$host;port=$port;dbname={$this->mysqlDb};charset=utf8mb4", 'user' => $user, 'pass' => $pass];
        }
        $cfg['storage'] = $this->dir;
        $cfg['url'] = 'https://crm.example.org';
        $cfg['start']['admin_email'] = 'martin@beratung.test-mail.de';
        $this->cfg = $cfg;
        $this->db = Db::fromConfig($cfg);
        (new Migrator($this->db))->migrate();
        $this->app = new App($cfg, $this->db);
    }

    public function tenant(string $name, string $slug, bool $demo = false): int
    {
        return (new Provisioner($this->db))->create($name, $slug, $demo);
    }

    public function user(string $email, string $password = 'ein-langes-passwort', bool $operator = false): int
    {
        $now = utc_now();
        return $this->db->insert('users', ['email' => $email, 'name' => ucfirst(strtok($email, '@')), 'password_hash' => Auth::hash($password),
            'status' => 'active', 'is_operator' => (int)$operator, 'session_epoch' => 1, 'created_at' => $now, 'updated_at' => $now]);
    }

    /** Mitgliedschaft mit Rolle und optional Team (Name). */
    public function member(int $tid, int $uid, string $role, ?string $team = 'Vertrieb'): int
    {
        $mid = $this->db->insert('memberships', ['tenant_id' => $tid, 'user_id' => $uid, 'status' => 'active', 'created_at' => utc_now()]);
        $this->db->insert('membership_roles', ['tenant_id' => $tid, 'membership_id' => $mid, 'role_id' => (new Provisioner($this->db))->roleId($tid, $role)]);
        if ($team) {
            $teamId = $this->db->value('SELECT id FROM teams WHERE tenant_id = ? AND name = ?', [$tid, $team])
                ?: $this->db->insert('teams', ['tenant_id' => $tid, 'name' => $team]);
            $this->db->insert('team_members', ['tenant_id' => $tid, 'team_id' => (int)$teamId, 'membership_id' => $mid]);
        }
        return $mid;
    }

    public function teamId(int $tid, string $name): int
    {
        return (int)$this->db->value('SELECT id FROM teams WHERE tenant_id = ? AND name = ?', [$tid, $name]);
    }

    public function lead(int $tid, string $title, ?int $owner = null, ?int $team = null, string $status = 'new'): int
    {
        $now = utc_now();
        return $this->db->insert('leads', ['tenant_id' => $tid, 'title' => $title, 'status' => $status, 'owner_user_id' => $owner,
            'team_id' => $team, 'created_at' => $now, 'updated_at' => $now]);
    }

    public function company(int $tid, string $name, ?int $owner = null, ?int $team = null): int
    {
        $now = utc_now();
        return $this->db->insert('companies', ['tenant_id' => $tid, 'name' => $name, 'owner_user_id' => $owner, 'team_id' => $team, 'created_at' => $now, 'updated_at' => $now]);
    }

    public function browser(): Browser
    {
        return new Browser($this->app);
    }

    public function api(?string $token = null): ApiClient
    {
        return new ApiClient($this->app, $token);
    }

    public function mails(): array
    {
        return glob($this->dir . '/mail/*.eml') ?: [];
    }

    /** Token aus der zuletzt gefangenen Mail mit Betreff-Teil (nur im Test). */
    public function inviteToken(string $tenantName): string
    {
        foreach (array_reverse($this->mails()) as $f) {
            $raw = file_get_contents($f);
            [$head, $body] = explode("\r\n\r\n", $raw, 2);
            preg_match('/^Subject: =\?UTF-8\?B\?(.+)\?=/m', $head, $m);
            if (str_contains(base64_decode($m[1]), $tenantName)) {
                preg_match('#/invite/([A-Za-z0-9_-]+)#', base64_decode(str_replace("\r\n", '', $body)), $t);
                return $t[1];
            }
        }
        throw new RuntimeException('Keine Mail für ' . $tenantName);
    }

    public function __destruct()
    {
        if ($this->mysqlDb) {
            [$host, $port, $user, $pass] = $this->mysql;
            (new \PDO("mysql:host=$host;port=$port", $user, $pass))->exec("DROP DATABASE IF EXISTS {$this->mysqlDb}");
        }
        exec('rm -r ' . escapeshellarg($this->dir));
    }
}

/** Simulierter Browser mit eigener Sitzung. */
final class Browser
{
    public Session $session;

    public function __construct(private App $app)
    {
        $this->session = Session::memory();
    }

    public function get(string $path): Response
    {
        $parts = parse_url($path);
        parse_str($parts['query'] ?? '', $q);
        return $this->app->handle(new Request('GET', $parts['path'], $q), $this->session);
    }

    public function post(string $path, array $data = [], bool $csrf = true): Response
    {
        if ($csrf) {
            $data['_csrf'] = $this->session->csrfToken();
        }
        return $this->app->handle(new Request('POST', $path, [], $data), $this->session);
    }

    /** Datei-Upload (Testumgebung: Markierung _test statt is_uploaded_file). */
    public function upload(string $path, array $data, string $field, string $name, string $content): Response
    {
        $tmp = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($tmp, $content);
        $data['_csrf'] = $this->session->csrfToken();
        $files = [$field => ['name' => $name, 'tmp_name' => $tmp, 'size' => strlen($content), 'error' => UPLOAD_ERR_OK, '_test' => true]];
        return $this->app->handle(new Request('POST', $path, [], $data, '127.0.0.1', false, [], '', $files), $this->session);
    }

    public function login(string $email, string $password = 'ein-langes-passwort'): Response
    {
        $this->get('/login');
        return $this->post('/login', ['email' => $email, 'password' => $password]);
    }
}


/** Simulierter API-Client (Bearer-Token, JSON). */
final class ApiClient
{
    public function __construct(private App $app, public ?string $token = null)
    {
    }

    /** @return array{0:int,1:array} Status und dekodierter Body */
    public function call(string $method, string $path, ?array $body = null, array $headers = []): array
    {
        $parts = parse_url($path);
        parse_str($parts['query'] ?? '', $q);
        if ($this->token) {
            $headers['authorization'] = 'Bearer ' . $this->token;
        }
        $r = $this->app->handle(new Request($method, $parts['path'], $q, [], '127.0.0.1', true, $headers, $body === null ? '' : json_encode($body)), Session::memory());
        return [$r->status, json_decode($r->body, true) ?? ['_raw' => $r->body]];
    }

    public function login(string $email, string $tenant = '', string $password = 'ein-langes-passwort'): array
    {
        [$st, $b] = $this->call('POST', '/api/v1/auth/token', ['email' => $email, 'password' => $password, 'tenant' => $tenant, 'device_name' => 'Test-Mac', 'platform' => 'macOS']);
        if ($st === 201) {
            $this->token = $b['token'];
        }
        return [$st, $b];
    }

    /** Vollständiger Abgleich: Snapshot, danach Deltas bis has_more=false. */
    public function syncAll(int $cursor = 0): array
    {
        $all = [];
        $snap = null;
        for ($i = 0; $i < 100; $i++) {
            [$st, $b] = $this->call('GET', '/api/v1/sync?cursor=' . $cursor . ($snap ? '&snap=' . $snap : '') . '&limit=50');
            if ($st !== 200) {
                throw new RuntimeException('Sync ' . $st . ' ' . json_encode($b));
            }
            foreach ($b['changes'] as $c) {
                $all[$c['resource'] . ':' . $c['id']] = $c;
            }
            $cursor = $b['cursor'];
            $snap = $b['snap'];
            if (!$b['has_more']) {
                break;
            }
        }
        return ['cursor' => $cursor, 'records' => $all];
    }
}
