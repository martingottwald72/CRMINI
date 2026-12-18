<?php $lists = $lists ?? []; ?>
<?php if ($done === 'list'): ?>
<h1>Abgemeldet</h1><p>Sie erhalten keine Newsletter mehr über: <?= e(implode(', ', $lists)) ?>. Andere Nachrichten, denen Sie zugestimmt haben, erhalten Sie weiterhin.</p>
<?php elseif ($done): ?>
<h1>Abgemeldet</h1><p>Sie erhalten keine Werbe-E-Mails mehr von uns. Ihre Einwilligung wurde widerrufen.</p>
<?php else: ?>
<h1>Von E-Mails abmelden</h1>
<?php if ($lists): ?>
<p>Möchten Sie keine Newsletter mehr erhalten?</p>
<form method="post" action="/u/<?= e($token) ?>"><?= $c->csrf() ?><input type="hidden" name="scope" value="list"><button class="btn" type="submit">Nur von „<?= e(implode('“, „', $lists)) ?>“ abmelden</button></form>
<p class="small muted">oder</p>
<form method="post" action="/u/<?= e($token) ?>"><?= $c->csrf() ?><button class="btn btn-primary" type="submit">Keine Werbe-E-Mails mehr erhalten</button></form>
<?php else: ?>
<p>Möchten Sie keine Werbe-E-Mails mehr erhalten?</p>
<form method="post" action="/u/<?= e($token) ?>"><?= $c->csrf() ?><button class="btn btn-primary" type="submit">Jetzt abmelden</button></form>
<?php endif ?>
<?php endif ?>
