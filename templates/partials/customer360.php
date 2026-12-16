<?php
use App\Marketing\Campaigns;
use App\Marketing\Consent;
use App\Sales\Contracts;
use App\Service\Cases;
$d = \App\Web\Customer360::data($c, $kind, $row);
?>
<h2 class="small muted">Kundensicht</h2>
<div><?php foreach ($d['tags'] as $tg): ?><span class="tag"><?= e($tg['name']) ?><?php if ($canEdit): ?> <form method="post" action="<?= e($c->t('/tags')) ?>" class="inline-form"><?= $c->csrf() ?><input type="hidden" name="resource" value="<?= e($kind) ?>"><input type="hidden" name="record_id" value="<?= (int)$row['id'] ?>"><input type="hidden" name="remove" value="<?= (int)$tg['id'] ?>"><button class="btn-link small" type="submit" aria-label="Schlagwort <?= e($tg['name']) ?> entfernen">×</button></form><?php endif ?></span><?php endforeach ?></div>
<?php if ($canEdit): ?><form method="post" action="<?= e($c->t('/tags')) ?>" class="filters"><?= $c->csrf() ?><input type="hidden" name="resource" value="<?= e($kind) ?>"><input type="hidden" name="record_id" value="<?= (int)$row['id'] ?>"><input type="hidden" name="remove" value=""><label class="visually-hidden" for="tag-<?= $kind ?>">Schlagwort</label><input id="tag-<?= $kind ?>" name="tag" maxlength="60" placeholder="Schlagwort"><button class="btn btn-sm" type="submit">+</button></form><?php endif ?>
<?php if ($kind === 'contact'): ?>
  <dl class="props small"><dt>Werbeeinwilligung</dt><dd><?= e(Consent::STATUS[$row['email_consent']] ?? '–') ?><?= $row['consent_at'] ? ' seit ' . e(fmt_dt($row['consent_at'], $c->tz(), 'd.m.Y')) : '' ?><?= $row['do_not_contact'] ? ' · Sperrvermerk' : '' ?></dd>
  <dt>Lebenszyklus</dt><dd><?= e($row['lifecycle_stage']) ?> · <?= (int)$row['score'] ?> Punkte</dd></dl>
  <?php if ($canEdit): ?><details><summary class="small">Einwilligung erfassen/widerrufen</summary>
    <form method="post" action="<?= e($c->t('/contacts/' . $row['id'] . '/consent')) ?>" class="form"><?= $c->csrf() ?>
      <div class="field"><label for="cs-st">Status</label><select id="cs-st" name="status"><option value="granted">erteilt</option><option value="revoked">widerrufen</option></select></div>
      <div class="field"><label for="cs-src">Herkunft / Nachweis</label><input id="cs-src" name="source" maxlength="120" placeholder="z. B. Visitenkarte Messe, E-Mail vom 03.12."></div>
      <button class="btn btn-sm" type="submit">Speichern</button></form></details><?php endif ?>
  <?php if ($d['consent']): ?><details><summary class="small">Einwilligungsprotokoll (<?= count($d['consent']) ?>)</summary><ul class="plain small"><?php foreach ($d['consent'] as $l): ?><li><?= e(fmt_dt($l['created_at'], $c->tz())) ?> · <?= e(Consent::STATUS[$l['action']] ?? $l['action']) ?> · <?= e($l['source'] ?? '') ?><?= $l['actor'] ? ' · ' . e($l['actor']) : '' ?></li><?php endforeach ?></ul></details><?php endif ?>
  <?php if ($d['campaigns']): ?><h3 class="small muted">Kampagnen</h3><ul class="plain small"><?php foreach ($d['campaigns'] as $k): ?><li><a href="<?= e($c->t('/campaigns/' . $k['id'])) ?>"><?= e($k['name']) ?></a> · <?= e(Campaigns::MEMBER_STATUS[$k['status']] ?? $k['status']) ?></li><?php endforeach ?></ul><?php endif ?>
<?php endif ?>
<h3 class="small muted">Tickets</h3>
<?php if ($d['cases']): ?><ul class="plain small"><?php foreach ($d['cases'] as $k): ?><li><a href="<?= e($c->t('/cases/' . $k['id'])) ?>"><?= e($k['number'] . ' ' . $k['subject']) ?></a> · <?= e(Cases::STATUS[$k['status']]) ?></li><?php endforeach ?></ul><?php else: ?><p class="muted small">keine</p><?php endif ?>
<?php if ($c->authz()->has('case.create')): ?><a class="btn btn-sm" href="<?= e($c->t('/cases/new?' . $kind . '_id=' . (int)$row['id'])) ?>">Ticket anlegen</a><?php endif ?>
<h3 class="small muted">Verträge</h3>
<?php if ($d['contracts']): ?><ul class="plain small"><?php foreach ($d['contracts'] as $k): ?><li><a href="<?= e($c->t('/contracts/' . $k['id'])) ?>"><?= e($k['number'] . ' ' . $k['title']) ?></a> · <?= e(Contracts::STATUS[$k['status']]) ?><?= $k['end_date'] ? ' bis ' . e(fmt_date($k['end_date'])) : '' ?></li><?php endforeach ?></ul><?php else: ?><p class="muted small">keine</p><?php endif ?>
<?php if ($kind === 'company' && $c->authz()->has('contract.create')): ?><a class="btn btn-sm" href="<?= e($c->t('/contracts/new?company_id=' . (int)$row['id'])) ?>">Vertrag anlegen</a><?php endif ?>
<?php if ($d['surveys']): ?><h3 class="small muted">Bewertungen</h3><ul class="plain small"><?php foreach ($d['surveys'] as $s): ?><li><?= strtoupper(e($s['type'])) ?> <?= (int)$s['score'] ?> · <?= e(fmt_dt($s['answered_at'], $c->tz(), 'd.m.Y')) ?></li><?php endforeach ?></ul><?php endif ?>
<?php if ($d['mails']): ?><h3 class="small muted">E-Mails</h3><ul class="plain small"><?php foreach ($d['mails'] as $m): ?><li><?= e(fmt_dt($m['sent_at'] ?? $m['created_at'], $c->tz(), 'd.m.Y')) ?> · <?= e($m['subject']) ?> · <?= e(['queued' => 'geplant', 'sending' => 'wird gesendet', 'sent' => 'gesendet', 'failed' => 'fehlgeschlagen', 'suppressed' => 'nicht gesendet'][$m['status']] ?? $m['status']) ?></li><?php endforeach ?></ul><?php endif ?>
