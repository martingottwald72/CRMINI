<?php
use App\Marketing\Campaigns;
$isNew = empty($row['id']);
$back = $isNew ? $c->t('/campaigns') : $c->t('/campaigns/' . $row['id']);
?>
<?= $view->partial('partials/page-header', ['title' => $title, 'crumb' => [$c->t('/campaigns'), 'Kampagnen']]) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<form method="post" action="<?= e($isNew ? $c->t('/campaigns') : $c->t('/campaigns/' . $row['id'])) ?>" class="form card">
  <?= $c->csrf() ?>
  <?php if (!$isNew): ?><input type="hidden" name="version" value="<?= (int)$row['version'] ?>"><?php endif ?>
  <?= $view->partial('partials/fields', ['row' => $row, 'fields' => [
      ['name', 'Name', 'text', 'required' => true, 'max' => 190],
      ['type', 'Art', 'select', 'options' => Campaigns::TYPES, 'required' => true, 'half' => true],
      ['area_id', 'Bereich', 'select', 'options' => $areas, 'half' => true],
      ['objective', 'Ziel', 'text', 'max' => 255, 'placeholder' => 'z. B. 20 qualifizierte Leads für Prozessberatung'],
      ['start_date', 'Start', 'date', 'half' => true], ['end_date', 'Ende', 'date', 'half' => true],
      ['budget', 'Budget (€)', 'money', 'half' => true], ['actual_cost', 'Ist-Kosten (€)', 'money', 'half' => true],
      ['expected_revenue', 'Erwarteter Umsatz (€)', 'money', 'half' => true],
      ['segment_id', 'Zielgruppe (Segment)', 'select', 'options' => $segments, 'half' => true, 'hint' => 'Teilnehmer fügen Sie auf der Kampagnenseite hinzu.'],
      ['auto_enroll', 'Neue Treffer der Zielgruppe täglich automatisch aufnehmen (solange die Kampagne läuft)', 'checkbox'],
      ['event_start', 'Veranstaltung: Beginn', 'datetime', 'half' => true], ['event_location', 'Veranstaltung: Ort / Link', 'text', 'max' => 190, 'half' => true],
      ['capacity', 'Veranstaltung: Plätze', 'number', 'min' => 1, 'half' => true, 'hint' => 'Weitere Anmeldungen landen auf der Warteliste.'],
      ['description', 'Beschreibung', 'textarea', 'rows' => 4],
  ]]) ?>
  <?= $view->partial('partials/owner-fields', compact('c', 'row', 'members', 'teams', 'canAssign')) ?>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Speichern</button><a class="btn" href="<?= e($back) ?>">Abbrechen</a></div>
</form>
