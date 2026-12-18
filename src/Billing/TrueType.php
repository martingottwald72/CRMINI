<?php
declare(strict_types=1);

namespace App\Billing;

/**
 * Minimaler TrueType-Leser für das Einbetten in PDF/A (E-039): Kennzahlen und Breiten für WinAnsi-Text.
 * Die Schriften unter resources/fonts sind bereits auf den WinAnsi-Zeichenvorrat verkleinert (tools/font-subset.php).
 */
final class TrueType
{
    /** Windows-1252 0x80–0x9F → Unicode; übrige Codes 0x20–0xFF entsprechen Latin-1. */
    public const WIN_ANSI_HIGH = [0x80 => 0x20AC, 0x82 => 0x201A, 0x83 => 0x0192, 0x84 => 0x201E, 0x85 => 0x2026, 0x86 => 0x2020, 0x87 => 0x2021,
        0x88 => 0x02C6, 0x89 => 0x2030, 0x8A => 0x0160, 0x8B => 0x2039, 0x8C => 0x0152, 0x8E => 0x017D, 0x91 => 0x2018, 0x92 => 0x2019,
        0x93 => 0x201C, 0x94 => 0x201D, 0x95 => 0x2022, 0x96 => 0x2013, 0x97 => 0x2014, 0x98 => 0x02DC, 0x99 => 0x2122, 0x9A => 0x0161,
        0x9B => 0x203A, 0x9C => 0x0153, 0x9E => 0x017E, 0x9F => 0x0178];

    public readonly string $data;
    /** @var array<string,array{0:int,1:int}> Tabelle => [Offset, Länge] */
    public readonly array $tables;
    public readonly int $unitsPerEm;
    public readonly array $bbox;
    public readonly int $ascent;
    public readonly int $descent;
    public readonly int $capHeight;
    public readonly string $postScriptName;
    /** @var array<int,int> WinAnsi-Code (32–255) => Breite in 1/1000 em */
    public readonly array $widths;

    public function __construct(string $file)
    {
        $this->data = (string)file_get_contents($file);
        $n = $this->u16(4);
        $t = [];
        for ($i = 0; $i < $n; $i++) {
            $o = 12 + $i * 16;
            $t[substr($this->data, $o, 4)] = [$this->u32($o + 8), $this->u32($o + 12)];
        }
        $this->tables = $t;
        $head = $t['head'][0];
        $this->unitsPerEm = $this->u16($head + 18);
        $s = fn(int $v) => (int)round($v * 1000 / $this->unitsPerEm);
        $this->bbox = [$s($this->i16($head + 36)), $s($this->i16($head + 38)), $s($this->i16($head + 40)), $s($this->i16($head + 42))];
        $hhea = $t['hhea'][0];
        $this->ascent = $s($this->i16($hhea + 4));
        $this->descent = $s($this->i16($hhea + 6));
        $os2 = $t['OS/2'][0] ?? null;
        $this->capHeight = $os2 !== null && $this->u16($os2) >= 2 ? $s($this->i16($os2 + 88)) : $this->ascent;
        $this->postScriptName = $this->name(6) ?: 'Font';
        $numH = $this->u16($hhea + 34);
        $hmtx = $t['hmtx'][0];
        $adv = fn(int $gid) => $this->u16($hmtx + 4 * min($gid, $numH - 1));
        $cmap = $this->cmap();
        $w = [];
        for ($code = 32; $code <= 255; $code++) {
            $uni = self::WIN_ANSI_HIGH[$code] ?? $code;
            $w[$code] = $s($adv($cmap[$uni] ?? 0));
        }
        $this->widths = $w;
    }

    /** Breite eines WinAnsi-Texts in Punkt. */
    public function width(string $winAnsi, float $size): float
    {
        $sum = 0;
        $len = strlen($winAnsi);
        for ($i = 0; $i < $len; $i++) {
            $sum += $this->widths[ord($winAnsi[$i])] ?? 500;
        }
        return $sum * $size / 1000;
    }

    /** UTF-8 → WinAnsi (Windows-1252); nicht darstellbare Zeichen werden zu „?“. */
    public static function winAnsi(string $utf8): string
    {
        static $map = null;
        $map ??= array_flip(self::WIN_ANSI_HIGH);
        $out = '';
        foreach (mb_str_split(str_replace(["\r", "\t"], ['', ' '], $utf8), 1, 'UTF-8') as $ch) {
            $cp = mb_ord($ch, 'UTF-8');
            if ($cp === false) {
                $out .= '?';
            } elseif ($cp >= 0x20 && $cp < 0x7F || $cp >= 0xA0 && $cp <= 0xFF) {
                $out .= chr($cp);
            } elseif (isset($map[$cp])) {
                $out .= chr($map[$cp]);
            } elseif ($cp === 0x0A) {
                $out .= "\n";
            } else {
                $out .= '?';
            }
        }
        return $out;
    }

    /** Unicode → Glyph-ID aus der cmap (Plattform 3, Kodierung 1, Format 4). */
    public function cmap(): array
    {
        [$off] = $this->tables['cmap'];
        $n = $this->u16($off + 2);
        $sub = null;
        for ($i = 0; $i < $n; $i++) {
            $e = $off + 4 + $i * 8;
            if ($this->u16($e) === 3 && $this->u16($e + 2) === 1) {
                $sub = $off + $this->u32($e + 4);
            }
        }
        if ($sub === null || $this->u16($sub) !== 4) {
            throw new \RuntimeException('Schrift ohne Unicode-cmap (3,1,4).');
        }
        $segX2 = $this->u16($sub + 6);
        $ends = $sub + 14;
        $starts = $ends + $segX2 + 2;
        $deltas = $starts + $segX2;
        $ranges = $deltas + $segX2;
        $map = [];
        for ($s = 0; $s < $segX2 / 2; $s++) {
            $end = $this->u16($ends + 2 * $s);
            $start = $this->u16($starts + 2 * $s);
            $delta = $this->i16($deltas + 2 * $s);
            $ro = $this->u16($ranges + 2 * $s);
            for ($c = $start; $c <= $end && $c !== 0xFFFF; $c++) {
                if ($c > 0x2200) {
                    break;   // WinAnsi braucht nur Codes bis U+2122
                }
                if ($ro === 0) {
                    $g = ($c + $delta) & 0xFFFF;
                } else {
                    $g = $this->u16($ranges + 2 * $s + $ro + 2 * ($c - $start));
                    $g = $g ? ($g + $delta) & 0xFFFF : 0;
                }
                if ($g) {
                    $map[$c] = $g;
                }
            }
        }
        return $map;
    }

    private function name(int $id): ?string
    {
        [$off] = $this->tables['name'];
        $count = $this->u16($off + 2);
        $strings = $off + $this->u16($off + 4);
        for ($i = 0; $i < $count; $i++) {
            $r = $off + 6 + $i * 12;
            if ($this->u16($r + 6) !== $id) {
                continue;
            }
            $raw = substr($this->data, $strings + $this->u16($r + 10), $this->u16($r + 8));
            $s = $this->u16($r) === 3 ? mb_convert_encoding($raw, 'UTF-8', 'UTF-16BE') : $raw;
            return preg_replace('/[^A-Za-z0-9-]/', '', $s);
        }
        return null;
    }

    public function u16(int $o): int
    {
        return unpack('n', $this->data, $o)[1];
    }

    public function i16(int $o): int
    {
        $v = $this->u16($o);
        return $v >= 0x8000 ? $v - 0x10000 : $v;
    }

    public function u32(int $o): int
    {
        return unpack('N', $this->data, $o)[1];
    }
}
