<div class="form-row">
  <div class="field"><label for="amount">Betrag (netto)</label><input id="amount" type="text" name="amount" inputmode="decimal" value="<?= e($row['amount'] ?? '') ?>" placeholder="12.500,00"></div>
  <div class="field"><label for="currency">Währung</label><input id="currency" type="text" name="currency" value="<?= e($row['currency'] ?? 'EUR') ?>" maxlength="3" pattern="[A-Za-z]{3}"></div>
</div>
<div class="field"><label for="valid_until">Gültig bis</label><input id="valid_until" type="date" name="valid_until" value="<?= e($row['valid_until'] ?? '') ?>"></div>
<div class="field"><label for="scope_text">Leistungsbeschreibung</label><textarea id="scope_text" name="scope_text" rows="6" placeholder="Ziele, Leistungen, Vorgehen, Termine"><?= e($row['scope_text'] ?? '') ?></textarea><div class="hint">Wird bei Auftragserteilung als Leistungsumfang ins Beratungsprojekt übernommen.</div></div>
