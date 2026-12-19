<?= $view->partial('partials/page-header', ['title' => $title, 'crumb' => $catcher ? [$c->t('/newsletters/catchers'), 'Mail-Catcher'] : [$c->t('/forms'), 'Formulare']]) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<form method="post" action="<?= e($c->t('/forms')) ?>" class="form card">
  <?= $c->csrf() ?>
  <?php if ($catcher): ?><input type="hidden" name="target" value="newsletter"><?php endif ?>
  <?= $view->partial('partials/fields', ['row' => $row, 'fields' => [['name', 'Name (intern)', 'text', 'required' => true, 'max' => 120,
      'hint' => $catcher ? 'z. B. „Newsletter Startseite“ oder „Anmeldung Webinar-Reihe“.' : 'z. B. „Kontakt“, „Kundenumfrage 2027“ oder „Wissenstest Datenschutz“.']]]) ?>
  <fieldset class="field"><legend class="label">Vorlage</legend>
    <?php foreach ($presets as $k => $l): ?><label class="check"><input type="radio" name="preset" value="<?= e($k) ?>"<?= $row['preset'] === $k ? ' checked' : '' ?>> <?= e($l) ?></label><?php endforeach ?>
    <div class="hint">Die Vorlage füllt nur die ersten Felder vor – im Designer passen Sie alles an.</div>
  </fieldset>
  <?php if (!$catcher): ?><?= $view->partial('partials/fields', ['row' => $row, 'fields' => [['target', 'Eingänge werden zu', 'select', 'options' => $targets, 'required' => true,
      'hint' => 'Für Umfragen und Tests „Nur Ergebnisse speichern“ wählen. Die Antworten landen in der Auswertung und im CSV-Export.']]]) ?>
  <?php else: ?><p class="small muted">Anmeldungen laufen immer über Double-Opt-In: Erst der Klick auf den Bestätigungslink trägt die Person in die gewählten Newsletter-Kategorien ein.</p><?php endif ?>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Anlegen und gestalten</button><a class="btn" href="<?= e($c->t($catcher ? '/newsletters/catchers' : '/forms')) ?>">Abbrechen</a></div>
</form>
