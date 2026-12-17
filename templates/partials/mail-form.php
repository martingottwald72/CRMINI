<?php
/** @var array $row  Kontakt oder Lead; $kind 'contact'|'lead' */
if (!$c->authz()->has('activity.create') || empty($row['email']) || !empty($row['do_not_contact']) || !empty($row['anonymized_at']) || in_array($row['email_consent'] ?? '', ['revoked', 'blocked'], true)) {
    return;
}
$fid = 'mail-' . $kind . '-' . (int)$row['id'];
?>
<section class="card" aria-labelledby="<?= e($fid) ?>-h">
  <details><summary><h2 id="<?= e($fid) ?>-h" class="inline-heading">E-Mail schreiben</h2></summary>
  <form method="post" action="<?= e($c->t('/mail/' . $kind . '/' . (int)$row['id'])) ?>" class="form"><?= $c->csrf() ?>
    <p class="hint">An <?= e($row['email']) ?> – persönliche Nachricht, keine Werbung. Wird im Verlauf festgehalten.</p>
    <div class="field"><label for="<?= e($fid) ?>-s">Betreff</label><input id="<?= e($fid) ?>-s" type="text" name="subject" required maxlength="190"></div>
    <div class="field"><label for="<?= e($fid) ?>-b">Text</label><textarea id="<?= e($fid) ?>-b" name="body" rows="6" required maxlength="20000"></textarea></div>
    <button class="btn btn-primary" type="submit">Senden</button>
  </form></details>
</section>
