<?php
use App\Crm\OrderController;
use App\Crm\ProjectController;
$labels = ['in_progress' => 'Durchführung starten', 'completed' => 'Auftrag abschließen', 'cancelled' => 'Stornieren'];
$actions = '';
if ($canEdit) {
    foreach (OrderController::TRANSITIONS[$o['status']] as $to) {
        $actions .= '<form method="post" action="' . e($c->t('/orders/' . $o['id'] . '/status')) . '"' . ($to === 'cancelled' ? ' data-confirm="Auftrag wirklich stornieren?"' : '') . '>' . $c->csrf()
            . '<input type="hidden" name="status" value="' . e($to) . '"><button class="btn' . ($to === 'cancelled' ? ' btn-danger' : '') . '" type="submit">' . e($labels[$to]) . '</button></form>';
    }
}
if ($c->authz()->has('contract.create')) {
    $actions .= '<a class="btn" href="' . e($c->t('/contracts/new?order_id=' . $o['id'])) . '">Vertrag anlegen</a>';
}
?>
<?= $view->partial('partials/page-header', ['title' => $o['number'] . ' · ' . $o['title'], 'crumb' => [$c->t('/orders'), 'Aufträge'],
    'sub' => '<span class="badge">' . e(OrderController::STATUS[$o['status']]) . '</span>' . ($company ? ' ' . e($company) : ''), 'actions' => $actions]) ?>
<div class="grid grid-2">
  <section class="card" aria-labelledby="h-o">
    <h2 id="h-o">Auftrag</h2>
    <dl class="props">
      <dt>Betrag netto</dt><dd><?= e(fmt_money((int)$o['amount_cents'], $o['currency'])) ?></dd>
      <dt>Erteilt am</dt><dd><?= e(fmt_dt($o['ordered_at'], $c->tz())) ?></dd>
      <dt>Verkaufschance</dt><dd><a href="<?= e($c->t('/opportunities/' . $o['opportunity_id'])) ?>">öffnen</a></dd>
      <dt>Grundlage</dt><dd><?= $quote ? '<a href="' . e($c->t('/quotes/' . $quote['id'])) . '">Angebot ' . e($quote['number']) . '</a>, Version ' . (int)$quote['version_no'] : 'Wert der Verkaufschance (kein angenommenes Angebot)' ?></dd>
    </dl>
  </section>
  <section class="card" aria-labelledby="h-p">
    <h2 id="h-p">Beratungsprojekt</h2>
    <?php if ($project): ?>
      <p><a href="<?= e($c->t('/projects/' . $project['id'])) ?>"><strong><?= e($project['title']) ?></strong></a> <span class="badge"><?= e(ProjectController::STATUS[$project['status']]) ?></span></p>
    <?php else: ?><p class="muted">Kein Projekt verknüpft.</p><?php endif ?>
  </section>
</div>
<?php if ($invoices !== null): ?>
<section class="card" aria-labelledby="h-inv">
  <h2 id="h-inv">Rechnungen</h2>
  <?php if (!$invoices): ?><p class="muted">Noch keine Rechnung zu diesem Auftrag.</p><?php else: ?>
  <ul class="plain"><?php foreach ($invoices as $r): ?>
    <li><a href="<?= e($c->t('/invoices/' . $r['id'])) ?>"><?= e(\App\Billing\Invoices::label($r) . ' ' . ($r['number'] ?: '(Entwurf)')) ?></a> · <?= e(\App\Billing\Invoices::statusLabel($r)) ?> · <?= e(fmt_money((int)$r['gross_cents'], $r['currency'])) ?> brutto</li>
  <?php endforeach ?></ul>
  <p class="muted small">Berechnet: <?= e(fmt_money($invoicedNet, $o['currency'])) ?> von <?= e(fmt_money((int)$o['amount_cents'], $o['currency'])) ?> netto.</p>
  <?php endif ?>
  <?php if ($canInvoice && $o['status'] !== 'cancelled'): ?>
  <form method="post" action="<?= e($c->t('/orders/' . $o['id'] . '/invoices')) ?>"><?= $c->csrf() ?><button class="btn btn-primary" type="submit"><?= $invoices ? 'Weitere Rechnung erstellen' : 'Rechnung erstellen' ?></button></form>
  <?php endif ?>
</section>
<?php endif ?>
<?= $view->partial('partials/attachments', ['c' => $c, 'resource' => 'order', 'id' => (int)$o['id'], 'row' => $o]) ?>
