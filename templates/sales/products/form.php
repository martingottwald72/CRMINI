<?php use App\Web\ProductController; $isNew = empty($row['id']); ?>
<?= $view->partial('partials/page-header', ['title' => $title, 'crumb' => [$c->t('/products'), 'Produkte & Leistungen']]) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<form method="post" action="<?= e($isNew ? $c->t('/products') : $c->t('/products/' . $row['id'])) ?>" class="form card"><?= $c->csrf() ?>
  <?php if (!$isNew): ?><input type="hidden" name="version" value="<?= (int)$row['version'] ?>"><?php endif ?>
  <?= $view->partial('partials/fields', ['row' => $row, 'fields' => [
      ['name', 'Name', 'text', 'required' => true, 'max' => 190],
      ['sku', 'Artikelnummer', 'text', 'max' => 60, 'half' => true], ['unit', 'Einheit', 'text', 'max' => 20, 'half' => true],
      ['price', 'Preis netto (€)', 'money', 'required' => true, 'half' => true],
      ['tax_rate', 'Umsatzsteuer', 'select', 'options' => ['19' => '19 %', '7' => '7 %', '0' => '0 %'], 'required' => true, 'half' => true],
      ['recurring', 'Abrechnung', 'select', 'options' => ProductController::RECURRING, 'required' => true],
      ['description', 'Beschreibung', 'textarea', 'rows' => 4], ['is_active', 'Aktiv (in Auswahllisten anbieten)', 'checkbox'],
  ]]) ?>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Speichern</button><a class="btn" href="<?= e($c->t('/products')) ?>">Abbrechen</a></div>
</form>
