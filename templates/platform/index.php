<?php use App\Platform\PlatformController; ?>
<?= $view->partial('partials/page-header', ['title' => 'Plattformbetrieb', 'sub' => 'Mandanten verwalten. Diese Rolle gewährt keinen Zugriff auf CRM-Daten der Mandanten.',
    'actions' => '<a class="btn btn-primary" href="/platform/tenants/new">Mandant anlegen</a>']) ?>
<div class="table-wrap"><table class="data">
  <thead><tr><th scope="col">Mandant</th><th scope="col">Kürzel</th><th scope="col">Tarif</th><th scope="col" class="num">Aktive Mitglieder</th><th scope="col">Status</th></tr></thead>
  <tbody><?php foreach ($rows as $r): ?>
    <tr>
      <td><strong><?= e($r['name']) ?></strong><?php if ($r['is_demo']): ?> <span class="badge badge-warning">Testmandant</span><?php endif ?><div class="muted small">angelegt <?= e(fmt_dt($r['created_at'], 'Europe/Berlin', 'd.m.Y')) ?></div></td>
      <td><code><?= e($r['slug']) ?></code></td><td><?= e($r['plan']) ?></td><td class="num"><?= (int)$r['members'] ?></td>
      <td><form method="post" action="/platform/tenants/<?= (int)$r['id'] ?>/status" class="filters"><?= $c->csrf() ?>
        <label class="visually-hidden" for="st-<?= (int)$r['id'] ?>">Status für <?= e($r['name']) ?></label>
        <select id="st-<?= (int)$r['id'] ?>" name="status"><?php foreach (PlatformController::STATUS as $k => $l): ?><option value="<?= e($k) ?>"<?= $r['status'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select>
        <button class="btn btn-sm" type="submit">Ändern</button></form>
        <?php if (\App\Tenancy\TenantDeleter::blocker($r) === null): ?><a class="btn-link small btn-danger" href="/platform/tenants/<?= (int)$r['id'] ?>/delete">Endgültig löschen …<span class="visually-hidden"> (<?= e($r['name']) ?>)</span></a><?php endif ?></td>
    </tr>
  <?php endforeach ?></tbody>
</table></div>
<section class="card" id="logo" aria-labelledby="h-plogo"><h2 id="h-plogo">Standardlogo</h2>
  <p class="muted small">Erscheint oben links auf Seiten ohne Mandant: Anmeldung, Mandantenwahl und Fehlerseiten vor der Anmeldung. Mandanten legen ihr eigenes Logo unter Einstellungen fest; Seiten eines Mandanten zeigen nie das Standardlogo. SVG, PNG, JPG, GIF oder WebP, höchstens 1 MB.</p>
  <?php $plogo = \App\Support\Logo::platformKey($c); ?>
  <?php if ($plogo !== ''): ?><div class="logo-preview"><img src="/logo/<?= e(str_replace('.', '-', $plogo)) ?>" alt="Aktuelles Standardlogo"></div><?php endif ?>
  <form method="post" action="/platform/logo" enctype="multipart/form-data" class="filters"><?= $c->csrf() ?>
    <label for="pl-f">Logodatei</label>
    <input id="pl-f" type="file" name="logo" accept=".svg,.png,.jpg,.jpeg,.gif,.webp,image/svg+xml,image/png,image/jpeg,image/gif,image/webp" required>
    <button class="btn btn-sm btn-primary" type="submit">Standardlogo hochladen</button></form>
  <?php if ($plogo !== ''): ?>
  <form method="post" action="/platform/logo" class="inline-form"><?= $c->csrf() ?><input type="hidden" name="remove_logo" value="1"><button class="btn-link small" type="submit">Standardlogo entfernen</button></form>
  <?php endif ?>
</section>
