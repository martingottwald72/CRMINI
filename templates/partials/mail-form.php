<?php
/** @var array $row  Kontakt oder Lead; $kind 'contact'|'lead' */
if (!$c->authz()->has('activity.create') || empty($row['email']) || !empty($row['do_not_contact']) || !empty($row['anonymized_at']) || in_array($row['email_consent'] ?? '', ['revoked', 'blocked'], true)) {
    return;
}
$fid = 'mail-' . $kind . '-' . (int)$row['id'];
// Textbausteine (E-036): heute gültige Vertriebsbausteine des Bereichs (Lead) bzw. ohne Bereich
$snDb = $c->db();
$snArea = $kind === 'lead' && !empty($row['area_id']) ? (int)$row['area_id'] : null;
$snList = \App\Support\Snippets::forUse($snDb, $c->tenantId(), 'insert', 'sales', $snArea);
$snVars = $snList ? ['agent' => (string)($c->user['name'] ?? '')] + \App\Support\Snippets::vars($snDb, $c->tenantId(), [$kind . '_id' => (int)$row['id']]) : [];
$snAppended = array_column(\App\Support\Snippets::forUse($snDb, $c->tenantId(), 'append', 'sales', $snArea), 'title');
?>
<section class="card" aria-labelledby="<?= e($fid) ?>-h">
  <details><summary><h2 id="<?= e($fid) ?>-h" class="inline-heading">E-Mail schreiben</h2></summary>
  <form method="post" action="<?= e($c->t('/mail/' . $kind . '/' . (int)$row['id'])) ?>" class="form" enctype="multipart/form-data"><?= $c->csrf() ?>
    <p class="hint">An <?= e($row['email']) ?> – persönliche Nachricht, keine Werbung. Wird im Verlauf festgehalten.</p>
    <div class="field"><label for="<?= e($fid) ?>-s">Betreff</label><input id="<?= e($fid) ?>-s" type="text" name="subject" required maxlength="190"></div>
    <?php if ($snList): ?><div class="field"><label for="<?= e($fid) ?>-sn">Textbaustein</label><select id="<?= e($fid) ?>-sn" name="snippet_id" data-snippet-target="<?= e($fid) ?>-b"><option value="">–</option><?php foreach ($snList as $sn): ?><option value="<?= (int)$sn['id'] ?>" data-text="<?= e(\App\Support\Snippets::render($sn['body'], $snVars)) ?>"><?= e($sn['title']) ?></option><?php endforeach ?></select>
      <div class="hint">Wird in das Textfeld übernommen (ohne JavaScript beim Senden angehängt).</div></div><?php endif ?>
    <?= $view->partial('partials/rich-editor', ['c' => $c, 'id' => $fid . '-b', 'name' => 'body', 'label' => 'Text', 'required' => !$snList, 'rows' => 8,
        'attach' => true, 'files' => \App\Support\Attachments::list($c, $kind, (int)$row['id']),
        'hint' => $snAppended ? 'Automatisch angehängt: ' . implode(', ', $snAppended) . '.' : null]) ?>
    <button class="btn btn-primary" type="submit">Senden</button>
  </form></details>
</section>
