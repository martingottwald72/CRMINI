<?php
use App\Marketing\FormDesigner;
$pages = FormDesigner::pages($fields);
$paged = count($pages) > 1;
$old = $old ?? [];
$val = static fn(string $k) => $old[$k] ?? null;
$submit = trim((string)($f['submit_label'] ?? '')) ?: 'Absenden';
$lists = $lists ?? [];
?>
<?php if (empty($embed)): ?><h1><?= e($f['name']) ?></h1>
<p class="muted small"><?= e($f['tenant_name']) ?></p><?php endif ?>
<?php if ($done): ?>
  <div class="flash flash-success" role="status"><?= e(match ($done) {
      'confirm_sent' => $f['success_text'] ?: ($f['target'] === 'newsletter' ? 'Fast geschafft! Bitte bestätigen Sie Ihre Anmeldung über den Link in der E-Mail, die wir Ihnen gerade gesendet haben.' : 'Bitte bestätigen Sie Ihre Anfrage über den Link in der E-Mail.'),
      'stored' => $f['success_text'] ?: 'Vielen Dank! Ihre Angaben sind eingegangen.',
      default => 'Vielen Dank! Ihre Anfrage ist eingegangen.',
  }) ?></div>
  <?php if (!empty($result['max']) && (int)$f['show_score']): ?>
    <p class="form-score">Ihr Ergebnis: <strong><?= (int)$result['score'] ?> von <?= (int)$result['max'] ?> Punkten</strong> (<?= e(fmt_pct($result['score'] / $result['max'])) ?>)</p>
  <?php endif ?>
