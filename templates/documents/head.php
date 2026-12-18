<?php
/**
 * Kopf eines Kundendokuments nach Dokumentvorlage (E-040) – gemeinsam für Angebote und künftig Rechnungen.
 * Erwartet: $tpl (DocTemplates::resolve), $styleNonce, $tenant, $tenantId, $recipient (Klartext), $ph (Platzhalter).
 */
use App\Sales\DocTemplates;
$cfg = $tpl['config'];
$logoUrl = DocTemplates::logoUrl($c, (int)$tenantId, $tpl);
$sender = DocTemplates::rich($cfg['sender'], $ph);   // bereinigtes HTML, Platzhalterwerte escaped
?>
<style nonce="<?= e($styleNonce) ?>"><?= DocTemplates::css($cfg) ?></style>
<?php if ($logoUrl): ?><div class="doc-logo-row doc-logo-<?= e($cfg['logo_position']) ?>"><img class="doc-logo" src="<?= e($logoUrl) ?>" alt="<?= e($tenant['name']) ?>"></div><?php endif ?>
<header>
  <div class="recipient-block">
    <?php if ($cfg['return_line'] !== ''): ?><div class="return-line"><?= e(DocTemplates::fill($cfg['return_line'], $ph)) ?></div><?php endif ?>
    <div class="recipient"><?= e($recipient) ?></div>
  </div>
  <div class="sender"><strong><?= e($tenant['name']) ?></strong><?php if ($sender !== ''): ?><div class="rich"><?= $sender ?></div><?php endif ?></div>
</header>
