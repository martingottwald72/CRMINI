<?php
/**
 * Gemeinsamer Mail-Editor (E-036): formatierter Text, optional mit Dateianhängen.
 * Ohne JavaScript bleibt ein normales Textfeld; der Server setzt reinen Text dann in einfache Absätze um (RichText::fromInput).
 * Das umgebende Formular braucht enctype="multipart/form-data", wenn $attach gesetzt ist.
 *
 * @var string $id, $name, $label
 * @var string|null $value        bereinigtes HTML (oder reiner Text)
 * @var bool $required, $attach
 * @var int $rows
 * @var array $files              vorhandene Dateien des Datensatzes zum Mitsenden (id, filename, size_bytes)
 * @var array $images             Bilder zum Einfügen: [['url' => …, 'name' => …], …] (Newsletter)
 * @var array $placeholders       Platzhalter: ['first_name' => 'Vorname', …]
 * @var string|null $hint
 */
use App\Support\Attachments;
use App\Support\RichText;

$value = (string)($value ?? '');
$value = $value !== '' && !RichText::looksLikeHtml($value) ? RichText::fromText($value) : $value;
$required = !empty($required);
$attach = !empty($attach ?? $attachments ?? false);   // „attachments“ als gleichbedeutender Name
$files = $files ?? [];
$images = $images ?? [];
$placeholders = $placeholders ?? [];
?>
<div class="field rte-field">
  <label for="<?= e($id) ?>" id="<?= e($id) ?>-label"><?= e($label) ?></label>
  <textarea id="<?= e($id) ?>" name="<?= e($name) ?>" rows="<?= (int)($rows ?? 8) ?>"<?= $required ? ' required' : '' ?> data-rte
    <?= $images ? ' data-rte-images="' . e((string)json_encode(array_values($images), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . '"' : '' ?>
    <?= $placeholders ? ' data-rte-placeholders="' . e((string)json_encode($placeholders, JSON_UNESCAPED_UNICODE)) . '"' : '' ?>
    <?= !empty($hint) ? ' aria-describedby="' . e($id) . '-hint"' : '' ?>><?= e($value) ?></textarea>
  <?php if (!empty($hint)): ?><div class="hint" id="<?= e($id) ?>-hint"><?= e($hint) ?></div><?php endif ?>
</div>
<?php if ($attach): ?>
<div class="field rte-files">
  <label for="<?= e($id) ?>-files">Anhänge</label>
  <input id="<?= e($id) ?>-files" type="file" name="attachments[]" multiple data-max-total="<?= \App\Support\MailAttachments::MAX_TOTAL ?>" data-max-files="<?= \App\Support\MailAttachments::MAX_FILES ?>"
    accept="<?= e('.' . implode(',.', array_keys(Attachments::TYPES))) ?>" aria-describedby="<?= e($id) ?>-files-hint">
  <ul class="plain small rte-file-list" id="<?= e($id) ?>-files-list" aria-live="polite"></ul>
  <?php if ($files): ?>
  <fieldset class="rte-existing"><legend class="small">Vorhandene Dateien mitsenden</legend><div class="checks">
    <?php foreach ($files as $f): ?><label><input type="checkbox" name="attach_existing[]" value="<?= (int)$f['id'] ?>"> <?= e($f['filename']) ?> <span class="muted">(<?= e(Attachments::humanSize((int)$f['size_bytes'])) ?>)</span></label><?php endforeach ?>
  </div></fieldset>
  <?php endif ?>
  <div class="hint" id="<?= e($id) ?>-files-hint">Bis zu <?= \App\Support\MailAttachments::MAX_FILES ?> Dateien, zusammen höchstens 15 MB: PDF, Bilder, Office-Dokumente, Text, E-Mail, ZIP. Neue Dateien werden zusätzlich unter „Dateien“ abgelegt.</div>
</div>
<?php endif ?>
