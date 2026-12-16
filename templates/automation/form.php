<?php
use App\Workflow\Catalog;
use App\Web\WorkflowController;
$isNew = empty($row['id']);
$res = Catalog::TRIGGERS[$row['trigger_event']][1] ?? 'lead';
$conds = is_array($row['conditions']) ? $row['conditions'] : (json_decode((string)$row['conditions'], true) ?: []);
$conds = array_pad(array_values($conds), max(3, count($conds) + 1), ['field' => '', 'op' => 'eq', 'value' => '']);
$acts = array_map([WorkflowController::class, 'unmapAction'], is_array($row['actions']) ? $row['actions'] : (json_decode((string)$row['actions'], true) ?: []));
$acts = array_pad($acts, max(2, count($acts) + 1), ['type' => '', 'text' => '', 'days' => '', 'person' => 'owner', 'field' => '', 'value' => '', 'template_id' => '', 'campaign_id' => '', 'priority' => 'normal', 'delay_days' => 0]);
$fields = Catalog::CONDITION_FIELDS[$res] ?? [];
$people = ['owner' => 'Verantwortliche des Datensatzes', 'assignee' => 'Zuständige (z. B. Ticket)'];
foreach ($members as $m) { $people['user:' . $m['id']] = $m['name'] ?: $m['email']; }
$settable = Catalog::SETTABLE[$res] ?? [];
?>
<?= $view->partial('partials/page-header', ['title' => $title, 'crumb' => [$c->t('/workflows'), 'Workflows']]) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<?php if ($preview !== null): ?><div class="flash <?= $preview['match'] ? 'flash-success' : 'flash-info' ?>" role="status">Testlauf: <?= $preview['match'] ? 'Bedingungen treffen zu – ' . count($preview['actions'] ?? []) . ' Aktion(en) würden ausgeführt.' : 'Bedingungen treffen nicht zu' . (isset($preview['reason']) ? ' (' . e($preview['reason']) . ')' : '') . '.' ?></div><?php endif ?>
<form method="post" action="<?= e($isNew ? $c->t('/workflows') : $c->t('/workflows/' . $row['id'])) ?>" class="form card"><?= $c->csrf() ?>
  <?php if (!$isNew): ?><input type="hidden" name="version" value="<?= (int)$row['version'] ?>"><?php endif ?>
  <div class="form-row">
    <div class="field"><label for="name">Name <span class="req" aria-hidden="true">*</span></label><input id="name" name="name" value="<?= e($row['name'] ?? '') ?>" required maxlength="120"></div>
    <div class="field"><label for="trigger">Wenn … (Auslöser)</label><select id="trigger" name="trigger_event"><?php foreach (Catalog::TRIGGERS as $k => [$l, , $timed]): ?><option value="<?= e($k) ?>"<?= $row['trigger_event'] === $k ? ' selected' : '' ?>><?= e($l) ?><?= $timed ? ' (zeitgesteuert)' : '' ?></option><?php endforeach ?></select>
      <div class="hint">Nach Wechsel des Auslösers einmal speichern – dann passen die Bedingungsfelder.</div></div>
  </div>
  <fieldset class="field"><legend class="label">… und (Bedingungen)</legend>
    <div class="checks"><label><input type="radio" name="match_mode" value="all"<?= $row['match_mode'] !== 'any' ? ' checked' : '' ?>> alle zutreffen</label><label><input type="radio" name="match_mode" value="any"<?= $row['match_mode'] === 'any' ? ' checked' : '' ?>> mindestens eine</label></div>
    <?php foreach ($conds as $i => $cd): ?><div class="rule-row">
      <label class="visually-hidden" for="cf<?= $i ?>">Feld</label><select id="cf<?= $i ?>" name="conditions[<?= $i ?>][field]"><option value="">– keine –</option><?php foreach ([...$fields, '_from', '_to'] as $f): ?><option value="<?= e($f) ?>"<?= ($cd['field'] ?? '') === $f ? ' selected' : '' ?>><?= e(['_from' => 'vorheriger Wert', '_to' => 'neuer Wert'][$f] ?? $f) ?></option><?php endforeach ?></select>
      <label class="visually-hidden" for="co<?= $i ?>">Vergleich</label><select id="co<?= $i ?>" name="conditions[<?= $i ?>][op]"><?php foreach (Catalog::OPS as $k => $l): ?><option value="<?= $k ?>"<?= ($cd['op'] ?? '') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select>
      <label class="visually-hidden" for="cv<?= $i ?>">Wert</label><input id="cv<?= $i ?>" name="conditions[<?= $i ?>][value]" value="<?= e($cd['value'] ?? '') ?>" placeholder="Wert">
    </div><?php endforeach ?>
  </fieldset>
  <fieldset class="field"><legend class="label">… dann (Aktionen, der Reihe nach)</legend>
    <?php foreach ($acts as $i => $a): ?><div class="action-row">
      <div class="form-row">
        <div class="field"><label for="at<?= $i ?>">Aktion <?= $i + 1 ?></label><select id="at<?= $i ?>" name="actions[<?= $i ?>][type]"><option value="">– keine –</option><?php foreach (Catalog::ACTIONS as $k => [$l]): ?><option value="<?= $k ?>"<?= $a['type'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select></div>
        <div class="field"><label for="ax<?= $i ?>">Text / Betreff / Titel / Schlagwort</label><input id="ax<?= $i ?>" name="actions[<?= $i ?>][text]" value="<?= e($a['text']) ?>" placeholder="z. B. Rückruf: {{title}}"></div>
      </div>
      <div class="form-row">
        <div class="field"><label for="ap<?= $i ?>">Person</label><select id="ap<?= $i ?>" name="actions[<?= $i ?>][person]"><?php foreach ($people as $k => $l): ?><option value="<?= e($k) ?>"<?= $a['person'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select></div>
        <div class="field"><label for="ad<?= $i ?>">fällig nach (Tagen)</label><input id="ad<?= $i ?>" type="number" min="0" max="365" name="actions[<?= $i ?>][days]" value="<?= e($a['days']) ?>"></div>
        <div class="field"><label for="ay<?= $i ?>">Verzögerung (Tage)</label><input id="ay<?= $i ?>" type="number" min="0" max="365" name="actions[<?= $i ?>][delay_days]" value="<?= (int)$a['delay_days'] ?>"></div>
        <div class="field"><label for="apr<?= $i ?>">Priorität</label><select id="apr<?= $i ?>" name="actions[<?= $i ?>][priority]"><?php foreach (['low' => 'niedrig', 'normal' => 'normal', 'high' => 'hoch', 'urgent' => 'dringend (Ticket)'] as $k => $l): ?><option value="<?= $k ?>"<?= $a['priority'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select></div>
      </div>
      <details<?= $a['field'] || $a['template_id'] || $a['campaign_id'] || $a['value'] ? ' open' : '' ?>><summary class="small">Weitere Parameter (Feld, Wert, Vorlage, Kampagne)</summary><div class="form-row">
        <div class="field"><label for="af<?= $i ?>">Feld</label><select id="af<?= $i ?>" name="actions[<?= $i ?>][field]"><option value="">–</option><?php foreach (array_keys($settable) as $f): ?><option value="<?= e($f) ?>"<?= $a['field'] === $f ? ' selected' : '' ?>><?= e($f) ?></option><?php endforeach ?></select></div>
        <div class="field"><label for="av<?= $i ?>">Wert / Betrag / Stufe</label><input id="av<?= $i ?>" name="actions[<?= $i ?>][value]" value="<?= e($a['value']) ?>"></div>
        <div class="field"><label for="am<?= $i ?>">E-Mail-Vorlage</label><select id="am<?= $i ?>" name="actions[<?= $i ?>][template_id]"><option value="">–</option><?php foreach ($templates as $k => $l): ?><option value="<?= (int)$k ?>"<?= (string)$a['template_id'] === (string)$k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select></div>
        <div class="field"><label for="ac<?= $i ?>">Kampagne</label><select id="ac<?= $i ?>" name="actions[<?= $i ?>][campaign_id]"><option value="">–</option><?php foreach ($campaigns as $k => $l): ?><option value="<?= (int)$k ?>"<?= (string)$a['campaign_id'] === (string)$k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select></div>
      </div></details>
    </div><?php endforeach ?>
    <p class="hint">Platzhalter aus dem Datensatz: {{title}}, {{name}}, {{subject}}, {{number}}, {{score}} … Aktionen ändern nie Rechte oder Mitgliedschaften; Kettentiefe max. 3.</p>
  </fieldset>
  <div class="form-row">
    <label class="check"><input type="checkbox" name="is_active" value="1"<?= !empty($row['is_active']) ? ' checked' : '' ?>> aktiv</label>
    <div class="field"><label for="prio">Reihenfolge (kleiner = früher)</label><input id="prio" type="number" name="priority" value="<?= (int)($row['priority'] ?? 100) ?>" min="1" max="999"></div>
  </div>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Speichern</button><a class="btn" href="<?= e($c->t('/workflows')) ?>">Zurück</a></div>
</form>
<?php if (!$isNew): ?>
<section class="card" aria-labelledby="h-test"><h2 id="h-test">Testlauf (ohne Ausführung)</h2>
  <form method="post" action="<?= e($c->t('/workflows/' . $row['id'] . '/preview')) ?>" class="filters"><?= $c->csrf() ?><label for="rid">ID des Datensatzes (<?= e($res) ?>)</label><input id="rid" type="number" name="record_id" min="1" required><button class="btn btn-sm" type="submit">Prüfen</button></form>
</section>
<?php if ($runs): ?><section class="card" aria-labelledby="h-r"><h2 id="h-r">Läufe dieses Workflows</h2><ul class="plain small"><?php foreach ($runs as $r): ?><li><?= e(fmt_dt($r['created_at'], $c->tz())) ?> · #<?= (int)$r['record_id'] ?> · <?= e($r['status']) ?> – <?= e(str_replace("\n", '; ', (string)$r['log'])) ?></li><?php endforeach ?></ul></section><?php endif ?>
<?php endif ?>
