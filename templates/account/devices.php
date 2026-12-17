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
<section class="card" id="kalender" aria-labelledby="h-cal"><h2 id="h-cal">Kalender abonnieren</h2>
  <p class="small">Ihre geplanten Termine, Anrufe und Aufgaben als Kalender-Abo (ICS) für Outlook, Apple Kalender oder Google Kalender. Enthalten sind nur Betreff, Zeit und Firma. Der Kalender aktualisiert sich selbst (je nach Programm alle paar Stunden).</p>
  <?php if ($calUrl): ?><div class="field"><label for="cal-url">Ihr persönlicher Link – bitte geheim halten</label><input id="cal-url" type="text" readonly value="<?= e($calUrl) ?>"></div><?php endif ?>
  <form method="post" action="<?= e($c->t('/devices/calendar')) ?>" class="inline"><?= $c->csrf() ?><button class="btn btn-sm" type="submit"><?= $calendar ? 'Neuen Link erstellen (alter wird ungültig)' : 'Link erstellen' ?></button></form>
  <?php if ($calendar): ?><form method="post" action="<?= e($c->t('/devices/calendar')) ?>" class="inline"><?= $c->csrf() ?><input type="hidden" name="action" value="stop"><button class="btn btn-sm btn-danger" type="submit">Abo beenden</button></form><?php endif ?>
</section>
