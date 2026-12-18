<?php
use App\Sales\DocTemplates;
$isNew = empty($row['id']);
$action = $isNew ? $c->t('/document-templates') : $c->t('/document-templates/' . $row['id']);
?>
<?= $view->partial('partials/page-header', ['title' => $title, 'crumb' => [$c->t('/document-templates'), 'Dokumentvorlagen'],
    'sub' => e(DocTemplates::KINDS[$row['kind']][0] ?? '') . (!empty($row['is_default']) && !$isNew ? ' · <span class="badge badge-accent">Standard</span>' : '')]) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<div class="doc-editor">
<form method="post" action="<?= e($action) ?>" enctype="multipart/form-data" class="form card" data-live-preview>
  <?= $c->csrf() ?>
  <input type="hidden" name="kind" value="<?= e($row['kind']) ?>">
  <input type="hidden" name="version" value="<?= (int)($row['version'] ?? 0) ?>">
  <input type="hidden" name="id" value="<?= (int)($row['id'] ?? 0) ?>">
  <div class="field"><label for="dt-name">Name der Vorlage <span class="req" aria-hidden="true">*</span></label><input id="dt-name" name="name" value="<?= e($row['name']) ?>" maxlength="120" required placeholder="z. B. Standard mit Logo"></div>
  <?php if (empty($row['is_default']) || $isNew): ?><div class="field"><label class="check"><input type="checkbox" name="is_default" value="1"<?= !empty($row['is_default']) ? ' checked' : '' ?>> Als Standardvorlage verwenden</label></div><?php endif ?>
  <?= $view->partial('admin/doc-templates/fields', ['c' => $c, 'cfg' => $cfg, 'kind' => $row['kind'], 'upload' => true, 'ownLogo' => $ownLogo, 'tenantLogo' => $tenantLogo]) ?>
  <div class="form-actions">
    <button class="btn btn-primary" type="submit">Speichern</button>
    <button class="btn" type="submit" formaction="<?= e($c->t('/document-templates/preview')) ?>" formtarget="doc-preview" formnovalidate data-preview-button>Vorschau aktualisieren</button>
    <a class="btn" href="<?= e($c->t('/document-templates')) ?>">Abbrechen</a>
  </div>
</form>
<section class="preview" aria-labelledby="h-prev">
  <h2 id="h-prev" class="small">Vorschau mit Beispieldaten</h2>
  <iframe name="doc-preview" title="Vorschau des Dokuments" src="<?= e($isNew ? 'about:blank' : $c->t('/document-templates/' . $row['id'] . '/preview')) ?>"></iframe>
  <?php if (!$isNew): ?>
  <div class="form-actions">
    <form method="post" action="<?= e($c->t('/document-templates/' . $row['id'] . '/copy')) ?>" class="inline-form"><?= $c->csrf() ?><button class="btn btn-sm" type="submit">Kopieren</button></form>
    <form method="post" action="<?= e($c->t('/document-templates/' . $row['id'] . '/delete')) ?>" class="inline-form" data-confirm="Vorlage „<?= e($row['name']) ?>“ löschen? Angebote mit dieser Vorlage nutzen danach die Standardvorlage."><?= $c->csrf() ?><button class="btn btn-sm btn-danger" type="submit">Löschen</button></form>
  </div>
  <?php endif ?>
</section>
</div>
