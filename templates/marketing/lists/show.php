<?php
use App\Marketing\Consent;
$base = $c->t('/lists/' . $list['id']);
?>
<?= $view->partial('partials/page-header', ['title' => $list['name'], 'crumb' => [$c->t('/lists'), 'Verteiler'],
    'sub' => e($list['description'] ?? ''),
    'actions' => '<form method="post" action="' . e($base . '/delete') . '" data-confirm="Verteiler „' . e($list['name']) . '“ löschen? Die Kontakte selbst bleiben erhalten.">' . $c->csrf() . '<button class="btn btn-danger" type="submit">Löschen</button></form>']) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<div class="kpis">
  <div class="kpi"><div class="value"><?= (int)$reach['total'] ?></div><div class="label">Empfänger (sichtbar, ohne Abmeldungen)</div></div>
  <div class="kpi"><div class="value"><?= (int)$reach['reachable'] ?></div><div class="label">mit Werbeeinwilligung erreichbar</div></div>
  <?php if ($segment): ?><div class="kpi"><div class="value"><?= (int)$segmentCount ?></div><div class="label">davon aus Zielgruppe „<?= e($segment['name']) ?>“</div></div><?php endif ?>
</div>

<section class="card" aria-labelledby="h-members"><h2 id="h-members">Kontakte im Verteiler</h2>
  <?php if ($hidden): ?><p class="small muted"><?= (int)$hidden ?> weitere Kontakt(e) außerhalb Ihres Sichtbereichs.</p><?php endif ?>
  <?php if (!$members): ?><p class="muted">Noch keine Kontakte von Hand aufgenommen. Wählen Sie unten aus.</p>
  <?php else: ?>
  <form method="post" action="<?= e($base . '/members/remove') ?>">
    <?= $c->csrf() ?>
    <div class="table-wrap"><table class="data"><thead><tr><th scope="col"><span class="visually-hidden">Auswahl</span></th><th scope="col">Name</th><th scope="col">Firma</th><th scope="col">E-Mail</th><th scope="col">Einwilligung</th><th scope="col">Status</th></tr></thead><tbody>
    <?php foreach ($members as $m): $n = trim($m['first_name'] . ' ' . $m['last_name']); ?>
      <tr><td><?php if (!$m['unsubscribed_at']): ?><input type="checkbox" name="contact_ids[]" value="<?= (int)$m['id'] ?>" aria-label="<?= e($n) ?> auswählen"><?php endif ?></td>
        <td><a href="<?= e($c->t('/contacts/' . $m['id'])) ?>"><?= e($n) ?></a></td><td><?= e($m['company_name'] ?? '') ?></td><td><?= e($m['email'] ?? '') ?></td>
        <td class="small"><?= e(Consent::STATUS[$m['email_consent']] ?? '–') ?><?= $m['do_not_contact'] ? ' · Sperrvermerk' : '' ?></td>
        <td><?= $m['unsubscribed_at'] ? '<span class="badge badge-warning">abgemeldet ' . e(fmt_dt($m['unsubscribed_at'], $c->tz(), 'd.m.Y')) . '</span>' : '<span class="badge badge-success">aktiv</span>' ?></td></tr>
    <?php endforeach ?>
    </tbody></table></div>
    <div class="form-actions"><button class="btn btn-sm" type="submit" name="mode" value="remove">Ausgewählte entfernen</button>
      <button class="btn btn-sm" type="submit" name="mode" value="unsubscribe">Als abgemeldet kennzeichnen</button></div>
  </form>
  <?php endif ?>
</section>

