<?php use App\Support\CustomFields; ?>
<?= $view->partial('partials/page-header', ['title' => 'Eigene Felder', 'crumb' => [$c->t('/settings'), 'Einstellungen'],
    'sub' => 'Zusätzliche Angaben je Bereich, z. B. „Kundennummer ERP“ oder „Branche (Feinsegment)“. Sie erscheinen auf der Detailseite unter „Weitere Angaben“ und in der Datenschutzauskunft.']) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<?php foreach (CustomFields::RESOURCES as $res => $label): ?>
<section class="card" aria-labelledby="cf-<?= $res ?>"><h2 id="cf-<?= $res ?>"><?= e($label) ?></h2>
  <?php if ($defs[$res]): ?><ul class="plain small"><?php foreach ($defs[$res] as $d): ?><li><strong><?= e($d['label']) ?></strong> · <?= e(CustomFields::TYPES[$d['type']]) ?><?= $d['type'] === 'select' ? ' (' . e(implode(', ', CustomFields::options($d))) . ')' : '' ?>
    <form method="post" action="<?= e($c->t('/settings/fields')) ?>" class="inline-form" data-confirm="Feld „<?= e($d['label']) ?>“ samt aller Werte löschen?"><?= $c->csrf() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$d['id'] ?>"><button class="btn-link small" type="submit">löschen<span class="visually-hidden"> <?= e($d['label']) ?></span></button></form></li><?php endforeach ?></ul>
  <?php else: ?><p class="muted small">Keine eigenen Felder.</p><?php endif ?>
  <details><summary class="small">Feld hinzufügen</summary>
  <form method="post" action="<?= e($c->t('/settings/fields')) ?>" class="form"><?= $c->csrf() ?><input type="hidden" name="resource" value="<?= $res ?>">
    <div class="form-row"><div class="field"><label for="cfl-<?= $res ?>">Bezeichnung</label><input id="cfl-<?= $res ?>" name="label" maxlength="80" required></div>
      <div class="field"><label for="cft-<?= $res ?>">Typ</label><select id="cft-<?= $res ?>" name="type"><?php foreach (CustomFields::TYPES as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach ?></select></div></div>
    <div class="field"><label for="cfo-<?= $res ?>">Auswahlwerte (nur bei „Auswahl“, einer je Zeile)</label><textarea id="cfo-<?= $res ?>" name="options" rows="3"></textarea></div>
    <button class="btn btn-sm" type="submit">Anlegen</button></form></details>
</section>
<?php endforeach ?>
