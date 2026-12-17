<?php
declare(strict_types=1);

namespace App\Sales;

use App\Core\Db;
use App\Core\HttpException;

/**
 * Angebotspositionen je Version: Menge (Tausendstel), Einzelpreis netto, Rabatt %, Steuersatz.
 * Rechnung in Integer-Cent, Rundung je Position (kaufmännisch), Steuer je Satz auf die Summe der Positionen.
 */
final class QuoteItems
{
    public const MAX_ITEMS = 50;
    public const TAX_RATES = [0, 7, 19];

    /**
     * Positionen aus dem Formular (Arrays item_*). Leere Zeilen werden übersprungen.
     * @param array<string, array> $post
     * @param array<int, array> $products sichtbare Produkte (id => Zeile) zur Vorbelegung
     * @return list<array>
     */
    public static function parse(array $post, array $products): array
    {
        $out = [];
        $n = count((array)($post['item_desc'] ?? []));
        if ($n > self::MAX_ITEMS + 5) {
            throw new HttpException(422, 'Höchstens ' . self::MAX_ITEMS . ' Positionen je Angebot.');   // nie stillschweigend kürzen
        }
        for ($i = 0; $i < $n; $i++) {
            $desc = trim((string)($post['item_desc'][$i] ?? ''));
            $pid = (int)($post['item_product'][$i] ?? 0);
            $priceRaw = trim((string)($post['item_price'][$i] ?? ''));
            $qtyRaw = trim((string)($post['item_qty'][$i] ?? ''));
            if ($desc === '' && !$pid && $priceRaw === '') {
                continue;
            }
            $product = $pid ? ($products[$pid] ?? throw new HttpException(422, 'Unbekanntes Produkt in Position ' . ($i + 1) . '.')) : null;
            $desc = $desc !== '' ? $desc : (string)($product['name'] ?? '');
            if ($desc === '') {
                throw new HttpException(422, 'Position ' . ($i + 1) . ': Bitte eine Beschreibung angeben.');
            }
            $price = $priceRaw === '' && $product ? (int)$product['price_cents'] : parse_money($priceRaw);
            if ($price === null || $price < 0 || $price > 10_000_000_000) {
                throw new HttpException(422, 'Position ' . ($i + 1) . ': ungültiger Einzelpreis.');
            }
            $qty = $qtyRaw === '' ? 1000 : self::parseQty($qtyRaw);
            if ($qty === null || $qty <= 0 || $qty > 100_000_000) {
                throw new HttpException(422, 'Position ' . ($i + 1) . ': ungültige Menge.');
            }
            $disc = (int)($post['item_discount'][$i] ?? 0);
            if ($disc < 0 || $disc > 100) {
                throw new HttpException(422, 'Position ' . ($i + 1) . ': Rabatt zwischen 0 und 100 %.');
            }
            $taxRaw = (string)($post['item_tax'][$i] ?? '');
            $tax = $taxRaw === '' ? (int)($product['tax_rate'] ?? 19) : (int)$taxRaw;
            if (!in_array($tax, self::TAX_RATES, true)) {
                throw new HttpException(422, 'Position ' . ($i + 1) . ': Steuersatz 0, 7 oder 19 %.');
            }
            $out[] = ['product_id' => $product ? (int)$product['id'] : null, 'description' => mb_substr($desc, 0, 255),
                'unit' => mb_substr((string)($product['unit'] ?? ($post['item_unit'][$i] ?? '')), 0, 20) ?: null,
                'quantity_milli' => $qty, 'unit_price_cents' => $price, 'discount_pct' => $disc, 'tax_rate' => $tax,
                'total_cents' => self::lineTotal($qty, $price, $disc)];
            if (count($out) > self::MAX_ITEMS) {
                throw new HttpException(422, 'Höchstens ' . self::MAX_ITEMS . ' Positionen je Angebot.');
            }
        }
        return $out;
    }

    public static function parseQty(string $s): ?int
    {
        $s = str_replace([' ', "\u{00A0}"], '', $s);
        if (!preg_match('/^\d{1,6}([.,]\d{1,3})?$/', $s)) {
            return null;
        }
        [$int, $frac] = array_pad(preg_split('/[.,]/', $s), 2, '');
        return (int)$int * 1000 + (int)str_pad($frac, 3, '0');
    }

    public static function lineTotal(int $qtyMilli, int $priceCents, int $discountPct): int
    {
        // Ganzzahlig ohne Überlauf (Grenzen siehe parse): erst Menge × Preis, dann Rabatt, jeweils kaufmännisch gerundet
        $base = intdiv($qtyMilli * $priceCents + 500, 1000);
        return intdiv($base * (100 - $discountPct) + 50, 100);
    }

    /** @return array{net:int, taxes:array<int,int>, gross:int} */
    public static function totals(array $items): array
    {
        $byRate = [];
        foreach ($items as $it) {
            $byRate[(int)$it['tax_rate']] = ($byRate[(int)$it['tax_rate']] ?? 0) + (int)$it['total_cents'];
        }
        ksort($byRate);
        $taxes = [];
        foreach ($byRate as $rate => $net) {
            $taxes[$rate] = intdiv($net * $rate + 50, 100);
        }
        $net = array_sum($byRate);
        return ['net' => $net, 'taxes' => $taxes, 'gross' => $net + array_sum($taxes)];
    }

    public static function save(Db $db, int $tid, int $versionId, array $items): void
    {
        $now = utc_now();
        foreach (array_values($items) as $i => $it) {
            $db->insert('quote_items', $it + ['tenant_id' => $tid, 'quote_version_id' => $versionId, 'position' => $i + 1, 'created_at' => $now]);
        }
    }

    public static function forVersion(Db $db, int $tid, int $versionId): array
    {
        return $db->all('SELECT * FROM quote_items WHERE tenant_id = ? AND quote_version_id = ? ORDER BY position', [$tid, $versionId]);
    }

    public static function qty(int $milli): string
    {
        return rtrim(rtrim(number_format($milli / 1000, 3, ',', '.'), '0'), ',');
    }
}
