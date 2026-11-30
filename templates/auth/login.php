<h1>Anmelden</h1>
<p class="muted">Melden Sie sich mit Ihrer E-Mail-Adresse an.</p>
<?= $view->partial('partials/flash', ['error' => $error ?? null]) ?>
<form method="post" action="/login" class="form" novalidate>
  <?= $c->csrf() ?>
  <div class="field"><label for="email">E-Mail-Adresse</label><input id="email" type="email" name="email" value="<?= e($email) ?>" autocomplete="username" required autofocus></div>
  <div class="field"><label for="password">Passwort</label><input id="password" type="password" name="password" autocomplete="current-password" required></div>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Anmelden</button></div>
</form>
<p class="muted small">Noch kein Zugang? Der Zugang erfolgt ausschließlich über eine Einladung Ihrer Administration.</p>
