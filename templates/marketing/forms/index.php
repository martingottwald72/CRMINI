<?= $view->partial('partials/page-header', ['title' => 'Webformulare', 'sub' => 'Formulare für Ihre Website: neue Interessenten (mit Double-Opt-In) oder Service-Anfragen.',
    'actions' => '<a class="btn btn-primary" href="' . e($c->t('/forms/new')) . '">Neues Formular</a>']) ?>
<?php if (!$rows): ?><div class="card"><?= $view->partial('partials/empty', ['heading' => 'Noch keine Webformulare', 'text' => 'Verlinken Sie ein Formular von Ihrer Website – Anfragen landen als Lead oder Ticket direkt im CRM.', 'href' => $c->t('/forms/new'), 'label' => 'Formular anlegen']) ?></div>
<?php else: ?><div class="table-wrap"><table class="data"><thead><tr><th scope="col">Formular</th><th scope="col">Ziel</th><th scope="col" class="num">Eingänge</th><th scope="col">Öffentlicher Link</th><th scope="col"><span class="visually-hidden">Aktionen</span></th></tr></thead><tbody>
<?php foreach ($rows as $r): $url = $base . '/f/' . $r['public_token']; ?><tr>
  <td><a class="row-link" href="<?= e($c->t('/forms/' . $r['id'])) ?>"><?= e($r['name']) ?></a><?= $r['is_active'] ? '' : ' <span class="badge">inaktiv</span>' ?><div class="muted small"><?= $r['campaign_name'] ? 'Kampagne: ' . e($r['campaign_name']) : '' ?></div></td>
  <td><?= $r['target'] === 'case' ? 'Ticket' : 'Lead' . ($r['double_opt_in'] ? ' (Double-Opt-In)' : '') ?></td>
  <td class="num"><?= (int)$r['submissions'] ?><?= $r['target'] === 'lead' ? ' / bestätigt ' . (int)$r['confirmed'] : '' ?></td>
  <td class="small"><code><?= e($url) ?></code></td>
  <td><a class="btn btn-sm" href="<?= e($c->t('/forms/' . $r['id'] . '/embed')) ?>">Auf Website einbinden</a></td></tr><?php endforeach ?>
</tbody></table></div><?php endif ?>
