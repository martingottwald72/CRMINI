<?php
declare(strict_types=1);

/**
 * Baut ein unveränderliches Release-Artefakt: build/crmini-<version>.zip + Manifest (SHA-256 je Datei und gesamt).
 * Schließt Geheimnisse, Laufzeitdaten, Tests und Entwicklungswerkzeuge aus. Lädt nichts hoch.
 */
function crmini_release_build(string $version, callable $out, callable $fail): int
{
    if (!preg_match('/^\d+\.\d+\.\d+(-[a-z0-9.]+)?$/', $version)) {
        $fail('Aufruf: release:build <version>, z. B. 0.1.0');
    }
    $root = CRMINI_ROOT;
    $out('1/4 Tests ausführen …');
    exec(PHP_BINARY . ' ' . escapeshellarg("$root/tests/run.php") . ' 2>&1', $testOut, $code);
    $summary = trim((string)end($testOut));
    if ($code !== 0) {
        $out(implode("\n", $testOut));
        $fail('Tests fehlgeschlagen – kein Artefakt erstellt.');
    }
    $out('    ' . $summary);

    $include = ['public', 'src', 'templates', 'migrations', 'config/app.php', 'bin/console', '.htaccess', 'storage/.htaccess', 'DESIGN.md', 'help', 'resources'];
    $files = [];
    foreach ($include as $entry) {
        $path = "$root/$entry";
        if (is_file($path)) {
            $files[] = $entry;
            continue;
        }
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            $files[] = substr($f->getPathname(), strlen($root) + 1);
        }
    }
    $files = array_values(array_filter($files, static fn($f) => !preg_match('#(\.local\.php$|/\.DS_Store$|\.env)#', $f)));
    sort($files);

    $out('2/4 Manifest erstellen …');
    $commit = trim((string)shell_exec('git -C ' . escapeshellarg($root) . ' rev-parse --short HEAD 2>/dev/null')) ?: 'unbekannt';
    $dirty = trim((string)shell_exec('git -C ' . escapeshellarg($root) . ' status --porcelain 2>/dev/null')) !== '';
    $manifest = ['name' => 'crmini', 'version' => $version, 'commit' => $commit, 'working_tree_clean' => !$dirty,
        'built_at' => gmdate('c'), 'tests' => $summary, 'files' => []];
    foreach ($files as $f) {
        $manifest['files'][$f] = hash_file('sha256', "$root/$f");
    }
    // Version im Artefakt festschreiben
    $versionFile = "<?php\nreturn " . var_export($version, true) . ";\n";

    @mkdir("$root/build", 0755, true);
    $zipPath = "$root/build/crmini-$version.zip";
    if (is_file($zipPath)) {
        $fail("Artefakt $version existiert bereits – Artefakte sind unveränderlich. Neue Version wählen.");
    }
    $out('3/4 ZIP packen …');
    $zip = new ZipArchive();
    $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::EXCL);
    foreach ($files as $f) {
        $zip->addFile("$root/$f", "crmini-$version/$f");
        $zip->setMtimeName("crmini-$version/$f", 315532800);
    }
    $zip->addFromString("crmini-$version/VERSION.php", $versionFile);
    $zip->addFromString("crmini-$version/manifest.json", json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    $zip->close();

    $sha = hash_file('sha256', $zipPath);
    $manifest['artifact'] = ['path' => "build/crmini-$version.zip", 'sha256' => $sha, 'bytes' => filesize($zipPath), 'file_count' => count($files)];
    file_put_contents("$root/build/crmini-$version.manifest.json", json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    $out('4/4 Fertig.');
    $out("Artefakt:  build/crmini-$version.zip");
    $out("SHA-256:   $sha");
    $out('Dateien:   ' . count($files) . ($dirty ? '  (Achtung: Arbeitsverzeichnis nicht sauber)' : ''));
    $out('Freigabe nötig für genau dieses Artefakt und ein benanntes Ziel (siehe docs/deployment.md).');
    return 0;
}
