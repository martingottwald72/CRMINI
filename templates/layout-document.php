<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($title ?: 'Dokument') ?></title>
<link rel="stylesheet" href="/assets/app.css">
<script src="/assets/app.js" defer></script>
</head>
<body class="doc-body">
<?php if (empty($preview)): ?><div class="doc-toolbar"><button class="btn btn-primary" type="button" data-print>Drucken / als PDF sichern</button></div><?php endif ?>
<main id="main"><?= $content ?></main>
</body>
</html>
