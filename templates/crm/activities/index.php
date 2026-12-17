<?php
$tabs = ['mine' => 'Meine offenen', 'all' => 'Alle offenen (sichtbar)', 'unassigned' => 'Nicht zugewiesen', 'done' => 'Erledigt'];
if ($c->authz()->scope('activity', 'assign') === 0) {
    unset($tabs['unassigned']);
}
?>
<?= $view->partial('partials/page-header', ['title' => 'Aufgaben', 'sub' => 'Aufgaben entstehen auf Leads, Chancen, Unternehmen und Kontakten über „Aufgabe planen“.']) ?>
<div class="filters"><nav class="segmented" aria-label="Ansicht"><?php foreach ($tabs as $k => $l): ?><a href="?view=<?= e($k) ?>"<?= $tab === $k ? ' aria-current="true"' : '' ?>><?= e($l) ?></a><?php endforeach ?></nav></div>
<?php if (!$rows): ?>
  <div class="card"><?= $view->partial('partials/empty', ['heading' => 'Keine Aufgaben', 'text' => 'In dieser Ansicht gibt es nichts zu tun.']) ?></div>
<?php else: ?>
<div class="table-wrap"><table class="data">
  <thead><tr><th scope="col">Aufgabe</th><th scope="col">Bezug</th><th scope="col">Fällig</th><th scope="col" class="hide-sm">Zuständig</th><th scope="col"><span class="visually-hidden">Aktion</span></th></tr></thead>
  <tbody><?php foreach ($rows as $r):
      $over = !$r['done_at'] && $r['due_at'] && $r['due_at'] < utc_now();
      $ref = $r['project_title'] ? ['/projects/' . $r['project_id'], $r['project_title']] : ($r['opp_title'] ? ['/opportunities/' . $r['opportunity_id'], $r['opp_title']] : ($r['lead_title'] ? ['/leads/' . $r['lead_id'], $r['lead_title']] : ($r['company_name'] ? ['/companies/' . $r['company_id'], $r['company_name']] : null))); ?>
    <tr>
      <td><?php if ($r['type'] !== 'task'): ?><span class="badge"><?= e(\App\Crm\ActivityController::TYPES[$r['type']] ?? $r['type']) ?></span> <?php endif ?><strong><?= e($r['subject']) ?></strong><?php if ($r['priority'] === 'high'): ?> <span class="badge badge-warning">hoch</span><?php endif ?></td>
      <td><?= $ref ? '<a href="' . e($c->t($ref[0])) . '">' . e($ref[1]) . '</a>' : '–' ?></td>
      <td class="<?= $over ? 'overdue' : '' ?>"><?= $r['done_at'] ? 'erledigt ' . e(fmt_dt($r['done_at'], $c->tz())) : ($r['due_at'] ? ($over ? 'überfällig · ' : '') . e(fmt_dt($r['due_at'], $c->tz())) : '–') ?></td>
      <td class="hide-sm"><?= e($r['assignee_name'] ?? 'nicht zugewiesen') ?></td>
      <td><?php if (!$r['done_at'] && $c->authz()->scope('activity', 'update') > 0): ?>
        <form method="post" action="<?= e($c->t('/activities/' . $r['id'] . '/done')) ?>"><?= $c->csrf() ?><input type="hidden" name="back" value="<?= e($c->t('/tasks?view=' . $tab)) ?>"><button class="btn btn-sm" type="submit">Erledigt<span class="visually-hidden">: <?= e($r['subject']) ?></span></button></form>
      <?php endif ?></td>
    </tr>
  <?php endforeach ?></tbody>
</table></div>
<?php endif ?>
