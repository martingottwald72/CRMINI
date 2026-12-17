<?php
declare(strict_types=1);

namespace App\Sales;

use App\Core\Db;
use App\Core\HttpException;
use App\Support\Notifications;
use App\Support\Numbers;
use App\Support\Settings;
use App\Workflow\Events;

/** Verträge (wiederkehrende Leistungen): Laufzeit, Kündigungsfrist, automatische Verlängerung, Verlängerungs-Chancen, MRR. */
final class Contracts
{
    /**
     * Bisher erzielter Vertragsumsatz (MRR × abgelaufene Monate). Stammt der Vertrag aus einem Auftrag, ist die erste
     * Laufzeit schon im Auftragswert der gewonnenen Chance enthalten und zählt hier erst danach (kein doppelter Kundenwert).
     */
    public static function revenueToDate(array $x, ?\DateTimeImmutable $today = null): int
    {
        $today ??= new \DateTimeImmutable(gmdate('Y-m-d'));
        if ($x['status'] === 'draft' || !$x['start_date']) {
            return 0;
        }
        $start = new \DateTimeImmutable($x['start_date']);
        if (!empty($x['order_id'])) {
            $start = $start->modify('+' . max(0, (int)($x['renewal_term_months'] ?? 12)) . ' months');
        }
        $end = min($today, new \DateTimeImmutable($x['end_date'] && $x['status'] !== 'active' ? $x['end_date'] : $today->format('Y-m-d')));
        $diff = $start->diff($end);
        $months = $diff->invert ? 0 : $diff->y * 12 + $diff->m + ($diff->d > 0 ? 1 : 0);
        return self::mrr($x) * $months;
    }

    public const STATUS = ['draft' => 'Entwurf', 'active' => 'Aktiv', 'notice_given' => 'Gekündigt (läuft aus)', 'cancelled' => 'Beendet', 'expired' => 'Abgelaufen'];
    public const INTERVAL = ['monthly' => 'monatlich', 'quarterly' => 'quartalsweise', 'yearly' => 'jährlich', 'one_time' => 'einmalig'];

    public static function create(Db $db, int $tid, ?int $actor, array $d): int
    {
        $title = mb_substr(trim((string)($d['title'] ?? '')), 0, 190);
        if ($title === '') {
            throw new HttpException(422, 'Bitte einen Titel angeben.');
        }
        $start = $d['start_date'] ?? gmdate('Y-m-d');
        if (!\DateTimeImmutable::createFromFormat('!Y-m-d', (string)$start)) {
            throw new HttpException(422, 'Ungültiges Startdatum.');
        }
        $term = max(1, min(120, (int)($d['renewal_term_months'] ?? 12)));
        $end = $d['end_date'] ?? null ?: (new \DateTimeImmutable($start))->modify("+$term months")->modify('-1 day')->format('Y-m-d');
        $now = utc_now();
        $id = Numbers::insertNumbered($db, $tid, 'contracts', [
            'tenant_id' => $tid, 'title' => $title, 'company_id' => $d['company_id'] ?? null, 'contact_id' => $d['contact_id'] ?? null,
            'order_id' => $d['order_id'] ?? null, 'product_id' => $d['product_id'] ?? null,
            'status' => in_array($d['status'] ?? 'active', ['draft', 'active'], true) ? ($d['status'] ?? 'active') : 'active',
            'start_date' => $start, 'end_date' => $end, 'auto_renew' => (int)($d['auto_renew'] ?? 1), 'renewal_term_months' => $term,
            'notice_period_days' => max(0, min(730, (int)($d['notice_period_days'] ?? 90))),
            'billing_interval' => isset(self::INTERVAL[$d['billing_interval'] ?? '']) ? $d['billing_interval'] : 'monthly',
            'value_cents' => max(0, (int)($d['value_cents'] ?? 0)), 'currency' => $d['currency'] ?? 'EUR',
            'owner_user_id' => $d['owner_user_id'] ?? $actor, 'team_id' => $d['team_id'] ?? null, 'created_at' => $now, 'updated_at' => $now,
        ] + (isset($d['uuid']) ? ['uuid' => $d['uuid']] : []));
        if (!empty($d['company_id'])) {
            $db->run("UPDATE companies SET customer_status = 'customer', version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ? AND customer_status <> 'customer'", [$now, $tid, $d['company_id']]);
        }
        Events::emit($db, $tid, $actor, 'contract.created', 'contract', $id);
        return $id;
    }

