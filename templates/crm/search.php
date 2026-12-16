<?php $labels = ['company' => 'Unternehmen', 'contact' => 'Kontakte', 'lead' => 'Leads', 'opportunity' => 'Verkaufschancen', 'quote' => 'Angebote', 'order' => 'Aufträge',
    'contract' => 'Verträge', 'case' => 'Tickets', 'campaign' => 'Kampagnen', 'project' => 'Projekte', 'kb' => 'Wissensartikel']; ?>
<?= $view->partial('partials/page-header', ['title' => 'Suche']) ?>
<form method="get" class="filters" role="search">
  <label class="visually-hidden" for="q">Suchbegriff</label>
  <input id="q" type="search" name="q" value="<?= e($q) ?>" placeholder="Mindestens 2 Zeichen" autofocus>
  <button class="btn btn-primary" type="submit">Suchen</button>
</form>
<?php if (mb_strlen($q) >= 2 && !$results): ?>
  <div class="card"><?= $view->partial('partials/empty', ['heading' => 'Keine Treffer', 'text' => 'Es werden nur Datensätze durchsucht, die Sie sehen dürfen.']) ?></div>
<?php endif ?>
<div class="grid grid-2">
<?php foreach ($results as $res => $group): ?>
  <section class="card" aria-labelledby="r-<?= e($res) ?>">
    <h2 id="r-<?= e($res) ?>"><?= e($labels[$res]) ?> <span class="badge"><?= count($group['rows']) ?></span></h2>
    <ul class="task-list"><?php foreach ($group['rows'] as $r): ?>
      <li><div><a href="<?= e($c->t($group['path'] . $r['id'])) ?>"><?= e($r['label']) ?></a><?php if ($r['sub']): ?><div class="meta"><?= e($r['sub']) ?></div><?php endif ?></div></li>
    <?php endforeach ?></ul>
  </section>
<?php endforeach ?>
</div>
