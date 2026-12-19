<?php
/** @var \App\Core\Ctx $c */
$t = $c->tenant;
$path = $c->req->path;
$nav = static function (string $href, string $label, bool $exact = false) use ($path) {
    $active = $exact ? $path === $href : ($path === $href || str_starts_with($path, $href . '/'));
    return '<li><a href="' . e($href) . '"' . ($active ? ' aria-current="page"' : '') . '>' . e($label) . '</a></li>';
};
?><!doctype html>
<html lang="de" data-theme="<?= e(\App\Support\Themes::valid($t ? \App\Support\Settings::get($c->db(), (int)$t['id'], 'color_set') : null)) ?>">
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
    <?= $view->partial('partials/brand', ['c' => $c]) ?>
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
        <?php $unread = \App\Support\Notifications::unread($c->db(), (int)$t['id'], $c->userId()); ?>
        <li><a href="<?= e("$b/notifications") ?>" class="bell"<?= str_starts_with($path, "$b/notifications") ? ' aria-current="page"' : '' ?>>Benachrichtigungen<?= $unread ? ' <span class="count">' . $unread . '<span class="visually-hidden"> ungelesen</span></span>' : '' ?></a></li>
        <?php if ($a->scope('activity', 'read')) echo $nav("$b/tasks", 'Aufgaben') ?>
        <?= $nav("$b/search", 'Suche') ?>
        <?php if ($a->scope('campaign', 'read') || $a->has('marketing.admin') || $a->has('import.run')): ?>
          <li class="sep" aria-hidden="true">Marketing</li>
          <?php if ($a->scope('campaign', 'read')) echo $nav("$b/campaigns", 'Kampagnen') ?>
          <?php if ($a->has('marketing.admin')) { echo $nav("$b/newsletters", 'Newsletter', str_starts_with($path, "$b/newsletters/catchers")); echo $nav("$b/newsletters/catchers", 'Mail-Catcher'); echo $nav("$b/lists", 'Verteiler'); echo $nav("$b/segments", 'Zielgruppen'); echo $nav("$b/templates", 'E-Mail-Vorlagen'); echo $nav("$b/forms", 'Formulare'); } ?>
          <?php if ($a->has('import.run')) echo $nav("$b/import", 'Adressen importieren') ?>
        <?php endif ?>
        <li class="sep" aria-hidden="true">Vertrieb</li>
        <?php if ($a->scope('lead', 'read') || $a->has('lead.create')) echo $nav("$b/leads", 'Leads') ?>
        <?php if ($a->scope('opportunity', 'read')) { echo $nav("$b/pipeline", 'Pipeline'); echo $nav("$b/opportunities", 'Verkaufschancen'); } ?>
        <?php if ($a->scope('quote', 'read')) echo $nav("$b/quotes", 'Angebote') ?>
        <?php if ($a->scope('order', 'read')) echo $nav("$b/orders", 'Aufträge') ?>
        <?php if ($a->scope('invoice', 'read')) echo $nav("$b/invoices", 'Rechnungen') ?>
        <?php if ($a->scope('project', 'read')) echo $nav("$b/projects", 'Projekte') ?>
        <?php if ($a->scope('contract', 'read')) echo $nav("$b/contracts", 'Verträge') ?>
        <?php if ($a->scope('product', 'read')) echo $nav("$b/products", 'Produkte') ?>
        <?php if ($a->scope('company', 'read')) echo $nav("$b/companies", 'Unternehmen') ?>
        <?php if ($a->scope('contact', 'read')) echo $nav("$b/contacts", 'Kontakte') ?>
        <?php if ($a->scope('contact', 'merge') || $a->scope('company', 'merge')) echo $nav("$b/duplicates", 'Dubletten') ?>
        <?php if ($a->scope('case', 'read') || $a->scope('kb', 'read')): ?>
          <li class="sep" aria-hidden="true">Kundenservice</li>
          <?php if ($a->scope('case', 'read')) echo $nav("$b/cases", 'Tickets') ?>
          <?php if ($a->scope('kb', 'read')) echo $nav("$b/kb", 'Wissensdatenbank') ?>
        <?php endif ?>
        <?php if ($a->has('reports.read')): ?><li class="sep" aria-hidden="true">Steuerung</li><?= $nav("$b/reports", 'Auswertungen') ?><?php endif ?>
        <li class="sep" aria-hidden="true">Verwaltung</li>
        <?php if ($a->has('workflow.admin')) echo $nav("$b/workflows", 'Workflows') ?>
        <?php if ($a->has('tenant.admin') || $a->has('service.admin') || $a->has('marketing.admin')) { echo $nav("$b/snippets", 'Textbausteine'); echo $nav("$b/settings", 'Einstellungen'); } ?>
        <?php if ($a->has('tenant.admin')) echo $nav("$b/document-templates", 'Dokumentvorlagen') ?>
        <?php if ($a->has('users.admin')) { echo $nav("$b/admin/members", 'Nutzer & Rollen'); echo $nav("$b/admin/audit", 'Änderungsprotokoll'); } ?>
        <?= $nav("$b/devices", 'Apps & Geräte') ?>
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
<?= $view->partial('help/button', ['helpTemplate' => $helpTemplate ?? '']) ?>
</body>
</html>
