<?php
use App\Marketing\Segments;
use App\Marketing\Consent;
$isNew = empty($row['id']);
$rules = is_array($row['rules']) ? $row['rules'] : (json_decode((string)$row['rules'], true) ?: []);
$rules = array_pad(array_values($rules), max(4, count($rules) + 2), ['field' => '', 'op' => 'eq', 'value' => '']);
$entity = $row['entity'] === 'lead' ? 'lead' : 'contact';
?>
<?= $view->partial('partials/page-header', ['title' => $title, 'crumb' => [$c->t('/segments'), 'Zielgruppen']]) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<form method="post" action="<?= e($isNew ? $c->t('/segments') : $c->t('/segments/' . $row['id'])) ?>" class="form card">
  <?= $c->csrf() ?>
  <?= $view->partial('partials/fields', ['row' => $row, 'fields' => [
      ['name', 'Name', 'text', 'required' => true, 'max' => 120, 'half' => true],
      ['entity', 'Datensätze', 'select', 'options' => ['contact' => 'Kontakte', 'lead' => 'Leads'], 'required' => true, 'half' => true],
      ['description', 'Beschreibung', 'text', 'max' => 255],
      ['match_mode', 'Verknüpfung', 'select', 'options' => ['all' => 'alle Regeln müssen zutreffen (UND)', 'any' => 'mindestens eine Regel (ODER)'], 'required' => true],
  ]]) ?>
  <fieldset class="field"><legend class="label">Regeln</legend>
    <p class="hint">Felder für <?= $entity === 'lead' ? 'Leads' : 'Kontakte' ?>. Nach Wechsel der Datensatzart einmal speichern, dann erscheinen die passenden Felder. Einwilligung: <?= e(implode(', ', array_map(fn($k, $v) => "$k = $v", array_keys(Consent::STATUS), Consent::STATUS))) ?>.</p>
    <?php foreach ($rules as $i => $r): ?>
    <div class="rule-row">
      <label class="visually-hidden" for="rf-<?= $i ?>">Feld <?= $i + 1 ?></label>
      <select id="rf-<?= $i ?>" name="rules[<?= $i ?>][field]"><option value="">– Feld –</option><?php foreach (Segments::fields($c->db(), $c->tenantId(), $entity) as $k => $l): ?><option value="<?= e($k) ?>"<?= ($r['field'] ?? '') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select>
      <label class="visually-hidden" for="ro-<?= $i ?>">Bedingung <?= $i + 1 ?></label>
      <select id="ro-<?= $i ?>" name="rules[<?= $i ?>][op]"><?php foreach (Segments::OPS as $k => $l): ?><option value="<?= e($k) ?>"<?= ($r['op'] ?? '') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select>
      <label class="visually-hidden" for="rv-<?= $i ?>">Wert <?= $i + 1 ?></label>
      <input id="rv-<?= $i ?>" name="rules[<?= $i ?>][value]" value="<?= e($r['value'] ?? '') ?>" placeholder="Wert">
    </div>
    <?php endforeach ?>
  </fieldset>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Speichern &amp; Vorschau</button><a class="btn" href="<?= e($c->t('/segments')) ?>">Zurück</a></div>
</form>
<?php if ($preview !== null): ?>
<section class="card" aria-labelledby="h-prev"><h2 id="h-prev">Vorschau: <?= (int)($total ?? 0) ?> Treffer in Ihrem Sichtbereich</h2>
  <?php if (!$preview): ?><p class="muted">Keine Treffer.</p><?php else: ?><ul class="plain small"><?php foreach ($preview as $p): ?>
    <li><?php if ($entity === 'lead'): ?><a href="<?= e($c->t('/leads/' . $p['id'])) ?>"><?= e($p['title']) ?></a> · <?= e($p['email'] ?? '') ?><?php else: ?><a href="<?= e($c->t('/contacts/' . $p['id'])) ?>"><?= e(trim($p['first_name'] . ' ' . $p['last_name'])) ?></a> · <?= e($p['email'] ?? '') ?> · Einwilligung: <?= e(Consent::STATUS[$p['email_consent']] ?? '') ?><?php endif ?></li>
  <?php endforeach ?></ul><?php endif ?>
</section>
<?php endif ?>
<?php if (!empty($row['id']) && ($row['entity'] ?? $entity ?? '') === 'contact' && $c->authz()->has('marketing.send')): ?>
<section class="card" aria-labelledby="h-nps"><h2 id="h-nps">Kundenzufriedenheit (NPS) abfragen</h2>
  <p class="small muted">Geht nur an Kontakte dieser Zielgruppe mit Werbeeinwilligung, nie an gesperrte Adressen, höchstens alle 90 Tage je Person. Ergebnisse erscheinen in den Auswertungen (Kunden) und in der Kundensicht.</p>
  <form method="post" action="<?= e($c->t('/segments/' . (int)$row['id'] . '/nps')) ?>" data-confirm="NPS-Umfrage an diese Zielgruppe senden?"><?= $c->csrf() ?><button class="btn btn-sm" type="submit">Umfrage senden</button></form>
</section>
<?php endif ?>