    /** Monatlich wiederkehrender Wert (MRR) in Cent. */
    public static function mrr(array $c): int
    {
        $v = (int)$c['value_cents'];
        return match ($c['billing_interval']) {
            'monthly' => $v, 'quarterly' => intdiv($v, 3), 'yearly' => intdiv($v, 12), default => 0,
        };
    }

    /** Monate addieren ohne Überlauf: 31.01. + 1 Monat = 28./29.02. */
    public static function addMonths(string $date, int $months): string
    {
        $d = new \DateTimeImmutable($date);
        $target = $d->modify('first day of this month')->modify("+$months months");
        return $target->setDate((int)$target->format('Y'), (int)$target->format('m'), min((int)$d->format('d'), (int)$target->format('t')))->format('Y-m-d');
    }

    /** Letzter Tag, an dem noch fristgerecht gekündigt werden kann. */
    public static function noticeDeadline(array $c): ?string
    {
        return $c['end_date'] ? (new \DateTimeImmutable($c['end_date']))->modify('-' . (int)$c['notice_period_days'] . ' days')->format('Y-m-d') : null;
    }

    /**
     * Wirksames Ende einer ordentlichen Kündigung: Ist die Kündigungsfrist zum laufenden Laufzeitende verstrichen,
     * endet ein automatisch verlängernder Vertrag erst zum nächsten (ggf. übernächsten) Laufzeitende.
     */
    public static function effectiveEnd(array $c, ?string $today = null): ?string
    {
        $today ??= gmdate('Y-m-d');
        $end = $c['end_date'] ?: null;
        if ($end === null || (int)$c['auto_renew'] !== 1 || (int)$c['renewal_term_months'] < 1) {
            return $end;
        }
        for ($i = 0; $i < 2400 && $today > self::noticeDeadline(['end_date' => $end] + $c); $i++) {
            $end = self::addMonths($end, (int)$c['renewal_term_months']);
        }
        return $end;
    }

