<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Db;
use App\Core\HttpException;

/**
 * Dubletten erkennen und zusammenführen (Kontakte, Unternehmen).
 * Zusammenführen hängt alle Bezüge an den Hauptdatensatz, ergänzt leere Felder und markiert die Dublette
 * als gelöscht mit Verweis (merged_into_id). Die Einwilligung folgt der strengeren Angabe (Widerruf geht vor).
 */
final class Duplicates
{
    /** Tabellen mit Bezug auf Kontakte bzw. Unternehmen. */
    private const CONTACT_REFS = ['leads', 'opportunities', 'activities', 'outbound_messages', 'consent_log', 'contracts', 'cases', 'survey_responses'];
    private const COMPANY_REFS = ['contacts', 'leads', 'opportunities', 'activities', 'quotes', 'orders', 'projects', 'contracts', 'cases', 'survey_responses'];

    public static function openLeadByEmail(Db $db, int $tid, string $email): ?array
    {
        if ($email === '') {
            return null;
        }
        return $db->one("SELECT * FROM leads WHERE tenant_id = ? AND LOWER(email) = ? AND deleted_at IS NULL AND status IN ('new','contacted','qualified')
                         ORDER BY id DESC LIMIT 1", [$tid, mb_strtolower($email)]);
    }

    public static function contactByEmail(Db $db, int $tid, string $email, ?array $scope = null): ?array
    {
        if ($email === '') {
            return null;
        }
        [$w, $p] = $scope ?? ['x.tenant_id = ? AND x.deleted_at IS NULL', [$tid]];
        return $db->one("SELECT x.* FROM contacts x WHERE $w AND LOWER(x.email) = ? ORDER BY x.id LIMIT 1", [...$p, mb_strtolower($email)]);
    }

    public static function normalizeName(string $name): string
    {
        $n = mb_strtolower(trim($name));
        $n = preg_replace('/\b(gmbh|ag|kg|ug|ohg|gbr|e\.?\s?k|mbh|co|&|und|ltd|inc|se)\b\.?/u', ' ', $n);
        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $n));
    }

    /**
     * Mögliche Dubletten im Sichtbereich: Kontakte mit gleicher E-Mail, Unternehmen mit gleichem bereinigtem Namen.
     * @return list<list<array>> Gruppen mit mindestens zwei Einträgen
     */
    public static function candidates(Db $db, string $kind, array $scope): array
    {
        [$w, $p] = $scope;
        if ($kind === 'contact') {
            $rows = $db->all("SELECT x.id, x.first_name, x.last_name, x.email, x.company_id, x.created_at FROM contacts x
                              WHERE $w ORDER BY x.id LIMIT 5000", $p);
            // gleiche E-Mail-Adresse, außerdem gleicher Vor- und Nachname (Hinweis, z. B. neue Adresse nach Firmenwechsel)
            $groups = [];
            foreach ($rows as $r) {
                if ((string)$r['email'] !== '') {
                    $groups['mail:' . mb_strtolower((string)$r['email'])][] = $r;
                }
            }
            $inMail = [];
            foreach ($groups as $g) {
                if (count($g) > 1) {
                    foreach ($g as $r) {
                        $inMail[(int)$r['id']] = true;
                    }
                }
            }
            foreach ($rows as $r) {
                $name = trim((string)preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($r['first_name'] . ' ' . $r['last_name'])));
                if (trim((string)$r['first_name']) !== '' && trim((string)$r['last_name']) !== '') {
                    $groups['name:' . $name][] = $r;
                }
            }
            // Namensgruppen nur, wenn sie nicht vollständig in einer Adressgruppe aufgehen
            return array_values(array_filter($groups, fn($g, $k) => count($g) > 1
                && (str_starts_with($k, 'mail:') || array_filter($g, fn($r) => !isset($inMail[(int)$r['id']]))), ARRAY_FILTER_USE_BOTH));
        } else {
            $rows = $db->all("SELECT x.id, x.name, x.city, x.created_at FROM companies x WHERE $w ORDER BY x.id LIMIT 5000", $p);
            $key = fn($r) => self::normalizeName((string)$r['name']);
        }
        $groups = [];
        foreach ($rows as $r) {
            $k = $key($r);
            if ($k !== '') {
                $groups[$k][] = $r;
            }
        }
        return array_values(array_filter($groups, fn($g) => count($g) > 1));
    }

    public static function mergeContacts(Db $db, int $tid, array $primary, array $dup, ?int $actor): void
    {
        self::guard($primary, $dup, $tid);
        $db->tx(function (Db $db) use ($tid, $primary, $dup): void {
            $p = (int)$primary['id'];
            $d = (int)$dup['id'];
            foreach (self::CONTACT_REFS as $t) {
                $db->run("UPDATE $t SET contact_id = ? WHERE tenant_id = ? AND contact_id = ?", [$p, $tid, $d]);
            }
            // Kampagnen: nur übernehmen, wo der Hauptkontakt noch nicht Teilnehmer ist
            $db->run('UPDATE campaign_members SET contact_id = ? WHERE tenant_id = ? AND contact_id = ?
                      AND campaign_id NOT IN (SELECT campaign_id FROM (SELECT campaign_id FROM campaign_members WHERE tenant_id = ? AND contact_id = ?) t)',
                [$p, $tid, $d, $tid, $p]);
            self::moveSide($db, $tid, 'contact', $d, $p);
            $fill = [];
            foreach (['company_id', 'first_name', 'phone', 'position', 'city', 'source', 'contact_role', 'email'] as $f) {
                if (($primary[$f] ?? null) === null || $primary[$f] === '') {
                    if (($dup[$f] ?? null) !== null && $dup[$f] !== '') {
                        $fill[$f] = $dup[$f];
                    }
                }
            }
            // Einwilligung: Widerruf/Sperrvermerk gehen vor, sonst die belegte Erteilung
            $rank = ['revoked' => 3, 'granted' => 2, 'pending' => 1, 'unknown' => 0];
            $pc = (string)$primary['email_consent'];
            $dc = (string)$dup['email_consent'];
            if ($pc !== 'revoked' && ($dc === 'revoked' || ($rank[$dc] ?? 0) > ($rank[$pc] ?? 0))) {
                $fill['email_consent'] = $dc;
                $fill['consent_at'] = $dup['consent_at'];
            }
            if ((int)$dup['do_not_contact'] === 1) {
                $fill['do_not_contact'] = 1;
            }
            $fill['score'] = max((int)$primary['score'], (int)$dup['score']);
            $now = utc_now();
            $db->update('contacts', $fill + ['version' => (int)$primary['version'] + 1, 'updated_at' => $now],
                'tenant_id = ? AND id = ? AND version = ?', [$tid, $p, (int)$primary['version']]) === 1
                ?: throw new HttpException(409, 'Der Hauptkontakt wurde zwischenzeitlich geändert. Bitte neu laden.');
            $db->run('UPDATE contacts SET deleted_at = ?, merged_into_id = ?, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ?', [$now, $p, $now, $tid, $d]);
        });
    }

    public static function mergeCompanies(Db $db, int $tid, array $primary, array $dup, ?int $actor): void
    {
        self::guard($primary, $dup, $tid);
        $db->tx(function (Db $db) use ($tid, $primary, $dup): void {
            $p = (int)$primary['id'];
            $d = (int)$dup['id'];
            foreach (self::COMPANY_REFS as $t) {
                $db->run("UPDATE $t SET company_id = ? WHERE tenant_id = ? AND company_id = ?", [$p, $tid, $d]);
            }
            $db->run('UPDATE companies SET parent_company_id = ? WHERE tenant_id = ? AND parent_company_id = ? AND id <> ?', [$p, $tid, $d, $p]);
            self::moveSide($db, $tid, 'company', $d, $p);
            $fill = [];
            foreach (['website', 'industry', 'city', 'employees', 'parent_company_id'] as $f) {
                if (($primary[$f] ?? null) === null || $primary[$f] === '') {
                    if (($dup[$f] ?? null) !== null && $dup[$f] !== '' && !($f === 'parent_company_id' && (int)$dup[$f] === $p)) {
                        $fill[$f] = $dup[$f];
                    }
                }
            }
            if ($dup['notes']) {
                $fill['notes'] = trim(($primary['notes'] ?? '') . "\n\n[Aus zusammengeführtem Datensatz] " . $dup['notes']);
            }
            $order = ['former' => 1, 'prospect' => 2, 'customer' => 3];
            if (($order[$dup['customer_status']] ?? 0) > ($order[$primary['customer_status']] ?? 0)) {
                $fill['customer_status'] = $dup['customer_status'];
            }
            $now = utc_now();
            $db->update('companies', $fill + ['version' => (int)$primary['version'] + 1, 'updated_at' => $now],
                'tenant_id = ? AND id = ? AND version = ?', [$tid, $p, (int)$primary['version']]) === 1
                ?: throw new HttpException(409, 'Das Hauptunternehmen wurde zwischenzeitlich geändert. Bitte neu laden.');
            $db->run('UPDATE companies SET deleted_at = ?, merged_into_id = ?, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ?', [$now, $p, $now, $tid, $d]);
        });
    }

    /** Schlagwörter, Anhänge, eigene Felder mitnehmen. */
    private static function moveSide(Db $db, int $tid, string $resource, int $from, int $to): void
    {
        foreach ($db->all('SELECT tag_id FROM taggings WHERE tenant_id = ? AND resource = ? AND record_id = ?', [$tid, $resource, $from]) as $t) {
            if (!$db->value('SELECT 1 FROM taggings WHERE tenant_id = ? AND tag_id = ? AND resource = ? AND record_id = ?', [$tid, $t['tag_id'], $resource, $to])) {
                $db->insert('taggings', ['tenant_id' => $tid, 'tag_id' => $t['tag_id'], 'resource' => $resource, 'record_id' => $to, 'created_at' => utc_now()]);
            }
        }
        $db->run('DELETE FROM taggings WHERE tenant_id = ? AND resource = ? AND record_id = ?', [$tid, $resource, $from]);
        $db->run('UPDATE attachments SET record_id = ? WHERE tenant_id = ? AND resource = ? AND record_id = ?', [$to, $tid, $resource, $from]);
        foreach ($db->all('SELECT v.field_id, v.value FROM custom_values v JOIN custom_fields f ON f.tenant_id = v.tenant_id AND f.id = v.field_id
                           WHERE v.tenant_id = ? AND f.resource = ? AND v.record_id = ?', [$tid, $resource, $from]) as $v) {
            if (!$db->value('SELECT 1 FROM custom_values WHERE tenant_id = ? AND field_id = ? AND record_id = ? AND value IS NOT NULL AND value <> \'\'', [$tid, $v['field_id'], $to])) {
                $db->run('DELETE FROM custom_values WHERE tenant_id = ? AND field_id = ? AND record_id = ?', [$tid, $v['field_id'], $to]);
                $db->run('UPDATE custom_values SET record_id = ? WHERE tenant_id = ? AND field_id = ? AND record_id = ?', [$to, $tid, $v['field_id'], $from]);
            }
        }
    }

    private static function guard(array $primary, array $dup, int $tid): void
    {
        if ((int)$primary['id'] === (int)$dup['id']) {
            throw new HttpException(422, 'Ein Datensatz kann nicht mit sich selbst zusammengeführt werden.');
        }
        if ((int)$primary['tenant_id'] !== $tid || (int)$dup['tenant_id'] !== $tid || $primary['deleted_at'] || $dup['deleted_at']) {
            throw new HttpException(404, 'Datensatz nicht gefunden.');
        }
    }
}
