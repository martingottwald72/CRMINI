<?= $view->partial('partials/page-header', ['title' => 'Nutzer & Rollen', 'sub' => 'Kontenverwaltung ist getrennt vom Zugriff auf CRM-Daten. Änderungen wirken ab der nächsten Anfrage.']) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<div class="grid grid-2">
  <section class="card" aria-labelledby="h-invite">
    <h2 id="h-invite">Person einladen</h2>
    <form method="post" action="<?= e($c->t('/admin/invitations')) ?>" class="form">
      <?= $c->csrf() ?>
      <div class="field"><label for="inv-email">E-Mail-Adresse</label><input id="inv-email" type="email" name="email" required></div>
      <div class="field"><label for="inv-role">Rolle</label><select id="inv-role" name="role_id">
        <?php foreach ($roles as $r): ?><option value="<?= (int)$r['id'] ?>"<?= $r['role_key'] === 'consultant' ? ' selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach ?></select></div>
      <div class="form-actions"><button class="btn btn-primary" type="submit">Einladung senden</button></div>
      <p class="muted small">Der Link ist <?= (int)$c->app->cfg['invitation_ttl_hours'] ?> Stunden gültig, einmalig verwendbar und nur für diese Adresse und diesen Mandanten.</p>
    </form>
  </section>
  <section class="card" aria-labelledby="h-open">
    <h2 id="h-open">Offene Einladungen</h2>
    <?php if (!$invitations): ?><p class="muted">Keine offenen Einladungen.</p><?php else: ?>
    <ul class="task-list"><?php foreach ($invitations as $i): $expired = $i['expires_at'] < utc_now(); ?>
      <li><div class="grow"><strong><?= e($i['email']) ?></strong>
        <div class="meta"><?= e($i['role_name']) ?> · <?= $expired ? '<span class="overdue">abgelaufen</span>' : 'gültig bis ' . e(fmt_dt($i['expires_at'], $c->tz())) ?> · Versand: <?= $i['send_status'] === 'accepted' ? 'vom Mailserver angenommen' : ($i['send_status'] === 'failed' ? '<span class="overdue">fehlgeschlagen</span>' : 'ausstehend') ?></div></div>
        <form method="post" action="<?= e($c->t('/admin/invitations/' . $i['id'] . '/reissue')) ?>"><?= $c->csrf() ?><button class="btn btn-sm" type="submit">Neu ausstellen</button></form>
        <form method="post" action="<?= e($c->t('/admin/invitations/' . $i['id'] . '/revoke')) ?>" data-confirm="Einladung widerrufen?"><?= $c->csrf() ?><button class="btn btn-sm btn-danger" type="submit">Widerrufen</button></form>
      </li>
    <?php endforeach ?></ul>
    <?php endif ?>
  </section>
</div>

<section class="card" aria-labelledby="h-members">
  <h2 id="h-members">Mitglieder</h2>
  <div class="table-wrap"><table class="data">
    <thead><tr><th scope="col">Person</th><th scope="col">Rollen</th><th scope="col">Teams</th><th scope="col">Status</th><th scope="col"><span class="visually-hidden">Aktion</span></th></tr></thead>
    <tbody><?php foreach ($members as $m): $fid = 'm-' . (int)$m['id']; ?>
      <tr>
        <td><strong><?= e($m['name']) ?></strong><div class="muted small"><?= e($m['email']) ?></div></td>
        <td><div class="checks"><?php foreach ($roles as $r): ?><label><input form="<?= $fid ?>" type="checkbox" name="role_ids[]" value="<?= (int)$r['id'] ?>"<?= in_array((int)$r['id'], $roleMap[$m['id']] ?? [], true) ? ' checked' : '' ?>> <?= e($r['name']) ?></label><?php endforeach ?></div></td>
        <td><div class="checks"><?php foreach ($teams as $tm): ?><label><input form="<?= $fid ?>" type="checkbox" name="team_ids[]" value="<?= (int)$tm['id'] ?>"<?= in_array((int)$tm['id'], $teamMap[$m['id']] ?? [], true) ? ' checked' : '' ?>> <?= e($tm['name']) ?></label><?php endforeach ?></div></td>
        <td><label class="visually-hidden" for="<?= $fid ?>-status">Status</label><select id="<?= $fid ?>-status" form="<?= $fid ?>" name="status"><option value="active"<?= $m['status'] === 'active' ? ' selected' : '' ?>>Aktiv</option><option value="suspended"<?= $m['status'] === 'suspended' ? ' selected' : '' ?>>Gesperrt</option></select></td>
        <td><form id="<?= $fid ?>" method="post" action="<?= e($c->t('/admin/members/' . $m['id'])) ?>"><?= $c->csrf() ?><button class="btn btn-sm" type="submit">Speichern<span class="visually-hidden"> für <?= e($m['name']) ?></span></button></form></td>
      </tr>
    <?php endforeach ?></tbody>
  </table></div>
</section>

<section class="card" aria-labelledby="h-teams">
  <h2 id="h-teams">Teams</h2>
  <p><?= $teams ? e(implode(', ', array_column($teams, 'name'))) : 'Noch keine Teams.' ?></p>
  <form method="post" action="<?= e($c->t('/admin/teams')) ?>" class="filters"><?= $c->csrf() ?>
    <label for="team-name">Neues Team</label><input id="team-name" type="text" name="name" maxlength="100" required>
    <button class="btn btn-sm" type="submit">Anlegen</button></form>
</section>
