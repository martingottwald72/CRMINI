<?= $view->partial('partials/page-header', ['title' => $a['title'], 'crumb' => [$c->t('/kb'), 'Wissensdatenbank'], 'sub' => e($a['category'] ?? '') . ' · ' . e(\App\Web\KbController::STATUS[$a['status']]),
    'actions' => $canEdit ? '<a class="btn" href="' . e($c->t('/kb/' . $a['id'] . '/edit')) . '">Bearbeiten</a>' : '']) ?>
<article class="card"><div class="body"><?= nl2br(e($a['body'])) ?></div></article>
<form method="post" action="<?= e($c->t('/kb/' . $a['id'] . '/vote')) ?>" class="filters"><?= $c->csrf() ?><span>War der Artikel hilfreich?</span><button class="btn btn-sm" name="helpful" value="1" type="submit">Ja</button><button class="btn btn-sm" name="helpful" value="0" type="submit">Nein</button></form>
