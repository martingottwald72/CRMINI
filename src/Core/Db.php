<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOStatement;
use Throwable;

/** Dünne PDO-Schicht. Nur parametrisierte Abfragen. */
final class Db
{
    public readonly PDO $pdo;
    public readonly string $driver;
    private int $txDepth = 0;

    public function __construct(string $dsn, ?string $user = null, ?string $pass = null)
    {
        $this->pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $this->driver = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($this->driver === 'sqlite') {
            $this->pdo->exec('PRAGMA foreign_keys = ON');
            $this->pdo->exec('PRAGMA busy_timeout = 5000');
        } elseif ($this->driver === 'mysql') {
            $this->pdo->exec("SET NAMES utf8mb4, time_zone = '+00:00', sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO'");
        }
    }

    public static function fromConfig(array $cfg): self
    {
        return new self($cfg['db']['dsn'], $cfg['db']['user'] ?? null, $cfg['db']['pass'] ?? null);
    }

    public function run(string $sql, array $params = []): PDOStatement
    {
        $st = $this->pdo->prepare($sql);
        $isList = array_is_list($params);
        foreach ($params as $k => $v) {
            $type = is_int($v) ? PDO::PARAM_INT : ($v === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $st->bindValue($isList ? $k + 1 : ':' . ltrim((string)$k, ':'), is_bool($v) ? (int)$v : $v, is_bool($v) ? PDO::PARAM_INT : $type);
        }
        $st->execute();
        return $st;
    }

    public function one(string $sql, array $params = []): ?array
    {
        $row = $this->run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public function all(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll();
    }

    public function value(string $sql, array $params = []): mixed
    {
        $v = $this->run($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    /** $table und Spaltennamen stammen ausschließlich aus Code, nie aus Eingaben. */
    public function insert(string $table, array $data): int
    {
        self::assertIdent($table);
        if (!array_key_exists('uuid', $data) && in_array($table, \App\Sync\Registry::TABLES, true)) {
            $data['uuid'] = uuid_v4(); // jede synchronisierbare Zeile bekommt eine stabile, global eindeutige Kennung
        }
        $cols = array_keys($data);
        array_walk($cols, [self::class, 'assertIdent']);
        $sql = 'INSERT INTO ' . $table . ' (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')';
        $this->run($sql, array_values($data));
        return (int)$this->pdo->lastInsertId();
    }

    /** Update mit Pflicht-WHERE inkl. tenant_id; liefert betroffene Zeilen. */
    public function update(string $table, array $data, string $where, array $whereParams): int
    {
        self::assertIdent($table);
        $sets = [];
        foreach (array_keys($data) as $c) {
            self::assertIdent($c);
            $sets[] = $c . ' = ?';
        }
        return $this->run('UPDATE ' . $table . ' SET ' . implode(', ', $sets) . ' WHERE ' . $where, [...array_values($data), ...$whereParams])->rowCount();
    }

    public function tx(callable $fn): mixed
    {
        if ($this->txDepth === 0) {
            $this->pdo->beginTransaction();
        }
        $this->txDepth++;
        try {
            $result = $fn($this);
            $this->txDepth--;
            if ($this->txDepth === 0) {
                $this->pdo->commit();
            }
            return $result;
        } catch (Throwable $e) {
            $this->txDepth--;
            if ($this->txDepth === 0 && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function assertIdent(string $ident): void
    {
        if (!preg_match('/^[a-z_][a-z0-9_]*$/', $ident)) {
            throw new \InvalidArgumentException('Ungültiger Bezeichner');
        }
    }

    /** "?, ?, ?" für IN-Listen. */
    public static function placeholders(int $n): string
    {
        return $n > 0 ? implode(', ', array_fill(0, $n, '?')) : 'NULL';
    }

    public function isUniqueViolation(\PDOException $e): bool
    {
        return in_array($e->getCode(), ['23000', '23505'], true) && stripos($e->getMessage(), 'unique') !== false
            || str_contains($e->getMessage(), 'Duplicate entry');
    }
}
