<?php
declare(strict_types=1);

namespace App\Marketing;

use App\Core\Db;
use App\Core\HttpException;
use App\Workflow\Events;

/**
 * CSV-Import neuer Adressen als Kontakte oder Leads.
 * Spalten werden über Überschriften erkannt (deutsch/englisch). Dubletten: gleiche E-Mail im Mandanten → ergänzen statt doppelt anlegen.
 * Einwilligung wird nur übernommen, wenn eine Einwilligungsspalte „ja“ enthält UND eine Herkunft angegeben ist.
 */
final class Importer
{
    public const MAX_ROWS = 5000;
    public const COLUMNS = [
        'first_name' => ['vorname', 'first name', 'firstname', 'first_name'],
        'last_name' => ['nachname', 'name', 'last name', 'lastname', 'last_name', 'familienname'],
        'email' => ['e-mail', 'email', 'mail', 'e-mail-adresse', 'emailadresse'],
        'phone' => ['telefon', 'phone', 'tel', 'telefonnummer', 'mobil'],
        'company' => ['firma', 'unternehmen', 'company', 'organisation', 'firmenname'],
        'position' => ['position', 'funktion', 'title', 'job title', 'rolle'],
        'city' => ['ort', 'stadt', 'city'],
        'industry' => ['branche', 'industry'],
        'source' => ['quelle', 'source', 'herkunft'],
        'consent' => ['einwilligung', 'consent', 'opt-in', 'optin', 'newsletter'],
        'tags' => ['tags', 'schlagwörter', 'schlagworte'],
        'notes' => ['notiz', 'notizen', 'bemerkung', 'notes'],
    ];

