// Progressive Verbesserung – alle Funktionen arbeiten auch ohne JavaScript.
(function () {
  'use strict';
  // Doppelte Absendung verhindern, Ladezustand anzeigen
  document.addEventListener('submit', function (ev) {
    var form = ev.target;
    var msg = form.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) { ev.preventDefault(); return; }
    var btn = form.querySelector('button[type="submit"], button:not([type])');
    if (btn) { btn.setAttribute('aria-busy', 'true'); }
  });
  // Phasenauswahl im Kanban: Absenden per Auswahl (Tastatur: Auswahl + Button bleibt verfügbar)
  document.querySelectorAll('select[data-autosubmit]').forEach(function (sel) {
    sel.addEventListener('change', function () { if (sel.value !== sel.getAttribute('data-current')) { sel.form.requestSubmit(); } });
  });
  // Textbaustein ins Antwortfeld übernehmen (ohne JavaScript hängt der Server ihn an)
  document.querySelectorAll('select[data-snippet-target]').forEach(function (sel) {
    sel.addEventListener('change', function () {
      var opt = sel.options[sel.selectedIndex];
      var ta = document.getElementById(sel.getAttribute('data-snippet-target'));
      if (!ta || !opt || !opt.getAttribute('data-text')) { return; }
      ta.value = (ta.value ? ta.value.replace(/\s+$/, '') + '\n\n' : '') + opt.getAttribute('data-text');
      sel.value = '';
      ta.focus();
    });
  });
  // Druckknopf (Angebotsdokument)
  document.querySelectorAll('[data-print]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });
  // Menü (details) mit Escape schließen
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape') {
      document.querySelectorAll('details[open]').forEach(function (d) { d.removeAttribute('open'); d.querySelector('summary').focus(); });
    }
  });
})();
