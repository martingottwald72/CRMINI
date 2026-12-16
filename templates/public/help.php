<?php if ($article): ?>
  <p class="small"><a href="/hilfe/<?= e($t['slug']) ?>">← Alle Hilfeartikel</a></p>
  <h1><?= e($article['title']) ?></h1>
  <?php if ($article['category']): ?><p class="muted small"><?= e($article['category']) ?></p><?php endif ?>
  <div class="body"><?= nl2br(e($article['body'])) ?></div>
  <p class="muted small">Stand: <?= e(fmt_date(substr($article['updated_at'], 0, 10))) ?></p>
<?php else: ?>
  <h1>Hilfe · <?= e($t['name']) ?></h1>
  <form method="get" class="filters" role="search"><label class="visually-hidden" for="hq">Hilfe durchsuchen</label><input id="hq" type="search" name="q" value="<?= e($q) ?>" placeholder="Suchbegriff"><button class="btn" type="submit">Suchen</button></form>
  <?php if (!$rows): ?><p class="muted">Keine Artikel gefunden.</p><?php endif ?>
  <?php $cat = null; foreach ($rows as $r): if ($r['category'] !== $cat): $cat = $r['category']; ?><h2 class="small muted"><?= e($cat ?? 'Allgemein') ?></h2><?php endif ?>
    <p><a href="/hilfe/<?= e($t['slug']) ?>/<?= (int)$r['id'] ?>"><?= e($r['title']) ?></a></p>
  <?php endforeach ?>
<?php endif ?>
