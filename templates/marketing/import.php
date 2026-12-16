<?php $campaignId = (int)$c->req->q('campaign_id'); ?>
<?= $view->partial('partials/page-header', ['title' => 'Adressen importieren', 'sub' => 'CSV aus Excel, Messe-Scanner oder Adressanbieter. Dubletten (gleiche E-Mail) werden ergänzt statt doppelt angelegt.']) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<?php if ($result): ?>
<section class="card" role="status" aria-labelledby="h-res"><h2 id="h-res">Import abgeschlossen</h2>
  <div class="kpis"><div class="kpi"><div class="value"><?= (int)$result['created'] ?></div><div class="label">neu angelegt</div></div><div class="kpi"><div class="value"><?= (int)$result['updated'] ?></div><div class="label">ergänzt</div></div><div class="kpi"><div class="value"><?= (int)$result['skipped'] ?></div><div class="label">übersprungen</div></div><div class="kpi"><div class="value"><?= (int)$result['consents'] ?></div><div class="label">Einwilligungen</div></div><div class="kpi"><div class="value"><?= (int)$result['enrolled'] ?></div><div class="label">in Kampagne</div></div></div>
  <?php if ($result['errors']): ?><details><summary><?= count($result['errors']) ?> Hinweise</summary><ul class="small"><?php foreach (array_slice($result['errors'], 0, 50) as $er): ?><li><?= e($er) ?></li><?php endforeach ?></ul></details><?php endif ?>
</section>
<?php endif ?>
<form method="post" action="<?= e($c->t('/import')) ?>" class="form card" enctype="multipart/form-data">
  <?= $c->csrf() ?>
  <div class="form-row">
    <div class="field"><label for="entity">Anlegen als</label><select id="entity" name="entity"><option value="contact">Kontakte (mit Firma)</option><option value="lead">Leads (Interessenten)</option></select></div>
    <div class="field"><label for="campaign_id">Direkt in Kampagne</label><select id="campaign_id" name="campaign_id"><option value="">– keine –</option><?php foreach ($campaigns as $k): ?><option value="<?= (int)$k['id'] ?>"<?= $campaignId === (int)$k['id'] ? ' selected' : '' ?>><?= e($k['name']) ?></option><?php endforeach ?></select></div>
  </div>
  <div class="field"><label for="file">CSV-Datei</label><input id="file" type="file" name="file" accept=".csv,text/csv,text/plain">
    <div class="hint">Erkannte Spalten: Vorname, Nachname, E-Mail, Telefon, Firma, Position, Ort, Branche, Quelle, Einwilligung (ja/nein), Tags, Notiz. Trennzeichen ; oder , – UTF-8 oder Excel-Export.</div></div>
  <div class="field"><label for="csv">… oder Daten einfügen</label><textarea id="csv" name="csv" rows="5" placeholder="Vorname;Nachname;E-Mail;Firma;Einwilligung"></textarea></div>
  <div class="field"><label for="consent_source">Herkunft der Einwilligungen</label><input id="consent_source" name="consent_source" maxlength="120" placeholder="z. B. Messe Kiel 2026, Anmeldeformular mit Unterschrift">
    <div class="hint">Nur wenn hier eine Herkunft steht, wird „Einwilligung = ja“ übernommen (Nachweispflicht nach DSGVO). Ohne Einwilligung keine Werbe-Mails.</div></div>
  <?= $view->partial('partials/owner-fields', ['c' => $c, 'row' => [], 'members' => $members, 'teams' => $teams, 'canAssign' => $canAssign]) ?>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Importieren</button></div>
</form>
<?php if ($history): ?><section class="card" aria-labelledby="h-hist"><h2 id="h-hist">Letzte Importe</h2><ul class="plain small">
<?php foreach ($history as $h): $st = json_decode((string)$h['stats'], true) ?: []; ?><li><?= e(fmt_dt($h['created_at'], $c->tz())) ?> · <?= e($h['filename']) ?> · <?= $h['entity'] === 'lead' ? 'Leads' : 'Kontakte' ?> · <?= (int)($st['created'] ?? 0) ?> neu, <?= (int)($st['updated'] ?? 0) ?> ergänzt · <?= e($h['user_name'] ?? '') ?></li><?php endforeach ?>
</ul></section><?php endif ?>
