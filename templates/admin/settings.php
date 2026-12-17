<?php use App\Service\Cases; use App\Marketing\Scoring; use App\Workflow\Catalog; ?>
<?= $view->partial('partials/page-header', ['title' => 'Einstellungen', 'sub' => 'Bereiche, Service-Level, Lead-Scoring, Vertriebsziele und E-Mail-Eingang.',
    'actions' => $can['tenant'] ? '<a class="btn" href="' . e($c->t('/settings/pipelines')) . '">Pipelines &amp; Phasen</a><a class="btn" href="' . e($c->t('/settings/fields')) . '">Eigene Felder</a>' : '']) ?>
<?php if ($can['tenant']): ?>
<section class="card" id="area" aria-labelledby="h-areas"><h2 id="h-areas">Bereiche (Anfragekategorien)</h2>
  <p class="muted small">Eingehende Anfragen (E-Mail, Formular, Ticket) werden über die Empfängeradresse oder Schlüsselwörter einem Bereich zugeordnet. Vertriebsbereiche erzeugen Leads, Servicebereiche Tickets.</p>
  <?php foreach ([...$areas, ['id' => '', 'name' => '', 'kind' => 'both', 'email_alias' => '', 'keywords' => '', 'default_assignee_user_id' => null, 'default_team_id' => null, 'round_robin' => 0]] as $a): ?>
  <details<?= $a['id'] === '' ? '' : '' ?>><summary><?= $a['id'] === '' ? 'Neuen Bereich anlegen' : e($a['name']) . ' <span class="muted small">(' . ['sales' => 'Vertrieb', 'service' => 'Service', 'both' => 'beides'][$a['kind']] . ($a['email_alias'] ? ', ' . e($a['email_alias']) : '') . ')</span>' ?></summary>
    <form method="post" action="<?= e($c->t('/settings')) ?>" class="form"><?= $c->csrf() ?><input type="hidden" name="section" value="area"><input type="hidden" name="id" value="<?= e($a['id']) ?>">
      <?= $view->partial('partials/fields', ['row' => $a, 'fields' => [
          ['name', 'Name', 'text', 'required' => true, 'max' => 100, 'half' => true],
          ['kind', 'Art', 'select', 'options' => ['sales' => 'Vertrieb (→ Lead)', 'service' => 'Service (→ Ticket)', 'both' => 'beides'], 'required' => true, 'half' => true],
          ['email_alias', 'Empfängeradresse', 'email', 'half' => true, 'hint' => 'z. B. vertrieb@ihre-firma.de'],
          ['default_assignee_user_id', 'Standard-Zuständig', 'select', 'options' => array_column(array_map(fn($m) => ['id' => $m['id'], 'n' => $m['name'] ?: $m['email']], $members), 'n', 'id'), 'half' => true],
          ['default_team_id', 'Standard-Team', 'select', 'options' => array_column($teams, 'name', 'id')],
          ['round_robin', 'Neue Leads reihum an das Standard-Team verteilen (wer am wenigsten offene Leads hat, zuerst)', 'checkbox'],
          ['keywords', 'Schlüsselwörter (kommagetrennt)', 'textarea', 'rows' => 2],
      ]]) ?><button class="btn btn-sm" type="submit">Speichern</button></form></details>
  <?php endforeach ?>
</section>
<?php endif ?>
<?php if ($can['service']): ?>
<section class="card" id="sla" aria-labelledby="h-sla"><h2 id="h-sla">Service-Level (SLA)</h2>
  <form method="post" action="<?= e($c->t('/settings')) ?>"><?= $c->csrf() ?><input type="hidden" name="section" value="sla">
  <div class="table-wrap"><table class="data"><thead><tr><th scope="col">Priorität</th><th scope="col">Erstreaktion (Minuten)</th><th scope="col">Lösung (Minuten)</th></tr></thead><tbody>
  <?php foreach ($sla as $s): ?><tr><th scope="row"><?= e(Cases::PRIORITY[$s['priority']]) ?></th>
    <td><label class="visually-hidden" for="sf-<?= e($s['priority']) ?>">Erstreaktion <?= e($s['priority']) ?></label><input id="sf-<?= e($s['priority']) ?>" type="number" min="5" name="first[<?= e($s['priority']) ?>]" value="<?= (int)$s['first_response_minutes'] ?>"></td>
    <td><label class="visually-hidden" for="sr-<?= e($s['priority']) ?>">Lösung <?= e($s['priority']) ?></label><input id="sr-<?= e($s['priority']) ?>" type="number" min="5" name="resolution[<?= e($s['priority']) ?>]" value="<?= (int)$s['resolution_minutes'] ?>"></td></tr><?php endforeach ?>
  </tbody></table></div>
  <div class="field"><label for="bh">Geschäftszeiten</label><input id="bh" name="business_hours" value="<?= e($settings['business_hours']) ?>" placeholder="1-5 08:00-17:00">
    <div class="hint">Wochentage (1 = Montag … 7 = Sonntag) und Uhrzeit in der Zeitzone des Mandanten. Leer: Fristen laufen rund um die Uhr. Gilt für neue Tickets und Prioritätswechsel.</div></div>
  <div class="field"><label for="care">Kundenpflege: Hinweis nach Tagen ohne Kontakt</label><input id="care" type="number" min="7" max="730" name="care_days" value="<?= (int)$settings['care_days'] ?>">
    <div class="hint">Löst den Workflow-Auslöser „Kunde ohne Kontakt“ aus (höchstens einmal im Monat je Kunde).</div></div>
  <button class="btn btn-sm" type="submit">SLA und Kundenpflege speichern</button></form>
  <p class="hint">Verstöße markiert der zeitgesteuerte Lauf („tick“) und benachrichtigt die zuständige Person.</p>
