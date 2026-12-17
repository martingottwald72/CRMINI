<?php
declare(strict_types=1);

namespace App\Help;

/**
 * Kleiner, sicherer Markdown-Umsetzer für die Anleitung (kein Roh-HTML, alles wird escaped).
 * Unterstützt: # Überschriften {#anker}, Absätze, - / 1. Listen, > Hinweis, | Tabellen |, ```Code```,
 * `code`, **fett**, *kursiv*, [Text](/pfad | #anker | https://…).
 */
final class Markdown
{
    /** @var array<string, array{html: string, anker: string}> Feldname => Hilfe */
    public array $fields = [];
    /** @var list<string> */
    public array $headings = [];
    /** @var list<array{level: int, text: string, anker: string}> */
    public array $toc = [];
    public string $firstParagraph = '';

    public function render(string $src): string
    {
        $lines = explode("\n", str_replace("\r\n", "\n", $src));
        $out = [];
        $n = count($lines);
        for ($i = 0; $i < $n; $i++) {
            $line = $lines[$i];
            if (trim($line) === '') {
                continue;
            }
            // Code-Block
            if (str_starts_with(ltrim($line), '```')) {
                $lang = trim(substr(ltrim($line), 3));
                $code = [];
                for ($i++; $i < $n && !str_starts_with(ltrim($lines[$i]), '```'); $i++) {
                    $code[] = $lines[$i];
                }
                $out[] = '<pre class="help-code"' . ($lang !== '' ? ' data-lang="' . self::e($lang) . '"' : '') . '><code>' . self::e(implode("\n", $code)) . '</code></pre>';
                continue;
            }
            // Überschrift
            if (preg_match('/^(#{1,4})\s+(.+?)(?:\s+\{#([a-z0-9-]+)\})?\s*$/u', $line, $m)) {
                $level = strlen($m[1]) + 1; // # → h2 (h1 ist der Artikeltitel)
                $level = min($level, 5);
                $anchor = $m[3] ?? self::slug($m[2]);
                $this->headings[] = $m[2];
                $this->toc[] = ['level' => $level, 'text' => $m[2], 'anker' => $anchor];
                $out[] = "<h$level id=\"" . self::e($anchor) . '">' . $this->inline($m[2]) . "</h$level>";
                continue;
            }
            // Tabelle
            if (str_starts_with(trim($line), '|') && isset($lines[$i + 1]) && preg_match('/^\s*\|[\s:|-]+\|\s*$/', $lines[$i + 1])) {
                $head = self::cells($line);
                $rows = [];
                for ($i += 2; $i < $n && str_starts_with(trim($lines[$i]), '|'); $i++) {
                    $rows[] = self::cells($lines[$i]);
                }
                $i--;
                $h = '<div class="table-wrap"><table class="data help-table"><thead><tr>';
                foreach ($head as $c) {
                    $h .= '<th scope="col">' . $this->inline($c) . '</th>';
                }
                $h .= '</tr></thead><tbody>';
                foreach ($rows as $r) {
                    $h .= '<tr>';
                    foreach ($r as $c) {
                        $h .= '<td>' . $this->inline($c) . '</td>';
                    }
                    $h .= '</tr>';
                }
                $out[] = $h . '</tbody></table></div>';
                continue;
            }
            // Hinweis
            if (str_starts_with($line, '>')) {
                $q = [];
                for (; $i < $n && str_starts_with($lines[$i], '>'); $i++) {
                    $q[] = ltrim(substr($lines[$i], 1));
                }
                $i--;
                $out[] = '<div class="help-note" role="note">' . $this->inline(implode(' ', $q)) . '</div>';
                continue;
            }
            // Liste
            if (preg_match('/^(\s*)([-*]|\d+\.)\s+/', $line, $m)) {
                $ordered = ctype_digit($m[2][0]);
                $items = [];
                for (; $i < $n; $i++) {
                    $l = $lines[$i];
                    if (preg_match('/^\s*(?:[-*]|\d+\.)\s+(.*)$/', $l, $im)) {
                        $items[] = $im[1];
                    } elseif (trim($l) !== '' && $items && preg_match('/^\s{2,}\S/', $l)) {
                        $items[count($items) - 1] .= ' ' . trim($l); // Fortsetzungszeile
                    } else {
                        break;
                    }
                }
                $i--;
                $tag = $ordered ? 'ol' : 'ul';
                $h = "<$tag>";
                foreach ($items as $it) {
                    $h .= $this->listItem($it);
                }
                $out[] = $h . "</$tag>";
                continue;
            }
            // Absatz
            $p = [$line];
            for ($i++; $i < $n && trim($lines[$i]) !== '' && !preg_match('/^(#{1,4}\s|```|\||>|\s*([-*]|\d+\.)\s)/', $lines[$i]); $i++) {
                $p[] = $lines[$i];
            }
            $i--;
            $text = implode(' ', array_map('trim', $p));
            if ($this->firstParagraph === '') {
                $this->firstParagraph = $this->inline($text);
            }
            $out[] = '<p>' . $this->inline($text) . '</p>';
        }
        return implode("\n", $out);
    }

