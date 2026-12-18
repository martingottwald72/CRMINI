<?php
use App\Billing\Invoices;
use App\Sales\QuoteItems;
$draft = $inv['status'] === 'draft';
$isCredit = (int)$inv['type_code'] === 381;
$v = '<input type="hidden" name="version" value="' . (int)$inv['version'] . '">';
$actions = '';
if ($draft) {
    $actions .= '<a class="btn" href="' . e($c->t('/invoices/' . $inv['id'] . '/pdf')) . '" target="_blank" rel="noopener">Vorschau (PDF)</a>';
} else {
    $actions .= '<a class="btn" href="' . e($c->t('/invoices/' . $inv['id'] . '/pdf')) . '" target="_blank" rel="noopener">PDF öffnen</a>'
        . '<a class="btn" href="' . e($c->t('/invoices/' . $inv['id'] . '/xml')) . '">XML (' . ($inv['format'] === 'xrechnung' ? 'XRechnung' : 'ZUGFeRD') . ')</a>';
}
$badge = match (true) { $inv['status'] === 'paid' => 'badge-success', $draft => 'badge-accent', $inv['status'] === 'cancelled' || $isCredit => '',
    $inv['due_date'] && $inv['due_date'] < gmdate('Y-m-d') => 'badge-danger', default => 'badge-warning' };
?>
<?= $view->partial('partials/page-header', ['title' => $title, 'crumb' => [$c->t('/invoices'), 'Rechnungen'],
    'sub' => '<span class="badge ' . $badge . '">' . e(Invoices::statusLabel($inv)) . '</span> ' . e($company['name'] ?? '') . ' · ' . e(fmt_money((int)$inv['gross_cents'], $inv['currency'])) . ' brutto',
    'actions' => $actions]) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<?php if ($draft && $problems): ?>
  <div class="flash flash-info" role="status"><strong>Vor dem Festschreiben noch ergänzen:</strong><ul><?php foreach ($problems as $p): ?><li><?= e($p) ?></li><?php endforeach ?></ul>
    <?php if ($c->authz()->has('tenant.admin')): ?><a href="<?= e($c->t('/settings/invoicing')) ?>">Rechnungsangaben einrichten</a> · <?php endif ?>
    <?php if ($company): ?><a href="<?= e($c->t('/companies/' . $company['id'] . '/edit')) ?>">Kundendaten bearbeiten</a><?php endif ?></div>
