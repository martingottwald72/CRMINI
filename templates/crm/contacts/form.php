<?php $isNew = empty($row['id']); ?>
<?= $view->partial('partials/page-header', ['title' => $title, 'crumb' => [$c->t('/contacts'), 'Kontakte']]) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<form method="post" action="<?= e($isNew ? $c->t('/contacts') : $c->t('/contacts/' . $row['id'])) ?>" class="form card">
  <?= $c->csrf() ?>
  <?php if (!$isNew): ?><input type="hidden" name="version" value="<?= (int)$row['version'] ?>"><?php endif ?>
  <div class="form-row">
    <div class="field"><label for="first_name">Vorname</label><input id="first_name" type="text" name="first_name" value="<?= e($row['first_name'] ?? '') ?>" autofocus></div>
    <div class="field"><label for="last_name">Nachname <span class="req" aria-hidden="true">*</span></label><input id="last_name" type="text" name="last_name" value="<?= e($row['last_name'] ?? '') ?>" required></div>
  </div>
  <div class="field"><label for="company_id">Unternehmen</label><select id="company_id" name="company_id"><option value="">– keines –</option>
    <?php foreach ($companies as $co): ?><option value="<?= (int)$co['id'] ?>"<?= (string)($row['company_id'] ?? '') === (string)$co['id'] ? ' selected' : '' ?>><?= e($co['name']) ?></option><?php endforeach ?></select></div>
  <div class="form-row">
    <div class="field"><label for="email">E-Mail</label><input id="email" type="email" name="email" value="<?= e($row['email'] ?? '') ?>"></div>
    <div class="field"><label for="phone">Telefon</label><input id="phone" type="text" name="phone" value="<?= e($row['phone'] ?? '') ?>" inputmode="tel"></div>
  </div>
  <div class="field"><label for="position">Position</label><input id="position" type="text" name="position" value="<?= e($row['position'] ?? '') ?>"></div>
  <?= $view->partial('partials/owner-fields', compact('c', 'row', 'members', 'teams', 'canAssign')) ?>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Speichern</button><a class="btn" href="<?= e($isNew ? $c->t('/contacts') : $c->t('/contacts/' . $row['id'])) ?>">Abbrechen</a></div>
</form>
