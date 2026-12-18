<?php
use App\Support\Snippets;
$isNew = empty($row['id']);
$stateBadge = ['valid' => 'badge-success', 'planned' => 'badge-accent', 'expired' => 'badge-warning', 'paused' => 'badge-warning'];
?>
<?= $view->partial('partials/page-header', ['title' => $title, 'crumb' => [$c->t('/snippets'), 'Textbausteine'],
    'sub' => $state ? '<span class="badge ' . $stateBadge[$state] . '">' . e(Snippets::STATES[$state]) . '</span>' : '']) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<?php if (!$canEdit): ?><div class="card"><p>Diesen Textbaustein darf nur ändern, wer den Einsatzbereich „<?= e(Snippets::CHANNELS[$row['channel']] ?? '') ?>“ verwaltet.</p><pre class="prewrap"><?= e($row['body']) ?></pre></div>
<?php else: ?>
<form method="post" action="<?= e($isNew ? $c->t('/snippets') : $c->t('/snippets/' . $row['id'])) ?>" class="form card">
  <?= $c->csrf() ?>
  <?php if (!$isNew): ?><input type="hidden" name="version" value="<?= (int)$row['version'] ?>"><?php endif ?>
  <?= $view->partial('partials/fields', ['row' => $row, 'fields' => [
      ['title', 'Titel', 'text', 'required' => true, 'max' => 120, 'hint' => 'Name in der Auswahlliste, z. B. „Signatur Service“ oder „Hinweis Betriebsferien“.'],
      ['body', 'Text', 'textarea', 'required' => true, 'rows' => 10, 'hint' => 'Platzhalter: {{name}}, {{first_name}}, {{last_name}}, {{company}}, {{tenant}}, {{ticket}}, {{agent}}, {{date}}. Unbekannte Platzhalter bleiben leer.'],
      ['mode', 'Verwendung', 'select', 'required' => true, 'options' => Snippets::MODES, 'half' => true, 'hint' => '„Automatisch anhängen“ setzt den Text unter jede passende ausgehende Mail.'],
      ['channel', 'Einsatzbereich', 'select', 'required' => true, 'options' => $channels, 'half' => true],
      ['area_id', 'Bereich', 'select', 'options' => $areas, 'empty' => 'alle Bereiche', 'half' => true, 'hint' => 'Nur für Tickets, Kampagnen und Leads dieses Bereichs. Leer: gilt überall.'],
      ['position', 'Reihenfolge', 'number', 'min' => '0', 'half' => true, 'hint' => 'Kleinere Zahl steht weiter oben bzw. wird zuerst angehängt.'],
      ['valid_from', 'Gültig ab', 'date', 'half' => true, 'hint' => 'Leer: sofort.'],
      ['valid_until', 'Gültig bis', 'date', 'half' => true, 'hint' => 'Einschließlich. Leer: unbegrenzt.'],
      ['active', 'Aktiv (abgeschaltete Bausteine werden nie angeboten oder angehängt)', 'checkbox'],
  ]]) ?>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Speichern</button><a class="btn" href="<?= e($c->t('/snippets')) ?>">Abbrechen</a></div>
</form>
<?php endif ?>
<?php if ($preview !== ''): ?><section class="card" aria-labelledby="h-prev"><h2 id="h-prev">Vorschau mit Beispielwerten</h2><pre class="prewrap"><?= e($preview) ?></pre>
  <?php if (($row['mode'] ?? '') === 'append'): ?><p class="hint">Der Text steht unter der Nachricht, vor Ticket-Link und Abmeldelink.</p><?php endif ?></section><?php endif ?>
<?php if (!$isNew && $canEdit): ?><form method="post" action="<?= e($c->t('/snippets/' . $row['id'] . '/delete')) ?>" class="inline-form" data-confirm="Textbaustein „<?= e($row['title']) ?>“ löschen?"><?= $c->csrf() ?><button class="btn btn-danger" type="submit">Löschen</button></form><?php endif ?>
