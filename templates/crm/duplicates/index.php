<?= $view->partial('partials/page-header', ['title' => 'Dubletten', 'sub' => 'Gleiche E-Mail-Adresse oder gleicher Name bei Kontakten, gleicher bereinigter Name bei Unternehmen. Beim Zusammenführen wandern Verlauf, Chancen, Tickets, Verträge, Kampagnen, Schlagwörter und Dateien zum Hauptdatensatz; ein Widerruf der Werbeeinwilligung bleibt bestehen.']) ?>
<div class="filters"><nav class="segmented" aria-label="Art"><?php foreach ($kinds as $k => $label): ?><a href="?kind=<?= e($k) ?>"<?= $k === $kind ? ' aria-current="true"' : '' ?>><?= e($label) ?></a><?php endforeach ?></nav></div>
<?php if (!$groups): ?>
  <div class="card"><?= $view->partial('partials/empty', ['heading' => 'Keine Dubletten gefunden', 'text' => 'In Ihrem Sichtbereich gibt es keine offensichtlichen Doppelungen.']) ?></div>
<?php endif ?>
<?php foreach ($groups as $gi => $g): ?>
<form method="post" action="<?= e($c->t('/duplicates/merge')) ?>" class="card" data-confirm="Ausgewählte Datensätze in den Hauptdatensatz zusammenführen? Das lässt sich nicht rückgängig machen.">
  <?= $c->csrf() ?><input type="hidden" name="kind" value="<?= e($kind) ?>">
  <fieldset><legend><?php if ($kind === 'contact'): $sameMail = count(array_unique(array_map(fn($r) => mb_strtolower((string)$r['email']), $g))) === 1; ?><?= $sameMail ? e($g[0]['email']) : 'Gleicher Name: ' . e(trim($g[0]['first_name'] . ' ' . $g[0]['last_name'])) . ' (verschiedene Adressen – bitte prüfen)' ?><?php else: ?><?= e($g[0]['name']) ?><?php endif ?> · <?= count($g) ?> Einträge</legend>
  <div class="table-wrap"><table class="data">
    <thead><tr><th scope="col">Hauptdatensatz</th><th scope="col">Übernehmen</th><th scope="col">Eintrag</th><th scope="col">Angelegt</th></tr></thead>
    <tbody><?php foreach ($g as $i => $r): $label = $kind === 'contact' ? trim($r['first_name'] . ' ' . $r['last_name']) : $r['name'] . ($r['city'] ? ', ' . $r['city'] : ''); ?>
      <tr><td><input type="radio" name="primary_id" value="<?= (int)$r['id'] ?>" id="p-<?= $gi ?>-<?= $i ?>"<?= $i === 0 ? ' checked' : '' ?>><label class="visually-hidden" for="p-<?= $gi ?>-<?= $i ?>"><?= e($label) ?> als Hauptdatensatz</label></td>
        <td><input type="checkbox" name="ids[]" value="<?= (int)$r['id'] ?>" id="d-<?= $gi ?>-<?= $i ?>"<?= $i > 0 ? ' checked' : '' ?>><label class="visually-hidden" for="d-<?= $gi ?>-<?= $i ?>"><?= e($label) ?> übernehmen</label></td>
        <td><a href="<?= e($c->t(($kind === 'contact' ? '/contacts/' : '/companies/') . $r['id'])) ?>"><?= e($label) ?></a><?= $kind === 'contact' && $r['email'] ? ' <span class="meta">' . e($r['email']) . '</span>' : '' ?></td>
        <td><?= e(fmt_dt($r['created_at'], $c->tz(), 'd.m.Y')) ?></td></tr>
    <?php endforeach ?></tbody>
  </table></div></fieldset>
  <button class="btn btn-primary" type="submit">Zusammenführen</button>
</form>
<?php endforeach ?>
