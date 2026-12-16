<?php
declare(strict_types=1);

namespace App\Service;

use App\Core\Db;
use App\Core\HttpException;
use App\Marketing\Messages;
use App\Workflow\Events;

/** Kundenzufriedenheit: NPS (0–10, Weiterempfehlung) und CSAT (1–5, Ticketzufriedenheit) per Einmal-Link. */
final class Surveys
{
    public const TYPES = ['nps' => [0, 10, 'Wie wahrscheinlich ist es, dass Sie uns weiterempfehlen?'], 'csat' => [1, 5, 'Wie zufrieden waren Sie mit der Bearbeitung Ihres Anliegens?']];

    public static function send(Db $db, int $tid, string $type, int $contactId, array $refs = [], bool $marketing = false): ?int
    {
        $contact = $db->one('SELECT * FROM contacts WHERE tenant_id = ? AND id = ? AND deleted_at IS NULL', [$tid, $contactId]);
        if (!$contact || !$contact['email'] || !isset(self::TYPES[$type])) {
            return null;
        }
        $token = random_token();
        $id = $db->insert('survey_responses', ['tenant_id' => $tid, 'type' => $type, 'contact_id' => $contactId, 'company_id' => $contact['company_id'],
            'case_id' => $refs['case_id'] ?? null, 'project_id' => $refs['project_id'] ?? null, 'token_hash' => hash('sha256', $token), 'sent_at' => utc_now()]);
        $q = self::TYPES[$type][2];
        Messages::queue($db, $tid, ['to_email' => $contact['email'], 'subject' => $type === 'nps' ? 'Ihre Meinung ist uns wichtig' : 'Wie zufrieden waren Sie?',
            'body' => "Guten Tag {$contact['first_name']} {$contact['last_name']},\n\n$q\nIhre Bewertung (dauert 10 Sekunden): {{base}}/s/$token\n\nVielen Dank!",
            'contact_id' => $contactId, 'case_id' => $refs['case_id'] ?? null], $marketing, $contact);
        return $id;
    }

    /**
     * NPS-Sammelumfrage an Kontakte einer Zielgruppe. Per E-Mail gilt eine Zufriedenheitsabfrage als Werbung (BGH VI ZR 225/17):
     * nur mit Einwilligung, nie an gesperrte Adressen, höchstens alle 90 Tage je Kontakt.
     * @return array{sent:int, skipped:int}
     */
    public static function sendNpsToContacts(Db $db, int $tid, array $contactIds): array
    {
        $since = gmdate('Y-m-d H:i:s', time() - 90 * 86400);
        $sent = $skipped = 0;
        foreach (array_unique(array_map('intval', $contactIds)) as $cid) {
            $k = $db->one('SELECT email_consent, do_not_contact, email FROM contacts WHERE tenant_id = ? AND id = ? AND deleted_at IS NULL', [$tid, $cid]);
            if (!$k || $k['email_consent'] !== 'granted' || (int)$k['do_not_contact'] === 1 || !$k['email']
                || $db->value("SELECT 1 FROM survey_responses WHERE tenant_id = ? AND contact_id = ? AND type = 'nps' AND sent_at >= ?", [$tid, $cid, $since])) {
                $skipped++;
                continue;
            }
            self::send($db, $tid, 'nps', $cid, [], true) ? $sent++ : $skipped++;
        }
        return ['sent' => $sent, 'skipped' => $skipped];
    }

    public static function find(Db $db, string $token): ?array
    {
        return $db->one('SELECT * FROM survey_responses WHERE token_hash = ?', [hash('sha256', $token)]);
    }

    public static function answer(Db $db, string $token, int $score, string $comment): array
    {
        $r = self::find($db, $token);
        if (!$r) {
            throw new HttpException(404, 'Diese Umfrage ist nicht (mehr) verfügbar.');
        }
        [$min, $max] = self::TYPES[$r['type']];
        if ($score < $min || $score > $max) {
            throw new HttpException(422, "Bitte einen Wert von $min bis $max wählen.");
        }
        if ($r['answered_at']) {
            return $r; // nur einmal werten
        }
        $tid = (int)$r['tenant_id'];
        $db->run('UPDATE survey_responses SET score = ?, comment = ?, answered_at = ? WHERE id = ? AND answered_at IS NULL', [$score, mb_substr($comment, 0, 2000) ?: null, utc_now(), $r['id']]);
        if ($r['case_id']) {
            $db->run('UPDATE cases SET csat_score = ?, csat_comment = ?, updated_at = ? WHERE tenant_id = ? AND id = ?', [$score, mb_substr($comment, 0, 2000) ?: null, utc_now(), $tid, $r['case_id']]);
        }
        Events::emit($db, $tid, null, 'survey.answered', 'survey', (int)$r['id'], [], 'survey.answered:' . $r['id']);
        return $r;
    }

    /** NPS = %Promotoren (9–10) − %Kritiker (0–6). */
    public static function nps(array $scores): ?int
    {
        if (!$scores) {
            return null;
        }
        $pro = count(array_filter($scores, fn($s) => $s >= 9));
        $det = count(array_filter($scores, fn($s) => $s <= 6));
        return (int)round(100 * ($pro - $det) / count($scores));
    }
}