</section>
<?php endif ?>
<?php if ($can['service']): ?>
<section class="card" id="snippet" aria-labelledby="h-sn"><h2 id="h-sn">Textbausteine für Ticketantworten</h2>
  <p class="muted small">Platzhalter: {{name}} (Kunde), {{ticket}} (Ticketnummer), {{agent}} (Ihr Name).</p>
  <?php if ($snippets): ?><ul class="plain small"><?php foreach ($snippets as $sn): ?><li><strong><?= e($sn['title']) ?></strong> – <?= e(mb_strimwidth($sn['body'], 0, 90, '…')) ?>
    <form method="post" action="<?= e($c->t('/settings')) ?>" class="inline-form"><?= $c->csrf() ?><input type="hidden" name="section" value="snippet_delete"><input type="hidden" name="id" value="<?= (int)$sn['id'] ?>"><button class="btn-link small" type="submit">entfernen<span class="visually-hidden"> <?= e($sn['title']) ?></span></button></form></li><?php endforeach ?></ul><?php endif ?>
  <details><summary class="small">Textbaustein anlegen</summary>
  <form method="post" action="<?= e($c->t('/settings')) ?>" class="form"><?= $c->csrf() ?><input type="hidden" name="section" value="snippet">
    <div class="field"><label for="sn-t">Titel</label><input id="sn-t" name="title" maxlength="120" required></div>
    <div class="field"><label for="sn-b">Text</label><textarea id="sn-b" name="body" rows="5" required>Guten Tag {{name}},

vielen Dank für Ihre Nachricht zu Ticket {{ticket}}.

Mit freundlichen Grüßen
{{agent}}</textarea></div>
    <button class="btn btn-sm" type="submit">Speichern</button></form></details>
