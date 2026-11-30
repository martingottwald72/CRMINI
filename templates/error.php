<?php
$titles = [401 => 'Anmeldung erforderlich', 403 => 'Keine Berechtigung', 404 => 'Nicht gefunden', 405 => 'Nicht erlaubt',
    410 => 'Nicht mehr gültig', 419 => 'Formular abgelaufen', 422 => 'Eingabe prüfen', 429 => 'Zu viele Versuche', 503 => 'Wartung'];
?>
<?= $view->partial('partials/page-header', ['title' => $titles[$status] ?? 'Fehler']) ?>
<div class="card">
  <p><?= e($message ?: 'Die Seite konnte nicht angezeigt werden.') ?></p>
  <p class="muted small">Fehlercode <?= (int)$status ?></p>
  <p><a class="btn" href="<?= $c->tenant ? e($c->t()) : '/' ?>">Zur Startseite</a></p>
</div>
