<?php
$a = $c->authz();
$actions = $a->has('lead.create') ? '<a class="btn btn-primary" href="' . e($c->t('/leads/new')) . '">Lead erfassen</a>' : '';
$taskList = function (array $rows, bool $showDone = true) use ($c): string {
    if (!$rows) {
        return '<p class="muted">Keine Einträge.</p>';
    }
    $h = '<ul class="task-list">';
    foreach ($rows as $r) {
        $ref = $r['project_title'] ? ['/projects/' . $r['project_id'], $r['project_title']] : ($r['opp_title'] ? ['/opportunities/' . $r['opportunity_id'], $r['opp_title']]
            : ($r['lead_title'] ? ['/leads/' . $r['lead_id'], $r['lead_title']] : ($r['company_name'] ? ['/companies/' . $r['company_id'], $r['company_name']] : null)));
        $over = $r['due_at'] && $r['due_at'] < utc_now();
        $h .= '<li><div>';
        $h .= '<div><strong>' . e($r['subject']) . '</strong></div><div class="meta">';
        $h .= $r['due_at'] ? '<span class="' . ($over ? 'overdue' : '') . '">' . ($over ? 'überfällig · ' : '') . e(fmt_dt($r['due_at'], $c->tz())) . '</span>' : 'ohne Fälligkeit';
        if ($ref) {
            $h .= ' · <a href="' . e($c->t($ref[0])) . '">' . e($ref[1]) . '</a>';
        }
        $h .= '</div></div>';
        if ($showDone && $c->authz()->scope('activity', 'update') > 0) {
            $h .= '<form method="post" action="' . e($c->t('/activities/' . $r['id'] . '/done')) . '">' . $c->csrf()
                . '<input type="hidden" name="back" value="' . e($c->t()) . '"><button class="btn btn-sm" type="submit">Erledigt<span class="visually-hidden">: ' . e($r['subject']) . '</span></button></form>';
        }
        $h .= '</li>';
    }
    return $h . '</ul>';
};
?>
<?= $view->partial('partials/page-header', ['title' => 'Guten Tag' . ($c->user['name'] ? ', ' . $c->user['name'] : ''), 'sub' => e($c->tenant['name']), 'actions' => $actions]) ?>
<div class="grid grid-3">
  <section class="card" aria-labelledby="h-over"><h2 id="h-over">Überfällig <span class="badge<?= $tasks['overdue'] ? ' badge-danger' : '' ?>"><?= count($tasks['overdue']) ?></span></h2><?= $taskList($tasks['overdue']) ?></section>
  <section class="card" aria-labelledby="h-today"><h2 id="h-today">Heute <span class="badge"><?= count($tasks['today']) ?></span></h2><?= $taskList($tasks['today']) ?></section>
  <section class="card" aria-labelledby="h-next"><h2 id="h-next">Nächste 7 Tage</h2><?= $taskList($tasks['upcoming']) ?></section>
</div>
<div class="grid grid-2">
  <section class="card" aria-labelledby="h-stale">
    <h2 id="h-stale">Chancen ohne nächsten Schritt</h2>
    <?php if (!$stale): ?><p class="muted">Alle offenen Chancen haben einen geplanten nächsten Schritt.</p><?php else: ?>
    <ul class="task-list">
      <?php foreach ($stale as $o): ?>
        <li><div><a href="<?= e($c->t('/opportunities/' . $o['id'])) ?>"><strong><?= e($o['title']) ?></strong></a>
          <div class="meta"><?= e($o['company_name'] ?? '–') ?> · <?= e($o['stage_name']) ?> · <?= e(fmt_money((int)$o['amount_cents'], $o['currency'])) ?></div></div></li>
      <?php endforeach ?>
    </ul>
    <?php endif ?>
  </section>
  <section class="card" aria-labelledby="h-misc">
    <h2 id="h-misc">Arbeitsvorrat</h2>
    <div class="kpis">
      <div class="kpi"><div class="value"><?= (int)$newLeads ?></div><div class="label"><a href="<?= e($c->t('/leads?status=new')) ?>">neue Leads</a></div></div>
      <?php if ($myCases !== null): ?><div class="kpi"><div class="value"><?= (int)$myCases ?></div><div class="label"><a href="<?= e($c->t('/cases?view=mine')) ?>">meine offenen Tickets</a></div></div>
      <div class="kpi"><div class="value<?= $breached ? ' overdue' : '' ?>"><?= (int)$breached ?></div><div class="label"><a href="<?= e($c->t('/cases?view=breached')) ?>">SLA verletzt</a></div></div><?php endif ?>
      <?php if ($activeCampaigns !== null): ?><div class="kpi"><div class="value"><?= (int)$activeCampaigns ?></div><div class="label"><a href="<?= e($c->t('/campaigns')) ?>">aktive Kampagnen</a></div></div><?php endif ?>
      <?php if ($renewals !== null): ?><div class="kpi"><div class="value"><?= (int)$renewals ?></div><div class="label"><a href="<?= e($c->t('/contracts?view=renewal')) ?>">Verlängerungen in 90 Tagen</a></div></div><?php endif ?>
      <?php if ($a->scope('activity', 'assign') > 0): ?><div class="kpi"><div class="value"><?= count($tasks['unassigned']) ?></div><div class="label"><a href="<?= e($c->t('/tasks?view=unassigned')) ?>">nicht zugewiesene Aufgaben</a></div></div><?php endif ?>
    </div>
    <?php if ($ending): ?><h3 class="muted small">Projekte enden bald – ohne geplante Wiedervorlage</h3>
      <ul class="task-list"><?php foreach ($ending as $p): ?><li><div><a href="<?= e($c->t('/projects/' . $p['id'])) ?>"><strong><?= e($p['title']) ?></strong></a><div class="meta">Ende <?= e(fmt_date($p['end_date'])) ?><?= $p['company_name'] ? ' · ' . e($p['company_name']) : '' ?></div></div></li><?php endforeach ?></ul>
    <?php endif ?>
    <?php if ($tasks['unassigned']): ?><h3 class="muted small">Nicht zugewiesen</h3><?= $taskList(array_slice($tasks['unassigned'], 0, 5)) ?><?php endif ?>
  </section>
</div>
