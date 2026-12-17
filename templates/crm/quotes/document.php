<?php
use App\Sales\QuoteItems;
$cur = $v['currency'];
$recipient = trim(($company['name'] ?? '') . "\n" . ($contact ? trim($contact['first_name'] . ' ' . $contact['last_name']) : '') . "\n" . ($company['city'] ?? ''));
?>
<article class="doc" aria-label="Angebot <?= e($q['number']) ?>">
  <header>
    <div class="recipient"><?= e($recipient) ?></div>
    <div class="sender"><?php if ($logoUrl = \App\Support\Logo::url($c, (int)$tenantId)): ?><img class="doc-logo" src="<?= e($logoUrl) ?>" alt=""><?php endif ?><strong><?= e($tenant['name']) ?></strong><?= $sender !== '' ? "\n" . e($sender) : '' ?></div>
  </header>
  <h1>Angebot <?= e($q['number']) ?> · <?= e($q['title']) ?></h1>
  <p class="meta">Version <?= (int)$v['version_no'] ?> vom <?= e(fmt_date(substr($v['created_at'], 0, 10))) ?><?= $v['valid_until'] ? ' · gültig bis ' . e(fmt_date($v['valid_until'])) : '' ?></p>
  <?php if ($v['scope_text']): ?><section class="scope"><?= e($v['scope_text']) ?></section><?php endif ?>
  <?php if ($items): ?>
  <table>
    <thead><tr><th scope="col">Pos.</th><th scope="col">Leistung</th><th scope="col" class="num">Menge</th><th scope="col" class="num">Einzelpreis</th><th scope="col" class="num">Rabatt</th><th scope="col" class="num">USt</th><th scope="col" class="num">Gesamt netto</th></tr></thead>
    <tbody><?php foreach ($items as $it): ?><tr><td><?= (int)$it['position'] ?></td><td><?= e($it['description']) ?></td><td class="num"><?= e(QuoteItems::qty((int)$it['quantity_milli'])) ?><?= $it['unit'] ? ' ' . e($it['unit']) : '' ?></td>
      <td class="num"><?= e(fmt_money((int)$it['unit_price_cents'], $cur)) ?></td><td class="num"><?= (int)$it['discount_pct'] ? (int)$it['discount_pct'] . ' %' : '' ?></td><td class="num"><?= (int)$it['tax_rate'] ?> %</td><td class="num"><?= e(fmt_money((int)$it['total_cents'], $cur)) ?></td></tr><?php endforeach ?></tbody>
    <tfoot><tr><th scope="row" colspan="6">Summe netto</th><td class="num"><?= e(fmt_money($totals['net'], $cur)) ?></td></tr>
      <?php foreach ($totals['taxes'] as $rate => $tax): ?><tr><th scope="row" colspan="6">zzgl. <?= (int)$rate ?> % Umsatzsteuer</th><td class="num"><?= e(fmt_money($tax, $cur)) ?></td></tr><?php endforeach ?>
      <tr><th scope="row" colspan="6">Gesamtbetrag</th><td class="num"><?= e(fmt_money($totals['gross'], $cur)) ?></td></tr></tfoot>
  </table>
  <?php else: ?>
  <table><tbody><tr><th scope="row">Pauschalpreis netto</th><td class="num"><?= e(fmt_money((int)$v['amount_cents'], $cur)) ?></td></tr></tbody></table>
  <p class="meta">Alle Preise zuzüglich der gesetzlichen Umsatzsteuer.</p>
  <?php endif ?>
  <?php if ($terms !== ''): ?><section class="terms"><h2 class="small">Bedingungen</h2><?= e($terms) ?></section><?php endif ?>
  <?php if ($public && $q['status'] === 'sent'): ?>
  <section class="accept" aria-labelledby="h-accept"><h2 id="h-accept" class="small">Angebot annehmen</h2>
    <form method="post" action="/q/<?= e($token ?? '') ?>/accept"><?= $c->csrf() ?>
      <div class="field"><label for="acc-name">Ihr vollständiger Name</label><input id="acc-name" name="name" required minlength="3" maxlength="120" autocomplete="name"></div>
      <label class="check"><input type="checkbox" name="confirm" value="1" required> Ich nehme dieses Angebot (Version <?= (int)$v['version_no'] ?>) verbindlich an.</label>
      <button class="btn btn-primary" type="submit">Verbindlich annehmen</button>
    </form></section>
  <?php elseif ($public && $q['status'] === 'accepted'): ?><p class="meta"><strong>Dieses Angebot wurde angenommen.</strong></p><?php endif ?>
  <?php if ($footer !== ''): ?><footer><?= e($footer) ?></footer><?php endif ?>
</article>
