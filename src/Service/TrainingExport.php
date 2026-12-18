<?php
declare(strict_types=1);

namespace App\Service;

use App\Core\Ctx;

/**
 * Export gelöster Tickets als vollständiger Gesprächsverlauf (JSON Lines) zum Anlernen von KI (E-035).
 * Formate: „stream“ (Beschreibung, Verlauf, Lösung, Kennzahlen je Ticket) und „chat“ (messages mit system/user/assistant).
 * Standard: pseudonymisiert (E-Mail, Telefon, IBAN, Namen von Kunden, Firmen und Mitarbeitenden ersetzt), ohne interne Notizen.
 * Sichtbereich des Exportrechts (scopeSql 'case','export'); Aufruf wird im Audit-Log protokolliert.
 */
final class TrainingExport
{
    public const FORMATS = ['stream' => 'Vollständiger Verlauf (JSON Lines)', 'chat' => 'Chat-Format für Feinabstimmung (JSON Lines, messages)'];
    public const MAX = 5000;

    /** @return array{lines:list<string>, count:int} */
    public static function build(Ctx $c, array $opt): array
    {
        $db = $c->db();
        $tid = $c->tenantId();
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $opt['from'] ?? '') ? $opt['from'] : gmdate('Y-m-d', time() - 365 * 86400);
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $opt['to'] ?? '') ? $opt['to'] : gmdate('Y-m-d');
        $format = isset(self::FORMATS[$opt['format'] ?? '']) ? $opt['format'] : 'stream';
        $notes = !empty($opt['notes']) && $format === 'stream';
        $pseudo = ($opt['pseudonymize'] ?? '1') === '1';
        $onlyResolution = !empty($opt['only_resolution']);
        [$w, $p] = $c->authz()->scopeSql('case', 'export', 'x');
        $sql = "SELECT x.*, a.name AS area_name, co.name AS company_name, k.first_name, k.last_name FROM cases x
            LEFT JOIN areas a ON a.tenant_id = x.tenant_id AND a.id = x.area_id LEFT JOIN companies co ON co.tenant_id = x.tenant_id AND co.id = x.company_id
            LEFT JOIN contacts k ON k.tenant_id = x.tenant_id AND k.id = x.contact_id
            WHERE $w AND x.merged_into_id IS NULL AND x.status IN ('resolved','closed') AND x.resolved_at BETWEEN ? AND ?"
            . ($onlyResolution ? " AND x.resolution IS NOT NULL AND x.resolution <> ''" : '')
            . (!empty($opt['area']) ? ' AND x.area_id = ' . (int)$opt['area'] : '')
            . ' ORDER BY x.resolved_at LIMIT ' . self::MAX;
        $cases = $db->all($sql, [...$p, $from . ' 00:00:00', $to . ' 23:59:59']);
        $agents = $pseudo ? array_filter(array_column($db->all("SELECT u.name FROM memberships m JOIN users u ON u.id = m.user_id WHERE m.tenant_id = ?", [$tid]), 'name')) : [];
        $tenantName = (string)$db->value('SELECT name FROM tenants WHERE id = ?', [$tid]);
        $lines = [];
        foreach (array_chunk($cases, 200) as $chunk) {
            $ids = array_map(fn($r) => (int)$r['id'], $chunk);
            $msgs = [];
            foreach ($db->all("SELECT case_id, direction, is_question, body, created_at FROM case_messages WHERE tenant_id = ? AND case_id IN (" . \App\Core\Db::placeholders(count($ids)) . ')'
                . ($notes ? '' : " AND direction <> 'note'") . ' ORDER BY id', [$tid, ...$ids]) as $m) {
                $msgs[(int)$m['case_id']][] = $m;
            }
            foreach ($chunk as $case) {
                $clean = $pseudo ? self::pseudonymizer($case, $agents, $tenantName) : static fn(?string $s) => (string)$s;
                $thread = $msgs[(int)$case['id']] ?? [];
                $line = $format === 'chat' ? self::chat($case, $thread, $clean, $tenantName) : self::stream($case, $thread, $clean, $pseudo);
                if ($line !== null) {
                    $lines[] = json_encode($line, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
                }
            }
        }
        return ['lines' => $lines, 'count' => count($lines)];
    }

    private static function stream(array $case, array $thread, callable $clean, bool $pseudo): array
    {
        $verlauf = [];
        foreach ($thread as $m) {
            $verlauf[] = ['rolle' => ['in' => 'kunde', 'out' => 'service', 'note' => 'intern'][$m['direction']] ?? $m['direction'],
                'zeit' => self::iso($m['created_at']), 'rueckfrage' => (int)$m['is_question'] === 1, 'text' => $clean($m['body'])];
        }
        $answers = array_values(array_filter($thread, fn($m) => $m['direction'] === 'out'));
        $resolution = trim((string)$case['resolution']) !== '' ? $clean($case['resolution']) : ($answers ? $clean(end($answers)['body']) : null);
        return [
            'ticket' => $pseudo ? 'T-' . substr(hash('sha256', $case['tenant_id'] . ':' . $case['number']), 0, 12) : $case['number'],
            'betreff' => $clean($case['subject']), 'bereich' => $case['area_name'], 'kategorie' => $case['category'], 'prioritaet' => $case['priority'], 'kanal' => $case['channel'],
            'eingang' => self::iso($case['created_at']), 'erste_antwort' => self::iso($case['first_responded_at']), 'geloest' => self::iso($case['resolved_at']),
            'loesungszeit_minuten' => $case['resolved_at'] ? (int)round((strtotime($case['resolved_at'] . ' UTC') - strtotime($case['created_at'] . ' UTC')) / 60) : null,
            'rueckfragen' => count(array_filter($thread, fn($m) => $m['direction'] === 'out' && (int)$m['is_question'] === 1)),
            'wiedereroeffnet' => (int)$case['reopen_count'], 'zufriedenheit' => $case['csat_score'] !== null ? (int)$case['csat_score'] : null,
            'beschreibung' => $clean($case['description']), 'loesung' => $resolution, 'loesung_quelle' => trim((string)$case['resolution']) !== '' ? 'loesungstext' : 'letzte_antwort',
            'verlauf' => $verlauf,
        ];
    }

    /** Chat-Format: aufeinanderfolgende Nachrichten derselben Rolle zusammengefasst, endet mit einer Antwort des Service. */
    private static function chat(array $case, array $thread, callable $clean, string $tenantName): ?array
    {
        $msgs = [];
        $push = static function (string $role, string $text) use (&$msgs): void {
            $text = trim($text);
            if ($text === '') {
                return;
            }
            if ($msgs && end($msgs)['role'] === $role) {
                $msgs[count($msgs) - 1]['content'] .= "\n\n" . $text;
            } else {
                $msgs[] = ['role' => $role, 'content' => $text];
            }
        };
        $hasIn = (bool)array_filter($thread, fn($m) => $m['direction'] === 'in');
        if (!$hasIn) {
            $push('user', 'Betreff: ' . $clean($case['subject']) . "\n\n" . $clean($case['description']));
        }
        foreach ($thread as $i => $m) {
            if ($m['direction'] === 'note') {
                continue;
            }
            $text = $clean($m['body']);
            if ($m['direction'] === 'in' && $i === array_key_first(array_filter($thread, fn($x) => $x['direction'] === 'in'))) {
                $text = 'Betreff: ' . $clean($case['subject']) . "\n\n" . $text;
            }
            $push($m['direction'] === 'in' ? 'user' : 'assistant', $text);
        }
        while ($msgs && end($msgs)['role'] === 'user') {
            array_pop($msgs);
        }
        if (!$msgs && trim((string)$case['resolution']) !== '') {
            $push('user', 'Betreff: ' . $clean($case['subject']) . "\n\n" . $clean($case['description']));
            $push('assistant', $clean($case['resolution']));
        }
        if (count($msgs) < 2) {
            return null;
        }
        array_unshift($msgs, ['role' => 'system', 'content' => 'Du arbeitest im Kundenservice von ' . $tenantName . '. Beantworte Anliegen freundlich, genau und auf Deutsch. '
            . 'Frage nach, wenn Angaben fehlen, und nenne eine konkrete Lösung.']);
        return ['messages' => $msgs, 'metadata' => ['bereich' => $case['area_name'], 'kategorie' => $case['category'], 'zufriedenheit' => $case['csat_score'] !== null ? (int)$case['csat_score'] : null,
            'wiedereroeffnet' => (int)$case['reopen_count']]];
    }

    /** Ersetzt personenbezogene Angaben durch Platzhalter. */
    public static function pseudonymizer(array $case, array $agents, string $tenantName): callable
    {
        $names = [];
        foreach ([$case['requester_name'] ?? '', trim(($case['first_name'] ?? '') . ' ' . ($case['last_name'] ?? '')), $case['first_name'] ?? '', $case['last_name'] ?? ''] as $n) {
            if (mb_strlen(trim((string)$n)) >= 3) {
                $names[trim((string)$n)] = '[KUNDE]';
            }
        }
        if (!empty($case['company_name']) && mb_strlen($case['company_name']) >= 3) {
            $names[$case['company_name']] = '[FIRMA]';
        }
        foreach ($agents as $a) {
            if (mb_strlen(trim($a)) >= 3) {
                $names[trim($a)] = '[MITARBEITER]';
                foreach (preg_split('/\s+/u', trim($a)) ?: [] as $part) {
                    if (mb_strlen($part) >= 4) {
                        $names[$part] ??= '[MITARBEITER]';
                    }
                }
            }
        }
        uksort($names, fn($a, $b) => mb_strlen($b) <=> mb_strlen($a));   // längste zuerst
        return static function (?string $s) use ($names): string {
            $s = (string)$s;
            $s = preg_replace('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/u', '[E-MAIL]', $s) ?? $s;
            $s = preg_replace('/\b[A-Z]{2}\d{2}(?:\s?[A-Z0-9]{4}){3,7}(?:\s?[A-Z0-9]{1,4})?\b/', '[IBAN]', $s) ?? $s;
            $s = preg_replace_callback('/(?<![\w-])(?:\+|00)?\d[\d \/().-]{6,}\d(?![\w-])/u', static function ($m) {
                $digits = preg_replace('/\D/', '', $m[0]) ?? '';
                // Datum, Uhrzeit oder kurze Zahlen bleiben stehen
                return strlen($digits) < 7 || preg_match('/^\d{1,2}\.\d{1,2}\.\d{2,4}$/', trim($m[0])) ? $m[0] : '[TELEFON]';
            }, $s) ?? $s;
            $s = preg_replace('#https?://\S+/(ticket|s|u|q|f)/[A-Za-z0-9_-]{16,}#u', '[LINK]', $s) ?? $s;
            if ($names) {
                // ein Durchgang mit allen Namen (längste zuerst), damit Platzhalter nicht erneut ersetzt werden
                $lower = [];
                foreach ($names as $n => $ph) {
                    $lower[mb_strtolower($n)] ??= $ph;
                }
                $re = '/(?<![\pL\[])(' . implode('|', array_map(fn($n) => preg_quote($n, '/'), array_keys($names))) . ')(?!\pL)/iu';
                $s = preg_replace_callback($re, static fn($m) => $lower[mb_strtolower($m[1])] ?? '[NAME]', $s) ?? $s;
            }
            return $s;
        };
    }

    private static function iso(?string $utc): ?string
    {
        return $utc ? str_replace(' ', 'T', $utc) . 'Z' : null;
    }
}
