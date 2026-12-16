<?php
declare(strict_types=1);

namespace App\Service;

use App\Core\Db;

/**
 * Ordnet Anfragen einem Bereich zu: 1. Empfängeradresse (E-Mail-Alias des Bereichs), 2. Schlüsselwörter (Betreff zählt doppelt).
 * Nachvollziehbar und ohne externe Dienste; KI-Klassifizierung ist als spätere Option dokumentiert.
 */
final class Classifier
{
    /** @param string|null $prefer service|sales – bevorzugte Bereichsart bei Gleichstand */
    public static function classify(Db $db, int $tid, string $text, ?string $toEmail = null, ?string $prefer = null): ?int
    {
        $areas = $db->all('SELECT * FROM areas WHERE tenant_id = ? ORDER BY position, id', [$tid]);
        if ($toEmail) {
            foreach ($areas as $a) {
                if ($a['email_alias'] && mb_strtolower(trim($a['email_alias'])) === mb_strtolower(trim($toEmail))) {
                    return (int)$a['id'];
                }
            }
        }
        $lines = explode("\n", mb_strtolower($text), 2);
        $subject = $lines[0];
        $body = $lines[1] ?? '';
        $best = null;
        $bestScore = 0;
        foreach ($areas as $a) {
            $score = 0;
            foreach (array_filter(array_map('trim', explode(',', mb_strtolower((string)$a['keywords'])))) as $kw) {
                $score += 2 * substr_count($subject, $kw) + substr_count($body, $kw);
            }
            if ($score > $bestScore || ($score === $bestScore && $score > 0 && $prefer && $a['kind'] === $prefer)) {
                $best = (int)$a['id'];
                $bestScore = $score;
            }
        }
        return $best;
    }

    public static function kind(Db $db, int $tid, ?int $areaId): ?string
    {
        return $areaId ? $db->value('SELECT kind FROM areas WHERE tenant_id = ? AND id = ?', [$tid, $areaId]) : null;
    }
}
