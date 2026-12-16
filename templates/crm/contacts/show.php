<?php $actions = $canEdit ? '<a class="btn" href="' . e($c->t('/contacts/' . $row['id'] . '/edit')) . '">Bearbeiten</a>' : ''; ?>
<?= $view->partial('partials/page-header', ['title' => $title, 'crumb' => [$c->t('/contacts'), 'Kontakte'],
    'sub' => e($row['position'] ?? '') . ($company ? ' · <a href="' . e($c->t('/companies/' . $company['id'])) . '">' . e($company['name']) . '</a>' : ''), 'actions' => $actions]) ?>
<div class="detail">
  <div><?= $view->partial('partials/mail-form', ['c' => $c, 'row' => $row, 'kind' => 'contact']) ?><?= $view->partial('partials/timeline', compact('c', 'timeline', 'refs', 'members')) ?></div>
  <aside class="card" aria-labelledby="h-props">
    <h2 id="h-props">Kontaktdaten</h2>
    <dl class="props">
      <dt>E-Mail</dt><dd><?= $row['email'] ? '<a href="mailto:' . e($row['email']) . '">' . e($row['email']) . '</a>' : '–' ?></dd>
      <dt>Telefon</dt><dd><?= $row['phone'] ? '<a href="tel:' . e(preg_replace('/[^0-9+]/', '', $row['phone'])) . '">' . e($row['phone']) . '</a>' : '–' ?></dd>
      <?php if ($row['contact_role'] ?? null): ?><dt>Rolle</dt><dd><?= e(\App\Crm\ContactController::ROLES[$row['contact_role']] ?? $row['contact_role']) ?></dd><?php endif ?>
      <dt>Unternehmen</dt><dd><?= $company ? '<a href="' . e($c->t('/companies/' . $company['id'])) . '">' . e($company['name']) . '</a>' : '–' ?></dd>
    </dl>
    <?= $view->partial('partials/customer360', ['c' => $c, 'kind' => 'contact', 'row' => $row, 'canEdit' => $canEdit]) ?>
  </aside>
</div>
<?= $view->partial('partials/custom-fields', ['c' => $c, 'resource' => 'contact', 'row' => $row]) ?>
<?= $view->partial('partials/attachments', ['c' => $c, 'resource' => 'contact', 'id' => (int)$row['id'], 'row' => $row]) ?>
<?= $view->partial('partials/privacy', ['c' => $c, 'kind' => 'contact', 'row' => $row]) ?>
