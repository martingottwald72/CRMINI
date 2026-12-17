<h1>Betreiberkonto freischalten</h1>
<p>Macht ein bestehendes, aktives Konto zum Betreiberkonto. Betreiber legen unter <a href="/platform">/platform</a> Mandanten an und ändern deren Status; Zugriff auf CRM-Daten erhalten sie dadurch nicht.</p>
<?php if ($result !== null): ?><div class="flash flash-success" role="status"><?= e($result) ?></div><?php endif ?>
<?php if ($error !== null): ?><div class="flash flash-error" role="alert"><?= e($error) ?></div><?php endif ?>
<form method="post" action="/_ops/operator" class="form"><?= $c->csrf() ?>
  <div class="field"><label for="email">E-Mail-Adresse des Kontos</label><input id="email" name="email" type="email" autocomplete="off" value="<?= e($email) ?>" required></div>
  <div class="field"><label for="key">Betriebsschlüssel</label><input id="key" name="key" type="password" autocomplete="off" required></div>
  <button class="btn primary" type="submit">Freischalten</button>
</form>
