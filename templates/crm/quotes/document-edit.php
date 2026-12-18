<?= $view->partial('partials/page-header', ['title' => $title, 'crumb' => [$c->t('/quotes/' . $q['id']), $q['number'] . ' · ' . $q['title']],
    'sub' => $tpl['custom'] ? 'Eigene Fassung dieses Angebots (Grundlage: ' . e($tpl['name']) . ')' : 'Grundlage: Vorlage „' . e($tpl['name']) . '“ – Änderungen gelten nur für dieses Angebot']) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<div class="doc-editor">
<form method="post" action="<?= e($c->t('/quotes/' . $q['id'] . '/document/edit')) ?>" class="form card" data-live-preview>
  <?= $c->csrf() ?>
  <input type="hidden" name="version" value="<?= (int)$q['version'] ?>">
  <p class="hint">Positionen, Beträge und Leistungsbeschreibung änderst du über „Neue Version“ im Angebot. Hier gestaltest du Texte, Logo, Farben und Größen des Dokuments.</p>
  <?= $view->partial('admin/doc-templates/fields', ['c' => $c, 'cfg' => $cfg, 'kind' => 'quote', 'upload' => false, 'ownLogo' => $ownLogo, 'tenantLogo' => $tenantLogo]) ?>
  <div class="form-actions">
    <button class="btn btn-primary" type="submit">Speichern</button>
    <button class="btn" type="submit" formaction="<?= e($c->t('/quotes/' . $q['id'] . '/document/preview')) ?>" formtarget="doc-preview" formnovalidate data-preview-button>Vorschau aktualisieren</button>
    <a class="btn" href="<?= e($c->t('/quotes/' . $q['id'])) ?>">Abbrechen</a>
  </div>
</form>
<section class="preview" aria-labelledby="h-prev">
  <h2 id="h-prev" class="small">Vorschau dieses Angebots</h2>
  <iframe name="doc-preview" title="Vorschau des Angebotsdokuments" src="about:blank"></iframe>
  <?php if ($tpl['custom']): ?>
  <form method="post" action="<?= e($c->t('/quotes/' . $q['id'] . '/document/reset')) ?>" class="inline-form" data-confirm="Eigene Fassung verwerfen? Das Dokument folgt dann wieder der Vorlage „<?= e($tpl['name']) ?>“."><?= $c->csrf() ?><input type="hidden" name="version" value="<?= (int)$q['version'] ?>"><button class="btn btn-sm" type="submit">Auf Vorlage zurücksetzen</button></form>
  <?php endif ?>
</section>
</div>
