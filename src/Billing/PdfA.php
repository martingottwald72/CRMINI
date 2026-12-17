<?php
declare(strict_types=1);

namespace App\Billing;

/**
 * Schlanker PDF/A-3b-Schreiber (E-039): eingebettete TrueType-Schriften (WinAnsi), sRGB-Ausgabebedingung,
 * XMP-Metadaten, Bilder (RGB) und eingebettete Dateien (ZUGFeRD/Factur-X: factur-x.xml als „Alternative“).
 * Koordinaten in Punkt, Ursprung oben links (wird intern auf PDF-Koordinaten umgerechnet). A4 hoch.
 */
final class PdfA
{
    public const W = 595.28;
    public const H = 841.89;

    /** @var array<string,TrueType> */
    private array $fonts = [];
    /** @var list<string> Inhalt je Seite */
    private array $pages = [];
    /** @var array<string,array{w:int,h:int,rgb:string}> */
    private array $images = [];
    private ?array $attachment = null;
    private array $xmpExtra = ['schemas' => '', 'props' => ''];

    public function __construct(private string $title, private string $author = '', private ?int $time = null)
    {
        $this->time ??= time();
    }

    public function font(string $key, string $file): void
    {
        $this->fonts[$key] = new TrueType($file);
    }

    public function metrics(string $key): TrueType
    {
        return $this->fonts[$key];
    }

    public function addPage(): void
    {
        $this->pages[] = '';
    }

    public function pageCount(): int
    {
        return count($this->pages);
    }

    private function emit(string $ops): void
    {
        $this->pages[count($this->pages) - 1] .= $ops . "\n";
    }

    /** Text (UTF-8) an Position; $align: L, R oder C bezogen auf $x. */
    public function text(float $x, float $y, string $utf8, string $font, float $size, string $align = 'L', array $rgb = [0, 0, 0]): void
    {
        $s = TrueType::winAnsi($utf8);
        if ($s === '') {
            return;
        }
        $w = $this->fonts[$font]->width($s, $size);
        $x = match ($align) { 'R' => $x - $w, 'C' => $x - $w / 2, default => $x };
        $esc = strtr($s, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\n" => ' ']);
        $this->emit(sprintf('BT %s rg /%s %s Tf %s %s Td (%s) Tj ET', self::rgb($rgb), $font, self::n($size), self::n($x), self::n(self::H - $y), $esc));
    }

    public function width(string $utf8, string $font, float $size): float
    {
        return $this->fonts[$font]->width(TrueType::winAnsi($utf8), $size);
    }

    /** Zeilenumbruch nach Breite; harte Umbrüche bleiben erhalten. @return list<string> */
    public function wrap(string $utf8, string $font, float $size, float $maxWidth): array
    {
        $lines = [];
        foreach (preg_split('/\R/u', $utf8) as $para) {
            $cur = '';
            foreach (preg_split('/ +/u', $para) as $word) {
                $try = $cur === '' ? $word : "$cur $word";
                if ($this->width($try, $font, $size) <= $maxWidth || $cur === '') {
                    $cur = $try;
                    // überlanges Einzelwort hart trennen
                    while ($this->width($cur, $font, $size) > $maxWidth && mb_strlen($cur) > 1) {
                        $cut = mb_strlen($cur) - 1;
                        while ($cut > 1 && $this->width(mb_substr($cur, 0, $cut), $font, $size) > $maxWidth) {
                            $cut--;
                        }
                        $lines[] = mb_substr($cur, 0, $cut);
                        $cur = mb_substr($cur, $cut);
                    }
                } else {
                    $lines[] = $cur;
                    $cur = $word;
                }
            }
            $lines[] = $cur;
        }
        return $lines;
    }

    public function line(float $x1, float $y1, float $x2, float $y2, float $width = 0.5, array $rgb = [0, 0, 0]): void
    {
        $this->emit(sprintf('%s RG %s w %s %s m %s %s l S', self::rgb($rgb), self::n($width), self::n($x1), self::n(self::H - $y1), self::n($x2), self::n(self::H - $y2)));
    }

    public function rect(float $x, float $y, float $w, float $h, array $fill): void
    {
        $this->emit(sprintf('%s rg %s %s %s %s re f', self::rgb($fill), self::n($x), self::n(self::H - $y - $h), self::n($w), self::n($h)));
    }

    /**
     * Rasterbild (PNG, JPEG, GIF, WebP) über GD auf weißem Grund ohne Transparenz einbetten (PDF/A).
     * Liefert false, wenn das Bild nicht gelesen werden kann (z. B. SVG oder GD fehlt) – dann ohne Bild weiter.
     * @return array{0:float,1:float}|false gezeichnete Breite und Höhe
     */
    public function image(string $bytes, float $x, float $y, float $maxW, float $maxH): array|false
    {
        if (!function_exists('imagecreatefromstring')) {
            return false;
        }
        $src = @imagecreatefromstring($bytes);
        if ($src === false) {
            return false;
        }
        [$w, $h] = [imagesx($src), imagesy($src)];
        $scale = min($maxW / $w, $maxH / $h);
        [$dw, $dh] = [$w * $scale, $h * $scale];
        // Auf höchstens 3-fache Druckauflösung verkleinern, damit Rechnungen klein bleiben
        $tw = (int)max(1, min($w, ceil($dw * 3)));
        $th = (int)max(1, min($h, ceil($dh * 3)));
        $dst = imagecreatetruecolor($tw, $th);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $tw, $th, $w, $h);
        $rgb = '';
        for ($j = 0; $j < $th; $j++) {
            for ($i = 0; $i < $tw; $i++) {
                $p = imagecolorat($dst, $i, $j);
                $rgb .= chr(($p >> 16) & 255) . chr(($p >> 8) & 255) . chr($p & 255);
            }
        }
        $key = 'Im' . (count($this->images) + 1);
        $this->images[$key] = ['w' => $tw, 'h' => $th, 'rgb' => $rgb];
        $this->emit(sprintf('q %s 0 0 %s %s %s cm /%s Do Q', self::n($dw), self::n($dh), self::n($x), self::n(self::H - $y - $dh), $key));
        return [$dw, $dh];
    }

