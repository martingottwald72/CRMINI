<?php
/** @var \App\Core\Ctx $c */
$t = $c->tenant;
$path = $c->req->path;
$nav = static function (string $href, string $label, bool $exact = false) use ($path) {
    $active = $exact ? $path === $href : ($path === $href || str_starts_with($path, $href . '/'));
    return '<li><a href="' . e($href) . '"' . ($active ? ' aria-current="page"' : '') . '>' . e($label) . '</a></li>';
};
?><!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ? $title . ' · ' : '') ?><?= e($t['name'] ?? 'CRMini') ?></title>
<link rel="stylesheet" href="/assets/app.css">
<?php if (is_file(CRMINI_ROOT . '/public/assets/override.css')): ?><link rel="stylesheet" href="/assets/override.css"><?php endif ?>
<script src="/assets/app.js" defer></script>
</head>
<body>
<a class="skip" href="#main">Zum Inhalt springen</a>
<div class="app">
  <aside class="sidebar">
    <div class="brand" aria-hidden="true"></div>
    <?php if ($c->user): ?>
    <div class="tenant-switch">
      <details>
        <summary aria-label="Aktiver Mandant: <?= e($t['name'] ?? 'keiner') ?>. Mandant wechseln">
          <span class="small muted">Mandant</span>
          <span class="tenant-name"><?= e($t['name'] ?? 'Kein Mandant gewählt') ?></span>
          <?php if (!empty($t['is_demo'])): ?><span class="badge badge-warning">Testmandant</span><?php endif ?>
        </summary>
        <ul class="menu">
          <?php foreach ($c->memberships() as $m): ?>
            <li><a href="/t/<?= e($m['slug']) ?>"<?= ($t && $m['slug'] === $t['slug']) ? ' aria-current="true"' : '' ?>><?= e($m['name']) ?><?= $m['is_demo'] ? ' (Test)' : '' ?></a></li>
          <?php endforeach ?>
          <li><a href="/tenants">Alle Mandanten …</a></li>
        </ul>
      </details>
    </div>
    <?php endif ?>
    <nav aria-label="Hauptnavigation">
      <ul class="nav">
      <?php if ($t && $c->authz): $a = $c->authz; $b = '/t/' . $t['slug']; ?>
        <?= $nav($b, 'Start', true) ?>
        <?php if ($a->scope('lead', 'read') || $a->has('lead.create')) echo $nav("$b/leads", 'Leads') ?>
        <?php if ($a->scope('opportunity', 'read')) { echo $nav("$b/pipeline", 'Pipeline'); echo $nav("$b/opportunities", 'Verkaufschancen'); } ?>
        <?php if ($a->scope('quote', 'read')) echo $nav("$b/quotes", 'Angebote') ?>
        <?php if ($a->scope('order', 'read')) echo $nav("$b/orders", 'Aufträge') ?>
        <?php if ($a->scope('project', 'read')) echo $nav("$b/projects", 'Projekte') ?>
        <?php if ($a->scope('company', 'read')) echo $nav("$b/companies", 'Unternehmen') ?>
        <?php if ($a->scope('contact', 'read')) echo $nav("$b/contacts", 'Kontakte') ?>
        <?php if ($a->scope('activity', 'read')) echo $nav("$b/tasks", 'Aufgaben') ?>
        <?= $nav("$b/search", 'Suche') ?>
        <?php if ($a->has('users.admin')): ?>
          <li class="sep" aria-hidden="true">Verwaltung</li>
          <?= $nav("$b/admin/members", 'Nutzer & Rollen') ?>
        <?php endif ?>
      <?php endif ?>
      <?php if (!empty($c->user['is_operator'])): ?>
          <li class="sep" aria-hidden="true">Betrieb</li>
          <?= $nav('/platform', 'Plattformbetrieb') ?>
      <?php endif ?>
      </ul>
    </nav>
    <?php if ($c->user): ?>
    <div class="sidebar-foot">
      <div><?= e($c->user['name'] ?: $c->user['email']) ?></div>
      <div class="muted small"><?= e($c->user['email']) ?></div>
      <form method="post" action="/logout"><?= $c->csrf() ?><button class="btn-link small" type="submit">Abmelden</button></form>
    </div>
    <?php endif ?>
  </aside>
  <main class="main" id="main" tabindex="-1">
    <?php if (!empty($t['is_demo'])): ?><div class="demo-banner" role="note">Testmandant mit frei erfundenen Daten – kein Nachrichtenversand an Kontakte.</div><?php endif ?>
    <?= $view->partial('partials/flash', ['flash' => $flash]) ?>
    <?= $content ?>
  </main>
</div>
</body>
</html>
