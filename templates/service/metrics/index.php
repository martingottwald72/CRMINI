<?php
use App\Service\Cases;
use App\Service\Metrics;
$T = $d['total'];
$kpi = fn($v, $l, $hint = '') => '<div class="kpi"><div class="value">' . e((string)$v) . '</div><div class="label">' . e($l) . '</div>' . ($hint !== '' ? '<div class="label small">' . e($hint) . '</div>' : '') . '</div>';
$num = fn(?float $v, int $dec = 1) => $v === null ? '–' : number_format($v, $dec, ',', '.');
$dur = fn(?float $m) => Metrics::duration($m);
$maxTrend = max([1, ...array_values(array_map(fn($x) => max($x['created'], $x['resolved']), $d['trend']))]);
$actions = '';
if ($c->authz()->has('case.export')) {
    $actions .= '<a class="btn" href="' . e($c->t('/service/ki-export')) . '">Lösungen für KI exportieren</a>';
}
$range = fn(int $days) => e($c->t('/service/kennzahlen') . '?range=' . $days);
?>
<?= $view->partial('partials/page-header', ['title' => 'Servicedesk-Kennzahlen', 'crumb' => [$c->t('/cases'), 'Tickets'],
    'sub' => 'Menge, Geschwindigkeit und Qualität der im Zeitraum eingegangenen Tickets · ' . e(fmt_date($d['from'])) . ' bis ' . e(fmt_date($d['to'])), 'actions' => $actions]) ?>
