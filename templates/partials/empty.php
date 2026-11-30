<div class="empty">
  <h2><?= e($heading) ?></h2>
  <p><?= e($text) ?></p>
  <?php if (!empty($href)): ?><a class="btn btn-primary" href="<?= e($href) ?>"><?= e($label) ?></a><?php endif ?>
</div>
