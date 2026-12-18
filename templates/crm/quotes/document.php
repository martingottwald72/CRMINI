<?php
use App\Sales\DocTemplates;
use App\Sales\QuoteItems;
$cur = $v['currency'];
$cfg = $tpl['config'];
$recipient = trim(($company['name'] ?? '') . "\n" . ($contact ? trim($contact['first_name'] . ' ' . $contact['last_name']) : '') . "\n" . ($company['city'] ?? ''));
$fill = fn(string $k) => DocTemplates::rich($cfg[$k], $ph);   // bereinigtes HTML, Platzhalterwerte escaped
$showDisc = (bool)$cfg['show_discount'];
$showTax = (bool)$cfg['show_tax'];
$span = 4 + ($showDisc ? 1 : 0) + ($showTax ? 1 : 0);
?>
<article class="doc" aria-label="<?= e($cfg['heading'] . ' ' . $q['number']) ?>">
  <?= $view->partial('documents/head', ['c' => $c, 'tpl' => $tpl, 'styleNonce' => $styleNonce, 'tenant' => $tenant, 'tenantId' => $tenantId, 'recipient' => $recipient, 'ph' => $ph]) ?>
  <h1><?= e($cfg['heading']) ?> <?= e($q['number']) ?> · <?= e($q['title']) ?></h1>
  <p class="meta">Version <?= (int)$v['version_no'] ?> vom <?= e(fmt_date(substr($v['created_at'], 0, 10))) ?><?= $v['valid_until'] ? ' · gültig bis ' . e(fmt_date($v['valid_until'])) : '' ?></p>
  <?php if ($cfg['intro'] !== ''): ?><section class="intro rich"><?= $fill('intro') ?></section><?php endif ?>
  <?php if ($v['scope_text']): ?><section class="scope"><?= e($v['scope_text']) ?></section><?php endif ?>
  <?php if ($items): ?>
  <table>
    <thead><tr><th scope="col">Pos.</th><th scope="col">Leistung</th><th scope="col" class="num">Menge</th><th scope="col" class="num">Einzelpreis</th><?php if ($showDisc): ?><th scope="col" class="num">Rabatt</th><?php endif ?><?php if ($showTax): ?><th scope="col" class="num">USt</th><?php endif ?><th scope="col" class="num">Gesamt netto</th></tr></thead>
    <tbody><?php foreach ($items as $it): ?><tr><td><?= (int)$it['position'] ?></td><td><?= e($it['description']) ?></td><td class="num"><?= e(QuoteItems::qty((int)$it['quantity_milli'])) ?><?= $it['unit'] ? ' ' . e($it['unit']) : '' ?></td>
      <td class="num"><?= e(fmt_money((int)$it['unit_price_cents'], $cur)) ?></td><?php if ($showDisc): ?><td class="num"><?= (int)$it['discount_pct'] ? (int)$it['discount_pct'] . ' %' : '' ?></td><?php endif ?><?php if ($showTax): ?><td class="num"><?= (int)$it['tax_rate'] ?> %</td><?php endif ?><td class="num"><?= e(fmt_money((int)$it['total_cents'], $cur)) ?></td></tr><?php endforeach ?></tbody>
    <tfoot><tr><th scope="row" colspan="<?= $span ?>">Summe netto</th><td class="num"><?= e(fmt_money($totals['net'], $cur)) ?></td></tr>
      <?php foreach ($totals['taxes'] as $rate => $tax): ?><tr><th scope="row" colspan="<?= $span ?>">zzgl. <?= (int)$rate ?> % Umsatzsteuer</th><td class="num"><?= e(fmt_money($tax, $cur)) ?></td></tr><?php endforeach ?>
      <tr><th scope="row" colspan="<?= $span ?>">Gesamtbetrag</th><td class="num"><?= e(fmt_money($totals['gross'], $cur)) ?></td></tr></tfoot>
  </table>
  <?php else: ?>
  <table><tbody><tr><th scope="row">Pauschalpreis netto</th><td class="num"><?= e(fmt_money((int)$v['amount_cents'], $cur)) ?></td></tr></tbody></table>
  <p class="meta">Alle Preise zuzüglich der gesetzlichen Umsatzsteuer.</p>
  <?php endif ?>
  <?php if ($cfg['terms'] !== ''): ?><section class="terms"><h2 class="small">Bedingungen</h2><div class="rich"><?= $fill('terms') ?></div></section><?php endif ?>
  <?php if ($cfg['closing'] !== ''): ?><section class="closing rich"><?= $fill('closing') ?></section><?php endif ?>
  <?php if ($public && $q['status'] === 'sent'): ?>
  <section class="accept" aria-labelledby="h-accept"><h2 id="h-accept" class="small">Angebot annehmen</h2>
    <form method="post" action="/q/<?= e($token ?? '') ?>/accept"><?= $c->csrf() ?>
      <div class="field"><label for="acc-name">Ihr vollständiger Name</label><input id="acc-name" name="name" required minlength="3" maxlength="120" autocomplete="name"></div>
      <label class="check"><input type="checkbox" name="confirm" value="1" required> Ich nehme dieses Angebot (Version <?= (int)$v['version_no'] ?>) verbindlich an.</label>
      <button class="btn btn-primary" type="submit">Verbindlich annehmen</button>
    </form></section>
  <?php elseif ($public && $q['status'] === 'accepted'): ?><p class="meta"><strong>Dieses Angebot wurde angenommen.</strong></p><?php endif ?>
  <?= $view->partial('documents/foot', ['tpl' => $tpl, 'ph' => $ph]) ?>
</article>
