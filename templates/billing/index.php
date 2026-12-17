<?php use App\Billing\Invoices;
$badge = fn(array $r) => match (true) { $r['status'] === 'paid' => 'badge-success', $r['status'] === 'cancelled' || (int)$r['type_code'] === 381 => '', $r['status'] === 'draft' => 'badge-accent',
    $r['due_date'] && $r['due_date'] < gmdate('Y-m-d') => 'badge-danger', default => 'badge-warning' };
$filters = ['' => 'Alle', 'draft' => 'Entwürfe', 'open' => 'Offen', 'overdue' => 'Überfällig', 'paid' => 'Bezahlt', 'cancelled' => 'Storniert'];
?>
<?= $view->partial('partials/page-header', ['title' => 'Rechnungen', 'sub' => e((int)$open['n'] . ' offen · ' . fmt_money((int)$open['s']) . ' brutto ausstehend')]) ?>
<nav class="filters" aria-label="Rechnungen filtern"><?php foreach ($filters as $k => $l): ?><a class="btn btn-sm<?= (string)$status === $k ? ' btn-primary' : '' ?>" href="<?= e($c->t('/invoices' . ($k !== '' ? '?status=' . $k : ''))) ?>"<?= (string)$status === $k ? ' aria-current="page"' : '' ?>><?= e($l) ?></a><?php endforeach ?></nav>
<?php if (!$rows): ?>
  <div class="card"><?= $view->partial('partials/empty', ['heading' => 'Keine Rechnungen', 'text' => 'Rechnungen entstehen aus Aufträgen: Auftrag öffnen und „Rechnung erstellen“ wählen.', 'href' => $c->t('/orders'), 'label' => 'Zu den Aufträgen']) ?></div>
<?php else: ?>
<div class="table-wrap"><table class="data">
  <thead><tr><th scope="col">Nummer</th><th scope="col">Rechnung</th><th scope="col" class="hide-sm">Kunde</th><th scope="col">Status</th><th scope="col" class="hide-sm">Fällig</th><th scope="col" class="num">Brutto</th></tr></thead>
  <tbody><?php foreach ($rows as $r): ?>
    <tr><td><a class="row-link" href="<?= e($c->t('/invoices/' . $r['id'])) ?>"><?= e($r['number'] ?: 'Entwurf') ?></a></td>
      <td><?= e($r['title']) ?><div class="muted small"><?= e(Invoices::label($r)) ?><?= $r['issue_date'] ? ' vom ' . e(fmt_date($r['issue_date'])) : '' ?> · <?= e($r['format'] === 'xrechnung' ? 'XRechnung' : 'ZUGFeRD') ?></div></td>
      <td class="hide-sm"><?= e($r['company_name'] ?? '–') ?></td>
      <td><span class="badge <?= $badge($r) ?>"><?= e(Invoices::statusLabel($r)) ?></span></td>
      <td class="hide-sm"><?= (int)$r['type_code'] === 380 && $r['due_date'] ? e(fmt_date($r['due_date'])) : '–' ?></td>
      <td class="num"><?= e(fmt_money((int)$r['gross_cents'], $r['currency'])) ?></td></tr>
  <?php endforeach ?></tbody>
</table></div>
<?php endif ?>
