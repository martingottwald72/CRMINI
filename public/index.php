<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

use App\Core\App;
use App\Core\Request;
use App\Core\Session;

// Eingebauter PHP-Server: vorhandene statische Dateien direkt ausliefern
if (PHP_SAPI === 'cli-server' && is_file(__DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
    return false;
}

$cfg = crmini_config();
date_default_timezone_set('UTC');
$cfg['env'] === 'prod' ? ini_set('display_errors', '0') : ini_set('display_errors', '1');

$app = new App($cfg);
$request = Request::fromGlobals();
if ($cfg['env'] === 'prod' && !$request->https) {
    header('Location: https://' . ($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
    exit;
}
// API: zustandslos (Bearer-Token), keine Sitzungscookies
$session = str_starts_with($request->path, '/api/') ? Session::memory() : Session::native($cfg);
$response = $app->handle($request, $session);
$session->commit();
$response->send();
