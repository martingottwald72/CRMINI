<?php foreach ($flash ?? [] as $f): $err = $f['type'] === 'error'; ?>
<div class="flash flash-<?= e($f['type']) ?>" role="<?= $err ? 'alert' : 'status' ?>"><?= e($f['message']) ?></div>
<?php endforeach ?>
<?php if (!empty($error)): ?><div class="flash flash-error" role="alert"><?= e($error) ?></div><?php endif ?>
