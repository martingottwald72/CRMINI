<?php use App\Service\Surveys; [$min, $max, $q] = Surveys::TYPES[$r['type']]; ?>
<h1>Ihre Bewertung</h1>
<?php if ($r['answered_at']): ?><p>Vielen Dank – Sie haben bereits bewertet.</p><?php else: ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<form method="post" action="/s/<?= e($token) ?>" class="form"><?= $c->csrf() ?>
  <fieldset class="field"><legend class="label"><?= e($q) ?></legend>
    <div class="scale"><?php for ($i = $min; $i <= $max; $i++): ?><label><input type="radio" name="score" value="<?= $i ?>" required><?= $i ?></label><?php endfor ?></div>
    <div class="hint"><?= $r['type'] === 'nps' ? '0 = unwahrscheinlich, 10 = äußerst wahrscheinlich' : '1 = unzufrieden, 5 = sehr zufrieden' ?></div></fieldset>
  <div class="field"><label for="comment">Möchten Sie uns noch etwas sagen?</label><textarea id="comment" name="comment" rows="3"></textarea></div>
  <button class="btn btn-primary" type="submit">Bewertung senden</button>
</form><?php endif ?>
