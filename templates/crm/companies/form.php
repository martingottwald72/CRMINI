<?php $isNew = empty($row['id']); ?>
<?= $view->partial('partials/page-header', ['title' => $title, 'crumb' => [$c->t('/companies'), 'Unternehmen']]) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<form method="post" action="<?= e($isNew ? $c->t('/companies') : $c->t('/companies/' . $row['id'])) ?>" class="form card">
  <?= $c->csrf() ?>
  <?php if (!$isNew): ?><input type="hidden" name="version" value="<?= (int)$row['version'] ?>"><?php endif ?>
  <div class="field"><label for="name">Name <span class="req" aria-hidden="true">*</span></label><input id="name" type="text" name="name" value="<?= e($row['name'] ?? '') ?>" required maxlength="190" autofocus></div>
  <div class="form-row">
    <div class="field"><label for="industry">Branche</label><input id="industry" type="text" name="industry" value="<?= e($row['industry'] ?? '') ?>"></div>
  </div>
  <div class="form-row">
    <div class="field"><label for="customer_status">Kundenstatus</label><select id="customer_status" name="customer_status"><?php foreach (['prospect' => 'Interessent', 'customer' => 'Kunde', 'former' => 'Ehemaliger Kunde', 'partner' => 'Partner'] as $k => $l): ?><option value="<?= $k ?>"<?= ($row['customer_status'] ?? 'prospect') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select></div>
    <div class="field"><label for="employees">Mitarbeitende</label><input id="employees" type="number" min="0" name="employees" value="<?= e($row['employees'] ?? '') ?>"></div>
  </div>
  <div class="field"><label for="parent_company_id">Gehört zu (Muttergesellschaft)</label><select id="parent_company_id" name="parent_company_id"><option value="">–</option><?php foreach ($parents as $pc): ?><option value="<?= (int)$pc['id'] ?>"<?= (string)($row['parent_company_id'] ?? '') === (string)$pc['id'] ? ' selected' : '' ?>><?= e($pc['name']) ?></option><?php endforeach ?></select></div>
  <fieldset class="group">
    <legend>Rechnungsanschrift und E-Rechnung</legend>
    <div class="field"><label for="street">Straße und Hausnummer</label><input id="street" type="text" name="street" maxlength="190" value="<?= e($row['street'] ?? '') ?>"></div>
    <div class="form-row">
      <div class="field"><label for="postal_code">PLZ</label><input id="postal_code" type="text" name="postal_code" maxlength="20" value="<?= e($row['postal_code'] ?? '') ?>"></div>
      <div class="field"><label for="city">Ort</label><input id="city" type="text" name="city" value="<?= e($row['city'] ?? '') ?>"></div>
      <div class="field"><label for="country_code">Land</label><input id="country_code" type="text" name="country_code" maxlength="2" size="3" pattern="[A-Za-z]{2}" value="<?= e($row['country_code'] ?? 'DE') ?>" aria-describedby="h-cc"><div class="hint" id="h-cc">Zweistelliger Code, z. B. DE, AT, CH</div></div>
    </div>
    <div class="form-row">
      <div class="field"><label for="vat_id">USt-IdNr.</label><input id="vat_id" type="text" name="vat_id" maxlength="30" value="<?= e($row['vat_id'] ?? '') ?>" placeholder="DE123456789"></div>
      <div class="field"><label for="einvoice_format">Rechnungsformat</label><select id="einvoice_format" name="einvoice_format"><option value="">Mandantenstandard</option><?php foreach (\App\Billing\Invoices::FORMATS as $k => $l): ?><option value="<?= e($k) ?>"<?= ($row['einvoice_format'] ?? '') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select></div>
    </div>
    <div class="form-row">
      <div class="field"><label for="invoice_email">E-Mail für Rechnungen</label><input id="invoice_email" type="email" name="invoice_email" maxlength="190" value="<?= e($row['invoice_email'] ?? '') ?>" aria-describedby="h-ie"><div class="hint" id="h-ie">Leer: Rechnungen gehen an die Kontaktperson des Auftrags.</div></div>
      <div class="field"><label for="buyer_reference">Käuferreferenz / Leitweg-ID</label><input id="buyer_reference" type="text" name="buyer_reference" maxlength="100" value="<?= e($row['buyer_reference'] ?? '') ?>" aria-describedby="h-br"><div class="hint" id="h-br">Pflicht bei öffentlichen Auftraggebern (XRechnung). Leer: Bestell- bzw. Auftragsnummer.</div></div>
    </div>
    <?php $terms = \App\Sales\PaymentTerms::active($c->db(), $c->tenantId()); $curTerm = (int)($row['payment_term_id'] ?? 0);
      if ($curTerm && !isset($terms[$curTerm])) { $t0 = $c->db()->one('SELECT * FROM payment_terms WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $curTerm]); if ($t0) { $terms[$curTerm] = $t0; } }
      $defTerm = array_values(array_filter($terms, fn($t) => (int)$t['is_default']))[0] ?? null; ?>
    <div class="field"><label for="payment_term_id">Zahlungsbedingung</label><select id="payment_term_id" name="payment_term_id" aria-describedby="h-pt">
      <option value=""><?= e($defTerm ? 'Standard (' . $defTerm['name'] . ')' : 'Standard des Mandanten') ?></option>
      <?php foreach ($terms as $tid0 => $t0): ?><option value="<?= (int)$tid0 ?>"<?= $curTerm === (int)$tid0 ? ' selected' : '' ?>><?= e($t0['name']) ?><?= !(int)$t0['active'] ? ' (inaktiv)' : '' ?></option><?php endforeach ?>
    </select><div class="hint" id="h-pt">Erscheint auf Angeboten und Rechnungen; das Zahlungsziel gilt für neue Rechnungen.<?php if ($c->authz()->has('tenant.admin')): ?> <a href="<?= e($c->t('/settings/payment-terms')) ?>">Zahlungsbedingungen verwalten</a><?php endif ?></div></div>
  </fieldset>
  <div class="field"><label for="website">Website</label><input id="website" type="text" name="website" value="<?= e($row['website'] ?? '') ?>" inputmode="url" placeholder="https://"></div>
  <?= $view->partial('partials/owner-fields', compact('c', 'row', 'members', 'teams', 'canAssign')) ?>
  <div class="field"><label for="notes">Notizen</label><textarea id="notes" name="notes"><?= e($row['notes'] ?? '') ?></textarea></div>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Speichern</button><a class="btn" href="<?= e($isNew ? $c->t('/companies') : $c->t('/companies/' . $row['id'])) ?>">Abbrechen</a></div>
</form>
