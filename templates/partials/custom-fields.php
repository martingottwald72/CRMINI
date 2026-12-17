<?php
use App\Support\CustomFields;
$defs = CustomFields::defs($c->db(), $c->tenantId(), $resource);
if ($defs):
$vals = CustomFields::values($c->db(), $c->tenantId(), $resource, (int)$row['id']);
$canEdit = $c->authz()->can($resource, 'update', $row);
?>
<section class="card" id="weitere-angaben" aria-labelledby="h-cf-<?= e($resource) ?>"><h2 id="h-cf-<?= e($resource) ?>">Weitere Angaben</h2>
<?php if ($canEdit): ?>
  <form method="post" action="<?= e($c->t('/custom/' . $resource . '/' . (int)$row['id'])) ?>" class="form"><?= $c->csrf() ?>
  <?php foreach ($defs as $d): $id = 'cf-' . (int)$d['id']; $v = $vals[(int)$d['id']] ?? ''; ?>
    <?php if ($d['type'] === 'checkbox'): ?><label class="check"><input id="<?= $id ?>" type="checkbox" name="cf[<?= (int)$d['id'] ?>]" value="1"<?= $v === '1' ? ' checked' : '' ?>> <?= e($d['label']) ?></label>
    <?php else: ?><div class="field"><label for="<?= $id ?>"><?= e($d['label']) ?></label>
      <?php if ($d['type'] === 'select'): ?><select id="<?= $id ?>" name="cf[<?= (int)$d['id'] ?>]"><option value="">–</option><?php foreach (CustomFields::options($d) as $o): ?><option<?= $v === $o ? ' selected' : '' ?>><?= e($o) ?></option><?php endforeach ?></select>
      <?php else: ?><input id="<?= $id ?>" name="cf[<?= (int)$d['id'] ?>]" type="<?= $d['type'] === 'date' ? 'date' : 'text' ?>"<?= $d['type'] === 'number' ? ' inputmode="decimal"' : '' ?> value="<?= e($d['type'] === 'number' && $v !== '' ? str_replace('.', ',', $v) : $v) ?>" maxlength="2000"><?php endif ?></div>
    <?php endif ?>
  <?php endforeach ?>
  <button class="btn btn-sm" type="submit">Speichern</button></form>
<?php else: ?>
  <dl class="props small"><?php foreach ($defs as $d): ?><dt><?= e($d['label']) ?></dt><dd><?= e(CustomFields::display($d, $vals[(int)$d['id']] ?? null)) ?></dd><?php endforeach ?></dl>
<?php endif ?>
</section>
<?php endif ?>
