<?php
$step = static fn(bool $done, string $title, string $text, string $href, string $label) => '<li class="' . ($done ? 'done' : '') . '"><span class="flow-mark" aria-hidden="true">' . ($done ? '✓' : '') . '</span><div><strong>'
    . e($title) . '</strong>' . ($done ? ' <span class="visually-hidden">(erledigt)</span>' : '') . '<div class="small muted">' . e($text) . '</div><a class="btn btn-sm" href="' . e($href) . '">' . e($label) . '</a></div></li>';
?>
<?= $view->partial('partials/page-header', ['title' => 'Mail-Catcher', 'crumb' => [$c->t('/newsletters'), 'Newsletter'],
    'sub' => 'Anmeldeformulare für Ihre Newsletter – immer mit Double-Opt-In. Abonnenten wählen ihre Themen selbst.',
    'actions' => '<a class="btn btn-primary" href="' . e($c->t('/forms/new?preset=catcher')) . '">Neuer Mail-Catcher</a>']) ?>
<section class="card" aria-labelledby="h-flow"><h2 id="h-flow">So entsteht Ihr Newsletter-Ablauf</h2>
  <ol class="flow">
    <?= $step($steps['lists'] > 0, '1. Newsletter-Kategorien anlegen', 'Jede Kategorie ist ein Verteiler, z. B. „Allgemeiner Newsletter“, „Veranstaltungen“, „Fachartikel“. Der Name für Abonnenten ist frei wählbar.', $c->t('/lists/new'), 'Kategorie anlegen') ?>
    <?= $step($steps['catchers'] > 0, '2. Mail-Catcher bauen', 'Der einfachste: nur E-Mail, Hinweistext, Absenden. Oder mit Namen und Themenwahl im Formular.', $c->t('/forms/new?preset=catcher'), 'Mail-Catcher anlegen') ?>
    <?= $step($steps['catchers'] > 0, '3. Auf der Website einbinden', 'HTML-Code oder iframe kopieren – wie bei den übrigen Formularen.', $rows ? $c->t('/forms/' . $rows[0]['id'] . '/embed') : $c->t('/forms/new?preset=catcher'), 'Einbinden') ?>
    <?= $step($steps['subscribers'] > 0, '4. Abonnenten bestätigen und wählen Themen', 'Auf der Bestätigungsseite wählen sie ihre Kategorien (Standard: allgemeiner Newsletter). Danach sind sie Kontakte mit Werbeeinwilligung im Verteiler.', $c->t('/lists'), 'Verteiler ansehen') ?>
    <?= $step($steps['newsletters'] > 0, '5. Newsletter anlegen', 'Text gestalten und die Kategorien als Empfänger wählen.', $c->t('/newsletters/new'), 'Newsletter anlegen') ?>
    <?= $step($steps['sent'] > 0, '6. An Interessierte versenden', 'Testmail senden, Versand planen – es erhalten nur bestätigte Abonnenten der gewählten Kategorien eine Mail.', $c->t('/newsletters'), 'Zu den Newslettern') ?>
  </ol>
</section>
<section class="card" aria-labelledby="h-catchers"><h2 id="h-catchers">Ihre Mail-Catcher</h2>
<?php if (!$rows): ?><p class="muted">Noch kein Mail-Catcher angelegt.</p>
<?php else: ?><div class="table-wrap"><table class="data"><thead><tr><th scope="col">Mail-Catcher</th><th scope="col" class="num">Anmeldungen</th><th scope="col" class="num">bestätigt</th><th scope="col">Öffentlicher Link</th><th scope="col"><span class="visually-hidden">Aktionen</span></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr>
  <td><a class="row-link" href="<?= e($c->t('/forms/' . $r['id'])) ?>"><?= e($r['name']) ?></a><?= $r['is_active'] ? '' : ' <span class="badge">inaktiv</span>' ?></td>
  <td class="num"><?= (int)$r['submissions'] ?></td><td class="num"><?= (int)$r['confirmed'] ?></td>
  <td class="small"><code><?= e($base . '/f/' . $r['public_token']) ?></code></td>
  <td class="nowrap"><a class="btn btn-sm" href="<?= e($c->t('/forms/' . $r['id'] . '/results')) ?>">Anmeldungen</a> <a class="btn btn-sm" href="<?= e($c->t('/forms/' . $r['id'] . '/embed')) ?>">Auf Website einbinden</a></td></tr><?php endforeach ?>
</tbody></table></div><?php endif ?>
</section>
