<?php
declare(strict_types=1);

namespace App\Support;

use App\Core\Db;
use App\Core\HttpException;

/**
 * Betroffenenrechte nach DSGVO: Auskunft (Art. 15) und Löschung durch Anonymisierung (Art. 17).
 * Bezugspunkt ist eine Person (Kontakt oder Lead) samt aller Datensätze mit derselben E-Mail-Adresse im Mandanten.
 * Geschäftsunterlagen (Chancen, Verträge, Tickets) bleiben erhalten, verlieren aber den Personenbezug.
 * Die Sperrliste (Hash der Adresse) bleibt, damit ein Werbewiderspruch weiter beachtet wird.
 */
final class Privacy
{
    /** @return array{contacts: list<int>, leads: list<int>, email: ?string} */
    public static function subject(Db $db, int $tid, string $kind, int $id): array
    {
        $table = $kind === 'lead' ? 'leads' : 'contacts';
        $row = $db->one("SELECT id, email FROM $table WHERE tenant_id = ? AND id = ?", [$tid, $id]) ?? throw new HttpException(404, 'Person nicht gefunden.');
        $email = $row['email'] ? mb_strtolower((string)$row['email']) : null;
        $contacts = $kind === 'contact' ? [$id] : [];
        $leads = $kind === 'lead' ? [$id] : [];
        $ids = fn(string $sql, array $p) => array_map('intval', array_column($db->all($sql, $p), 'id'));
        if ($email) {
            $contacts = array_values(array_unique([...$contacts, ...$ids('SELECT id FROM contacts WHERE tenant_id = ? AND LOWER(email) = ?', [$tid, $email])]));
            $leads = array_values(array_unique([...$leads, ...$ids('SELECT id FROM leads WHERE tenant_id = ? AND LOWER(email) = ?', [$tid, $email])]));
        }
        // Verknüpfte Datensätze derselben Person auch mit abweichender Adresse (Lead → überführter Kontakt und umgekehrt)
        if ($leads) {
            $contacts = array_values(array_unique([...$contacts, ...$ids('SELECT contact_id AS id FROM leads WHERE tenant_id = ? AND contact_id IS NOT NULL AND id IN (' . Db::placeholders(count($leads)) . ')', [$tid, ...$leads])]));
        }
        if ($contacts) {
            $leads = array_values(array_unique([...$leads, ...$ids('SELECT id FROM leads WHERE tenant_id = ? AND contact_id IN (' . Db::placeholders(count($contacts)) . ')', [$tid, ...$contacts])]));
        }
        // weitere Adressen und Namen der Person (für das Entfernen aus Freitexten, Protokoll und Benachrichtigungen)
        $terms = [];
        foreach ($contacts ? $db->all('SELECT first_name, last_name, email FROM contacts WHERE tenant_id = ? AND id IN (' . Db::placeholders(count($contacts)) . ')', [$tid, ...$contacts]) : [] as $r) {
            $terms[] = (string)$r['email'];
            $terms[] = trim($r['first_name'] . ' ' . $r['last_name']);
        }
        foreach ($leads ? $db->all('SELECT contact_name, email FROM leads WHERE tenant_id = ? AND id IN (' . Db::placeholders(count($leads)) . ')', [$tid, ...$leads]) : [] as $r) {
            $terms[] = (string)$r['email'];
            $terms[] = trim((string)$r['contact_name']);
        }
        $terms = array_values(array_unique(array_filter($terms, fn($t) => mb_strlen($t) >= 5 && !str_starts_with($t, 'Gelöschte'))));
        $emails = array_values(array_unique(array_map('mb_strtolower', array_filter($terms, fn($t) => str_contains($t, '@')))));
        return ['contacts' => $contacts, 'leads' => $leads, 'email' => $email, 'emails' => $emails, 'terms' => $terms];
    }

