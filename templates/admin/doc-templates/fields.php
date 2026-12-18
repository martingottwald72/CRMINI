<?php
/**
 * Gestaltungsfelder einer Dokumentvorlage (E-040/E-041) – im Vorlagen-Editor und beim Bearbeiten eines einzelnen Angebotsdokuments.
 * @var array $cfg       geprüfte Konfiguration
 * @var string $kind
 * @var bool $upload     Upload eines eigenen Dokumentlogos anbieten (nur im Vorlagen-Editor)
 * @var array|null $ownLogo   ['url','info','name'] des eigenen Dokumentlogos
 * @var array|null $tenantLogo ['url','info','name'] des Mandantenlogos
 */
use App\Sales\DocTemplates;
$sel = fn(array $opts, string $cur) => implode('', array_map(fn($k, $l) => '<option value="' . e($k) . '"' . ((string)$k === $cur ? ' selected' : '') . '>' . e(is_array($l) ? $l[0] : $l) . '</option>', array_keys($opts), $opts));
$ph = DocTemplates::PLACEHOLDERS[$kind] ?? [];
$upload = !empty($upload);
$rte = fn(string $name, string $label, int $rows, string $hint = '') => $view->partial('partials/rich-editor', ['id' => 'dt-' . $name, 'name' => $name, 'label' => $label,
    'value' => (string)$cfg[$name], 'rows' => $rows, 'placeholders' => $ph, 'hint' => $hint]);
