<?php
use App\Marketing\Campaigns;
$tabs = ['current' => 'Laufend & geplant', 'completed' => 'Abgeschlossen', 'all' => 'Alle'];
$badge = ['planned' => '', 'active' => 'badge-success', 'paused' => 'badge-warning', 'completed' => 'badge-accent', 'cancelled' => 'badge-danger'];
$actions = $c->authz()->has('campaign.create') ? '<a class="btn btn-primary" href="' . e($c->t('/campaigns/new')) . '">Neue Kampagne</a>' : '';
?>
<?= $view->partial('partials/page-header', ['title' => 'Kampagnen', 'sub' => 'Von der Zielgruppe über den Ablauf bis zum gewonnenen Auftrag.', 'actions' => $actions]) ?>
<div class="filters"><nav class="segmented" aria-label="Status"><?php foreach ($tabs as $k => $l): ?><a href="?status=<?= e($k) ?>"<?= $status === $k ? ' aria-current="true"' : '' ?>><?= e($l) ?></a><?php endforeach ?></nav></div>
<?php if (!$rows): ?>
  <div class="card"><?= $view->partial('partials/empty', ['heading' => 'Noch keine Kampagnen', 'text' => 'Legen Sie eine Kampagne an, wählen Sie eine Zielgruppe und gestalten Sie den Ablauf.', 'href' => $c->authz()->has('campaign.create') ? $c->t('/campaigns/new') : null, 'label' => 'Neue Kampagne']) ?></div>
<?php else: ?>
<div class="table-wrap"><table class="data">
  <thead><tr><th scope="col">Kampagne</th><th scope="col">Status</th><th scope="col" class="num">Teilnehmer</th><th scope="col" class="num hide-sm">Reaktion</th><th scope="col" class="num hide-sm">Leads</th><th scope="col" class="num">Gewonnen</th><th scope="col" class="num hide-sm">ROI</th></tr></thead>
  <tbody><?php foreach ($rows as $r): $s = $r['stats']; ?>
    <tr>
      <td><a class="row-link" href="<?= e($c->t('/campaigns/' . $r['id'])) ?>"><?= e($r['name']) ?></a><div class="muted small"><?= e(Campaigns::TYPES[$r['type']] ?? $r['type']) ?><?= $r['start_date'] ? ' · ab ' . e(fmt_date($r['start_date'])) : '' ?><?= $r['owner_name'] ? ' · ' . e($r['owner_name']) : '' ?></div></td>
      <td><span class="badge <?= $badge[$r['status']] ?? '' ?>"><?= e(Campaigns::STATUS[$r['status']]) ?></span></td>
      <td class="num"><?= (int)$s['members'] ?></td>
      <td class="num hide-sm"><?= e(fmt_pct($s['response_rate'])) ?></td>
      <td class="num hide-sm"><?= (int)$s['leads'] ?></td>
      <td class="num"><?= e(fmt_money($s['won_cents'], $r['currency'])) ?></td>
      <td class="num hide-sm"><?= e(fmt_pct($s['roi'])) ?></td>
    </tr>
  <?php endforeach ?></tbody>
</table></div>
<?php endif ?>
