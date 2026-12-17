<?php $paths = ['contact' => '/contacts/', 'company' => '/companies/', 'lead' => '/leads/', 'opportunity' => '/opportunities/', 'quote' => '/quotes/', 'order' => '/orders/',
    'project' => '/projects/', 'case' => '/cases/', 'contract' => '/contracts/', 'campaign' => '/campaigns/', 'kb' => '/kb/']; ?>
<?= $view->partial('partials/page-header', ['title' => 'Änderungsprotokoll', 'sub' => 'Die letzten 500 Einträge: Anlage, Änderungen, Exporte, Zusammenführungen, Datenschutzanfragen, Einstellungen.']) ?>
<form method="get" class="filters" role="search">
  <label class="visually-hidden" for="aq">Aktion oder Bereich</label><input id="aq" type="search" name="q" value="<?= e($q) ?>" placeholder="z. B. export, contact, privacy">
  <label class="visually-hidden" for="au">Person</label><select id="au" name="user"><option value="">alle Personen</option><?php foreach ($members as $m): ?><option value="<?= (int)$m['id'] ?>"<?= $user === (int)$m['id'] ? ' selected' : '' ?>><?= e($m['name'] ?: $m['email']) ?></option><?php endforeach ?></select>
  <button class="btn" type="submit">Filtern</button>
</form>
<?php if (!$rows): ?><div class="card"><?= $view->partial('partials/empty', ['heading' => 'Keine Einträge', 'text' => 'Für diese Auswahl gibt es keine Protokolleinträge.']) ?></div><?php else: ?>
<div class="table-wrap"><table class="data">
  <thead><tr><th scope="col">Zeit</th><th scope="col">Person</th><th scope="col">Aktion</th><th scope="col">Datensatz</th><th scope="col" class="hide-sm">Details</th></tr></thead>
  <tbody><?php foreach ($rows as $r): ?><tr>
    <td><?= e(fmt_dt($r['created_at'], $c->tz())) ?></td><td><?= e($r['actor'] ?? 'System') ?></td><td><code><?= e($r['action']) ?></code></td>
    <td><?= isset($paths[$r['resource']]) && (int)$r['record_id'] ? '<a href="' . e($c->t($paths[$r['resource']] . (int)$r['record_id'])) . '">' . e($r['resource']) . ' #' . (int)$r['record_id'] . '</a>' : e($r['resource'] . ((int)$r['record_id'] ? ' #' . (int)$r['record_id'] : '')) ?></td>
    <td class="hide-sm small"><?= e(mb_strimwidth((string)($r['meta'] ?? ''), 0, 120, '…')) ?></td></tr><?php endforeach ?></tbody>
</table></div>
<?php endif ?>
