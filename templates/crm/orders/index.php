<?php use App\Crm\OrderController; ?>
<?= $view->partial('partials/page-header', ['title' => 'Aufträge', 'sub' => 'Aufträge entstehen aus gewonnenen Verkaufschancen.', 'actions' => ($c->authz()->has('order.export') ? '<a class="btn" href="' . e($c->t('/export/orders')) . '">CSV-Export</a>' : '')]) ?>
<?php if (!$rows): ?>
  <div class="card"><?= $view->partial('partials/empty', ['heading' => 'Noch keine Aufträge', 'text' => 'Setzen Sie eine Verkaufschance auf „Gewonnen“ und legen Sie dort Auftrag und Projekt an.', 'href' => $c->t('/pipeline'), 'label' => 'Zur Pipeline']) ?></div>
<?php else: ?>
<div class="table-wrap"><table class="data">
  <thead><tr><th scope="col">Nummer</th><th scope="col">Auftrag</th><th scope="col" class="hide-sm">Unternehmen</th><th scope="col">Status</th><th scope="col" class="num">Betrag</th><th scope="col" class="hide-sm">Projekt</th></tr></thead>
  <tbody><?php foreach ($rows as $r): ?>
    <tr><td><a class="row-link" href="<?= e($c->t('/orders/' . $r['id'])) ?>"><?= e($r['number']) ?></a></td><td><?= e($r['title']) ?><div class="muted small"><?= e(fmt_dt($r['ordered_at'], $c->tz(), 'd.m.Y')) ?></div></td>
      <td class="hide-sm"><?= e($r['company_name'] ?? '–') ?></td><td><span class="badge"><?= e(OrderController::STATUS[$r['status']]) ?></span></td>
      <td class="num"><?= e(fmt_money((int)$r['amount_cents'], $r['currency'])) ?></td>
      <td class="hide-sm"><?= $r['project_id'] ? '<a href="' . e($c->t('/projects/' . $r['project_id'])) . '">öffnen</a>' : '–' ?></td></tr>
  <?php endforeach ?></tbody>
</table></div>
<?php endif ?>
