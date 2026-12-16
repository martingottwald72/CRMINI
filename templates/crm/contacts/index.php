<?php $actions = $c->authz()->has('contact.create') ? '<a class="btn btn-primary" href="' . e($c->t('/contacts/new')) . '">Kontakt anlegen</a>' : ''; $actions .= $c->authz()->has('contact.export') ? '<a class="btn" href="' . e($c->t('/export/contacts')) . '">CSV-Export</a>' : ''; ?>
<?= $view->partial('partials/page-header', ['title' => 'Kontakte', 'actions' => $actions]) ?>
<form method="get" class="filters" role="search">
  <label class="visually-hidden" for="q">Kontakte durchsuchen</label>
  <input id="q" type="search" name="q" value="<?= e($q) ?>" placeholder="Name oder E-Mail">
  <button class="btn" type="submit">Suchen</button>
</form>
<?php if (!$rows): ?>
  <div class="card"><?= $view->partial('partials/empty', ['heading' => 'Keine Kontakte', 'text' => $q !== '' ? 'Keine Treffer für Ihre Suche.' : 'Legen Sie Ansprechpersonen zu Ihren Unternehmen an.', 'href' => $c->authz()->has('contact.create') ? $c->t('/contacts/new') : null, 'label' => 'Kontakt anlegen']) ?></div>
<?php else: ?>
<div class="table-wrap"><table class="data">
  <thead><tr><th scope="col">Name</th><th scope="col">Unternehmen</th><th scope="col" class="hide-sm">Position</th><th scope="col">E-Mail</th><th scope="col" class="hide-sm">Telefon</th></tr></thead>
  <tbody><?php foreach ($rows as $r): ?>
    <tr><td><a class="row-link" href="<?= e($c->t('/contacts/' . $r['id'])) ?>"><?= e(trim($r['last_name'] . ', ' . $r['first_name'], ', ')) ?></a></td>
      <td><?= $r['company_id'] && $r['company_name'] ? '<a href="' . e($c->t('/companies/' . $r['company_id'])) . '">' . e($r['company_name']) . '</a>' : '–' ?></td>
      <td class="hide-sm"><?= e($r['position'] ?? '–') ?></td><td><?= e($r['email'] ?? '–') ?></td><td class="hide-sm"><?= e($r['phone'] ?? '–') ?></td></tr>
  <?php endforeach ?></tbody>
</table></div>
<?php endif ?>
