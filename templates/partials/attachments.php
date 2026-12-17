<?php
use App\Support\Attachments;
$files = $files ?? Attachments::list($c, $resource, (int)$id);
$canEdit = $canEdit ?? (isset($row) && $c->authz()->can($resource, 'update', $row));
?>
<section class="card" id="dateien" aria-labelledby="h-files-<?= e($resource) ?>">
  <h2 id="h-files-<?= e($resource) ?>">Dateien</h2>
  <?php if ($files): ?><ul class="plain small"><?php foreach ($files as $f): ?>
    <li><a href="<?= e($c->t('/files/' . $f['id'])) ?>"><?= e($f['filename']) ?></a> · <?= e(Attachments::humanSize((int)$f['size_bytes'])) ?> · <?= e(fmt_dt($f['created_at'], $c->tz(), 'd.m.Y')) ?><?= $f['uploader'] ? ' · ' . e($f['uploader']) : '' ?>
      <?php if ($canEdit): ?><form method="post" action="<?= e($c->t('/files/' . $f['id'] . '/delete')) ?>" class="inline-form" data-confirm="Datei „<?= e($f['filename']) ?>“ entfernen?"><?= $c->csrf() ?><button class="btn-link small" type="submit">entfernen<span class="visually-hidden"> <?= e($f['filename']) ?></span></button></form><?php endif ?></li>
  <?php endforeach ?></ul><?php else: ?><p class="muted small">Noch keine Dateien.</p><?php endif ?>
  <?php if ($canEdit): ?>
  <form method="post" action="<?= e($c->t('/files')) ?>" enctype="multipart/form-data" class="filters"><?= $c->csrf() ?>
    <input type="hidden" name="resource" value="<?= e($resource) ?>"><input type="hidden" name="record_id" value="<?= (int)$id ?>">
    <label class="visually-hidden" for="file-<?= e($resource) ?>">Datei</label><input id="file-<?= e($resource) ?>" type="file" name="file" required accept="<?= e('.' . implode(',.', array_keys(Attachments::TYPES))) ?>">
    <button class="btn btn-sm" type="submit">Hochladen</button>
  </form>
  <p class="hint">Bis 10 MB: PDF, Bilder, Office-Dokumente, Text, E-Mail, ZIP.</p>
  <?php endif ?>
</section>
