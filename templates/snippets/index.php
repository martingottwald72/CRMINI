<?php
use App\Support\Snippets;
$badge = ['valid' => 'badge-success', 'planned' => 'badge-accent', 'expired' => 'badge-warning', 'paused' => 'badge-warning'];
$gilt = static function (array $r): string {
    if (!$r['valid_from'] && !$r['valid_until']) { return 'unbegrenzt'; }
    if ($r['valid_from'] && $r['valid_until']) { return fmt_date($r['valid_from']) . ' – ' . fmt_date($r['valid_until']); }
    return $r['valid_from'] ? 'ab ' . fmt_date($r['valid_from']) : 'bis ' . fmt_date($r['valid_until']);
};
?>
<?= $view->partial('partials/page-header', ['title' => 'Textbausteine',
    'sub' => e('Texte zum Einfügen in Antworten und Mails oder zum automatischen Anhängen (z. B. Signatur, Urlaubshinweis) – mit Bereich und Gültigkeit.'),
    'actions' => $canCreate ? '<a class="btn btn-primary" href="' . e($c->t('/snippets/new')) . '">Neuer Textbaustein</a>' : '']) ?>
<form method="get" class="filters" role="search" aria-label="Textbausteine filtern">
  <label class="visually-hidden" for="sf-area">Bereich</label><select id="sf-area" name="area"><option value="">alle Bereiche</option><option value="none"<?= $f['area'] === 'none' ? ' selected' : '' ?>>ohne Bereich (gilt überall)</option><?php foreach ($areas as $id => $name): ?><option value="<?= (int)$id ?>"<?= $f['area'] === (string)$id ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach ?></select>
  <label class="visually-hidden" for="sf-channel">Einsatzbereich</label><select id="sf-channel" name="channel"><option value="">alle Einsatzbereiche</option><?php foreach (Snippets::CHANNELS as $k => $l): ?><option value="<?= e($k) ?>"<?= $f['channel'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select>
  <label class="visually-hidden" for="sf-mode">Verwendung</label><select id="sf-mode" name="mode"><option value="">jede Verwendung</option><?php foreach (Snippets::MODES as $k => $l): ?><option value="<?= e($k) ?>"<?= $f['mode'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select>
  <label class="visually-hidden" for="sf-state">Status</label><select id="sf-state" name="state"><option value="">jeder Status</option><?php foreach (Snippets::STATES as $k => $l): ?><option value="<?= e($k) ?>"<?= $f['state'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select>
  <button class="btn" type="submit">Filtern</button>
</form>
<?php if (!$rows): ?><div class="card"><?= $view->partial('partials/empty', ['heading' => 'Keine Textbausteine', 'text' => 'Für diese Auswahl gibt es keine Textbausteine.'] + ($canCreate ? ['href' => $c->t('/snippets/new'), 'label' => 'Textbaustein anlegen'] : [])) ?></div>
<?php else: ?><div class="table-wrap"><table class="data"><thead><tr><th scope="col">Titel</th><th scope="col">Verwendung</th><th scope="col">Einsatzbereich</th><th scope="col">Bereich</th><th scope="col">Gültig</th><th scope="col">Status</th><th scope="col"><span class="visually-hidden">Aktionen</span></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr>
  <td><a class="row-link" href="<?= e($c->t('/snippets/' . $r['id'])) ?>"><?= e($r['title']) ?></a><div class="muted small"><?= e(mb_strimwidth($r['body'], 0, 80, '…')) ?></div></td>
  <td><?= e(Snippets::MODES[$r['mode']] ?? $r['mode']) ?></td>
  <td><?= e(Snippets::CHANNELS[$r['channel']] ?? $r['channel']) ?></td>
  <td><?= $r['area'] !== null ? e($r['area']) : '<span class="muted">alle</span>' ?></td>
  <td><?= e($gilt($r)) ?></td>
  <td><span class="badge <?= $badge[$r['state']] ?>"><?= e(Snippets::STATES[$r['state']]) ?></span></td>
  <td class="nowrap"><?php if ($canCreate): ?><a class="btn-link small" href="<?= e($c->t('/snippets/new') . '?copy=' . (int)$r['id']) ?>">kopieren<span class="visually-hidden"> <?= e($r['title']) ?></span></a><?php endif ?>
    <?php if ($r['can_edit']): ?><form method="post" action="<?= e($c->t('/snippets/' . $r['id'] . '/delete')) ?>" class="inline-form" data-confirm="Textbaustein „<?= e($r['title']) ?>“ löschen?"><?= $c->csrf() ?><button class="btn-link small" type="submit">löschen<span class="visually-hidden"> <?= e($r['title']) ?></span></button></form><?php endif ?></td>
</tr><?php endforeach ?>
</tbody></table></div><?php endif ?>
