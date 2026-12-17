<?php $isNew = empty($row['id']); ?>
<?= $view->partial('partials/page-header', ['title' => $title, 'crumb' => [$c->t('/forms'), 'Webformulare']]) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<form method="post" action="<?= e($isNew ? $c->t('/forms') : $c->t('/forms/' . $row['id'])) ?>" class="form card">
  <?= $c->csrf() ?>
  <?= $view->partial('partials/fields', ['row' => $row, 'fields' => [
      ['name', 'Name', 'text', 'required' => true, 'max' => 120],
      ['target', 'Eingänge werden zu', 'select', 'options' => ['lead' => 'Leads (Interessenten, mit Double-Opt-In)', 'case' => 'Tickets (Service-Anfragen)'], 'required' => true, 'half' => true],
      ['area_id', 'Bereich', 'select', 'options' => $areas, 'half' => true],
      ['campaign_id', 'Kampagne zuordnen', 'select', 'options' => $campaigns, 'hint' => 'Bestätigte Anmeldungen werden Teilnehmer mit Status „Angemeldet“.'],
      ['consent_text', 'Einwilligungstext (Checkbox)', 'textarea', 'rows' => 3, 'hint' => 'Pflicht bei Lead-Formularen; wird mit Zeitpunkt und Herkunft protokolliert.'],
      ['success_text', 'Text nach dem Absenden', 'textarea', 'rows' => 2],
      ['is_active', 'Formular ist aktiv', 'checkbox'],
  ]]) ?>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Speichern</button><a class="btn" href="<?= e($c->t('/forms')) ?>">Abbrechen</a><?php if (!$isNew): ?><a class="btn" href="<?= e($c->t('/forms/' . $row['id'] . '/embed')) ?>">Auf Website einbinden</a><?php endif ?></div>
</form>
