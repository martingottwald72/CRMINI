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
  // Logo vor dem Hochladen zeigen (E-041): Rahmen in Dateigröße, Name, Typ, Größe, Abmessung – nur im Browser, nichts wird gesendet.
  document.querySelectorAll('input[type="file"][data-logo-pick]').forEach(function (inp) {
    var box = document.getElementById(inp.getAttribute('data-logo-pick'));
    if (!box) { return; }
    inp.addEventListener('change', function () {
      box.textContent = '';
      var f = inp.files && inp.files[0];
      if (!f) { return; }
      var kb = f.size < 1048576 ? Math.max(1, Math.round(f.size / 1024)) + ' KB' : (f.size / 1048576).toFixed(1).replace('.', ',') + ' MB';
      var fig = document.createElement('figure'); fig.className = 'logo-info';
      var frame = document.createElement('div'); frame.className = 'logo-frame';
      var img = document.createElement('img'); img.alt = 'Ausgewähltes Logo (noch nicht gespeichert)';
      frame.appendChild(img); fig.appendChild(frame);
      var cap = document.createElement('figcaption'); var dl = document.createElement('dl'); dl.className = 'props small';
      var row = function (k, v) { var dt = document.createElement('dt'); dt.textContent = k; var dd = document.createElement('dd'); dd.textContent = v; dl.appendChild(dt); dl.appendChild(dd); return dd; };
      row('Datei', f.name); row('Typ', f.type || 'unbekannt'); row('Größe', kb + (f.size > 1000000 ? ' – zu groß (höchstens 1 MB)' : ''));
      var dims = row('Abmessung', '…');
      row('Status', 'ausgewählt, wird beim Speichern hochgeladen');
      cap.appendChild(dl); fig.appendChild(cap); box.appendChild(fig);
      var rd = new FileReader();
      rd.onload = function () {
        img.onload = function () { dims.textContent = img.naturalWidth && img.naturalHeight ? img.naturalWidth + ' × ' + img.naturalHeight + ' px' : 'skalierbar'; };
        img.onerror = function () { dims.textContent = 'Bild lässt sich nicht anzeigen'; };
        img.src = rd.result;
      };
      rd.readAsDataURL(f);
    });
  });
  // Vorlagen-Editor (E-040): Vorschau im Rahmen nach Änderungen aktualisieren (ohne JavaScript: Knopf „Vorschau aktualisieren“).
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
      if (ta.rteInsert) { ta.rteInsert(opt.getAttribute('data-text')); sel.value = ''; return; }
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

