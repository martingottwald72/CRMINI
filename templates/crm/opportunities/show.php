<?php
$actions = $canEdit ? '<a class="btn" href="' . e($c->t('/opportunities/' . $row['id'] . '/edit')) . '">Bearbeiten</a>' : '';
$badge = $stage['kind'] === 'won' ? 'badge-success' : ($stage['kind'] === 'lost' ? 'badge-danger' : 'badge-accent');
?>
<?= $view->partial('partials/page-header', ['title' => $row['title'], 'crumb' => [$c->t('/opportunities'), 'Verkaufschancen'],
    'sub' => '<span class="badge ' . $badge . '">' . e($stage['name']) . '</span> ' . ($company ? e($company['name']) : ''), 'actions' => $actions]) ?>
<div class="detail">
  <div>
    <section class="card" aria-labelledby="phase-h" id="phase">
      <h2 id="phase-h">Phase &amp; nächster Schritt</h2>
      <div class="kpis">
        <div class="kpi"><div class="value"><?= e(fmt_money((int)$row['amount_cents'], $row['currency'])) ?></div><div class="label">Wert</div></div>
        <div class="kpi"><div class="value"><?= (int)$row['probability'] ?> %</div><div class="label">Wahrscheinlichkeit</div></div>
        <div class="kpi"><div class="value"><?= e(fmt_date($row['expected_close_date'])) ?: '–' ?></div><div class="label">Erwartete Entscheidung</div></div>
      </div>
      <p>
        <?php if ($row['next_action']): $over = $row['next_action_at'] && $row['next_action_at'] < utc_now(); ?>
          Nächster Schritt: <strong><?= e($row['next_action']) ?></strong><?php if ($row['next_action_at']): ?> · <span class="<?= $over ? 'overdue' : 'muted' ?>"><?= $over ? 'überfällig seit ' : '' ?><?= e(fmt_dt($row['next_action_at'], $c->tz())) ?></span><?php endif ?>
        <?php elseif ($stage['kind'] === 'open'): ?><span class="overdue">Kein nächster Schritt geplant.</span><?php endif ?>
      </p>
      <?php if ($row['lost_reason']): ?><p>Verlustgrund: <?= e($row['lost_reason']) ?></p><?php endif ?>
      <?php if ($canEdit): ?>
      <form method="post" action="<?= e($c->t('/opportunities/' . $row['id'] . '/stage')) ?>" class="form">
        <?= $c->csrf() ?><input type="hidden" name="version" value="<?= (int)$row['version'] ?>">
        <div class="form-row">
          <div class="field"><label for="stage_id">Phase ändern</label>
            <select id="stage_id" name="stage_id"><?php foreach ($stages as $s): ?><option value="<?= (int)$s['id'] ?>"<?= (int)$s['id'] === (int)$row['stage_id'] ? ' selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach ?></select></div>
          <div class="field"><label for="lost_reason">Verlustgrund (nur bei „Verloren“)</label><input id="lost_reason" type="text" name="lost_reason" value="<?= e($row['lost_reason'] ?? '') ?>" list="lost-reasons">
            <datalist id="lost-reasons"><option value="Preis"><option value="Kein Budget"><option value="Wettbewerber"><option value="Kein Bedarf mehr"><option value="Zeitpunkt"></datalist></div>
        </div>
        <div class="form-actions"><button class="btn btn-sm" type="submit">Phase übernehmen</button></div>
      </form>
      <?php endif ?>
    </section>
    <?= $view->partial('partials/timeline', compact('c', 'timeline', 'refs', 'members')) ?>
  </div>
  <aside class="card" aria-labelledby="props">
    <h2 id="props">Verknüpfungen</h2>
    <dl class="props">
      <dt>Unternehmen</dt><dd><?= $company ? '<a href="' . e($c->t('/companies/' . $company['id'])) . '">' . e($company['name']) . '</a>' : '–' ?></dd>
      <dt>Kontakt</dt><dd><?= $contact ? '<a href="' . e($c->t('/contacts/' . $contact['id'])) . '">' . e(trim($contact['first_name'] . ' ' . $contact['last_name'])) . '</a>' : '–' ?></dd>
      <dt>Herkunft</dt><dd><?= $row['lead_id'] ? '<a href="' . e($c->t('/leads/' . $row['lead_id'])) . '">Lead öffnen</a>' : ($row['source_project_id'] ? '<a href="' . e($c->t('/projects/' . $row['source_project_id'])) . '">Folgechance aus Projekt</a>' : 'direkt angelegt') ?></dd>
      <dt>Verantwortlich</dt><dd><?= e($owner ?? 'nicht zugewiesen') ?></dd>
      <dt>Gewonnen am</dt><dd><?= e(fmt_dt($row['won_at'], $c->tz(), 'd.m.Y')) ?: '–' ?></dd>
    </dl>
  </aside>
</div>
<?= $view->partial('partials/custom-fields', ['c' => $c, 'resource' => 'opportunity', 'row' => $row]) ?>
<?= $view->partial('partials/attachments', ['c' => $c, 'resource' => 'opportunity', 'id' => (int)$row['id'], 'row' => $row]) ?>
<div class="detail">
  <section class="card" aria-labelledby="h-quotes">
    <h2 id="h-quotes">Angebote</h2>
    <?php if (!$quotes): ?><p class="muted">Noch kein Angebot.</p><?php else: ?>
    <ul class="task-list"><?php foreach ($quotes as $q): ?>
      <li><div class="grow"><a href="<?= e($c->t('/quotes/' . $q['id'])) ?>"><strong><?= e($q['number']) ?></strong> <?= e($q['title']) ?></a>
        <div class="meta"><?= e(\App\Crm\QuoteController::STATUS[$q['status']]) ?> · Version <?= (int)$q['current_version'] ?> · <?= e(fmt_money((int)$q['amount_cents'], $q['currency'])) ?></div></div></li>
    <?php endforeach ?></ul>
    <?php endif ?>
    <?php if ($stage['kind'] === 'open' && $c->authz()->has('quote.create')): ?>
      <a class="btn btn-sm" href="<?= e($c->t('/quotes/new?opportunity_id=' . $row['id'])) ?>">Angebot erstellen</a>
    <?php endif ?>
  </section>
  <section class="card" aria-labelledby="h-order">
    <h2 id="h-order">Auftrag &amp; Projekt</h2>
    <?php if ($order): ?>
      <p><a href="<?= e($c->t('/orders/' . $order['id'])) ?>">Auftrag <?= e($order['number']) ?></a><?php if ($order['project_id']): ?> · <a href="<?= e($c->t('/projects/' . $order['project_id'])) ?>">Beratungsprojekt öffnen</a><?php endif ?></p>
    <?php elseif ($hasOrder): ?>
      <p class="muted">Zu dieser Chance besteht ein Auftrag, den Sie nicht einsehen dürfen.</p>
    <?php elseif ($stage['kind'] === 'won' && $c->authz()->has('order.create') && $c->authz()->has('project.create')): ?>
      <p class="muted">Die Chance ist gewonnen. Legen Sie Auftrag und Beratungsprojekt an – Übergabeaufgaben werden automatisch geplant.</p>
      <form method="post" action="<?= e($c->t('/opportunities/' . $row['id'] . '/order')) ?>"><?= $c->csrf() ?><button class="btn btn-primary" type="submit">Auftrag &amp; Projekt anlegen</button></form>
    <?php else: ?>
      <p class="muted">Ein Auftrag entsteht, sobald die Chance gewonnen ist.</p>
    <?php endif ?>
  </section>
</div>
