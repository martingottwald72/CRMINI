<?= $view->partial('partials/page-header', ['title' => 'Angebot erstellen', 'crumb' => [$c->t('/opportunities/' . $opp['id']), $opp['title']],
    'sub' => 'Version 1 wird angelegt. Spätere Änderungen erzeugen neue Versionen – frühere bleiben nachvollziehbar.']) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<form method="post" action="<?= e($c->t('/quotes')) ?>" class="form card">
  <?= $c->csrf() ?>
  <input type="hidden" name="opportunity_id" value="<?= (int)$opp['id'] ?>">
  <div class="field"><label for="title">Titel <span class="req" aria-hidden="true">*</span></label><input id="title" type="text" name="title" value="<?= e($row['title'] ?? '') ?>" required maxlength="190"></div>
  <?= $view->partial('crm/quotes/version-fields', ['row' => $row, 'items' => $items, 'products' => $products]) ?>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Angebot anlegen</button><a class="btn" href="<?= e($c->t('/opportunities/' . $opp['id'])) ?>">Abbrechen</a></div>
</form>
