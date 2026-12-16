<?php $isNew = empty($row['id']); ?>
<?= $view->partial('partials/page-header', ['title' => $title, 'crumb' => [$c->t('/templates'), 'E-Mail-Vorlagen']]) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<form method="post" action="<?= e($isNew ? $c->t('/templates') : $c->t('/templates/' . $row['id'])) ?>" class="form card">
  <?= $c->csrf() ?>
  <?= $view->partial('partials/fields', ['row' => $row, 'fields' => [
      ['name', 'Name (intern)', 'text', 'required' => true, 'max' => 120],
      ['subject', 'Betreff', 'text', 'required' => true, 'max' => 190],
      ['body', 'Text', 'textarea', 'required' => true, 'rows' => 12, 'hint' => 'Nur Text. Links (https://…) werden bei aktivierter Klickzählung über einen Zähllink geleitet.'],
  ]]) ?>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Speichern</button><a class="btn" href="<?= e($c->t('/templates')) ?>">Abbrechen</a></div>
</form>
