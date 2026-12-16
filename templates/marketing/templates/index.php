<?= $view->partial('partials/page-header', ['title' => 'E-Mail-Vorlagen', 'sub' => 'Platzhalter: {{first_name}}, {{last_name}}, {{company}}, {{tenant}}. Ein Abmeldelink wird bei Werbe-Mails automatisch angefügt.',
    'actions' => '<a class="btn btn-primary" href="' . e($c->t('/templates/new')) . '">Neue Vorlage</a>']) ?>
<?php if (!$rows): ?><div class="card"><?= $view->partial('partials/empty', ['heading' => 'Keine Vorlagen', 'text' => 'Vorlagen werden in Kampagnenabläufen und Workflows verwendet.', 'href' => $c->t('/templates/new'), 'label' => 'Vorlage anlegen']) ?></div>
<?php else: ?><div class="table-wrap"><table class="data"><thead><tr><th scope="col">Name</th><th scope="col">Betreff</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><a class="row-link" href="<?= e($c->t('/templates/' . $r['id'])) ?>"><?= e($r['name']) ?></a></td><td><?= e($r['subject']) ?></td></tr><?php endforeach ?>
</tbody></table></div><?php endif ?>
