<?php
use App\Marketing\FormDesigner;
$catcher = $form['target'] === 'newsletter';
$publicBase = $base;
$base = $c->t('/forms/' . $form['id']);
$isTest = ($row['mode'] ?? $form['mode']) === 'test';
$n = count($fields);
?>
<?= $view->partial('partials/page-header', ['title' => $form['name'], 'crumb' => $catcher ? [$c->t('/newsletters/catchers'), 'Mail-Catcher'] : [$c->t('/forms'), 'Formulare'],
    'sub' => e($catcher ? 'Mail-Catcher für den Newsletter' : (FormDesigner::MODES[$form['mode']] ?? 'Formular')) . ($form['is_active'] ? '' : ' · <span class="badge">inaktiv</span>'),
    'actions' => '<a class="btn" href="' . e($base . '/results') . '">' . ($catcher ? 'Anmeldungen' : 'Ergebnisse') . '</a><a class="btn" href="' . e($base . '/embed') . '">Auf Website einbinden</a>'
        . '<form method="post" action="' . e($base . '/copy') . '">' . $c->csrf() . '<button class="btn" type="submit">Kopieren</button></form>']) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<?php foreach ($warnings as $w): ?><div class="flash flash-info" role="status"><?= e($w) ?></div><?php endforeach ?>

