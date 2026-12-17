<?php
use App\Marketing\NewsletterHtml;
use App\Marketing\Newsletters;
use App\Support\Attachments;
$isNew = !$nl;
$base = $isNew ? '' : $c->t('/newsletters/' . $nl['id']);
$actions = '';
if (!$isNew) {
    $actions .= '<form method="post" action="' . e($base . '/copy') . '">' . $c->csrf() . '<button class="btn" type="submit">Kopieren</button></form>';
    if ($nl['status'] === 'draft') {
        $actions .= '<form method="post" action="' . e($base . '/delete') . '" data-confirm="Newsletter „' . e($nl['name']) . '“ löschen?">' . $c->csrf() . '<button class="btn btn-danger" type="submit">Löschen</button></form>';
    }
}
$sub = $isNew ? '' : '<span class="badge' . ($nl['status'] === 'scheduled' ? ' badge-accent' : '') . '">' . e(Newsletters::STATUS[$nl['status']]) . '</span>'
    . ($nl['status'] === 'scheduled' ? ' Versand am ' . e(fmt_dt($nl['scheduled_at'], $c->tz())) . ' Uhr' : '');
$selected = array_map('intval', (array)($row['list_ids'] ?? []));
$editor = CRMINI_ROOT . '/templates/partials/rich-editor.php';
?>
<?= $view->partial('partials/page-header', ['title' => $title, 'crumb' => [$c->t('/newsletters'), 'Newsletter'], 'sub' => $sub, 'actions' => $actions]) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<?php if ($isDemo): ?><div class="flash flash-warning" role="status">Testmandant: Hier wird nichts an Kontakte versendet. Der Testversand an Ihre eigene Adresse funktioniert.</div><?php endif ?>

<form method="post" action="<?= e($isNew ? $c->t('/newsletters') : $base) ?>" class="form card">
  <?= $c->csrf() ?>
  <?php if (!$isNew): ?><input type="hidden" name="version" value="<?= (int)$row['version'] ?>"><?php endif ?>
  <?= $view->partial('partials/fields', ['row' => $row, 'fields' => [
      ['name', 'Name (intern)', 'text', 'required' => true, 'max' => 120, 'half' => true, 'placeholder' => 'z. B. Kunden-Info Januar'],
      ['subject', 'Betreff', 'text', 'required' => true, 'max' => 190, 'half' => true],
      ['preheader', 'Vorschautext (optional)', 'text', 'max' => 190, 'hint' => 'Erscheint in vielen Postfächern neben dem Betreff.'],
  ]]) ?>
  <?php if (is_file($editor)): ?>
    <?= $view->partial('partials/rich-editor', ['name' => 'body_html', 'id' => 'f-body_html', 'label' => 'Inhalt', 'value' => (string)($row['body_html'] ?? ''),
        'images' => $images, 'placeholders' => NewsletterHtml::VARS, 'attachments' => false]) ?>
  <?php else: ?>
    <div class="field"><label for="f-body_html">Inhalt (HTML)</label>
      <textarea id="f-body_html" name="body_html" rows="16"><?= e((string)($row['body_html'] ?? '')) ?></textarea>
      <div class="hint">Erlaubt: Absätze, Überschriften, Fett/Kursiv/Unterstrichen, Listen, Zitate, Links, Trennlinien, Bilder.</div></div>
  <?php endif ?>
  <p class="hint">Platzhalter: <?= e(implode(', ', array_map(fn($k, $l) => '{{' . $k . '}} = ' . $l, array_keys(NewsletterHtml::VARS), NewsletterHtml::VARS))) ?>. Abmeldelink und Absender werden automatisch angefügt.</p>
  <fieldset class="field"><legend class="label">Verteiler</legend>
    <?php if (!$lists): ?><p class="small muted">Noch keine Verteiler. <a href="<?= e($c->t('/lists/new')) ?>">Verteiler anlegen</a></p><?php endif ?>
    <?php foreach ($lists as $l): ?>
      <label class="check"><input type="checkbox" name="list_ids[]" value="<?= (int)$l['id'] ?>"<?= in_array((int)$l['id'], $selected, true) ? ' checked' : '' ?>> <?= e($l['name']) ?>
        <span class="muted small">· <?= (int)$l['reach']['total'] ?> Kontakte, <?= (int)$l['reach']['reachable'] ?> mit Einwilligung</span></label>
    <?php endforeach ?>
  </fieldset>
  <div class="form-actions"><button class="btn btn-primary" type="submit"><?= $isNew ? 'Anlegen' : 'Speichern' ?></button><a class="btn" href="<?= e($c->t('/newsletters')) ?>">Zurück</a></div>
</form>

