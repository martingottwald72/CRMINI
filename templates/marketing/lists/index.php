<?= $view->partial('partials/page-header', ['title' => 'Verteiler', 'sub' => 'Newsletter-Kategorien und Kontaktpools: Kontakte von Hand auswählen, eine Zielgruppe dynamisch einbeziehen oder Abonnenten über einen Mail-Catcher sammeln.',
    'actions' => '<a class="btn btn-primary" href="' . e($c->t('/lists/new')) . '">Neuer Verteiler</a>']) ?>
<?php if (!$rows): ?><div class="card"><?= $view->partial('partials/empty', ['heading' => 'Noch keine Verteiler', 'text' => 'Beispiel: „Kunden-Info“ für alle Bestandskunden oder „Veranstaltungen“ für Interessierte an Events.', 'href' => $c->t('/lists/new'), 'label' => 'Verteiler anlegen']) ?></div>
<?php else: ?><div class="table-wrap"><table class="data"><thead><tr><th scope="col">Name</th><th scope="col">Zielgruppe (dynamisch)</th><th scope="col" class="num">Kontakte (sichtbar)</th><th scope="col" class="num">mit Einwilligung erreichbar</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><a class="row-link" href="<?= e($c->t('/lists/' . $r['id'])) ?>"><?= e($r['name']) ?></a><div class="muted small"><?= e($r['description'] ?? '') ?></div></td>
<td><?= e($r['segment_name'] ?? '–') ?></td><td class="num"><?= (int)$r['reach']['total'] ?></td><td class="num"><?= (int)$r['reach']['reachable'] ?></td></tr><?php endforeach ?>
</tbody></table></div><?php endif ?>
