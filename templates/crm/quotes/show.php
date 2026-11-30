<?php
use App\Crm\QuoteController;
$labels = ['sent' => 'Als versendet markieren', 'accepted' => 'Annahme erfassen', 'rejected' => 'Ablehnung erfassen', 'draft' => 'Zurück in Entwurf'];
$badge = ['draft' => '', 'sent' => 'badge-accent', 'accepted' => 'badge-success', 'rejected' => 'badge-danger'];
$actions = '';
if ($canEdit) {
    foreach (QuoteController::TRANSITIONS[$q['status']] as $to) {
        $actions .= '<form method="post" action="' . e($c->t('/quotes/' . $q['id'] . '/status')) . '"' . (in_array($to, ['accepted', 'rejected'], true) ? ' data-confirm="' . e($labels[$to]) . '? Das ist endgültig.' . ($to === 'accepted' ? ' Die Verkaufschance wird auf Gewonnen gesetzt.' : '') . '"' : '') . '>'
            . $c->csrf() . '<input type="hidden" name="version" value="' . (int)$q['version'] . '"><input type="hidden" name="status" value="' . e($to) . '"><button class="btn' . ($to === 'accepted' ? ' btn-primary' : '') . '" type="submit">' . e($labels[$to]) . '</button></form>';
    }
}
$editable = $canEdit && in_array($q['status'], ['draft', 'sent'], true);
?>
<?= $view->partial('partials/page-header', ['title' => $q['number'] . ' · ' . $q['title'], 'crumb' => [$c->t('/quotes'), 'Angebote'],
    'sub' => '<span class="badge ' . $badge[$q['status']] . '">' . e(QuoteController::STATUS[$q['status']]) . '</span> Version ' . (int)$q['current_version'] . ($company ? ' · ' . e($company) : ''), 'actions' => $actions]) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<div class="detail">
  <div>
    <section class="card" aria-labelledby="h-cur">
      <h2 id="h-cur">Aktuelle Version <?= (int)$current['version_no'] ?></h2>
      <div class="kpis">
        <div class="kpi"><div class="value"><?= e(fmt_money((int)$current['amount_cents'], $current['currency'])) ?></div><div class="label">Betrag netto</div></div>
        <div class="kpi"><div class="value"><?= e(fmt_date($current['valid_until'])) ?: '–' ?></div><div class="label">Gültig bis</div></div>
      </div>
      <?php if ($current['scope_text']): ?><h3 class="muted small">Leistungsbeschreibung</h3><p class="body"><?= nl2br(e($current['scope_text'])) ?></p><?php endif ?>
    </section>
    <?php if ($editable): ?>
    <section class="card" aria-labelledby="h-new">
      <h2 id="h-new">Neue Version anlegen</h2>
      <details>
        <summary class="btn btn-sm">Angebot überarbeiten</summary>
        <form method="post" action="<?= e($c->t('/quotes/' . $q['id'] . '/versions')) ?>" class="form">
          <?= $c->csrf() ?><input type="hidden" name="version" value="<?= (int)$q['version'] ?>">
          <?= $view->partial('crm/quotes/version-fields', ['row' => ['amount' => number_format((int)$current['amount_cents'] / 100, 2, ',', '.'), 'currency' => $current['currency'], 'valid_until' => $current['valid_until'], 'scope_text' => $current['scope_text']]]) ?>
          <div class="form-actions"><button class="btn btn-primary" type="submit">Version <?= (int)$q['current_version'] + 1 ?> speichern</button></div>
          <p class="muted small">Version <?= (int)$current['version_no'] ?> bleibt unverändert erhalten. Der Status wird auf „Entwurf“ gesetzt.</p>
        </form>
      </details>
    </section>
    <?php endif ?>
  </div>
  <aside>
    <section class="card" aria-labelledby="h-ref">
      <h2 id="h-ref">Bezug</h2>
      <dl class="props">
        <dt>Verkaufschance</dt><dd><?= $opp ? '<a href="' . e($c->t('/opportunities/' . $opp['id'])) . '">' . e($opp['title']) . '</a>' : '–' ?></dd>
        <dt>Versendet</dt><dd><?= e(fmt_dt($q['sent_at'], $c->tz())) ?: '–' ?></dd>
        <dt>Entschieden</dt><dd><?= e(fmt_dt($q['decided_at'], $c->tz())) ?: '–' ?></dd>
      </dl>
      <?php if ($q['status'] === 'accepted' && $opp): ?><p><a class="btn btn-sm" href="<?= e($c->t('/opportunities/' . $opp['id'])) ?>#h-order">Zur Chance: Auftrag &amp; Projekt anlegen</a></p><?php endif ?>
      <p class="muted small">PDF-Dokumente folgen mit dem Dateimodul.</p>
    </section>
    <section class="card" aria-labelledby="h-versions">
      <h2 id="h-versions">Versionen</h2>
      <ul class="task-list"><?php foreach ($versions as $v): ?>
        <li><div><strong>Version <?= (int)$v['version_no'] ?></strong><?= (int)$v['version_no'] === (int)$q['current_version'] ? ' <span class="badge badge-accent">aktuell</span>' : '' ?>
          <div class="meta"><?= e(fmt_money((int)$v['amount_cents'], $v['currency'])) ?> · <?= e(fmt_dt($v['created_at'], $c->tz())) ?><?= $v['author'] ? ' · ' . e($v['author']) : '' ?></div>
          <?php if ((int)$v['version_no'] !== (int)$q['current_version'] && $v['scope_text']): ?><details><summary class="small">Leistung anzeigen</summary><p class="body small"><?= nl2br(e($v['scope_text'])) ?></p></details><?php endif ?>
        </div></li>
      <?php endforeach ?></ul>
    </section>
  </aside>
</div>