    /** Auskunft: alle personenbezogenen Daten in maschinenlesbarer Form. */
    public static function export(Db $db, int $tid, string $kind, int $id): array
    {
        $s = self::subject($db, $tid, $kind, $id);
        $in = fn(array $ids) => $ids ? implode(',', array_map('intval', $ids)) : '0';
        $c = $in($s['contacts']);
        $l = $in($s['leads']);
        $tenant = $db->one('SELECT name FROM tenants WHERE id = ?', [$tid]);
        $strip = fn(array $rows, array $drop = ['tenant_id', 'uuid', 'version', 'owner_user_id', 'team_id']) => array_map(fn($r) => array_diff_key($r, array_flip($drop)), $rows);
        $out = [
            'erstellt_am' => gmdate('c'),
            'verantwortlich' => $tenant['name'] ?? '',
            'hinweis' => 'Auskunft nach Art. 15 DSGVO über alle zu dieser Person gespeicherten Daten (Kontakte und Leads mit derselben E-Mail-Adresse).',
            'kontakte' => $strip($db->all("SELECT x.*, co.name AS unternehmen FROM contacts x LEFT JOIN companies co ON co.tenant_id = x.tenant_id AND co.id = x.company_id WHERE x.tenant_id = ? AND x.id IN ($c)", [$tid])),
            'leads' => $strip($db->all("SELECT * FROM leads WHERE tenant_id = ? AND id IN ($l)", [$tid])),
            'einwilligungen' => $strip($db->all("SELECT channel, action, source, created_at FROM consent_log WHERE tenant_id = ? AND (contact_id IN ($c) OR lead_id IN ($l)) ORDER BY id", [$tid])),
            'werbewiderspruch' => $s['email'] ? (bool)$db->value('SELECT 1 FROM suppressions WHERE tenant_id = ? AND email_hash = ?', [$tid, hash('sha256', $s['email'])]) : false,
            'kampagnen' => $db->all("SELECT cp.name AS kampagne, m.status, m.created_at, m.responded_at FROM campaign_members m JOIN campaigns cp ON cp.tenant_id = m.tenant_id AND cp.id = m.campaign_id
                                     WHERE m.tenant_id = ? AND (m.contact_id IN ($c) OR m.lead_id IN ($l))", [$tid]),
            'versandte_nachrichten' => $db->all("SELECT to_email, subject, body, status, sent_at, created_at FROM outbound_messages WHERE tenant_id = ? AND (contact_id IN ($c) OR lead_id IN ($l)"
                . ($s['email'] ? ' OR LOWER(to_email) = ?' : '') . ') ORDER BY id', $s['email'] ? [$tid, $s['email']] : [$tid]),
            'aktivitaeten' => $db->all("SELECT type, subject, body, due_at, done_at, created_at FROM activities WHERE tenant_id = ? AND deleted_at IS NULL AND (contact_id IN ($c) OR lead_id IN ($l)) ORDER BY id", [$tid]),
            'tickets' => array_map(function ($case) use ($db, $tid) {
                $case['nachrichten'] = $db->all("SELECT direction, from_email, body, created_at FROM case_messages WHERE tenant_id = ? AND case_id = ? AND direction <> 'note' ORDER BY id", [$tid, $case['id']]);
                unset($case['id']);
                return $case;
            }, $db->all("SELECT id, number, subject, description, status, requester_email, requester_name, created_at FROM cases WHERE tenant_id = ? AND (contact_id IN ($c)"
                . ($s['email'] ? ' OR LOWER(requester_email) = ?' : '') . ')', $s['email'] ? [$tid, $s['email']] : [$tid])),
            'verkaufschancen' => $db->all("SELECT title, amount_cents, currency, created_at, closed_at FROM opportunities WHERE tenant_id = ? AND deleted_at IS NULL AND contact_id IN ($c)", [$tid]),
            'vertraege' => $db->all("SELECT number, title, status, start_date, end_date FROM contracts WHERE tenant_id = ? AND deleted_at IS NULL AND contact_id IN ($c)", [$tid]),
            'bewertungen' => $db->all("SELECT type, score, comment, answered_at FROM survey_responses WHERE tenant_id = ? AND contact_id IN ($c) AND answered_at IS NOT NULL", [$tid]),
            'formulareingaben' => $s['email'] ? $db->all('SELECT data, created_at, confirmed_at FROM form_submissions WHERE tenant_id = ? AND LOWER(email) = ?', [$tid, $s['email']]) : [],
            'dateien' => $db->all("SELECT resource, filename, size_bytes, created_at FROM attachments WHERE tenant_id = ? AND deleted_at IS NULL AND ((resource = 'contact' AND record_id IN ($c)) OR (resource = 'lead' AND record_id IN ($l)))", [$tid]),
            'eigene_felder' => $db->all("SELECT f.resource, f.label, v.value FROM custom_values v JOIN custom_fields f ON f.tenant_id = v.tenant_id AND f.id = v.field_id
                                        WHERE v.tenant_id = ? AND ((f.resource = 'contact' AND v.record_id IN ($c)) OR (f.resource = 'lead' AND v.record_id IN ($l)))", [$tid]),
        ];
        foreach ($out['formulareingaben'] as &$f) {
            $f['data'] = json_decode((string)$f['data'], true);
        }
        return $out;
    }

    /** Löschung durch Anonymisierung. Gibt die Anzahl betroffener Datensätze zurück. */
    public static function anonymize(Db $db, int $tid, string $kind, int $id, ?int $actor, string $storage): int
    {
        $s = self::subject($db, $tid, $kind, $id);
        $n = 0;
        $db->tx(function (Db $db) use ($tid, $s, $actor, $storage, &$n): void {
            $now = utc_now();
            $c = $s['contacts'] ?: [0];
            $l = $s['leads'] ?: [0];
            $pc = Db::placeholders(count($c));
            $pl = Db::placeholders(count($l));
            if ($s['email']) {
                // Widerspruch bleibt wirksam, ohne die Adresse selbst zu speichern
                if (!$db->value('SELECT 1 FROM suppressions WHERE tenant_id = ? AND email_hash = ?', [$tid, hash('sha256', $s['email'])])) {
                    $db->insert('suppressions', ['tenant_id' => $tid, 'email_hash' => hash('sha256', $s['email']), 'reason' => 'loeschung', 'created_at' => $now]);
                }
            }
            foreach ($c as $cid) {
                if ($cid) {
                    $n += $db->run("UPDATE contacts SET first_name = '', last_name = ?, email = NULL, phone = NULL, position = NULL, city = NULL, contact_role = NULL, source = NULL,
                        email_consent = 'revoked', do_not_contact = 1, anonymized_at = ?, deleted_at = COALESCE(deleted_at, ?), version = version + 1, updated_at = ?
                        WHERE tenant_id = ? AND id = ?", ['Gelöschte Person #' . $cid, $now, $now, $now, $tid, $cid])->rowCount();
                }
            }
            foreach ($l as $lid) {
                if ($lid) {
                    $n += $db->run("UPDATE leads SET title = ?, contact_name = NULL, email = NULL, phone = NULL, notes = NULL, next_action = NULL, company_name = NULL,
                        email_consent = 'revoked', anonymized_at = ?, deleted_at = COALESCE(deleted_at, ?), version = version + 1, updated_at = ?
                        WHERE tenant_id = ? AND id = ?", ['Gelöschter Lead #' . $lid, $now, $now, $now, $tid, $lid])->rowCount();
                }
            }
            $db->run("UPDATE outbound_messages SET to_email = 'anonymisiert', body = '', subject = '(gelöscht)' WHERE tenant_id = ? AND (contact_id IN ($pc) OR lead_id IN ($pl)"
                . ($s['email'] ? ' OR LOWER(to_email) = ?' : '') . ')', [$tid, ...$c, ...$l, ...($s['email'] ? [$s['email']] : [])]);
            $db->run("UPDATE activities SET subject = '(gelöscht)', body = NULL, deleted_at = COALESCE(deleted_at, ?), updated_at = ? WHERE tenant_id = ? AND (contact_id IN ($pc) OR lead_id IN ($pl))
                      AND opportunity_id IS NULL AND project_id IS NULL AND case_id IS NULL", [$now, $now, $tid, ...$c, ...$l]);
            $db->run("UPDATE survey_responses SET comment = NULL WHERE tenant_id = ? AND contact_id IN ($pc)", [$tid, ...$c]);
            if ($s['email']) {
                $db->run("UPDATE form_submissions SET data = '{}', email = NULL WHERE tenant_id = ? AND LOWER(email) = ?", [$tid, $s['email']]);
                $db->run('UPDATE cases SET requester_email = NULL, requester_name = NULL, updated_at = ? WHERE tenant_id = ? AND LOWER(requester_email) = ?', [$now, $tid, $s['email']]);
                $db->run('UPDATE case_messages SET from_email = NULL WHERE tenant_id = ? AND LOWER(from_email) = ?', [$tid, $s['email']]);
            }
            // Tickets der Person: Inhalt, Nachrichten, Bewertungskommentar und Ticketdateien entfernen; Kennzahlen (Status, Zeiten) bleiben
            $emails = $s['emails'] ?: ['-'];
            $pe = Db::placeholders(count($emails));
            $caseIds = array_map('intval', array_column($db->all("SELECT id FROM cases WHERE tenant_id = ? AND (contact_id IN ($pc) OR LOWER(requester_email) IN ($pe))", [$tid, ...$c, ...$emails]), 'id')) ?: [0];
            $pk = Db::placeholders(count($caseIds));
            $db->run("UPDATE cases SET subject = '(gelöscht – Datenschutz)', description = NULL, csat_comment = NULL, requester_email = NULL, requester_name = NULL, updated_at = ?
                      WHERE tenant_id = ? AND id IN ($pk)", [$now, $tid, ...$caseIds]);
            $db->run("UPDATE case_messages SET body = '(gelöscht – Datenschutz)', from_email = NULL WHERE tenant_id = ? AND case_id IN ($pk)", [$tid, ...$caseIds]);
            foreach ($db->all("SELECT id, storage_key, deleted_at FROM attachments WHERE tenant_id = ? AND resource = 'case' AND record_id IN ($pk)", [$tid, ...$caseIds]) as $a) {
                @unlink(rtrim($storage, '/') . "/files/$tid/" . $a['storage_key']);
                $db->run("UPDATE attachments SET deleted_at = COALESCE(deleted_at, ?), filename = '(gelöscht)' WHERE tenant_id = ? AND id = ?", [$now, $tid, $a['id']]);
            }
            // Dateinamen auch bereits entfernter Anhänge der Person
            $db->run("UPDATE attachments SET filename = '(gelöscht)' WHERE tenant_id = ? AND ((resource = 'contact' AND record_id IN ($pc)) OR (resource = 'lead' AND record_id IN ($pl)))", [$tid, ...$c, ...$l]);
            $db->run("DELETE FROM custom_values WHERE tenant_id = ? AND field_id IN (SELECT id FROM custom_fields WHERE tenant_id = ? AND resource = 'contact') AND record_id IN ($pc)", [$tid, $tid, ...$c]);
            $db->run("DELETE FROM custom_values WHERE tenant_id = ? AND field_id IN (SELECT id FROM custom_fields WHERE tenant_id = ? AND resource = 'lead') AND record_id IN ($pl)", [$tid, $tid, ...$l]);
            $db->run("DELETE FROM taggings WHERE tenant_id = ? AND ((resource = 'contact' AND record_id IN ($pc)) OR (resource = 'lead' AND record_id IN ($pl)))", [$tid, ...$c, ...$l]);
            foreach ($db->all("SELECT id, storage_key FROM attachments WHERE tenant_id = ? AND deleted_at IS NULL AND ((resource = 'contact' AND record_id IN ($pc)) OR (resource = 'lead' AND record_id IN ($pl)))", [$tid, ...$c, ...$l]) as $a) {
                @unlink(rtrim($storage, '/') . "/files/$tid/" . $a['storage_key']);
                $db->run("UPDATE attachments SET deleted_at = ?, filename = '(gelöscht)' WHERE tenant_id = ? AND id = ?", [$now, $tid, $a['id']]);
            }
            // Adressen und Namen aus Freitexten entfernen: Verlauf, Benachrichtigungen, Änderungsprotokoll, Antwortspeicher der Synchronisation
            $fileNames = array_column($db->all("SELECT DISTINCT a.meta FROM audit_log a WHERE a.tenant_id = ? AND a.action = 'attachment.removed'
                AND ((a.resource = 'contact' AND a.record_id IN ($pc)) OR (a.resource = 'lead' AND a.record_id IN ($pl)))", [$tid, ...$c, ...$l]), 'meta');
            foreach ($fileNames as $meta) {
                $db->run("UPDATE audit_log SET meta = '{}' WHERE tenant_id = ? AND action = 'attachment.removed' AND meta = ?", [$tid, $meta]);
            }
            foreach ($s['terms'] as $term) {
                $variants = array_values(array_unique([$term, mb_strtolower($term), json_encode($term) !== false ? trim((string)json_encode($term), '"') : $term]));
                foreach ($variants as $v) {
                    $like = '%' . strtr($v, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
                    $db->run("UPDATE activities SET subject = REPLACE(subject, ?, '[anonymisiert]'), body = REPLACE(body, ?, '[anonymisiert]') WHERE tenant_id = ? AND (subject LIKE ? ESCAPE '!' OR body LIKE ? ESCAPE '!')", [$v, $v, $tid, $like, $like]);
                    $db->run("UPDATE notifications SET text = REPLACE(text, ?, '[anonymisiert]') WHERE tenant_id = ? AND text LIKE ? ESCAPE '!'", [$v, $tid, $like]);
                    $db->run("UPDATE audit_log SET meta = REPLACE(meta, ?, '[anonymisiert]') WHERE tenant_id = ? AND meta LIKE ? ESCAPE '!'", [$v, $tid, $like]);
                    $db->run("DELETE FROM sync_mutations WHERE tenant_id = ? AND result LIKE ? ESCAPE '!'", [$tid, $like]);
                }
            }
            $db->insert('audit_log', ['tenant_id' => $tid, 'actor_user_id' => $actor, 'action' => 'privacy.anonymized', 'resource' => 'person',
                'record_id' => (int)($s['contacts'][0] ?? $s['leads'][0] ?? 0), 'meta' => json_encode(['contacts' => $s['contacts'], 'leads' => $s['leads']]), 'created_at' => $now]);
        });
        return $n;
    }
}
