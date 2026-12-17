<?php use App\Reports\Builder; [, , , $groups, $sums] = $sources[$source]; ?>
<?= $view->partial('partials/page-header', ['title' => 'Berichtsbaukasten', 'crumb' => [$c->t('/reports'), 'Auswertungen'],
    'sub' => 'Datenquelle, Gruppierung und Kennzahl frei wählen. Es zählen nur Datensätze in Ihrem Sichtbereich. Die Adresse dieser Seite können Sie als Lesezeichen speichern.']) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<form method="get" class="card form"><input type="hidden" name="run" value="1">
  <div class="form-row">
    <div class="field"><label for="b-src">Datenquelle</label><select id="b-src" name="source"><?php foreach ($sources as $k => $s): ?><option value="<?= e($k) ?>"<?= $k === $source ? ' selected' : '' ?>><?= e($s[2]) ?></option><?php endforeach ?></select>
      <div class="hint">Nach dem Wechsel der Quelle „Anzeigen“ wählen, um die passenden Gruppierungen zu sehen.</div></div>
    <div class="field"><label for="b-grp">Gruppieren nach</label><select id="b-grp" name="group"><?php foreach ($groups as $k => $g): ?><option value="<?= e($k) ?>"<?= $k === $group ? ' selected' : '' ?>><?= e($g[2]) ?></option><?php endforeach ?></select></div>
  </div>
  <div class="form-row">
    <div class="field"><label for="b-m">Kennzahl</label><select id="b-m" name="measure"><?php foreach (Builder::MEASURES as $k => $l): if ($k !== 'count' && !$sums) continue; ?><option value="<?= $k ?>"<?= $k === $measure ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select></div>
    <?php if ($sums): ?><div class="field"><label for="b-f">Feld (für Summe/Durchschnitt)</label><select id="b-f" name="field"><?php foreach ($sums as $k => $l): ?><option value="<?= e($k) ?>"<?= $k === $field ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select></div><?php endif ?>
  </div>
  <div class="form-row">
    <div class="field"><label for="b-from">Angelegt ab</label><input id="b-from" type="date" name="from" value="<?= e($from ?? '') ?>"></div>
    <div class="field"><label for="b-to">bis</label><input id="b-to" type="date" name="to" value="<?= e($to ?? '') ?>"></div>
  </div>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Anzeigen</button>
    <?php if ($result && $c->authz()->has($sources[$source][0] . '.export')): ?><button class="btn" type="submit" name="csv" value="1">Als CSV herunterladen</button><?php endif ?></div>
</form>
<?php if ($result): ?>
<section class="card" aria-labelledby="h-res"><h2 id="h-res"><?= e($result['label']) ?> nach <?= e($result['columns'][0]) ?></h2>
  <?php if (!$result['rows']): ?><p class="muted">Keine Daten für diese Auswahl.</p><?php else: ?>
  <div class="table-wrap"><table class="data"><thead><tr><?php foreach ($result['columns'] as $i => $col): ?><th scope="col"<?= $i ? ' class="num"' : '' ?>><?= e($col) ?></th><?php endforeach ?></tr></thead>
  <tbody><?php foreach ($result['rows'] as $r): ?><tr><?php foreach ($r as $i => $v): ?><td<?= $i ? ' class="num"' : '' ?>><?= e((string)$v) ?></td><?php endforeach ?></tr><?php endforeach ?></tbody></table></div>
  <?php endif ?>
</section>
<?php endif ?>
