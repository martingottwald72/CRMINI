<?php if ($c->authz()->has('privacy.admin')): ?>
<section class="card" aria-labelledby="h-privacy-<?= e($kind) ?>">
  <h2 id="h-privacy-<?= e($kind) ?>">Datenschutz</h2>
  <p class="small muted">Auskunft und Löschung umfassen alle Kontakte und Leads mit derselben E-Mail-Adresse.</p>
  <p><a class="btn btn-sm" href="<?= e($c->t('/privacy/' . $kind . '/' . (int)$row['id'] . '/export')) ?>">Auskunft herunterladen (Art. 15)</a></p>
  <details><summary class="small">Personenbezogene Daten löschen (Art. 17)</summary>
    <form method="post" action="<?= e($c->t('/privacy/' . $kind . '/' . (int)$row['id'] . '/anonymize')) ?>" class="form" data-confirm="Alle personenbezogenen Daten dieser Person endgültig löschen?"><?= $c->csrf() ?>
      <p class="small">Name, Kontaktdaten, Notizen, Formulareingaben, Dateien und Nachrichteninhalte werden entfernt. Chancen, Verträge und Tickets bleiben ohne Personenbezug erhalten. Ein Werbewiderspruch bleibt als Prüfsumme gespeichert.</p>
      <div class="field"><label for="anon-<?= e($kind) ?>">Zur Bestätigung ANONYMISIEREN eingeben</label><input id="anon-<?= e($kind) ?>" name="confirm" autocomplete="off" required pattern="ANONYMISIEREN"></div>
      <button class="btn btn-danger btn-sm" type="submit">Endgültig löschen</button>
    </form></details>
</section>
<?php endif ?>
