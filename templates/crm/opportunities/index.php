<?php
$actions = '<a class="btn" href="' . e($c->t('/pipeline')) . '">Pipeline-Ansicht</a>';
if ($c->authz()->has('opportunity.create')) {
    $actions .= '<a class="btn btn-primary" href="' . e($c->t('/opportunities/new')) . '">Chance anlegen</a>';
}
$tabs = ['open' => 'Offen', 'won' => 'Gewonnen', 'lost' => 'Verloren', 'all' => 'Alle'];
?>
<?= $view->partial('partials/page-header', ['title' => 'Verkaufschancen', 'actions' => $actions . ($c->authz()->has('opportunity.export') ? '<a class="btn" href="' . e($c->t('/export/opportunities')) . '">CSV-Export</a>' : '')]) ?>
<div class="filters">
  <nav class="segmented" aria-label="Status"><?php foreach ($tabs as $k => $l): ?><a href="?state=<?= e($k) ?>"<?= $state === $k ? ' aria-current="true"' : '' ?>><?= e($l) ?></a><?php endforeach ?></nav>
</div>
<div class="card kpis" aria-label="Auswertung">
  <div class="kpi"><div class="value"><?= count($rows) ?></div><div class="label">Chancen</div></div>
  <div class="kpi"><div class="value"><?= e(fmt_money($sum)) ?></div><div class="label">Summe Wert</div></div>
  <div class="kpi"><div class="value"><?= e(fmt_money($weighted)) ?></div><div class="label">Gewichtet (Wert × Wahrscheinlichkeit)</div></div>
  <p class="muted small">Berechnet über die hier sichtbaren Chancen im gewählten Filter. Fremdwährungen werden ohne Umrechnung addiert.</p>
</div>
<?php if (!$rows): ?>
  <div class="card"><?= $view->partial('partials/empty', ['heading' => 'Keine Verkaufschancen', 'text' => 'Chancen entstehen durch Überführung qualifizierter Leads oder direkte Anlage.', 'href' => $c->authz()->has('opportunity.create') ? $c->t('/opportunities/new') : null, 'label' => 'Chance anlegen']) ?></div>
<?php else: ?>
<div class="table-wrap"><table class="data">
  <thead><tr><th scope="col">Chance</th><th scope="col">Unternehmen</th><th scope="col">Phase</th><th scope="col" class="num">Wert</th><th scope="col" class="num hide-sm">Wahrsch.</th><th scope="col" class="hide-sm">Entscheidung</th><th scope="col" class="hide-sm">Verantwortlich</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><a class="row-link" href="<?= e($c->t('/opportunities/' . $r['id'])) ?>"><?= e($r['title']) ?></a><?php if ($r['kind'] === 'lost' && $r['lost_reason']): ?><div class="muted small">Grund: <?= e($r['lost_reason']) ?></div><?php endif ?></td>
      <td><?= e($r['company_name'] ?? '–') ?></td>
      <td><span class="badge <?= $r['kind'] === 'won' ? 'badge-success' : ($r['kind'] === 'lost' ? 'badge-danger' : 'badge-accent') ?>"><?= e($r['stage_name']) ?></span></td>
      <td class="num"><?= e(fmt_money((int)$r['amount_cents'], $r['currency'])) ?></td>
      <td class="num hide-sm"><?= (int)$r['probability'] ?> %</td>
      <td class="hide-sm"><?= e(fmt_date($r['expected_close_date'])) ?: '–' ?></td>
      <td class="hide-sm"><?= e($r['owner_name'] ?? 'nicht zugewiesen') ?></td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table></div>
<?php endif ?>