<div class="designer-layout">
<div class="designer-main">
<form method="post" action="<?= e($base . '/fields') ?>" class="form card" id="designer" aria-labelledby="h-designer">
  <?= $c->csrf() ?>
  <input type="hidden" name="version" value="<?= (int)$form['version'] ?>">
  <h2 id="h-designer">Felder und Aufbau</h2>
  <p class="small muted">Fragen, Bereiche und Seitenumbrüche in der gewünschten Reihenfolge. Mit einem Seitenumbruch blättern Besucher seitenweise – gut für Umfragen und Tests.
    <?php if (!$designed): ?><br><strong>Dieses Formular nutzt noch die Standardfelder.</strong> Mit dem ersten Speichern werden sie zu eigenen Feldern.<?php endif ?></p>
  <?php if (!$fields): ?><p class="muted">Noch keine Felder. Fügen Sie unten das erste hinzu.</p><?php endif ?>
  <?php foreach ($fields as $i => $f):
      $t = $f['type']; $p = "fields[$i]"; $id = "ff-$i"; $isInput = FormDesigner::isInput($t);
      $locked = $f['id'] && isset($answered[(int)$f['id']]); ?>
  <fieldset class="designer-field designer-<?= e($t) ?>" id="feld-<?= $i ?>">
    <legend><span class="badge"><?= e(FormDesigner::typeLabel($t)) ?></span> <?= $isInput || $t === 'section' ? e($f['label']) : '' ?></legend>
    <input type="hidden" name="<?= $p ?>[id]" value="<?= (int)$f['id'] ?>">
    <input type="hidden" name="<?= $p ?>[type]" value="<?= e($t) ?>">
    <?php if (!$f['id'] && $f['field_key'] !== ''): ?><input type="hidden" name="<?= $p ?>[key]" value="<?= e($f['field_key']) ?>"><?php endif ?>
    <?php if ($isInput): ?>
      <div class="field"><label for="<?= $id ?>-label">Frage / Bezeichnung</label><input id="<?= $id ?>-label" name="<?= $p ?>[label]" value="<?= e($f['label']) ?>" maxlength="255" required></div>
      <div class="field"><label for="<?= $id ?>-help">Hilfetext (optional)</label><input id="<?= $id ?>-help" name="<?= $p ?>[help]" value="<?= e($f['help'] ?? '') ?>" maxlength="2000"></div>
      <?php if (in_array($t, FormDesigner::CHOICE, true)): ?>
        <div class="field"><label for="<?= $id ?>-opt">Antwortmöglichkeiten (eine je Zeile)</label>
          <textarea id="<?= $id ?>-opt" name="<?= $p ?>[options]" rows="<?= max(3, min(10, count($f['options']) + 1)) ?>" required><?= e(FormDesigner::optionsText($f['options'])) ?></textarea>
          <div class="hint"><?= $isTest ? 'Richtige Antwort mit einem * am Zeilenanfang markieren, z. B. „* Berlin“. ' : '' ?>Gespeicherte Antworten behalten ihren Wortlaut, auch wenn Sie Optionen später umbenennen.</div></div>
      <?php elseif ($t === 'rating'): ?>
        <div class="field"><label for="<?= $id ?>-opt">Skala von 1 bis</label><select id="<?= $id ?>-opt" name="<?= $p ?>[options]"><?php foreach (range(3, 10) as $m): ?><option<?= FormDesigner::ratingMax($f) === $m ? ' selected' : '' ?>><?= $m ?></option><?php endforeach ?></select></div>
      <?php endif ?>
      <div class="form-row">
        <div class="field"><label class="check"><input type="checkbox" name="<?= $p ?>[required]" value="1"<?= (int)$f['required'] ? ' checked' : '' ?>> Pflichtfeld</label></div>
        <?php if ($form['target'] !== 'store' || $f['maps_to']): ?>
        <div class="field"><label for="<?= $id ?>-map">Übernehmen als</label><select id="<?= $id ?>-map" name="<?= $p ?>[maps_to]"><option value="">– nur als Antwort speichern –</option>
          <?php foreach (FormDesigner::MAPS as $mk => $ml): ?><option value="<?= e($mk) ?>"<?= ($f['maps_to'] ?? '') === $mk ? ' selected' : '' ?>><?= e($ml) ?></option><?php endforeach ?></select>
          <div class="hint">Füllt das passende Feld am <?= $catcher ? 'Kontakt' : ($form['target'] === 'case' ? 'Ticket' : 'Lead') ?>. Alle übrigen Antworten stehen in den Ergebnissen<?= $catcher ? '' : ' und in der Notiz' ?>.</div></div>
        <?php endif ?>
      </div>
      <?php if ($isTest && in_array($t, FormDesigner::CHOICE, true)): ?>
        <div class="field"><label for="<?= $id ?>-pts">Punkte bei richtiger Antwort</label><input id="<?= $id ?>-pts" type="number" min="1" max="100" name="<?= $p ?>[points]" value="<?= max(1, (int)$f['points']) ?>"></div>
      <?php endif ?>
    <?php elseif ($t === 'section'): ?>
      <div class="field"><label for="<?= $id ?>-label">Überschrift des Bereichs</label><input id="<?= $id ?>-label" name="<?= $p ?>[label]" value="<?= e($f['label']) ?>" maxlength="255"></div>
      <div class="field"><label for="<?= $id ?>-help">Einleitender Text (optional)</label><textarea id="<?= $id ?>-help" name="<?= $p ?>[help]" rows="2"><?= e($f['help'] ?? '') ?></textarea></div>
    <?php elseif ($t === 'info'): ?>
      <div class="field"><label for="<?= $id ?>-label">Titel (optional)</label><input id="<?= $id ?>-label" name="<?= $p ?>[label]" value="<?= e($f['label']) ?>" maxlength="255"></div>
      <div class="field"><label for="<?= $id ?>-help">Hinweistext</label><textarea id="<?= $id ?>-help" name="<?= $p ?>[help]" rows="3"><?= e($f['help'] ?? '') ?></textarea></div>
    <?php elseif ($t === 'page'): ?>
      <div class="field"><label for="<?= $id ?>-label">Überschrift der neuen Seite (optional)</label><input id="<?= $id ?>-label" name="<?= $p ?>[label]" value="<?= e($f['label']) ?>" maxlength="255"></div>
    <?php else: ?>
      <p class="small muted">Optische Trennung zwischen zwei Abschnitten.</p>
    <?php endif ?>
    <div class="designer-tools">
      <?php if ($f['field_key'] !== '' && $isInput): ?><span class="small muted">Feldname <code><?= e($f['field_key']) ?></code><?= $locked ? ' · hat Antworten' : '' ?></span><?php endif ?>
      <button class="btn btn-sm" type="submit" name="op" value="up:<?= $i ?>" formnovalidate<?= $i === 0 ? ' disabled' : '' ?> aria-label="Element <?= $i + 1 ?> nach oben">↑</button>
      <button class="btn btn-sm" type="submit" name="op" value="down:<?= $i ?>" formnovalidate<?= $i === $n - 1 ? ' disabled' : '' ?> aria-label="Element <?= $i + 1 ?> nach unten">↓</button>
      <button class="btn btn-sm btn-danger" type="submit" name="op" value="del:<?= $i ?>" formnovalidate aria-label="Element <?= $i + 1 ?> entfernen"<?= $locked ? ' data-confirm="Das Feld hat bereits Antworten. Es verschwindet aus dem Formular, die Antworten bleiben in den Ergebnissen erhalten."' : '' ?>>Entfernen</button>
    </div>
  </fieldset>
  <?php endforeach ?>

  <div class="designer-add" id="hinzufuegen">
    <label for="new-type">Neues Element</label>
    <select id="new-type" name="new_type">
      <optgroup label="Eingabefelder"><?php foreach (FormDesigner::INPUTS as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach ?></optgroup>
      <optgroup label="Gestaltung"><?php foreach (FormDesigner::LAYOUT as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach ?></optgroup>
    </select>
    <button class="btn" type="submit" name="op" value="add" formnovalidate>Hinzufügen</button>
    <span class="designer-quick">
      <button class="btn btn-sm" type="submit" name="op" value="add:section" formnovalidate>+ Bereich</button>
      <button class="btn btn-sm" type="submit" name="op" value="add:divider" formnovalidate>+ Trennlinie</button>
      <button class="btn btn-sm" type="submit" name="op" value="add:page" formnovalidate>+ Seitenumbruch</button>
    </span>
  </div>
  <div class="form-actions"><button class="btn btn-primary" type="submit" name="op" value="save">Felder speichern</button>
    <a class="btn" href="<?= e($base . '/preview') ?>" target="_blank" rel="noopener">Vorschau in neuem Fenster</a></div>
</form>

<section class="card" aria-labelledby="h-preview"><h2 id="h-preview">Vorschau</h2>
  <p class="small muted">So sieht das Formular eingebettet aus (zuletzt gespeicherter Stand). In der Vorschau lässt sich nichts absenden.</p>
  <iframe class="embed-preview" title="Vorschau des Formulars" src="<?= e($base . '/preview') ?>"></iframe>
</section>
</div>

<form method="post" action="<?= e($base) ?>" class="form card designer-side" aria-labelledby="h-settings">
  <?= $c->csrf() ?>
  <input type="hidden" name="version" value="<?= (int)$form['version'] ?>">
  <h2 id="h-settings">Einstellungen</h2>
  <?php
  $common = [['name', 'Name (intern)', 'text', 'required' => true, 'max' => 120]];
  if (!$catcher) {
      $common[] = ['target', 'Eingänge werden zu', 'select', 'options' => array_diff_key(FormDesigner::TARGETS, ['newsletter' => 1]), 'required' => true];
      $common[] = ['mode', 'Art', 'select', 'options' => FormDesigner::MODES, 'required' => true, 'hint' => 'Beim Test zählen Auswahlfragen mit markierter richtiger Antwort.'];
      $common[] = ['show_score', 'Punktzahl nach dem Absenden anzeigen (Test)', 'checkbox'];
  }
  $common[] = ['intro', $catcher ? 'Hinweistext über dem Formular' : 'Einleitung über dem Formular', 'textarea', 'rows' => 3];
  $common[] = ['submit_label', 'Beschriftung der Schaltfläche', 'text', 'max' => 60, 'placeholder' => $catcher ? 'Anmelden' : 'Absenden'];
  echo $view->partial('partials/fields', ['row' => $row, 'fields' => $common]);
  ?>
  <?php if ($catcher): ?>
  <fieldset class="field"><legend class="label">Newsletter-Kategorien (Verteiler)</legend>
    <?php if (!$lists): ?><p class="small">Noch keine Kategorie. <a href="<?= e($c->t('/lists/new')) ?>">Kategorie anlegen</a></p><?php endif ?>
    <table class="data compact"><thead><tr><th scope="col">Angeboten</th><th scope="col">Standard</th></tr></thead><tbody>
    <?php foreach ($lists as $l): $lid = (int)$l['id']; $shown = $l['public_name'] ?: $l['name']; ?>
      <tr><td><label class="check"><input type="checkbox" name="lists[]" value="<?= $lid ?>"<?= isset($offered[$lid]) ? ' checked' : '' ?>> <?= e($shown) ?></label></td>
        <td><label class="check"><input type="checkbox" name="preselected[]" value="<?= $lid ?>"<?= !empty($offered[$lid]) ? ' checked' : '' ?>> <span class="visually-hidden"><?= e($shown) ?> </span>vorausgewählt</label></td></tr>
    <?php endforeach ?></tbody></table>
    <div class="hint">Vorausgewählte Kategorien sind auf der Auswahl schon angehakt. <a href="<?= e($c->t('/lists/new')) ?>">Weitere Kategorie anlegen</a></div>
  </fieldset>
  <?= $view->partial('partials/fields', ['row' => $row, 'fields' => [
      ['topic_choice', 'Themenwahl', 'select', 'options' => FormDesigner::TOPIC_CHOICE, 'required' => true, 'hint' => 'Bei nur einer Kategorie entfällt die Auswahl.'],
      ['confirm_text', 'Text auf der Bestätigungsseite', 'textarea', 'rows' => 2],
  ]]) ?>
  <?php else: ?>
  <?= $view->partial('partials/fields', ['row' => $row, 'fields' => [
      ['area_id', 'Bereich', 'select', 'options' => $areas, 'hint' => 'Legt Zuständigkeit für Leads und Tickets fest.'],
      ['campaign_id', 'Kampagne zuordnen', 'select', 'options' => $campaigns, 'hint' => 'Bestätigte Anmeldungen werden Teilnehmer mit Status „Angemeldet“.'],
  ]]) ?>
  <?php endif ?>
  <?= $view->partial('partials/fields', ['row' => $row, 'fields' => [
      ['consent_text', 'Einwilligungstext (Checkbox)', 'textarea', 'rows' => 3, 'hint' => 'Pflicht bei Leads und Newsletter-Anmeldung; wird mit Zeitpunkt und Herkunft protokolliert.'],
      ['success_text', 'Text nach dem Absenden', 'textarea', 'rows' => 2],
      ['is_active', 'Formular ist aktiv', 'checkbox'],
  ]]) ?>
  <p class="small muted">Öffentlicher Link: <code><?= e($publicBase) ?>/f/<?= e($form['public_token']) ?></code></p>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Einstellungen speichern</button></div>
</form>
</div>
