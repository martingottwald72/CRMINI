<?= $view->partial('partials/page-header', ['title' => 'Mandant anlegen', 'crumb' => ['/platform', 'Plattformbetrieb'],
    'sub' => 'Legt Standardrollen, Team „Vertrieb“ und eine Standard-Pipeline an und lädt die erste Administration ein.']) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<form method="post" action="/platform/tenants" class="form card">
  <?= $c->csrf() ?>
  <div class="field"><label for="name">Name der Organisation</label><input id="name" type="text" name="name" value="<?= e($row['name'] ?? '') ?>" required></div>
  <div class="field"><label for="slug">Kürzel für die Adresse</label><input id="slug" type="text" name="slug" value="<?= e($row['slug'] ?? '') ?>" pattern="[a-z0-9][a-z0-9-]{1,58}"><div class="hint">Kleinbuchstaben, Ziffern, Bindestriche. Leer = aus dem Namen.</div></div>
  <div class="field"><label for="admin_email">E-Mail der ersten Administration</label><input id="admin_email" type="email" name="admin_email" value="<?= e($row['admin_email'] ?? '') ?>" required></div>
  <div class="form-row">
    <div class="field"><label for="status">Start-Status</label><select id="status" name="status"><option value="active">Aktiv</option><option value="trial"<?= ($row['status'] ?? '') === 'trial' ? ' selected' : '' ?>>Testphase</option></select></div>
    <div class="field"><span class="label">Kennzeichnung</span><label class="checks"><span><input type="checkbox" name="is_demo" value="1"<?= !empty($row['is_demo']) ? ' checked' : '' ?>> Testmandant</span></label></div>
  </div>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Anlegen und einladen</button><a class="btn" href="/platform">Abbrechen</a></div>
</form>