<section class="card" aria-labelledby="h-pick" id="auswahl"><h2 id="h-pick">Kontakte auswählen</h2>
  <form method="get" action="<?= e($base) ?>#auswahl" class="filters">
    <input type="hidden" name="pick" value="1">
    <label class="visually-hidden" for="pq">Suche</label><input id="pq" type="search" name="q" value="<?= e($filter['q']) ?>" placeholder="Name, E-Mail oder Firma">
    <label class="visually-hidden" for="pc">Ort</label><input id="pc" type="text" name="city" value="<?= e($filter['city']) ?>" placeholder="Ort">
    <label class="visually-hidden" for="pt">Schlagwort</label><select id="pt" name="tag"><option value="">– Schlagwort –</option><?php foreach ($tags as $t): ?><option<?= $filter['tag'] === $t['name'] ? ' selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach ?></select>
    <label class="visually-hidden" for="pk">Einwilligung</label><select id="pk" name="consent"><option value="granted"<?= $filter['consent'] === 'granted' ? ' selected' : '' ?>>nur mit Einwilligung</option><option value="all"<?= $filter['consent'] !== 'granted' ? ' selected' : '' ?>>alle Kontakte</option></select>
    <button class="btn btn-sm" type="submit">Suchen</button>
  </form>
  <?php if ($c->req->q('pick')): ?>
    <?php if (!$candidates): ?><p class="muted">Keine passenden Kontakte (oder alle bereits im Verteiler).</p>
    <?php else: ?>
    <form method="post" action="<?= e($base . '/members') ?>">
      <?= $c->csrf() ?>
      <div class="table-wrap"><table class="data"><thead><tr><th scope="col"><span class="visually-hidden">Auswahl</span></th><th scope="col">Name</th><th scope="col">Firma</th><th scope="col">E-Mail</th><th scope="col">Einwilligung</th></tr></thead><tbody>
      <?php foreach ($candidates as $k): $n = trim($k['first_name'] . ' ' . $k['last_name']); ?>
        <tr><td><input type="checkbox" name="contact_ids[]" value="<?= (int)$k['id'] ?>" aria-label="<?= e($n) ?> auswählen"></td><td><?= e($n) ?></td><td><?= e($k['company_name'] ?? '') ?></td><td><?= e($k['email']) ?></td><td class="small"><?= e(Consent::STATUS[$k['email_consent']] ?? '–') ?></td></tr>
      <?php endforeach ?>
      </tbody></table></div>
      <?php if ($candTotal > count($candidates)): ?><p class="small muted">Angezeigt: <?= count($candidates) ?> von <?= (int)$candTotal ?> Treffern.</p><?php endif ?>
      <div class="form-actions"><button class="btn btn-primary btn-sm" type="submit">Ausgewählte aufnehmen</button></div>
    </form>
    <form method="post" action="<?= e($base . '/members') ?>" data-confirm="Alle <?= (int)$candTotal ?> Treffer aufnehmen?">
      <?= $c->csrf() ?><input type="hidden" name="all" value="1">
      <?php foreach ($filter as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach ?>
      <button class="btn btn-sm" type="submit">Alle <?= (int)$candTotal ?> Treffer aufnehmen</button>
    </form>
    <?php endif ?>
  <?php else: ?><p class="small muted">Suchen Sie nach Kontakten, um sie auszuwählen. Ohne Suchbegriff werden alle Kontakte mit Einwilligung angezeigt.</p><?php endif ?>
</section>

<section class="card" aria-labelledby="h-settings"><h2 id="h-settings">Einstellungen</h2>
  <form method="post" action="<?= e($base) ?>" class="form">
    <?= $c->csrf() ?><input type="hidden" name="version" value="<?= (int)$row['version'] ?>">
    <?= $view->partial('partials/fields', ['row' => $row, 'fields' => [
        ['name', 'Name', 'text', 'required' => true, 'max' => 120, 'half' => true],
        ['segment_id', 'Zielgruppe dynamisch einbeziehen', 'select', 'options' => $segments, 'empty' => '– keine –', 'half' => true],
        ['description', 'Beschreibung (intern)', 'text', 'max' => 255],
        ['public_name', 'Name für Abonnenten (Themenauswahl)', 'text', 'max' => 120, 'half' => true, 'hint' => 'Leer: wie der Name. Erscheint im Mail-Catcher und auf der Bestätigungsseite.'],
        ['public_description', 'Kurzbeschreibung für Abonnenten', 'text', 'max' => 255, 'half' => true, 'hint' => 'z. B. „einmal im Monat, Neuigkeiten und Termine“.'],
    ]]) ?>
    <div class="form-actions"><button class="btn" type="submit">Speichern</button><a class="btn-link small" href="<?= e($c->t('/segments')) ?>">Zielgruppen verwalten</a></div>
  </form>
</section>
