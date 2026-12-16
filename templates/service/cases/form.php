<?php use App\Service\Cases; ?>
<?= $view->partial('partials/page-header', ['title' => $title, 'crumb' => [$c->t('/cases'), 'Tickets']]) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<form method="post" action="<?= e($c->t('/cases')) ?>" class="form card">
  <?= $c->csrf() ?>
  <?= $view->partial('partials/fields', ['row' => $row, 'fields' => array_values(array_filter([
      ['subject', 'Betreff', 'text', 'required' => true, 'max' => 190],
      ['priority', 'Priorität', 'select', 'options' => Cases::PRIORITY, 'required' => true, 'half' => true],
      ['channel', 'Eingangskanal', 'select', 'options' => Cases::CHANNEL, 'required' => true, 'half' => true],
      ['area_id', 'Bereich', 'select', 'options' => $areas, 'half' => true, 'hint' => 'Leer lassen = automatische Zuordnung nach Schlüsselwörtern'],
      ['category', 'Kategorie', 'text', 'max' => 60, 'half' => true],
      ['contact_id', 'Kontakt', 'select', 'options' => $contacts, 'half' => true],
      ['company_id', 'Unternehmen', 'select', 'options' => $companies, 'half' => true],
      ['contract_id', 'Vertrag (Leistungsanspruch)', 'select', 'options' => $contracts, 'hint' => 'optional – zeigt, ob die Anfrage unter einen laufenden Vertrag fällt'],
      ['requester_name', 'Name (falls kein Kontakt)', 'text', 'half' => true], ['requester_email', 'E-Mail für Antworten', 'email', 'half' => true],
      $canAssign ? ['assignee_user_id', 'Zuständig', 'select', 'options' => $members] : null,
      ['description', 'Beschreibung', 'textarea', 'rows' => 6],
  ]))]) ?>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Ticket anlegen</button><a class="btn" href="<?= e($c->t('/cases')) ?>">Abbrechen</a></div>
</form>
