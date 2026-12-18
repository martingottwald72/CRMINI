<?php
use App\Service\Cases;
$closed = in_array($case['status'], ['resolved', 'closed'], true);
?>
<?= $view->partial('partials/page-header', ['title' => $case['subject'], 'crumb' => [$c->t('/cases'), 'Tickets'],
    'sub' => e($case['number']) . ' · <span class="badge">' . e(Cases::STATUS[$case['status']]) . '</span> · ' . e(Cases::PRIORITY[$case['priority']]) . ' · ' . $view->partial('service/cases/_sla', ['case' => $case])]) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<?php if ($case['merged_into_id']): ?><p class="alert"><?= $mergedInto ? 'Zusammengeführt in <a href="' . e($c->t('/cases/' . $mergedInto['id'])) . '">' . e($mergedInto['number'] . ' ' . $mergedInto['subject']) . '</a>.' : 'Dieses Ticket wurde in ein anderes Ticket überführt.' ?></p><?php endif ?>
<div class="detail">
  <div>
    <section class="card" aria-labelledby="h-thread" id="verlauf">
      <h2 id="h-thread">Verlauf</h2>
      <?php if ($case['description'] && !array_filter($messages, fn($m) => $m['direction'] === 'in')): ?><p class="body"><?= nl2br(e($case['description'])) ?></p><?php endif ?>
      <?php if ($messages): ?><ol class="thread"><?php foreach ($messages as $m): ?>
        <li class="<?= e($m['direction']) ?>"><div class="meta"><?= ['in' => 'Kunde', 'out' => 'Antwort', 'note' => 'Interne Notiz'][$m['direction']] ?><?= (int)($m['is_question'] ?? 0) === 1 ? ' · <span class="badge">Rückfrage</span>' : '' ?> · <?= e($m['author'] ?? $m['from_email'] ?? '') ?> · <?= e(fmt_dt($m['created_at'], $c->tz())) ?><?php
          if ($m['direction'] === 'out' && !empty($m['mail_status'])): ?> · <span class="badge<?= $m['mail_status'] === 'failed' ? ' badge-danger' : '' ?>" title="<?= e((string)$m['mail_reason']) ?>"><?= e(['queued' => 'Versand geplant', 'sending' => 'wird versendet', 'sent' => 'versendet', 'suppressed' => 'nicht versendet', 'failed' => 'Versand fehlgeschlagen'][$m['mail_status']] ?? $m['mail_status']) ?></span><?php endif ?></div><?php
          if (!empty($m['body_html'])): ?><div class="rich"><?= \App\Support\RichText::sanitize((string)$m['body_html']) ?></div><?php else: ?><?= nl2br(e($m['body'])) ?><?php endif ?><?php
          if (!empty($m['outbound_message_id']) && ($mf = \App\Support\MailAttachments::ofMessage($c, (int)$m['outbound_message_id']))): ?>
          <p class="small mail-files">Anhänge: <?= implode(', ', array_map(fn($f) => '<a href="' . e($c->t('/files/' . $f['id'])) . '">' . e($f['filename']) . '</a>', $mf)) ?></p><?php endif ?></li>
      <?php endforeach ?></ol><?php endif ?>
      <?php if ($canEdit): ?>
      <form method="post" action="<?= e($c->t('/cases/' . $case['id'] . '/messages')) ?>" class="form" enctype="multipart/form-data">
        <?= $c->csrf() ?>
        <?php if ($snippets): ?><div class="field"><label for="snip">Textbaustein</label><select id="snip" name="snippet_id" data-snippet-target="body"><option value="">–</option><?php foreach ($snippets as $sn): ?><option value="<?= (int)$sn['id'] ?>" data-text="<?= e(\App\Web\CaseController::fillSnippet($c, $case, $sn['body'])) ?>"><?= e($sn['title']) ?></option><?php endforeach ?></select>
          <div class="hint">Wird in das Textfeld übernommen (ohne JavaScript beim Speichern angehängt).</div></div><?php endif ?>
        <?= $view->partial('partials/rich-editor', ['c' => $c, 'id' => 'body', 'name' => 'body', 'label' => 'Antwort oder Notiz', 'rows' => 8,
            'attach' => true, 'files' => \App\Support\Attachments::list($c, 'case', (int)$case['id']),
            'hint' => ($appended ? 'An Antworten per Mail wird automatisch angehängt: ' . implode(', ', $appended) . '. ' : '')
                . 'Anhänge gehen mit einer Antwort an den Kunden hinaus; bei internen Notizen werden sie nur am Ticket abgelegt.']) ?>
        <fieldset class="field"><legend class="visually-hidden">Art</legend><div class="checks">
          <label><input type="radio" name="kind" value="reply" checked> Antwort an Kunden<?= $case['requester_email'] || $contact ? '' : ' (keine E-Mail hinterlegt – wird nur dokumentiert)' ?></label>
          <label><input type="radio" name="kind" value="note"> Interne Notiz</label></div></fieldset>
        <fieldset class="field"><legend>Danach (bei Antwort)</legend><div class="checks">
          <label><input type="radio" name="then" value="wait" checked> Antwort – wartet auf Rückmeldung des Kunden</label>
          <label><input type="radio" name="then" value="question"> Rückfrage – wir brauchen Angaben vom Kunden</label>
          <label><input type="radio" name="then" value="open"> Zwischenstand – Ticket bleibt in Bearbeitung</label>
          <label><input type="radio" name="then" value="resolved"> Lösung – Ticket als gelöst markieren</label></div>
          <div class="hint">Rückfragen fließen in die Qualitätskennzahlen ein. Bei „Lösung“ wird der Text als Lösung gespeichert (KI-Export).<?= $mailbox ? ' Absender: ' . e($mailbox['name'] . ' <' . $mailbox['email'] . '>') . '.' : '' ?></div></fieldset>
        <div class="form-actions"><button class="btn btn-primary" type="submit">Speichern</button></div>
      </form>
      <?php endif ?>
    </section>
  </div>
  <aside>
    <section class="card" aria-labelledby="h-st"><h2 id="h-st">Status</h2>
      <?php if ($canEdit): ?><div class="filters"><?php foreach (Cases::TRANSITIONS[$case['status']] as $to): if ($to === 'resolved') continue; ?>
        <form method="post" action="<?= e($c->t('/cases/' . $case['id'] . '/status')) ?>"><?= $c->csrf() ?><input type="hidden" name="version" value="<?= (int)$case['version'] ?>"><input type="hidden" name="status" value="<?= e($to) ?>"><button class="btn btn-sm" type="submit"><?= e(['open' => 'In Bearbeitung', 'pending' => 'Wartet auf Kunde', 'closed' => 'Schließen'][$to] ?? $to) ?></button></form>
      <?php endforeach ?></div>
      <?php if (in_array('resolved', Cases::TRANSITIONS[$case['status']], true)): ?>
      <form method="post" action="<?= e($c->t('/cases/' . $case['id'] . '/status')) ?>" class="form"><?= $c->csrf() ?><input type="hidden" name="version" value="<?= (int)$case['version'] ?>"><input type="hidden" name="status" value="resolved">
        <div class="field"><label for="resolution">Lösung</label><textarea id="resolution" name="resolution" rows="3"><?= e((string)$case['resolution']) ?></textarea><div class="hint">Was hat geholfen? Grundlage für Wissensartikel und KI-Export.</div></div>
        <button class="btn btn-sm btn-primary" type="submit">Als gelöst markieren</button></form>
      <?php endif ?><?php endif ?>
      <dl class="props small">
        <dt>Eingang</dt><dd><?= e(fmt_dt($case['created_at'], $c->tz())) ?> · <?= e(Cases::CHANNEL[$case['channel']]) ?></dd>
        <dt>Erstreaktion</dt><dd><?= $case['first_responded_at'] ? e(fmt_dt($case['first_responded_at'], $c->tz())) : 'fällig ' . e(fmt_dt($case['first_response_due_at'], $c->tz())) ?></dd>
        <dt>Lösung fällig</dt><dd><?= e(fmt_dt($case['resolution_due_at'], $c->tz())) ?: '–' ?></dd>
        <?php if ($case['resolved_at']): ?><dt>Gelöst</dt><dd><?= e(fmt_dt($case['resolved_at'], $c->tz())) ?></dd><?php endif ?>
        <?php if ($case['resolution'] && !in_array('resolved', Cases::TRANSITIONS[$case['status']], true)): ?><dt>Lösung</dt><dd><?= nl2br(e($case['resolution'])) ?></dd><?php endif ?>
        <?php if ((int)$case['reopen_count'] > 0): ?><dt>Wieder geöffnet</dt><dd><?= (int)$case['reopen_count'] ?>× · zuletzt <?= e(fmt_dt($case['last_reopened_at'], $c->tz())) ?></dd><?php endif ?>
        <dt>Zufriedenheit</dt><dd><?= $case['csat_score'] !== null ? (int)$case['csat_score'] . ' von 5' . ($case['csat_comment'] ? ' – „' . e($case['csat_comment']) . '“' : '') : ($surveys ? 'Umfrage versendet' : '–') ?></dd>
      </dl>
    </section>
    <section class="card" aria-labelledby="h-who"><h2 id="h-who">Kunde</h2>
      <dl class="props small">
        <dt>Kontakt</dt><dd><?= $contact ? '<a href="' . e($c->t('/contacts/' . $contact['id'])) . '">' . e(trim($contact['first_name'] . ' ' . $contact['last_name'])) . '</a>' . ($contact['phone'] ? '<br>' . e($contact['phone']) : '') : e($case['requester_name'] ?? '–') ?></dd>
        <dt>E-Mail</dt><dd><?= e($case['requester_email'] ?? ($contact['email'] ?? '–')) ?></dd>
        <dt>Unternehmen</dt><dd><?= $company ? '<a href="' . e($c->t('/companies/' . $case['company_id'])) . '">' . e($company) . '</a>' : '–' ?></dd>
        <dt>Vertrag</dt><dd><?= $contract ? '<a href="' . e($c->t('/contracts/' . $contract['id'])) . '">' . e($contract['number'] . ' ' . $contract['title']) . '</a>' : '–' ?></dd>
      </dl>
    </section>
    <?php if ($canEdit): ?>
    <section class="card" aria-labelledby="h-as"><h2 id="h-as">Zuordnung</h2>
      <form method="post" action="<?= e($c->t('/cases/' . $case['id'])) ?>" class="form"><?= $c->csrf() ?><input type="hidden" name="version" value="<?= (int)$case['version'] ?>">
        <div class="field"><label for="prio">Priorität</label><select id="prio" name="priority"><?php foreach (Cases::PRIORITY as $k => $l): ?><option value="<?= $k ?>"<?= $case['priority'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select></div>
        <?php if ($canAssign): ?><div class="field"><label for="asg">Zuständig</label><select id="asg" name="assignee_user_id"><option value="">– niemand –</option><?php foreach ($members as $m): ?><option value="<?= (int)$m['id'] ?>"<?= (int)$case['assignee_user_id'] === (int)$m['id'] ? ' selected' : '' ?>><?= e($m['name'] ?: $m['email']) ?></option><?php endforeach ?></select></div><?php endif ?>
        <?php if ($contracts): ?><div class="field"><label for="con">Vertrag</label><select id="con" name="contract_id"><option value="">–</option><?php foreach ($contracts as $k): ?><option value="<?= (int)$k['id'] ?>"<?= (int)$case['contract_id'] === (int)$k['id'] ? ' selected' : '' ?>><?= e($k['number'] . ' ' . $k['title']) ?> (<?= e(\App\Sales\Contracts::STATUS[$k['status']] ?? $k['status']) ?>)</option><?php endforeach ?></select></div><?php endif ?>
        <div class="field"><label for="ar">Bereich</label><select id="ar" name="area_id"><option value="">–</option><?php foreach ($areas as $a): ?><option value="<?= (int)$a['id'] ?>"<?= (int)$case['area_id'] === (int)$a['id'] ? ' selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach ?></select></div>
        <button class="btn btn-sm" type="submit">Übernehmen</button>
      </form>
    </section>
    <?php endif ?>
    <?php if ($canMerge): ?>
    <section class="card" aria-labelledby="h-merge"><h2 id="h-merge">Doppeltes Ticket?</h2>
      <form method="post" action="<?= e($c->t('/cases/' . $case['id'] . '/merge')) ?>" class="form" data-confirm="Dieses Ticket in das angegebene überführen und schließen?"><?= $c->csrf() ?><input type="hidden" name="version" value="<?= (int)$case['version'] ?>">
        <div class="field"><label for="mt">Übernehmen in Ticket-Nr.</label><input id="mt" name="target" placeholder="T-2026-001" required pattern="[Tt]-\d{4}-\d{3,}"></div>
        <button class="btn btn-sm" type="submit">Zusammenführen</button>
        <p class="hint">Verlauf, Dateien und Aufgaben wandern ins Zielticket, dieses wird geschlossen.</p></form>
    </section>
    <?php endif ?>
    <?php if ($kb): ?><section class="card" aria-labelledby="h-kb"><h2 id="h-kb">Passende Wissensartikel</h2><ul class="plain small"><?php foreach ($kb as $a): ?><li><a href="<?= e($c->t('/kb/' . $a['id'])) ?>"><?= e($a['title']) ?></a></li><?php endforeach ?></ul></section><?php endif ?>
<?= $view->partial('partials/custom-fields', ['c' => $c, 'resource' => 'case', 'row' => $case]) ?>
<?= $view->partial('partials/attachments', ['c' => $c, 'resource' => 'case', 'id' => (int)$case['id'], 'row' => $case]) ?>
  </aside>
</div>
