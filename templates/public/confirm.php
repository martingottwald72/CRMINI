<h1>Anfrage bestätigen</h1>
<?php if ($done): ?><p>Ihre Anfrage ist bereits bestätigt. Vielen Dank!</p><?php else: ?>
<p>Bitte bestätigen Sie Ihre Anfrage und Ihre Einwilligung mit einem Klick.</p>
<form method="post" action="/f/confirm/<?= e($token) ?>"><?= $c->csrf() ?><button class="btn btn-primary" type="submit">Jetzt bestätigen</button></form>
<?php endif ?>
