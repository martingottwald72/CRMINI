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
  <div class="form-row">
    <div class="field"><label for="position">Position</label><input id="position" type="text" name="position" value="<?= e($row['position'] ?? '') ?>"></div>
    <div class="field"><label for="contact_role">Rolle im Kaufprozess</label><select id="contact_role" name="contact_role"><option value="">–</option><?php foreach (\App\Crm\ContactController::ROLES as $k => $l): ?><option value="<?= $k ?>"<?= ($row['contact_role'] ?? '') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select></div>
    <div class="field"><label for="city">Ort</label><input id="city" type="text" name="city" value="<?= e($row['city'] ?? '') ?>"></div>
  </div>
  <div class="form-row">
    <div class="field"><label for="lifecycle_stage">Lebenszyklus</label><select id="lifecycle_stage" name="lifecycle_stage"><?php foreach (['subscriber' => 'Abonnent', 'lead' => 'Interessent', 'mql' => 'Marketing-qualifiziert', 'sql' => 'Vertriebs-qualifiziert', 'opportunity' => 'In Verhandlung', 'customer' => 'Kunde', 'evangelist' => 'Empfehler', 'churned' => 'Abgewandert'] as $k => $l): ?><option value="<?= $k ?>"<?= ($row['lifecycle_stage'] ?? 'lead') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select></div>
    <div class="field"><label for="source">Quelle</label><input id="source" type="text" name="source" value="<?= e($row['source'] ?? '') ?>" placeholder="z. B. Messe, Empfehlung"></div>
  </div>
  <label class="check"><input type="checkbox" name="do_not_contact" value="1"<?= !empty($row['do_not_contact']) ? ' checked' : '' ?>> Nicht für Werbung kontaktieren (Sperrvermerk)</label>
  <?= $view->partial('partials/owner-fields', compact('c', 'row', 'members', 'teams', 'canAssign')) ?>
  <?php if ($isNew && $error && str_contains($error, 'bereits einen Kontakt')): ?><label class="check"><input type="checkbox" name="allow_duplicate" value="1"> Trotzdem neu anlegen</label><?php endif ?>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Speichern</button><a class="btn" href="<?= e($isNew ? $c->t('/contacts') : $c->t('/contacts/' . $row['id'])) ?>">Abbrechen</a></div>
</form>
