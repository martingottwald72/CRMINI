<?php
/**
 * Logo-Vorschau mit feinem Rahmen (zeigt die tatsächliche Fläche der Datei) und Dateiangaben (E-041).
 * @var string|null $url   Logo-URL
 * @var array|null  $info  Logo::info()
 * @var string      $name  ursprünglicher Dateiname (optional)
 * @var string      $alt
 * @var int|null    $widthMm  Druckbreite → effektive Auflösung (dpi)
 */
use App\Support\Attachments;
$name = (string)($name ?? '');
?>
<?php if ($url && $info): ?>
<figure class="logo-info">
  <div class="logo-frame"><img src="<?= e($url) ?>" alt="<?= e($alt ?? 'Logo') ?>"></div>
  <figcaption><dl class="props small">
    <?php if ($name !== ''): ?><dt>Datei</dt><dd><?= e($name) ?></dd><?php endif ?>
    <dt>Typ</dt><dd><?= e($info['type']) ?></dd>
    <dt>Größe</dt><dd><?= e(Attachments::humanSize((int)$info['bytes'])) ?></dd>
    <dt>Abmessung</dt><dd><?= $info['width'] && $info['height'] ? (int)$info['width'] . ' × ' . (int)$info['height'] . ' px' . ($info['vector'] ? ' (beliebig skalierbar)' : '') : ($info['vector'] ? 'skalierbar (ohne Größenangabe)' : '–') ?></dd>
    <?php if (!empty($widthMm) && !$info['vector'] && $info['width']): $dpi = (int)round($info['width'] / ((int)$widthMm / 25.4)); ?>
      <dt>Druck</dt><dd>bei <?= (int)$widthMm ?> mm Breite ≈ <?= $dpi ?> dpi<?= $dpi < 150 ? ' – <strong>für den Druck eher zu gering</strong> (empfohlen ab 300 dpi)' : ($dpi < 300 ? ' – ausreichend, besser ab 300 dpi' : ' – gut') ?></dd>
    <?php endif ?>
  </dl></figcaption>
</figure>
<?php else: ?>
<p class="small muted">Kein Logo hinterlegt.</p>
<?php endif ?>