</section>
<?php endif ?>
<?php if ($can['marketing']): ?>
<section class="card" id="scoring" aria-labelledby="h-sc"><h2 id="h-sc">Lead-Scoring</h2>
  <p class="muted small">Punkte aus Regeln plus Interaktion (Klick +<?= Scoring::ENGAGEMENT['clicked'] ?>, Reaktion +<?= Scoring::ENGAGEMENT['responded'] ?>, Webformular +<?= Scoring::ENGAGEMENT['form'] ?>). Ab <?= (int)$settings['mql_threshold'] ?> Punkten wird ein Kontakt „Marketing-qualifiziert“.</p>
  <ul class="plain small"><?php foreach ($scoring as $r): ?><li><?= $r['entity'] === 'lead' ? 'Lead' : 'Kontakt' ?>: <?= e($r['field']) ?> <?= e(Catalog::OPS[$r['op']] ?? $r['op']) ?> <?= e($r['value'] ?? '') ?> → <strong><?= (int)$r['points'] ?></strong>
    <form method="post" action="<?= e($c->t('/settings')) ?>" class="inline-form"><?= $c->csrf() ?><input type="hidden" name="section" value="scoring_delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn-link small" type="submit">entfernen</button></form></li><?php endforeach ?></ul>
  <form method="post" action="<?= e($c->t('/settings')) ?>" class="filters"><?= $c->csrf() ?><input type="hidden" name="section" value="scoring">
    <label class="visually-hidden" for="sc-e">Art</label><select id="sc-e" name="entity"><option value="lead">Lead</option><option value="contact">Kontakt</option></select>
    <label class="visually-hidden" for="sc-f">Feld</label><select id="sc-f" name="field"><?php foreach (array_unique([...Scoring::FIELDS['lead'], ...Scoring::FIELDS['contact']]) as $f): ?><option><?= e($f) ?></option><?php endforeach ?></select>
    <label class="visually-hidden" for="sc-o">Bedingung</label><select id="sc-o" name="op"><?php foreach (Catalog::OPS as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach ?></select>
    <label class="visually-hidden" for="sc-v">Wert</label><input id="sc-v" name="value" placeholder="Wert">
    <label class="visually-hidden" for="sc-p">Punkte</label><input id="sc-p" type="number" name="points" value="10" min="-100" max="100">
    <button class="btn btn-sm" type="submit">Regel hinzufügen</button></form>
</section>
<?php endif ?>
<?php if ($can['tenant']): ?>
<section class="card" id="target" aria-labelledby="h-t"><h2 id="h-t">Vertriebsziele <?= gmdate('Y') ?></h2>
  <?php if ($targets): ?><ul class="plain small"><?php foreach ($targets as $t): ?><li><?= e($t['period']) ?> · <?= e($t['name'] ?? 'gesamtes Team') ?>: <?= e(fmt_money((int)$t['amount_cents'])) ?></li><?php endforeach ?></ul><?php endif ?>
  <form method="post" action="<?= e($c->t('/settings')) ?>" class="filters"><?= $c->csrf() ?><input type="hidden" name="section" value="target">
    <label class="visually-hidden" for="tg-u">Person</label><select id="tg-u" name="user_id"><option value="">gesamtes Team</option><?php foreach ($members as $m): ?><option value="<?= (int)$m['id'] ?>"><?= e($m['name'] ?: $m['email']) ?></option><?php endforeach ?></select>
    <label class="visually-hidden" for="tg-p">Monat</label><input id="tg-p" type="month" name="period" value="<?= gmdate('Y-m') ?>" required>
    <label class="visually-hidden" for="tg-a">Ziel (€)</label><input id="tg-a" name="amount" inputmode="decimal" placeholder="Ziel in €" required>
    <button class="btn btn-sm" type="submit">Ziel speichern</button></form>
</section>
<section class="card" id="documents" aria-labelledby="h-doc"><h2 id="h-doc">Angebotsdokumente</h2>
  <p class="muted small">Grundwerte für Angebote ohne Dokumentvorlage und für neue Vorlagen. Logo-Position, Farbe, Schrift, Einleitung, Schlusstext und eine dreispaltige Fußzeile gestaltest du unter <a href="<?= e($c->t('/document-templates')) ?>">Dokumentvorlagen</a>.</p>
  <form method="post" action="<?= e($c->t('/settings')) ?>" class="form"><?= $c->csrf() ?><input type="hidden" name="section" value="documents">
    <div class="field"><label for="d-s">Absender (Anschrift, Telefon, E-Mail)</label><textarea id="d-s" name="doc_sender" rows="4" maxlength="1000"><?= e($settings['doc_sender']) ?></textarea></div>
    <div class="field"><label for="d-t">Bedingungen (Zahlungsziel, Leistungszeitraum, Annahme)</label><textarea id="d-t" name="quote_terms" rows="4" maxlength="4000"><?= e($settings['quote_terms']) ?></textarea></div>
    <div class="field"><label for="d-f">Fußzeile (Bankverbindung, USt-IdNr., Registergericht)</label><textarea id="d-f" name="doc_footer" rows="3" maxlength="1000"><?= e($settings['doc_footer']) ?></textarea></div>
    <button class="btn btn-sm" type="submit">Speichern</button></form>
</section>
<section class="card" id="logo" aria-labelledby="h-logo"><h2 id="h-logo">Eigenes Logo</h2>
  <p class="muted small">Erscheint oben links auf allen Seiten dieses Mandanten – auch auf Fehlerseiten, öffentlichen Formularen, im Kundenportal und auf Angebotsdokumenten. SVG, PNG, JPG, GIF oder WebP, höchstens 1 MB. Am besten mit transparentem Hintergrund und im Querformat (etwa 4 : 1); angezeigt wird es höchstens 56 Pixel hoch.</p>
  <?php if ($logoUrl = \App\Support\Logo::url($c)): ?>
    <div class="logo-preview"><img src="<?= e($logoUrl) ?>" alt="Aktuelles Logo"></div>
  <?php else: ?>
    <p class="small">Noch kein eigenes Logo – oben links steht der Schriftzug „CRMini“.</p>
  <?php endif ?>
  <form method="post" action="<?= e($c->t('/settings')) ?>" enctype="multipart/form-data" class="filters"><?= $c->csrf() ?><input type="hidden" name="section" value="logo">
    <label for="lg-f"><?= $logoUrl ? 'Neues Logo' : 'Logodatei' ?></label>
    <input id="lg-f" type="file" name="logo" accept=".svg,.png,.jpg,.jpeg,.gif,.webp,image/svg+xml,image/png,image/jpeg,image/gif,image/webp" required>
    <button class="btn btn-sm btn-primary" type="submit">Logo hochladen</button></form>
  <?php if ($logoUrl): ?>
  <form method="post" action="<?= e($c->t('/settings')) ?>" class="inline-form"><?= $c->csrf() ?><input type="hidden" name="section" value="logo"><input type="hidden" name="remove_logo" value="1">
    <button class="btn-link small" type="submit">Logo entfernen (wieder „CRMini“ anzeigen)</button></form>
  <?php endif ?>
</section>
<section class="card" id="design" aria-labelledby="h-design"><h2 id="h-design">Farbset der Oberfläche</h2>
  <p class="muted small">Gilt für alle Personen in diesem Mandanten, im Browser. Alle Farbsets erfüllen die Kontrastanforderungen (WCAG 2.2 AA).</p>
  <form method="post" action="<?= e($c->t('/settings')) ?>"><?= $c->csrf() ?><input type="hidden" name="section" value="design">
  <fieldset class="theme-picker"><legend class="visually-hidden">Farbset wählen</legend>
  <?php $cur = \App\Support\Themes::valid($settings['color_set'] ?? null); foreach (\App\Support\Themes::SETS as $k => [$label, $acc, $soft, $acc2, $side]): ?>
    <label class="theme-option"><input type="radio" name="color_set" value="<?= e($k) ?>"<?= $cur === $k ? ' checked' : '' ?>>
      <span class="theme-swatch" data-swatch="<?= e($k) ?>" aria-hidden="true"><span class="sw-side"></span><span class="sw-acc"></span><span class="sw-soft"></span><span class="sw-acc2"></span></span>
      <span class="theme-name"><?= e($label) ?></span></label>
  <?php endforeach ?>
  </fieldset>
  <button class="btn btn-sm btn-primary" type="submit">Farbset übernehmen</button></form>
</section>
<section class="card" id="general" aria-labelledby="h-g"><h2 id="h-g">Allgemein &amp; E-Mail-Eingang</h2>
  <form method="post" action="<?= e($c->t('/settings')) ?>" class="form"><?= $c->csrf() ?><input type="hidden" name="section" value="general">
    <label class="check"><input type="checkbox" name="click_tracking" value="1"<?= $settings['click_tracking'] === '1' ? ' checked' : '' ?>> Klicks in Werbe-Mails zählen</label>
    <label class="check"><input type="checkbox" name="open_tracking" value="1"<?= $settings['open_tracking'] === '1' ? ' checked' : '' ?>> Öffnungen von Werbe-Mails messen (Zählpixel)</label>
    <p class="hint">Nur einschalten, wenn Ihr Einwilligungstext die Messung von Öffnungen und Klicks nennt (Einwilligung nach § 25 TDDDG / Art. 6 DSGVO). Gilt für neu eingereihte Werbe-Mails; Service-Mails werden nie gemessen. Viele Mailprogramme laden Bilder vorab oder gar nicht – die Öffnungsrate ist ein Näherungswert.</p>
    <label class="check"><input type="checkbox" name="survey_after_resolve" value="1"<?= $settings['survey_after_resolve'] === '1' ? ' checked' : '' ?>> Nach gelöstem Ticket Zufriedenheitsumfrage senden</label>
    <div class="form-row">
      <div class="field"><label for="g-ib">Nicht zuordenbare E-Mails werden</label><select id="g-ib" name="inbound_default"><option value="case"<?= $settings['inbound_default'] === 'case' ? ' selected' : '' ?>>Tickets</option><option value="lead"<?= $settings['inbound_default'] === 'lead' ? ' selected' : '' ?>>Leads</option></select></div>
      <div class="field"><label for="g-mql">MQL-Schwelle (Punkte)</label><input id="g-mql" type="number" name="mql_threshold" value="<?= (int)$settings['mql_threshold'] ?>" min="1"></div>
      <div class="field"><label for="g-rl">Verlängerungs-Vorlauf (Tage)</label><input id="g-rl" type="number" name="renewal_lead_days" value="<?= (int)$settings['renewal_lead_days'] ?>" min="0"></div>
    </div>
    <div class="field"><span class="label">Webhook für den E-Mail-Eingang</span>
      <?php if ($settings['inbound_secret']): ?><code class="small"><?= e($base . '/api/v1/inbound/' . $c->tenant['slug'] . '/' . $settings['inbound_secret']) ?></code><?php else: ?><span class="muted small">noch nicht eingerichtet</span><?php endif ?>
      <label class="check small"><input type="checkbox" name="rotate_inbound" value="1"> <?= $settings['inbound_secret'] ? 'Neue Adresse erzeugen (alte wird ungültig)' : 'Adresse erzeugen' ?></label>
      <div class="hint">Leiten Sie Mails von z. B. vertrieb@ und info@ über einen Weiterleitungsdienst als JSON (from, to, subject, text) an diese Adresse. Antworten mit [T-…] im Betreff landen im Ticket.</div></div>
    <button class="btn btn-sm" type="submit">Speichern</button></form>
</section>
<?php endif ?>
