<?= $view->partial('partials/page-header', ['title' => 'Zielgruppen', 'sub' => 'Gespeicherte Filter – die Treffer werden bei jeder Verwendung neu berechnet.',
    'actions' => '<a class="btn btn-primary" href="' . e($c->t('/segments/new')) . '">Neue Zielgruppe</a>']) ?>
<?php if (!$rows): ?><div class="card"><?= $view->partial('partials/empty', ['heading' => 'Noch keine Zielgruppen', 'text' => 'Beispiel: alle Geschäftsführer in Schleswig-Holstein mit Einwilligung.', 'href' => $c->t('/segments/new'), 'label' => 'Zielgruppe anlegen']) ?></div>
<?php else: ?><div class="table-wrap"><table class="data"><thead><tr><th scope="col">Name</th><th scope="col">Art</th><th scope="col" class="num">Treffer (sichtbar)</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><a class="row-link" href="<?= e($c->t('/segments/' . $r['id'])) ?>"><?= e($r['name']) ?></a><div class="muted small"><?= e($r['description'] ?? '') ?></div></td><td><?= $r['entity'] === 'lead' ? 'Leads' : 'Kontakte' ?></td><td class="num"><?= (int)$r['count'] ?></td></tr><?php endforeach ?>
</tbody></table></div><?php endif ?>
