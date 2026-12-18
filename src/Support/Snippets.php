<?php
declare(strict_types=1);

namespace App\Support;

use App\Core\Db;

/**
 * Textbausteine (E-036): wiederverwendbare Texte mit Gültigkeit, Bereich, Einsatzbereich und Verwendung.
 *
 * - Verwendung „insert“: zum Einfügen in Ticketantworten, Einzelmails und Angebotsmails (Auswahlliste).
 * - Verwendung „append“: wird automatisch an jede passende ausgehende Mail angehängt (Signatur, Urlaubshinweis, Pflichtangaben).
 * - Einsatzbereich (Kanal): all | service (Tickets, Umfragen) | sales (Einzelmails, Angebote) | marketing (Kampagnen, Workflows, Formulare).
 * - Bereich: leer = alle Bereiche; sonst nur für Tickets/Kampagnen/Leads dieses Bereichs.
 * - Gültigkeit: Datum von/bis (je einschließlich, Mandanten-Zeitzone); pausierte Bausteine gelten nie.
 *
 * Alle Abfragen laufen mit tenant_id (Regel 1); andere Module (Newsletter, Rechnungen, Angebotsvorlagen) nutzen
 * forUse() und appendix() mit eigenem Kanal.
 */
final class Snippets
{
    public const MODES = ['insert' => 'Zum Einfügen', 'append' => 'Automatisch an Mails anhängen'];
    public const CHANNELS = ['all' => 'Alle Mails', 'service' => 'Kundenservice (Tickets, Umfragen)', 'sales' => 'Vertrieb (Einzelmails, Angebote)', 'marketing' => 'Marketing (Kampagnen, Workflows, Formulare)'];
    public const STATES = ['valid' => 'Gültig', 'planned' => 'Geplant', 'expired' => 'Abgelaufen', 'paused' => 'Pausiert'];
    /** Recht, das einen Baustein des Kanals verwalten darf. */
    public const ADMIN_PERM = ['service' => 'service.admin', 'marketing' => 'marketing.admin', 'sales' => 'tenant.admin', 'all' => 'tenant.admin'];
    /** Platzhalter, die überall gelten (weitere je Einsatzort: siehe Anleitung „Platzhalter“). */
    public const PLACEHOLDERS = ['name', 'first_name', 'last_name', 'company', 'tenant', 'ticket', 'agent', 'date'];

