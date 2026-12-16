<?php use App\Sales\Contracts;
$tabs = ['active' => 'Laufend', 'renewal' => 'Verlängerung in 120 Tagen', 'ended' => 'Beendet', 'all' => 'Alle']; ?>
<?= $view->partial('partials/page-header', ['title' => 'Verträge', 'sub' => 'Wiederkehrender Umsatz (MRR) in dieser Ansicht: ' . e(fmt_money($mrr)),
    'actions' => ($c->authz()->has('contract.create') ? '<a class="btn btn-primary" href="' . e($c->t('/contracts/new')) . '">Neuer Vertrag</a>' : '') . ($c->authz()->has('contract.export') ? '<a class="btn" href="' . e($c->t('/export/contracts')) . '">CSV-Export</a>' : '')]) ?>
<div class="filters"><nav class="segmented" aria-label="Ansicht"><?php foreach ($tabs as $k => $l): ?><a href="?view=<?= e($k) ?>"<?= $tab === $k ? ' aria-current="true"' : '' ?>><?= e($l) ?></a><?php endforeach ?></nav></div>
<?php if (!$rows): ?><div class="card"><?= $view->partial('partials/empty', ['heading' => 'Keine Verträge in dieser Ansicht', 'text' => 'Verträge entstehen aus Aufträgen oder werden direkt angelegt.', 'href' => null, 'label' => '']) ?></div>
<?php else: ?><div class="table-wrap"><table class="data"><thead><tr><th scope="col">Vertrag</th><th scope="col">Status</th><th scope="col" class="num">Wert</th><th scope="col">Laufzeit bis</th><th scope="col" class="hide-sm">Kündigung bis</th></tr></thead><tbody>
<?php foreach ($rows as $r): $dl = Contracts::noticeDeadline($r); $soon = $r['status'] === 'active' && $dl && $dl <= gmdate('Y-m-d', time() + 30 * 86400); ?><tr>
  <td><a class="row-link" href="<?= e($c->t('/contracts/' . $r['id'])) ?>"><?= e($r['number']) ?> · <?= e($r['title']) ?></a><div class="muted small"><?= e($r['company_name'] ?? '') ?></div></td>
  <td><span class="badge<?= $r['status'] === 'active' ? ' badge-success' : ($r['status'] === 'notice_given' ? ' badge-warning' : '') ?>"><?= e(Contracts::STATUS[$r['status']]) ?></span></td>
  <td class="num"><?= e(fmt_money((int)$r['value_cents'], $r['currency'])) ?> <span class="muted small"><?= e(Contracts::INTERVAL[$r['billing_interval']] ?? '') ?></span></td>
  <td><?= e(fmt_date($r['end_date'])) ?: 'unbefristet' ?><?= $r['auto_renew'] && $r['status'] === 'active' ? ' <span class="muted small">(verlängert sich)</span>' : '' ?></td>
  <td class="hide-sm<?= $soon ? ' overdue' : '' ?>"><?= e(fmt_date($dl)) ?: '–' ?></td></tr><?php endforeach ?>
</tbody></table></div><?php endif ?>
