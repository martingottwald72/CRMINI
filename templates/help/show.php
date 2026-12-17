<?php /** @var array $a @var ?array $prev @var ?array $next */ ?>
<div class="help-page">
<a class="help-back small" href="/">← Zurück zur Arbeit</a>
<nav class="crumbs" aria-label="Pfad"><a href="/anleitung">Anleitung</a> › <?= e($a['gruppe']) ?></nav>
<header class="page-header"><h1><?= e($a['titel']) ?><?php if ($a['admin']): ?> <span class="badge badge-accent">Administration</span><?php endif ?></h1></header>
<form class="help-search-inline" action="/anleitung" method="get" role="search"><label class="visually-hidden" for="help-q2">Anleitung durchsuchen</label><input id="help-q2" name="q" type="search" placeholder="Anleitung durchsuchen …" value="<?= e((string)($c->req->query['q'] ?? '')) ?>"></form>
<div class="help-layout">
  <?php if (count($a['toc']) > 2): ?>
  <nav class="help-side card" aria-label="Inhalt dieses Kapitels"><strong class="small">Auf dieser Seite</strong><ul>
    <?php foreach ($a['toc'] as $t): if ($t['level'] > 3) continue; ?><li><a href="#<?= e($t['anker']) ?>"><?= e($t['text']) ?></a></li><?php endforeach ?>
  </ul></nav>
  <?php endif ?>
  <article class="card help-article"><?= $a['html'] ?></article>
</div>
<nav class="help-pager" aria-label="Weitere Kapitel">
  <?php if ($prev): ?><a class="btn" href="/anleitung/<?= e($prev['id']) ?>">← <?= e($prev['titel']) ?></a><?php endif ?>
  <a class="btn" href="/anleitung">Inhaltsverzeichnis</a>
  <?php if ($next): ?><a class="btn" href="/anleitung/<?= e($next['id']) ?>"><?= e($next['titel']) ?> →</a><?php endif ?>
</nav>
</div>
