<?php
/** Fuß eines Kundendokuments: bis zu drei Spalten (z. B. Anschrift · Bank · Register), E-040. */
use App\Sales\DocTemplates;
$cols = array_values(array_filter(array_map(fn($k) => DocTemplates::rich($tpl['config'][$k], $ph), ['footer_1', 'footer_2', 'footer_3']), fn($t) => $t !== ''));
?>
<?php if ($cols): ?><footer class="doc-cols doc-cols-<?= count($cols) ?>"><?php foreach ($cols as $col): ?><div class="rich"><?= $col /* bereinigt (RichText) */ ?></div><?php endforeach ?></footer><?php endif ?>
