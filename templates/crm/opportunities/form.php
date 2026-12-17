<?php
$action = $isNew ? $c->t('/opportunities') : $c->t('/opportunities/' . $row['id']);
$sel = static fn($a, $b) => (string)$a === (string)$b ? ' selected' : '';
?>
<?= $view->partial('partials/page-header', ['title' => $title, 'crumb' => [$c->t('/opportunities'), 'Verkaufschancen']]) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<form method="post" action="<?= e($action) ?>" class="form card">
  <?= $c->csrf() ?>
  <?php if (!$isNew): ?><input type="hidden" name="version" value="<?= (int)$row['version'] ?>"><?php endif ?>
  <div class="field"><label for="title">Bezeichnung <span class="req" aria-hidden="true">*</span></label><input id="title" type="text" name="title" value="<?= e($row['title'] ?? '') ?>" required maxlength="190"></div>
  <div class="form-row">
    <div class="field"><label for="company_id">Unternehmen</label><select id="company_id" name="company_id"><option value="">– keines –</option>
      <?php foreach ($companies as $co): ?><option value="<?= (int)$co['id'] ?>"<?= $sel($row['company_id'] ?? '', $co['id']) ?>><?= e($co['name']) ?></option><?php endforeach ?></select></div>
    <div class="field"><label for="contact_id">Kontakt</label><select id="contact_id" name="contact_id"><option value="">– keiner –</option>
      <?php foreach ($contacts as $k): ?><option value="<?= (int)$k['id'] ?>"<?= $sel($row['contact_id'] ?? '', $k['id']) ?>><?= e(trim($k['last_name'] . ', ' . $k['first_name'], ', ')) ?></option><?php endforeach ?></select></div>
  </div>
  <div class="form-row">
    <div class="field"><label for="amount">Wert</label><input id="amount" type="text" name="amount" inputmode="decimal" value="<?= e($row['amount'] ?? '') ?>" placeholder="12.500,00"></div>
    <div class="field"><label for="currency">Währung</label><input id="currency" type="text" name="currency" value="<?= e($row['currency'] ?? 'EUR') ?>" maxlength="3" pattern="[A-Za-z]{3}"></div>
  </div>
  <div class="form-row">
    <?php if ($isNew): ?>
    <div class="field"><label for="stage_id">Phase</label><select id="stage_id" name="stage_id">
      <?php foreach ($stages as $s): ?><option value="<?= (int)$s['id'] ?>"<?= $sel($row['stage_id'] ?? '', $s['id']) ?>><?= (int)($s['pipeline_count'] ?? 1) > 1 ? e($s['pipeline_name']) . ': ' : '' ?><?= e($s['name']) ?> (<?= (int)$s['probability'] ?> %)</option><?php endforeach ?></select></div>
    <?php endif ?>
    <div class="field"><label for="probability">Wahrscheinlichkeit in %</label><input id="probability" type="number" min="0" max="100" name="probability" value="<?= e($row['probability'] ?? '') ?>"><div class="hint">Leer = Wert der Phase.</div></div>
    <div class="field"><label for="expected_close_date">Erwartete Entscheidung</label><input id="expected_close_date" type="date" name="expected_close_date" value="<?= e($row['expected_close_date'] ?? '') ?>"></div>
  </div>
  <div class="form-row">
    <div class="field"><label for="next_action">Nächster Schritt</label><input id="next_action" type="text" name="next_action" value="<?= e($row['next_action'] ?? '') ?>"></div>
    <div class="field"><label for="next_action_at">Fällig am</label><input id="next_action_at" type="datetime-local" name="next_action_at" value="<?= e(!isset($row['_csrf']) ? utc_to_local_input($row['next_action_at'] ?? null, $c->tz()) : ($row['next_action_at'] ?? '')) ?>"></div>
  </div>
  <?= $view->partial('partials/owner-fields', compact('c', 'row', 'members', 'teams', 'canAssign')) ?>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Speichern</button><a class="btn" href="<?= e($isNew ? $c->t('/opportunities') : $c->t('/opportunities/' . $row['id'])) ?>">Abbrechen</a></div>
</form>
