<?php
declare(strict_types=1);

namespace App\Support;

use App\Core\Db;

/** Einstellungen je Mandant (Schlüssel/Wert) mit Standardwerten. */
final class Settings
{
    public const DEFAULTS = [
        'click_tracking' => '1',          // Klick-Zählung in Marketing-Mails
        'open_tracking' => '0',           // Öffnungsmessung (Zählpixel) in Werbe-Mails – Standard aus (E-026)
        'mql_threshold' => '50',          // ab dieser Punktzahl wird ein Kontakt Marketing-qualifiziert
        'inbound_secret' => '',           // Geheimnis für den E-Mail-Eingang (Webhook)
        'inbound_default' => 'case',      // unklassifizierte Mails: case | lead
        'sender_name' => '',              // Absendername für Kundenmails
        'survey_after_resolve' => '1',    // CSAT-Umfrage nach Lösung eines Tickets
        'renewal_lead_days' => '30',      // Vorlauf vor Kündigungsfrist für Verlängerungs-Chance
        'doc_sender' => '',               // Absenderangaben auf Angeboten (Anschrift, Kontakt)
        'doc_footer' => '',               // Fußzeile (Bankverbindung, USt-IdNr., Handelsregister)
        'quote_terms' => '',              // Zahlungs- und Lieferbedingungen auf Angeboten
        'business_hours' => '',           // Geschäftszeiten für SLA, z. B. „1-5 08:00-17:00“ (leer = Kalenderzeit)
        'color_set' => 'hafenblau',       // Farbset der Oberfläche (E-029)
        'care_days' => '90',              // Kundenpflege: Hinweis, wenn so viele Tage kein Kontakt
        'logo' => '',
        'logo_name' => '',                // ursprünglicher Dateiname des Logos (nur Anzeige, E-041)                     // eigenes Logo oben links: Schlüssel unter storage/logos (E-033)
        // Rechnungssteller (E-039): strukturierte Angaben für Rechnungen und E-Rechnung (ZUGFeRD/XRechnung)
        'inv_name' => '',                 // Firmenname laut Register (leer = Mandantenname)
        'inv_street' => '',
        'inv_postcode' => '',
        'inv_city' => '',
        'inv_country' => 'DE',
        'inv_vat_id' => '',               // USt-IdNr.
        'inv_tax_number' => '',           // Steuernummer (wenn keine USt-IdNr.)
        'inv_contact' => '',              // Ansprechperson für Rechnungsfragen
        'inv_phone' => '',
        'inv_email' => '',                // Rechnungs-Mailadresse des Absenders (auch elektronische Adresse BT-34)
        'inv_iban' => '',
        'inv_bic' => '',
        'inv_bank' => '',
        'inv_due_days' => '14',           // Zahlungsziel in Tagen
        'inv_format' => 'zugferd',        // Standardformat für Kunden ohne eigene Einstellung: zugferd | xrechnung
        'inv_exempt_reason' => '',        // Begründung bei 0 % USt, z. B. „Steuerfrei nach § 4 Nr. 21 UStG“ oder Kleinunternehmer
        'inv_footer' => '',               // Fußzeile der Rechnung (Registergericht, Geschäftsführung)
        'inv_mail_text' => '',            // Begleittext der Rechnungsmail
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
