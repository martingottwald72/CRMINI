<?php
use App\Marketing\Campaigns;
use App\Marketing\Consent;
$tpl = array_column($templates, 'name', 'id');
$actions = '';
if ($canEdit) {
    $actions .= '<a class="btn" href="' . e($c->t('/campaigns/' . $camp['id'] . '/edit')) . '">Bearbeiten</a>';
    $next = ['planned' => ['active' => 'Kampagne starten'], 'active' => ['paused' => 'Pausieren', 'completed' => 'Abschließen'], 'paused' => ['active' => 'Fortsetzen', 'completed' => 'Abschließen']][$camp['status']] ?? [];
    foreach ($next as $to => $label) {
        if ($to === 'active' && !$canSend) continue;
        $actions .= '<form method="post" action="' . e($c->t('/campaigns/' . $camp['id'] . '/status')) . '">' . $c->csrf() . '<input type="hidden" name="status" value="' . $to . '"><button class="btn' . ($to === 'active' ? ' btn-primary' : '') . '" type="submit">' . e($label) . '</button></form>';
    }
}
$s = $stats;
$funnel = [['Teilnehmer', $s['members']], ['Erreicht', $s['reached']], ['Geklickt', $s['clicked']], ['Reagiert', $s['responded']], ['Leads', $s['leads']], ['Chancen', $s['opportunities']], ['Gewonnen', $s['won_n']]];
$max = max(1, $s['members'], $s['leads'], $s['opportunities']);
$stepText = function (array $st) use ($tpl) {
    $cfg = $st['config'];
    return match ($st['type']) {
        'email' => 'Vorlage: ' . ($tpl[$cfg['template_id']] ?? 'gelöscht') . (!empty($cfg['template_b_id']) ? ' · A/B-Test gegen „' . ($tpl[$cfg['template_b_id']] ?? 'gelöscht') . '“' : ''),
        'wait' => (int)$cfg['days'] . ' Tag(e) warten',
        'task' => 'Aufgabe „' . $cfg['subject'] . '“, fällig nach ' . (int)$cfg['due_days'] . ' Tag(en)',
        'condition' => 'Wenn ' . implode(' / ', array_map(fn($x) => Campaigns::MEMBER_STATUS[$x] ?? $x, (array)$cfg['if_status'])) . ' → ' . strtr($cfg['then'], ['continue' => 'weiter', 'stop' => 'Ende', 'goto:' => 'zu Schritt ']) . ', sonst → ' . strtr($cfg['else'], ['continue' => 'weiter', 'stop' => 'Ende', 'goto:' => 'zu Schritt ']),
        'set_status' => 'Status → ' . (Campaigns::MEMBER_STATUS[$cfg['status']] ?? $cfg['status']),
        'lead_status' => 'Lead-Status → ' . $cfg['status'],
        'notify' => 'Hinweis: ' . $cfg['text'],
        default => '',
    };
};
?>
<?= $view->partial('partials/page-header', ['title' => $camp['name'], 'crumb' => [$c->t('/campaigns'), 'Kampagnen'],
    'sub' => '<span class="badge">' . e(Campaigns::STATUS[$camp['status']]) . '</span> ' . e(Campaigns::TYPES[$camp['type']] ?? '') . ($camp['objective'] ? ' · Ziel: ' . e($camp['objective']) : ''),
    'actions' => $actions]) ?>
<div class="kpis">
  <div class="kpi"><div class="value"><?= (int)$s['members'] ?></div><div class="label">Teilnehmer</div></div>
  <div class="kpi"><div class="value"><?= e(fmt_pct($s['open_rate'])) ?></div><div class="label">Öffnungsrate<?= $s['open_rate'] === null ? ' (Messung aus)' : '' ?></div></div>
  <div class="kpi"><div class="value"><?= e(fmt_pct($s['click_rate'])) ?></div><div class="label">Klickrate</div></div>
  <div class="kpi"><div class="value"><?= e(fmt_pct($s['response_rate'])) ?></div><div class="label">Reaktionsquote</div></div>
  <div class="kpi"><div class="value"><?= (int)$s['leads'] + (int)$s['opportunities'] ?></div><div class="label">Leads + Chancen</div></div>
  <div class="kpi"><div class="value"><?= e(fmt_money($s['won_cents'], $camp['currency'])) ?></div><div class="label">gewonnener Umsatz</div></div>
  <div class="kpi"><div class="value"><?= e(fmt_money($s['cost_cents'], $camp['currency'])) ?></div><div class="label">Kosten (Ist, sonst Budget)</div></div>
  <div class="kpi"><div class="value"><?= e(fmt_pct($s['roi'])) ?></div><div class="label">ROI</div></div>
