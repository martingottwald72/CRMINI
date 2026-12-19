<?php use App\Marketing\FormDesigner; ?>
<?= $view->partial('partials/page-header', ['title' => 'Formulare', 'sub' => 'Eigene Formulare für Ihre Website gestalten: Anfragen, Anmeldungen, Umfragen und Tests – mit Bereichen und Seitenumbrüchen.',
    'actions' => '<a class="btn" href="' . e($c->t('/newsletters/catchers')) . '">Mail-Catcher (Newsletter)</a><a class="btn btn-primary" href="' . e($c->t('/forms/new')) . '">Neues Formular</a>']) ?>
<?php if (!$rows): ?><div class="card"><?= $view->partial('partials/empty', ['heading' => 'Noch keine Formulare', 'text' => 'Gestalten Sie ein Formular und binden Sie es auf Ihrer Website ein – Eingänge landen als Lead, Ticket oder als Ergebnis direkt im CRM.', 'href' => $c->t('/forms/new'), 'label' => 'Formular anlegen']) ?></div>
<?php else: ?><div class="table-wrap"><table class="data"><thead><tr><th scope="col">Formular</th><th scope="col">Art</th><th scope="col">Eingänge werden</th><th scope="col" class="num">Eingänge</th><th scope="col">Öffentlicher Link</th><th scope="col"><span class="visually-hidden">Aktionen</span></th></tr></thead><tbody>
<?php foreach ($rows as $r): $url = $base . '/f/' . $r['public_token']; ?><tr>
  <td><a class="row-link" href="<?= e($c->t('/forms/' . $r['id'])) ?>"><?= e($r['name']) ?></a><?= $r['is_active'] ? '' : ' <span class="badge">inaktiv</span>' ?><div class="muted small"><?= $r['campaign_name'] ? 'Kampagne: ' . e($r['campaign_name']) : '' ?></div></td>
  <td><?= e(FormDesigner::MODES[$r['mode']] ?? 'Formular') ?></td>
  <td><?= e(['lead' => 'Lead' . ($r['double_opt_in'] ? ' (Double-Opt-In)' : ''), 'case' => 'Ticket', 'store' => 'Ergebnisse'][$r['target']] ?? $r['target']) ?></td>
  <td class="num"><?= (int)$r['submissions'] ?><?= $r['target'] === 'lead' ? ' / bestätigt ' . (int)$r['confirmed'] : '' ?></td>
  <td class="small"><code><?= e($url) ?></code></td>
  <td class="nowrap"><a class="btn btn-sm" href="<?= e($c->t('/forms/' . $r['id'] . '/results')) ?>">Ergebnisse</a> <a class="btn btn-sm" href="<?= e($c->t('/forms/' . $r['id'] . '/embed')) ?>">Auf Website einbinden</a></td></tr><?php endforeach ?>
</tbody></table></div><?php endif ?>
