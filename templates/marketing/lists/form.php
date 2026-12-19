<?= $view->partial('partials/page-header', ['title' => $title, 'crumb' => [$c->t('/lists'), 'Verteiler']]) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<form method="post" action="<?= e($c->t('/lists')) ?>" class="form card">
  <?= $c->csrf() ?>
  <?= $view->partial('partials/fields', ['row' => $row, 'fields' => [
      ['name', 'Name', 'text', 'required' => true, 'max' => 120, 'hint' => 'Ein Verteiler ist zugleich eine Newsletter-Kategorie. Sichtbar für Empfänger auf der Abmeldeseite, z. B. „Kunden-Info“ oder „Veranstaltungen“.'],
      ['description', 'Beschreibung (intern)', 'text', 'max' => 255],
      ['public_name', 'Name für Abonnenten (Themenauswahl)', 'text', 'max' => 120, 'half' => true, 'hint' => 'Leer: wie der Name. Erscheint im Mail-Catcher und auf der Bestätigungsseite.'],
      ['public_description', 'Kurzbeschreibung für Abonnenten', 'text', 'max' => 255, 'half' => true, 'hint' => 'z. B. „einmal im Monat, Neuigkeiten und Termine“.'],
      ['segment_id', 'Zielgruppe dynamisch einbeziehen (optional)', 'select', 'options' => $segments, 'empty' => '– keine –', 'hint' => 'Alle Treffer der Zielgruppe gehören beim Versand automatisch dazu – zusätzlich zu den von Hand gewählten Kontakten.'],
  ]]) ?>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Anlegen</button><a class="btn" href="<?= e($c->t('/lists')) ?>">Abbrechen</a></div>
</form>
