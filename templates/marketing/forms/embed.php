<?php $q = http_build_query(['variant' => $variant, 'width' => $width, 'height' => $height]); ?>
<?= $view->partial('partials/page-header', ['title' => $title, 'sub' => e($row['name']), 'crumb' => [$c->t('/forms/' . $row['id']), $row['name']]]) ?>
<?php if (!empty($paged)): ?><div class="flash flash-info" role="status">Das Formular hat mehrere Seiten. Seitenweise blättern lässt es sich nur im eingebetteten Fenster (iframe); als reines HTML stehen alle Seiten untereinander.</div><?php endif ?>
<?php if (!$row['is_active']): ?><div class="flash flash-info" role="status">Das Formular ist inaktiv. Eingebunden zeigt es „nicht verfügbar“, bis Sie es aktivieren.</div><?php endif ?>
<form method="get" action="<?= e($c->t('/forms/' . $row['id'] . '/embed')) ?>" class="form card">
  <?= $view->partial('partials/fields', ['row' => ['variant' => $variant, 'width' => $width, 'height' => $height], 'fields' => [
      ['variant', 'Art der Einbindung', 'select', 'options' => $variants, 'required' => true,
          'hint' => 'Reines HTML übernimmt Schrift und Farben Ihrer Website. Das iframe zeigt die CRMini-Seite in einem Rahmen.'],
      ['width', 'Breite', 'text', 'max' => 8, 'half' => true, 'hint' => 'Höchstbreite, z. B. 100%, 600px oder 40rem. Schmaler wird das Formular auf kleinen Bildschirmen automatisch.'],
      ['height', 'Höhe in Pixeln (nur iframe)', 'number', 'min' => '200', 'half' => true],
  ]]) ?>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Code aktualisieren</button><a class="btn" href="<?= e($c->t('/forms/' . $row['id'])) ?>">Formular bearbeiten</a></div>
</form>
<section class="card embed-code" aria-labelledby="embed-code-h">
  <h2 id="embed-code-h">HTML-Code</h2>
  <p class="muted small">Kopieren Sie den Code an die gewünschte Stelle Ihrer Website (z. B. in einen HTML-Block). Eingänge landen wie gewohnt im CRM<?= in_array($row['target'], ['lead', 'newsletter'], true) ? ', mit Double-Opt-In' : '' ?>. Nach Änderungen an den Feldern kopieren Sie den Code bitte neu.</p>
  <label for="embed-code" class="visually-hidden">HTML-Code zum Kopieren</label>
  <textarea id="embed-code" class="code" rows="<?= $variant === 'iframe' ? 3 : 14 ?>" readonly spellcheck="false"><?= e($code) ?></textarea>
  <div class="form-actions"><button class="btn btn-primary" type="button" data-copy="embed-code" data-copied="Kopiert ✓">HTML kopieren</button></div>
</section>
<section class="card" aria-labelledby="embed-preview-h">
  <h2 id="embed-preview-h">Vorschau</h2>
  <p class="muted small">So sieht der Code ohne die Gestaltung Ihrer Website aus. In der Vorschau lässt sich nichts absenden.</p>
  <iframe class="embed-preview" sandbox="" title="Vorschau des eingebundenen Formulars" src="<?= e($c->t('/forms/' . $row['id'] . '/embed/preview') . '?' . $q) ?>"></iframe>
</section>
