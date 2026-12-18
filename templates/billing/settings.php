<?php use App\Billing\Invoices;
$f = function (string $k, string $label, string $attrs = '', string $hint = '') use ($s) {
    $id = 'f-' . $k;
    return '<div class="field"><label for="' . $id . '">' . e($label) . '</label><input id="' . $id . '" name="' . $k . '" value="' . e($s[$k]) . '"' . $attrs
        . ($hint !== '' ? ' aria-describedby="' . $id . '-h"' : '') . '>' . ($hint !== '' ? '<div class="hint" id="' . $id . '-h">' . e($hint) . '</div>' : '') . '</div>';
};
?>
<?= $view->partial('partials/page-header', ['title' => 'Rechnungen einrichten', 'crumb' => [$c->t('/settings'), 'Einstellungen'],
    'sub' => 'Pflichtangaben des Rechnungsstellers nach § 14 UStG und für die E-Rechnung (ZUGFeRD, XRechnung).']) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<form method="post" action="<?= e($c->t('/settings/invoicing')) ?>" class="form card"><?= $c->csrf() ?>
  <fieldset class="group"><legend>Rechnungssteller</legend>
    <?= $f('inv_name', 'Firmenname laut Register', ' maxlength="190" placeholder="' . e($tenantName) . '"', 'Leer: Name des Mandanten.') ?>
    <?= $f('inv_street', 'Straße und Hausnummer', ' maxlength="190"') ?>
    <div class="form-row"><?= $f('inv_postcode', 'PLZ', ' maxlength="20"') ?><?= $f('inv_city', 'Ort', ' maxlength="120"') ?><?= $f('inv_country', 'Land', ' maxlength="2" size="3"', 'z. B. DE') ?></div>
    <div class="form-row"><?= $f('inv_vat_id', 'USt-IdNr.', ' maxlength="30" placeholder="DE123456789"') ?><?= $f('inv_tax_number', 'Steuernummer', ' maxlength="30"', 'Nötig, wenn Sie keine USt-IdNr. haben.') ?></div>
  </fieldset>
  <fieldset class="group"><legend>Kontakt für Rechnungsfragen</legend>
    <div class="form-row"><?= $f('inv_contact', 'Ansprechperson', ' maxlength="120"') ?><?= $f('inv_phone', 'Telefon', ' maxlength="60" type="tel"') ?><?= $f('inv_email', 'E-Mail', ' maxlength="190" type="email"') ?></div>
    <p class="hint">Für die XRechnung sind Ansprechperson, Telefon und E-Mail Pflicht.</p>
  </fieldset>
  <fieldset class="group"><legend>Bankverbindung und Zahlung</legend>
    <div class="form-row"><?= $f('inv_iban', 'IBAN', ' maxlength="42"') ?><?= $f('inv_bic', 'BIC', ' maxlength="11"') ?><?= $f('inv_bank', 'Bank', ' maxlength="120"') ?></div>
    <div class="form-row"><?= $f('inv_due_days', 'Zahlungsziel (Tage)', ' type="number" min="0" max="365"', 'Gilt, wenn weder Kunde noch Mandant eine Zahlungsbedingung haben (Einstellungen → Zahlungsbedingungen).') ?>
      <div class="field"><label for="f-inv_format">Standardformat</label><select id="f-inv_format" name="inv_format" aria-describedby="f-inv_format-h"><?php foreach (Invoices::FORMATS as $k => $l): ?><option value="<?= e($k) ?>"<?= $s['inv_format'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select>
        <div class="hint" id="f-inv_format-h">Gilt für Kunden ohne eigene Einstellung im Kundenstamm.</div></div></div>
  </fieldset>
  <fieldset class="group"><legend>Texte</legend>
    <?= $f('inv_exempt_reason', 'Hinweis bei 0 % Umsatzsteuer', ' maxlength="300"', 'Pflicht bei steuerfreien Positionen, z. B. „Steuerfrei nach § 4 Nr. 21 UStG“ oder „Kein Ausweis von Umsatzsteuer, da Kleinunternehmer gemäß § 19 UStG“. Bei Kunden im EU-Ausland mit USt-IdNr. setzt CRMini automatisch „Reverse Charge“.') ?>
    <?= $f('inv_footer', 'Zusatz in der Fußzeile', ' maxlength="500"', 'z. B. Registergericht, HRB, Geschäftsführung.') ?>
  </fieldset>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Speichern</button></div>
</form>
