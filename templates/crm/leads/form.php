<?php
use App\Crm\LeadController;
$isNew = empty($row['id']);
$action = $isNew ? $c->t('/leads') : $c->t('/leads/' . $row['id']);
?>
<?= $view->partial('partials/page-header', ['title' => $title, 'crumb' => [$c->t('/leads'), 'Leads'], 'sub' => $isNew ? 'Pflicht ist nur die Bezeichnung – alles Weitere kann später ergänzt werden.' : '']) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<form method="post" action="<?= e($action) ?>" class="form card">
  <?= $c->csrf() ?>
  <?php if (!$isNew): ?><input type="hidden" name="version" value="<?= (int)$row['version'] ?>"><?php endif ?>
  <div class="field"><label for="title">Bezeichnung <span class="req" aria-hidden="true">*</span></label>
    <input id="title" type="text" name="title" value="<?= e($row['title'] ?? '') ?>" required maxlength="190" autofocus placeholder="z. B. Prozessberatung Vertrieb"></div>
  <div class="form-row">
    <div class="field"><label for="company_name">Unternehmen</label><input id="company_name" type="text" name="company_name" value="<?= e($row['company_name'] ?? '') ?>"></div>
    <div class="field"><label for="contact_name">Ansprechperson</label><input id="contact_name" type="text" name="contact_name" value="<?= e($row['contact_name'] ?? '') ?>"></div>
  </div>
  <div class="form-row">
    <div class="field"><label for="email">E-Mail</label><input id="email" type="email" name="email" value="<?= e($row['email'] ?? '') ?>"></div>
    <div class="field"><label for="phone">Telefon</label><input id="phone" type="text" name="phone" value="<?= e($row['phone'] ?? '') ?>" inputmode="tel"></div>
  </div>
  <div class="form-row">
    <div class="field"><label for="source">Quelle</label><input id="source" type="text" name="source" value="<?= e($row['source'] ?? '') ?>" list="sources">
      <datalist id="sources"><option value="Empfehlung"><option value="Website"><option value="Veranstaltung"><option value="Netzwerk"><option value="Kaltakquise"></datalist></div>
    <div class="field"><label for="priority">Priorität</label><select id="priority" name="priority">
      <?php foreach (LeadController::PRIORITY as $k => $l): ?><option value="<?= e($k) ?>"<?= ($row['priority'] ?? 'normal') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select></div>
  </div>
  <div class="form-row">
    <div class="field"><label for="next_action">Nächste Aktion</label><input id="next_action" type="text" name="next_action" value="<?= e($row['next_action'] ?? '') ?>" placeholder="z. B. Erstgespräch vereinbaren"></div>
    <div class="field"><label for="next_action_at">Fällig am</label><input id="next_action_at" type="datetime-local" name="next_action_at" value="<?= e(isset($row['id']) && !isset($row['_csrf']) ? utc_to_local_input($row['next_action_at'] ?? null, $c->tz()) : ($row['next_action_at'] ?? '')) ?>"></div>
  </div>
  <?= $view->partial('partials/owner-fields', compact('c', 'row', 'members', 'teams', 'canAssign')) ?>
  <div class="field"><label for="notes">Notizen</label><textarea id="notes" name="notes"><?= e($row['notes'] ?? '') ?></textarea></div>
  <div class="form-actions">
    <button class="btn btn-primary" type="submit"><?= $isNew ? 'Lead speichern' : 'Änderungen speichern' ?></button>
    <a class="btn" href="<?= e($isNew ? $c->t('/leads') : $c->t('/leads/' . $row['id'])) ?>">Abbrechen</a>
  </div>
</form>