<?php if (!$isNew): ?>
<section class="card" id="dateien" aria-labelledby="h-files"><h2 id="h-files">Bilder und Anhänge</h2>
  <p class="small muted">Bilder können Sie über die Werkzeugleiste des Editors in den Text einsetzen; eingesetzte Bilder gehen nicht zusätzlich als Anhang mit. Alle anderen Dateien werden angehängt (zusammen höchstens 10 MB).</p>
  <?php if ($files): ?><ul class="plain small"><?php foreach ($files as $f): ?>
    <li><a href="<?= e($base . '/files/' . $f['id']) ?>"><?= e($f['filename']) ?></a> · <?= e(Attachments::humanSize((int)$f['size_bytes'])) ?>
      · <?= isset($inline[$f['storage_key']]) ? 'im Text' : (in_array($f['mime'], Newsletters::IMAGE_MIME, true) ? 'Bild (wird angehängt, solange es nicht im Text steht)' : 'Anhang') ?>
      <form method="post" action="<?= e($base . '/files/' . $f['id'] . '/delete') ?>" class="inline-form" data-confirm="Datei „<?= e($f['filename']) ?>“ entfernen?"><?= $c->csrf() ?><button class="btn-link small" type="submit">entfernen<span class="visually-hidden"> <?= e($f['filename']) ?></span></button></form></li>
  <?php endforeach ?></ul><?php else: ?><p class="muted small">Noch keine Dateien.</p><?php endif ?>
  <form method="post" action="<?= e($base . '/files') ?>" enctype="multipart/form-data" class="filters"><?= $c->csrf() ?>
    <label class="visually-hidden" for="nl-file">Datei</label><input id="nl-file" type="file" name="file" required accept="<?= e('.' . implode(',.', array_keys(Attachments::TYPES))) ?>">
    <button class="btn btn-sm" type="submit">Hochladen</button>
  </form>
  <p class="hint">Ungespeicherte Änderungen am Text vorher speichern.</p>
</section>

<section class="card" aria-labelledby="h-preview"><h2 id="h-preview">Vorschau</h2>
  <iframe class="nl-preview" src="<?= e($base . '/preview') ?>" title="Vorschau des Newsletters" sandbox loading="lazy"></iframe>
  <?php if ($canSend): ?>
  <form method="post" action="<?= e($base . '/test') ?>" class="form-actions"><?= $c->csrf() ?><button class="btn btn-sm" type="submit">Testversand an <?= e($c->user['email'] ?? 'mich') ?></button></form>
  <?php endif ?>
</section>

<section class="card" id="versand" aria-labelledby="h-send"><h2 id="h-send">Versand</h2>
  <?php if (!$cronAlive): ?><div class="flash flash-warning" role="status">Der Zeitplan (Cronjob) hat sich in den letzten 30 Minuten nicht gemeldet. Geplante Newsletter gehen erst hinaus, wenn er läuft – siehe Anleitung „Betrieb“.</div><?php endif ?>
  <p>Empfänger nach aktuellem Stand: <strong><?= (int)$reach['total'] ?></strong> Kontakte in den gespeicherten Verteilern, davon <strong><?= (int)$reach['reachable'] ?></strong> mit Werbeeinwilligung. Nur diese erhalten den Newsletter; die Empfängerliste wird beim Versandstart neu ermittelt.</p>
  <?php if (!$canSend): ?><p class="muted small">Für den Versand fehlt Ihnen das Recht „Kampagnen starten und E-Mails versenden“.</p>
  <?php elseif ($nl['status'] === 'scheduled'): ?>
    <form method="post" action="<?= e($base . '/unschedule') ?>"><?= $c->csrf() ?><button class="btn" type="submit">Planung aufheben</button></form>
  <?php else: ?>
  <form method="post" action="<?= e($base . '/schedule') ?>" class="form" data-confirm="Newsletter an <?= (int)$reach['reachable'] ?> Empfänger senden bzw. einplanen?">
    <?= $c->csrf() ?>
    <fieldset class="field"><legend class="label">Zeitpunkt</legend>
      <label class="check"><input type="radio" name="when" value="now" checked> sofort (mit dem nächsten Lauf des Zeitplans)</label>
      <label class="check"><input type="radio" name="when" value="later"> geplant am</label>
      <label class="visually-hidden" for="nl-at">Versandzeitpunkt</label>
      <input id="nl-at" type="datetime-local" name="send_at" value="<?= e(utc_to_local_input(gmdate('Y-m-d H:00:00', time() + 86400), $c->tz())) ?>">
      <div class="hint">Zeitzone des Mandanten (<?= e($c->tz()) ?>). Gespeicherte Änderungen bis zum Versandstart fließen ein.</div>
    </fieldset>
    <div class="form-actions"><button class="btn btn-primary" type="submit">Versand einplanen</button></div>
  </form>
  <?php endif ?>
</section>
<?php endif ?>
