<?php use App\Sales\Contracts; use App\Service\Cases; ?>
<?= $view->partial('partials/page-header', ['title' => $x['title'], 'crumb' => [$c->t('/contracts'), 'Verträge'],
    'sub' => e($x['number']) . ' · <span class="badge">' . e(Contracts::STATUS[$x['status']]) . '</span>' . ($company ? ' · <a href="' . e($c->t('/companies/' . $x['company_id'])) . '">' . e($company) . '</a>' : ''),
    'actions' => $canEdit ? '<a class="btn" href="' . e($c->t('/contracts/' . $x['id'] . '/edit')) . '">Bearbeiten</a>' : '']) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<div class="kpis">
  <div class="kpi"><div class="value"><?= e(fmt_money((int)$x['value_cents'], $x['currency'])) ?></div><div class="label"><?= e(Contracts::INTERVAL[$x['billing_interval']]) ?></div></div>
  <div class="kpi"><div class="value"><?= e(fmt_money($mrr, $x['currency'])) ?></div><div class="label">MRR</div></div>
  <div class="kpi"><div class="value"><?= e(fmt_date($x['end_date'])) ?: '–' ?></div><div class="label">Laufzeitende<?= $x['auto_renew'] ? ' (verlängert sich um ' . (int)$x['renewal_term_months'] . ' Mon.)' : '' ?></div></div>
  <div class="kpi"><div class="value"><?= e(fmt_date($deadline)) ?: '–' ?></div><div class="label">Kündigung möglich bis</div></div>
</div>
<div class="detail"><div>
  <section class="card" aria-labelledby="h-cases"><h2 id="h-cases">Service-Tickets zu diesem Vertrag</h2>
    <?php if (!$cases): ?><p class="muted">Keine Tickets.</p><?php else: ?><ul class="plain"><?php foreach ($cases as $k): ?><li><a href="<?= e($c->t('/cases/' . $k['id'])) ?>"><?= e($k['number'] . ' ' . $k['subject']) ?></a> <span class="badge"><?= e(Cases::STATUS[$k['status']]) ?></span></li><?php endforeach ?></ul><?php endif ?>
    <?php if ($c->authz()->has('case.create')): ?><a class="btn btn-sm" href="<?= e($c->t('/cases/new?company_id=' . (int)$x['company_id'])) ?>">Ticket anlegen</a><?php endif ?>
  </section>
</div><aside>
  <section class="card" aria-labelledby="h-p"><h2 id="h-p">Angaben</h2><dl class="props small">
    <dt>Beginn</dt><dd><?= e(fmt_date($x['start_date'])) ?></dd>
    <dt>Produkt</dt><dd><?= e($product ?? '–') ?></dd>
    <dt>Auftrag</dt><dd><?= $order ? '<a href="' . e($c->t('/orders/' . $order['id'])) . '">' . e($order['number']) . '</a>' : '–' ?></dd>
    <dt>Verlängerungs-Chance</dt><dd><?= $renewal ? '<a href="' . e($c->t('/opportunities/' . $renewal['id'])) . '">' . e($renewal['title']) . '</a>' : 'wird ' . (int)\App\Support\Settings::get($c->db(), $c->tenantId(), 'renewal_lead_days') . ' Tage vor Kündigungsfrist angelegt' ?></dd>
    <?php if ($x['cancelled_at']): ?><dt>Gekündigt</dt><dd><?= e(fmt_dt($x['cancelled_at'], $c->tz(), 'd.m.Y')) ?> – <?= e($x['cancel_reason']) ?></dd><?php endif ?>
  </dl></section>
  <?php if ($canEdit && in_array($x['status'], ['active', 'draft'], true)): ?>
  <section class="card" aria-labelledby="h-k"><h2 id="h-k">Kündigung erfassen</h2>
    <form method="post" action="<?= e($c->t('/contracts/' . $x['id'] . '/cancel')) ?>" class="form"><?= $c->csrf() ?>
      <div class="field"><label for="reason">Grund <span class="req" aria-hidden="true">*</span></label><input id="reason" name="cancel_reason" required maxlength="190"></div>
      <label class="check small"><input type="checkbox" name="immediate" value="1"> sofort beenden (statt zum Laufzeitende)</label>
      <button class="btn btn-danger btn-sm" type="submit">Kündigung speichern</button>
    </form></section>
  <?php endif ?>
<?= $view->partial('partials/custom-fields', ['c' => $c, 'resource' => 'contract', 'row' => $x]) ?>
<?= $view->partial('partials/attachments', ['c' => $c, 'resource' => 'contract', 'id' => (int)$x['id'], 'row' => $x]) ?>
<?php if ($history): ?><section class="card" aria-labelledby="h-hist"><h2 id="h-hist">Vertragshistorie</h2><ul class="plain small"><?php foreach ($history as $h): $m = json_decode((string)$h['meta'], true) ?: []; ?>
  <li><?= e(fmt_dt($h['created_at'], $c->tz())) ?> · <?= e($h['actor'] ?? 'System') ?> · <?= e(['contract.updated' => 'geändert', 'contract.cancelled' => 'gekündigt', 'contract.created' => 'angelegt', 'attachment.added' => 'Datei hinzugefügt', 'attachment.removed' => 'Datei entfernt'][$h['action']] ?? $h['action']) ?>
    <?php if ($h['action'] === 'contract.updated'): ?><?= e(implode('; ', array_map(fn($k, $v) => $k . ': ' . ($v[0] ?? '–') . ' → ' . ($v[1] ?? '–'), array_keys($m), $m))) ?><?php endif ?></li>
<?php endforeach ?></ul></section><?php endif ?>
</aside></div>
