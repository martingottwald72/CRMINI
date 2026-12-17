<?php
use App\Crm\LeadController;
$actions = $c->authz()->has('lead.create') ? '<a class="btn btn-primary" href="' . e($c->t('/leads/new')) . '">Lead erfassen</a>' : '';
$tabs = ['open' => 'Offen', 'new' => 'Neu', 'qualified' => 'Qualifiziert', 'converted' => 'Überführt', 'disqualified' => 'Disqualifiziert', 'all' => 'Alle'];
$badge = ['new' => 'badge-accent', 'contacted' => '', 'qualified' => 'badge-success', 'disqualified' => 'badge-danger', 'converted' => 'badge-success'];
$actions .= $c->authz()->has('lead.export') ? '<a class="btn" href="' . e($c->t('/export/leads')) . '">CSV-Export</a>' : ''; ?>
<?= $view->partial('partials/page-header', ['title' => 'Leads', 'actions' => $actions]) ?>
<div class="filters">
  <nav class="segmented" aria-label="Status">
    <?php foreach ($tabs as $k => $label): ?><a href="?status=<?= e($k) ?><?= $mine ? '&mine=1' : '' ?>"<?= $status === $k ? ' aria-current="true"' : '' ?>><?= e($label) ?></a><?php endforeach ?>
  </nav>
  <form method="get" class="filters" role="search">
    <input type="hidden" name="status" value="<?= e($status) ?>">
    <label class="visually-hidden" for="q">Leads durchsuchen</label>
    <input id="q" type="search" name="q" value="<?= e($q) ?>" placeholder="Bezeichnung, Unternehmen, Kontakt">
    <label class="checks"><span><input type="checkbox" name="mine" value="1"<?= $mine ? ' checked' : '' ?>> nur meine</span></label>
    <button class="btn" type="submit">Filtern</button>
  </form>
</div>
<?php if (!$rows): ?>
  <div class="card"><?= $view->partial('partials/empty', ['heading' => 'Keine Leads gefunden', 'text' => $q !== '' ? 'Passen Sie Suche oder Filter an.' : 'Erfassen Sie Ihren ersten Lead – das dauert weniger als eine Minute.',
      'href' => $c->authz()->has('lead.create') ? $c->t('/leads/new') : null, 'label' => 'Lead erfassen']) ?></div>
<?php else: ?>
<div class="table-wrap">
<table class="data">
  <caption class="visually-hidden">Leads, <?= count($rows) ?> Einträge</caption>
  <thead><tr><th scope="col">Lead</th><th scope="col">Unternehmen</th><th scope="col">Status</th><th scope="col" class="hide-sm">Verantwortlich</th><th scope="col">Nächste Aktion</th><th scope="col">Fällig</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): $over = $r['next_action_at'] && $r['next_action_at'] < utc_now() && in_array($r['status'], ['new', 'contacted', 'qualified'], true); ?>
    <tr>
      <td><a class="row-link" href="<?= e($c->t('/leads/' . $r['id'])) ?>"><?= e($r['title']) ?></a><?php if ($r['priority'] === 'high'): ?> <span class="badge badge-warning">hoch</span><?php endif ?><div class="muted small"><?= e($r['contact_name']) ?></div></td>
      <td><?= e($r['company_name']) ?></td>
      <td><span class="badge <?= $badge[$r['status']] ?? '' ?>"><?= e(LeadController::STATUS[$r['status']]) ?></span></td>
      <td class="hide-sm"><?= e($r['owner_name'] ?? 'nicht zugewiesen') ?></td>
      <td><?= e($r['next_action'] ?? '–') ?></td>
      <td class="<?= $over ? 'overdue' : '' ?>"><?= $r['next_action_at'] ? e(fmt_dt($r['next_action_at'], $c->tz())) . ($over ? '<span class="visually-hidden"> (überfällig)</span>' : '') : '–' ?></td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table>
</div>
<?php endif ?>
