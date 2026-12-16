<?php
declare(strict_types=1);

namespace App\Support;

use App\Core\Db;

/** Einstellungen je Mandant (Schlüssel/Wert) mit Standardwerten. */
final class Settings
{
    public const DEFAULTS = [
        'click_tracking' => '1',          // Klick-Zählung in Marketing-Mails (kein Öffnungs-Pixel, E-017)
        'mql_threshold' => '50',          // ab dieser Punktzahl wird ein Kontakt Marketing-qualifiziert
        'inbound_secret' => '',           // Geheimnis für den E-Mail-Eingang (Webhook)
        'inbound_default' => 'case',      // unklassifizierte Mails: case | lead
        'sender_name' => '',              // Absendername für Kundenmails
        'survey_after_resolve' => '1',    // CSAT-Umfrage nach Lösung eines Tickets
        'renewal_lead_days' => '30',      // Vorlauf vor Kündigungsfrist für Verlängerungs-Chance
    ];

    public static function get(Db $db, int $tid, string $name): string
    {
        $v = $db->value('SELECT value FROM tenant_settings WHERE tenant_id = ? AND name = ?', [$tid, $name]);
        return $v === null ? (self::DEFAULTS[$name] ?? '') : (string)$v;
    }

    public static function set(Db $db, int $tid, string $name, string $value): void
    {
        if (!array_key_exists($name, self::DEFAULTS)) {
            throw new \InvalidArgumentException('Unbekannte Einstellung');
        }
        $db->run('DELETE FROM tenant_settings WHERE tenant_id = ? AND name = ?', [$tid, $name]);
        $db->insert('tenant_settings', ['tenant_id' => $tid, 'name' => $name, 'value' => $value]);
    }
}
