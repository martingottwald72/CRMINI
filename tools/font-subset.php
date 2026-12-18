<?php
// Entwicklungswerkzeug (nicht im Release): verkleinert eine TrueType-Schrift auf den WinAnsi-Zeichenvorrat.
// Glyph-IDs, cmap und Breiten bleiben erhalten; nicht benötigte Glyphen werden leer. Aufruf:
//   php tools/font-subset.php /usr/share/fonts/truetype/dejavu/DejaVuSans.ttf resources/fonts/DejaVuSans.ttf
declare(strict_types=1);

require __DIR__ . '/../src/Billing/TrueType.php';

[$in, $out] = [$argv[1] ?? '', $argv[2] ?? ''];
$f = new App\Billing\TrueType($in);
$cmap = $f->cmap();
$keep = [0 => true];
for ($code = 32; $code <= 255; $code++) {
    $uni = App\Billing\TrueType::WIN_ANSI_HIGH[$code] ?? $code;
    if (isset($cmap[$uni])) {
        $keep[$cmap[$uni]] = true;
    }
}
$numGlyphs = $f->u16($f->tables['maxp'][0] + 4);
$longLoca = $f->i16($f->tables['head'][0] + 50) === 1;
$locaOff = $f->tables['loca'][0];
$loca = [];
for ($g = 0; $g <= $numGlyphs; $g++) {
    $loca[$g] = $longLoca ? $f->u32($locaOff + 4 * $g) : $f->u16($locaOff + 2 * $g) * 2;
}
$glyfOff = $f->tables['glyf'][0];
// Zusammengesetzte Glyphen: Bestandteile mitnehmen
$queue = array_keys($keep);
while ($queue) {
    $g = array_pop($queue);
    if ($loca[$g + 1] <= $loca[$g]) {
        continue;
    }
    $p = $glyfOff + $loca[$g];
    if ($f->i16($p) >= 0) {
        continue;
    }
    $p += 10;
    do {
        $flags = $f->u16($p);
        $comp = $f->u16($p + 2);
        if (!isset($keep[$comp])) {
            $keep[$comp] = true;
            $queue[] = $comp;
        }
        $p += 4 + (($flags & 1) ? 4 : 2) + (($flags & 8) ? 2 : (($flags & 0x40) ? 4 : (($flags & 0x80) ? 8 : 0)));
    } while ($flags & 0x20);
}
$glyf = '';
$newLoca = [];
for ($g = 0; $g < $numGlyphs; $g++) {
    $newLoca[] = strlen($glyf);
    if (isset($keep[$g])) {
        $glyf .= substr($f->data, $glyfOff + $loca[$g], $loca[$g + 1] - $loca[$g]);
        $glyf .= str_repeat("\0", (4 - strlen($glyf) % 4) % 4);
    }
}
$newLoca[] = strlen($glyf);
$tables = [];
foreach (['cmap', 'cvt ', 'fpgm', 'head', 'hhea', 'hmtx', 'maxp', 'name', 'OS/2', 'post', 'prep'] as $tag) {
    if (isset($f->tables[$tag])) {
        $tables[$tag] = substr($f->data, ...$f->tables[$tag]);
    }
}
$tables['glyf'] = $glyf;
$tables['loca'] = pack('N*', ...$newLoca);
$tables['head'] = substr_replace($tables['head'], pack('n', 1), 50, 2);       // lange loca
$tables['head'] = substr_replace($tables['head'], "\0\0\0\0", 8, 4);          // checkSumAdjustment neu
// post-Tabelle auf Format 3 (ohne Glyphennamen) kürzen
$tables['post'] = pack('N', 0x00030000) . substr($tables['post'], 4, 28);
ksort($tables, SORT_STRING);
$sum = static function (string $d): int {
    $d .= str_repeat("\0", (4 - strlen($d) % 4) % 4);
    $s = 0;
    foreach (unpack('N*', $d) as $v) {
        $s = ($s + $v) & 0xFFFFFFFF;
    }
    return $s;
};
$n = count($tables);
$es = (int)floor(log($n, 2));
$dir = pack('Nnnnn', 0x00010000, $n, 16 * (2 ** $es), $es, 16 * $n - 16 * (2 ** $es));
$offset = 12 + 16 * $n;
$body = '';
foreach ($tables as $tag => $d) {
    $dir .= $tag . pack('NNN', $sum($d), $offset + strlen($body), strlen($d));
    $body .= $d . str_repeat("\0", (4 - strlen($d) % 4) % 4);
}
$font = $dir . $body;
$adj = (0xB1B0AFBA - $sum($font)) & 0xFFFFFFFF;
$headPos = strpos($dir, 'head');
$headOff = unpack('N', $dir, $headPos + 8)[1];
$font = substr_replace($font, pack('N', $adj), $headOff + 8, 4);
file_put_contents($out, $font);
printf("%s: %d von %d Glyphen, %d Bytes\n", $out, count($keep), $numGlyphs, strlen($font));
