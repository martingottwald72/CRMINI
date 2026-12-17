<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?: 'CRMini') ?> · CRMini</title>
<link rel="stylesheet" href="/assets/app.css">
<script src="/assets/app.js" defer></script>
</head>
<body>
<main class="plain" id="main">
  <div class="card">
    <?= $view->partial('partials/brand', ['c' => $c, 'tenantId' => $brandTenantId ?? null, 'tenantName' => $brandTenantName ?? null]) ?>
    <?= $view->partial('partials/flash', ['flash' => $flash]) ?>
    <?= $content ?>
  </div>
</main>
<?php if (str_starts_with((string)($helpTemplate ?? ''), 'auth/')): /* Hilfe nur auf Anmelde-Seiten, nicht auf Kundenseiten */ ?><?= $view->partial('help/button', ['helpTemplate' => $helpTemplate]) ?><?php endif ?>
</body>
</html>
