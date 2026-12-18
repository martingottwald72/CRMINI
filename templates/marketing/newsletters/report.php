<?php
use App\Marketing\Newsletters;
use App\Support\Attachments;
$base = $c->t('/newsletters/' . $nl['id']);
$s = $stats;
$actions = '<form method="post" action="' . e($base . '/copy') . '">' . $c->csrf() . '<button class="btn" type="submit">Als neuen Entwurf kopieren</button></form>';
if ($nl['status'] === 'sending' && $c->authz()->has('marketing.send')) {
    $actions .= '<form method="post" action="' . e($base . '/cancel') . '" data-confirm="Versand abbrechen? Noch nicht versendete Mails gehen nicht mehr hinaus.">' . $c->csrf() . '<button class="btn btn-danger" type="submit">Versand abbrechen</button></form>';
}
if ($nl['status'] !== 'sending') {
    $actions .= '<form method="post" action="' . e($base . '/delete') . '" data-confirm="Newsletter löschen? Die Versandprotokolle bleiben erhalten.">' . $c->csrf() . '<button class="btn btn-danger" type="submit">Löschen</button></form>';
}
?>
<?= $view->partial('partials/page-header', ['title' => $nl['name'], 'crumb' => [$c->t('/newsletters'), 'Newsletter'],
    'sub' => '<span class="badge">' . e(Newsletters::STATUS[$nl['status']]) . '</span> Betreff: ' . e($nl['subject'])
        . ($nl['started_at'] ? ' · gestartet ' . e(fmt_dt($nl['started_at'], $c->tz())) : '') . ($nl['finished_at'] ? ' · beendet ' . e(fmt_dt($nl['finished_at'], $c->tz())) : '')
        . ' · Verteiler: ' . e(implode(', ', array_column($lists, 'name')) ?: '–'),
    'actions' => $actions]) ?>
<div class="kpis">
  <div class="kpi"><div class="value"><?= (int)$s['sent'] ?></div><div class="label">versendet<?= $s['waiting'] ? ' (' . (int)$s['waiting'] . ' wartend)' : '' ?></div></div>
  <div class="kpi"><div class="value"><?= e(fmt_pct($s['open_rate'])) ?></div><div class="label">Öffnungsrate<?= $s['open_rate'] === null ? ' (Messung aus)' : '' ?></div></div>
  <div class="kpi"><div class="value"><?= e(fmt_pct($s['click_rate'])) ?></div><div class="label">Klickrate</div></div>
  <div class="kpi"><div class="value"><?= (int)$s['unsubscribed'] ?></div><div class="label">Abmeldungen</div></div>
  <div class="kpi"><div class="value"><?= (int)$s['suppressed'] + (int)$s['failed'] ?></div><div class="label">nicht versendet (ohne Einwilligung, gesperrt, Fehler)</div></div>
</div>
<section class="card" aria-labelledby="h-prev"><h2 id="h-prev">Inhalt</h2>
  <iframe class="nl-preview" src="<?= e($base . '/preview') ?>" title="Vorschau des Newsletters" sandbox loading="lazy"></iframe>
  <?php if ($files): ?><p class="small">Dateien: <?php foreach ($files as $i => $f): ?><?= $i ? ', ' : '' ?><a href="<?= e($base . '/files/' . $f['id']) ?>"><?= e($f['filename']) ?></a> (<?= e(Attachments::humanSize((int)$f['size_bytes'])) ?>)<?php endforeach ?></p><?php endif ?>
</section>
<section class="card" aria-labelledby="h-rcpt"><h2 id="h-rcpt">Empfänger (in Ihrem Sichtbereich)</h2>
  <?php if (!$messages): ?><p class="muted">Noch keine Empfänger.</p><?php else: ?>
  <div class="table-wrap"><table class="data"><thead><tr><th scope="col">Name</th><th scope="col">E-Mail</th><th scope="col">Status</th><th scope="col">Versendet</th><th scope="col">Reaktion</th></tr></thead><tbody>
  <?php foreach ($messages as $m): ?>
    <tr><td><a href="<?= e($c->t('/contacts/' . $m['contact_id'])) ?>"><?= e(trim($m['first_name'] . ' ' . $m['last_name'])) ?></a></td><td><?= e($m['to_email']) ?></td>
      <td><?= e(\App\Marketing\Messages::STATUS[$m['status']] ?? $m['status']) ?><?= $m['reason'] ? '<div class="muted small">' . e($m['reason']) . '</div>' : '' ?></td>
      <td class="small"><?= $m['sent_at'] ? e(fmt_dt($m['sent_at'], $c->tz())) : '–' ?></td>
      <td class="small"><?= implode(' · ', array_filter([$m['opened_at'] ? 'geöffnet' : null, $m['clicked_at'] ? 'geklickt' : null, $m['unsubscribed_at'] ? 'abgemeldet' : null])) ?: '–' ?></td></tr>
  <?php endforeach ?>
  </tbody></table></div><?php endif ?>
</section>