    /** Heutiges Datum in der Zeitzone des Mandanten (Y-m-d). */
    public static function today(Db $db, int $tid): string
    {
        $tz = (string)($db->value('SELECT timezone FROM tenants WHERE id = ?', [$tid]) ?: 'Europe/Berlin');
        try {
            return (new \DateTimeImmutable('now', new \DateTimeZone($tz)))->format('Y-m-d');
        } catch (\Exception) {
            return (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Berlin')))->format('Y-m-d');
        }
    }

    public static function state(array $row, string $today): string
    {
        if ((int)($row['active'] ?? 1) !== 1) {
            return 'paused';
        }
        if (!empty($row['valid_from']) && substr((string)$row['valid_from'], 0, 10) > $today) {
            return 'planned';
        }
        if (!empty($row['valid_until']) && substr((string)$row['valid_until'], 0, 10) < $today) {
            return 'expired';
        }
        return 'valid';
    }

    /**
     * Heute gültige Bausteine für einen Einsatzort.
     * @param string $mode insert | append
     * @param string $channel service | sales | marketing (Bausteine mit Kanal „all“ gelten immer mit)
     * @param int|null $areaId Bereich des Vorgangs; null = nur Bausteine ohne Bereich
     * @return list<array{id:int|string,title:string,body:string,area_id:mixed,channel:string}>
     */
    public static function forUse(Db $db, int $tid, string $mode, string $channel, ?int $areaId, ?string $today = null): array
    {
        $today ??= self::today($db, $tid);
        return $db->all("SELECT id, title, body, area_id, channel FROM text_snippets
                         WHERE tenant_id = ? AND mode = ? AND active = 1 AND channel IN ('all', ?)
                           AND (area_id IS NULL OR area_id = ?)
                           AND (valid_from IS NULL OR valid_from <= ?) AND (valid_until IS NULL OR valid_until >= ?)
                         ORDER BY position, title, id", [$tid, $mode, $channel, $areaId ?? 0, $today, $today]);
    }

    /** Platzhalter ersetzen; unbekannte bleiben leer (wie bei E-Mail-Vorlagen). */
    public static function render(string $text, array $vars): string
    {
        return preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', fn($m) => (string)($vars[$m[1]] ?? ''), $text) ?? $text;
    }

    /**
     * Text, der an eine ausgehende Mail angehängt wird (leer, wenn kein Baustein passt).
     * @param array $vars Platzhalterwerte (name, first_name, …)
     */
    public static function appendix(Db $db, int $tid, string $channel, ?int $areaId, array $vars): string
    {
        $parts = [];
        foreach (self::forUse($db, $tid, 'append', $channel, $areaId) as $s) {
            $t = trim(self::render((string)$s['body'], $vars));
            if ($t !== '') {
                $parts[] = $t;
            }
        }
        return implode("\n\n", $parts);
    }

    /**
     * Einsatzbereich und Bereich einer ausgehenden Nachricht ermitteln (Messages::queue).
     * @return array{0:string,1:?int}
     */
    public static function context(Db $db, int $tid, array $m, bool $marketing): array
    {
        $channel = $m['channel'] ?? ($marketing || !empty($m['campaign_id']) ? 'marketing' : (!empty($m['case_id']) ? 'service' : 'sales'));
        $area = $m['area_id'] ?? null;
        if ($area === null && !empty($m['case_id'])) {
            $area = $db->value('SELECT area_id FROM cases WHERE tenant_id = ? AND id = ?', [$tid, $m['case_id']]);
        }
        if ($area === null && !empty($m['campaign_id'])) {
            $area = $db->value('SELECT area_id FROM campaigns WHERE tenant_id = ? AND id = ?', [$tid, $m['campaign_id']]);
        }
        if ($area === null && !empty($m['lead_id'])) {
            $area = $db->value('SELECT area_id FROM leads WHERE tenant_id = ? AND id = ?', [$tid, $m['lead_id']]);
        }
        return [in_array($channel, ['service', 'sales', 'marketing'], true) ? $channel : 'sales', $area === null || $area === '' ? null : (int)$area];
    }

    /** Platzhalterwerte für eine Person (Kontakt/Lead) samt Mandant und Datum. */
    public static function vars(Db $db, int $tid, array $m, array $person = []): array
    {
        if (!$person && !empty($m['contact_id'])) {
            $person = $db->one('SELECT c.first_name, c.last_name, co.name AS company FROM contacts c LEFT JOIN companies co ON co.tenant_id = c.tenant_id AND co.id = c.company_id
                                WHERE c.tenant_id = ? AND c.id = ?', [$tid, $m['contact_id']]) ?? [];
        } elseif (!$person && !empty($m['lead_id'])) {
            $person = $db->one('SELECT first_name, last_name, company_name AS company FROM leads WHERE tenant_id = ? AND id = ?', [$tid, $m['lead_id']]) ?? [];
        }
        $first = (string)($person['first_name'] ?? '');
        $last = (string)($person['last_name'] ?? '');
        $vars = ['first_name' => $first, 'last_name' => $last, 'name' => trim("$first $last"), 'company' => (string)($person['company'] ?? ''),
            'tenant' => (string)$db->value('SELECT name FROM tenants WHERE id = ?', [$tid]), 'date' => fmt_date(self::today($db, $tid)), 'agent' => '', 'ticket' => ''];
        if (!empty($m['case_id'])) {
            $case = $db->one('SELECT number, requester_name, assignee_user_id FROM cases WHERE tenant_id = ? AND id = ?', [$tid, $m['case_id']]);
            $vars['ticket'] = (string)($case['number'] ?? '');
            $vars['name'] = $vars['name'] ?: (string)($case['requester_name'] ?? '');
            if (!empty($case['assignee_user_id'])) {
                $vars['agent'] = (string)$db->value('SELECT name FROM users WHERE id = ?', [$case['assignee_user_id']]);
            }
        }
        return $vars;
    }

    /**
     * Anhang vor eine systemseitige Fußzeile setzen („\n\n--\n…“: Ticket-Link, Abmeldelink), sonst ans Ende.
     */
    public static function attach(string $body, string $appendix): string
    {
        if ($appendix === '') {
            return $body;
        }
        $pos = strrpos($body, "\n\n--\n");
        if ($pos === false) {
            return rtrim($body) . "\n\n" . $appendix;
        }
        return rtrim(substr($body, 0, $pos)) . "\n\n" . $appendix . substr($body, $pos);
    }

    /**
     * Anhang in die HTML-Fassung des Mail-Editors (E-038) setzen: in einem Mail-Dokument (Newsletter) ans Ende des Inhalts,
     * sonst vor die systemseitige Fußzeile („<p>--<br>…“: Ticket-Link), sonst ans Ende. Der Text wird escaped.
     */
    public static function attachHtml(string $html, string $appendix): string
    {
        if ($appendix === '') {
            return $html;
        }
        $add = \App\Support\RichText::fromText($appendix);
        if (str_contains($html, '<!--appendix-->')) {
            return str_replace('<!--appendix-->', $add . '<!--appendix-->', $html);
        }
        $pos = strrpos($html, '<p>--<br>');
        return $pos === false ? $html . $add : substr($html, 0, $pos) . $add . substr($html, $pos);
    }
}
