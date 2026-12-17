<?php
$actions = $c->authz()->has('company.create') ? '<a class="btn btn-primary" href="' . e($c->t('/companies/new')) . '">Unternehmen anlegen</a>' : '';
$sortLink = fn($key, $label) => '<a href="?sort=' . e($key) . '&q=' . e(urlencode($q)) . '"' . ($sort === $key ? ' aria-current="true"' : '') . '>' . e($label) . '</a>';
$actions .= $c->authz()->has('company.export') ? '<a class="btn" href="' . e($c->t('/export/companies')) . '">CSV-Export</a>' : ''; ?>
<?= $view->partial('partials/page-header', ['title' => 'Unternehmen', 'actions' => $actions]) ?>
<div class="filters">
  <form method="get" class="filters" role="search">
    <label class="visually-hidden" for="q">Unternehmen durchsuchen</label>
    <input id="q" type="search" name="q" value="<?= e($q) ?>" placeholder="Name oder Ort">
    <input type="hidden" name="sort" value="<?= e($sort) ?>">
    <button class="btn" type="submit">Suchen</button>
  </form>
  <nav class="segmented" aria-label="Sortierung"><?= $sortLink('name', 'Name') ?><?= $sortLink('city', 'Ort') ?><?= $sortLink('updated_at', 'Zuletzt geändert') ?></nav>
</div>
<?php if (!$rows): ?>
  <div class="card"><?= $view->partial('partials/empty', ['heading' => 'Keine Unternehmen', 'text' => $q !== '' ? 'Keine Treffer für Ihre Suche.' : 'Legen Sie Unternehmen an oder überführen Sie qualifizierte Leads.', 'href' => $c->authz()->has('company.create') ? $c->t('/companies/new') : null, 'label' => 'Unternehmen anlegen']) ?></div>
<?php else: ?>
<div class="table-wrap"><table class="data">
  <thead><tr><th scope="col">Name</th><th scope="col">Branche</th><th scope="col">Ort</th><th scope="col" class="num hide-sm">Kontakte</th><th scope="col" class="hide-sm">Verantwortlich</th></tr></thead>
  <tbody><?php foreach ($rows as $r): ?>
    <tr><td><a class="row-link" href="<?= e($c->t('/companies/' . $r['id'])) ?>"><?= e($r['name']) ?></a></td><td><?= e($r['industry'] ?? '–') ?></td><td><?= e($r['city'] ?? '–') ?></td>
      <td class="num hide-sm"><?= (int)$r['contact_count'] ?></td><td class="hide-sm"><?= e($r['owner_name'] ?? 'nicht zugewiesen') ?></td></tr>
  <?php endforeach ?></tbody>
</table></div>
<?php endif ?>
