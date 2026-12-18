<?php
/** @var array $row  Kontakt oder Lead; $kind 'contact'|'lead' */
if (!$c->authz()->has('activity.create') || empty($row['email']) || !empty($row['do_not_contact']) || !empty($row['anonymized_at']) || in_array($row['email_consent'] ?? '', ['revoked', 'blocked'], true)) {
    return;
}
$fid = 'mail-' . $kind . '-' . (int)$row['id'];
?>
<section class="card" aria-labelledby="<?= e($fid) ?>-h">
  <details><summary><h2 id="<?= e($fid) ?>-h" class="inline-heading">E-Mail schreiben</h2></summary>
  <form method="post" action="<?= e($c->t('/mail/' . $kind . '/' . (int)$row['id'])) ?>" class="form" enctype="multipart/form-data"><?= $c->csrf() ?>
    <p class="hint">An <?= e($row['email']) ?> – persönliche Nachricht, keine Werbung. Wird im Verlauf festgehalten.</p>
    <div class="field"><label for="<?= e($fid) ?>-s">Betreff</label><input id="<?= e($fid) ?>-s" type="text" name="subject" required maxlength="190"></div>
    <?= $view->partial('partials/rich-editor', ['c' => $c, 'id' => $fid . '-b', 'name' => 'body', 'label' => 'Text', 'required' => true, 'rows' => 8,
        'attach' => true, 'files' => \App\Support\Attachments::list($c, $kind, (int)$row['id'])]) ?>
    <button class="btn btn-primary" type="submit">Senden</button>
  </form></details>
</section>
