<?php
$actions = '<a class="btn" href="' . e($c->t('/opportunities')) . '">Listenansicht</a>';
if ($c->authz()->has('opportunity.create')) {
    $actions .= '<a class="btn btn-primary" href="' . e($c->t('/opportunities/new')) . '">Chance anlegen</a>';
}
?>
<?php if ($c->authz()->has('tenant.admin')) { $actions .= '<a class="btn" href="' . e($c->t('/settings/pipelines')) . '">Phasen pflegen</a>'; } ?>
<?= $view->partial('partials/page-header', ['title' => count($pipelines) > 1 ? 'Pipeline · ' . $pipeline['name'] : 'Pipeline', 'sub' => 'Phase je Karte über die Auswahl ändern – per Maus oder Tastatur.', 'actions' => $actions]) ?>
<?php if (count($pipelines) > 1): ?><div class="filters"><nav class="segmented" aria-label="Pipeline"><?php foreach ($pipelines as $pp): ?><a href="?pipeline=<?= (int)$pp['id'] ?>"<?= (int)$pp['id'] === (int)$pipeline['id'] ? ' aria-current="true"' : '' ?>><?= e($pp['name']) ?></a><?php endforeach ?></nav></div><?php endif ?>
<div class="board" role="list" aria-label="Pipeline-Phasen">
<?php foreach ($stages as $s): $cards = $byStage[$s['id']] ?? []; $total = array_sum(array_map(fn($r) => (int)$r['amount_cents'], $cards)); ?>
  <section class="column" role="listitem" aria-labelledby="st-<?= (int)$s['id'] ?>">
    <h2 id="st-<?= (int)$s['id'] ?>"><span><?= e($s['name']) ?> <span class="badge"><?= count($cards) ?></span></span><span class="muted"><?= e(fmt_money($total)) ?></span></h2>
    <?php if (!$cards): ?><p class="muted small">Keine Chancen in dieser Phase.</p><?php endif ?>
    <?php foreach ($cards as $o): ?>
      <article class="opp-card">
        <a class="title" href="<?= e($c->t('/opportunities/' . $o['id'])) ?>"><?= e($o['title']) ?></a>
        <div class="muted small"><?= e($o['company_name'] ?? '–') ?></div>
        <div class="amount"><?= e(fmt_money((int)$o['amount_cents'], $o['currency'])) ?></div>
        <?php if (isset($editable[(int)$o['id']]) && $s['kind'] !== 'won'): ?>
        <form method="post" action="<?= e($c->t('/opportunities/' . $o['id'] . '/stage')) ?>">
          <?= $c->csrf() ?><input type="hidden" name="version" value="<?= (int)$o['version'] ?>"><input type="hidden" name="back" value="board">
          <label class="visually-hidden" for="stage-<?= (int)$o['id'] ?>">Phase für <?= e($o['title']) ?></label>
          <select id="stage-<?= (int)$o['id'] ?>" name="stage_id" data-current="<?= (int)$s['id'] ?>">
            <?php foreach ($stages as $opt): if ($opt['kind'] === 'lost') continue; ?><option value="<?= (int)$opt['id'] ?>"<?= (int)$opt['id'] === (int)$s['id'] ? ' selected' : '' ?>><?= e($opt['name']) ?></option><?php endforeach ?>
          </select>
          <button class="btn btn-sm" type="submit">Verschieben</button>
        </form>
        <?php endif ?>
      </article>
    <?php endforeach ?>
  </section>
<?php endforeach ?>
</div>
<p class="muted small">„Verloren“ wird auf der Detailseite gesetzt, weil dafür ein Verlustgrund nötig ist.</p>
