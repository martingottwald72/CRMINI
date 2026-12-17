<?php $st = \App\Service\Cases::STATUS[$case['status']] ?? $case['status']; ?>
<div class="card portal">
  <p class="meta"><?= e($case['tenant_name']) ?></p>
  <h1>Ihr Anliegen <?= e($case['number']) ?></h1>
  <p><strong><?= e($case['subject']) ?></strong></p>
  <dl class="props"><dt>Status</dt><dd><?= e($st) ?></dd><dt>Eingang</dt><dd><?= e(fmt_dt($case['created_at'], $tz)) ?></dd></dl>
  <h2 id="verlauf">Verlauf</h2>
  <?php if (!$messages): ?><p class="muted">Noch keine Nachrichten.</p><?php endif ?>
  <ol class="plain portal-messages">
    <?php foreach ($messages as $m): ?>
    <li><p class="meta"><?= $m['direction'] === 'out' ? 'Antwort von uns' : 'Ihre Nachricht' ?> · <?= e(fmt_dt($m['created_at'], $tz)) ?></p><p><?= nl2br(e($m['body'])) ?></p></li>
    <?php endforeach ?>
  </ol>
  <?php if ($case['status'] !== 'closed'): ?>
  <form method="post" action="/ticket/<?= e($token) ?>" class="form"><?= $c->csrf() ?>
    <div class="field"><label for="reply">Ihre Nachricht</label><textarea id="reply" name="body" rows="5" required maxlength="10000"></textarea></div>
    <button class="btn btn-primary" type="submit">Senden</button>
  </form>
  <?php endif ?>
</div>
