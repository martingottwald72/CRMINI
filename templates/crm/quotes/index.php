<?php
use App\Crm\QuoteController;
$tabs = ['open' => 'Offen', 'accepted' => 'Angenommen', 'rejected' => 'Abgelehnt', 'all' => 'Alle'];
$badge = ['draft' => '', 'sent' => 'badge-accent', 'accepted' => 'badge-success', 'rejected' => 'badge-danger'];
?>
<?= $view->partial('partials/page-header', ['title' => 'Angebote', 'sub' => 'Angebote entstehen auf der Seite einer Verkaufschance.', 'actions' => ($c->authz()->has('quote.export') ? '<a class="btn" href="' . e($c->t('/export/quotes')) . '">CSV-Export</a>' : '')]) ?>
<div class="filters"><nav class="segmented" aria-label="Status"><?php foreach ($tabs as $k => $l): ?><a href="?status=<?= e($k) ?>"<?= $status === $k ? ' aria-current="true"' : '' ?>><?= e($l) ?></a><?php endforeach ?></nav></div>
<?php if (!$rows): ?>
  <div class="card"><?= $view->partial('partials/empty', ['heading' => 'Keine Angebote', 'text' => 'Öffnen Sie eine Verkaufschance und wählen Sie „Angebot erstellen“.', 'href' => $c->t('/opportunities'), 'label' => 'Zu den Verkaufschancen']) ?></div>
<?php else: ?>
<div class="table-wrap"><table class="data">
  <thead><tr><th scope="col">Nummer</th><th scope="col">Angebot</th><th scope="col" class="hide-sm">Unternehmen</th><th scope="col">Status</th><th scope="col" class="num">Betrag</th><th scope="col" class="hide-sm">Gültig bis</th></tr></thead>
  <tbody><?php foreach ($rows as $r): $expired = $r['valid_until'] && $r['valid_until'] < gmdate('Y-m-d') && in_array($r['status'], ['draft', 'sent'], true); ?>
    <tr>
      <td><a class="row-link" href="<?= e($c->t('/quotes/' . $r['id'])) ?>"><?= e($r['number']) ?></a></td>
      <td><?= e($r['title']) ?><div class="muted small">Version <?= (int)$r['current_version'] ?> · <?= e($r['opp_title']) ?></div></td>
      <td class="hide-sm"><?= e($r['company_name'] ?? '–') ?></td>
      <td><span class="badge <?= $badge[$r['status']] ?>"><?= e(QuoteController::STATUS[$r['status']]) ?></span></td>
      <td class="num"><?= e(fmt_money((int)$r['amount_cents'], $r['currency'])) ?></td>
      <td class="hide-sm<?= $expired ? ' overdue' : '' ?>"><?= e(fmt_date($r['valid_until'])) ?: '–' ?><?= $expired ? ' (abgelaufen)' : '' ?></td>
    </tr>
  <?php endforeach ?></tbody>
</table></div>
<?php endif ?>
