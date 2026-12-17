<?php
use App\Crm\ActivityController;
/** Verlauf + Erfassung (Notiz/Anruf/Meeting/E-Mail/Aufgabe) für einen Datensatz. */
$back = $c->req->path;
$canCreate = $c->authz()->has('activity.create');
?>
<section class="card" aria-labelledby="verlauf">
  <h2 id="verlauf">Verlauf &amp; nächste Schritte</h2>
  <?php if ($canCreate): ?>
  <details<?= empty($timeline) ? ' open' : '' ?>>
    <summary class="btn btn-sm">Gespräch dokumentieren oder Aufgabe planen</summary>
    <form method="post" action="<?= e($c->t('/activities')) ?>" class="form">
      <?= $c->csrf() ?>
      <input type="hidden" name="back" value="<?= e($back) ?>">
      <?php foreach ($refs as $k => $v): if ($v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= (int)$v ?>"><?php endif; endforeach ?>
      <div class="form-row">
        <div class="field">
          <label for="act-type">Art</label>
          <select id="act-type" name="type">
            <?php foreach (ActivityController::TYPES as $k => $label): if ($k === 'system') continue; ?>
              <option value="<?= e($k) ?>"<?= $k === 'note' ? ' selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach ?>
          </select>
        </div>
        <div class="field">
          <label for="act-due">Datum / Fälligkeit</label>
          <input id="act-due" type="datetime-local" name="due_at">
          <div class="hint">Leer = jetzt. Bei Aufgaben: Fälligkeit. Anrufe/Termine in der Zukunft werden als geplant vorgemerkt.</div>
        </div>
      </div>
      <label class="check small"><input type="checkbox" name="plan" value="1"> Als geplanten Anruf/Termin vormerken (erscheint in Aufgaben und auf der Startseite)</label>
      <div class="field"><label for="act-subject">Betreff <span class="req" aria-hidden="true">*</span></label><input id="act-subject" type="text" name="subject" required maxlength="190"></div>
      <div class="field"><label for="act-body">Notiz</label><textarea id="act-body" name="body" rows="3"></textarea></div>
      <?php if ($c->authz()->scope('activity', 'assign') > 0): ?>
      <div class="field">
        <label for="act-assignee">Zuständig (für Aufgaben)</label>
        <select id="act-assignee" name="assignee_user_id">
          <?php foreach ($members as $m): ?><option value="<?= (int)$m['id'] ?>"<?= (int)$m['id'] === $c->userId() ? ' selected' : '' ?>><?= e($m['name'] ?: $m['email']) ?></option><?php endforeach ?>
        </select>
      </div>
      <?php endif ?>
      <div class="form-actions"><button class="btn btn-primary" type="submit">Speichern</button></div>
    </form>
  </details>
  <?php endif ?>
  <?php if (!$timeline): ?>
    <p class="muted">Noch keine Einträge.</p>
  <?php else: ?>
  <ul class="timeline">
    <?php foreach ($timeline as $a): $open = $a['type'] === 'task' && !$a['done_at']; $over = $open && $a['due_at'] && $a['due_at'] < utc_now(); ?>
    <li>
      <div class="when"><?= e(fmt_dt($a['done_at'] ?? $a['due_at'] ?? $a['created_at'], $c->tz(), 'd.m.Y')) ?><br><?= e(fmt_dt($a['done_at'] ?? $a['due_at'] ?? $a['created_at'], $c->tz(), 'H:i')) ?></div>
      <div>
        <span class="badge<?= $open ? ' badge-accent' : '' ?>"><?= e(ActivityController::TYPES[$a['type']] ?? $a['type']) ?></span>
        <strong><?= e($a['subject']) ?></strong>
        <?php if ($open): ?>
          <span class="<?= $over ? 'overdue' : 'muted' ?> small"><?= $over ? 'überfällig' : 'offen' ?><?= $a['assignee_name'] ? ' · ' . e($a['assignee_name']) : ' · nicht zugewiesen' ?></span>
          <form method="post" action="<?= e($c->t('/activities/' . $a['id'] . '/done')) ?>" class="inline">
            <?= $c->csrf() ?><input type="hidden" name="back" value="<?= e($back) ?>">
            <button class="btn btn-sm" type="submit">Erledigt</button>
          </form>
        <?php elseif ($a['type'] !== 'system' && $a['owner_name']): ?>
          <span class="muted small">· <?= e($a['owner_name']) ?></span>
        <?php endif ?>
        <?php if (!empty($a['body_html'])): ?><div class="body rich"><?= \App\Support\RichText::sanitize((string)$a['body_html']) ?></div>
        <?php elseif ($a['body']): ?><div class="body"><?= e($a['body']) ?></div><?php endif ?>
      </div>
    </li>
    <?php endforeach ?>
  </ul>
  <?php endif ?>
</section>