    /** @return array{header:array,rows:array,map:array} */
    public static function parse(string $csv): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? $csv;         // BOM
        if (!mb_check_encoding($csv, 'UTF-8')) {
            $csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1252');    // Excel-Export
        }
        $lines = preg_split('/\r\n|\n|\r/', trim($csv)) ?: [];
        if (count($lines) < 2) {
            throw new HttpException(422, 'Die Datei enthält keine Datenzeilen.');
        }
        $first = $lines[0];
        $delim = substr_count($first, ';') >= substr_count($first, ',') ? ';' : ',';
        if (substr_count($first, "\t") > substr_count($first, $delim)) {
            $delim = "\t";
        }
        $header = array_map(fn($h) => mb_strtolower(trim($h)), str_getcsv($first, $delim, '"', ''));
        $map = [];
        foreach ($header as $i => $h) {
            foreach (self::COLUMNS as $field => $names) {
                if (in_array($h, $names, true) && !in_array($field, $map, true)) {
                    $map[$i] = $field;
                }
            }
        }
        if (!in_array('last_name', $map, true) && !in_array('email', $map, true) && !in_array('company', $map, true)) {
            throw new HttpException(422, 'Keine bekannte Spalte gefunden. Erwartet z. B. „Vorname;Nachname;E-Mail;Firma“.');
        }
        $rows = [];
        foreach (array_slice($lines, 1) as $n => $line) {
            if (trim($line) === '') {
                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                throw new HttpException(422, 'Höchstens ' . self::MAX_ROWS . ' Zeilen je Import.');
            }
            $cells = str_getcsv($line, $delim, '"', '');
            $row = ['_line' => $n + 2];
            foreach ($map as $i => $field) {
                $row[$field] = mb_substr(trim((string)($cells[$i] ?? '')), 0, 190);
            }
            $rows[] = $row;
        }
        return ['header' => $header, 'rows' => $rows, 'map' => $map];
    }

    /** Sichtbereichsfilter [sql, params] mit Alias x; null = keine Einschränkung (Systemaufruf). */
    private static function inScope(Db $db, string $table, int $id, ?array $scope): bool
    {
        if ($scope === null) {
            return true;
        }
        return (bool)$db->value("SELECT 1 FROM $table x WHERE x.id = ? AND {$scope[0]}", [$id, ...$scope[1]]);
    }

    /**
     * @param array $opts entity(contact|lead), owner_user_id, team_id, campaign_id, consent_source, actor
     * @return array{created:int,updated:int,skipped:int,errors:array,consents:int,enrolled:int}
     */
    public static function run(Db $db, int $tid, string $csv, array $opts): array
    {
        $parsed = self::parse($csv);
        $entity = $opts['entity'] === 'lead' ? 'lead' : 'contact';
        $stats = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => [], 'consents' => 0, 'enrolled' => 0];
        $consentSource = trim((string)($opts['consent_source'] ?? ''));
        $created = ['contact' => [], 'lead' => []];
        $db->tx(function (Db $db) use ($tid, $parsed, $entity, $opts, $consentSource, &$stats, &$created) {
            $now = utc_now();
            $own = ['owner_user_id' => $opts['owner_user_id'] ?? null, 'team_id' => $opts['team_id'] ?? null];
            foreach ($parsed['rows'] as $r) {
                $email = mb_strtolower($r['email'] ?? '');
                if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $stats['errors'][] = "Zeile {$r['_line']}: ungültige E-Mail „{$email}“";
                    $stats['skipped']++;
                    continue;
                }
                $name = trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? ''));
                if ($name === '' && $email === '' && ($r['company'] ?? '') === '') {
                    $stats['skipped']++;
                    continue;
                }
                $consent = $consentSource !== '' && in_array(mb_strtolower($r['consent'] ?? ''), ['ja', 'yes', 'true', '1', 'x', 'j'], true);
                if ($entity === 'contact') {
                    $existing = $email !== '' ? $db->one('SELECT * FROM contacts WHERE tenant_id = ? AND email = ? AND deleted_at IS NULL', [$tid, $email]) : null;
                    if ($existing && !self::inScope($db, 'contacts', (int)$existing['id'], $opts['update_scope']['contact'] ?? null)) {
                        // Dublette außerhalb des eigenen Sichtbereichs: weder ändern noch Einwilligung/Tags/Kampagne setzen
                        $stats['skipped']++;
                        $stats['errors'][] = "Zeile {$r['_line']}: Kontakt existiert bereits (nicht in Ihrem Bearbeitungsbereich) – übersprungen";
                        continue;
                    }
                    $companyId = null;
                    if (($r['company'] ?? '') !== '') {
                        $companyId = $db->value('SELECT id FROM companies WHERE tenant_id = ? AND LOWER(name) = LOWER(?) AND deleted_at IS NULL', [$tid, $r['company']])
                            ?: $db->insert('companies', ['tenant_id' => $tid, 'name' => $r['company'], 'city' => $r['city'] ?? null, 'industry' => $r['industry'] ?? null,
                                'created_at' => $now, 'updated_at' => $now] + $own);
                    }
                    if ($existing) {
                        $fill = [];
                        foreach (['first_name', 'phone', 'position', 'city', 'source'] as $f) {
                            if (($r[$f] ?? '') !== '' && ($existing[$f] ?? '') === '') {
                                $fill[$f] = $r[$f];
                            }
                        }
                        if ($companyId && !$existing['company_id']) {
                            $fill['company_id'] = (int)$companyId;
                        }
                        if ($fill) {
                            $db->update('contacts', $fill + ['version' => (int)$existing['version'] + 1, 'updated_at' => $now], 'tenant_id = ? AND id = ?', [$tid, $existing['id']]);
                            $stats['updated']++;
                        } else {
                            $stats['skipped']++;
                        }
                        $id = (int)$existing['id'];
                    } else {
                        $id = $db->insert('contacts', ['tenant_id' => $tid, 'company_id' => $companyId ? (int)$companyId : null,
                            'first_name' => $r['first_name'] ?? '', 'last_name' => ($r['last_name'] ?? '') !== '' ? $r['last_name'] : ($email ?: ($r['company'] ?? '')),
                            'email' => $email ?: null, 'phone' => ($r['phone'] ?? '') ?: null, 'position' => ($r['position'] ?? '') ?: null,
                            'city' => ($r['city'] ?? '') ?: null, 'source' => ($r['source'] ?? '') ?: 'Import', 'lifecycle_stage' => 'subscriber',
                            'created_at' => $now, 'updated_at' => $now] + $own);
                        $stats['created']++;
                        $created['contact'][] = $id;
                    }
                    if ($consent && ($existing['email_consent'] ?? '') !== 'revoked') {
                        $stats['consents'] += (int)Consent::set($db, $tid, $id, null, 'granted', 'Import: ' . $consentSource, $opts['actor'] ?? null);
                    }
                    foreach (array_filter(array_map('trim', explode(',', $r['tags'] ?? ''))) as $tag) {
                        \App\Support\Tags::add($db, $tid, 'contact', $id, $tag);
                    }
                    $enrollIds = ['contact' => [$id], 'lead' => []];
                } else {
                    $existing = $email !== '' ? $db->one("SELECT * FROM leads WHERE tenant_id = ? AND email = ? AND deleted_at IS NULL AND status <> 'converted'", [$tid, $email]) : null;
                    if ($existing && !self::inScope($db, 'leads', (int)$existing['id'], $opts['update_scope']['lead'] ?? null)) {
                        $stats['skipped']++;
                        $stats['errors'][] = "Zeile {$r['_line']}: Lead existiert bereits (nicht in Ihrem Bearbeitungsbereich) – übersprungen";
                        continue;
                    }
                    if ($existing) {
                        $stats['skipped']++;
                        $id = (int)$existing['id'];
                    } else {
                        $id = $db->insert('leads', ['tenant_id' => $tid, 'title' => mb_substr(($r['company'] ?? '') !== '' ? $r['company'] : ($name ?: $email), 0, 190),
                            'company_name' => ($r['company'] ?? '') ?: null, 'contact_name' => $name ?: null, 'email' => $email ?: null,
                            'phone' => ($r['phone'] ?? '') ?: null, 'source' => ($r['source'] ?? '') ?: 'Import', 'notes' => ($r['notes'] ?? '') ?: null,
                            'status' => 'new', 'priority' => 'normal', 'campaign_id' => $opts['campaign_id'] ?? null,
                            'created_at' => $now, 'updated_at' => $now] + $own);
                        $stats['created']++;
                        $created['lead'][] = $id;
                    }
                    if ($consent && ($existing['email_consent'] ?? '') !== 'revoked') {
                        $stats['consents'] += (int)Consent::set($db, $tid, null, $id, 'granted', 'Import: ' . $consentSource, $opts['actor'] ?? null);
                    }
                    $enrollIds = ['contact' => [], 'lead' => [$id]];
                }
                if (!empty($opts['campaign_id'])) {
                    $stats['enrolled'] += Campaigns::enroll($db, $tid, (int)$opts['campaign_id'], $enrollIds['contact'], $enrollIds['lead'], 'import');
                }
            }
            $db->insert('import_jobs', ['tenant_id' => $tid, 'entity' => $entity, 'filename' => mb_substr((string)($opts['filename'] ?? 'import.csv'), 0, 190),
                'campaign_id' => $opts['campaign_id'] ?? null, 'consent_source' => $consentSource ?: null,
                'stats' => json_encode(array_diff_key($stats, ['errors' => 1]) + ['errors' => count($stats['errors'])]), 'status' => 'done',
                'created_by_user_id' => $opts['actor'] ?? null, 'created_at' => $now, 'updated_at' => $now]);
        });
        // Ereignisse nach Abschluss der Transaktion
        foreach ($created['contact'] as $id) {
            Events::emit($db, $tid, $opts['actor'] ?? null, 'contact.created', 'contact', $id);
        }
        foreach ($created['lead'] as $id) {
            Events::emit($db, $tid, $opts['actor'] ?? null, 'lead.created', 'lead', $id);
        }
        return $stats;
    }
}