<?php endif ?>
<div class="grid grid-2">
  <section class="card" aria-labelledby="h-i">
    <h2 id="h-i"><?= e(Invoices::label($inv)) ?></h2>
    <dl class="props">
      <dt>Nummer</dt><dd><?= e($inv['number'] ?: 'wird beim Festschreiben vergeben') ?></dd>
      <?php if ($inv['issue_date']): ?><dt>Rechnungsdatum</dt><dd><?= e(fmt_date($inv['issue_date'])) ?></dd><?php endif ?>
      <?php if (!$isCredit && $inv['due_date']): ?><dt>Fällig</dt><dd><?= e(fmt_date($inv['due_date'])) ?></dd><?php endif ?>
      <?php if ($inv['paid_at']): ?><dt>Bezahlt am</dt><dd><?= e(fmt_date($inv['paid_at'])) ?></dd><?php endif ?>
      <dt>Format</dt><dd><?= e(Invoices::FORMATS[$inv['format']] ?? $inv['format']) ?></dd>
      <dt>Kunde</dt><dd><?= $company ? '<a href="' . e($c->t('/companies/' . $company['id'])) . '">' . e($company['name']) . '</a>' : '–' ?></dd>
      <?php if ($order): ?><dt>Auftrag</dt><dd><a href="<?= e($c->t('/orders/' . $order['id'])) ?>"><?= e($order['number']) ?></a> · <?= e(fmt_money((int)$order['amount_cents'], $order['currency'])) ?> netto, davon berechnet <?= e(fmt_money($invoiced, $order['currency'])) ?></dd><?php endif ?>
      <?php foreach ($related as $r): ?><dt><?= (int)$r['type_code'] === 381 ? 'Storniert durch' : 'Storniert' ?></dt><dd><a href="<?= e($c->t('/invoices/' . $r['id'])) ?>"><?= e(Invoices::label($r) . ' ' . $r['number']) ?></a></dd><?php endforeach ?>
      <?php if ($inv['sent_at']): ?><dt>Versendet</dt><dd><?= e(fmt_dt($inv['sent_at'], $c->tz())) ?> an <?= e($inv['sent_to']) ?></dd><?php endif ?>
      <?php if (!$draft): ?><dt>Prüfsumme (SHA-256)</dt><dd class="small"><code><?= e(substr((string)($inv['format'] === 'xrechnung' ? $inv['xml_sha256'] : $inv['pdf_sha256']), 0, 16)) ?>…</code></dd><?php endif ?>
    </dl>
    <?php if (!$draft): ?><p class="muted small">Festgeschrieben am <?= e(fmt_dt($inv['issued_at'], $c->tz())) ?>. Rechnung und Rechnungsdaten sind unveränderlich archiviert; Korrekturen nur per Storno.</p><?php endif ?>
  </section>
  <section class="card" aria-labelledby="h-act">
    <h2 id="h-act">Nächster Schritt</h2>
    <?php if (!$canEdit): ?><p class="muted">Sie können diese Rechnung ansehen, aber nicht bearbeiten.</p>
    <?php elseif ($draft): ?>
      <p>Prüfen Sie Positionen und Leistungszeitraum. Beim Festschreiben vergibt CRMini die Rechnungsnummer und erzeugt die E-Rechnung; danach ist keine Änderung mehr möglich.</p>
      <form method="post" action="<?= e($c->t('/invoices/' . $inv['id'] . '/issue')) ?>" data-confirm="Rechnung jetzt festschreiben? Danach ist sie unveränderlich."><?= $c->csrf() ?><?= $v ?>
        <button class="btn btn-primary" type="submit"<?= $problems ? ' disabled aria-describedby="h-act"' : '' ?>>Festschreiben und Nummer vergeben</button></form>
      <form method="post" action="<?= e($c->t('/invoices/' . $inv['id'] . '/discard')) ?>" data-confirm="Entwurf verwerfen?" class="inline-form"><?= $c->csrf() ?><button class="btn-link small" type="submit">Entwurf verwerfen</button></form>
    <?php else: ?>
      <form method="post" action="<?= e($c->t('/invoices/' . $inv['id'] . '/send')) ?>" class="form"><?= $c->csrf() ?>
        <div class="field"><label for="to_email">An</label><input id="to_email" type="email" name="to_email" required value="<?= e($inv['sent_to'] ?: ($recipient ?? '')) ?>" aria-describedby="h-to">
          <div class="hint" id="h-to">Vorbelegt mit der Rechnungs-E-Mail des Kunden, sonst der Kontaktperson des Auftrags.</div></div>
        <div class="field"><label for="message">Persönliche Nachricht (optional)</label><textarea id="message" name="message" rows="3"><?= e($mailText) ?></textarea></div>
        <button class="btn<?= $inv['sent_at'] ? '' : ' btn-primary' ?>" type="submit"><?= $inv['sent_at'] ? 'Erneut senden' : 'Per E-Mail senden' ?></button></form>
      <?php if (!$isCredit && $inv['status'] === 'issued'): ?>
        <form method="post" action="<?= e($c->t('/invoices/' . $inv['id'] . '/paid')) ?>" class="filters"><?= $c->csrf() ?><?= $v ?>
          <div class="field"><label for="paid_at">Zahlungseingang am</label><input id="paid_at" type="date" name="paid_at" value="<?= e(gmdate('Y-m-d')) ?>"></div>
          <button class="btn" type="submit">Als bezahlt markieren</button></form>
      <?php elseif ($inv['status'] === 'paid'): ?>
        <form method="post" action="<?= e($c->t('/invoices/' . $inv['id'] . '/paid')) ?>" class="inline-form"><?= $c->csrf() ?><?= $v ?><input type="hidden" name="undo" value="1"><button class="btn-link small" type="submit">Zahlungseingang zurücknehmen</button></form>
      <?php endif ?>
      <?php if (!$isCredit && in_array($inv['status'], ['issued', 'paid'], true)): ?>
        <details><summary>Rechnung stornieren</summary>
          <form method="post" action="<?= e($c->t('/invoices/' . $inv['id'] . '/cancel')) ?>" class="form" data-confirm="Rechnung stornieren? Es entsteht eine Rechnungskorrektur mit eigener Nummer."><?= $c->csrf() ?><?= $v ?>
            <div class="field"><label for="reason">Grund (erscheint auf der Rechnungskorrektur)</label><input id="reason" name="reason" maxlength="500"></div>
            <button class="btn btn-danger" type="submit">Stornieren</button></form></details>
      <?php endif ?>
    <?php endif ?>
  </section>
