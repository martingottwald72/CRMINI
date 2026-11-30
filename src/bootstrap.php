<?php
declare(strict_types=1);

define('CRMINI_ROOT', dirname(__DIR__));

spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'App\\')) {
        return;
    }
    $file = CRMINI_ROOT . '/src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require CRMINI_ROOT . '/src/helpers.php';
require CRMINI_ROOT . '/src/Core/Http.php'; // Request, Response, HttpException

/** Lädt die Konfiguration: Defaults + optionale lokale Datei (Geheimnisse, gitignored). */
function crmini_config(?string $override = null): array
{
    $cfg = require CRMINI_ROOT . '/config/app.php';
    $local = $override ?? (getenv('CRMINI_CONFIG') ?: CRMINI_ROOT . '/config/app.local.php');
    if (is_file($local)) {
        $cfg = array_replace_recursive($cfg, require $local);
    }
    return $cfg;
}
