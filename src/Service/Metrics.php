<?php
declare(strict_types=1);

namespace App\Service;

use App\Core\Ctx;

/**
 * Servicedesk-Kennzahlen (E-035): Menge, Geschwindigkeit, Qualität – je Zeitraum, Bereich, Kanal und Bearbeitung.
 * Alle Abfragen über den Sichtbereich der Person (Authorizer::scopeSql). Zeiten in Kalenderzeit (nicht Geschäftszeit).
 * Grundlage sind die im Zeitraum eingegangenen Tickets (ohne zusammengeführte Dubletten).
 *
 * Definitionen:
 *  - Rückfrage: Antwort, die ausdrücklich als Rückfrage an den Kunden markiert wurde.
 *  - Erstlösungsquote: gelöste Tickets mit höchstens einer Antwort, ohne Rückfrage und ohne Wiedereröffnung.
 *  - Wiedereröffnungsquote: gelöste/geschlossene Tickets, die mindestens einmal wieder geöffnet wurden.
 */
final class Metrics
{
    public static function compute(Ctx $c, array $opt = []): array
    {
        $db = $c->db();
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $opt['from'] ?? '') ? $opt['from'] : gmdate('Y-m-d', time() - 89 * 86400);
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $opt['to'] ?? '') ? $opt['to'] : gmdate('Y-m-d');
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        [$w, $p] = $c->authz()->scopeSql('case', 'read', 'x');
        $w .= ' AND x.merged_into_id IS NULL';
        if (!empty($opt['area'])) {
            $w .= ' AND x.area_id = ?';
            $p[] = (int)$opt['area'];
        }
        if (!empty($opt['assignee'])) {
            $w .= ' AND x.assignee_user_id = ?';
            $p[] = (int)$opt['assignee'];
        }
        if (!empty($opt['channel']) && isset(Cases::CHANNEL[$opt['channel']])) {
            $w .= ' AND x.channel = ?';
            $p[] = $opt['channel'];
        }
        $f = $from . ' 00:00:00';
        $t = $to . ' 23:59:59';
        $msg = static fn(string $cond) => "(SELECT COUNT(*) FROM case_messages m WHERE m.tenant_id = x.tenant_id AND m.case_id = x.id AND $cond)";
        $rows = $db->all("SELECT x.id, x.status, x.channel, x.area_id, x.assignee_user_id, x.created_at, x.first_responded_at, x.resolved_at,
                x.first_response_due_at, x.resolution_due_at, x.sla_breached, x.csat_score, x.reopen_count,
                {$msg("m.direction = 'out'")} AS replies, {$msg("m.direction = 'out' AND m.is_question = 1")} AS questions, {$msg("m.direction = 'in'")} AS inbound,
                u.name AS assignee_name, a.name AS area_name
            FROM cases x LEFT JOIN users u ON u.id = x.assignee_user_id LEFT JOIN areas a ON a.tenant_id = x.tenant_id AND a.id = x.area_id
            WHERE $w AND x.created_at BETWEEN ? AND ? ORDER BY x.created_at LIMIT 20000", [...$p, $f, $t]);

        $all = self::aggregate($rows);
        $groups = static function (array $rows, string $key, string $label, string $none): array {
            $g = [];
            foreach ($rows as $r) {
                $g[(string)($r[$key] ?? '')][] = $r;
            }
            $out = [];
            foreach ($g as $k => $list) {
                $out[] = ['key' => $k, 'name' => $label === 'channel' ? (Cases::CHANNEL[$k] ?? $k) : ($list[0][$label] ?? $none) ?? $none] + self::aggregate($list);
            }
            usort($out, fn($a, $b) => $b['created'] <=> $a['created']);
            return $out;
        };

        // Verlauf: Eingang und Lösung je Woche (bis 26 Wochen) bzw. je Monat
        $days = (int)((strtotime($to) - strtotime($from)) / 86400) + 1;
        $monthly = $days > 182;
        $bucket = static fn(string $dt) => $monthly ? substr($dt, 0, 7) : gmdate('o-\\KW W', (int)strtotime($dt . ' UTC'));
        $trend = [];
        for ($d = strtotime($from . ' UTC'); $d <= strtotime($to . ' UTC'); $d += 86400) {
            $trend[$bucket(gmdate('Y-m-d', $d))] ??= ['created' => 0, 'resolved' => 0];
        }
        foreach ($rows as $r) {
            $trend[$bucket($r['created_at'])]['created'] = ($trend[$bucket($r['created_at'])]['created'] ?? 0) + 1;
        }
        foreach ($db->all("SELECT x.resolved_at FROM cases x WHERE $w AND x.resolved_at BETWEEN ? AND ?", [...$p, $f, $t]) as $r) {
            $k = $bucket($r['resolved_at']);
            if (isset($trend[$k])) {
                $trend[$k]['resolved']++;
            }
        }

        [$ow, $op] = $c->authz()->scopeSql('case', 'read', 'x');
        $now = utc_now();
        $open = $db->one("SELECT COUNT(*) AS n, SUM(CASE WHEN x.status = 'pending' THEN 1 ELSE 0 END) AS waiting,
                SUM(CASE WHEN x.assignee_user_id IS NULL THEN 1 ELSE 0 END) AS unassigned,
                SUM(CASE WHEN x.resolution_due_at < ? OR (x.first_responded_at IS NULL AND x.first_response_due_at < ?) OR x.sla_breached = 1 THEN 1 ELSE 0 END) AS overdue
            FROM cases x WHERE $ow AND x.status IN ('new','open','pending')", [$now, $now, ...$op]);

        return ['from' => $from, 'to' => $to, 'monthly' => $monthly, 'total' => $all, 'trend' => $trend,
            'open_now' => (int)$open['n'], 'waiting_now' => (int)$open['waiting'], 'unassigned_now' => (int)$open['unassigned'], 'overdue_now' => (int)$open['overdue'],
            'by_agent' => $groups($rows, 'assignee_user_id', 'assignee_name', 'nicht zugewiesen'),
            'by_area' => $groups($rows, 'area_id', 'area_name', 'ohne Bereich'),
            'by_channel' => $groups($rows, 'channel', 'channel', ''),
            'truncated' => count($rows) >= 20000];
    }

    /** Kennzahlen einer Ticketmenge. */
    public static function aggregate(array $rows): array
    {
        $first = $res = $csat = [];
        $resolved = $withQ = $questions = $fcr = $reopened = $replies = $inbound = 0;
        $frDue = $frOk = $resDue = $resOk = 0;
        foreach ($rows as $r) {
            $created = strtotime($r['created_at'] . ' UTC');
            if ($r['first_responded_at']) {
                $first[] = max(0, (strtotime($r['first_responded_at'] . ' UTC') - $created) / 60);
            }
            if ($r['first_response_due_at'] && ($r['first_responded_at'] || $r['first_response_due_at'] < utc_now())) {
                $frDue++;
                $frOk += $r['first_responded_at'] && $r['first_responded_at'] <= $r['first_response_due_at'] ? 1 : 0;
            }
            if ((int)$r['questions'] > 0) {
                $withQ++;
            }
            $questions += (int)$r['questions'];
            $inbound += (int)$r['inbound'];
            if ($r['resolved_at'] && in_array($r['status'], ['resolved', 'closed'], true)) {
                $resolved++;
                $res[] = max(0, (strtotime($r['resolved_at'] . ' UTC') - $created) / 60);
                $replies += (int)$r['replies'];
                if ((int)$r['replies'] <= 1 && (int)$r['questions'] === 0 && (int)$r['reopen_count'] === 0) {
                    $fcr++;
                }
                if ((int)$r['reopen_count'] > 0) {
                    $reopened++;
                }
                if ($r['resolution_due_at']) {
                    $resDue++;
                    $resOk += $r['resolved_at'] <= $r['resolution_due_at'] && !(int)$r['sla_breached'] ? 1 : 0;
                }
            }
            if ($r['csat_score'] !== null) {
                $csat[] = (int)$r['csat_score'];
            }
        }
        $n = count($rows);
        return [
            'created' => $n, 'resolved' => $resolved, 'resolved_rate' => $n ? $resolved / $n : null,
            'first_response_median' => self::quantile($first, .5), 'first_response_avg' => $first ? array_sum($first) / count($first) : null,
            'first_response_p90' => self::quantile($first, .9),
            'resolution_median' => self::quantile($res, .5), 'resolution_avg' => $res ? array_sum($res) / count($res) : null, 'resolution_p90' => self::quantile($res, .9),
            'sla_first_response' => $frDue ? $frOk / $frDue : null, 'sla_resolution' => $resDue ? $resOk / $resDue : null,
            'questions_per_ticket' => $n ? $questions / $n : null, 'with_question_rate' => $n ? $withQ / $n : null, 'questions' => $questions,
            'fcr_rate' => $resolved ? $fcr / $resolved : null, 'reopen_rate' => $resolved ? $reopened / $resolved : null,
            'replies_per_resolved' => $resolved ? $replies / $resolved : null, 'inbound_per_ticket' => $n ? $inbound / $n : null,
            'csat_avg' => $csat ? array_sum($csat) / count($csat) : null, 'csat_n' => count($csat),
            'csat_good_rate' => $csat ? count(array_filter($csat, fn($s) => $s >= 4)) / count($csat) : null,
        ];
    }

    public static function quantile(array $v, float $q): ?float
    {
        if (!$v) {
            return null;
        }
        sort($v);
        $pos = ($q * (count($v) - 1));
        $lo = (int)floor($pos);
        $hi = (int)ceil($pos);
        return $v[$lo] + ($v[$hi] - $v[$lo]) * ($pos - $lo);
    }

    /** Minuten lesbar: „35 Min.“, „4,2 Std.“, „2,1 Tage“. */
    public static function duration(?float $minutes): string
    {
        if ($minutes === null) {
            return '–';
        }
        if ($minutes < 90) {
            return number_format($minutes, 0, ',', '.') . ' Min.';
        }
        if ($minutes < 48 * 60) {
            return number_format($minutes / 60, 1, ',', '.') . ' Std.';
        }
        return number_format($minutes / 1440, 1, ',', '.') . ' Tage';
    }
}
