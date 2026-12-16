<?php use App\Workflow\Catalog; ?>
<?= $view->partial('partials/page-header', ['title' => 'Workflows', 'sub' => 'Wiederkehrende Abläufe automatisieren: Wenn ein Ereignis eintritt und Bedingungen zutreffen, führt CRMini Aktionen aus.',
    'actions' => '<a class="btn btn-primary" href="' . e($c->t('/workflows/new')) . '">Neuer Workflow</a>']) ?>
<?php if (!$heartbeat): ?><div class="flash flash-info" role="note">Zeitgesteuerte Auslöser (z. B. SLA, Vertragsverlängerung, verzögerte Aktionen) laufen, sobald der Cronjob „php bin/console tick“ eingerichtet ist.<?= $queue ? " $queue verzögerte Aktion(en) warten." : '' ?></div>
<?php else: ?><p class="muted small">Zeitsteuerung zuletzt aktiv: <?= e(fmt_dt(substr(str_replace('T', ' ', $heartbeat), 0, 19), $c->tz())) ?><?= $queue ? " · $queue verzögerte Aktion(en) geplant" : '' ?></p><?php endif ?>
<div class="table-wrap"><table class="data"><thead><tr><th scope="col">Workflow</th><th scope="col">Auslöser</th><th scope="col" class="num">Läufe</th><th scope="col" class="hide-sm">zuletzt</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><a class="row-link" href="<?= e($c->t('/workflows/' . $r['id'])) ?>"><?= e($r['name']) ?></a><?= $r['is_active'] ? '' : ' <span class="badge">pausiert</span>' ?></td>
<td><?= e(Catalog::TRIGGERS[$r['trigger_event']][0] ?? $r['trigger_event']) ?><?= !empty(Catalog::TRIGGERS[$r['trigger_event']][2]) ? ' <span class="muted small">(zeitgesteuert)</span>' : '' ?></td>
<td class="num"><?= (int)$r['run_count'] ?></td><td class="hide-sm small"><?= e(fmt_dt($r['last_run_at'], $c->tz())) ?: '–' ?></td></tr><?php endforeach ?>
</tbody></table></div>
<?php if ($runs): ?><section class="card" aria-labelledby="h-runs"><h2 id="h-runs">Letzte Läufe</h2><ul class="plain small"><?php foreach ($runs as $r): ?>
  <li><?= e(fmt_dt($r['created_at'], $c->tz())) ?> · <?= e($r['name']) ?> · <?= e($r['resource']) ?> #<?= (int)$r['record_id'] ?> · <span class="<?= $r['status'] === 'ok' ? 'sla-ok' : 'sla-breach' ?>"><?= e($r['status']) ?></span><?= $r['log'] ? ' – ' . e(str_replace("\n", '; ', $r['log'])) : '' ?></li>
<?php endforeach ?></ul></section><?php endif ?>
