<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Sitzung. Produktiv über PHP-Sessions (Dateien in storage/sessions, außerhalb Webroot);
 * in Tests als reines Array. Enthält CSRF-Token, Flash, Benutzer-ID und Epoch.
 */
final class Session
{
    private array $data;

    private function __construct(private bool $native, array $data = [])
    {
        $this->data = $data;
    }

    public static function native(array $cfg): self
    {
        $dir = $cfg['storage'] . '/sessions';
        if (!is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $secure = ($cfg['env'] === 'prod') || $cfg['session']['secure'];
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', (string)$cfg['session']['absolute_seconds']);
        session_save_path($dir);
        session_name(($secure ? '__Host-' : '') . $cfg['session']['name']);
        session_set_cookie_params([
            'lifetime' => 0, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax',
        ]);
        session_start();
        return new self(true, $_SESSION);
    }

    public static function memory(): self
    {
        return new self(false, []);
    }

    public function get(string $k, mixed $default = null): mixed
    {
        return $this->data[$k] ?? $default;
    }

    public function set(string $k, mixed $v): void
    {
        $this->data[$k] = $v;
    }

    public function remove(string $k): void
    {
        unset($this->data[$k]);
    }

    /** Neue Sitzungs-ID (Login, Rechteänderung) – verhindert Fixation. */
    public function regenerate(): void
    {
        if ($this->native) {
            session_regenerate_id(true);
        }
        $this->data['_csrf'] = random_token();
    }

    public function destroy(): void
    {
        $this->data = [];
        if ($this->native) {
            $_SESSION = [];
            session_regenerate_id(true);
        }
    }

    public function csrfToken(): string
    {
        if (empty($this->data['_csrf'])) {
            $this->data['_csrf'] = random_token();
        }
        return $this->data['_csrf'];
    }

    public function flash(string $type, string $message): void
    {
        $this->data['_flash'][] = ['type' => $type, 'message' => $message];
    }

    public function takeFlash(): array
    {
        $f = $this->data['_flash'] ?? [];
        unset($this->data['_flash']);
        return $f;
    }

    public function commit(): void
    {
        if ($this->native) {
            $_SESSION = $this->data;
            session_write_close();
        }
    }
}
