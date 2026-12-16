<?php
/**
 * Generische Formularfelder. $fields: Liste von [name, label, type, opts…]
 * type: text | email | url | number | money | date | datetime | textarea | select | checkbox | hidden
 * opts: required, max, options (Wert => Bezeichnung), hint, rows, placeholder, half (zweispaltig)
 */
$val = static fn(string $n) => $row[$n] ?? '';
$open = 0; // Anzahl Felder in der offenen zweispaltigen Zeile
foreach ($fields as $f):
    [$name, $label, $type] = $f + [2 => 'text'];
    $id = 'f-' . str_replace(['[', ']'], '-', $name);
    $req = !empty($f['required']);
    $v = $val($name);
    if ($type === 'hidden'): ?><input type="hidden" name="<?= e($name) ?>" value="<?= e($v) ?>"><?php continue; endif;
    if ($open && empty($f['half'])): $open = 0; ?></div><?php endif;
    if (!empty($f['half']) && !$open): ?><div class="form-row"><?php endif;
    if (!empty($f['half'])) { $open++; } ?>
  <div class="field">
    <?php if ($type === 'checkbox'): ?>
      <label class="check"><input id="<?= e($id) ?>" type="checkbox" name="<?= e($name) ?>" value="1"<?= $v ? ' checked' : '' ?>> <?= e($label) ?></label>
    <?php else: ?>
      <label for="<?= e($id) ?>"><?= e($label) ?><?php if ($req): ?> <span class="req" aria-hidden="true">*</span><?php endif ?></label>
      <?php if ($type === 'textarea'): ?>
        <textarea id="<?= e($id) ?>" name="<?= e($name) ?>" rows="<?= (int)($f['rows'] ?? 4) ?>"<?= $req ? ' required' : '' ?><?= !empty($f['placeholder']) ? ' placeholder="' . e($f['placeholder']) . '"' : '' ?>><?= e($v) ?></textarea>
      <?php elseif ($type === 'select'): ?>
        <select id="<?= e($id) ?>" name="<?= e($name) ?>"<?= $req ? ' required' : '' ?>>
          <?php if (!$req || isset($f['empty'])): ?><option value=""><?= e($f['empty'] ?? '–') ?></option><?php endif ?>
          <?php foreach ($f['options'] ?? [] as $ok => $ol): ?><option value="<?= e($ok) ?>"<?= (string)$v === (string)$ok ? ' selected' : '' ?>><?= e($ol) ?></option><?php endforeach ?>
        </select>
      <?php else:
        $html = ['money' => 'text', 'datetime' => 'datetime-local'][$type] ?? $type;
        $shown = $type === 'money' ? ($v === '' ? '' : (is_numeric($v) && !str_contains((string)$v, ',') && isset($f['cents']) ? number_format((int)$v / 100, 2, ',', '.') : $v)) : $v; ?>
        <input id="<?= e($id) ?>" type="<?= e($html) ?>" name="<?= e($name) ?>" value="<?= e($shown) ?>"<?= $req ? ' required' : '' ?><?= !empty($f['max']) ? ' maxlength="' . (int)$f['max'] . '"' : '' ?><?= $type === 'money' ? ' inputmode="decimal"' : '' ?><?= isset($f['min']) ? ' min="' . e($f['min']) . '"' : '' ?><?= !empty($f['placeholder']) ? ' placeholder="' . e($f['placeholder']) . '"' : '' ?>>
      <?php endif ?>
    <?php endif ?>
    <?php if (!empty($f['hint'])): ?><div class="hint"><?= e($f['hint']) ?></div><?php endif ?>
  </div>
<?php if ($open >= 2): $open = 0; ?></div><?php endif ?>
<?php endforeach ?>
<?php if ($open): ?></div><?php endif ?>
