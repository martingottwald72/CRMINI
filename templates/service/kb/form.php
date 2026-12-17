<?php $isNew = empty($row['id']); ?>
<?= $view->partial('partials/page-header', ['title' => $title, 'crumb' => [$c->t('/kb'), 'Wissensdatenbank']]) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<form method="post" action="<?= e($isNew ? $c->t('/kb') : $c->t('/kb/' . $row['id'])) ?>" class="form card"><?= $c->csrf() ?>
  <?php if (!$isNew): ?><input type="hidden" name="version" value="<?= (int)$row['version'] ?>"><?php endif ?>
  <?= $view->partial('partials/fields', ['row' => $row, 'fields' => [
      ['title', 'Titel', 'text', 'required' => true, 'max' => 190],
      ['category', 'Kategorie', 'text', 'max' => 80, 'half' => true],
      ['status', 'Status', 'select', 'options' => \App\Web\KbController::STATUS, 'required' => true, 'half' => true],
      ['body', 'Inhalt', 'textarea', 'required' => true, 'rows' => 14],
      ['is_public', 'In der öffentlichen Hilfe (FAQ) zeigen – nur veröffentlichte Artikel, keine internen Inhalte', 'checkbox'],
  ]]) ?>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Speichern</button><a class="btn" href="<?= e($c->t('/kb')) ?>">Abbrechen</a></div>
</form>
