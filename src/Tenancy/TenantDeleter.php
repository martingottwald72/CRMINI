<?php
declare(strict_types=1);

namespace App\Tenancy;

use App\Core\Db;

/**
 * Endgültiges Löschen eines Mandanten (E-034). Nur Testmandanten (`is_demo = 1`) sowie gesperrte oder
 * gekündigte Mandanten. Ablauf in einer Transaktion:
 *  1. Sicherung aller Zeilen mit `tenant_id` als JSON (gzip) unter storage/backups/tenants/ (außerhalb des Webroots),
 *  2. Löschen aller mandanteneigenen Tabellen in Fremdschlüssel-Reihenfolge (Prüfungen bleiben eingeschaltet),
 *  3. Kontrolle: keine Zeile mit dieser tenant_id mehr übrig, sonst Rücknahme (fail closed).
 * Danach werden Dateien und Logo in die Sicherung verschoben. Die Sicherung löscht `tick` nach Ablauf der Frist.
 *
 * Die Tabellenliste wird aus dem Datenbankschema gelesen, damit neue Tabellen automatisch erfasst werden.
 * Tabellen- und Spaltennamen stammen aus dem Schema und werden zusätzlich mit Db::assertIdent geprüft.
 */
final class TenantDeleter
{
    public const BACKUP_DAYS = 30;

    public function __construct(private Db $db, private string $storage)
    {
    }

    /** Warum der Mandant nicht gelöscht werden darf, oder null. */
    public static function blocker(array $tenant): ?string
    {
        if ((int)$tenant['is_demo'] === 1 || in_array($tenant['status'], ['suspended', 'cancelled'], true)) {
            return null;
        }
        return 'Nur Testmandanten sowie gesperrte oder gekündigte Mandanten lassen sich löschen. Bitte den Mandanten zuerst sperren.';
    }

    /** @return array<string,int> Zeilen je Tabelle (nur Tabellen mit Zeilen), Metadaten ohne Inhalte. */
    public function counts(int $tid): array
    {
        $out = [];
        foreach (array_keys($this->schema()) as $t) {
            $n = (int)$this->db->value("SELECT COUNT(*) FROM $t WHERE tenant_id = ?", [$tid]);
            if ($n > 0) {
                $out[$t] = $n;
            }
        }
        ksort($out);
        return $out;
    }

    public function fileCount(int $tid): int
    {
        $dir = $this->filesDir($tid);
        return is_dir($dir) ? count(array_filter((array)scandir($dir), fn($f) => $f !== '.' && $f !== '..')) : 0;
    }