<form class="filters" method="get">
  <nav class="segmented" aria-label="Zeitraum"><a href="<?= $range(30) ?>">30 Tage</a><a href="<?= $range(90) ?>">90 Tage</a><a href="<?= $range(365) ?>">12 Monate</a></nav>
  <label for="from">Von</label><input id="from" type="date" name="from" value="<?= e($d['from']) ?>">
  <label for="to">Bis</label><input id="to" type="date" name="to" value="<?= e($d['to']) ?>">
  <label class="visually-hidden" for="area">Bereich</label><select id="area" name="area"><option value="">Alle Bereiche</option><?php foreach ($areas as $a): ?><option value="<?= (int)$a['id'] ?>"<?= (int)$opt['area'] === (int)$a['id'] ? ' selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach ?></select>
  <label class="visually-hidden" for="assignee">Bearbeitung</label><select id="assignee" name="assignee"><option value="">Alle Bearbeitenden</option><?php foreach ($members as $m): ?><option value="<?= (int)$m['id'] ?>"<?= (int)$opt['assignee'] === (int)$m['id'] ? ' selected' : '' ?>><?= e($m['name'] ?: $m['email']) ?></option><?php endforeach ?></select>
  <label class="visually-hidden" for="channel">Kanal</label><select id="channel" name="channel"><option value="">Alle Kanäle</option><?php foreach (Cases::CHANNEL as $k => $l): ?><option value="<?= e($k) ?>"<?= $opt['channel'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select>
  <button class="btn" type="submit">Anzeigen</button>
</form>

<section class="card" aria-labelledby="h-now"><h2 id="h-now">Jetzt</h2>
<div class="kpis"><?= $kpi($d['open_now'], 'offene Tickets') ?><?= $kpi($d['waiting_now'], 'warten auf Kunde') ?><?= $kpi($d['unassigned_now'], 'nicht zugewiesen') ?><?= $kpi($d['overdue_now'], 'Frist überschritten') ?></div>
</section>

<section class="card" aria-labelledby="h-vol"><h2 id="h-vol">Menge</h2>
<div class="kpis"><?= $kpi($T['created'], 'eingegangen') ?><?= $kpi($T['resolved'], 'davon gelöst', fmt_pct($T['resolved_rate'])) ?><?= $kpi($num($T['inbound_per_ticket']), 'Kundennachrichten je Ticket') ?></div>
<?php if ($d['trend']): ?>
<div class="table-wrap"><table class="data"><caption class="visually-hidden">Eingang und Lösung je <?= $d['monthly'] ? 'Monat' : 'Woche' ?></caption>
<thead><tr><th scope="col"><?= $d['monthly'] ? 'Monat' : 'Woche' ?></th><th scope="col">Eingang</th><th scope="col">Gelöst</th></tr></thead><tbody>
<?php foreach ($d['trend'] as $k => $x): ?><tr><th scope="row" class="small"><?= e($k) ?></th>
  <td><div class="funnel"><div class="bar" style="grid-template-columns: 1fr 48px"><progress class="track" max="<?= $maxTrend ?>" value="<?= (int)$x['created'] ?>"></progress><span class="num"><?= (int)$x['created'] ?></span></div></div></td>
  <td><div class="funnel"><div class="bar" style="grid-template-columns: 1fr 48px"><progress class="track" max="<?= $maxTrend ?>" value="<?= (int)$x['resolved'] ?>"></progress><span class="num"><?= (int)$x['resolved'] ?></span></div></div></td></tr>
<?php endforeach ?></tbody></table></div><?php endif ?>
</section>

<div class="grid grid-2">
<section class="card" aria-labelledby="h-speed"><h2 id="h-speed">Geschwindigkeit</h2>
<div class="kpis"><?= $kpi($dur($T['first_response_median']), 'Erstreaktion (Median)', 'Ø ' . $dur($T['first_response_avg']) . ' · 90 % in ' . $dur($T['first_response_p90'])) ?>
<?= $kpi($dur($T['resolution_median']), 'Lösungszeit (Median)', 'Ø ' . $dur($T['resolution_avg']) . ' · 90 % in ' . $dur($T['resolution_p90'])) ?>
<?= $kpi(fmt_pct($T['sla_first_response']), 'Erstreaktion in der Frist') ?><?= $kpi(fmt_pct($T['sla_resolution']), 'Lösung in der Frist') ?></div>
<p class="hint">Kalenderzeit ab Eingang. Fristen aus den SLA-Richtlinien je Priorität.</p>
</section>
<section class="card" aria-labelledby="h-qual"><h2 id="h-qual">Qualität</h2>
<div class="kpis"><?= $kpi($num($T['questions_per_ticket'], 2), 'Rückfragen je Ticket', $T['questions'] . ' Rückfragen gesamt') ?><?= $kpi(fmt_pct($T['with_question_rate']), 'Tickets mit Rückfrage') ?>
<?= $kpi(fmt_pct($T['fcr_rate']), 'Erstlösungsquote', 'gelöst mit einer Antwort, ohne Rückfrage') ?><?= $kpi(fmt_pct($T['reopen_rate']), 'wieder geöffnet') ?>
<?= $kpi($num($T['replies_per_resolved']), 'Antworten bis zur Lösung') ?><?= $kpi($T['csat_avg'] !== null ? $num($T['csat_avg']) . ' / 5' : '–', 'Zufriedenheit', $T['csat_n'] . ' Bewertungen · ' . fmt_pct($T['csat_good_rate']) . ' zufrieden') ?></div>
<p class="hint">Rückfrage = Antwort, die als „Rückfrage – wir brauchen Angaben vom Kunden“ gesendet wurde.</p>
</section>
</div>

<?php
$table = function (string $id, string $heading, string $col, array $rows) use ($num, $dur) {
    if (!$rows) {
        return '';
    }
    $h = '<section class="card" aria-labelledby="' . $id . '"><h2 id="' . $id . '">' . e($heading) . '</h2><div class="table-wrap"><table class="data"><thead><tr>'
        . '<th scope="col">' . e($col) . '</th><th class="num" scope="col">Eingang</th><th class="num" scope="col">Gelöst</th><th class="num" scope="col">Erstreaktion</th>'
        . '<th class="num" scope="col">Lösungszeit</th><th class="num" scope="col">Rückfragen je Ticket</th><th class="num" scope="col">Erstlösung</th>'
        . '<th class="num" scope="col">Wieder geöffnet</th><th class="num" scope="col">Zufriedenheit</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $h .= '<tr><th scope="row">' . e((string)$r['name']) . '</th><td class="num">' . (int)$r['created'] . '</td><td class="num">' . (int)$r['resolved'] . '</td>'
            . '<td class="num">' . e($dur($r['first_response_median'])) . '</td><td class="num">' . e($dur($r['resolution_median'])) . '</td>'
            . '<td class="num">' . e($num($r['questions_per_ticket'], 2)) . '</td><td class="num">' . e(fmt_pct($r['fcr_rate'])) . '</td>'
            . '<td class="num">' . e(fmt_pct($r['reopen_rate'])) . '</td><td class="num">' . e($r['csat_avg'] !== null ? $num($r['csat_avg']) : '–') . '</td></tr>';
    }
    return $h . '</tbody></table></div><p class="hint">Zeiten als Median.</p></section>';
};
?>
<?= $table('h-agent', 'Je Bearbeitung', 'Zuständig', $d['by_agent']) ?>
<?= $table('h-area', 'Je Bereich', 'Bereich', $d['by_area']) ?>
<?= $table('h-chan', 'Je Kanal', 'Kanal', $d['by_channel']) ?>
<?php if ($d['truncated']): ?><p class="alert">Mehr als 20.000 Tickets im Zeitraum – bitte den Zeitraum verkleinern.</p><?php endif ?>
