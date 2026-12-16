<?php use App\Web\PipelineController; ?>
<?= $view->partial('partials/page-header', ['title' => 'Pipelines & Phasen', 'crumb' => [$c->t('/settings'), 'Einstellungen'],
    'sub' => 'Phasen mit Wahrscheinlichkeit für die gewichtete Prognose. Jede Pipeline braucht eine offene, eine Gewonnen- und eine Verloren-Phase.']) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<?php foreach ($pipelines as $p): ?>
<section class="card" aria-labelledby="pl-<?= (int)$p['id'] ?>">
  <h2 id="pl-<?= (int)$p['id'] ?>"><?= e($p['name']) ?><?= (int)$p['is_default'] ? ' <span class="badge badge-accent">Standard</span>' : '' ?> <span class="muted small"><?= (int)$p['opps'] === 1 ? '1 Chance' : (int)$p['opps'] . ' Chancen' ?></span></h2>
  <div class="table-wrap"><table class="data">
    <thead><tr><th scope="col">Phase</th><th scope="col">Art</th><th scope="col">Wahrscheinlichkeit</th><th scope="col">Reihenfolge</th><th scope="col"><span class="visually-hidden">Aktionen</span></th></tr></thead>
    <tbody><?php foreach ($p['stages'] as $s): $fid = 'st' . (int)$s['id']; ?>
      <tr>
        <td><form id="<?= $fid ?>" method="post" action="<?= e($c->t('/settings/pipelines')) ?>"><?= $c->csrf() ?><input type="hidden" name="action" value="stage_update"><input type="hidden" name="stage_id" value="<?= (int)$s['id'] ?>"></form>
          <label class="visually-hidden" for="<?= $fid ?>-n">Name</label><input form="<?= $fid ?>" id="<?= $fid ?>-n" name="name" value="<?= e($s['name']) ?>" maxlength="100" required> <span class="muted small"><?= (int)$s['used'] === 1 ? '1 Chance' : (int)$s['used'] . ' Chancen' ?></span></td>
        <td><label class="visually-hidden" for="<?= $fid ?>-k">Art</label><select form="<?= $fid ?>" id="<?= $fid ?>-k" name="kind"><?php foreach (PipelineController::KINDS as $k => $l): ?><option value="<?= $k ?>"<?= $s['kind'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select></td>
        <td><label class="visually-hidden" for="<?= $fid ?>-p">Wahrscheinlichkeit in Prozent</label><span class="inline-unit"><input form="<?= $fid ?>" id="<?= $fid ?>-p" type="number" name="probability" min="0" max="100" value="<?= (int)$s['probability'] ?>"> %</span></td>
        <td><?php foreach (['up' => '↑ nach oben', 'down' => '↓ nach unten'] as $d => $l): ?><form method="post" action="<?= e($c->t('/settings/pipelines')) ?>" class="inline-form"><?= $c->csrf() ?><input type="hidden" name="action" value="stage_move"><input type="hidden" name="dir" value="<?= $d ?>"><input type="hidden" name="stage_id" value="<?= (int)$s['id'] ?>"><button class="btn-link small" type="submit"><?= e($l) ?><span class="visually-hidden"> <?= e($s['name']) ?></span></button></form> <?php endforeach ?></td>
        <td><button class="btn btn-sm" type="submit" form="<?= $fid ?>">Speichern</button>
          <?php if (!(int)$s['used']): ?><form method="post" action="<?= e($c->t('/settings/pipelines')) ?>" class="inline-form" data-confirm="Phase „<?= e($s['name']) ?>“ löschen?"><?= $c->csrf() ?><input type="hidden" name="action" value="stage_delete"><input type="hidden" name="stage_id" value="<?= (int)$s['id'] ?>"><button class="btn-link small" type="submit">löschen<span class="visually-hidden"> <?= e($s['name']) ?></span></button></form><?php endif ?></td>
      </tr>
    <?php endforeach ?></tbody>
  </table></div>
  <form method="post" action="<?= e($c->t('/settings/pipelines')) ?>" class="filters"><?= $c->csrf() ?><input type="hidden" name="action" value="stage_add"><input type="hidden" name="pipeline_id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="kind" value="open">
    <label class="visually-hidden" for="ns-<?= (int)$p['id'] ?>">Neue Phase</label><input id="ns-<?= (int)$p['id'] ?>" name="name" placeholder="Neue offene Phase" maxlength="100" required>
    <label class="visually-hidden" for="np-<?= (int)$p['id'] ?>">Wahrscheinlichkeit</label><input id="np-<?= (int)$p['id'] ?>" type="number" name="probability" min="0" max="99" value="50"> %
    <button class="btn btn-sm" type="submit">Phase hinzufügen</button></form>
  <details><summary class="small">Pipeline umbenennen, als Standard setzen oder löschen</summary>
    <form method="post" action="<?= e($c->t('/settings/pipelines')) ?>" class="filters"><?= $c->csrf() ?><input type="hidden" name="action" value="pipeline_update"><input type="hidden" name="pipeline_id" value="<?= (int)$p['id'] ?>">
      <label class="visually-hidden" for="pn-<?= (int)$p['id'] ?>">Name</label><input id="pn-<?= (int)$p['id'] ?>" name="name" value="<?= e($p['name']) ?>" required maxlength="100">
      <label class="check small"><input type="checkbox" name="is_default" value="1"<?= (int)$p['is_default'] ? ' checked disabled' : '' ?>> Standard</label>
      <button class="btn btn-sm" type="submit">Speichern</button></form>
    <?php if (!(int)$p['is_default'] && !(int)$p['opps']): ?><form method="post" action="<?= e($c->t('/settings/pipelines')) ?>" data-confirm="Pipeline „<?= e($p['name']) ?>“ löschen?"><?= $c->csrf() ?><input type="hidden" name="action" value="pipeline_delete"><input type="hidden" name="pipeline_id" value="<?= (int)$p['id'] ?>"><button class="btn btn-danger btn-sm" type="submit">Pipeline löschen</button></form><?php endif ?>
  </details>
</section>
<?php endforeach ?>
<section class="card" aria-labelledby="h-np"><h2 id="h-np">Weitere Pipeline</h2>
  <form method="post" action="<?= e($c->t('/settings/pipelines')) ?>" class="filters"><?= $c->csrf() ?><input type="hidden" name="action" value="pipeline_add">
    <label class="visually-hidden" for="pna">Name</label><input id="pna" name="name" placeholder="z. B. Wartungsverträge" required maxlength="100">
    <button class="btn btn-sm" type="submit">Anlegen (mit Phasen der Standard-Pipeline)</button></form>
</section>
