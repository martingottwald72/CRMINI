<?php
use App\Crm\LeadController;
$actions = '';
if ($canEdit) {
    $actions .= '<a class="btn" href="' . e($c->t('/leads/' . $row['id'] . '/edit')) . '">Bearbeiten</a>';
}
if ($canConvert) {
    $actions .= '<form method="post" action="' . e($c->t('/leads/' . $row['id'] . '/convert')) . '" data-confirm="Lead in eine Verkaufschance überführen?">' . $c->csrf()
        . '<button class="btn btn-primary" type="submit">In Verkaufschance überführen</button></form>';
}
?>
<?= $view->partial('partials/page-header', ['title' => $row['title'], 'crumb' => [$c->t('/leads'), 'Leads'],
    'sub' => '<span class="badge badge-accent">' . e(LeadController::STATUS[$row['status']]) . '</span> ' . e($row['company_name'] ?? ''), 'actions' => $actions]) ?>
<div class="detail">
  <div>
    <section class="card" aria-labelledby="next">
      <h2 id="next">Nächster Schritt</h2>
      <?php if ($row['next_action']): $over = $row['next_action_at'] && $row['next_action_at'] < utc_now(); ?>
        <p><strong><?= e($row['next_action']) ?></strong><?php if ($row['next_action_at']): ?> · <span class="<?= $over ? 'overdue' : 'muted' ?>"><?= $over ? 'überfällig seit ' : 'fällig ' ?><?= e(fmt_dt($row['next_action_at'], $c->tz())) ?></span><?php endif ?></p>
      <?php else: ?><p class="muted">Kein nächster Schritt geplant.<?= $canEdit ? ' Bearbeiten Sie den Lead oder planen Sie unten eine Aufgabe.' : '' ?></p><?php endif ?>
      <?php if ($row['converted_opportunity_id']): ?><p>Überführt in <a href="<?= e($c->t('/opportunities/' . $row['converted_opportunity_id'])) ?>">Verkaufschance öffnen</a>.</p><?php endif ?>
      <?php if ($canEdit && LeadController::TRANSITIONS[$row['status']]): ?>
      <form method="post" action="<?= e($c->t('/leads/' . $row['id'] . '/status')) ?>" class="filters">
        <?= $c->csrf() ?><input type="hidden" name="version" value="<?= (int)$row['version'] ?>">
        <label for="status">Status ändern</label>
        <select id="status" name="status">
          <?php foreach (LeadController::TRANSITIONS[$row['status']] as $to): ?><option value="<?= e($to) ?>"><?= e(LeadController::STATUS[$to]) ?></option><?php endforeach ?>
        </select>
        <button class="btn btn-sm" type="submit">Übernehmen</button>
      </form>
      <?php endif ?>
    </section>
    <?= $view->partial('partials/mail-form', ['c' => $c, 'row' => $row, 'kind' => 'lead']) ?>
    <?= $view->partial('partials/timeline', compact('c', 'timeline', 'refs', 'members')) ?>
  </div>
  <aside class="card" aria-labelledby="props">
    <h2 id="props">Angaben</h2>
    <dl class="props">
      <dt>Unternehmen</dt><dd><?= $row['company_id'] ? '<a href="' . e($c->t('/companies/' . $row['company_id'])) . '">' . e($row['company_name']) . '</a>' : e($row['company_name'] ?? '–') ?></dd>
      <dt>Ansprechperson</dt><dd><?= e($row['contact_name'] ?? '–') ?></dd>
      <dt>E-Mail</dt><dd><?= $row['email'] ? '<a href="mailto:' . e($row['email']) . '">' . e($row['email']) . '</a>' : '–' ?></dd>
      <dt>Telefon</dt><dd><?= e($row['phone'] ?? '–') ?></dd>
      <dt>Quelle</dt><dd><?= e($row['source'] ?? '–') ?><?= $campaign ? ' · Kampagne <a href="' . e($c->t('/campaigns/' . $campaign['id'])) . '">' . e($campaign['name']) . '</a>' : '' ?></dd>
      <dt>Punkte</dt><dd><?= (int)($row['score'] ?? 0) ?></dd>
      <dt>Werbeeinwilligung</dt><dd><?= e(\App\Marketing\Consent::STATUS[$row['email_consent'] ?? 'unknown'] ?? '–') ?>
        <?php if ($consentLog): ?><details><summary class="small">Einwilligungsprotokoll (<?= count($consentLog) ?>)</summary><ul class="plain small"><?php foreach ($consentLog as $l): ?><li><?= e(fmt_dt($l['created_at'], $c->tz())) ?> · <?= e(\App\Marketing\Consent::STATUS[$l['action']] ?? $l['action']) ?> · <?= e($l['source'] ?? '') ?><?= $l['actor'] ? ' · ' . e($l['actor']) : '' ?></li><?php endforeach ?></ul></details><?php endif ?></dd>
      <dt>Priorität</dt><dd><?= e(LeadController::PRIORITY[$row['priority']] ?? $row['priority']) ?></dd>
      <dt>Verantwortlich</dt><dd><?= e($owner ?? 'nicht zugewiesen') ?></dd>
      <dt>Erfasst</dt><dd><?= e(fmt_dt($row['created_at'], $c->tz())) ?></dd>
    </dl>
    <?php if ($row['notes']): ?><h3 class="muted small">Notizen</h3><p class="body"><?= nl2br(e($row['notes'])) ?></p><?php endif ?>
  </aside>
</div>
<?= $view->partial('partials/custom-fields', ['c' => $c, 'resource' => 'lead', 'row' => $row]) ?>
<?= $view->partial('partials/attachments', ['c' => $c, 'resource' => 'lead', 'id' => (int)$row['id'], 'row' => $row]) ?>
<?= $view->partial('partials/privacy', ['c' => $c, 'kind' => 'lead', 'row' => $row]) ?>