?>
  <fieldset><legend>Logo</legend>
    <div class="field"><label for="dt-lm">Logo auf dem Dokument</label><select id="dt-lm" name="logo_mode"><?= $sel(DocTemplates::LOGO_MODES, (string)$cfg['logo_mode']) ?></select></div>
    <div class="logo-choices">
      <div><h3 class="small">Logo des Mandanten</h3>
        <?= $view->partial('partials/logo-info', ($tenantLogo ?? []) + ['url' => null, 'info' => null, 'alt' => 'Logo des Mandanten', 'widthMm' => (int)$cfg['logo_width']]) ?>
        <?php if (empty($tenantLogo['url'])): ?><p class="hint">Hinterlegen unter Einstellungen → Eigenes Logo.</p><?php endif ?></div>
      <div><h3 class="small">Eigenes Dokumentlogo</h3>
        <?= $view->partial('partials/logo-info', ($ownLogo ?? []) + ['url' => null, 'info' => null, 'alt' => 'Eigenes Dokumentlogo', 'widthMm' => (int)$cfg['logo_width']]) ?>
        <?php if ($upload): ?>
        <div class="field"><label for="dt-lf"><?= !empty($ownLogo['url']) ? 'Eigenes Dokumentlogo ersetzen' : 'Eigenes Dokumentlogo hochladen' ?></label>
          <input id="dt-lf" type="file" name="doc_logo" accept=".svg,.png,.jpg,.jpeg,.gif,.webp,image/svg+xml,image/png,image/jpeg,image/gif,image/webp" data-logo-pick="dt-lf-preview" aria-describedby="dt-lf-h">
          <div id="dt-lf-preview" class="logo-pick-preview" aria-live="polite"></div>
          <div class="hint" id="dt-lf-h">SVG, PNG, JPG, GIF oder WebP, höchstens 1 MB. Für den Druck am besten SVG oder ein PNG mit mindestens 600 Pixel Breite (≈ 300 dpi bei 50 mm).</div>
          <?php if (!empty($ownLogo['url'])): ?><label class="check"><input type="checkbox" name="remove_logo" value="1"> Eigenes Dokumentlogo entfernen</label><?php endif ?></div>
        <?php elseif (empty($ownLogo['url'])): ?><p class="hint">Hochladen in der Dokumentvorlage.</p><?php endif ?>
      </div>
    </div>
    <div class="form-row">
      <div class="field"><label for="dt-lp">Position</label><select id="dt-lp" name="logo_position"><?= $sel(DocTemplates::LOGO_POSITIONS, (string)$cfg['logo_position']) ?></select></div>
      <div class="field"><label for="dt-lw">Breite (mm)</label><input id="dt-lw" type="number" name="logo_width" min="<?= DocTemplates::LOGO_WIDTH[0] ?>" max="<?= DocTemplates::LOGO_WIDTH[1] ?>" value="<?= e($cfg['logo_width']) ?>" required></div>
    </div>
  </fieldset>

  <fieldset><legend>Schrift, Farben und Größen</legend>
    <div class="form-row">
      <div class="field"><label for="dt-f">Schrift</label><select id="dt-f" name="font"><?= $sel(DocTemplates::FONTS, (string)$cfg['font']) ?></select></div>
      <div class="field"><label for="dt-fs">Grundschrift (pt)</label><input id="dt-fs" type="number" name="font_size" min="<?= DocTemplates::FONT_SIZE[0] ?>" max="<?= DocTemplates::FONT_SIZE[1] ?>" value="<?= e($cfg['font_size']) ?>" required></div>
      <div class="field"><label for="dt-ac">Linienfarbe</label><input id="dt-ac" type="color" name="accent" value="<?= e($cfg['accent']) ?>"></div>
    </div>
    <div class="table-wrap"><table class="data style-grid">
      <caption class="visually-hidden">Farbe und Schriftgröße je Bereich des Dokuments</caption>
      <thead><tr><th scope="col">Bereich</th><th scope="col">Farbe</th><th scope="col">Größe (pt)</th></tr></thead>
      <tbody>
      <?php foreach (DocTemplates::BLOCKS as $k => [$label]): $st = $cfg['styles'][$k] ?? ['color' => '#111111', 'size' => '10']; ?>
        <tr><th scope="row"><?= e($label) ?></th>
          <td><label class="visually-hidden" for="st-c-<?= e($k) ?>">Farbe <?= e($label) ?></label><input id="st-c-<?= e($k) ?>" type="color" name="style_color[<?= e($k) ?>]" value="<?= e($st['color']) ?>"></td>
          <td><label class="visually-hidden" for="st-s-<?= e($k) ?>">Größe <?= e($label) ?> in Punkt</label><input id="st-s-<?= e($k) ?>" type="number" name="style_size[<?= e($k) ?>]" min="<?= DocTemplates::BLOCK_SIZE[0] ?>" max="<?= DocTemplates::BLOCK_SIZE[1] ?>" step="0.5" value="<?= e($st['size']) ?>"></td></tr>
      <?php endforeach ?>
      </tbody>
    </table></div>
    <p class="hint">Für gute Lesbarkeit auf Weiß: dunkle Farben für Texte (Kontrast mindestens 4,5 : 1), Fließtext nicht kleiner als 9 pt.</p>
  </fieldset>

  <fieldset><legend>Kopf</legend>
    <div class="field"><label for="dt-h">Überschrift <span class="req" aria-hidden="true">*</span></label><input id="dt-h" name="heading" value="<?= e($cfg['heading']) ?>" maxlength="60" required>
      <div class="hint">Steht vor der Nummer, z. B. „Angebot“ oder „Kostenvoranschlag“.</div></div>
    <div class="field"><label for="dt-rl">Rücksendezeile über der Anschrift</label><input id="dt-rl" name="return_line" value="<?= e($cfg['return_line']) ?>" maxlength="190" placeholder="Muster Beratung GmbH · Hauptstraße 1 · 12345 Musterstadt">
      <div class="hint">Kleine Absenderzeile für Fensterumschläge; leer lassen, wenn nicht gebraucht.</div></div>
    <?= $rte('sender', 'Absender (rechts oben)', 4, 'Anschrift, Telefon, E-Mail. Der Name des Mandanten steht automatisch darüber.') ?>
  </fieldset>

  <fieldset><legend>Texte</legend>
    <?= $rte('intro', 'Einleitung', 5, 'Zum Beispiel Anrede und Dank für die Anfrage. Platzhalter über „Platzhalter einfügen“ in der Werkzeugleiste.') ?>
    <?= $rte('terms', 'Bedingungen', 4, 'Mit {{zahlungsbedingung}} erscheint die Zahlungsbedingung aus dem Unternehmensstamm.') ?>
    <?= $rte('closing', 'Schlusstext', 4) ?>
  </fieldset>

  <fieldset><legend>Tabelle</legend>
    <label class="check"><input type="checkbox" name="show_discount" value="1"<?= $cfg['show_discount'] ? ' checked' : '' ?>> Spalte „Rabatt“ zeigen</label>
    <label class="check"><input type="checkbox" name="show_tax" value="1"<?= $cfg['show_tax'] ? ' checked' : '' ?>> Spalte „USt“ zeigen</label>
  </fieldset>

  <fieldset><legend>Fußzeile (bis zu drei Spalten)</legend>
    <?= $rte('footer_1', 'Spalte 1', 3, 'z. B. Anschrift, Geschäftsführung') ?>
    <?= $rte('footer_2', 'Spalte 2', 3, 'z. B. Bankverbindung, IBAN, BIC') ?>
    <?= $rte('footer_3', 'Spalte 3', 3, 'z. B. USt-IdNr., Registergericht, HRB') ?>
  </fieldset>
