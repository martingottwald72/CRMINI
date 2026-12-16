<?php use App\Sales\Contracts; $isNew = empty($row['id']); ?>
<?= $view->partial('partials/page-header', ['title' => $title, 'crumb' => [$c->t('/contracts'), 'Verträge']]) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<form method="post" action="<?= e($isNew ? $c->t('/contracts') : $c->t('/contracts/' . $row['id'])) ?>" class="form card"><?= $c->csrf() ?>
  <?php if (!$isNew): ?><input type="hidden" name="version" value="<?= (int)$row['version'] ?>"><?php endif ?>
  <?php if (!empty($row['order_id']) && $isNew): ?><input type="hidden" name="order_id" value="<?= (int)$row['order_id'] ?>"><?php endif ?>
  <?= $view->partial('partials/fields', ['row' => $row, 'fields' => [
      ['title', 'Titel', 'text', 'required' => true, 'max' => 190],
      ['company_id', 'Kunde', 'select', 'options' => $companies, 'half' => true], ['product_id', 'Produkt', 'select', 'options' => $products, 'half' => true],
      ['value', 'Wert je Abrechnung (€ netto)', 'money', 'required' => true, 'half' => true],
      ['billing_interval', 'Abrechnung', 'select', 'options' => Contracts::INTERVAL, 'required' => true, 'half' => true],
      ['start_date', 'Beginn', 'date', 'required' => true, 'half' => true], ['end_date', 'Ende der Laufzeit', 'date', 'half' => true, 'hint' => 'Leer = Beginn + Verlängerungszeitraum'],
      ['renewal_term_months', 'Verlängerung um (Monate)', 'number', 'min' => 1, 'half' => true], ['notice_period_days', 'Kündigungsfrist (Tage)', 'number', 'min' => 0, 'half' => true],
      ['auto_renew', 'Verlängert sich automatisch, wenn nicht gekündigt', 'checkbox'],
  ]]) ?>
  <?= $view->partial('partials/owner-fields', compact('c', 'row', 'members', 'teams', 'canAssign')) ?>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Speichern</button><a class="btn" href="<?= e($c->t('/contracts')) ?>">Abbrechen</a></div>
</form>
