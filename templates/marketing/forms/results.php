<?php
use App\Marketing\FormDesigner;
$catcher = $form['target'] === 'newsletter';
$base = $c->t('/forms/' . $form['id']);
$inputs = array_values(array_filter($fields, fn($f) => FormDesigner::isInput($f['type'])));
$shown = array_slice($inputs, 0, 6);
?>
<?= $view->partial('partials/page-header', ['title' => ($catcher ? 'Anmeldungen: ' : 'Ergebnisse: ') . $form['name'], 'crumb' => [$base, $form['name']],
    'actions' => '<a class="btn" href="' . e($base . '/results.csv') . '">Als CSV exportieren</a><a class="btn" href="' . e($base) . '">Formular bearbeiten</a>']) ?>
<div class="kpis">
  <div class="kpi"><div class="value"><?= $total ?></div><div class="label">Eingänge</div></div>
  <?php if ($avg && $avg['m'] !== null): ?><div class="kpi"><div class="value"><?= e(number_format((float)$avg['s'], 1, ',', '.')) ?> / <?= e(number_format((float)$avg['m'], 0, ',', '.')) ?></div><div class="label">durchschnittliche Punktzahl</div></div><?php endif ?>
</div>
<?php if ($stats): ?>
<section class="card" aria-labelledby="h-stats"><h2 id="h-stats">Auswertung je Frage</h2>
  <?php foreach ($inputs as $f): $s = $stats[(int)$f['id']] ?? null; if (!$s) { continue; } ?>
    <div class="result-q">
      <h3><?= e($f['label']) ?><?= !empty($f['deleted_at']) ? ' <span class="badge">entfernt</span>' : '' ?></h3>
      <p class="small muted"><?= (int)$s['answers'] ?> Antwort(en)<?= isset($s['avg']) && $s['avg'] !== null ? ' · Durchschnitt ' . e(number_format($s['avg'], 1, ',', '.')) : '' ?><?= isset($s['correct_rate']) ? ' · richtig: ' . e(fmt_pct($s['correct_rate'])) : '' ?></p>
      <?php if (!empty($s['counts'])): $max = max(1, max($s['counts'])); ?>
      <table class="data compact result-bars"><caption class="visually-hidden">Verteilung der Antworten</caption><tbody>
        <?php foreach ($s['counts'] as $label => $cnt): ?><tr><th scope="row"><?= e((string)$label) ?></th><td class="num"><?= (int)$cnt ?></td>
          <td class="bar-cell"><progress class="track" max="<?= $max ?>" value="<?= (int)$cnt ?>" aria-hidden="true"></progress></td></tr><?php endforeach ?>
      </tbody></table>
      <?php endif ?>
    </div>
  <?php endforeach ?>
</section>
<?php endif ?>
<section class="card" aria-labelledby="h-subs"><h2 id="h-subs">Eingänge<?= $total > count($subs) ? ' (neueste ' . count($subs) . ')' : '' ?></h2>
<?php if (!$subs): ?><p class="muted">Noch keine Eingänge.</p>
<?php else: ?><div class="table-wrap"><table class="data"><thead><tr><th scope="col">Eingang</th><th scope="col">Status</th>
  <?php foreach ($shown as $f): ?><th scope="col"><?= e($f['label']) ?></th><?php endforeach ?>
  <?php if ($form['mode'] === 'test'): ?><th scope="col" class="num">Punkte</th><?php endif ?></tr></thead><tbody>
<?php foreach ($subs as $s): $a = $answers[(int)$s['id']] ?? []; ?><tr>
  <td class="small nowrap"><?= e(fmt_dt($s['created_at'], $c->tz())) ?></td>
  <td class="small"><?php if ($s['lead_id']): ?><a href="<?= e($c->t('/leads/' . $s['lead_id'])) ?>">Lead</a><?php elseif ($s['case_id']): ?><a href="<?= e($c->t('/cases/' . $s['case_id'])) ?>">Ticket</a><?php elseif ($s['contact_id']): ?><a href="<?= e($c->t('/contacts/' . $s['contact_id'])) ?>">Kontakt</a><?php endif ?>
    <?= $s['confirmed_at'] ? '<span class="badge badge-success">' . ($s['confirm_token_hash'] ? 'bestätigt' : 'eingegangen') . '</span>' : '<span class="badge badge-warning">unbestätigt</span>' ?></td>
  <?php foreach ($shown as $f): ?><td class="small"><?= nl2br(e(mb_strimwidth((string)($a[$f['field_key']] ?? ''), 0, 120, '…'))) ?></td><?php endforeach ?>
  <?php if ($form['mode'] === 'test'): ?><td class="num"><?= $s['score'] !== null ? (int)$s['score'] . ' / ' . (int)$s['max_score'] : '–' ?></td><?php endif ?>
</tr><?php endforeach ?>
</tbody></table></div>
<?php if (count($inputs) > count($shown)): ?><p class="small muted">Die Tabelle zeigt die ersten <?= count($shown) ?> Fragen. Alle Antworten enthält der CSV-Export.</p><?php endif ?>
<?php endif ?>
</section>
