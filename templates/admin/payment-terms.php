<?= $view->partial('partials/page-header', ['title' => 'Zahlungsbedingungen', 'crumb' => [$c->t('/settings'), 'Einstellungen'],
    'sub' => 'Bedingungen für den Unternehmensstamm. Sie erscheinen auf Angeboten (Platzhalter {{zahlungsbedingung}}) und Rechnungen; das Zahlungsziel gilt für neue Rechnungen.']) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<?php if ($rows): ?>
<?php foreach ($rows as $r): ?>
<section class="card"><form method="post" action="<?= e($c->t('/settings/payment-terms/' . $r['id'])) ?>" class="form"><?= $c->csrf() ?><input type="hidden" name="version" value="<?= (int)$r['version'] ?>">
  <h2 class="small"><?= e($r['name']) ?><?= (int)$r['is_default'] ? ' <span class="badge badge-accent">Standard</span>' : '' ?><?= !(int)$r['active'] ? ' <span class="badge">inaktiv</span>' : '' ?> <span class="muted small">· <?= (int)$r['used'] ?> Unternehmen</span></h2>
  <div class="form-row">
    <div class="field"><label for="pt-n-<?= (int)$r['id'] ?>">Bezeichnung</label><input id="pt-n-<?= (int)$r['id'] ?>" name="name" maxlength="120" required value="<?= e($r['name']) ?>"></div>
    <div class="field"><label for="pt-d-<?= (int)$r['id'] ?>">Zahlungsziel (Tage)</label><input id="pt-d-<?= (int)$r['id'] ?>" type="number" name="due_days" min="0" max="365" required value="<?= (int)$r['due_days'] ?>"></div>
  </div>
  <div class="field"><label for="pt-t-<?= (int)$r['id'] ?>">Text auf Dokumenten</label><textarea id="pt-t-<?= (int)$r['id'] ?>" name="text" rows="2" maxlength="500" required><?= e($r['text']) ?></textarea></div>
  <div class="checks">
    <?php if (!(int)$r['is_default']): ?><label class="check"><input type="checkbox" name="is_default" value="1"> Als Standard verwenden</label>
    <label class="check"><input type="checkbox" name="active" value="1"<?= (int)$r['active'] ? ' checked' : '' ?>> Aktiv (im Unternehmensstamm auswählbar)</label><?php endif ?>
  </div>
  <div class="form-actions"><button class="btn btn-sm btn-primary" type="submit">Speichern</button></div>
</form>
<?php if (!(int)$r['is_default']): ?><form method="post" action="<?= e($c->t('/settings/payment-terms/' . $r['id'] . '/delete')) ?>" class="inline-form" data-confirm="Zahlungsbedingung „<?= e($r['name']) ?>“ löschen? Betroffene Unternehmen erhalten wieder den Standard."><?= $c->csrf() ?><button class="btn-link small" type="submit">Löschen</button></form><?php endif ?>
</section>
<?php endforeach ?>
<?php else: ?><div class="card"><?= $view->partial('partials/empty', ['heading' => 'Noch keine Zahlungsbedingung', 'text' => 'Ohne Zahlungsbedingung gilt auf Rechnungen das Zahlungsziel aus „Rechnungen einrichten“. Die erste Bedingung wird automatisch zum Standard.']) ?></div><?php endif ?>
<form method="post" action="<?= e($c->t('/settings/payment-terms')) ?>" class="form card" aria-labelledby="h-new-pt"><?= $c->csrf() ?>
  <h2 id="h-new-pt">Neue Zahlungsbedingung</h2>
  <div class="form-row">
    <div class="field"><label for="pt-name">Bezeichnung <span class="req" aria-hidden="true">*</span></label><input id="pt-name" name="name" maxlength="120" required placeholder="z. B. 14 Tage netto" value="<?= e($posted['name'] ?? '') ?>"></div>
    <div class="field"><label for="pt-days">Zahlungsziel (Tage) <span class="req" aria-hidden="true">*</span></label><input id="pt-days" type="number" name="due_days" min="0" max="365" required value="<?= e($posted['due_days'] ?? '14') ?>"></div>
  </div>
  <div class="field"><label for="pt-text">Text auf Dokumenten <span class="req" aria-hidden="true">*</span></label><textarea id="pt-text" name="text" rows="2" maxlength="500" required placeholder="Zahlbar innerhalb von {{tage}} Tagen ohne Abzug."><?= e($posted['text'] ?? '') ?></textarea>
    <div class="hint">Platzhalter: {{tage}} (Zahlungsziel), auf Rechnungen zusätzlich {{faellig_am}} (Fälligkeitsdatum).</div></div>
  <label class="check"><input type="checkbox" name="is_default" value="1"<?= !empty($posted['is_default']) ? ' checked' : '' ?>> Als Standard verwenden</label>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Anlegen</button></div>
</form>
