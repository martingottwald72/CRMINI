<?php
$a = $c->authz();
$actions = ($canEdit ? '<a class="btn" href="' . e($c->t('/companies/' . $row['id'] . '/edit')) . '">Bearbeiten</a>' : '')
    . ($a->has('contact.create') ? '<a class="btn" href="' . e($c->t('/contacts/new?company_id=' . $row['id'])) . '">Kontakt hinzufügen</a>' : '')
    . ($a->has('opportunity.create') ? '<a class="btn btn-primary" href="' . e($c->t('/opportunities/new?company_id=' . $row['id'])) . '">Chance anlegen</a>' : '');
?>
<?= $view->partial('partials/page-header', ['title' => $row['name'], 'crumb' => [$c->t('/companies'), 'Unternehmen'], 'sub' => e(implode(' · ', array_filter([$row['industry'], $row['city']]))), 'actions' => $actions]) ?>
<div class="detail">
  <div>
    <section class="card" aria-labelledby="h-opps">
      <h2 id="h-opps">Verkaufschancen</h2>
      <?php if (!$opps): ?><p class="muted">Keine Chancen.</p><?php else: ?>
      <ul class="task-list"><?php foreach ($opps as $o): ?>
        <li><div><a href="<?= e($c->t('/opportunities/' . $o['id'])) ?>"><strong><?= e($o['title']) ?></strong></a>
          <div class="meta"><span class="badge <?= $o['kind'] === 'won' ? 'badge-success' : ($o['kind'] === 'lost' ? 'badge-danger' : 'badge-accent') ?>"><?= e($o['stage_name']) ?></span> <?= e(fmt_money((int)$o['amount_cents'], $o['currency'])) ?></div></div></li>
      <?php endforeach ?></ul>
      <?php endif ?>
    </section>
    <section class="card" aria-labelledby="h-business">
      <h2 id="h-business">Geschäft mit diesem Kunden</h2>
      <div class="kpis small">
        <div class="kpi"><div class="value"><?= e(fmt_money($business['value']['clv'])) ?></div><div class="label">Kundenwert bisher</div></div>
        <div class="kpi"><div class="value"><?= e(fmt_money($business['value']['won'])) ?></div><div class="label">gewonnene Chancen</div></div>
        <div class="kpi"><div class="value"><?= e(fmt_money($business['value']['contract'])) ?></div><div class="label">Vertragsumsatz bisher</div></div>
        <div class="kpi"><div class="value"><?= e(fmt_money($business['value']['mrr'])) ?></div><div class="label">MRR aktiv</div></div>
      </div>
      <?php foreach (['quote' => ['Angebote', '/quotes/', \App\Crm\QuoteController::STATUS], 'order' => ['Aufträge', '/orders/', \App\Crm\OrderController::STATUS], 'project' => ['Projekte', '/projects/', \App\Crm\ProjectController::STATUS]] as $k => [$label, $path, $st]): ?>
        <h3 class="small muted"><?= e($label) ?></h3>
        <?php if (!$business[$k]): ?><p class="muted small">Keine.</p><?php else: ?>
        <ul class="plain small"><?php foreach ($business[$k] as $b): ?>
          <li><a href="<?= e($c->t($path . $b['id'])) ?>"><?= e(trim(($b['number'] ?? '') . ' ' . $b['title'])) ?></a> · <?= e($st[$b['status']] ?? $b['status']) ?><?= isset($b['amount_cents']) && $b['amount_cents'] !== null ? ' · ' . e(fmt_money((int)$b['amount_cents'], $b['currency'] ?? 'EUR')) : '' ?></li>
        <?php endforeach ?></ul>
        <?php endif ?>
      <?php endforeach ?>
    </section>
    <?= $view->partial('partials/timeline', compact('c', 'timeline', 'refs', 'members')) ?>
  </div>
  <aside>
    <section class="card" aria-labelledby="h-props">
      <h2 id="h-props">Angaben</h2>
      <dl class="props">
        <?php if ($parent): ?><dt>Gehört zu</dt><dd><a href="<?= e($c->t('/companies/' . $parent['id'])) ?>"><?= e($parent['name']) ?></a></dd><?php endif ?>
        <?php if ($subsidiaries): ?><dt>Tochtergesellschaften</dt><dd><?= implode(', ', array_map(fn($x) => '<a href="' . e($c->t('/companies/' . $x['id'])) . '">' . e($x['name']) . '</a>', $subsidiaries)) ?></dd><?php endif ?>
        <dt>Website</dt><dd><?= $row['website'] && preg_match('#^https?://#i', (string)$row['website']) ? '<a href="' . e($row['website']) . '" rel="noopener noreferrer" target="_blank">' . e(preg_replace('#^https?://#', '', $row['website'])) . '</a>' : e($row['website'] ?: '–') ?></dd>
        <?php $addr = trim(implode("\n", array_filter([$row['street'] ?? '', trim(($row['postal_code'] ?? '') . ' ' . ($row['city'] ?? '')), ($row['country_code'] ?? '') && $row['country_code'] !== 'DE' ? $row['country_code'] : '']))); ?>
        <dt>Rechnungsanschrift</dt><dd><?= $addr !== '' ? nl2br(e($addr)) : '<span class="muted">fehlt</span>' ?></dd>
        <?php if (!empty($row['vat_id'])): ?><dt>USt-IdNr.</dt><dd><?= e($row['vat_id']) ?></dd><?php endif ?>
        <dt>E-Rechnung</dt><dd><?= e(\App\Billing\Invoices::FORMATS[$row['einvoice_format'] ?? ''] ?? 'Mandantenstandard') ?><?= !empty($row['invoice_email']) ? '<br>an ' . e($row['invoice_email']) : '' ?><?= !empty($row['buyer_reference']) ? '<br>Referenz/Leitweg-ID ' . e($row['buyer_reference']) : '' ?></dd>
        <?php $pterm = \App\Sales\PaymentTerms::forCompany($c->db(), $c->tenantId(), (int)$row['id']); ?>
        <dt>Zahlungsbedingung</dt><dd><?= $pterm ? e($pterm['name']) . (empty($row['payment_term_id']) ? ' <span class="muted small">(Standard)</span>' : '') . '<br><span class="small">' . e(\App\Sales\PaymentTerms::text($pterm)) . '</span>' : '<span class="muted">Standard (Zahlungsziel aus „Rechnungen einrichten“)</span>' ?></dd>
        <dt>Verantwortlich</dt><dd><?= e($owner ?? 'nicht zugewiesen') ?></dd>
        <dt>Angelegt</dt><dd><?= e(fmt_dt($row['created_at'], $c->tz(), 'd.m.Y')) ?></dd>
      </dl>
      <?php if ($row['notes']): ?><p class="body"><?= nl2br(e($row['notes'])) ?></p><?php endif ?>
    </section>
    <section class="card" aria-labelledby="h-contacts">
      <h2 id="h-contacts">Kontakte</h2>
      <?php if (!$contacts): ?><p class="muted">Noch keine Kontakte.</p><?php else: ?>
      <ul class="task-list"><?php foreach ($contacts as $k): ?>
        <li><div><a href="<?= e($c->t('/contacts/' . $k['id'])) ?>"><?= e(trim($k['first_name'] . ' ' . $k['last_name'])) ?></a><div class="meta"><?= e(implode(' · ', array_filter([$k['position'] ?? '', \App\Crm\ContactController::ROLES[$k['contact_role'] ?? ''] ?? '']))) ?></div></div></li>
      <?php endforeach ?></ul>
      <?php endif ?>
    </section>
    <section class="card"><?= $view->partial('partials/customer360', ['c' => $c, 'kind' => 'company', 'row' => $row, 'canEdit' => $canEdit]) ?></section>
<?= $view->partial('partials/custom-fields', ['c' => $c, 'resource' => 'company', 'row' => $row]) ?>
<?= $view->partial('partials/attachments', ['c' => $c, 'resource' => 'company', 'id' => (int)$row['id'], 'row' => $row]) ?>
  </aside>
</div>
