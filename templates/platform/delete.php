<?= $view->partial('partials/page-header', ['title' => 'Mandant endgültig löschen', 'crumb' => ['/platform', 'Plattformbetrieb'],
    'sub' => $tenant['name']]) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<section class="card" aria-labelledby="h-del-what"><h2 id="h-del-what">Was gelöscht wird</h2>
  <p>Alle Daten des Mandanten <strong><?= e($tenant['name']) ?></strong> (<code><?= e($tenant['slug']) ?></code>,
    <?= $tenant['is_demo'] ? 'Testmandant' : e(\App\Platform\PlatformController::STATUS[$tenant['status']] ?? $tenant['status']) ?>):
    <?= (int)array_sum($counts) ?> Datensätze in <?= count($counts) ?> Tabellen und <?= (int)$files ?> Dateien, dazu Mitgliedschaften, Rollen, Einstellungen und Logo.
    Benutzerkonten bleiben bestehen, verlieren aber den Zugang zu diesem Mandanten.</p>
  <p>Vorher entsteht automatisch eine Sicherung unter <code>storage/backups/tenants/</code> (außerhalb des Webroots, nur per FTP erreichbar).
    Sie wird nach <?= (int)$days ?> Tagen automatisch entfernt. Das Löschen selbst lässt sich nicht rückgängig machen.</p>
  <?php if ($counts): ?>
  <details><summary>Datensätze je Tabelle</summary>
    <div class="table-wrap"><table class="data"><thead><tr><th scope="col">Tabelle</th><th scope="col" class="num">Datensätze</th></tr></thead><tbody>
    <?php foreach ($counts as $t => $n): ?><tr><td><code><?= e($t) ?></code></td><td class="num"><?= (int)$n ?></td></tr><?php endforeach ?>
    </tbody></table></div></details>
  <?php endif ?>
</section>
<?php if ($blocker !== null): ?>
  <div class="flash flash-error" role="alert"><?= e($blocker) ?></div>
  <p><a class="btn" href="/platform">Zurück</a></p>
<?php elseif (!$keySet): ?>
  <div class="flash flash-error" role="alert">Löschen ist abgeschaltet, weil kein Betriebsschlüssel (<code>ops.key</code>, mindestens 32 Zeichen) in <code>config/app.local.php</code> gesetzt ist.</div>
  <p><a class="btn" href="/platform">Zurück</a></p>
<?php else: ?>
<form method="post" action="/platform/tenants/<?= (int)$tenant['id'] ?>/delete" class="form card"><?= $c->csrf() ?>
  <h2>Besondere Freigabe</h2>
  <div class="field"><label for="confirm_slug">Kürzel zur Bestätigung eintippen: <code><?= e($tenant['slug']) ?></code></label>
    <input id="confirm_slug" type="text" name="confirm_slug" autocomplete="off" spellcheck="false" required></div>
  <div class="field"><label for="key">Betriebsschlüssel</label><input id="key" type="password" name="key" autocomplete="off" required>
    <div class="hint">Der Schlüssel aus <code>config/app.local.php</code> (<code>ops.key</code>), derselbe wie für den Cronjob.</div></div>
  <div class="field"><label class="checks"><span><input type="checkbox" name="confirm_final" value="1" required> Mir ist klar, dass alle Daten dieses Mandanten endgültig gelöscht werden.</span></label></div>
  <div class="form-actions"><button class="btn btn-danger" type="submit">Endgültig löschen</button><a class="btn" href="/platform">Abbrechen</a></div>
</form>
<?php endif ?>
