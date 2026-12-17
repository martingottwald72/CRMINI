<h1>Datenbank aktualisieren</h1>
<?php if ($result !== null): ?><p role="status"><?= e($result) ?></p><?php endif ?>
<?php if ($pending): ?>
<p>Ausstehende Änderungen: <?= e(implode(', ', $pending)) ?></p>
<p>Vorher eine Sicherung der Datenbank anlegen (phpMyAdmin → Exportieren).</p>
<form method="post" action="/_ops/migrate" class="form"><?= $c->csrf() ?>
  <div class="field"><label for="key">Betriebsschlüssel</label><input id="key" name="key" type="password" autocomplete="off" required></div>
  <button class="btn primary" type="submit">Jetzt aktualisieren</button>
</form>
<?php else: ?>
<p>Keine ausstehenden Änderungen.</p>
<?php endif ?>
