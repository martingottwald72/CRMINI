<?php use App\Service\TrainingExport; ?>
<?= $view->partial('partials/page-header', ['title' => 'Lösungen für KI exportieren', 'crumb' => [$c->t('/service/kennzahlen'), 'Servicedesk-Kennzahlen'],
    'sub' => 'Gelöste und geschlossene Tickets als vollständiger Verlauf – Anliegen, Rückfragen, Antworten und Lösung – im Format JSON Lines (eine Zeile je Ticket).']) ?>
<form method="get" action="<?= e($c->t('/service/ki-export/download')) ?>" class="form card">
  <div class="form-row">
    <div class="field"><label for="from">Gelöst ab</label><input id="from" type="date" name="from" value="<?= e(gmdate('Y-m-d', time() - 365 * 86400)) ?>"></div>
    <div class="field"><label for="to">bis</label><input id="to" type="date" name="to" value="<?= e(gmdate('Y-m-d')) ?>"></div>
  </div>
  <div class="field"><label for="area">Bereich</label><select id="area" name="area"><option value="">Alle Bereiche</option><?php foreach ($areas as $a): ?><option value="<?= (int)$a['id'] ?>"><?= e($a['name']) ?></option><?php endforeach ?></select></div>
  <fieldset class="field"><legend>Format</legend><div class="checks">
    <?php foreach (TrainingExport::FORMATS as $k => $l): ?><label><input type="radio" name="format" value="<?= e($k) ?>"<?= $k === 'stream' ? ' checked' : '' ?>> <?= e($l) ?></label><?php endforeach ?></div>
    <div class="hint">„Vollständiger Verlauf“: je Ticket Betreff, Beschreibung, alle Nachrichten mit Rolle und Zeit, Lösung, Rückfragen, Zufriedenheit. „Chat-Format“: Kunde als user, Service als assistant – passend für das Feinabstimmen von Sprachmodellen.</div></fieldset>
  <div class="field"><label for="pseudo">Personenbezogene Angaben</label><select id="pseudo" name="pseudonymize"><option value="1" selected>ersetzen – E-Mail, Telefon, IBAN, Namen von Kunden, Firmen und Mitarbeitenden (empfohlen)</option><option value="0">unverändert lassen</option></select></div>
  <label class="check"><input type="checkbox" name="only_resolution" value="1"> Nur Tickets mit eingetragenem Lösungstext</label>
  <label class="check"><input type="checkbox" name="notes" value="1"> Interne Notizen mitnehmen (nur vollständiger Verlauf)</label>
  <p class="hint">Datenschutz: Kundenkorrespondenz ist personenbezogen. Vor dem Einsatz zum Training Zweck und Rechtsgrundlage prüfen; die Ersetzung erkennt nicht jede Angabe im Freitext. Der Export wird protokolliert.</p>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Export herunterladen</button></div>
</form>
