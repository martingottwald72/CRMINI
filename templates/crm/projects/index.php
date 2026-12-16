<?php
use App\Crm\ProjectController;
$tabs = ['open' => 'Laufend', 'ending' => 'Enden bald, ohne Wiedervorlage', 'done' => 'Abgeschlossen'];
?>
<?= $view->partial('partials/page-header', ['title' => 'Beratungsprojekte', 'sub' => 'Projekte entstehen mit dem Auftrag aus einer gewonnenen Chance.']) ?>
<div class="filters"><nav class="segmented" aria-label="Ansicht"><?php foreach ($tabs as $k => $l): ?><a href="?view=<?= e($k) ?>"<?= $view === $k ? ' aria-current="true"' : '' ?>><?= e($l) ?></a><?php endforeach ?></nav></div>
<?php if (!$rows): ?>
  <div class="card"><?= $view->partial('partials/empty', ['heading' => 'Keine Projekte in dieser Ansicht', 'text' => 'Gewonnene Chancen werden über „Auftrag & Projekt anlegen“ zu Projekten.']) ?></div>
<?php else: ?>
<div class="table-wrap"><table class="data">
  <thead><tr><th scope="col">Projekt</th><th scope="col" class="hide-sm">Unternehmen</th><th scope="col">Status</th><th scope="col">Zeitraum</th><th scope="col" class="num hide-sm">Meilensteine</th><th scope="col" class="num hide-sm">Offene Aufgaben</th></tr></thead>
  <tbody><?php foreach ($rows as $r): $soon = $r['end_date'] && $r['end_date'] <= gmdate('Y-m-d', time() + 30 * 86400) && in_array($r['status'], ['planned', 'active', 'on_hold'], true); ?>
    <tr>
      <td><a class="row-link" href="<?= e($c->t('/projects/' . $r['id'])) ?>"><?= e($r['title']) ?></a><div class="muted small"><?= e($r['owner_name'] ?? 'nicht zugewiesen') ?></div></td>
      <td class="hide-sm"><?= e($r['company_name'] ?? '–') ?></td>
      <td><span class="badge<?= $r['status'] === 'active' ? ' badge-accent' : ($r['status'] === 'completed' ? ' badge-success' : '') ?>"><?= e(ProjectController::STATUS[$r['status']]) ?></span></td>
      <td class="<?= $soon ? 'overdue' : '' ?>"><?= e(fmt_date($r['start_date'])) ?: '–' ?> – <?= e(fmt_date($r['end_date'])) ?: 'offen' ?><?= $soon ? '<span class="visually-hidden"> (endet bald)</span>' : '' ?></td>
      <td class="num hide-sm"><?= (int)$r['ms_done'] ?> / <?= (int)$r['ms_total'] ?></td>
      <td class="num hide-sm"><?= (int)$r['open_tasks'] ?></td>
    </tr>
  <?php endforeach ?></tbody>
</table></div>
<?php endif ?>
