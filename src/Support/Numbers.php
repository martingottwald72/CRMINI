<?php
declare(strict_types=1);

namespace App\Support;

use App\Core\Db;

/** Fortlaufende Nummern je Mandant und Jahr: T-2026-001 (Tickets), V-2026-001 (Verträge). */
final class Numbers
{
    private const TABLES = ['cases' => 'T', 'contracts' => 'V', 'quotes' => 'A', 'orders' => 'AU'];

    public static function next(Db $db, int $tid, string $table): string
    {
        $prefix = self::TABLES[$table] ?? throw new \InvalidArgumentException();
        $base = $prefix . '-' . gmdate('Y') . '-';
        $last = $db->value("SELECT number FROM $table WHERE tenant_id = ? AND number LIKE ? ORDER BY LENGTH(number) DESC, number DESC LIMIT 1", [$tid, $base . '%']);
        $n = $last ? (int)substr((string)$last, strlen($base)) + 1 : 1;
        return $base . str_pad((string)$n, 3, '0', STR_PAD_LEFT);
    }

    /** Insert mit Nummer; bei gleichzeitiger Vergabe (UNIQUE) bis zu 3 Wiederholungen. */
    public static function insertNumbered(Db $db, int $tid, string $table, array $data): int
    {
        for ($i = 0; ; $i++) {
            try {
                return $db->insert($table, $data + ['number' => self::next($db, $tid, $table)]);
            } catch (\PDOException $e) {
                if ($i >= 2 || !$db->isUniqueViolation($e)) {
                    throw $e;
                }
            }
        }
    }
}
