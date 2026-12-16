<?php
declare(strict_types=1);

namespace App\Marketing;

use App\Core\Db;

/** Werbeeinwilligung (DSGVO Art. 6/7, UWG § 7): Status am Datensatz + lückenloses Protokoll. */
final class Consent
{
    public const STATUS = ['unknown' => 'unbekannt', 'pending' => 'ausstehend (Double-Opt-In)', 'granted' => 'erteilt', 'revoked' => 'widerrufen', 'blocked' => 'Erteilung abgelehnt (Abmeldung)'];

    /**
     * @param bool $liftSuppression nur bei bestätigtem Double-Opt-In: hebt eine frühere Abmeldung auf.
     * @return bool false, wenn eine Erteilung wegen Abmeldung (Sperrliste) nicht übernommen wurde
     */
    public static function set(Db $db, int $tid, ?int $contactId, ?int $leadId, string $status, string $source, ?int $actor, bool $liftSuppression = false): bool
    {
        if (!isset(self::STATUS[$status]) || (!$contactId && !$leadId)) {
            return false;
        }
        $email = $contactId ? $db->value('SELECT email FROM contacts WHERE tenant_id = ? AND id = ?', [$tid, $contactId])
            : $db->value('SELECT email FROM leads WHERE tenant_id = ? AND id = ?', [$tid, $leadId]);
        $hash = $email ? hash('sha256', mb_strtolower((string)$email)) : null;
        if ($status === 'granted' && $hash && !$liftSuppression && $db->value('SELECT 1 FROM suppressions WHERE tenant_id = ? AND email_hash = ?', [$tid, $hash])) {
            // Widerspruch geht vor: Import, Formular ohne Bestätigung oder manuelle Erfassung heben eine Abmeldung nicht auf
            $db->insert('consent_log', ['tenant_id' => $tid, 'contact_id' => $contactId, 'lead_id' => $leadId, 'channel' => 'email',
                'action' => 'blocked', 'source' => mb_substr('abgelehnt (Abmeldung liegt vor): ' . $source, 0, 120), 'actor_user_id' => $actor, 'created_at' => utc_now()]);
            return false;
        }
        $now = utc_now();
        if ($contactId) {
            $db->run('UPDATE contacts SET email_consent = ?, consent_at = ?, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ?',
                [$status, $now, $now, $tid, $contactId]);
        }
        if ($leadId) {
            $db->run('UPDATE leads SET email_consent = ?, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ?', [$status, $now, $tid, $leadId]);
        }
        $db->insert('consent_log', ['tenant_id' => $tid, 'contact_id' => $contactId, 'lead_id' => $leadId, 'channel' => 'email',
            'action' => $status, 'source' => mb_substr($source, 0, 120), 'actor_user_id' => $actor, 'created_at' => $now]);
        if ($status === 'revoked' && $hash && !$db->value('SELECT 1 FROM suppressions WHERE tenant_id = ? AND email_hash = ?', [$tid, $hash])) {
            // Widerspruch gilt für die Adresse, nicht nur für diesen Datensatz (Dubletten, spätere Neuanlage)
            $db->insert('suppressions', ['tenant_id' => $tid, 'email_hash' => $hash, 'reason' => 'widerruf', 'created_at' => $now]);
        }
        if ($status === 'granted' && $liftSuppression && $hash) {
            $db->run('DELETE FROM suppressions WHERE tenant_id = ? AND email_hash = ?', [$tid, $hash]);
        }
        return true;
    }

    public static function history(Db $db, int $tid, ?int $contactId, ?int $leadId): array
    {
        return $db->all('SELECT l.*, u.name AS actor FROM consent_log l LEFT JOIN users u ON u.id = l.actor_user_id
            WHERE l.tenant_id = ? AND ((l.contact_id IS NOT NULL AND l.contact_id = ?) OR (l.lead_id IS NOT NULL AND l.lead_id = ?)) ORDER BY l.id DESC LIMIT 50',
            [$tid, $contactId ?? 0, $leadId ?? 0]);
    }
}
