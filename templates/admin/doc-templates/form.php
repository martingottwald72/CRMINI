<?php
use App\Sales\DocTemplates;
$isNew = empty($row['id']);
$action = $isNew ? $c->t('/document-templates') : $c->t('/document-templates/' . $row['id']);
$sel = fn(string $name, array $opts, string $cur) => implode('', array_map(fn($k, $l) => '<option value="' . e($k) . '"' . ((string)$k === $cur ? ' selected' : '') . '>' . e(is_array($l) ? $l[0] : $l) . '</option>', array_keys($opts), $opts));
$ph = DocTemplates::PLACEHOLDERS[$row['kind']] ?? [];
?>
<?= $view->partial('partials/page-header', ['title' => $title, 'crumb' => [$c->t('/document-templates'), 'Dokumentvorlagen'],
    'sub' => e(DocTemplates::KINDS[$row['kind']][0] ?? '') . (!empty($row['is_default']) && !$isNew ? ' · <span class="badge badge-accent">Standard</span>' : '')]) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<div class="doc-editor">
<form method="post" action="<?= e($action) ?>" enctype="multipart/form-data" class="form card" data-live-preview>
  <?= $c->csrf() ?>
  <input type="hidden" name="kind" value="<?= e($row['kind']) ?>">
  <input type="hidden" name="version" value="<?= (int)($row['version'] ?? 0) ?>">
  <input type="hidden" name="id" value="<?= (int)($row['id'] ?? 0) ?>">
  <div class="field"><label for="dt-name">Name der Vorlage <span class="req" aria-hidden="true">*</span></label><input id="dt-name" name="name" value="<?= e($row['name']) ?>" maxlength="120" required placeholder="z. B. Standard mit Logo"></div>
  <?php if (empty($row['is_default']) || $isNew): ?><div class="field"><label class="check"><input type="checkbox" name="is_default" value="1"<?= !empty($row['is_default']) ? ' checked' : '' ?>> Als Standardvorlage verwenden</label></div><?php endif ?>

  <fieldset><legend>Logo</legend>
    <div class="field"><label for="dt-lm">Logo auf dem Dokument</label><select id="dt-lm" name="logo_mode"><?= $sel('logo_mode', DocTemplates::LOGO_MODES, (string)$cfg['logo_mode']) ?></select>
      <div class="hint"><?= $tenantLogo ? 'Das Mandantenlogo stammt aus Einstellungen → Eigenes Logo.' : 'Noch kein Mandantenlogo hinterlegt (Einstellungen → Eigenes Logo) – oder hier ein eigenes Dokumentlogo hochladen.' ?></div></div>
    <div class="field"><label for="dt-lf"><?= $logoUrl ? 'Eigenes Dokumentlogo ersetzen' : 'Eigenes Dokumentlogo' ?></label>
      <?php if ($logoUrl): ?><div class="logo-preview"><img src="<?= e($logoUrl) ?>" alt="Aktuelles Dokumentlogo"></div><?php endif ?>
      <input id="dt-lf" type="file" name="doc_logo" accept=".svg,.png,.jpg,.jpeg,.gif,.webp,image/svg+xml,image/png,image/jpeg,image/gif,image/webp">
      <div class="hint">SVG, PNG, JPG, GIF oder WebP, höchstens 1 MB. Für den Druck am besten SVG oder ein PNG mit mindestens 600 Pixel Breite. Wird nur bei „Eigenes Logo nur für Dokumente“ verwendet.</div>
      <?php if ($logoUrl): ?><label class="check"><input type="checkbox" name="remove_logo" value="1"> Eigenes Dokumentlogo entfernen</label><?php endif ?></div>
    <div class="form-row">
      <div class="field"><label for="dt-lp">Position</label><select id="dt-lp" name="logo_position"><?= $sel('logo_position', DocTemplates::LOGO_POSITIONS, (string)$cfg['logo_position']) ?></select></div>
      <div class="field"><label for="dt-lw">Breite (mm)</label><input id="dt-lw" type="number" name="logo_width" min="<?= DocTemplates::LOGO_WIDTH[0] ?>" max="<?= DocTemplates::LOGO_WIDTH[1] ?>" value="<?= e($cfg['logo_width']) ?>" required></div>
    </div>
  </fieldset>

  <fieldset><legend>Schrift und Farbe</legend>
    <div class="form-row">
      <div class="field"><label for="dt-f">Schrift</label><select id="dt-f" name="font"><?= $sel('font', DocTemplates::FONTS, (string)$cfg['font']) ?></select></div>
      <div class="field"><label for="dt-fs">Schriftgröße (pt)</label><input id="dt-fs" type="number" name="font_size" min="<?= DocTemplates::FONT_SIZE[0] ?>" max="<?= DocTemplates::FONT_SIZE[1] ?>" value="<?= e($cfg['font_size']) ?>" required></div>
    </div>
    <div class="field"><label for="dt-ac">Akzentfarbe</label><input id="dt-ac" type="color" name="accent" value="<?= e($cfg['accent']) ?>">
      <div class="hint">Für Linien und Überschriften. Zu helle Farben werden nur für Linien genutzt, Überschriften bleiben dann schwarz (Lesbarkeit).</div></div>
  </fieldset>

  <fieldset><legend>Kopf</legend>
    <div class="field"><label for="dt-h">Überschrift <span class="req" aria-hidden="true">*</span></label><input id="dt-h" name="heading" value="<?= e($cfg['heading']) ?>" maxlength="60" required>
      <div class="hint">Steht vor der Nummer, z. B. „Angebot“ oder „Kostenvoranschlag“.</div></div>
    <div class="field"><label for="dt-rl">Rücksendezeile über der Anschrift</label><input id="dt-rl" name="return_line" value="<?= e($cfg['return_line']) ?>" maxlength="190" placeholder="Muster Beratung GmbH · Hauptstraße 1 · 12345 Musterstadt">
      <div class="hint">Kleine Absenderzeile für Fensterumschläge; leer lassen, wenn nicht gebraucht.</div></div>
    <div class="field"><label for="dt-s">Absender (rechts oben)</label><textarea id="dt-s" name="sender" rows="4" maxlength="1000"><?= e($cfg['sender']) ?></textarea>
      <div class="hint">Anschrift, Telefon, E-Mail. Der Name des Mandanten steht automatisch darüber.</div></div>
  </fieldset>

  <fieldset><legend>Texte</legend>
    <div class="field"><label for="dt-i">Einleitung</label><textarea id="dt-i" name="intro" rows="4" maxlength="4000" placeholder="Sehr geehrte Damen und Herren, vielen Dank für Ihre Anfrage. Gern bieten wir Ihnen an:"><?= e($cfg['intro']) ?></textarea></div>
    <div class="field"><label for="dt-t">Bedingungen</label><textarea id="dt-t" name="terms" rows="4" maxlength="4000"><?= e($cfg['terms']) ?></textarea></div>
    <div class="field"><label for="dt-cl">Schlusstext</label><textarea id="dt-cl" name="closing" rows="3" maxlength="4000" placeholder="Wir freuen uns auf die Zusammenarbeit. Mit freundlichen Grüßen"><?= e($cfg['closing']) ?></textarea></div>
    <?php if ($ph): ?><details class="small"><summary>Platzhalter für Texte</summary><ul class="plain"><?php foreach ($ph as $k => $l): ?><li><code>{{<?= e($k) ?>}}</code> – <?= e($l) ?></li><?php endforeach ?></ul></details><?php endif ?>
  </fieldset>

  <fieldset><legend>Tabelle</legend>
    <label class="check"><input type="checkbox" name="show_discount" value="1"<?= $cfg['show_discount'] ? ' checked' : '' ?>> Spalte „Rabatt“ zeigen</label>
    <label class="check"><input type="checkbox" name="show_tax" value="1"<?= $cfg['show_tax'] ? ' checked' : '' ?>> Spalte „USt“ zeigen</label>
  </fieldset>

  <fieldset><legend>Fußzeile (bis zu drei Spalten)</legend>
    <div class="field"><label for="dt-f1">Spalte 1</label><textarea id="dt-f1" name="footer_1" rows="3" maxlength="600" placeholder="Anschrift, Geschäftsführung"><?= e($cfg['footer_1']) ?></textarea></div>
    <div class="field"><label for="dt-f2">Spalte 2</label><textarea id="dt-f2" name="footer_2" rows="3" maxlength="600" placeholder="Bankverbindung, IBAN, BIC"><?= e($cfg['footer_2']) ?></textarea></div>
    <div class="field"><label for="dt-f3">Spalte 3</label><textarea id="dt-f3" name="footer_3" rows="3" maxlength="600" placeholder="USt-IdNr., Registergericht, HRB"><?= e($cfg['footer_3']) ?></textarea></div>
  </fieldset>

  <div class="form-actions">
    <button class="btn btn-primary" type="submit">Speichern</button>
    <button class="btn" type="submit" formaction="<?= e($c->t('/document-templates/preview')) ?>" formtarget="doc-preview" formnovalidate data-preview-button>Vorschau aktualisieren</button>
    <a class="btn" href="<?= e($c->t('/document-templates')) ?>">Abbrechen</a>
  </div>
</form>
<section class="preview" aria-labelledby="h-prev">
  <h2 id="h-prev" class="small">Vorschau mit Beispieldaten</h2>
  <iframe name="doc-preview" title="Vorschau des Dokuments" src="<?= e($isNew ? 'about:blank' : $c->t('/document-templates/' . $row['id'] . '/preview')) ?>"></iframe>
  <?php if (!$isNew): ?>
  <div class="form-actions">
    <form method="post" action="<?= e($c->t('/document-templates/' . $row['id'] . '/copy')) ?>" class="inline-form"><?= $c->csrf() ?><button class="btn btn-sm" type="submit">Kopieren</button></form>
    <form method="post" action="<?= e($c->t('/document-templates/' . $row['id'] . '/delete')) ?>" class="inline-form" data-confirm="Vorlage „<?= e($row['name']) ?>“ löschen? Angebote mit dieser Vorlage nutzen danach die Standardvorlage."><?= $c->csrf() ?><button class="btn btn-sm btn-danger" type="submit">Löschen</button></form>
  </div>
  <?php endif ?>
</section>
</div>
