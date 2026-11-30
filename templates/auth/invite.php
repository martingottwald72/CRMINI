<h1>Einladung annehmen</h1>
<p>Sie wurden zum Mandanten <strong><?= e($inv['tenant_name']) ?></strong> eingeladen.</p>
<dl class="props">
  <dt>E-Mail</dt><dd><?= e($inv['email']) ?></dd>
  <dt>Rolle</dt><dd><?= e($inv['role_name']) ?></dd>
  <dt>Gültig bis</dt><dd><?= e(fmt_dt($inv['expires_at'])) ?> Uhr</dd>
</dl>
<?= $view->partial('partials/flash', ['error' => $error ?? null]) ?>
<?php if ($mode === 'wrong_user'): ?>
  <div class="flash flash-error" role="alert">Sie sind als <?= e($c->user['email']) ?> angemeldet. Diese Einladung gilt nur für <?= e($inv['email']) ?>.</div>
  <form method="post" action="/logout"><?= $c->csrf() ?><button class="btn" type="submit">Abmelden</button></form>
<?php else: ?>
<form method="post" action="/invite/<?= e($token) ?>" class="form">
  <?= $c->csrf() ?>
  <?php if ($mode === 'new'): ?>
    <div class="field"><label for="name">Ihr Name</label><input id="name" type="text" name="name" value="<?= e($name ?? '') ?>" autocomplete="name" required></div>
    <div class="field"><label for="password">Passwort festlegen</label><input id="password" type="password" name="password" autocomplete="new-password" minlength="12" required><div class="hint">Mindestens 12 Zeichen.</div></div>
    <div class="field"><label for="password_confirm">Passwort wiederholen</label><input id="password_confirm" type="password" name="password_confirm" autocomplete="new-password" required></div>
  <?php elseif ($mode === 'existing'): ?>
    <p class="muted">Für diese Adresse besteht bereits ein Konto. Bestätigen Sie den Beitritt mit Ihrem Passwort.</p>
    <div class="field"><label for="password">Passwort</label><input id="password" type="password" name="password" autocomplete="current-password" required></div>
  <?php else: ?>
    <p class="muted">Sie sind als <?= e($c->user['email']) ?> angemeldet.</p>
  <?php endif ?>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Einladung annehmen</button></div>
</form>
<?php endif ?>
