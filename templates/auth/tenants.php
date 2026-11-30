<h1>Mandant wählen</h1>
<?php if (!$list): ?>
  <p class="muted">Ihr Konto ist noch keinem Mandanten zugeordnet. Bitte nutzen Sie den Einladungslink aus Ihrer E-Mail.</p>
<?php else: ?>
  <ul class="task-list">
    <?php foreach ($list as $m): ?>
      <li><a href="/t/<?= e($m['slug']) ?>"><?= e($m['name']) ?></a><?php if ($m['is_demo']): ?> <span class="badge badge-warning">Testmandant</span><?php endif ?></li>
    <?php endforeach ?>
  </ul>
<?php endif ?>
<?php if (!empty($c->user['is_operator'])): ?><p><a class="btn" href="/platform">Plattformbetrieb öffnen</a></p><?php endif ?>
<form method="post" action="/logout"><?= $c->csrf() ?><button class="btn-link small" type="submit">Abmelden</button></form>
