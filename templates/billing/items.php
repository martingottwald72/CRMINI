<?php
use App\Sales\QuoteItems;
$rows = array_map(fn($it) => [
    'description' => $it['description'] ?? '', 'product_id' => $it['product_id'] ?? null, 'unit' => $it['unit'] ?? '',
    'qty' => $it['qty'] ?? (isset($it['quantity_milli']) ? QuoteItems::qty((int)$it['quantity_milli']) : ''),
    'price' => $it['price'] ?? (isset($it['unit_price_cents']) ? cents_input((int)$it['unit_price_cents']) : ''),
    'discount_pct' => (int)($it['discount_pct'] ?? 0), 'tax_rate' => (string)($it['tax_rate'] ?? ''),
], $items);
$target = min(max(count($rows) + 2, 3), QuoteItems::MAX_ITEMS + 5);
for ($i = count($rows); $i < $target; $i++) {
    $rows[] = ['description' => '', 'product_id' => null, 'unit' => '', 'qty' => '', 'price' => '', 'discount_pct' => 0, 'tax_rate' => ''];
}
?>
<fieldset class="items group">
  <legend>Positionen</legend>
  <p class="hint">Leere Zeilen werden ignoriert. Einheit z. B. „Std“, „Tag“, „pauschal“ – sie wird für die E-Rechnung in den Einheitencode übersetzt.</p>
  <div class="table-wrap"><table class="data items-table">
    <thead><tr><th scope="col">Nr.</th><?php if ($products): ?><th scope="col">Produkt</th><?php endif ?><th scope="col">Beschreibung</th><th scope="col">Menge</th><th scope="col">Einheit</th><th scope="col">Einzelpreis netto</th><th scope="col">Rabatt %</th><th scope="col">USt %</th></tr></thead>
    <tbody><?php foreach ($rows as $i => $r): $n = $i + 1; ?>
      <tr><td><?= $n ?></td>
        <?php if ($products): ?><td><label class="visually-hidden" for="ip-<?= $n ?>">Produkt Position <?= $n ?></label><select id="ip-<?= $n ?>" name="item_product[]"><option value="">–</option><?php foreach ($products as $p): ?><option value="<?= (int)$p['id'] ?>"<?= (int)$r['product_id'] === (int)$p['id'] ? ' selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach ?></select></td><?php else: ?><input type="hidden" name="item_product[]" value=""><?php endif ?>
        <td><label class="visually-hidden" for="id-<?= $n ?>">Beschreibung Position <?= $n ?></label><input id="id-<?= $n ?>" name="item_desc[]" maxlength="255" value="<?= e($r['description']) ?>"></td>
        <td><label class="visually-hidden" for="iq-<?= $n ?>">Menge Position <?= $n ?></label><input id="iq-<?= $n ?>" name="item_qty[]" inputmode="decimal" size="6" value="<?= e($r['qty']) ?>" placeholder="1"></td>
        <td><label class="visually-hidden" for="iu-<?= $n ?>">Einheit Position <?= $n ?></label><input id="iu-<?= $n ?>" name="item_unit[]" maxlength="20" size="7" value="<?= e((string)$r['unit']) ?>"></td>
        <td><label class="visually-hidden" for="ipr-<?= $n ?>">Einzelpreis Position <?= $n ?></label><input id="ipr-<?= $n ?>" name="item_price[]" inputmode="decimal" size="10" value="<?= e($r['price']) ?>" placeholder="0,00"></td>
        <td><label class="visually-hidden" for="idc-<?= $n ?>">Rabatt Position <?= $n ?></label><input id="idc-<?= $n ?>" type="number" name="item_discount[]" min="0" max="100" value="<?= (int)$r['discount_pct'] ?>"></td>
        <td><label class="visually-hidden" for="it-<?= $n ?>">Umsatzsteuer Position <?= $n ?></label><select id="it-<?= $n ?>" name="item_tax[]"><option value="">aus Produkt / 19</option><?php foreach (QuoteItems::TAX_RATES as $rate): ?><option value="<?= $rate ?>"<?= $r['tax_rate'] === (string)$rate ? ' selected' : '' ?>><?= $rate ?> %</option><?php endforeach ?></select></td></tr>
    <?php endforeach ?></tbody>
  </table></div>
</fieldset>
