<?php
use App\Service\Mailboxes;
$actions = '<a class="btn btn-primary" href="' . e($c->t('/service/mailboxes/new')) . '">Postfach anlegen</a>';
?>
<?= $view->partial('partials/page-header', ['title' => 'Servicepostfächer', 'crumb' => [$c->t('/cases'), 'Tickets'],
    'sub' => 'Eingehende Mails werden zu Tickets oder ergänzen den Verlauf; Antworten gehen mit dem Postfach als Absender hinaus.', 'actions' => $actions]) ?>
<?= $view->partial('partials/flash', ['error' => null]) ?>
<?php if ($demo): ?><p class="alert">Testmandant: echte Postfächer werden hier nicht abgerufen und es werden keine Mails versendet. Zum Ausprobieren den Test-Eingang im Postfach nutzen.</p><?php endif ?>
<?php if (!$rows): ?><div class="card"><?= $view->partial('partials/empty', ['heading' => 'Noch kein Servicepostfach', 'text' => 'Legen Sie z. B. service@ihre-firma.de an. Abgerufen wird per IMAP; nur Mails, die nach dem Anlegen eingehen.', 'href' => $c->t('/service/mailboxes/new'), 'label' => 'Postfach anlegen']) ?></div>
<?php else: ?><div class="table-wrap"><table class="data"><thead><tr><th scope="col">Postfach</th><th scope="col">Bereich</th><th scope="col">Letzter Abruf</th><th scope="col">Status</th><th scope="col"><span class="visually-hidden">Aktionen</span></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr>
  <td><a class="row-link" href="<?= e($c->t('/service/mailboxes/' . $r['id'])) ?>"><?= e($r['name']) ?></a><div class="muted small"><?= e($r['email']) ?></div></td>
  <td><?= e($r['area_name'] ?? '–') ?></td>
  <td><?= $r['last_fetch_at'] ? e(fmt_dt($r['last_fetch_at'], $c->tz())) : '–' ?></td>
  <td><?php if (!(int)$r['is_active']): ?><span class="badge">aus</span><?php elseif ($r['last_error']): ?><span class="badge badge-danger">Fehler</span><div class="small"><?= e($r['last_error']) ?></div><?php elseif ($r['last_ok_at']): ?><span class="badge">in Ordnung</span><?php else: ?><span class="badge">noch nicht abgerufen</span><?php endif ?></td>
  <td><?php if ((int)$r['is_active'] && !$demo): ?><form method="post" action="<?= e($c->t('/service/mailboxes/' . $r['id'] . '/fetch')) ?>"><?= $c->csrf() ?><button class="btn btn-sm" type="submit">Jetzt abrufen</button></form><?php endif ?></td>
</tr><?php endforeach ?></tbody></table></div>
<p class="hint">Automatischer Abruf: über den Cronjob (<code>/_ops/tick</code>, alle 5–15 Minuten)<?= $heartbeat ? ' – zuletzt gelaufen ' . e(fmt_dt(gmdate('Y-m-d H:i:s', (int)strtotime($heartbeat)), $c->tz())) : ' – bisher nicht gelaufen' ?>. Ohne Cronjob wird beim Öffnen der Ticketliste höchstens alle 3 Minuten abgerufen.</p>
<?php endif ?>
<section class="card" aria-labelledby="h-log"><h2 id="h-log">Eingangsprotokoll</h2>
<?php if (!$log): ?><p class="muted">Noch keine Mails verarbeitet.</p>
<?php else: ?><div class="table-wrap"><table class="data"><thead><tr><th scope="col">Zeit</th><th scope="col">Absender · Betreff</th><th scope="col">Ergebnis</th></tr></thead><tbody>
<?php foreach ($log as $l): ?><tr>
  <td class="small"><?= e(fmt_dt($l['created_at'], $c->tz())) ?></td>
  <td><?= e($l['from_email'] ?? '–') ?><div class="muted small"><?= e($l['subject'] ?? '') ?></div></td>
  <td><span class="badge<?= $l['result'] === 'error' ? ' badge-danger' : '' ?>"><?= e(Mailboxes::RESULTS[$l['result']] ?? $l['result']) ?></span><?= $l['number'] ? ' <a href="' . e($c->t('/cases/' . $l['case_id'])) . '">' . e($l['number']) . '</a>' : '' ?><?= $l['reason'] ? '<div class="muted small">' . e($l['reason']) . '</div>' : '' ?></td>
</tr><?php endforeach ?></tbody></table></div><?php endif ?>
</section>
