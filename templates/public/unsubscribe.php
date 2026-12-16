<?php if ($done): ?>
<h1>Abgemeldet</h1><p>Sie erhalten keine Werbe-E-Mails mehr von uns. Ihre Einwilligung wurde widerrufen.</p>
<?php else: ?>
<h1>Von E-Mails abmelden</h1><p>Möchten Sie keine Werbe-E-Mails mehr erhalten?</p>
<form method="post" action="/u/<?= e($token) ?>"><?= $c->csrf() ?><button class="btn btn-primary" type="submit">Jetzt abmelden</button></form>
<?php endif ?>
