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
        // Merkmale der Person für das Schwärzen von Freitexten: E-Mail-Adressen (eindeutig, mandantenweit) und
        // Namen, Telefon, Ort (nicht eindeutig – nur in Einträgen, die nachweislich zu dieser Person gehören)
        $emails = $email ? [$email] : [];
        $terms = [];
        foreach ($contacts ? $db->all('SELECT first_name, last_name, email, phone, city, uuid FROM contacts WHERE tenant_id = ? AND id IN (' . Db::placeholders(count($contacts)) . ')', [$tid, ...$contacts]) : [] as $r) {
            $emails[] = (string)$r['email'];
            array_push($terms, trim($r['first_name'] . ' ' . $r['last_name']), (string)$r['first_name'], (string)$r['last_name'], (string)$r['phone'], (string)$r['city']);
        }
        foreach ($leads ? $db->all('SELECT contact_name, email, phone, company_name FROM leads WHERE tenant_id = ? AND id IN (' . Db::placeholders(count($leads)) . ')', [$tid, ...$leads]) : [] as $r) {
            $emails[] = (string)$r['email'];
            $terms[] = trim((string)$r['contact_name']);
            array_push($terms, ...array_filter(preg_split('/\s+/u', trim((string)$r['contact_name'])) ?: [], fn($w) => mb_strlen($w) >= 4));   // Namensteile, keine Füllwörter wie „von“
            $terms[] = (string)$r['phone'];
        }
        $emails = array_values(array_unique(array_filter(array_map('mb_strtolower', $emails), fn($e) => str_contains($e, '@'))));
        $terms = array_values(array_unique(array_filter($terms, fn($t) => mb_strlen(trim($t)) >= 3 && !str_starts_with($t, 'Gelöscht'))));
        usort($terms, fn($a, $b) => mb_strlen($b) <=> mb_strlen($a));    // längste zuerst („Anna Schmidt“ vor „Anna“)
        $uuids = $contacts ? array_values(array_filter(array_column($db->all('SELECT uuid FROM contacts WHERE tenant_id = ? AND id IN (' . Db::placeholders(count($contacts)) . ')', [$tid, ...$contacts]), 'uuid'))) : [];
        return ['contacts' => $contacts, 'leads' => $leads, 'email' => $email, 'emails' => $emails, 'terms' => $terms, 'uuids' => $uuids];
    }

    /** Begriffe ohne Rücksicht auf Groß-/Kleinschreibung schwärzen (auch JSON-maskierte Umlaute). */
    private static function redact(?string $text, array $terms): ?string
    {
        if ($text === null || $text === '' || !$terms) {
            return $text;
        }
        foreach ($terms as $t) {
            foreach (array_unique([$t, trim((string)json_encode($t), '"')]) as $v) {
                // nur ganze Wörter (kein „Schmidt“ in „Schmidtke“, keine verstümmelten JSON-Schlüssel)
                $text = preg_replace('/(?<![\p{L}\p{N}])' . preg_quote($v, '/') . '(?![\p{L}\p{N}])/iu', '[anonymisiert]', $text) ?? $text;
            }
        }
        return $text;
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
            'verteiler' => $db->all("SELECT ml.name AS verteiler, m.created_at AS aufgenommen, m.unsubscribed_at AS abgemeldet FROM mailing_list_members m
                                     JOIN mailing_lists ml ON ml.tenant_id = m.tenant_id AND ml.id = m.list_id WHERE m.tenant_id = ? AND m.contact_id IN ($c)", [$tid]),
            'versandte_nachrichten' => $db->all("SELECT to_email, subject, body, status, sent_at, opened_at, created_at FROM outbound_messages WHERE tenant_id = ? AND (contact_id IN ($c) OR lead_id IN ($l)"
                . ($s['email'] ? ' OR LOWER(to_email) = ?' : '') . ') ORDER BY id', $s['email'] ? [$tid, $s['email']] : [$tid]),
            'aktivitaeten' => $db->all("SELECT type, subject, body, due_at, done_at, created_at FROM activities WHERE tenant_id = ? AND deleted_at IS NULL AND (contact_id IN ($c) OR lead_id IN ($l)) ORDER BY id", [$tid]),
            'tickets' => array_map(function ($case) use ($db, $tid) {
                $case['nachrichten'] = $db->all("SELECT direction, from_email, body, created_at FROM case_messages WHERE tenant_id = ? AND case_id = ? AND direction <> 'note' ORDER BY id", [$tid, $case['id']]);
                unset($case['id']);
                return $case;
            }, $db->all("SELECT id, number, subject, description, status, requester_email, requester_name, created_at FROM cases WHERE tenant_id = ? AND (contact_id IN ($c)"
                . ($s['email'] ? ' OR LOWER(requester_email) = ?' : '') . ')', $s['email'] ? [$tid, $s['email']] : [$tid])),
            'verkaufschancen' => $db->all("SELECT title, amount_cents, currency, created_at, closed_at FROM opportunities WHERE tenant_id = ? AND deleted_at IS NULL AND contact_id IN ($c)", [$tid]),
            'angebote' => $db->all("SELECT q.number, q.title, q.status, q.sent_at, q.decided_at FROM quotes q JOIN opportunities o ON o.tenant_id = q.tenant_id AND o.id = q.opportunity_id
                                    WHERE q.tenant_id = ? AND q.deleted_at IS NULL AND o.contact_id IN ($c)", [$tid]),
            'angebotsannahmen' => $db->all("SELECT a.meta, a.created_at FROM audit_log a JOIN quotes q ON q.tenant_id = a.tenant_id AND q.id = a.record_id
                                            JOIN opportunities o ON o.tenant_id = q.tenant_id AND o.id = q.opportunity_id
                                            WHERE a.tenant_id = ? AND a.action = 'quote.accepted_online' AND a.resource = 'quote' AND o.contact_id IN ($c)", [$tid]),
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
            $db->run("DELETE FROM mailing_list_members WHERE tenant_id = ? AND contact_id IN ($pc)", [$tid, ...$c]);
            $db->run("UPDATE outbound_messages SET to_email = 'anonymisiert', body = '', body_html = NULL, subject = '(gelöscht)' WHERE tenant_id = ? AND (contact_id IN ($pc) OR lead_id IN ($pl)"
                . ($s['email'] ? ' OR LOWER(to_email) = ?' : '') . ')', [$tid, ...$c, ...$l, ...($s['email'] ? [$s['email']] : [])]);
            $db->run("UPDATE activities SET subject = '(gelöscht)', body = NULL, body_html = NULL, deleted_at = COALESCE(deleted_at, ?), updated_at = ? WHERE tenant_id = ? AND (contact_id IN ($pc) OR lead_id IN ($pl))
                      AND opportunity_id IS NULL AND project_id IS NULL AND case_id IS NULL", [$now, $now, $tid, ...$c, ...$l]);
            $db->run("UPDATE survey_responses SET comment = NULL WHERE tenant_id = ? AND contact_id IN ($pc)", [$tid, ...$c]);
            // Formulareingänge der Person: Antworten je Feld (E-042) löschen, Eingang leeren; auch über die Kontaktverknüpfung des Mail-Catchers
            $subIds = array_map('intval', array_column($db->all("SELECT id FROM form_submissions WHERE tenant_id = ? AND (contact_id IN ($pc)"
                . ($s['email'] ? ' OR LOWER(email) = ?' : '') . ')', [$tid, ...$c, ...($s['email'] ? [$s['email']] : [])]), 'id'));
            foreach (array_chunk($subIds, 500) as $chunk) {
                $db->run('DELETE FROM form_answers WHERE tenant_id = ? AND submission_id IN (' . Db::placeholders(count($chunk)) . ')', [$tid, ...$chunk]);
                $db->run("UPDATE form_submissions SET data = '{}', email = NULL, topics = NULL, contact_id = NULL WHERE tenant_id = ? AND id IN (" . Db::placeholders(count($chunk)) . ')', [$tid, ...$chunk]);
            }
            if ($s['email']) {
                $db->run("UPDATE form_submissions SET data = '{}', email = NULL WHERE tenant_id = ? AND LOWER(email) = ?", [$tid, $s['email']]);
                $db->run('UPDATE case_messages SET from_email = NULL WHERE tenant_id = ? AND LOWER(from_email) = ?', [$tid, $s['email']]);
                $db->run("UPDATE inbound_emails SET from_email = NULL, subject = '(gelöscht)' WHERE tenant_id = ? AND LOWER(from_email) = ?", [$tid, $s['email']]);
            }
            // Tickets der Person: Inhalt, Nachrichten, Bewertungskommentar und Ticketdateien entfernen; Kennzahlen (Status, Zeiten) bleiben
            $emails = $s['emails'] ?: ['-'];
            $pe = Db::placeholders(count($emails));
            $caseIds = array_map('intval', array_column($db->all("SELECT id FROM cases WHERE tenant_id = ? AND (contact_id IN ($pc) OR LOWER(requester_email) IN ($pe))", [$tid, ...$c, ...$emails]), 'id')) ?: [0];
            $pk = Db::placeholders(count($caseIds));
            $db->run("UPDATE cases SET subject = '(gelöscht – Datenschutz)', description = NULL, resolution = NULL, csat_comment = NULL, requester_email = NULL, requester_name = NULL, portal_token_hash = NULL, updated_at = ?
                      WHERE tenant_id = ? AND id IN ($pk)", [$now, $tid, ...$caseIds]);
            $db->run("UPDATE case_messages SET body = '(gelöscht – Datenschutz)', body_html = NULL, subject = NULL, from_email = NULL WHERE tenant_id = ? AND case_id IN ($pk)", [$tid, ...$caseIds]);
            $db->run("UPDATE inbound_emails SET from_email = NULL, subject = '(gelöscht)' WHERE tenant_id = ? AND case_id IN ($pk)", [$tid, ...$caseIds]);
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
            // Freitexte schwärzen. Namen, Telefon und Ort nur in Einträgen dieser Person (kein Treffer bei Namensvettern
            // oder Allerweltswörtern), E-Mail-Adressen mandantenweit (eindeutig).
            $all = [...$s['emails'], ...$s['terms']];
            $esc = fn(string $v) => '%' . strtr($v, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $own = function (string $table, string $idCol, string $textCols, string $where, array $params, array $terms) use ($db, $tid): void {
                $cols = array_map('trim', explode(',', $textCols));
                foreach ($db->all("SELECT $idCol, $textCols FROM $table WHERE tenant_id = ? AND ($where)", [$tid, ...$params]) as $r) {
                    $set = [];
                    foreach ($cols as $col) {
                        $new = self::redact($r[$col], $terms);
                        if ($new !== $r[$col]) {
                            $set[$col] = $new;
                        }
                    }
                    if ($set) {
                        $db->update($table, $set, "tenant_id = ? AND $idCol = ?", [$tid, $r[$idCol]]);
                    }
                }
            };
            // Verlauf der Person, der an Chance, Projekt oder Ticket erhalten bleibt: Notiz entfernen, Betreff schwärzen
            $db->run("UPDATE activities SET body = NULL, body_html = NULL, updated_at = ? WHERE tenant_id = ? AND (contact_id IN ($pc) OR lead_id IN ($pl) OR case_id IN ($pk))", [$now, $tid, ...$c, ...$l, ...$caseIds]);
            $own('activities', 'id', 'subject', "contact_id IN ($pc) OR lead_id IN ($pl) OR case_id IN ($pk)", [...$c, ...$l, ...$caseIds], $all);
            // Benachrichtigungen und Protokolleinträge zu den Datensätzen der Person
            $links = [...array_map(fn($x) => "/contacts/$x", $c), ...array_map(fn($x) => "/leads/$x", $l), ...array_map(fn($x) => "/cases/$x", $caseIds)];
            $own('notifications', 'id', 'text', 'link IN (' . Db::placeholders(count($links)) . ')', $links, $all);
            $own('audit_log', 'id', 'meta', "(resource = 'contact' AND record_id IN ($pc)) OR (resource = 'lead' AND record_id IN ($pl)) OR (resource = 'case' AND record_id IN ($pk))", [...$c, ...$l, ...$caseIds], $all);
            $db->run("UPDATE audit_log SET meta = '{}' WHERE tenant_id = ? AND action = 'attachment.removed' AND ((resource = 'contact' AND record_id IN ($pc)) OR (resource = 'lead' AND record_id IN ($pl)))", [$tid, ...$c, ...$l]);
            // E-Mail-Adressen überall im Mandanten (z. B. „Angebot … an x@y versendet“), Sync-Antwortspeicher mit Adresse oder Kennung der Person
            foreach ($s['emails'] as $e) {
                $own('activities', 'id', 'subject, body', "LOWER(subject) LIKE ? ESCAPE '!' OR LOWER(body) LIKE ? ESCAPE '!'", [$esc($e), $esc($e)], [$e]);
                $own('notifications', 'id', 'text', "LOWER(text) LIKE ? ESCAPE '!'", [$esc($e)], [$e]);
                $own('audit_log', 'id', 'meta', "LOWER(meta) LIKE ? ESCAPE '!'", [$esc($e)], [$e]);
                $db->run("DELETE FROM sync_mutations WHERE tenant_id = ? AND LOWER(result) LIKE ? ESCAPE '!'", [$tid, $esc($e)]);
            }
            foreach ($s['uuids'] as $u) {
                $db->run("DELETE FROM sync_mutations WHERE tenant_id = ? AND result LIKE ? ESCAPE '!'", [$tid, $esc((string)$u)]);
            }
            $db->insert('audit_log', ['tenant_id' => $tid, 'actor_user_id' => $actor, 'action' => 'privacy.anonymized', 'resource' => 'person',
                'record_id' => (int)($s['contacts'][0] ?? $s['leads'][0] ?? 0), 'meta' => json_encode(['contacts' => $s['contacts'], 'leads' => $s['leads']]), 'created_at' => $now]);
        });
        return $n;
    }
}
