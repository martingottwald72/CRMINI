<?php
declare(strict_types=1);

namespace App\Help;

/**
 * Benutzer- und Admin-Anleitung (E-028). Inhalte als Markdown in help/*.md, nur lesend.
 *
 * Kopf jeder Datei:
 *   ---
 *   titel: Leads
 *   gruppe: Vertrieb            (Gliederung im Inhaltsverzeichnis)
 *   reihenfolge: 20
 *   zielgruppe: alle | admin    (admin = Kapitel für Administration, wird gekennzeichnet)
 *   vorlagen: crm/leads/index, crm/leads/form
 *   global: ja                  (Felder gelten auf allen Seiten, z. B. gemeinsame Bausteine)
 *   ---
 * Feldhilfe: Listenpunkte, die mit `feldname` beginnen, z. B. "- `title` **Bezeichnung** – …".
 * Mehrere Namen: "- `email`, `phone` **…**". Abschnittsanker: "## Überschrift {#anker}".
 */
final class Guide
{
    /** @var array<string, array>|null */
    private static ?array $cache = null;

    public function __construct(private string $dir = CRMINI_ROOT . '/help')
    {
    }

    /** @return array<string, array> id => Artikel */
    public function all(): array
    {
        if (self::$cache !== null && (self::$cache['_dir'] ?? '') === $this->dir) {
            return self::$cache['items'];
        }
        $items = [];
        foreach (glob($this->dir . '/*.md') ?: [] as $file) {
            $id = basename($file, '.md');
            if (!preg_match('/^[a-z0-9-]+$/', $id)) {
                continue;
            }
            $items[$id] = $this->parse($id, (string)file_get_contents($file));
        }
        uasort($items, fn($a, $b) => [$a['reihenfolge'], $a['titel']] <=> [$b['reihenfolge'], $b['titel']]);
        self::$cache = ['_dir' => $this->dir, 'items' => $items];
        return $items;
    }

    public function get(string $id): ?array
    {
        return $this->all()[$id] ?? null;
    }

    /** Artikel zu einer Seitenvorlage (z. B. crm/leads/form). */
    public function forTemplate(string $tpl): ?array
    {
        foreach ($this->all() as $a) {
            if (in_array($tpl, $a['vorlagen'], true)) {
                return $a;
            }
        }
        return null;
    }

    /**
     * Hilfe für ein Feld: zuerst im Artikel der Seite, dann in globalen Artikeln.
     * @return array{artikel: array, html: string, anker: string}|null
     */
    public function field(string $tpl, string $name): ?array
    {
        $name = self::normalizeField($name);
        if ($name === '') {
            return null;
        }
        $cands = [];
        if ($a = $this->forTemplate($tpl)) {
            $cands[] = $a;
        }
        foreach ($this->all() as $a) {
            if ($a['global']) {
                $cands[] = $a;
            }
        }
        foreach ($cands as $a) {
            if (isset($a['felder'][$name])) {
                return ['artikel' => $a, 'html' => $a['felder'][$name]['html'], 'anker' => $a['felder'][$name]['anker']];
            }
        }
        return null;
    }

    /** actions[0][text] → actions[text], ids[] → ids, f-name → name */
    public static function normalizeField(string $name): string
    {
        $name = preg_replace('/\[\d*\]/', '', $name) ?? $name;
        $name = preg_replace('/\[([a-z_]+)\]/', '[$1]', $name) ?? $name;
        return mb_substr(trim($name), 0, 80);
    }

    /**
     * Volltextsuche über Titel, Überschriften und Text. Treffer im Titel zählen mehr.
     * @return list<array{id: string, titel: string, gruppe: string, admin: bool, snippet: string, score: int}>
     */
    public function search(string $q, int $limit = 20): array
    {
        $terms = array_values(array_filter(array_unique(preg_split('/[^\p{L}\p{N}_-]+/u', mb_strtolower(trim($q))) ?: []), fn($t) => mb_strlen($t) >= 2));
        if (!$terms) {
            return [];
        }
        $out = [];
        foreach ($this->all() as $id => $a) {
            $title = mb_strtolower($a['titel']);
            $heads = mb_strtolower(implode(' ', $a['ueberschriften']));
            $text = mb_strtolower($a['text']);
            $score = 0;
            foreach ($terms as $t) {
                $inText = mb_substr_count($text, $t);
                $hit = mb_substr_count($title, $t) * 20 + mb_substr_count($heads, $t) * 5 + $inText;
                if ($hit === 0) {
                    continue 2; // alle Begriffe müssen vorkommen
                }
                $score += $hit;
            }
            $out[] = ['id' => $id, 'titel' => $a['titel'], 'gruppe' => $a['gruppe'], 'admin' => $a['admin'], 'snippet' => self::snippet($a['text'], $terms), 'score' => $score];
        }
        usort($out, fn($x, $y) => $y['score'] <=> $x['score']);
        return array_slice($out, 0, $limit);
    }

    /** Textausschnitt um den ersten Treffer; HTML-sicher, Treffer in <mark>. */
    public static function snippet(string $text, array $terms): string
    {
        $lower = mb_strtolower($text);
        $pos = null;
        foreach ($terms as $t) {
            $p = mb_strpos($lower, $t);
            if ($p !== false && ($pos === null || $p < $pos)) {
                $pos = $p;
            }
        }
        $start = max(0, (int)$pos - 70);
        if ($start > 0 && ($sp = mb_strpos($text, ' ', $start)) !== false && $sp < (int)$pos) {
            $start = $sp + 1; // am Wortanfang beginnen
        }
        $cut = mb_substr($text, $start, 200);
        $html = ($start > 0 ? '… ' : '') . htmlspecialchars($cut, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . (mb_strlen($text) > $start + 200 ? ' …' : '');
        foreach ($terms as $t) {
            $html = preg_replace('/(' . preg_quote(htmlspecialchars($t, ENT_QUOTES, 'UTF-8'), '/') . ')/iu', '<mark>$1</mark>', $html) ?? $html;
        }
        return $html;
    }

    private function parse(string $id, string $src): array
    {
        $meta = [];
        $body = str_replace("\r\n", "\n", $src);
        if (preg_match('/^---\n(.*?)\n---\n/s', $body, $m)) {
            foreach (explode("\n", $m[1]) as $line) {
                if (preg_match('/^([a-zäöü]+):\s*(.*)$/u', trim($line), $kv)) {
                    $meta[$kv[1]] = trim($kv[2]);
                }
            }
            $body = substr($body, strlen($m[0]));
        }
        $md = new Markdown();
        $html = $md->render($body);
        return [
            'id' => $id,
            'titel' => $meta['titel'] ?? $id,
            'gruppe' => $meta['gruppe'] ?? 'Allgemein',
            'reihenfolge' => (int)($meta['reihenfolge'] ?? 100),
            'admin' => ($meta['zielgruppe'] ?? 'alle') === 'admin',
            'global' => ($meta['global'] ?? '') === 'ja',
            'vorlagen' => array_values(array_filter(array_map('trim', explode(',', $meta['vorlagen'] ?? '')))),
            'kurz' => $md->firstParagraph,
            'html' => $html,
            'felder' => $md->fields,
            'ueberschriften' => $md->headings,
            'toc' => $md->toc,
            'text' => trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8')) ?? ''),
        ];
    }
}
