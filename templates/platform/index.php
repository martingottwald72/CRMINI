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
        <button class="btn btn-sm" type="submit">Ändern</button></form></td>
    </tr>
  <?php endforeach ?></tbody>
</table></div>
