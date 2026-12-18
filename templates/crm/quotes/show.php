<?php
use App\Crm\QuoteController;
use App\Sales\QuoteItems;
$totals = $items ? QuoteItems::totals($items) : null;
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
        <?php if ($totals): ?><div class="kpi"><div class="value"><?= e(fmt_money($totals['gross'], $current['currency'])) ?></div><div class="label">Brutto</div></div><?php endif ?>
        <div class="kpi"><div class="value"><?= e(fmt_date($current['valid_until'])) ?: '–' ?></div><div class="label">Gültig bis</div></div>
      </div>
      <?php if ($items): ?>
      <div class="table-wrap"><table class="data">
        <caption class="visually-hidden">Positionen Version <?= (int)$current['version_no'] ?></caption>
        <thead><tr><th scope="col">Nr.</th><th scope="col">Beschreibung</th><th scope="col" class="num">Menge</th><th scope="col" class="num">Einzelpreis</th><th scope="col" class="num">Rabatt</th><th scope="col" class="num">USt</th><th scope="col" class="num">Summe netto</th></tr></thead>
        <tbody><?php foreach ($items as $it): ?><tr><td><?= (int)$it['position'] ?></td><td><?= e($it['description']) ?></td><td class="num"><?= e(QuoteItems::qty((int)$it['quantity_milli'])) ?><?= $it['unit'] ? ' ' . e($it['unit']) : '' ?></td>
          <td class="num"><?= e(fmt_money((int)$it['unit_price_cents'], $current['currency'])) ?></td><td class="num"><?= (int)$it['discount_pct'] ? (int)$it['discount_pct'] . ' %' : '–' ?></td><td class="num"><?= (int)$it['tax_rate'] ?> %</td><td class="num"><?= e(fmt_money((int)$it['total_cents'], $current['currency'])) ?></td></tr><?php endforeach ?></tbody>
        <tfoot><tr><th scope="row" colspan="6">Netto</th><td class="num"><?= e(fmt_money($totals['net'], $current['currency'])) ?></td></tr>
          <?php foreach ($totals['taxes'] as $rate => $tax): ?><tr><th scope="row" colspan="6">zzgl. <?= (int)$rate ?> % USt</th><td class="num"><?= e(fmt_money($tax, $current['currency'])) ?></td></tr><?php endforeach ?>
          <tr><th scope="row" colspan="6">Gesamt brutto</th><td class="num"><strong><?= e(fmt_money($totals['gross'], $current['currency'])) ?></strong></td></tr></tfoot>
      </table></div>
      <?php endif ?>
      <?php if ($current['scope_text']): ?><h3 class="muted small">Leistungsbeschreibung</h3><p class="body"><?= nl2br(e($current['scope_text'])) ?></p><?php endif ?>
    </section>
    <?php if ($editable): ?>
    <section class="card" aria-labelledby="h-new">
      <h2 id="h-new">Neue Version anlegen</h2>
      <details>
        <summary class="btn btn-sm">Angebot überarbeiten</summary>
        <form method="post" action="<?= e($c->t('/quotes/' . $q['id'] . '/versions')) ?>" class="form">
          <?= $c->csrf() ?><input type="hidden" name="version" value="<?= (int)$q['version'] ?>">
          <?= $view->partial('crm/quotes/version-fields', ['row' => ['amount' => $items ? '' : number_format((int)$current['amount_cents'] / 100, 2, ',', '.'), 'currency' => $current['currency'], 'valid_until' => $current['valid_until'], 'scope_text' => $current['scope_text']], 'items' => $items, 'products' => $products]) ?>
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
      <p><a class="btn btn-sm" href="<?= e($c->t('/quotes/' . $q['id'] . '/document')) ?>" target="_blank" rel="noopener">Dokument drucken / PDF</a>
        <?php if ($editable): ?><a class="btn btn-sm" href="<?= e($c->t('/quotes/' . $q['id'] . '/document/edit')) ?>">Dokument bearbeiten</a><?php endif ?></p>
      <?php if (!empty($q['doc_config'])): ?><p class="small muted">Dieses Angebot hat eine eigene Fassung des Dokuments<?= $q['status'] === 'sent' ? ' (beim Versand festgehalten oder bearbeitet)' : '' ?>.</p><?php endif ?>
      <?php if (count($templates) > 1 && $editable): ?>
      <form method="post" action="<?= e($c->t('/quotes/' . $q['id'] . '/template')) ?>" class="filters"><?= $c->csrf() ?><input type="hidden" name="version" value="<?= (int)$q['version'] ?>">
        <label for="q-tpl">Dokumentvorlage</label>
        <select id="q-tpl" name="template_id"><option value="">Standardvorlage</option><?php foreach ($templates as $tid => $tname): ?><option value="<?= (int)$tid ?>"<?= (int)($q['template_id'] ?? 0) === $tid ? ' selected' : '' ?>><?= e($tname) ?></option><?php endforeach ?></select>
        <button class="btn btn-sm" type="submit"<?= !empty($q['doc_config']) ? '' : '' ?>>Übernehmen</button></form>
        <?php if (!empty($q['doc_config'])): ?><p class="hint">Eine andere Vorlage ersetzt die eigene Fassung des Dokuments.</p><?php endif ?>
      <?php elseif (!empty($q['template_id']) && isset($templates[(int)$q['template_id']])): ?><p class="small muted">Dokumentvorlage: <?= e($templates[(int)$q['template_id']]) ?></p><?php endif ?>
    </section>
    <?php if ($editable): ?>
    <section class="card" aria-labelledby="h-send">
      <h2 id="h-send">An Kunden senden</h2>
      <form method="post" action="<?= e($c->t('/quotes/' . $q['id'] . '/send')) ?>" class="form" enctype="multipart/form-data"><?= $c->csrf() ?><input type="hidden" name="version" value="<?= (int)$q['version'] ?>">
        <div class="field"><label for="qs-to">Empfänger</label><input id="qs-to" type="email" name="to_email" value="<?= e($recipient ?? '') ?>" required></div>
        <?php $qsSn = \App\Support\Snippets::forUse($c->db(), $c->tenantId(), 'insert', 'sales', null);
        $qsVars = $qsSn ? ['agent' => (string)($c->user['name'] ?? '')] + \App\Support\Snippets::vars($c->db(), $c->tenantId(), []) : [];
        if ($qsSn): ?><div class="field"><label for="qs-sn">Textbaustein</label><select id="qs-sn" name="snippet_id" data-snippet-target="qs-msg"><option value="">–</option><?php foreach ($qsSn as $sn): ?><option value="<?= (int)$sn['id'] ?>" data-text="<?= e(\App\Support\Snippets::render($sn['body'], $qsVars)) ?>"><?= e($sn['title']) ?></option><?php endforeach ?></select></div><?php endif ?>
        <?= $view->partial('partials/rich-editor', ['c' => $c, 'id' => 'qs-msg', 'name' => 'message', 'label' => 'Persönliche Nachricht (optional)', 'rows' => 5,
            'attach' => true, 'files' => $attachments]) ?>
        <button class="btn btn-sm" type="submit">Angebot senden</button>
        <p class="hint">Der Kunde erhält einen persönlichen Link zur Online-Ansicht (gültig bis zum Ablauf des Angebots). Der Status wird „Versendet“.</p>
      </form>
    </section>
    <?php endif ?>
    <?= $view->partial('partials/attachments', ['c' => $c, 'resource' => 'quote', 'id' => (int)$q['id'], 'files' => $attachments, 'canEdit' => $canEdit]) ?>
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
