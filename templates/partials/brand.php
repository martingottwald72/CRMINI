<?php
/** Kopf oben links: eigenes Logo des Mandanten, sonst Standardlogo der Plattform, sonst Schriftzug „CRMini“ (E-033). */
$logoUrl = \App\Support\Logo::url($c, isset($tenantId) ? (int)$tenantId : null);
$logoName = ($tenantName ?? '') !== '' ? $tenantName : ($c->tenant['name'] ?? 'Logo');
?>
<?php if ($logoUrl): ?><div class="brand brand-logo"><img src="<?= e($logoUrl) ?>" alt="<?= e($logoName) ?>"></div><?php else: ?><div class="brand" aria-hidden="true"></div><?php endif ?>
