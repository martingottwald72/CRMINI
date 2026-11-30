<header class="page-header">
  <div>
    <?php if (!empty($crumb)): ?><div class="crumbs"><a href="<?= e($crumb[0]) ?>"><?= e($crumb[1]) ?></a></div><?php endif ?>
    <h1><?= e($title) ?></h1>
    <?php if (!empty($sub)): ?><div class="sub"><?= $sub /* bereits escaped */ ?></div><?php endif ?>
  </div>
  <?php if (!empty($actions)): ?><div class="actions"><?= $actions /* bereits escaped */ ?></div><?php endif ?>
</header>