    private function listItem(string $text): string
    {
        // Feldhilfe: beginnt mit `name` (ggf. mehrere, kommagetrennt)
        if (preg_match('/^((?:`[a-z_\[\]]+`\s*,\s*)*`[a-z_\[\]]+`)\s*(.*)$/', $text, $m)) {
            preg_match_all('/`([a-z_\[\]]+)`/', $m[1], $names);
            $anchor = 'feld-' . str_replace(['[', ']'], ['-', ''], $names[1][0]);
            $html = $this->inline($m[2]);
            foreach ($names[1] as $name) {
                $this->fields[Guide::normalizeField($name)] ??= ['html' => $html, 'anker' => $anchor];
            }
            return '<li id="' . self::e($anchor) . '" class="help-field">' . $html . '</li>';
        }
        return '<li>' . $this->inline($text) . '</li>';
    }

    public function inline(string $s): string
    {
        $parts = preg_split('/(`[^`]+`)/', $s, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$s];
        $out = '';
        foreach ($parts as $part) {
            if (strlen($part) > 1 && $part[0] === '`' && str_ends_with($part, '`')) {
                $out .= '<code>' . self::e(substr($part, 1, -1)) . '</code>';
                continue;
            }
            $h = self::e($part);
            $h = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', static function ($m) {
                $url = html_entity_decode($m[2], ENT_QUOTES, 'UTF-8');
                if (!preg_match('#^(/[A-Za-z0-9/_\-.?=&%\#]*|\#[a-z0-9-]+|https://[^\s"<>]+)$#', $url)) {
                    return $m[1];
                }
                $ext = str_starts_with($url, 'https://') ? ' rel="noopener noreferrer" target="_blank"' : '';
                return '<a href="' . self::e($url) . '"' . $ext . '>' . $m[1] . '</a>';
            }, $h) ?? $h;
            $h = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $h) ?? $h;
            $h = preg_replace('/(?<![\w*])\*(?!\s)(.+?)(?<!\s)\*(?![\w*])/', '<em>$1</em>', $h) ?? $h;
            $out .= $h;
        }
        return $out;
    }

    private static function cells(string $line): array
    {
        $line = trim($line);
        $line = trim(substr($line, 1, str_ends_with($line, '|') ? -1 : null));
        // \| erlaubt einen senkrechten Strich in einer Zelle
        return array_map(fn($c) => str_replace('\\|', '|', trim($c)), preg_split('/(?<!\\\\)\|/', $line) ?: []);
    }

    public static function slug(string $s): string
    {
        $s = mb_strtolower(strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'ae', 'Ö' => 'oe', 'Ü' => 'ue', 'ß' => 'ss']));
        return trim(preg_replace('/[^a-z0-9]+/', '-', $s) ?? '', '-') ?: 'abschnitt';
    }

    private static function e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