    /** Eingebettete XML-Datei (ZUGFeRD/Factur-X) samt XMP-Erweiterungsschema. */
    public function attachXml(string $name, string $xml, string $relationship, string $description, string $fxXmp): void
    {
        $this->attachment = compact('name', 'xml', 'relationship', 'description');
        $this->xmpExtra['props'] .= $fxXmp;
    }

    public function xmpSchema(string $schemaRdf): void
    {
        $this->xmpExtra['schemas'] .= $schemaRdf;
    }

    public function output(): string
    {
        $objs = [];
        $add = function (string $body) use (&$objs): int {
            $objs[] = $body;
            return count($objs);
        };
        $reserve = function () use (&$objs): int {
            $objs[] = '';
            return count($objs);
        };
        $stream = static fn(string $dict, string $data, bool $deflate = true) => $deflate
            ? '<<' . $dict . ' /Filter /FlateDecode /Length ' . strlen($z = (string)gzcompress($data, 9)) . ">>\nstream\n" . $z . "\nendstream"
            : '<<' . $dict . ' /Length ' . strlen($data) . ">>\nstream\n" . $data . "\nendstream";

        $catalog = $reserve();
        $pagesId = $reserve();
        $fontRefs = [];
        $tag = substr(strtoupper(hash('sha256', $this->title . $this->time)), 0, 6);
        $tag = strtr($tag, '0123456789', 'GHIJKLMNOP');
        foreach ($this->fonts as $key => $tt) {
            $file = $add($stream(' /Length1 ' . strlen($tt->data), $tt->data));
            $name = $tag . '+' . $tt->postScriptName;
            $desc = $add(sprintf('<</Type /FontDescriptor /FontName /%s /Flags 32 /FontBBox [%s] /ItalicAngle 0 /Ascent %d /Descent %d /CapHeight %d /StemV 80 /FontFile2 %d 0 R>>',
                $name, implode(' ', $tt->bbox), $tt->ascent, $tt->descent, $tt->capHeight, $file));
            $fontRefs[$key] = $add(sprintf('<</Type /Font /Subtype /TrueType /BaseFont /%s /FirstChar 32 /LastChar 255 /Widths [%s] /Encoding /WinAnsiEncoding /FontDescriptor %d 0 R>>',
                $name, implode(' ', $tt->widths), $desc));
        }
        $imgRefs = [];
        foreach ($this->images as $key => $im) {
            $imgRefs[$key] = $add($stream(sprintf(' /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /DeviceRGB /BitsPerComponent 8', $im['w'], $im['h']), $im['rgb']));
        }
        $res = '<</Font <<' . implode(' ', array_map(fn($k, $r) => "/$k $r 0 R", array_keys($fontRefs), $fontRefs)) . '>>'
            . ($imgRefs ? ' /XObject <<' . implode(' ', array_map(fn($k, $r) => "/$k $r 0 R", array_keys($imgRefs), $imgRefs)) . '>>' : '') . '>>';
        $kids = [];
        foreach ($this->pages as $content) {
            $c = $add($stream('', $content));
            $kids[] = $add(sprintf('<</Type /Page /Parent %d 0 R /MediaBox [0 0 %s %s] /Resources %s /Contents %d 0 R>>', $pagesId, self::n(self::W), self::n(self::H), $res, $c));
        }
        $objs[$pagesId - 1] = '<</Type /Pages /Kids [' . implode(' ', array_map(fn($k) => "$k 0 R", $kids)) . '] /Count ' . count($kids) . '>>';

        $date = gmdate('Y-m-d\TH:i:s\Z', $this->time);
        $pdfDate = 'D:' . gmdate('YmdHis', $this->time) . "Z";
        $icc = $add($stream(' /N 3', self::srgbProfile()));
        $oi = $add(sprintf('<</Type /OutputIntent /S /GTS_PDFA1 /OutputConditionIdentifier (sRGB IEC61966-2.1) /Info (sRGB IEC61966-2.1) /DestOutputProfile %d 0 R>>', $icc));
        $extra = '';
        if ($this->attachment) {
            $a = $this->attachment;
            $ef = $add($stream(sprintf(' /Type /EmbeddedFile /Subtype /text#2Fxml /Params <</ModDate (%s) /Size %d>>', $pdfDate, strlen($a['xml'])), $a['xml']));
            $fs = $add(sprintf('<</Type /Filespec /F (%s) /UF (%s) /Desc (%s) /AFRelationship /%s /EF <</F %d 0 R /UF %d 0 R>>>>',
                self::str($a['name']), self::str($a['name']), self::str($a['description']), $a['relationship'], $ef, $ef));
            $extra = sprintf(' /Names <</EmbeddedFiles <</Names [(%s) %d 0 R]>>>> /AF [%d 0 R]', self::str($a['name']), $fs, $fs);
        }
        $x = fn(string $s) => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $xmp = '<?xpacket begin="' . "\u{FEFF}" . '" id="W5M0MpCehiHzreSzNTczkc9d"?>' . "\n"
            . '<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'
            . '<rdf:Description rdf:about="" xmlns:pdfaid="http://www.aiim.org/pdfa/ns/id/"><pdfaid:part>3</pdfaid:part><pdfaid:conformance>B</pdfaid:conformance></rdf:Description>'
            . '<rdf:Description rdf:about="" xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:format>application/pdf</dc:format><dc:title><rdf:Alt><rdf:li xml:lang="x-default">' . $x($this->title) . '</rdf:li></rdf:Alt></dc:title>'
            . ($this->author !== '' ? '<dc:creator><rdf:Seq><rdf:li>' . $x($this->author) . '</rdf:li></rdf:Seq></dc:creator>' : '') . '</rdf:Description>'
            . '<rdf:Description rdf:about="" xmlns:xmp="http://ns.adobe.com/xap/1.0/"><xmp:CreateDate>' . $date . '</xmp:CreateDate><xmp:ModifyDate>' . $date . '</xmp:ModifyDate><xmp:CreatorTool>CRMini</xmp:CreatorTool></rdf:Description>'
            . '<rdf:Description rdf:about="" xmlns:pdf="http://ns.adobe.com/pdf/1.3/"><pdf:Producer>CRMini</pdf:Producer></rdf:Description>'
            . $this->xmpExtra['schemas'] . $this->xmpExtra['props']
            . '</rdf:RDF></x:xmpmeta>' . "\n" . '<?xpacket end="w"?>';
        $meta = $add($stream(' /Type /Metadata /Subtype /XML', $xmp, false));
        $objs[$catalog - 1] = sprintf('<</Type /Catalog /Pages %d 0 R /Metadata %d 0 R /OutputIntents [%d 0 R] /Lang (de-DE)%s>>', $pagesId, $meta, $oi, $extra);

        $out = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objs as $i => $body) {
            $offsets[] = strlen($out);
            $out .= ($i + 1) . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xref = strlen($out);
        $out .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $o) {
            $out .= sprintf("%010d 00000 n \n", $o);
        }
        $id = md5($this->title . $date . count($objs));
        $out .= sprintf("trailer\n<</Size %d /Root %d 0 R /ID [<%s> <%s>]>>\nstartxref\n%d\n%%%%EOF\n", count($objs) + 1, $catalog, $id, $id, $xref);
        return $out;
    }

    /** Minimales ICC-v2-Profil sRGB (Primärfarben D50-adaptiert, Gamma 2,2) für die PDF/A-Ausgabebedingung. */
    public static function srgbProfile(): string
    {
        $s15 = static fn(float $v) => pack('N', ((int)round($v * 65536)) & 0xFFFFFFFF);
        $xyz = static fn(float $a, float $b, float $c) => 'XYZ ' . "\0\0\0\0" . $s15($a) . $s15($b) . $s15($c);
        $desc = 'sRGB IEC61966-2.1';
        $tags = [
            'desc' => 'desc' . "\0\0\0\0" . pack('N', strlen($desc) + 1) . $desc . "\0" . pack('NN', 0, 0) . pack('nC', 0, 0) . str_repeat("\0", 67),
            'cprt' => 'text' . "\0\0\0\0" . "Public Domain\0",
            'wtpt' => $xyz(0.9642, 1.0, 0.8249),
            'rXYZ' => $xyz(0.4361, 0.2225, 0.0139),
            'gXYZ' => $xyz(0.3851, 0.7169, 0.0971),
            'bXYZ' => $xyz(0.1431, 0.0606, 0.7141),
            'rTRC' => 'curv' . "\0\0\0\0" . pack('Nn', 1, 0x0233) . "\0\0",
        ];
        $tags['gTRC'] = $tags['bTRC'] = $tags['rTRC'];
        $n = count($tags);
        $offset = 128 + 4 + 12 * $n;
        $table = pack('N', $n);
        $data = '';
        $seen = [];
        foreach ($tags as $sig => $d) {
            $key = md5($d);
            if (!isset($seen[$key])) {
                $seen[$key] = $offset + strlen($data);
                $data .= $d . str_repeat("\0", (4 - strlen($d) % 4) % 4);
            }
            $table .= $sig . pack('NN', $seen[$key], strlen($d));
        }
        $size = 128 + strlen($table) + strlen($data);
        $header = pack('N', $size) . "\0\0\0\0" . pack('N', 0x02100000) . 'mntrRGB XYZ ' . pack('nnnnnn', 2026, 1, 1, 0, 0, 0)
            . 'acsp' . "\0\0\0\0" . pack('N', 0) . "\0\0\0\0" . "\0\0\0\0" . str_repeat("\0", 8) . pack('N', 0)
            . $s15(0.9642) . $s15(1.0) . $s15(0.8249) . "\0\0\0\0" . str_repeat("\0", 16) . str_repeat("\0", 28);
        return $header . $table . $data;
    }

    private static function n(float $v): string
    {
        return rtrim(rtrim(number_format($v, 3, '.', ''), '0'), '.') ?: '0';
    }

    private static function rgb(array $c): string
    {
        return implode(' ', array_map(fn($v) => self::n($v / 255), $c));
    }

    /** PDF-Literal (ASCII); Sonderzeichen in Dateinamen und Beschreibungen vermeiden wir ohnehin. */
    private static function str(string $s): string
    {
        return strtr(preg_replace('/[^\x20-\x7E]/', '_', $s), ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
    }
}
