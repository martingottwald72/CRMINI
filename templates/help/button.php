<?php
/** Hilfe-Knopf mit Kapitän; ohne JavaScript ein normaler Link zur Anleitung. @var string $helpTemplate */
$tpl = (string)($helpTemplate ?? '');
?>
<a class="help-fab" href="/anleitung" data-help-vorlage="<?= e($tpl) ?>" aria-haspopup="dialog" title="Hilfe (F1)">
  <?= $view->partial('help/kapitaen', ['size' => 44]) ?><span class="help-fab-label">Hilfe</span>
</a>
<div class="help-pop" id="help-pop" role="dialog" aria-modal="false" aria-labelledby="help-pop-title" hidden>
  <div class="help-pop-head">
    <?= $view->partial('help/kapitaen', ['size' => 32]) ?>
    <h2 id="help-pop-title">Hilfe</h2>
    <button type="button" class="help-pop-close" data-help-close aria-label="Hilfe schließen">×</button>
  </div>
  <div class="help-pop-body" data-help-body aria-live="polite"></div>
  <form class="help-pop-search" action="/anleitung" method="get" role="search" target="_blank">
    <label class="visually-hidden" for="help-pop-q">Anleitung durchsuchen</label>
    <input id="help-pop-q" name="q" type="search" placeholder="Anleitung durchsuchen …" autocomplete="off">
  </form>
  <div class="help-pop-results" data-help-results></div>
  <p class="help-pop-foot small"><a href="/anleitung" target="_blank" rel="noopener">Ganze Anleitung</a> <span class="muted">(neuer Tab – Eingaben bleiben erhalten)</span> · <span class="muted">F1 öffnet die Hilfe zum aktiven Feld</span></p>
</div>
