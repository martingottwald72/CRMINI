<h1><?= e($title) ?></h1>
<?php if ($done): ?><p><?= $newsletter ? 'Ihre Anmeldung ist bereits bestätigt. Vielen Dank!' : 'Ihre Anfrage ist bereits bestätigt. Vielen Dank!' ?></p><?php else: ?>
<?= $view->partial('partials/flash', ['error' => $error ?? null]) ?>
<p><?= $newsletter ? 'Bitte bestätigen Sie Ihre Newsletter-Anmeldung mit einem Klick.' : 'Bitte bestätigen Sie Ihre Anfrage und Ihre Einwilligung mit einem Klick.' ?></p>
<form method="post" action="/f/confirm/<?= e($token) ?>" class="form"><?= $c->csrf() ?>
  <?php if ($lists): ?>
  <input type="hidden" name="topics_shown" value="1">
  <fieldset class="field choice"><legend class="label">Ihre Themen</legend>
    <?php if ($text !== ''): ?><p class="small muted"><?= nl2br(e($text)) ?></p><?php endif ?>
    <?php foreach ($lists as $l): ?><label class="check"><input type="checkbox" name="topics[]" value="<?= (int)$l['list_id'] ?>"<?= in_array((int)$l['list_id'], $picked, true) ? ' checked' : '' ?>> <?= e($l['name']) ?><?php if ($l['description']): ?> <span class="small muted">– <?= e($l['description']) ?></span><?php endif ?></label><?php endforeach ?>
  </fieldset>
  <?php endif ?>
  <button class="btn btn-primary" type="submit"><?= $newsletter ? 'Anmeldung bestätigen' : 'Jetzt bestätigen' ?></button>
</form>
<?php endif ?>