</div>
<div class="detail">
  <div>
    <?php if ($camp['event_start'] || $camp['capacity'] || $camp['event_location']): ?>
    <section class="card" aria-labelledby="h-ev"><h2 id="h-ev">Veranstaltung</h2>
      <dl class="props small">
        <?php if ($camp['event_start']): ?><dt>Beginn</dt><dd><?= e(fmt_dt($camp['event_start'], $c->tz())) ?></dd><?php endif ?>
        <?php if ($camp['event_location']): ?><dt>Ort</dt><dd><?= e($camp['event_location']) ?></dd><?php endif ?>
        <dt>Anmeldungen</dt><dd><?= (int)$seats['taken'] ?><?= $camp['capacity'] ? ' von ' . (int)$camp['capacity'] . ' Plätzen' : '' ?><?= (int)$seats['waiting'] ? ' · ' . (int)$seats['waiting'] . ' auf der Warteliste' : '' ?></dd>
        <dt>Teilgenommen</dt><dd><?= (int)$seats['attended'] ?></dd>
      </dl>
    </section>
    <?php endif ?>
    <?php if ($ab): ?>
    <section class="card" aria-labelledby="h-ab"><h2 id="h-ab">A/B-Test</h2>
      <div class="table-wrap"><table class="data"><thead><tr><th scope="col">Schritt</th><th scope="col">Variante</th><th scope="col" class="num">Empfänger</th><th scope="col" class="num">Klickrate</th><th scope="col" class="num">Reaktionsrate</th></tr></thead>
      <tbody><?php foreach ($ab as $r): ?><tr><td><?= (int)$r['step'] ?></td><td><?= e($r['variant']) ?></td><td class="num"><?= (int)$r['sent'] ?></td>
        <td class="num"><?= e(fmt_pct($r['sent'] ? $r['clicked'] / $r['sent'] : null)) ?></td><td class="num"><?= e(fmt_pct($r['sent'] ? $r['responded'] / $r['sent'] : null)) ?></td></tr><?php endforeach ?></tbody></table></div>
      <p class="hint">Bei kleinen Gruppen (unter etwa 100 Empfängern je Variante) sind Unterschiede oft Zufall.</p>
    </section>
    <?php endif ?>
    <section class="card" aria-labelledby="h-flow" id="ablauf">
      <h2 id="h-flow">Ablauf (Kampagnen-Workflow)</h2>
      <p class="muted small">Jeder Teilnehmer durchläuft die Schritte von oben nach unten. Werbe-E-Mails gehen nur an Personen mit Einwilligung; Abmeldungen stoppen den Ablauf sofort.</p>
      <?php if (!$steps): ?><p class="muted">Noch keine Schritte. Beginnen Sie z. B. mit „E-Mail senden“, dann „Warten“ und „Verzweigung nach Reaktion“.</p><?php else: ?>
      <ol class="flow"><?php foreach ($steps as $i => $st): ?>
        <li><div class="step-type"><?= e(Campaigns::STEP_TYPES[$st['type']][0] ?? $st['type']) ?></div><strong><?= e($st['name']) ?></strong>
          <div class="small muted"><?= e($stepText($st)) ?></div>
          <?php if ($canEdit): ?><div class="step-actions">
            <?php foreach (['up' => '↑ nach oben', 'down' => '↓ nach unten', 'delete' => 'Entfernen'] as $act => $lbl): if (($act === 'up' && $i === 0) || ($act === 'down' && $i === count($steps) - 1)) continue; ?>
              <form method="post" action="<?= e($c->t('/campaigns/' . $camp['id'] . '/steps/' . $st['id'])) ?>"><?= $c->csrf() ?><input type="hidden" name="action" value="<?= $act ?>"><button class="btn btn-sm<?= $act === 'delete' ? ' btn-danger' : '' ?>" type="submit"><?= e($lbl) ?><span class="visually-hidden">: Schritt <?= $i + 1 ?></span></button></form>
            <?php endforeach ?></div><?php endif ?>
        </li>
      <?php endforeach ?></ol>
      <?php endif ?>
      <?php if ($canEdit): ?>
      <details<?= !$steps ? ' open' : '' ?>><summary>Schritt hinzufügen</summary>
        <form method="post" action="<?= e($c->t('/campaigns/' . $camp['id'] . '/steps')) ?>" class="form">
          <?= $c->csrf() ?>
          <div class="form-row">
            <div class="field"><label for="st-type">Schritt</label><select id="st-type" name="type" required><?php foreach (Campaigns::STEP_TYPES as $k => [$l]): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach ?></select></div>
            <div class="field"><label for="st-name">Bezeichnung</label><input id="st-name" name="name" maxlength="120" placeholder="optional"></div>
          </div>
          <fieldset class="field"><legend class="label">Einstellungen (je nach Schritt)</legend>
            <div class="form-row">
              <div class="field"><label for="st-tpl">E-Mail-Vorlage</label><select id="st-tpl" name="template_id"><option value="">–</option><?php foreach ($templates as $t): ?><option value="<?= (int)$t['id'] ?>"><?= e($t['name']) ?></option><?php endforeach ?></select></div>
              <div class="field"><label for="st-tplb">Variante B (A/B-Test, optional)</label><select id="st-tplb" name="template_b_id"><option value="">kein Test</option><?php foreach ($templates as $t): ?><option value="<?= (int)$t['id'] ?>"><?= e($t['name']) ?></option><?php endforeach ?></select></div>
              <div class="field"><label for="st-days">Wartezeit (Tage)</label><input id="st-days" type="number" name="days" min="1" max="365" value="3"></div>
            </div>
            <div class="form-row">
              <div class="field"><label for="st-subj">Aufgabe / Hinweistext</label><input id="st-subj" name="subject" maxlength="190" placeholder="z. B. {{name}} anrufen"></div>
              <div class="field"><label for="st-due">Aufgabe fällig nach (Tagen)</label><input id="st-due" type="number" name="due_days" min="0" max="365" value="1"></div>
            </div>
            <input type="hidden" name="text" value="">
            <div class="field"><span class="label">Verzweigung: wenn Status …</span><div class="checks"><?php foreach (['clicked', 'responded', 'registered', 'attended'] as $k): ?><label><input type="checkbox" name="if_status[]" value="<?= $k ?>"> <?= e(Campaigns::MEMBER_STATUS[$k]) ?></label><?php endforeach ?></div></div>
            <div class="form-row">
              <div class="field"><label for="st-then">dann</label><select id="st-then" name="then"><option value="continue">weiter</option><option value="stop">Ablauf beenden</option><?php for ($n = 1; $n <= count($steps) + 1; $n++): ?><option value="goto:<?= $n ?>">zu Schritt <?= $n ?></option><?php endfor ?></select></div>
              <div class="field"><label for="st-else">sonst</label><select id="st-else" name="else"><option value="stop">Ablauf beenden</option><option value="continue">weiter</option><?php for ($n = 1; $n <= count($steps) + 1; $n++): ?><option value="goto:<?= $n ?>">zu Schritt <?= $n ?></option><?php endfor ?></select></div>
            </div>
            <div class="field"><label for="st-status">Status setzen auf</label><select id="st-status" name="status"><option value="">–</option><?php foreach (['responded', 'registered', 'attended', 'excluded'] as $k): ?><option value="<?= $k ?>"><?= e(Campaigns::MEMBER_STATUS[$k]) ?></option><?php endforeach ?><option value="contacted">Lead: Kontaktiert</option><option value="qualified">Lead: Qualifiziert</option></select></div>
          </fieldset>
          <button class="btn" type="submit">Schritt hinzufügen</button>
        </form>
      </details>
      <?php endif ?>
    </section>

    <section class="card" aria-labelledby="h-mem" id="teilnehmer">
      <h2 id="h-mem">Teilnehmer</h2>
      <div class="filters"><nav class="segmented" aria-label="Teilnehmerstatus"><a href="?member=#teilnehmer"<?= $filter === '' ? ' aria-current="true"' : '' ?>>Alle</a><?php foreach (['sent', 'clicked', 'responded', 'converted', 'unsubscribed'] as $k): ?><a href="?member=<?= $k ?>#teilnehmer"<?= $filter === $k ? ' aria-current="true"' : '' ?>><?= e(Campaigns::MEMBER_STATUS[$k]) ?> (<?= (int)($s['by_status'][$k] ?? 0) ?>)</a><?php endforeach ?></nav></div>
      <?php if (!$members): ?><p class="muted">Keine Teilnehmer<?= $filter ? ' mit diesem Status' : '' ?>.</p><?php else: ?>
      <div class="table-wrap"><table class="data"><thead><tr><th scope="col">Person</th><th scope="col">Status</th><th scope="col" class="hide-sm">Einwilligung</th><th scope="col">Aktion</th></tr></thead><tbody>
      <?php foreach ($members as $m): $isLead = (bool)$m['lead_id']; $name = $isLead ? ($m['contact_name'] ?: $m['lead_title']) : trim($m['first_name'] . ' ' . $m['last_name']); $consent = $isLead ? $m['lead_consent'] : $m['contact_consent']; ?>
        <tr><td><?php if (!empty($m['hidden'])): ?><span class="muted">nicht in Ihrem Sichtbereich</span><?php else: ?><a href="<?= e($c->t(($isLead ? '/leads/' . $m['lead_id'] : '/contacts/' . $m['contact_id']))) ?>"><?= e($name ?: '–') ?></a><div class="muted small"><?= $isLead ? 'Lead' : e($m['company_name'] ?? 'Kontakt') ?></div><?php endif ?></td>
          <td><span class="badge"><?= e(Campaigns::MEMBER_STATUS[$m['status']] ?? $m['status']) ?></span><?= $m['next_step_at'] ? '<div class="muted small">nächster Schritt ' . e(fmt_dt($m['next_step_at'], $c->tz())) . '</div>' : '' ?></td>
          <td class="hide-sm small"><?= e(Consent::STATUS[$consent] ?? '–') ?></td>
          <td><?php if ($canEdit && empty($m['hidden']) && !in_array($m['status'], ['converted', 'unsubscribed'], true)): ?>
            <form method="post" action="<?= e($c->t('/campaigns/' . $camp['id'] . '/members/' . $m['id'] . '/status')) ?>" class="filters"><?= $c->csrf() ?>
              <label class="visually-hidden" for="ms-<?= (int)$m['id'] ?>">Reaktion für <?= e($name) ?></label>
              <select id="ms-<?= (int)$m['id'] ?>" name="status"><option value="responded">Reagiert</option><option value="registered">Angemeldet</option><option value="attended">Teilgenommen</option><option value="excluded">Ausschließen</option><option value="bounced">Unzustellbar</option></select>
              <button class="btn btn-sm" type="submit">Setzen</button></form>
            <?php if ($c->authz()->has('opportunity.create')): ?><form method="post" action="<?= e($c->t('/campaigns/' . $camp['id'] . '/members/' . $m['id'] . '/convert')) ?>"><?= $c->csrf() ?><button class="btn btn-sm" type="submit">→ Chance</button></form><?php endif ?>
          <?php elseif ($m['converted_opportunity_id']): ?><a href="<?= e($c->t('/opportunities/' . $m['converted_opportunity_id'])) ?>">Chance öffnen</a><?php endif ?></td></tr>
      <?php endforeach ?></tbody></table></div>
      <?php endif ?>
    </section>
  </div>
  <aside>
    <section class="card" aria-labelledby="h-funnel">
      <h2 id="h-funnel">Trichter</h2>
      <div class="funnel"><?php foreach ($funnel as [$l, $n]): ?><div class="bar"><span><?= e($l) ?></span><progress class="track" max="<?= (int)$max ?>" value="<?= (int)$n ?>" aria-hidden="true"></progress><span class="num"><?= (int)$n ?></span></div><?php endforeach ?></div>
      <dl class="props small">
        <dt>Mails versendet</dt><dd><?= (int)$s['sent'] ?> (unterdrückt: <?= (int)$s['suppressed'] ?>)</dd>
        <dt>Abmeldungen</dt><dd><?= (int)$s['unsubscribed'] ?></dd>
        <dt>Kosten je Lead</dt><dd><?= $s['cost_per_lead_cents'] !== null ? e(fmt_money($s['cost_per_lead_cents'])) : '–' ?></dd>
        <dt>Pipeline</dt><dd><?= e(fmt_money($s['pipeline_cents'])) ?></dd>
        <dt>Verantwortlich</dt><dd><?= e($owner ?? '–') ?></dd>
        <dt>Zeitraum</dt><dd><?= e(fmt_date($camp['start_date']) ?: '–') ?> – <?= e(fmt_date($camp['end_date']) ?: 'offen') ?></dd>
      </dl>
    </section>
    <?php if ($canEdit): ?>
    <section class="card" aria-labelledby="h-enroll">
      <h2 id="h-enroll">Teilnehmer hinzufügen</h2>
      <form method="post" action="<?= e($c->t('/campaigns/' . $camp['id'] . '/enroll')) ?>" class="form"><?= $c->csrf() ?>
        <div class="field"><label for="en-seg">Aus Zielgruppe</label><select id="en-seg" name="segment_id" required><option value="">– wählen –</option><?php foreach ($segments as $sg): ?><option value="<?= (int)$sg['id'] ?>"<?= (int)$camp['segment_id'] === (int)$sg['id'] ? ' selected' : '' ?>><?= e($sg['name']) ?> (<?= $sg['entity'] === 'lead' ? 'Leads' : 'Kontakte' ?>)</option><?php endforeach ?></select>
          <div class="hint"><a href="<?= e($c->t('/segments/new')) ?>">Neue Zielgruppe anlegen</a> · <a href="<?= e($c->t('/import?campaign_id=' . $camp['id'])) ?>">Adressen importieren</a></div></div>
        <button class="btn" type="submit">Hinzufügen</button>
      </form>
    </section>
    <?php endif ?>
    <?php if ($timeline): ?><section class="card" aria-labelledby="h-tasks"><h2 id="h-tasks">Aufgaben aus der Kampagne</h2><ul class="plain small"><?php foreach ($timeline as $a): ?><li><?= e($a['subject']) ?><?= $a['done_at'] ? ' ✓' : '' ?></li><?php endforeach ?></ul></section><?php endif ?>
  </aside>
</div>
