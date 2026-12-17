<?php
use App\Service\Cases;
$tabs = ['open' => 'Offen', 'mine' => 'Mir zugewiesen', 'unassigned' => 'Nicht zugewiesen', 'breached' => 'SLA verletzt', 'reopened' => 'Wieder geöffnet', 'resolved' => 'Gelöst', 'all' => 'Alle'];
$pb = ['urgent' => 'badge-danger', 'high' => 'badge-warning', 'normal' => '', 'low' => ''];
$actions = $c->authz()->has('case.create') ? '<a class="btn btn-primary" href="' . e($c->t('/cases/new')) . '">Neues Ticket</a>' : '';
$actions .= $c->authz()->has('reports.read') ? '<a class="btn" href="' . e($c->t('/service/kennzahlen')) . '">Kennzahlen</a>' : '';
$actions .= $c->authz()->has('service.admin') ? '<a class="btn" href="' . e($c->t('/service/mailboxes')) . '">Postfächer</a>' : '';
?>
<?= $view->partial('partials/page-header', ['title' => 'Tickets', 'sub' => 'Kundenanliegen aus E-Mail, Telefon und Webformular – sortiert nach Dringlichkeit und Frist.', 'actions' => $actions . ($c->authz()->has('case.export') ? '<a class="btn" href="' . e($c->t('/export/cases')) . '">CSV-Export</a>' : '')]) ?>
<form class="filters" method="get">
  <nav class="segmented" aria-label="Ansicht"><?php foreach ($tabs as $k => $l): ?><a href="?view=<?= e($k) ?>"<?= $tab === $k ? ' aria-current="true"' : '' ?>><?= e($l) ?></a><?php endforeach ?></nav>
  <input type="hidden" name="view" value="<?= e($tab) ?>">
  <label class="visually-hidden" for="area">Bereich</label><select id="area" name="area"><option value="">Alle Bereiche</option><?php foreach ($areas as $a): ?><option value="<?= (int)$a['id'] ?>"<?= $area === (int)$a['id'] ? ' selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach ?></select>
  <label class="visually-hidden" for="q">Suche</label><input id="q" type="search" name="q" value="<?= e($q) ?>" placeholder="Betreff, Nummer, E-Mail">
  <button class="btn" type="submit">Filtern</button>
</form>
<?php if (!$rows): ?><div class="card"><?= $view->partial('partials/empty', ['heading' => 'Keine Tickets in dieser Ansicht', 'text' => 'Neue Anfragen kommen per E-Mail-Eingang, Webformular, App oder manuell hinzu.', 'href' => null, 'label' => '']) ?></div>
<?php else: ?><div class="table-wrap"><table class="data"><thead><tr><th scope="col">Ticket</th><th scope="col">Status</th><th scope="col">Priorität</th><th scope="col" class="hide-sm">Zuständig</th><th scope="col">Frist</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr>
  <td><a class="row-link" href="<?= e($c->t('/cases/' . $r['id'])) ?>"><?= e($r['number']) ?> · <?= e($r['subject']) ?></a><div class="muted small"><?= e($r['company_name'] ?? $r['requester_email'] ?? '') ?><?= $r['area_name'] ? ' · ' . e($r['area_name']) : '' ?> · <?= e(Cases::CHANNEL[$r['channel']] ?? '') ?></div></td>
  <td><span class="badge"><?= e(Cases::STATUS[$r['status']]) ?></span></td>
  <td><span class="badge <?= $pb[$r['priority']] ?>"><?= e(Cases::PRIORITY[$r['priority']]) ?></span></td>
  <td class="hide-sm"><?= e($r['assignee_name'] ?? '–') ?></td>
  <td><?= $view->partial('service/cases/_sla', ['case' => $r]) ?></td></tr><?php endforeach ?>
</tbody></table></div><?php endif ?>