</div>
<?php if ($draft && $canEdit): ?>
<form method="post" action="<?= e($c->t('/invoices/' . $inv['id'])) ?>" class="form card"><?= $c->csrf() ?><?= $v ?>
  <h2>Entwurf bearbeiten</h2>
  <div class="form-row">
    <div class="field"><label for="title">Bezeichnung (intern und im Betreff)</label><input id="title" name="title" maxlength="190" value="<?= e($inv['title']) ?>"></div>
    <div class="field"><label for="format">Format</label><select id="format" name="format"><?php foreach (Invoices::FORMATS as $k => $l): ?><option value="<?= e($k) ?>"<?= $inv['format'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select></div>
  </div>
  <div class="form-row">
    <div class="field"><label for="period_start">Leistungszeitraum von</label><input id="period_start" type="date" name="period_start" value="<?= e($inv['period_start'] ?? '') ?>"></div>
    <div class="field"><label for="period_end">bis</label><input id="period_end" type="date" name="period_end" value="<?= e($inv['period_end'] ?? '') ?>"></div>
    <div class="field"><label for="due_days">Zahlungsziel (Tage)</label><input id="due_days" type="number" min="0" max="365" name="due_days" value="<?= (int)$inv['due_days'] ?>"></div>
  </div>
  <div class="field"><label for="buyer_order_reference">Bestellnummer des Kunden</label><input id="buyer_order_reference" name="buyer_order_reference" maxlength="100" value="<?= e($inv['buyer_order_reference'] ?? '') ?>"></div>
  <?= $view->partial('billing/items', ['items' => $items, 'products' => $products]) ?>
  <div class="field"><label for="note">Hinweistext auf der Rechnung</label><textarea id="note" name="note" rows="3" maxlength="2000"><?= e($inv['note'] ?? '') ?></textarea></div>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Entwurf speichern</button></div>
</form>
<?php else: ?>
<section class="card" aria-labelledby="h-pos"><h2 id="h-pos">Positionen</h2>
  <div class="table-wrap"><table class="data">
    <thead><tr><th scope="col">Pos.</th><th scope="col">Leistung</th><th scope="col" class="num">Menge</th><th scope="col" class="num">Einzelpreis</th><th scope="col" class="num">USt</th><th scope="col" class="num">Netto</th></tr></thead>
    <tbody><?php foreach ($items as $it): ?><tr><td><?= (int)$it['position'] ?></td><td><?= e($it['description']) ?><?= (int)$it['discount_pct'] ? ' <span class="muted small">(−' . (int)$it['discount_pct'] . ' %)</span>' : '' ?></td>
      <td class="num"><?= e(QuoteItems::qty((int)$it['quantity_milli']) . ($it['unit'] ? ' ' . $it['unit'] : '')) ?></td><td class="num"><?= e(fmt_money((int)$it['unit_price_cents'], $inv['currency'])) ?></td>
      <td class="num"><?= (int)$it['tax_rate'] ?> %</td><td class="num"><?= e(fmt_money((int)$it['total_cents'], $inv['currency'])) ?></td></tr><?php endforeach ?></tbody>
    <tfoot><tr><th scope="row" colspan="5">Netto</th><td class="num"><?= e(fmt_money((int)$inv['net_cents'], $inv['currency'])) ?></td></tr>
      <tr><th scope="row" colspan="5">Umsatzsteuer</th><td class="num"><?= e(fmt_money((int)$inv['tax_cents'], $inv['currency'])) ?></td></tr>
      <tr><th scope="row" colspan="5">Brutto</th><td class="num"><strong><?= e(fmt_money((int)$inv['gross_cents'], $inv['currency'])) ?></strong></td></tr></tfoot>
  </table></div>
</section>
<?php endif ?>
<?php if ($messages): ?>
<section class="card" aria-labelledby="h-m"><h2 id="h-m">Versand</h2><ul class="plain small"><?php foreach ($messages as $m): ?>
  <li><?= e(fmt_dt($m['sent_at'] ?: $m['created_at'], $c->tz())) ?> · <?= e($m['to_email']) ?> · <?= e(\App\Marketing\Messages::STATUS[$m['status']] ?? $m['status']) ?><?= $m['reason'] ? ' (' . e($m['reason']) . ')' : '' ?></li>
<?php endforeach ?></ul></section>
<?php endif ?>
