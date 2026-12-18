<?php use App\Sales\DocTemplates; ?>
<?= $view->partial('partials/page-header', ['title' => 'Dokumentvorlagen', 'sub' => 'Gestaltung der Kundendokumente: Logo, Farbe, Schrift, Absender, Texte und Fußzeile. Die Standardvorlage gilt für alle Angebote ohne eigene Auswahl.',
    'actions' => '<a class="btn btn-primary" href="' . e($c->t('/document-templates/new?kind=quote')) . '">Neue Vorlage</a>']) ?>
<?php if (!$rows): ?><div class="card"><?= $view->partial('partials/empty', ['heading' => 'Noch keine Vorlage', 'text' => 'Ohne Vorlage nutzen Angebote Absender, Bedingungen und Fußzeile aus den Einstellungen und das Logo des Mandanten. Mit einer Vorlage gestaltest du Logo-Position, Farbe, Schrift, Einleitung, Schlusstext und eine dreispaltige Fußzeile.', 'href' => $c->t('/document-templates/new?kind=quote'), 'label' => 'Erste Vorlage anlegen']) ?></div>
<?php else: ?><div class="table-wrap"><table class="data"><caption class="visually-hidden">Dokumentvorlagen</caption>
<thead><tr><th scope="col">Name</th><th scope="col">Für</th><th scope="col">Geändert</th><th scope="col"><span class="visually-hidden">Aktionen</span></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr>
  <td><a class="row-link" href="<?= e($c->t('/document-templates/' . $r['id'])) ?>"><?= e($r['name']) ?></a><?= (int)$r['is_default'] ? ' <span class="badge badge-accent">Standard</span>' : '' ?></td>
  <td><?= e(DocTemplates::KINDS[$r['kind']][0] ?? $r['kind']) ?></td>
  <td><?= e(fmt_dt($r['updated_at'], $c->tz())) ?></td>
  <td>
    <?php if (!(int)$r['is_default']): ?><form method="post" action="<?= e($c->t('/document-templates/' . $r['id'] . '/default')) ?>" class="inline-form"><?= $c->csrf() ?><button class="btn btn-sm" type="submit">Als Standard</button></form><?php endif ?>
    <form method="post" action="<?= e($c->t('/document-templates/' . $r['id'] . '/copy')) ?>" class="inline-form"><?= $c->csrf() ?><button class="btn btn-sm" type="submit">Kopieren</button></form>
  </td></tr><?php endforeach ?>
</tbody></table></div><?php endif ?>
