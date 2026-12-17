<?php if (empty($embed)): ?><h1><?= e($f['name']) ?></h1>
<p class="muted small"><?= e($f['tenant_name']) ?></p><?php endif ?>
<?php if ($done): ?>
  <div class="flash flash-success" role="status"><?= e($done === 'confirm_sent' ? ($f['success_text'] ?: 'Bitte bestätigen Sie Ihre Anfrage über den Link in der E-Mail.') : 'Vielen Dank! Ihre Anfrage ist eingegangen.') ?></div>
<?php else: ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<form method="post" action="/f/<?= e($f['public_token']) ?>" class="form"><?php if (!empty($embed)): ?><input type="hidden" name="embed" value="1"><?php endif ?>
  <div class="field"><label for="name">Name <span class="req" aria-hidden="true">*</span></label><input id="name" name="name" required maxlength="190" autocomplete="name" value="<?= e($old['name'] ?? '') ?>"></div>
  <div class="field"><label for="email">E-Mail <span class="req" aria-hidden="true">*</span></label><input id="email" type="email" name="email" required autocomplete="email" value="<?= e($old['email'] ?? '') ?>"></div>
  <div class="field"><label for="company">Firma</label><input id="company" name="company" maxlength="190" autocomplete="organization" value="<?= e($old['company'] ?? '') ?>"></div>
  <div class="field"><label for="phone">Telefon</label><input id="phone" name="phone" maxlength="60" autocomplete="tel" value="<?= e($old['phone'] ?? '') ?>"></div>
  <div class="field"><label for="message">Ihre Nachricht</label><textarea id="message" name="message" rows="5"><?= e($old['message'] ?? '') ?></textarea></div>
  <div class="visually-hidden" aria-hidden="true"><label for="website">Website</label><input id="website" name="website" tabindex="-1" autocomplete="off"></div>
  <?php if ($f['target'] === 'lead'): ?><label class="check small"><input type="checkbox" name="consent" value="1" required> <?= e($f['consent_text']) ?></label><?php endif ?>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Absenden</button></div>
</form>
<?php endif ?>
