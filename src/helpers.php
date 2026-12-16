<?php
declare(strict_types=1);

/** Kontextgerechtes HTML-Escaping für Text und Attribute. */
function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function utc_now(): string
{
    return gmdate('Y-m-d H:i:s');
}

/** UTC-String aus der DB in Mandanten-Zeitzone formatieren. */
function fmt_dt(?string $utc, string $tz = 'Europe/Berlin', string $format = 'd.m.Y H:i'): string
{
    if ($utc === null || $utc === '') {
        return '';
    }
    $d = new DateTimeImmutable($utc, new DateTimeZone('UTC'));
    return $d->setTimezone(new DateTimeZone($tz))->format($format);
}

function fmt_date(?string $date): string
{
    if ($date === null || $date === '') {
        return '';
    }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', substr($date, 0, 10));
    return $d ? $d->format('d.m.Y') : '';
}

/** Lokale Eingabe (datetime-local, Mandanten-TZ) → UTC-String. */
function local_to_utc(?string $local, string $tz = 'Europe/Berlin'): ?string
{
    $local = trim((string)$local);
    if ($local === '') {
        return null;
    }
    try {
        $d = new DateTimeImmutable($local, new DateTimeZone($tz));
    } catch (Exception) {
        return null;
    }
    return $d->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}

function utc_to_local_input(?string $utc, string $tz = 'Europe/Berlin'): string
{
    return $utc ? fmt_dt($utc, $tz, 'Y-m-d\TH:i') : '';
}

function fmt_money(?int $cents, string $currency = 'EUR'): string
{
    if ($cents === null) {
        return '';
    }
    $neg = $cents < 0;
    $abs = abs($cents);
    $s = number_format(intdiv($abs, 100), 0, ',', '.') . ',' . str_pad((string)($abs % 100), 2, '0', STR_PAD_LEFT);
    return ($neg ? '−' : '') . $s . ' ' . ($currency === 'EUR' ? '€' : $currency);
}

/** "12.500,50" / "12500.5" → Cent (int) oder null bei ungültiger Eingabe. */
function parse_money(?string $input): ?int
{
    $s = trim(str_replace(['€', ' ', "\u{00A0}"], '', (string)$input));
    if ($s === '') {
        return 0;
    }
    if (preg_match('/^\d{1,3}(\.\d{3})*(,\d{1,2})?$|^\d+(,\d{1,2})?$/', $s)) {
        $s = str_replace(['.', ','], ['', '.'], $s);
    } elseif (!preg_match('/^\d+(\.\d{1,2})?$/', $s)) {
        return null;
    }
    [$int, $frac] = array_pad(explode('.', $s, 2), 2, '0');
    return (int)$int * 100 + (int)str_pad(substr($frac, 0, 2), 2, '0');
}

function slugify(string $s): string
{
    $s = strtr(mb_strtolower($s), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
    $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
    return trim(substr($s, 0, 40), '-');
}

function random_token(int $bytes = 32): string
{
    return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
}

/** Zufällige UUID (RFC 4122, Version 4) – Kennung für synchronisierte Datensätze. */
function uuid_v4(): string
{
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    $h = bin2hex($b);
    return sprintf('%s-%s-%s-%s-%s', substr($h, 0, 8), substr($h, 8, 4), substr($h, 12, 4), substr($h, 16, 4), substr($h, 20));
}

function is_uuid(mixed $v): bool
{
    return is_string($v) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $v) === 1;
}

/** Schutz gegen Formel-Injektion in CSV-Exporten (=, +, -, @, Tab, CR am Anfang). */
function csv_safe(mixed $v): string
{
    $s = (string)($v ?? '');
    return $s !== '' && strpbrk($s[0], "=+-@\t\r") !== false ? "'" . $s : $s;
}

function fmt_pct(?float $v, int $dec = 0): string
{
    return $v === null ? '–' : number_format($v * 100, $dec, ',', '.') . ' %';
}

/** Cent → Eingabeformat „1.234,56“ (für Formulare). */
function cents_input(mixed $cents): string
{
    return $cents === null || $cents === '' ? '' : number_format((int)$cents / 100, 2, ',', '.');
}
