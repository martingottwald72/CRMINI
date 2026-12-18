<?php
declare(strict_types=1);

namespace App\Sales;

use App\Core\Db;

/**
 * Zahlungsbedingungen (E-041): in den Einstellungen gepflegt, im Unternehmensstamm zugeordnet.
 * Text mit Platzhaltern {{tage}} (Zahlungsziel) und – auf Rechnungen – {{faellig_am}} (Fälligkeitsdatum).
 */
final class PaymentTerms
{
    /** @return array<int,array> aktive Bedingungen (Standard zuerst) */
    public static function active(Db $db, int $tid): array
    {
        $out = [];
        foreach ($db->all('SELECT * FROM payment_terms WHERE tenant_id = ? AND active = 1 ORDER BY is_default DESC, name', [$tid]) as $r) {
            $out[(int)$r['id']] = $r;
        }
        return $out;
    }

    /** Bedingung eines Unternehmens, sonst die Standardbedingung des Mandanten, sonst null. */
    public static function forCompany(Db $db, int $tid, ?int $companyId): ?array
    {
        $id = $companyId ? $db->value('SELECT payment_term_id FROM companies WHERE tenant_id = ? AND id = ?', [$tid, $companyId]) : null;
        $row = $id ? $db->one('SELECT * FROM payment_terms WHERE tenant_id = ? AND id = ?', [$tid, (int)$id]) : null;
        return $row ?? $db->one('SELECT * FROM payment_terms WHERE tenant_id = ? AND is_default = 1 AND active = 1 ORDER BY id LIMIT 1', [$tid]);
    }

    /** Text mit eingesetzten Werten. */
    public static function text(array $term, ?string $dueDate = null): string
    {
        return DocTemplates::fill((string)$term['text'], ['tage' => (string)(int)$term['due_days'], 'faellig_am' => $dueDate ? fmt_date($dueDate) : '']);
    }
}