<?php else: ?>
<?= $view->partial('partials/flash', ['error' => $error]) ?>
<?php if (!empty($preview)): ?><p class="flash flash-info small">Vorschau – Absenden ist hier gesperrt.</p><?php endif ?>
<?php if (trim((string)($f['intro'] ?? '')) !== ''): ?><p class="form-intro"><?= nl2br(e(trim((string)$f['intro']))) ?></p><?php endif ?>
<form method="post" action="/f/<?= e($f['public_token']) ?>" class="form public-form"<?= $paged ? ' data-paged' : '' ?>>
  <?php if (!empty($embed)): ?><input type="hidden" name="embed" value="1"><?php endif ?>
  <?php foreach ($pages as $pi => $page): ?>
  <div class="form-page" data-page="<?= $pi ?>"<?= $paged ? ' aria-label="Seite ' . ($pi + 1) . ' von ' . count($pages) . '"' : '' ?>>
    <?php if ($paged): ?><p class="form-progress small muted">Seite <?= $pi + 1 ?> von <?= count($pages) ?></p><?php endif ?>
    <?php if ($page['title'] !== ''): ?><h2 class="form-page-title"><?= e($page['title']) ?></h2><?php endif ?>
    <?php foreach ($page['fields'] as $fd):
        $t = $fd['type']; $k = (string)$fd['field_key']; $id = 'fld-' . $k; $req = (int)$fd['required'];
        $star = $req ? ' <span class="req" aria-hidden="true">*</span>' : '';
        $help = trim((string)($fd['help'] ?? ''));
        $desc = $help !== '' && FormDesigner::isInput($t) ? ' aria-describedby="' . e($id) . '-hint"' : '';
        $hint = $help !== '' && FormDesigner::isInput($t) ? '<div class="hint" id="' . e($id) . '-hint">' . e($help) . '</div>' : '';
        $v = $val($k);
        switch ($t):
            case 'section': ?>
      <div class="form-section"><?php if ($fd['label'] !== ''): ?><h2><?= e($fd['label']) ?></h2><?php endif ?><?php if ($help !== ''): ?><p><?= nl2br(e($help)) ?></p><?php endif ?></div>
            <?php break;
            case 'divider': ?><hr class="form-divider"><?php break;
            case 'info': ?>
      <div class="form-info"><?php if ($fd['label'] !== ''): ?><strong><?= e($fd['label']) ?></strong><br><?php endif ?><?= nl2br(e($help)) ?></div>
            <?php break;
            case 'textarea': ?>
      <div class="field"><label for="<?= e($id) ?>"><?= e($fd['label']) ?><?= $star ?></label><textarea id="<?= e($id) ?>" name="<?= e($k) ?>" rows="5" maxlength="4000"<?= $req ? ' required' : '' ?><?= $desc ?>><?= e((string)$v) ?></textarea><?= $hint ?></div>
            <?php break;
            case 'select': ?>
      <div class="field"><label for="<?= e($id) ?>"><?= e($fd['label']) ?><?= $star ?></label><select id="<?= e($id) ?>" name="<?= e($k) ?>"<?= $req ? ' required' : '' ?><?= $desc ?>><option value="">– bitte wählen –</option>
        <?php foreach ($fd['options'] as $o): ?><option<?= $v === $o['label'] ? ' selected' : '' ?>><?= e($o['label']) ?></option><?php endforeach ?></select><?= $hint ?></div>
            <?php break;
            case 'radio':
            case 'checkbox':
            case 'rating':
                $items = $t === 'rating' ? array_map(fn($x) => ['label' => (string)$x], range(1, FormDesigner::ratingMax($fd))) : $fd['options'];
                $chosen = is_array($v) ? array_map('strval', $v) : ($v === null ? [] : [(string)$v]); ?>
      <fieldset class="field choice<?= $t === 'rating' ? ' choice-scale' : '' ?>"<?= $req ? ' data-required' : '' ?><?= $desc ?>><legend class="label"><?= e($fd['label']) ?><?= $star ?></legend>
        <div class="checks">
        <?php foreach ($items as $o): ?><label><input type="<?= $t === 'checkbox' ? 'checkbox' : 'radio' ?>" name="<?= e($k) ?><?= $t === 'checkbox' ? '[]' : '' ?>" value="<?= e($o['label']) ?>"<?= in_array($o['label'], $chosen, true) ? ' checked' : '' ?><?= $req && $t !== 'checkbox' ? ' required' : '' ?>> <?= e($o['label']) ?></label><?php endforeach ?>
        </div>
        <?php if ($t === 'rating'): ?><div class="hint">1 = gar nicht, <?= FormDesigner::ratingMax($fd) ?> = voll und ganz</div><?php endif ?><?= $hint ?>
      </fieldset>
            <?php break;
            case 'check': ?>
      <div class="field"><label class="check"><input id="<?= e($id) ?>" type="checkbox" name="<?= e($k) ?>" value="1"<?= $v ? ' checked' : '' ?><?= $req ? ' required' : '' ?><?= $desc ?>> <?= e($fd['label']) ?><?= $star ?></label><?= $hint ?></div>
            <?php break;
            default:
                $attr = ['email' => ' type="email" autocomplete="email" maxlength="190"', 'phone' => ' type="tel" autocomplete="tel" maxlength="60"', 'number' => ' type="text" inputmode="decimal" maxlength="20"',
                    'date' => ' type="date"'][$t] ?? ' type="text" maxlength="190"';
                $attr .= ['name' => ' autocomplete="name"', 'first_name' => ' autocomplete="given-name"', 'last_name' => ' autocomplete="family-name"', 'company' => ' autocomplete="organization"'][$fd['maps_to'] ?? ''] ?? ''; ?>
      <div class="field"><label for="<?= e($id) ?>"><?= e($fd['label']) ?><?= $star ?></label><input id="<?= e($id) ?>" name="<?= e($k) ?>"<?= $attr ?> value="<?= e(is_array($v) ? '' : (string)$v) ?>"<?= $req ? ' required' : '' ?><?= $desc ?>><?= $hint ?></div>
        <?php endswitch ?>
    <?php endforeach ?>
    <?php if ($pi === count($pages) - 1): ?>
      <?php if ($f['target'] === 'newsletter' && ($f['topic_choice'] ?? '') === 'form' && count($lists) > 1):
          $picked = array_map('intval', is_array($old['topics'] ?? null) ? $old['topics'] : array_column(array_filter($lists, fn($l) => (int)$l['preselected']), 'list_id')); ?>
      <fieldset class="field choice" data-required><legend class="label">Welche Themen interessieren Sie? <span class="req" aria-hidden="true">*</span></legend>
        <?php foreach ($lists as $l): ?><label class="check"><input type="checkbox" name="topics[]" value="<?= (int)$l['list_id'] ?>"<?= in_array((int)$l['list_id'], $picked, true) ? ' checked' : '' ?>> <?= e($l['name']) ?><?php if ($l['description']): ?> <span class="small muted">– <?= e($l['description']) ?></span><?php endif ?></label><?php endforeach ?>
      </fieldset>
      <?php endif ?>
      <div class="visually-hidden" aria-hidden="true"><label for="website">Website</label><input id="website" name="website" tabindex="-1" autocomplete="off"></div>
      <?php if (in_array($f['target'], ['lead', 'newsletter'], true)): ?><label class="check small"><input type="checkbox" name="consent" value="1" required<?= !empty($old['consent']) ? ' checked' : '' ?>> <?= e($f['consent_text']) ?></label><?php endif ?>
    <?php endif ?>
    <div class="form-actions form-nav">
      <?php if ($paged && $pi > 0): ?><button class="btn" type="button" data-page-prev hidden>Zurück</button><?php endif ?>
      <?php if ($paged && $pi < count($pages) - 1): ?><button class="btn btn-primary" type="button" data-page-next hidden>Weiter</button><?php endif ?>
      <?php if ($pi === count($pages) - 1): ?><button class="btn btn-primary" type="submit"<?= !empty($preview) ? ' disabled' : '' ?>><?= e($submit) ?></button><?php endif ?>
    </div>
  </div>
  <?php endforeach ?>
</form>
<?php endif ?>
