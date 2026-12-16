<?php
use App\Crm\ProjectController;
$a = $c->authz();
$actions = $canEdit ? '<a class="btn" href="' . e($c->t('/projects/' . $pr['id'] . '/edit')) . '">Bearbeiten</a>' : '';
$closed = in_array($pr['status'], ['completed', 'cancelled'], true);
$back = $c->req->path;
$taskForm = function (string $id, string $label, string $subject, int $days) use ($c, $pr, $back): string {
    $due = (new DateTimeImmutable("+$days days", new DateTimeZone($c->tz())))->format('Y-m-d\T09:00');
    return '<form method="post" action="' . e($c->t('/activities')) . '" class="filters">' . $c->csrf()
        . '<input type="hidden" name="type" value="task"><input type="hidden" name="back" value="' . e($back) . '">'
        . '<input type="hidden" name="project_id" value="' . (int)$pr['id'] . '">' . ($pr['company_id'] ? '<input type="hidden" name="company_id" value="' . (int)$pr['company_id'] . '">' : '')
        . '<label class="visually-hidden" for="' . $id . '-s">Betreff</label><input id="' . $id . '-s" type="text" name="subject" value="' . e($subject) . '" required>'
        . '<label class="visually-hidden" for="' . $id . '-d">Fällig</label><input id="' . $id . '-d" type="datetime-local" name="due_at" value="' . e($due) . '">'
        . '<button class="btn btn-sm" type="submit">' . e($label) . '</button></form>';
};
?>
<?= $view->partial('partials/page-header', ['title' => $pr['title'], 'crumb' => [$c->t('/projects'), 'Beratungsprojekte'],
    'sub' => '<span class="badge' . ($pr['status'] === 'active' ? ' badge-accent' : ($pr['status'] === 'completed' ? ' badge-success' : '')) . '">' . e(ProjectController::STATUS[$pr['status']]) . '</span> '
        . e(fmt_date($pr['start_date']) ?: '–') . ' – ' . e(fmt_date($pr['end_date']) ?: 'offen') . ($company ? ' · ' . e($company) : ''), 'actions' => $actions]) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<div class="detail">
  <div>
    <section class="card" aria-labelledby="h-scope">
      <h2 id="h-scope">Leistungsumfang</h2>
      <?php if ($pr['scope_text']): ?><p class="body"><?= nl2br(e($pr['scope_text'])) ?></p><?php else: ?><p class="muted">Noch nicht beschrieben.</p><?php endif ?>
    </section>
    <section class="card" aria-labelledby="h-ms" id="meilensteine">
      <h2 id="h-ms">Meilensteine</h2>
      <?php if (!$milestones): ?><p class="muted">Noch keine Meilensteine.</p><?php else: ?>
      <ul class="task-list"><?php foreach ($milestones as $m): $over = !$m['done_at'] && $m['due_date'] && $m['due_date'] < gmdate('Y-m-d'); ?>
        <li><div class="grow"><strong><?= e($m['title']) ?></strong>
          <div class="meta"><?= $m['done_at'] ? 'erreicht ' . e(fmt_dt($m['done_at'], $c->tz(), 'd.m.Y')) : ($m['due_date'] ? '<span class="' . ($over ? 'overdue' : '') . '">' . ($over ? 'überfällig · ' : 'fällig ') . e(fmt_date($m['due_date'])) . '</span>' : 'ohne Termin') ?></div></div>
          <?php if (!$m['done_at'] && $canEdit): ?><form method="post" action="<?= e($c->t('/projects/' . $pr['id'] . '/milestones/' . $m['id'] . '/done')) ?>"><?= $c->csrf() ?><button class="btn btn-sm" type="submit">Erreicht<span class="visually-hidden">: <?= e($m['title']) ?></span></button></form><?php endif ?>
        </li>
      <?php endforeach ?></ul>
      <?php endif ?>
      <?php if ($canEdit && !$closed): ?>
      <form method="post" action="<?= e($c->t('/projects/' . $pr['id'] . '/milestones')) ?>" class="filters">
        <?= $c->csrf() ?>
        <label class="visually-hidden" for="ms-title">Neuer Meilenstein</label><input id="ms-title" type="text" name="title" placeholder="Neuer Meilenstein" required maxlength="190">
        <label class="visually-hidden" for="ms-due">Fälligkeit</label><input id="ms-due" type="date" name="due_date">
        <button class="btn btn-sm" type="submit">Hinzufügen</button>
      </form>
      <?php endif ?>
    </section>
    <?= $view->partial('partials/timeline', compact('c', 'timeline', 'refs', 'members')) ?>
  </div>
  <aside>
    <section class="card" aria-labelledby="h-props">
      <h2 id="h-props">Angaben</h2>
      <dl class="props">
        <dt>Auftrag</dt><dd><?= $order ? '<a href="' . e($c->t('/orders/' . $order['id'])) . '">' . e($order['number']) . '</a>' : '–' ?></dd>
        <dt>Verantwortlich</dt><dd><?= e($owner ?? 'nicht zugewiesen') ?></dd>
        <dt>Abgeschlossen</dt><dd><?= e(fmt_dt($pr['completed_at'], $c->tz(), 'd.m.Y')) ?: '–' ?></dd>
        <dt>Feedback</dt><dd><?= $pr['feedback_score'] ? (int)$pr['feedback_score'] . ' von 5' : '–' ?></dd>
      </dl>
      <?php if ($pr['feedback_text']): ?><p class="body small"><?= nl2br(e($pr['feedback_text'])) ?></p><?php endif ?>
    </section>
    <section class="card" aria-labelledby="h-care">
      <h2 id="h-care">Abschluss &amp; Kundenpflege</h2>
      <?php if ($a->has('activity.create')): ?>
        <h3 class="small muted">Abschlussgespräch</h3><?= $taskForm('close', 'Planen', 'Abschlussgespräch: ' . $pr['title'], 7) ?>
        <h3 class="small muted">Wiedervorlage</h3><?= $taskForm('wv', 'Planen', 'Wiedervorlage: Bedarf nach ' . $pr['title'] . ' prüfen', 90) ?>
      <?php endif ?>
      <?php if ($canEdit): ?>
      <details<?= $closed && !$pr['feedback_score'] ? ' open' : '' ?>>
        <summary class="small">Kundenfeedback erfassen</summary>
        <form method="post" action="<?= e($c->t('/projects/' . $pr['id'] . '/feedback')) ?>" class="form">
          <?= $c->csrf() ?>
          <fieldset class="field"><legend class="label">Zufriedenheit</legend><div class="checks">
            <?php for ($i = 1; $i <= 5; $i++): ?><label><input type="radio" name="feedback_score" value="<?= $i ?>"<?= (int)$pr['feedback_score'] === $i ? ' checked' : '' ?> required> <?= $i ?></label><?php endfor ?>
          </div><div class="hint">1 = unzufrieden, 5 = sehr zufrieden</div></fieldset>
          <div class="field"><label for="fb-text">Rückmeldung</label><textarea id="fb-text" name="feedback_text" rows="3"><?= e($pr['feedback_text'] ?? '') ?></textarea></div>
          <button class="btn btn-sm" type="submit">Feedback speichern</button>
        </form>
      </details>
      <?php endif ?>
      <?php if ($a->has('opportunity.create')): ?>
      <h3 class="small muted">Verlängerung / Folgegeschäft</h3>
      <form method="post" action="<?= e($c->t('/projects/' . $pr['id'] . '/followup')) ?>" class="filters"><?= $c->csrf() ?>
        <label class="visually-hidden" for="fu-title">Titel der Folgechance</label><input id="fu-title" type="text" name="title" value="<?= e('Folgeprojekt: ' . $pr['title']) ?>" maxlength="190">
        <button class="btn btn-sm" type="submit">Folgechance anlegen</button></form>
      <?php endif ?>
      <?php if ($followups): ?><ul class="task-list"><?php foreach ($followups as $f): ?><li><a href="<?= e($c->t('/opportunities/' . $f['id'])) ?>"><?= e($f['title']) ?></a></li><?php endforeach ?></ul><?php endif ?>
    </section>
<?= $view->partial('partials/attachments', ['c' => $c, 'resource' => 'project', 'id' => (int)$pr['id'], 'row' => $pr]) ?>
  </aside>
</div>
