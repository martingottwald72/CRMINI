<?php use App\Web\ProductController; ?>
<?= $view->partial('partials/page-header', ['title' => 'Produkte & Leistungen', 'sub' => 'Preisliste für Angebote und Verträge.',
    'actions' => $c->authz()->has('product.create') ? '<a class="btn btn-primary" href="' . e($c->t('/products/new')) . '">Neues Produkt</a>' : '']) ?>
<?php if (!$rows): ?><div class="card"><?= $view->partial('partials/empty', ['heading' => 'Noch keine Produkte', 'text' => 'Legen Sie Leistungen wie „Strategie-Workshop“ oder „Betreuungspauschale (monatlich)“ an.', 'href' => $c->authz()->has('product.create') ? $c->t('/products/new') : null, 'label' => 'Produkt anlegen']) ?></div>
<?php else: ?><div class="table-wrap"><table class="data"><thead><tr><th scope="col">Produkt</th><th scope="col">Abrechnung</th><th scope="col" class="num">Preis netto</th><th scope="col" class="num hide-sm">aktive Verträge</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><a class="row-link" href="<?= e($c->t('/products/' . $r['id'] . '/edit')) ?>"><?= e($r['name']) ?></a><?= $r['is_active'] ? '' : ' <span class="badge">inaktiv</span>' ?><div class="muted small"><?= e($r['sku'] ?? '') ?> · je <?= e($r['unit']) ?> · USt <?= (int)$r['tax_rate'] ?> %</div></td>
<td><?= e(ProductController::RECURRING[$r['recurring']] ?? '') ?></td><td class="num"><?= e(fmt_money((int)$r['price_cents'], $r['currency'])) ?></td><td class="num hide-sm"><?= (int)$r['active_contracts'] ?></td></tr><?php endforeach ?>
</tbody></table></div><?php endif ?>