    /**
     * Löscht den Mandanten. Liefert Sicherungsdatei, Prüfsumme und Zeilenzahlen.
     * @return array{backup:string, sha256:string, rows:array<string,int>, total:int, files:int, files_moved:bool}
     */
    public function delete(int $tid): array
    {
        $schema = $this->schema();
        $order = $this->deleteOrder($schema);
        $dir = rtrim($this->storage, '/') . '/backups/tenants';
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException('Sicherungsordner lässt sich nicht anlegen.');
        }
        $result = $this->db->tx(function () use ($tid, $schema, $order, $dir): array {
            $tenant = $this->db->one('SELECT * FROM tenants WHERE id = ?', [$tid]);
            if (!$tenant) {
                throw new \RuntimeException('Mandant nicht gefunden.');
            }
            if ($why = self::blocker($tenant)) {
                throw new \DomainException($why);
            }
            $logo = (string)($this->db->value("SELECT value FROM tenant_settings WHERE tenant_id = ? AND name = 'logo'", [$tid]) ?? '');
            // eigene Dokumentlogos der Vorlagen (E-035)
            $docLogos = array_column($this->db->all('SELECT logo_key FROM document_templates WHERE tenant_id = ? AND logo_key IS NOT NULL', [$tid]), 'logo_key');
            $base = $tenant['slug'] . '-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(4));
            $file = $dir . '/' . $base . (function_exists('gzopen') ? '.json.gz' : '.json');
            $rows = $this->backup($file, $tenant, array_keys($schema));
            // 1) optionale Verweise zwischen Mandantentabellen lösen (z. B. Unterkampagnen, Chance ↔ Projekt ↔ Auftrag),
            //    damit nur Pflichtverweise die Reihenfolge bestimmen und keine Zyklen bleiben
            foreach ($schema as $t => $info) {
                foreach ($info['fks'] as $fk) {
                    if ($fk['nullable'] && isset($schema[$fk['table']])) {
                        $set = implode(', ', array_map(fn($c) => "$c = NULL", $fk['cols']));
                        $this->db->run("UPDATE $t SET $set WHERE tenant_id = ?", [$tid]);
                    }
                }
            }
            // 2) Kinder vor Eltern löschen. Zweiter Durchgang für Zeilen, die Löschtrigger erst dabei schreiben
            //    (change_log, siehe Abgleich); er findet sonst nichts mehr.
            foreach ([1, 2] as $_) {
                foreach ($order as $t) {
                    $this->db->run("DELETE FROM $t WHERE tenant_id = ?", [$tid]);
                }
            }
            // 3) Kontrolle, dann der Mandant selbst
            foreach (array_keys($schema) as $t) {
                if ((int)$this->db->value("SELECT COUNT(*) FROM $t WHERE tenant_id = ?", [$tid]) !== 0) {
                    throw new \RuntimeException("Löschen unvollständig ($t) – zurückgenommen.");
                }
            }
            if ($this->db->run('DELETE FROM tenants WHERE id = ?', [$tid])->rowCount() !== 1) {
                throw new \RuntimeException('Mandant nicht gefunden.');
            }
            return ['backup' => $file, 'base' => $base, 'rows' => $rows, 'logo' => $logo, 'doc_logos' => $docLogos];
        });
        // Nach erfolgreichem Löschen: Dateien und Logo zur Sicherung legen (nicht mehr erreichbar, Frist wie die Sicherung)
        $files = $this->fileCount($tid);
        $moved = true;
        $src = $this->filesDir($tid);
        if (is_dir($src)) {
            $moved = @rename($src, $dir . '/' . $result['base'] . '-files');
        }
        foreach (['logo' => $result['logo']] + array_combine(array_map(fn($i) => "doclogo$i", array_keys($result['doc_logos'])), $result['doc_logos']) as $suffix => $key) {
            if (preg_match('/^[a-f0-9]{40}\.[a-z]{3,4}$/', (string)$key)) {
                $lp = rtrim($this->storage, '/') . '/logos/' . $key;
                if (is_file($lp)) {
                    $moved = @rename($lp, $dir . '/' . $result['base'] . "-$suffix." . pathinfo($lp, PATHINFO_EXTENSION)) && $moved;
                }
            }
        }
        $rows = array_filter($result['rows']);
        ksort($rows);
        return ['backup' => basename($result['backup']), 'sha256' => (string)hash_file('sha256', $result['backup']),
            'rows' => $rows, 'total' => array_sum($rows), 'files' => $files, 'files_moved' => $moved];
    }

    /** Entfernt Sicherungen gelöschter Mandanten nach Ablauf der Frist (aus `tick`). */
    public static function pruneBackups(string $storage, int $days = self::BACKUP_DAYS): int
    {
        $dir = rtrim($storage, '/') . '/backups/tenants';
        if (!is_dir($dir)) {
            return 0;
        }
        $limit = time() - max(1, $days) * 86400;
        $n = 0;
        foreach ((array)scandir($dir) as $f) {
            if ($f === '.' || $f === '..' || !preg_match('/^[a-z0-9-]+-\d{8}-\d{6}-[a-f0-9]{8}/', (string)$f)) {
                continue;
            }
            $p = "$dir/$f";
            if (filemtime($p) < $limit) {
                self::remove($p);
                $n++;
            }
        }
        return $n;
    }

    private static function remove(string $p): void
    {
        if (is_dir($p) && !is_link($p)) {
            foreach ((array)scandir($p) as $f) {
                if ($f !== '.' && $f !== '..') {
                    self::remove("$p/$f");
                }
            }
            @rmdir($p);
        } else {
            @unlink($p);
        }
    }

    private function filesDir(int $tid): string
    {
        return rtrim($this->storage, '/') . '/files/' . $tid;
    }

    /** Schreibt alle Zeilen zeilenweise (ohne alles im Speicher zu halten). @return array<string,int> */
    private function backup(string $file, array $tenant, array $tables): array
    {
        $gz = function_exists('gzopen');
        $h = $gz ? gzopen($file, 'wb6') : fopen($file, 'wb');
        if (!$h) {
            throw new \RuntimeException('Sicherung lässt sich nicht schreiben.');
        }
        @chmod($file, 0600);
        $w = $gz ? fn(string $s) => gzwrite($h, $s) : fn(string $s) => fwrite($h, $s);
        $json = fn(mixed $v) => (string)json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        $w('{"format":"crmini-tenant-backup-1","created_at":' . $json(utc_now()) . ',"tenant":' . $json($tenant) . ',"tables":{');
        $counts = [];
        foreach ($tables as $i => $t) {
            $w(($i ? ',' : '') . $json($t) . ':[');
            $n = 0;
            $st = $this->db->run("SELECT * FROM $t WHERE tenant_id = ?", [(int)$tenant['id']]);
            while ($row = $st->fetch()) {
                $w(($n ? ',' : '') . $json($row));
                $n++;
            }
            $w(']');
            $counts[$t] = $n;
        }
        $w('}}');
        if (!($gz ? gzclose($h) : fclose($h))) {
            throw new \RuntimeException('Sicherung lässt sich nicht abschließen.');
        }
        return $counts;
    }

    /**
     * Alle Tabellen mit Spalte tenant_id (ohne platform_audit, das die Löschung überdauert) samt Fremdschlüsseln.
     * @return array<string, array{fks: list<array{table:string, cols:list<string>, nullable:bool}>}>
     */
    public function schema(): array
    {
        $out = [];
        if ($this->db->driver === 'sqlite') {
            foreach ($this->db->all("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name") as $r) {
                $t = (string)$r['name'];
                Db::assertIdent($t);
                $cols = [];
                foreach ($this->db->all("PRAGMA table_info($t)") as $c) {
                    $cols[$c['name']] = (int)$c['notnull'] === 0;
                }
                if (!isset($cols['tenant_id']) || $t === 'platform_audit') {
                    continue;
                }
                $groups = [];
                foreach ($this->db->all("PRAGMA foreign_key_list($t)") as $f) {
                    $groups[$f['id']]['table'] = $f['table'];
                    $groups[$f['id']]['cols'][] = $f['from'];
                }
                $out[$t] = ['fks' => $this->fks($groups, $cols)];
            }
        } else {
            $cols = [];
            foreach ($this->db->all('SELECT TABLE_NAME AS t, COLUMN_NAME AS c, IS_NULLABLE AS n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()') as $r) {
                $cols[$r['t']][$r['c']] = $r['n'] === 'YES';
            }
            $groups = [];
            foreach ($this->db->all('SELECT TABLE_NAME AS t, CONSTRAINT_NAME AS k, COLUMN_NAME AS c, REFERENCED_TABLE_NAME AS r FROM information_schema.KEY_COLUMN_USAGE
                                     WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY TABLE_NAME, CONSTRAINT_NAME, ORDINAL_POSITION') as $r) {
                $groups[$r['t']][$r['k']]['table'] = $r['r'];
                $groups[$r['t']][$r['k']]['cols'][] = $r['c'];
            }
            ksort($cols);
            foreach ($cols as $t => $c) {
                if (!isset($c['tenant_id']) || $t === 'platform_audit') {
                    continue;
                }
                Db::assertIdent((string)$t);
                $out[$t] = ['fks' => $this->fks($groups[$t] ?? [], $c)];
            }
        }
        return $out;
    }

    /** @param array<string,bool> $cols Spalte → nullable */
    private function fks(array $groups, array $cols): array
    {
        $fks = [];
        foreach ($groups as $g) {
            $own = array_values(array_filter($g['cols'], fn($c) => $c !== 'tenant_id'));
            array_walk($own, fn($c) => Db::assertIdent((string)$c));
            $fks[] = ['table' => (string)$g['table'], 'cols' => $own,
                'nullable' => $own !== [] && !in_array(false, array_map(fn($c) => $cols[$c] ?? false, $own), true)];
        }
        return $fks;
    }

    /** Topologische Reihenfolge über Pflichtverweise: eine Tabelle erst löschen, wenn keine andere Mandantentabelle mehr zwingend auf sie verweist. */
    public function deleteOrder(array $schema): array
    {
        $refs = []; // Eltern → Kinder
        foreach ($schema as $t => $info) {
            foreach ($info['fks'] as $fk) {
                if ($fk['table'] !== $t && !$fk['nullable'] && isset($schema[$fk['table']])) {
                    $refs[$fk['table']][$t] = true;
                }
            }
        }
        $order = [];
        $left = array_fill_keys(array_keys($schema), true);
        while ($left) {
            $progress = false;
            foreach (array_keys($left) as $t) {
                $children = array_intersect_key($refs[$t] ?? [], $left);
                if (!$children) {
                    $order[] = $t;
                    unset($left[$t]);
                    $progress = true;
                }
            }
            if (!$progress) {
                throw new \RuntimeException('Zyklische Verweise zwischen ' . implode(', ', array_keys($left)) . ' – Löschen abgebrochen.');
            }
        }
        return $order;
    }
}
