<?php $isNew = empty($row['id']); ?>
<?= $view->partial('partials/page-header', ['title' => $title, 'crumb' => [$c->t('/companies'), 'Unternehmen']]) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<form method="post" action="<?= e($isNew ? $c->t('/companies') : $c->t('/companies/' . $row['id'])) ?>" class="form card">
  <?= $c->csrf() ?>
  <?php if (!$isNew): ?><input type="hidden" name="version" value="<?= (int)$row['version'] ?>"><?php endif ?>
  <div class="field"><label for="name">Name <span class="req" aria-hidden="true">*</span></label><input id="name" type="text" name="name" value="<?= e($row['name'] ?? '') ?>" required maxlength="190" autofocus></div>
  <div class="form-row">
    <div class="field"><label for="industry">Branche</label><input id="industry" type="text" name="industry" value="<?= e($row['industry'] ?? '') ?>"></div>
    <div class="field"><label for="city">Ort</label><input id="city" type="text" name="city" value="<?= e($row['city'] ?? '') ?>"></div>
  </div>
  <div class="form-row">
    <div class="field"><label for="customer_status">Kundenstatus</label><select id="customer_status" name="customer_status"><?php foreach (['prospect' => 'Interessent', 'customer' => 'Kunde', 'former' => 'Ehemaliger Kunde', 'partner' => 'Partner'] as $k => $l): ?><option value="<?= $k ?>"<?= ($row['customer_status'] ?? 'prospect') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select></div>
    <div class="field"><label for="employees">Mitarbeitende</label><input id="employees" type="number" min="0" name="employees" value="<?= e($row['employees'] ?? '') ?>"></div>
  </div>
  <div class="field"><label for="parent_company_id">Gehört zu (Muttergesellschaft)</label><select id="parent_company_id" name="parent_company_id"><option value="">–</option><?php foreach ($parents as $pc): ?><option value="<?= (int)$pc['id'] ?>"<?= (string)($row['parent_company_id'] ?? '') === (string)$pc['id'] ? ' selected' : '' ?>><?= e($pc['name']) ?></option><?php endforeach ?></select></div>
  <div class="field"><label for="website">Website</label><input id="website" type="text" name="website" value="<?= e($row['website'] ?? '') ?>" inputmode="url" placeholder="https://"></div>
  <?= $view->partial('partials/owner-fields', compact('c', 'row', 'members', 'teams', 'canAssign')) ?>
  <div class="field"><label for="notes">Notizen</label><textarea id="notes" name="notes"><?= e($row['notes'] ?? '') ?></textarea></div>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Speichern</button><a class="btn" href="<?= e($isNew ? $c->t('/companies') : $c->t('/companies/' . $row['id'])) ?>">Abbrechen</a></div>
</form>