// Mail-Editor (E-038): formatierter Text über contenteditable. Das Textfeld bleibt das Formularfeld und erhält das HTML;
// der Server bereinigt es (Allowlist). Ohne JavaScript bleibt das Textfeld für reinen Text.
(function () {
  'use strict';
  var ALLOWED = { P: 1, BR: 1, H2: 1, H3: 1, STRONG: 1, B: 1, EM: 1, I: 1, U: 1, S: 1, A: 1, UL: 1, OL: 1, LI: 1, BLOCKQUOTE: 1, HR: 1, IMG: 1 };
  var DROP = { SCRIPT: 1, STYLE: 1, IFRAME: 1, OBJECT: 1, EMBED: 1, SVG: 1, MATH: 1, TEMPLATE: 1, NOSCRIPT: 1, FORM: 1, INPUT: 1, BUTTON: 1, SELECT: 1, TEXTAREA: 1, META: 1, LINK: 1, HEAD: 1, TITLE: 1 };
  function esc(s) { return String(s).replace(/[&<>"']/g, function (ch) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]; }); }
  function safeUrl(u) { u = (u || '').trim(); return /^(https?:\/\/|mailto:)[^\s"<>]+$/i.test(u) ? u : ''; }
  // Eingefügtes HTML (z. B. aus Word) auf erlaubte Elemente reduzieren – nur für die Anzeige, maßgeblich ist die Prüfung am Server
  function clean(node, images) {
    var out = '';
    node.childNodes.forEach(function (n) {
      if (n.nodeType === 3) { out += esc(n.nodeValue); return; }
      if (n.nodeType !== 1 || DROP[n.tagName]) { return; }
      var tag = n.tagName === 'DIV' ? 'P' : (n.tagName === 'H1' ? 'H2' : n.tagName);
      if (!ALLOWED[tag] || (tag === 'IMG' && !images)) { out += clean(n, images); return; }
      var t = tag.toLowerCase();
      if (t === 'br' || t === 'hr') { out += '<' + t + '>'; return; }
      if (t === 'img') { var src = n.getAttribute('src') || ''; if (/^(https:\/\/|\/nl\/bild\/)/.test(src)) { out += '<img src="' + esc(src) + '" alt="' + esc(n.getAttribute('alt') || '') + '">'; } return; }
      if (t === 'a') { var h = safeUrl(n.getAttribute('href')); out += h ? '<a href="' + esc(h) + '">' + clean(n, images) + '</a>' : clean(n, images); return; }
      out += '<' + t + '>' + clean(n, images) + '</' + t + '>';
    });
    return out;
  }
  function textToHtml(t) {
    return t.replace(/\r/g, '').split(/\n{2,}/).filter(function (p) { return p.trim() !== ''; })
      .map(function (p) { return '<p>' + esc(p).replace(/\n/g, '<br>') + '</p>'; }).join('');
  }
  function looksLikeHtml(s) { return /<(p|br|div|strong|b|em|i|u|s|ul|ol|li|a|h[1-3]|blockquote|hr|img)\b/i.test(s); }

  var BUTTONS = [
    ['bold', 'Fett', '<strong>F</strong>', 'Strg+B'], ['italic', 'Kursiv', '<em>K</em>', 'Strg+I'], ['underline', 'Unterstrichen', '<u>U</u>', 'Strg+U'],
    ['h3', 'Zwischenüberschrift', 'Ü'], ['insertUnorderedList', 'Aufzählung', '•≡'], ['insertOrderedList', 'Nummerierung', '1.'],
    ['blockquote', 'Zitat', '❝'], ['link', 'Link einfügen', '🔗'], ['unlink', 'Link entfernen', '⛓̸'], ['removeFormat', 'Formatierung entfernen', 'T̸']
  ];

  document.querySelectorAll('textarea[data-rte]').forEach(function (ta) {
    var images = []; var placeholders = null;
    try { images = JSON.parse(ta.getAttribute('data-rte-images') || '[]'); } catch (e) { images = []; }
    try { placeholders = JSON.parse(ta.getAttribute('data-rte-placeholders') || 'null'); } catch (e) { placeholders = null; }
    var wrap = document.createElement('div'); wrap.className = 'rte';
    var bar = document.createElement('div'); bar.className = 'rte-bar'; bar.setAttribute('role', 'toolbar');
    bar.setAttribute('aria-label', 'Textformat'); bar.setAttribute('aria-controls', ta.id + '-rte');
    var ed = document.createElement('div'); ed.className = 'rte-area'; ed.id = ta.id + '-rte'; ed.contentEditable = 'true';
    ed.setAttribute('role', 'textbox'); ed.setAttribute('aria-multiline', 'true'); ed.setAttribute('aria-labelledby', ta.id + '-label');
    if (ta.getAttribute('aria-describedby')) { ed.setAttribute('aria-describedby', ta.getAttribute('aria-describedby')); }
    if (ta.required) { ed.setAttribute('aria-required', 'true'); }
    ed.style.minHeight = Math.max(6, parseInt(ta.getAttribute('rows') || '8', 10)) * 1.5 + 'em';
    var v = ta.value; ed.innerHTML = v === '' ? '<p><br></p>' : clean(new DOMParser().parseFromString(looksLikeHtml(v) ? v : textToHtml(v), 'text/html').body, images.length > 0);
    var btns = [];
    function add(el) { el.tabIndex = btns.length ? -1 : 0; btns.push(el); bar.appendChild(el); }
    BUTTONS.forEach(function (b) {
      var el = document.createElement('button'); el.type = 'button'; el.className = 'rte-btn'; el.innerHTML = b[2];
      el.setAttribute('aria-label', b[1]); el.title = b[1] + (b[3] ? ' (' + b[3] + ')' : '');
      if (['bold', 'italic', 'underline', 'insertUnorderedList', 'insertOrderedList'].indexOf(b[0]) >= 0) { el.setAttribute('aria-pressed', 'false'); }
      el.setAttribute('data-cmd', b[0]); add(el);
    });
    function picker(label, opts, onPick) {
      var s = document.createElement('select'); s.className = 'rte-select'; s.setAttribute('aria-label', label);
      s.innerHTML = '<option value="">' + esc(label) + ' …</option>' + opts.map(function (o) { return '<option value="' + esc(o[0]) + '">' + esc(o[1]) + '</option>'; }).join('');
      s.addEventListener('change', function () { if (s.value) { ed.focus(); restore(); onPick(s.value); s.value = ''; sync(); } });
      add(s);
    }
    if (images.length) {
      picker('Bild einfügen', images.map(function (i) { return [i.url, i.name]; }), function (url) {
        var img = images.filter(function (i) { return i.url === url; })[0];
        document.execCommand('insertHTML', false, '<img src="' + esc(url) + '" alt="' + esc(img ? img.name : '') + '">');
      });
    }
    if (placeholders) {
      picker('Platzhalter', Object.keys(placeholders).map(function (k) { return [k, placeholders[k]]; }), function (k) {
        document.execCommand('insertText', false, '{{' + k + '}}');
      });
    }
    wrap.appendChild(bar); wrap.appendChild(ed);
    ta.parentNode.insertBefore(wrap, ta.nextSibling);
    ta.hidden = true; ta.required = false; ta.setAttribute('tabindex', '-1');
    // Beschriftung führt zum Editor
    var lbl = document.getElementById(ta.id + '-label');
    if (lbl) { lbl.addEventListener('click', function (ev) { ev.preventDefault(); ed.focus(); }); }
    try { document.execCommand('defaultParagraphSeparator', false, 'p'); } catch (e) { /* ältere Browser */ }

    var saved = null;
    function save() { var s = window.getSelection(); if (s.rangeCount && ed.contains(s.anchorNode)) { saved = s.getRangeAt(0).cloneRange(); } }
    function restore() { if (saved) { var s = window.getSelection(); s.removeAllRanges(); s.addRange(saved); } }
    function empty() { return ed.textContent.trim() === '' && !ed.querySelector('img'); }
    function sync() { ta.value = empty() ? '' : ed.innerHTML; state(); }
    function block(tag) { var cur = document.queryCommandValue('formatBlock').toLowerCase(); document.execCommand('formatBlock', false, cur === tag ? 'p' : tag); }
    function state() {
      btns.forEach(function (b) {
        var c = b.getAttribute('data-cmd');
        if (b.hasAttribute('aria-pressed')) { try { b.setAttribute('aria-pressed', document.queryCommandState(c) ? 'true' : 'false'); } catch (e) { /* ignorieren */ } }
      });
    }
    bar.addEventListener('mousedown', function (ev) { if (ev.target.closest('button')) { ev.preventDefault(); } });
    bar.addEventListener('click', function (ev) {
      var b = ev.target.closest('button[data-cmd]'); if (!b) { return; }
      var c = b.getAttribute('data-cmd');
      ed.focus(); restore();
      if (c === 'h3' || c === 'blockquote') { block(c); }
      else if (c === 'link') {
        var u = safeUrl(window.prompt('Adresse des Links (https://… oder mailto:…)', 'https://'));
        if (u) {
          if (window.getSelection().isCollapsed) { document.execCommand('insertHTML', false, '<a href="' + esc(u) + '">' + esc(u) + '</a>'); }
          else { document.execCommand('createLink', false, u); }
        }
      } else if (c === 'removeFormat') { document.execCommand('removeFormat'); document.execCommand('formatBlock', false, 'p'); }
      else { document.execCommand(c); }
      save(); sync();
    });
    // Werkzeugleiste: Pfeiltasten wechseln zwischen den Knöpfen (ein Tab-Stopp)
    bar.addEventListener('keydown', function (ev) {
      var i = btns.indexOf(document.activeElement); if (i < 0) { return; }
      var j = ev.key === 'ArrowRight' ? i + 1 : ev.key === 'ArrowLeft' ? i - 1 : ev.key === 'Home' ? 0 : ev.key === 'End' ? btns.length - 1 : null;
      if (j === null || (document.activeElement.tagName === 'SELECT' && (ev.key === 'Home' || ev.key === 'End'))) { return; }
      ev.preventDefault(); j = (j + btns.length) % btns.length;
      btns[i].tabIndex = -1; btns[j].tabIndex = 0; btns[j].focus();
    });
    ed.addEventListener('input', sync);
    ed.addEventListener('keyup', function () { save(); state(); });
    ed.addEventListener('mouseup', function () { save(); state(); });
    ed.addEventListener('blur', save);
    ed.addEventListener('paste', function (ev) {
      var cd = ev.clipboardData; if (!cd) { return; }
      ev.preventDefault();
      var h = cd.getData('text/html');
      var html = h ? clean(new DOMParser().parseFromString(h, 'text/html').body, images.length > 0) : textToHtml(cd.getData('text/plain'));
      document.execCommand('insertHTML', false, html);
      sync();
    });
    ed.addEventListener('drop', function (ev) { if (ev.dataTransfer && ev.dataTransfer.files.length) { ev.preventDefault(); } });
    // Textbaustein übernehmen (Ticketantworten)
    ta.rteInsert = function (text) {
      ed.focus();
      if (empty()) { ed.innerHTML = textToHtml(text); } else { ed.insertAdjacentHTML('beforeend', textToHtml(text)); }
      sync();
    };
    // Pflichtfeld: leere Nachricht nicht absenden
    ta.form.addEventListener('submit', function (ev) {
      sync();
      var err = document.getElementById(ta.id + '-err');
      if (err) { err.remove(); }
      if (ed.getAttribute('aria-required') === 'true' && empty()) {
        ev.preventDefault(); ev.stopImmediatePropagation();
        var p = document.createElement('p'); p.id = ta.id + '-err'; p.className = 'field-error'; p.textContent = 'Bitte einen Text eingeben.';
        wrap.parentNode.insertBefore(p, wrap.nextSibling);
        ed.setAttribute('aria-invalid', 'true'); ed.setAttribute('aria-errormessage', p.id); ed.focus();
      } else { ed.removeAttribute('aria-invalid'); }
    }, true);
    sync();
  });

  // Gewählte Anhänge anzeigen, Gesamtgröße vorab prüfen (maßgeblich bleibt die Prüfung am Server)
  document.querySelectorAll('input[type="file"][data-max-total]').forEach(function (inp) {
    var list = document.getElementById(inp.id + '-list');
    var max = parseInt(inp.getAttribute('data-max-total'), 10); var maxN = parseInt(inp.getAttribute('data-max-files') || '10', 10);
    function size(b) { return b >= 1e6 ? (b / 1e6).toFixed(1).replace('.', ',') + ' MB' : Math.max(1, Math.round(b / 1e3)) + ' KB'; }
    inp.addEventListener('change', function () {
      var total = 0; var items = [];
      Array.prototype.forEach.call(inp.files, function (f) { total += f.size; items.push('<li>' + esc(f.name) + ' · ' + size(f.size) + '</li>'); });
      var msg = total > max ? 'Die Anhänge sind zusammen zu groß (höchstens ' + size(max) + ').' : inp.files.length > maxN ? 'Höchstens ' + maxN + ' Anhänge je E-Mail.' : '';
      inp.setCustomValidity(msg);
      if (list) { list.innerHTML = items.join('') + (msg ? '<li class="field-error">' + esc(msg) + '</li>' : ''); }
    });
  });
  // Formulardesigner (E-042): mehrseitige Formulare seitenweise zeigen. Ohne JavaScript stehen alle Seiten untereinander.
  document.querySelectorAll('form[data-paged]').forEach(function (form) {
    var pages = Array.prototype.slice.call(form.querySelectorAll('.form-page'));
    if (pages.length < 2) { return; }
    var current = 0;
    var groupOk = function (page) {
      var ok = true;
      page.querySelectorAll('fieldset[data-required]').forEach(function (fs) {
        var boxes = fs.querySelectorAll('input[type="checkbox"]');
        if (!boxes.length) { return; }
        var any = Array.prototype.some.call(boxes, function (b) { return b.checked; });
        boxes[0].setCustomValidity(any ? '' : 'Bitte wählen Sie mindestens eine Antwort.');
        if (!any && ok) { boxes[0].reportValidity(); ok = false; }
      });
      return ok;
    };
    var valid = function (page) {
      var ctrls = page.querySelectorAll('input, select, textarea');
      for (var i = 0; i < ctrls.length; i++) {
        if (!ctrls[i].checkValidity()) { ctrls[i].reportValidity(); return false; }
      }
      return groupOk(page);
    };
    var show = function (n, focus) {
      current = n;
      pages.forEach(function (p, i) { p.hidden = i !== n; });
      if (focus) {
        var h = pages[n].querySelector('.form-progress');
        if (h) { h.setAttribute('tabindex', '-1'); h.focus(); }
      }
    };
    form.querySelectorAll('[data-page-next], [data-page-prev]').forEach(function (b) { b.hidden = false; });
    form.addEventListener('click', function (ev) {
      var b = ev.target.closest('[data-page-next], [data-page-prev]');
      if (!b) { return; }
      if (b.hasAttribute('data-page-next')) {
        if (valid(pages[current])) { show(current + 1, true); }
      } else {
        show(current - 1, true);
      }
    });
    form.addEventListener('submit', function (ev) {
      if (!groupOk(pages[current])) { ev.preventDefault(); ev.stopImmediatePropagation(); }
    }, true);
    form.addEventListener('change', function (ev) {
      var fs = ev.target.type === 'checkbox' ? ev.target.closest('fieldset[data-required]') : null;
      if (fs) { fs.querySelectorAll('input[type="checkbox"]').forEach(function (b) { b.setCustomValidity(''); }); }
    });
    show(0, false);
  });
})();
