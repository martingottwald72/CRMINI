<?= $view->partial('partials/page-header', ['title' => $title, 'crumb' => [$c->t('/lists'), 'Verteiler']]) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<form method="post" action="<?= e($c->t('/lists')) ?>" class="form card">
  <?= $c->csrf() ?>
  <?= $view->partial('partials/fields', ['row' => $row, 'fields' => [
      ['name', 'Name', 'text', 'required' => true, 'max' => 120, 'hint' => 'Sichtbar für Empfänger auf der Abmeldeseite, z. B. „Kunden-Info“.'],
      ['description', 'Beschreibung (intern)', 'text', 'max' => 255],
      ['segment_id', 'Zielgruppe dynamisch einbeziehen (optional)', 'select', 'options' => $segments, 'empty' => '– keine –', 'hint' => 'Alle Treffer der Zielgruppe gehören beim Versand automatisch dazu – zusätzlich zu den von Hand gewählten Kontakten.'],
  ]]) ?>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Anlegen</button><a class="btn" href="<?= e($c->t('/lists')) ?>">Abbrechen</a></div>
</form>
