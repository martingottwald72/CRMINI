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
<section class="card" id="agenten" aria-labelledby="h-agent"><h2 id="h-agent">Agenten-Schlüssel (API)</h2>
  <p class="small">Damit können KI-Agenten und Automatisierungen über die <a href="<?= e($server) ?>/api/v1/openapi.json">JSON-API</a> Leads, Unternehmen und Kontakte anlegen und ändern sowie Notizen und Aufgaben dazu erfassen. Ein Schlüssel handelt mit <strong>Ihren</strong> Rechten und sieht nur, was Sie sehen – Angebote, Tickets, Kampagnen und Einstellungen bleiben gesperrt. Jede Änderung steht mit dem Schlüsselnamen im Änderungsprotokoll.</p>
  <?php if ($agentKey): ?><div class="field" role="status"><label for="agent-key">Ihr neuer Schlüssel – wird nur jetzt angezeigt, bitte sicher im Agenten hinterlegen</label><input id="agent-key" type="text" readonly autocomplete="off" spellcheck="false" autofocus value="<?= e($agentKey) ?>"></div>
  <p class="muted small">Verwendung: Kopfzeile <code>Authorization: Bearer …</code>, Serveradresse <code><?= e($server) ?></code>.</p><?php endif ?>
  <form method="post" action="<?= e($c->t('/devices/agent-key')) ?>"><?= $c->csrf() ?>
    <div class="field"><label for="ak-name">Name des Agenten</label><input id="ak-name" name="name" type="text" maxlength="120" required placeholder="z. B. Claude Vertriebsassistent"></div>
    <div class="field"><label for="ak-days">Gültig für</label><select id="ak-days" name="days"><?php foreach ($agentDays as $d): ?><option value="<?= (int)$d ?>"<?= $d === 90 ? ' selected' : '' ?>><?= (int)$d ?> Tage</option><?php endforeach ?></select></div>
    <fieldset class="field"><legend>Rechte</legend>
      <label class="check"><input type="radio" name="access" value="write" checked> Lesen, anlegen und ändern</label>
      <label class="check"><input type="radio" name="access" value="read"> Nur lesen</label>
      <label class="check"><input type="checkbox" name="can_delete" value="1" aria-describedby="ak-del-hint"> Auch löschen erlauben</label>
      <p class="muted small" id="ak-del-hint">Wirkt nur zusammen mit „Lesen, anlegen und ändern“; bei „Nur lesen“ wird Löschen nie erlaubt.</p>
    </fieldset>
    <div><button class="btn btn-sm" type="submit">Schlüssel erstellen</button></div>
  </form>
  <?php if ($agents): ?><div class="table-wrap"><table class="data"><thead><tr><th scope="col">Agent</th><th scope="col">Rechte</th><th scope="col">Zuletzt aktiv</th><th scope="col">Status</th><th scope="col"><span class="visually-hidden">Aktion</span></th></tr></thead><tbody>
  <?php foreach ($agents as $r): $active = !$r['revoked_at'] && $r['expires_at'] > utc_now(); ?><tr><td><?= e($r['name']) ?><div class="muted small">seit <?= e(fmt_dt($r['created_at'], $c->tz(), 'd.m.Y')) ?> · bis <?= e(fmt_dt($r['expires_at'], $c->tz(), 'd.m.Y')) ?></div></td>
  <td><?= !$r['can_write'] ? 'nur lesen' : ($r['can_delete'] ? 'lesen, schreiben, löschen' : 'lesen und schreiben') ?></td>
  <td><?= e(fmt_dt($r['last_used_at'], $c->tz())) ?: '–' ?></td><td><?= $active ? '<span class="badge badge-success">aktiv</span>' : '<span class="badge">' . ($r['revoked_at'] ? 'widerrufen' : 'abgelaufen') . '</span>' ?></td>
  <td><?php if ($active): ?><form method="post" action="<?= e($c->t('/devices/' . $r['id'] . '/revoke')) ?>"><?= $c->csrf() ?><button class="btn btn-sm btn-danger" type="submit">Widerrufen<span class="visually-hidden"> <?= e($r['name']) ?></span></button></form><?php endif ?></td></tr><?php endforeach ?>
  </tbody></table></div><?php endif ?>
</section>
<section class="card" id="kalender" aria-labelledby="h-cal"><h2 id="h-cal">Kalender abonnieren</h2>
  <p class="small">Ihre geplanten Termine, Anrufe und Aufgaben als Kalender-Abo (ICS) für Outlook, Apple Kalender oder Google Kalender. Enthalten sind nur Betreff, Zeit und Firma. Der Kalender aktualisiert sich selbst (je nach Programm alle paar Stunden).</p>
  <?php if ($calUrl): ?><div class="field"><label for="cal-url">Ihr persönlicher Link – bitte geheim halten</label><input id="cal-url" type="text" readonly value="<?= e($calUrl) ?>"></div><?php endif ?>
  <form method="post" action="<?= e($c->t('/devices/calendar')) ?>" class="inline"><?= $c->csrf() ?><button class="btn btn-sm" type="submit"><?= $calendar ? 'Neuen Link erstellen (alter wird ungültig)' : 'Link erstellen' ?></button></form>
  <?php if ($calendar): ?><form method="post" action="<?= e($c->t('/devices/calendar')) ?>" class="inline"><?= $c->csrf() ?><input type="hidden" name="action" value="stop"><button class="btn btn-sm btn-danger" type="submit">Abo beenden</button></form><?php endif ?>
</section>
