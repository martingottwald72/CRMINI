// Progressive Verbesserung – alle Funktionen arbeiten auch ohne JavaScript.
(function () {
  'use strict';
  // Doppelte Absendung verhindern, Ladezustand anzeigen
  document.addEventListener('submit', function (ev) {
    var form = ev.target;
    var msg = form.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) { ev.preventDefault(); return; }
    if (ev.submitter && ev.submitter.hasAttribute('formtarget')) { return; } // Vorschau im Rahmen: Seite bleibt bedienbar
    var btn = form.querySelector('button[type="submit"], button:not([type])');
    if (btn) { btn.setAttribute('aria-busy', 'true'); }
  });
  // Phasenauswahl im Kanban: Absenden per Auswahl (Tastatur: Auswahl + Button bleibt verfügbar)
  document.querySelectorAll('select[data-autosubmit]').forEach(function (sel) {
    sel.addEventListener('change', function () { if (sel.value !== sel.getAttribute('data-current')) { sel.form.requestSubmit(); } });
  });
  // Vorlagen-Editor (E-035): Vorschau im Rahmen nach Änderungen aktualisieren (ohne JavaScript: Knopf „Vorschau aktualisieren“).
  // Die Logodatei wird dabei nicht mitgeschickt – sie erscheint nach dem Speichern.
  document.querySelectorAll('form[data-live-preview]').forEach(function (form) {
    var btn = form.querySelector('[data-preview-button]');
    if (!btn) { return; }
    var timer = null;
    var refresh = function () {
      var files = form.querySelectorAll('input[type="file"]');
      files.forEach(function (f) { f.disabled = true; });
      form.requestSubmit(btn);
      setTimeout(function () { files.forEach(function (f) { f.disabled = false; }); }, 0);
    };
    var later = function (ev) {
      if (ev && ev.target && ev.target.type === 'file') { return; }
      clearTimeout(timer); timer = setTimeout(refresh, 500);
    };
    form.addEventListener('input', later);
    form.addEventListener('change', later);
    refresh();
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
  // Kopieren-Knopf (z. B. HTML-Code eines Webformulars); ohne JavaScript bleibt das Feld zum Markieren
  document.querySelectorAll('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
      var src = document.getElementById(b.getAttribute('data-copy'));
      if (!src) { return; }
      var label = b.textContent;
      var done = function () { b.textContent = b.getAttribute('data-copied') || label; setTimeout(function () { b.textContent = label; }, 2000); };
      src.focus(); src.select();
      if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(src.value).then(done, function () { document.execCommand('copy'); done(); }); }
      else { document.execCommand('copy'); done(); }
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
// Hilfe mit Kapitän (E-028): öffnet sich am zuletzt aktiven Feld; ohne JavaScript führt der Knopf zur Anleitung.
(function () {
  'use strict';
  var fab = document.querySelector('.help-fab');
  var pop = document.getElementById('help-pop');
  if (!fab || !pop || !window.fetch) { return; }
  var body = pop.querySelector('[data-help-body]');
  var results = pop.querySelector('[data-help-results]');
  var q = pop.querySelector('#help-pop-q');
  var lastField = null;
  var timer = null;
  var isField = function (el) {
    return el && el.name && /^(INPUT|SELECT|TEXTAREA)$/.test(el.tagName) && el.type !== 'hidden' && !pop.contains(el);
  };
  document.addEventListener('focusin', function (ev) { if (isField(ev.target)) { lastField = ev.target; } });
  var esc = function (s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; };
  var labelOf = function (el) {
    if (el.id) { var l = document.querySelector('label[for="' + el.id.replace(/"/g, '') + '"]'); if (l) { return l.textContent.replace(/\*/g, '').trim(); } }
    var p = el.closest('label'); return p ? p.textContent.trim() : el.name;
  };
  var place = function () {
    pop.style.position = 'absolute';
    var w = Math.min(380, window.innerWidth - 24);
    pop.style.width = w + 'px';
    var anchor = lastField && document.body.contains(lastField) ? lastField : fab;
    var r = anchor.getBoundingClientRect();
    var top, left;
    if (anchor === fab) {
      top = window.scrollY + r.top - pop.offsetHeight - 12;
      left = window.scrollX + r.right - w;
    } else {
      // rechts neben dem Feld, sonst darunter
      if (r.right + w + 16 < window.innerWidth) { left = window.scrollX + r.right + 12; top = window.scrollY + r.top; }
      else { left = window.scrollX + Math.max(12, Math.min(r.left, window.innerWidth - w - 12)); top = window.scrollY + r.bottom + 8; }
    }
    pop.style.left = Math.max(window.scrollX + 12, left) + 'px';
    pop.style.top = Math.max(window.scrollY + 12, top) + 'px';
  };
  var open = function () {
    var tpl = fab.getAttribute('data-help-vorlage') || '';
    var field = lastField && document.body.contains(lastField) ? lastField : null;
    if (field) { var fr = field.getBoundingClientRect(); if (fr.top < 0 || fr.bottom > window.innerHeight) { field.scrollIntoView({ block: 'center' }); } }
    body.innerHTML = '<p class="muted">Lade Hilfe …</p>';
    results.innerHTML = '';
    pop.hidden = false;
    fab.setAttribute('aria-expanded', 'true');
    place();
    var url = '/anleitung/kontext?vorlage=' + encodeURIComponent(tpl) + (field ? '&feld=' + encodeURIComponent(field.name) : '');
    fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } }).then(function (r) { return r.json(); }).then(function (d) {
      var h = '';
      if (field) {
        h += '<p class="help-pop-field">Feld: <strong>' + esc(labelOf(field)) + '</strong></p>';
        h += d.feld ? '<div class="help-pop-text">' + d.feld.html + '</div><p class="small"><a href="' + esc(d.feld.link) + '" target="_blank" rel="noopener">Mehr dazu im Kapitel „' + esc(d.feld.kapitel) + '“</a></p>'
                    : '<p class="muted small">Zu diesem Feld gibt es keinen eigenen Eintrag.</p>';
      }
      if (d.seite) {
        h += (field ? '<hr>' : '') + '<p class="help-pop-field">Diese Seite: <strong>' + esc(d.seite.titel) + '</strong>' + (d.seite.admin ? ' <span class="badge badge-accent">Administration</span>' : '') + '</p>';
        if (!field || !d.feld) { h += '<div class="help-pop-text">' + d.seite.html + '</div>'; }
        h += '<p class="small"><a href="' + esc(d.seite.link) + '" target="_blank" rel="noopener">Kapitel öffnen</a></p>';
      }
      if (!h) { h = '<p>Klicke in ein Feld und öffne die Hilfe erneut – dann erscheint die Erklärung genau dort. Oder durchsuche die Anleitung.</p>'; }
      body.innerHTML = h;
      place();
    }).catch(function () { body.innerHTML = '<p>Die Hilfe konnte nicht geladen werden. <a href="/anleitung">Anleitung öffnen</a></p>'; });
    q.focus({ preventScroll: true });
  };
  var close = function () {
    pop.hidden = true;
    fab.setAttribute('aria-expanded', 'false');
    if (lastField && document.body.contains(lastField)) { lastField.focus(); } else { fab.focus(); }
  };
  fab.addEventListener('click', function (ev) { ev.preventDefault(); if (pop.hidden) { open(); } else { close(); } });
  pop.querySelector('[data-help-close]').addEventListener('click', close);
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'F1') { ev.preventDefault(); if (pop.hidden) { open(); } else { close(); } }
    else if (ev.key === 'Escape' && !pop.hidden) { ev.stopPropagation(); close(); }
  }, true);
  document.addEventListener('mousedown', function (ev) { if (!pop.hidden && !pop.contains(ev.target) && !fab.contains(ev.target)) { pop.hidden = true; fab.setAttribute('aria-expanded', 'false'); } });
  window.addEventListener('resize', function () { if (!pop.hidden) { place(); } });
  q.addEventListener('input', function () {
    clearTimeout(timer);
    var v = q.value.trim();
    if (v.length < 2) { results.innerHTML = ''; return; }
    timer = setTimeout(function () {
      fetch('/anleitung/suche?q=' + encodeURIComponent(v), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
        if (!d.treffer.length) { results.innerHTML = '<p class="muted small">Keine Treffer.</p>'; return; }
        results.innerHTML = '<ul>' + d.treffer.map(function (t) {
          return '<li><a target="_blank" rel="noopener" href="' + esc(t.link) + '?q=' + encodeURIComponent(v) + '"><strong>' + esc(t.titel) + '</strong></a>' + (t.admin ? ' <span class="badge badge-accent">Admin</span>' : '') + '<br><span class="small">' + t.snippet + '</span></li>';
        }).join('') + '</ul>';
      });
    }, 220);
  });
})();
