<?php use App\Crm\ProjectController; ?>
<?= $view->partial('partials/page-header', ['title' => $title, 'crumb' => [$c->t('/projects/' . $row['id']), $row['title']]]) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<form method="post" action="<?= e($c->t('/projects/' . $row['id'])) ?>" class="form card">
  <?= $c->csrf() ?><input type="hidden" name="version" value="<?= (int)$row['version'] ?>">
  <div class="field"><label for="title">Titel <span class="req" aria-hidden="true">*</span></label><input id="title" type="text" name="title" value="<?= e($row['title']) ?>" required maxlength="190"></div>
  <div class="form-row">
    <div class="field"><label for="start_date">Start</label><input id="start_date" type="date" name="start_date" value="<?= e($row['start_date'] ?? '') ?>"></div>
    <div class="field"><label for="end_date">Ende</label><input id="end_date" type="date" name="end_date" value="<?= e($row['end_date'] ?? '') ?>"></div>
  </div>
  <div class="field"><label for="status">Status</label><select id="status" name="status">
    <?php foreach (ProjectController::STATUS as $k => $l): ?><option value="<?= e($k) ?>"<?= $row['status'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select></div>
  <div class="field"><label for="scope_text">Leistungsumfang</label><textarea id="scope_text" name="scope_text" rows="8"><?= e($row['scope_text'] ?? '') ?></textarea></div>
  <?= $view->partial('partials/owner-fields', compact('c', 'row', 'members', 'teams', 'canAssign')) ?>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Speichern</button><a class="btn" href="<?= e($c->t('/projects/' . $row['id'])) ?>">Abbrechen</a></div>
</form>
