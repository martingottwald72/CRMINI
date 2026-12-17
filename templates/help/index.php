<?php /** @var array $groups @var string $q @var ?array $results */ ?>
<div class="help-page">
<a class="help-back small" href="/">← Zurück zur Arbeit</a>
<header class="page-header help-hero">
  <?= $view->partial('help/kapitaen', ['size' => 72]) ?>
  <div>
    <h1>Anleitung</h1>
    <p class="muted">Alles zu CRMini – von der ersten Anmeldung bis zur Administration. Der Kapitän unten rechts zeigt auf jeder Seite die Hilfe zum gerade aktiven Feld.</p>
  </div>
</header>
<form class="card help-search" action="/anleitung" method="get" role="search">
  <label for="help-q">Volltextsuche</label>
  <div class="inline-form"><input id="help-q" name="q" type="search" value="<?= e($q) ?>" placeholder="z. B. Textbaustein, Kündigungsfrist, Farbe …"><button class="btn btn-primary" type="submit">Suchen</button></div>
</form>
<?php if ($results !== null): ?>
<section class="card" aria-labelledby="help-res">
  <h2 id="help-res"><?= count($results) ?> Treffer für „<?= e($q) ?>“</h2>
  <?php if (!$results): ?><p class="muted">Nichts gefunden. Andere Begriffe probieren oder unten im Inhaltsverzeichnis stöbern.</p><?php endif ?>
  <ol class="help-results">
  <?php foreach ($results as $r): ?>
    <li><a href="/anleitung/<?= e($r['id']) ?>?q=<?= e(rawurlencode($q)) ?>"><strong><?= e($r['titel']) ?></strong></a> <span class="muted small"><?= e($r['gruppe']) ?></span><?php if ($r['admin']): ?> <span class="badge badge-accent">Administration</span><?php endif ?><br><span class="small"><?= $r['snippet'] ?></span></li>
  <?php endforeach ?>
  </ol>
</section>
<?php endif ?>
<div class="help-toc grid grid-2">
<?php foreach ($groups as $g => $items): ?>
  <section class="card"><h2><?= e($g) ?></h2><ul>
  <?php foreach ($items as $a): ?><li><a href="/anleitung/<?= e($a['id']) ?>"><?= e($a['titel']) ?></a><?php if ($a['admin']): ?> <span class="badge badge-accent">Administration</span><?php endif ?></li><?php endforeach ?>
  </ul></section>
<?php endforeach ?>
</div>
</div>
