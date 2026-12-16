<?= $view->partial('partials/page-header', ['title' => 'Apps & Geräte', 'sub' => 'CRMini für Mac, iPhone und iPad arbeitet auch offline und gleicht sich automatisch mit dieser Web-Version ab.']) ?>
<section class="card" aria-labelledby="h-conn"><h2 id="h-conn">App verbinden</h2>
  <ol class="small"><li>App „CRMini“ öffnen.</li><li>Serveradresse eingeben: <code><?= e($server) ?></code></li><li>Mit E-Mail und Passwort anmelden, Mandant „<?= e($c->tenant['name']) ?>“ wählen.</li></ol>
  <p class="muted small">Jedes Gerät erhält einen eigenen Zugangsschlüssel (180 Tage gültig). Die App sieht genau die Daten, die Sie auch hier sehen.</p></section>
<section class="card" aria-labelledby="h-dev"><h2 id="h-dev">Angemeldete Geräte</h2>
<?php if (!$rows): ?><p class="muted">Noch keine Geräte angemeldet.</p><?php else: ?><div class="table-wrap"><table class="data"><thead><tr><th scope="col">Gerät</th><th scope="col">Zuletzt aktiv</th><th scope="col">Status</th><th scope="col"><span class="visually-hidden">Aktion</span></th></tr></thead><tbody>
<?php foreach ($rows as $r): $active = !$r['revoked_at'] && $r['expires_at'] > utc_now(); ?><tr><td><?= e($r['name']) ?><div class="muted small"><?= e($r['platform'] ?? '') ?> · seit <?= e(fmt_dt($r['created_at'], $c->tz(), 'd.m.Y')) ?></div></td>
<td><?= e(fmt_dt($r['last_used_at'], $c->tz())) ?: '–' ?></td><td><?= $active ? '<span class="badge badge-success">aktiv</span>' : '<span class="badge">abgemeldet</span>' ?></td>
<td><?php if ($active): ?><form method="post" action="<?= e($c->t('/devices/' . $r['id'] . '/revoke')) ?>"><?= $c->csrf() ?><button class="btn btn-sm btn-danger" type="submit">Abmelden<span class="visually-hidden"> <?= e($r['name']) ?></span></button></form><?php endif ?></td></tr><?php endforeach ?>
</tbody></table></div><?php endif ?></section>
