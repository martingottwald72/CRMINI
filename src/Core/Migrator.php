<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Führt Migrationen aus migrations/*.php aus. Jede Datei liefert ein Array von SQL-Anweisungen
 * mit Dialekt-Platzhaltern: {pk}, {id}, {engine}.
 */
final class Migrator
{
    public function __construct(private Db $db, private string $dir = CRMINI_ROOT . '/migrations')
    {
    }

    /** @return string[] noch nicht ausgeführte Versionen */
    public function pending(): array
    {
        $this->db->run('CREATE TABLE IF NOT EXISTS schema_migrations (version VARCHAR(100) NOT NULL PRIMARY KEY, applied_at DATETIME NOT NULL)');
        $done = array_column($this->db->all('SELECT version FROM schema_migrations'), 'version');
        $all = array_map(fn($f) => basename($f, '.php'), glob($this->dir . '/*.php') ?: []);
        sort($all);
        return array_values(array_diff($all, $done));
    }

    /** @return string[] ausgeführte Versionen */
    public function migrate(): array
    {
        $this->db->run('CREATE TABLE IF NOT EXISTS schema_migrations (version VARCHAR(100) NOT NULL PRIMARY KEY, applied_at DATETIME NOT NULL)');
        $done = array_column($this->db->all('SELECT version FROM schema_migrations'), 'version');
        $files = glob($this->dir . '/*.php') ?: [];
        sort($files);
        $applied = [];
        foreach ($files as $file) {
            $version = basename($file, '.php');
            if (in_array($version, $done, true)) {
                continue;
            }
            $statements = require $file;
            // MariaDB: DDL beendet Transaktionen implizit → je Anweisung ausführen; SQLite: transaktional.
            $runner = function () use ($statements, $version): void {
                foreach ($statements as $sql) {
                    if ($sql instanceof \Closure) {
                        $sql($this->db);                       // Datenmigration in PHP
                        continue;
                    }
                    if (is_array($sql)) {                      // dialektspezifisch: ['mysql' => …, 'sqlite' => …]
                        $sql = $sql[$this->db->driver] ?? null;
                        if ($sql === null) {
                            continue;
                        }
                    }
                    $this->db->pdo->exec($this->dialect($sql));
                }
                $this->db->run('INSERT INTO schema_migrations (version, applied_at) VALUES (?, ?)', [$version, utc_now()]);
            };
            $this->db->driver === 'sqlite' ? $this->db->tx($runner) : $runner();
            $applied[] = $version;
        }
        return $applied;
    }

    public function dialect(string $sql): string
    {
        $mysql = $this->db->driver === 'mysql';
        return strtr($sql, [
            '{pk}' => $mysql ? 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT',
            '{id}' => $mysql ? 'BIGINT UNSIGNED' : 'INTEGER',
            '{engine}' => $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '',
        ]);
    }
}