    /** @return string|null Datum, zu dem der Vertrag endet */
    public static function cancel(Db $db, int $tid, array $c, ?int $actor, string $reason, bool $immediate = false): ?string
    {
        if (!in_array($c['status'], ['active', 'draft'], true)) {
            throw new HttpException(422, 'Nur aktive Verträge können gekündigt werden.');
        }
        if (trim($reason) === '') {
            throw new HttpException(422, 'Bitte einen Kündigungsgrund angeben.');
        }
        $now = utc_now();
        $end = $immediate ? gmdate('Y-m-d') : self::effectiveEnd($c);
        $n = $db->run('UPDATE contracts SET status = ?, cancelled_at = ?, cancel_reason = ?, auto_renew = 0, end_date = ?, version = version + 1, updated_at = ?
            WHERE tenant_id = ? AND id = ? AND version = ?', [$immediate ? 'cancelled' : 'notice_given', $now, mb_substr($reason, 0, 190),
            $end, $now, $tid, $c['id'], $c['version']])->rowCount();
        if ($n !== 1) {
            throw new HttpException(409, 'Der Vertrag wurde zwischenzeitlich geändert. Bitte neu laden.');
        }
        Events::emit($db, $tid, $actor, 'contract.cancelled', 'contract', (int)$c['id']);
        return $end;
    }

    /**
     * Tägliche Vertragspflege (tick): Verlängerungs-Chancen vor Ablauf der Kündigungsfrist, automatische Verlängerung, Ablauf.
     * Idempotent über renewal_notified_for (je Laufzeitende einmal).
     */
    public static function daily(Db $db, ?string $today = null): array
    {
        $today ??= gmdate('Y-m-d');
        $stats = ['renewal_due' => 0, 'renewed' => 0, 'ended' => 0];
        $now = utc_now();
        foreach ($db->all("SELECT c.* FROM contracts c JOIN tenants t ON t.id = c.tenant_id WHERE c.deleted_at IS NULL AND c.status IN ('active','notice_given')
                           AND c.end_date IS NOT NULL AND t.status IN ('active','trial')") as $c) {
            $tid = (int)$c['tenant_id'];
            $deadline = self::noticeDeadline($c);
            $lead = (int)Settings::get($db, $tid, 'renewal_lead_days');
            $remind = (new \DateTimeImmutable($deadline))->modify("-$lead days")->format('Y-m-d');
            if ($c['status'] === 'active' && $today >= $remind && $today <= $c['end_date'] && $c['renewal_notified_for'] !== $c['end_date']) {
                $oppId = self::renewalOpportunity($db, $tid, $c);
                $db->run('UPDATE contracts SET renewal_notified_for = ?, renewal_opportunity_id = COALESCE(renewal_opportunity_id, ?), updated_at = ? WHERE tenant_id = ? AND id = ?',
                    [$c['end_date'], $oppId, $now, $tid, $c['id']]);
                if ($c['owner_user_id']) {
                    Notifications::add($db, $tid, (int)$c['owner_user_id'], 'Verlängerung steht an: ' . $c['number'] . ' ' . $c['title'] . ' (Kündigungsfrist ' . fmt_date($deadline) . ')', '/contracts/' . $c['id']);
                }
                Events::emit($db, $tid, null, 'contract.renewal_due', 'contract', (int)$c['id'], [], 'contract.renewal_due:' . $c['id'] . ':' . $c['end_date']);
                $stats['renewal_due']++;
            }
            if ($today > $c['end_date']) {
                if ($c['status'] === 'active' && (int)$c['auto_renew'] === 1) {
                    $newEnd = self::addMonths($c['end_date'], (int)$c['renewal_term_months']);
                    $db->run('UPDATE contracts SET end_date = ?, renewal_opportunity_id = NULL, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ?', [$newEnd, $now, $tid, $c['id']]);
                    $stats['renewed']++;
                } else {
                    $db->run("UPDATE contracts SET status = ?, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ?",
                        [$c['status'] === 'notice_given' ? 'cancelled' : 'expired', $now, $tid, $c['id']]);
                    Events::emit($db, $tid, null, 'contract.cancelled', 'contract', (int)$c['id'], [], 'contract.ended:' . $c['id']);
                    $stats['ended']++;
                }
            }
        }
        return $stats;
    }

    private static function renewalOpportunity(Db $db, int $tid, array $c): ?int
    {
        if ($c['renewal_opportunity_id']) {
            return (int)$c['renewal_opportunity_id'];
        }
        $stage = $db->one("SELECT s.id, s.pipeline_id, s.probability FROM pipeline_stages s JOIN pipelines p ON p.tenant_id = s.tenant_id AND p.id = s.pipeline_id
            WHERE s.tenant_id = ? AND p.is_default = 1 AND s.kind = 'open' ORDER BY s.position LIMIT 1", [$tid]);
        if (!$stage) {
            return null;
        }
        $months = (int)$c['renewal_term_months'];
        $now = utc_now();
        // Abschluss bis zur Kündigungsfrist; ist sie schon verstrichen, bis zum Laufzeitende. Wahrscheinlichkeit wie die Phase.
        $close = max(self::noticeDeadline($c), gmdate('Y-m-d'));
        $close = min($close, (string)$c['end_date']);
        $id = $db->insert('opportunities', ['tenant_id' => $tid, 'title' => mb_substr('Verlängerung ' . $c['number'] . ': ' . $c['title'], 0, 190),
            'company_id' => $c['company_id'], 'contact_id' => $c['contact_id'], 'pipeline_id' => $stage['pipeline_id'], 'stage_id' => $stage['id'],
            'probability' => (int)$stage['probability'], 'amount_cents' => self::mrr($c) * $months, 'currency' => $c['currency'], 'expected_close_date' => $close,
            'owner_user_id' => $c['owner_user_id'], 'team_id' => $c['team_id'], 'created_at' => $now, 'updated_at' => $now]);
        Events::emit($db, $tid, null, 'opportunity.created', 'opportunity', $id);
        return $id;
    }
}
