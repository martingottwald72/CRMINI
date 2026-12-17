<?php
use App\Service\Cases;
use App\Service\Mailboxes;
$isNew = empty($row['id']);
$hasPass = $mb && !empty($mb['imap_secret']);
?>
<?= $view->partial('partials/page-header', ['title' => $title, 'crumb' => [$c->t('/service/mailboxes'), 'Servicepostfächer']]) ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<form method="post" action="<?= e($isNew ? $c->t('/service/mailboxes') : $c->t('/service/mailboxes/' . $row['id'])) ?>" class="form card" autocomplete="off"><?= $c->csrf() ?>
  <?php if (!$isNew): ?><input type="hidden" name="version" value="<?= (int)$row['version'] ?>"><?php endif ?>
  <h2>Postfach</h2>
  <?= $view->partial('partials/fields', ['row' => $row, 'fields' => [
      ['name', 'Bezeichnung (Absendername)', 'text', 'required' => true, 'max' => 100, 'half' => true, 'hint' => 'z. B. „Kundenservice Musterfirma“'],
      ['email', 'E-Mail-Adresse', 'email', 'required' => true, 'max' => 190, 'half' => true],
      ['area_id', 'Bereich für neue Tickets', 'select', 'options' => $areas, 'half' => true, 'hint' => 'leer = Zuordnung nach Schlüsselwörtern'],
      ['default_priority', 'Priorität neuer Tickets', 'select', 'options' => Cases::PRIORITY, 'required' => true, 'half' => true],
      ['send_ack', 'Eingangsbestätigung mit Ticketnummer senden (nicht an automatische Absender)', 'checkbox'],
      ['is_active', 'Aktiv (automatisch abrufen)', 'checkbox'],
  ]]) ?>
  <h2>Eingang (IMAP)</h2>
  <?= $view->partial('partials/fields', ['row' => $row, 'fields' => [
      ['imap_host', 'IMAP-Server', 'text', 'required' => true, 'max' => 190, 'half' => true, 'placeholder' => 'w0123456.kasserver.com'],
      ['imap_encryption', 'Verschlüsselung', 'select', 'options' => Mailboxes::IMAP_ENCRYPTION, 'required' => true, 'half' => true],
      ['imap_port', 'Port', 'number', 'half' => true],
      ['folder', 'Ordner', 'text', 'max' => 120, 'half' => true, 'hint' => 'meist INBOX'],
      ['imap_user', 'Benutzername', 'text', 'required' => true, 'max' => 190, 'half' => true, 'hint' => 'bei ALL-INKL der Postfachname, z. B. m0123456'],
      ['imap_pass', 'Passwort', 'password', 'half' => true, 'hint' => $hasPass ? 'gespeichert – leer lassen, um es zu behalten' : 'wird verschlüsselt gespeichert und nie angezeigt'],
      ['import_unseen', 'Beim ersten Abruf auch bereits vorhandene ungelesene Mails übernehmen', 'checkbox'],
  ]]) ?>
  <h2>Versand (SMTP, optional)</h2>
  <p class="hint">Mit eigenem SMTP-Server gehen Antworten direkt von dieser Adresse hinaus. Ohne Angabe versendet CRMini über den zentralen Server; Antworten der Kunden kommen über „Antwort an“ trotzdem in dieses Postfach.</p>
  <?= $view->partial('partials/fields', ['row' => $row, 'fields' => [
      ['smtp_host', 'SMTP-Server', 'text', 'max' => 190, 'half' => true],
      ['smtp_encryption', 'Verschlüsselung', 'select', 'options' => Mailboxes::SMTP_ENCRYPTION, 'half' => true],
      ['smtp_port', 'Port', 'number', 'half' => true],
      ['smtp_user', 'Benutzername (leer = wie IMAP)', 'text', 'max' => 190, 'half' => true],
      ['smtp_pass', 'SMTP-Passwort', 'password', 'hint' => ($mb && !empty($mb['smtp_secret'])) ? 'gespeichert – leer lassen, um es zu behalten' : 'leer = wie IMAP'],
  ]]) ?>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Speichern</button><a class="btn" href="<?= e($c->t('/service/mailboxes')) ?>">Abbrechen</a></div>
</form>
<?php if ($mb): ?>
<section class="card" aria-labelledby="h-chk"><h2 id="h-chk">Prüfen und abrufen</h2>
  <div class="filters">
    <form method="post" action="<?= e($c->t('/service/mailboxes/' . $mb['id'] . '/test')) ?>"><?= $c->csrf() ?><button class="btn" type="submit">Verbindung prüfen</button></form>
    <?php if ((int)$mb['is_active']): ?><form method="post" action="<?= e($c->t('/service/mailboxes/' . $mb['id'] . '/fetch')) ?>"><?= $c->csrf() ?><button class="btn" type="submit">Jetzt abrufen</button></form><?php endif ?>
  </div>
  <?php if ($mb['last_error']): ?><p class="flash flash-error" role="alert">Letzter Fehler: <?= e($mb['last_error']) ?></p><?php endif ?>
</section>
<section class="card" aria-labelledby="h-test" id="test"><h2 id="h-test">Test-Eingang</h2>
  <p class="hint">Simuliert eine eingehende Mail an dieses Postfach – sie durchläuft dieselbe Verarbeitung (neues Ticket, Verlauf, Wiedereröffnung). Für Antworten auf ein Ticket die Nummer im Betreff angeben, z. B. „AW: [T-2026-001] …“.</p>
  <form method="post" action="<?= e($c->t('/service/mailboxes/' . $mb['id'] . '/simulate')) ?>" class="form"><?= $c->csrf() ?>
    <?= $view->partial('partials/fields', ['row' => [], 'fields' => [
        ['from', 'Absender', 'email', 'required' => true, 'half' => true, 'placeholder' => 'kunde@example.com'],
        ['subject', 'Betreff', 'text', 'required' => true, 'max' => 190, 'half' => true],
        ['text', 'Text', 'textarea', 'required' => true, 'rows' => 4],
    ]]) ?>
    <button class="btn" type="submit">Test-Mail einspielen</button>
  </form>
</section>
<?php endif ?>
