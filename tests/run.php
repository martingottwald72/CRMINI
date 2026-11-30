<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';
require __DIR__ . '/lib.php';
date_default_timezone_set('UTC');

$filter = $argv[1] ?? '';
$tests = [];
foreach (glob(__DIR__ . '/*Test.php') as $file) {
    $tests += require $file;
}
$passed = $failed = 0;
foreach ($tests as $name => $fn) {
    if ($filter !== '' && !str_contains($name, $filter)) {
        continue;
    }
    try {
        $fn();
        $passed++;
        echo "  ✓ $name\n";
    } catch (Throwable $e) {
        $failed++;
        echo "  ✗ $name\n      " . get_class($e) . ': ' . $e->getMessage() . "\n      @ " . basename($e->getFile()) . ':' . $e->getLine() . "\n";
    }
}
echo "\n" . ($failed ? 'FEHLGESCHLAGEN' : 'OK') . ": $passed bestanden, $failed fehlgeschlagen, " . T::$assertions . " Prüfungen\n";
exit($failed ? 1 : 0);
