/* Lou admin, the parent side of the inline page editor (views/edit.php); the preview side is editor.js. Needs admin.js and admin-media.js. */
(function () {
  'use strict';
  var L = window.LouAdmin, csrf = L.csrf, self = L.self, t = L.t, copyText = L.copyText, parseRatio = L.parseRatio;

  var editor = document.querySelector('.editor');
  if (!editor) return;
  var frame = document.getElementById('preview');
  var status = document.getElementById('status');
  var state = { page: editor.dataset.page, lang: editor.dataset.lang };

  function post(route, data) {
    var fd = data instanceof FormData ? data : new FormData();
    if (!(data instanceof FormData)) Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
    fd.append('page', state.page);
    fd.append('lang', state.lang);
    return fetch(self + '?r=' + route, {
      method: 'POST', body: fd, credentials: 'same-origin',
      headers: { 'Accept': 'application/json', 'X-Lou-CSRF': csrf }
    }).then(function (r) { return r.json().catch(function () { return { ok: false, message: t('Server error ({status})', { status: r.status }) }; }); });
  }

  // The top bar says in a few words where things stand; anything longer, and every error, goes in the notice over the page.
  var notice = document.getElementById('notice'), noticeText = document.getElementById('notice-text');
  var changes = parseInt(editor.dataset.changes, 10) || 0;
  function setStatus(kind, text) { status.dataset.state = kind; status.textContent = text; status.title = text; }
  function settled() { setStatus(changes > 0 ? 'saved' : 'none', changes > 0 ? t('Saved in your draft') : t('No changes yet')); }
  function note(text, error) {
    noticeText.textContent = text;
    notice.classList.toggle('is-error', !!error);
    notice.hidden = !text;
  }
  document.getElementById('notice-close').addEventListener('click', function () { notice.hidden = true; });
  function say(text, error) {
    if (error) { setStatus('error', t('Not saved')); note(text, true); return; }
    note('');
    setStatus('busy', text);
  }
  function setChanges(n) {
    if (typeof n !== 'number') return;
    changes = n;
    var review = document.getElementById('review');
    review.querySelector('.label-long').textContent = !n ? t('Review') : n === 1 ? t('Review {n} change', { n: n }) : t('Review {n} changes', { n: n });
    review.querySelector('.ed-count').textContent = String(n);
    review.querySelector('.ed-count').hidden = !n;
    review.classList.toggle('btn-primary', n > 0);
  }

  // the sidebar's two tabs; the one in use is kept while this browser tab is open
  var tabs = [document.getElementById('tab-selected'), document.getElementById('tab-page')];
  function showTab(tab, remember) {
    tabs.forEach(function (b) {
      var on = b === tab;
      b.setAttribute('aria-selected', on ? 'true' : 'false');
      b.tabIndex = on ? 0 : -1;
      document.getElementById(b.getAttribute('aria-controls')).hidden = !on;
    });
    if (remember) keep('tab', tab.id);
  }
  function keep(key, value) { try { sessionStorage.setItem('lou.editor.' + key, value); } catch (e) { /* storage blocked */ } }
  function kept(key) { try { return sessionStorage.getItem('lou.editor.' + key) || ''; } catch (e) { return ''; } }
  tabs.forEach(function (b, i) {
    b.addEventListener('click', function () { showTab(b, true); });
    b.addEventListener('keydown', function (e) {
      if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
      e.preventDefault();
      showTab(tabs[1 - i], true);
      tabs[1 - i].focus();
    });
  });
  if (kept('tab') === 'tab-page') showTab(tabs[1]);

  // how wide the page is shown: a computer (all the room there is) or a phone
  var canvas = document.getElementById('canvas'), widths = editor.querySelectorAll('[data-width]');
  function setWidth(w) {
    canvas.classList.toggle('is-phone', w === 'phone');
    widths.forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.width === w ? 'true' : 'false'); });
  }
  widths.forEach(function (b) { b.addEventListener('click', function () { setWidth(b.dataset.width); keep('width', b.dataset.width); }); });
  if (kept('width') === 'phone') setWidth('phone');

  // Phones: ☰ in the top bar opens the sidebar over the page (admin.css), and closes it again.
  var panel = editor.querySelector('.panel'), panelToggle = document.getElementById('panel-toggle');
  if (panelToggle) panelToggle.addEventListener('click', function () {
    sheet(!panel.classList.contains('sheet-open'));
  });
  function sheet(open) {
    panel.classList.toggle('sheet-open', open);
    panelToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open) panel.scrollTop = 0;
  }

  // undo / redo (server side, per page; see EditHistory.php)
  var undoBtn = document.getElementById('undo');
  var redoBtn = document.getElementById('redo');
  function setHistory(h) {
    if (!h) return;
    [[undoBtn, h.undo, t('Undo: {label}'), t('Nothing to undo')], [redoBtn, h.redo, t('Redo: {label}'), t('Nothing to redo')]].forEach(function (b) {
      b[0].disabled = !b[1];
      b[0].title = b[1] ? b[2].replace('{label}', b[1]) : b[3];
    });
  }
  setHistory({ undo: undoBtn.dataset.label || null, redo: redoBtn.dataset.label || null });
  function undoRedo(which) {
    var btn = which === 'undo' ? undoBtn : redoBtn;
    if (btn.disabled) return;
    btn.disabled = true;
    say(which === 'undo' ? t('Undoing…') : t('Redoing…'));
    post(which, {}).then(function (res) {
      if (res.ok) {
        done(res);
        var label = res.done.label + (res.done.lang !== state.lang ? ' (' + res.done.lang.toUpperCase() + ')' : '');
        setStatus('saved', which === 'undo' ? t('Undone: {label}.', { label: label }) : t('Redone: {label}.', { label: label }));
      } else {
        say(res.message || t('Failed'), true);
        refreshHistory();
      }
    });
  }
  undoBtn.addEventListener('click', function () { undoRedo('undo'); });
  redoBtn.addEventListener('click', function () { undoRedo('redo'); });
  function shortcut(e) {
    if (!(e.ctrlKey || e.metaKey) || e.altKey) return null;
    var k = e.key.toLowerCase();
    if (k === 'z') return e.shiftKey ? 'redo' : 'undo';
    if (k === 'y' && !e.shiftKey) return 'redo';
    return null;
  }
  document.addEventListener('keydown', function (e) {
    var el = e.target;
    if (el && (el.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName))) return; // let fields undo their own typing
    var which = shortcut(e);
    if (which) { e.preventDefault(); undoRedo(which); }
  });

  // text being typed is kept in localStorage by editor.js until the server has it
  function unsavedKey(field) { return 'lou:unsaved:' + state.page + ':' + state.lang + ':' + field; }
  function forget(field) { try { localStorage.removeItem(unsavedKey(field)); } catch (e) { /* storage blocked */ } }

  function reloadPreview(path, flash) {
    var win = frame.contentWindow;
    var y = win ? win.scrollY : 0;
    var url = new URL(frame.src, location.href);
    if (path) {
      var prefix = url.pathname.match(/^\/[a-z0-9_-]+\/p\/[a-f0-9]{32}/)[0];
      url.pathname = prefix + path;
    } else if (win) {
      url = new URL(win.location.href);
    }
    url.searchParams.set('_', Date.now());
    frame.addEventListener('load', function once() {
      frame.removeEventListener('load', once);
      try { frame.contentWindow.scrollTo(0, y); } catch (e) { /* ignore */ }
      if (flash) frame.contentWindow.postMessage({ lou: 'flash', item: flash }, location.origin);
    });
    frame.src = url.toString();
  }

  function done(res, path, flash) {
    if (res.ok) {
      setChanges(res.changes);
      settled();
      setHistory(res.history);
      if (leaving) { location.href = leaving; return; }
      reloadPreview(path, flash);
    } else {
      leaving = '';
      say(res.message || t('Saving failed'), true);
      reloadPreview();
    }
  }

  // page settings
  var metaForm = document.getElementById('meta-form');
  metaForm.addEventListener('submit', function (e) {
    e.preventDefault();
    say(t('Saving…'));
    post('meta', new FormData(metaForm)).then(function (res) { done(res, res.path); });
  });

  function refreshHistory() { loadMeta(); }

  function loadMeta() {
    var tab = L.presence ? '&tab=' + encodeURIComponent(L.presence.tab) : '';
    fetch(self + '?r=meta&page=' + encodeURIComponent(state.page) + '&lang=' + encodeURIComponent(state.lang) + tab, {
      headers: { Accept: 'application/json' }, credentials: 'same-origin'
    }).then(function (r) { return r.json(); }).then(function (m) {
      if (!m.ok) return;
      ['title', 'description', 'menu_label', 'slug'].forEach(function (k) {
        if (metaForm.elements[k]) metaForm.elements[k].value = m[k] || '';
      });
      if (metaForm.elements.slug) metaForm.elements.slug.closest('label').hidden = m.special || !m.can_slug;
      if (metaForm.elements.in_menu) {
        metaForm.elements.in_menu.checked = !!m.in_menu;
        metaForm.elements.in_menu.closest('label').hidden = !m.menuable;
        metaForm.elements.in_menu_sent.value = m.menuable ? '1' : '';
      }
      if (m.seo) {
        seo = m.seo;
        metaForm.elements.seo_title.value = seo.seo_title || '';
        noindexBox.checked = !!seo.noindex;
        if (metaForm.elements.nosearch) {
          document.querySelector('#seo-box input[type=checkbox][name=nosearch]').checked = !!seo.nosearch;
        }
        renderSeo();
      }
      setHistory(m.history);
      setChanges(m.changes);
      document.getElementById('page-name').textContent = m.menu_label || m.title || state.page;
      if (L.presence) L.presence.show(m.presence);
      document.title = t('Edit: {title}', { title: m.title }) + ' · Lou';
    });
  }

  // search engines box: result and share card previews, updated while typing
  var seo = JSON.parse(editor.dataset.seo || '{}');
  var noindexBox = document.querySelector('#seo-box input[type=checkbox][name=noindex]');
  function setText(id, text) { document.getElementById(id).textContent = text; }
  function cut(text, max) { return text.length > max ? text.slice(0, max - 1).trim() + '…' : text; }
  function renderSeo() {
    var f = metaForm.elements;
    var title = f.title.value.trim(), own = f.seo_title.value.trim(), desc = f.description.value.trim();
    var site = seo.site_name || '', pattern = seo.pattern || '';
    var full = own || (pattern && site && pattern.indexOf('{page}') >= 0 && title.toLowerCase().indexOf(site.toLowerCase()) < 0
      ? pattern.replace('{page}', title).replace('{site}', site).trim() : title);
    var hidden = noindexBox.checked;
    setText('serp-url', seo.url || '');
    setText('serp-title', cut(full, 70));
    setText('serp-desc', cut(desc, 160));
    document.querySelector('#seo-box .serp').classList.toggle('serp-hidden', hidden);
    setText('serp-note', hidden ? t('This page is hidden from search engines.')
      : t('Title: {t}/60 characters. Description: {d}/160 characters.', { t: (own || title).length, d: desc.length }));
    var host = '';
    try { host = new URL(seo.url).host; } catch (e) { /* no site address yet */ }
    setText('share-domain', host);
    setText('share-title', own || title);
    setText('share-desc', cut(desc, 110));
    var img = document.getElementById('share-img');
    img.hidden = !seo.image;
    if (seo.image) img.src = (seo.image.charAt(0) === '/' ? editor.dataset.assets : '') + seo.image;
    var from = { page: t('set on this page'), content: t('first image of the page'), site: t('site default') };
    setText('seo-canonical', seo.url || '');
    setText('seo-robots', hidden ? 'noindex' : 'index, follow');
    setText('seo-image', seo.image ? seo.image + ' (' + (from[seo.image_from] || '') + ')' : t('none'));
    setText('seo-structured', (!hidden && seo.structured) || t('none'));
  }
  ['title', 'description', 'seo_title'].forEach(function (k) { metaForm.elements[k].addEventListener('input', renderSeo); });
  noindexBox.addEventListener('change', renderSeo);
  renderSeo();

  // image dialog
  var dialog = document.getElementById('image-dialog');
  var imageForm = document.getElementById('image-form');
  var imageField = null;
  document.getElementById('image-cancel').addEventListener('click', function () { dialog.close(); });
  imageForm.addEventListener('submit', function (e) {
    e.preventDefault();
    var fd = new FormData(imageForm);
    fd.append('field', imageField);
    dialog.close();
    say(t('Uploading…'));
    post('image', fd).then(function (res) { done(res); imageForm.reset(); imageForm.elements.media.value = ''; });
  });

  // A text picked on the page opens here: rich text in the same editor as the entry forms (rich.js), plain text in a box.
  // Each change is shown on the page right away (text-live), and plain text typed on the page shows up here (text-typed).
  // The preview saves it (and keeps the unsaved-text backup) when Done or a click outside closes it.
  var textBox = document.getElementById('text-box'), textHost = document.getElementById('text-box-editor');
  var text = null, linkPagesPromise = null;
  function linkPages() {
    if (!linkPagesPromise) {
      linkPagesPromise = fetch(self + '?r=link-pages&lang=' + encodeURIComponent(state.lang), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (d) { if (!d.ok) throw new Error(d.message || ''); return d.pages; });
      linkPagesPromise.catch(function () { linkPagesPromise = null; });
    }
    return linkPagesPromise;
  }
  function toFrame(msg) { if (frame.contentWindow) frame.contentWindow.postMessage(msg, location.origin); }
  // With the keyboard the text was picked from the "On this page" list, and the focus is in the box that goes away:
  // it goes back to that line of the list, or the next Tab would start from the top of the page.
  function closeText(another) {
    if (!text) return;
    var back = !another && textBox.contains(document.activeElement) ? text.field : null;
    if (text.rich) text.rich.destroy();
    text = null;
    textHost.textContent = '';
    textBox.hidden = true;
    textBox.classList.remove('is-rich');
    panel.classList.remove('text-open');
    document.getElementById('nothing-selected').hidden = false;
    markField(null);
    if (status.dataset.state === 'dirty') settled();
    if (back !== null) {
      fieldBox.querySelectorAll('button').forEach(function (b) { if (b.dataset.field === back) b.focus(); });
    }
  }
  function dirty() { if (status.dataset.state !== 'dirty') { note(''); setStatus('dirty', t('Not saved yet')); } }
  function openText(m) {
    closeText(true);
    if (m.type === 'text') openPlain(m); else openRich(m);
    showTab(tabs[0]);
    sheet(false);
    textBox.hidden = false;
    document.getElementById('nothing-selected').hidden = true;
    setText('text-box-title', m.type !== 'text' ? t('Text with formatting') : m.heading ? t('Heading') : t('Text'));
    setText('text-box-hint', (m.site ? t('This text is on every page.') + ' ' : '')
      + (m.type === 'text' ? t('Type on the page or here. Enter saves, Esc cancels.') : t('The page shows your changes as you type. Esc cancels.')));
    markField(m.field);
    offerOriginal(m);
    if (panel.scrollTop) panel.scrollTop = 0;
    if (m.type === 'text') { if (m.focus) { text.box.focus(); text.box.select(); } }
    else text.focus();
  }

  // "Undo changes to this": back to what this text was before the draft
  var originalBtn = document.getElementById('text-original');
  function offerOriginal(m) {
    originalBtn.hidden = true;
    var mine = text;
    fetch(self + '?r=field-original&page=' + encodeURIComponent(state.page) + '&lang=' + encodeURIComponent(state.lang) + '&field=' + encodeURIComponent(m.field), {
      headers: { Accept: 'application/json' }, credentials: 'same-origin'
    }).then(function (r) { return r.json(); }).then(function (d) {
      if (text !== mine || !d.ok || typeof d.original !== 'string') return;
      text.original = d.original;
      originalBtn.hidden = false;
    }).catch(function () { /* the button just isn't offered */ });
  }
  originalBtn.addEventListener('click', function () {
    if (!text) return;
    var field = text.field, value = text.original, type = text.rich ? 'html' : 'text';
    toFrame({ lou: 'text-cancel', field: field });
    saveField(field, type, value);
  });
  function saveField(field, type, value) {
    say(t('Saving…'));
    post('save', { field: field, type: type, value: value }).then(function (res) {
      if (res.ok) forget(field);
      done(res);
    });
  }

  function openPlain(m) {
    var box = document.createElement('textarea'), count = document.getElementById('text-box-count');
    box.className = 'text-plain';
    box.rows = 3;
    box.value = m.value || '';
    box.setAttribute('aria-labelledby', 'text-box-title');
    box.setAttribute('aria-describedby', 'text-box-hint');
    function counted() {
      var n = { n: box.value.trim().length };
      count.textContent = m.heading ? t('{n} characters. Headings read best under 60.', n) : t('{n} characters', n);
    }
    count.hidden = false;
    counted();
    box.addEventListener('input', function () {
      dirty();
      counted();
      toFrame({ lou: 'text-live', field: m.field, value: box.value.replace(/\s+/g, ' ') });
    });
    box.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') { e.preventDefault(); toFrame({ lou: 'text-cancel', field: m.field }); }
      else if (e.key === 'Enter') { e.preventDefault(); toFrame({ lou: 'text-done', field: m.field }); }
    });
    textHost.appendChild(box);
    text = { field: m.field, box: box, counted: counted };
  }

  function openRich(m) {
    document.getElementById('text-box-count').hidden = true;
    textBox.classList.add('is-rich');
    panel.classList.add('text-open');
    var wrap = document.createElement('div');
    wrap.className = 'rich-box';
    var box = document.createElement('div');
    box.className = 'rich-edit';
    box.contentEditable = 'true';
    box.setAttribute('role', 'textbox');
    box.setAttribute('aria-multiline', m.block ? 'true' : 'false');
    box.setAttribute('aria-labelledby', 'text-box-title');
    box.innerHTML = m.html || '';
    var field = m.field;
    var live = function () { if (text) { dirty(); toFrame({ lou: 'text-live', field: field, html: text.rich.value() }); } };
    var rich = window.LouRich.attach(box, { t: t, block: !!m.block, pages: linkPages, buttonClass: 'btn btn-small', onChange: live });
    rich.toolbar.classList.add('rich-bar');
    box.addEventListener('input', live);
    box.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !rich.dialogOpen()) { e.preventDefault(); toFrame({ lou: 'text-cancel', field: field }); }
      else if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); live(); toFrame({ lou: 'text-done', field: field }); }
    });
    wrap.appendChild(rich.toolbar);
    wrap.appendChild(box);
    textHost.appendChild(wrap);
    text = { field: field, rich: rich, focus: function () {
      box.focus();
      var range = document.createRange(); // the cursor at the end of the text
      range.selectNodeContents(box);
      range.collapse(false);
      var sel = window.getSelection();
      sel.removeAllRanges();
      sel.addRange(range);
    } };
  }
  document.getElementById('text-done').addEventListener('click', function () {
    finishText();
  });
  document.getElementById('text-cancel').addEventListener('click', function () {
    if (text) toFrame({ lou: 'text-cancel', field: text.field });
  });

  function finishText() {
    if (!text) return;
    if (text.rich) toFrame({ lou: 'text-live', field: text.field, html: text.rich.value() });
    toFrame({ lou: 'text-done', field: text.field });
  }

  // Leaving by a link of this page while a text is open: it is saved first.
  var leaving = '', saving = false;
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('.editor a[href]');
    if (!a || !text || a.closest('.rich-edit') || a.target === '_blank' || e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
    e.preventDefault();
    leaving = a.href;
    saving = false;
    finishText();
  });

  // everything that can be edited on the page, to pick from the sidebar (the preview sends the list: page fields, then shared ones)
  var fieldBox = document.getElementById('field-list');
  var fieldIcons = { image: 'M4 5h16v14H4zM4 16l5-5 4 4 3-3 4 4M15 9h.01', text: 'M5 6h14M12 6v13M9 19h6' };
  function icon(d) {
    var ns = 'http://www.w3.org/2000/svg', svg = document.createElementNS(ns, 'svg'), path = document.createElementNS(ns, 'path');
    svg.setAttribute('class', 'ico');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('aria-hidden', 'true');
    path.setAttribute('d', d);
    svg.appendChild(path);
    return svg;
  }
  function listFields(fields) {
    // the list is drawn again after every save: the line that had the focus keeps it
    var held = fieldBox.contains(document.activeElement) ? document.activeElement.dataset.field : null;
    fieldBox.textContent = '';
    [[t('On this page'), false], [t('On every page'), true]].forEach(function (g) {
      var own = fields.filter(function (f) { return !!f.site === g[1]; });
      if (!own.length) return;
      var h = document.createElement('h2'), ul = document.createElement('ul');
      h.textContent = g[0];
      own.forEach(function (f) {
        var li = document.createElement('li'), b = document.createElement('button'), label = document.createElement('span');
        b.type = 'button';
        b.dataset.field = f.field;
        label.textContent = f.text || (f.type === 'image' ? t('Picture') : t('Empty text'));
        b.appendChild(icon(f.type === 'image' ? fieldIcons.image : fieldIcons.text));
        b.appendChild(label);
        b.addEventListener('click', function () { sheet(false); toFrame({ lou: 'select', field: f.field }); });
        li.appendChild(b);
        ul.appendChild(li);
      });
      fieldBox.appendChild(h);
      fieldBox.appendChild(ul);
    });
    if (held != null) fieldBox.querySelectorAll('button').forEach(function (b) { if (b.dataset.field === held) b.focus(); });
    if (!fields.length) {
      var p = document.createElement('p');
      p.className = 'muted';
      p.textContent = t('Nothing on this page can be edited here.');
      fieldBox.appendChild(p);
    }
  }
  function markField(field) {
    fieldBox.querySelectorAll('button').forEach(function (b) {
      if (b.dataset.field === field) b.setAttribute('aria-current', 'true'); else b.removeAttribute('aria-current');
    });
  }

  // the page switcher: every page and entry with a page, loaded when it is first opened
  var switcher = document.getElementById('page-switch'), pageList = document.getElementById('page-list'), pageFilter = document.getElementById('page-filter');
  switcher.addEventListener('toggle', function () {
    if (!switcher.open || pageList.dataset.loaded) return;
    pageList.textContent = t('Loading…');
    linkPages().then(function (pages) {
      pageList.dataset.loaded = '1';
      pageList.textContent = '';
      var group = null;
      pages.forEach(function (p) {
        if (p.group && p.group !== group) {
          var h = document.createElement('p');
          h.className = 'ed-group-name';
          h.textContent = p.group;
          pageList.appendChild(h);
        }
        group = p.group;
        var a = document.createElement('a'), path = document.createElement('small');
        a.href = self + '?r=edit&page=' + encodeURIComponent(p.id) + '&lang=' + encodeURIComponent(state.lang);
        a.textContent = p.title;
        path.textContent = p.path;
        a.appendChild(path);
        if (p.id === state.page) a.setAttribute('aria-current', 'page');
        pageList.appendChild(a);
      });
      var none = document.createElement('p');
      none.className = 'muted';
      none.id = 'page-none';
      none.hidden = true;
      none.textContent = t('No page matches.');
      pageList.appendChild(none);
      pageFilter.hidden = pages.length < 8;
      if (!pageFilter.hidden) pageFilter.focus();
    }).catch(function () { pageList.textContent = t('Failed'); });
  });
  pageFilter.addEventListener('input', function () {
    var q = pageFilter.value.trim().toLowerCase(), any = false;
    pageList.querySelectorAll('a').forEach(function (a) {
      a.hidden = q !== '' && a.textContent.toLowerCase().indexOf(q) < 0;
      any = any || !a.hidden;
    });
    pageList.querySelectorAll('.ed-group-name').forEach(function (h) { h.hidden = q !== ''; });
    document.getElementById('page-none').hidden = any;
  });

  // a click on the page closes an open menu of the top bar, as a click elsewhere in the admin does
  window.addEventListener('blur', function () {
    if (document.activeElement === frame) editor.querySelectorAll('details[data-popup][open]').forEach(function (d) { d.open = false; });
  });

  // messages from the preview (editor.js)
  var seen = false;
  window.addEventListener('message', function (e) {
    if (e.origin !== location.origin || e.source !== frame.contentWindow || !e.data || !e.data.lou) return;
    var m = e.data;
    if (m.lou === 'text-open') {
      openText(m);
    } else if (m.lou === 'text-close') {
      closeText();
      // nothing to save after all: go where the link leads
      if (leaving) setTimeout(function () { if (leaving && !saving) location.href = leaving; }, 200);
    } else if (m.lou === 'text-typed') {
      if (text && text.box && text.field === m.field) { text.box.value = m.value; text.counted(); dirty(); }
    } else if (m.lou === 'page') {
      closeText(); // a new page load: nothing is open in it
      if (seen && (m.page !== state.page || m.lang !== state.lang)) {
        // a link on the page led to another one: open that page's own editor, with its settings and history
        location.href = self + '?r=edit&page=' + encodeURIComponent(m.page) + '&lang=' + encodeURIComponent(m.lang);
        return;
      }
      seen = true;
      listFields(m.fields || []);
    } else if (m.lou === 'save') {
      saving = true;
      saveField(m.field, m.type, m.value);
    } else if (m.lou === 'item') {
      say(m.action === 'delete' ? t('Deleting…') : m.action === 'duplicate' ? t('Duplicating…') : t('Moving…'));
      post('item', { item: m.item, action: m.action }).then(function (res) {
        done(res, null, res.ok && res.action !== 'delete' ? res.item : null);
        if (res.ok) {
          var what = { duplicate: t('Duplicated.'), delete: t('Deleted.'), up: t('Moved.'), down: t('Moved.') }[res.action];
          setStatus('saved', what);
          if (res.skipped.length) note(what + ' ' + t('Not changed in {langs}, because that list is different there.', { langs: res.skipped.join(', ').toUpperCase() }));
        }
      });
    } else if (m.lou === 'key') {
      undoRedo(m.action);
    } else if (m.lou === 'image') {
      imageField = m.field;
      imageForm.reset(); // a file chosen for another picture and then cancelled
      document.getElementById('image-site-note').hidden = !m.site;
      document.getElementById('image-current').src = m.src || '';
      imageForm.elements.alt.value = m.alt || '';
      imageForm.elements.media.value = '';
      document.getElementById('image-picked').textContent = '';
      // what the preview measured: the shape of the spot, so the dialog can say what fits and offer a crop
      var content = m.content || '';
      if (!content && m.src) {
        // a template that marks its own <img>: take the address from /assets/ on, without the ?v= hash
        var at = m.src.indexOf('/assets/');
        content = at >= 0 ? m.src.slice(at).split('?')[0].split('#')[0] : '';
      }
      if (imageForm.imageSlot) {
        imageForm.imageSlot.set({
          ratio: parseRatio(m.ratio), boxW: m.box ? m.box[0] : 0, boxH: m.box ? m.box[1] : 0, fit: m.fit || '',
          curW: m.natural ? m.natural[0] : 0, curH: m.natural ? m.natural[1] : 0,
          curSrc: /^\/assets\/[^?#]+\.(jpe?g|png|webp|gif)$/i.test(content) ? content : '', curUrl: m.src || ''
        });
      }
      dialog.showModal();
    }
  });

  // shareable preview links (live: the viewer reloads by itself as you save)
  function share(live) {
    var path = '/';
    try {
      path = new URL(frame.contentWindow.location.href).pathname.replace(/^\/[a-z0-9_-]+\/p\/[a-f0-9]{32}/, '') || '/';
    } catch (e) { /* ignore */ }
    var box = document.getElementById('share-result');
    var field = document.getElementById('share-url');
    var note = document.getElementById('share-note');
    note.textContent = t('Creating the link…');
    post('share', live ? { live: '1', path: path } : { days: 7 }).then(function (res) {
      if (res.ok) {
        field.value = res.url;
        box.hidden = false;
        var valid = res.live ? t('Live viewer link, valid for a day') : t('Preview link, valid for {days} days', { days: res.days });
        note.textContent = valid + '.';
        copyText(res.url).then(function () { note.textContent = t('{text}, copied to the clipboard.', { text: valid }); }, function () {});
      } else {
        note.textContent = res.message || t('Failed');
      }
    });
  }
  if (document.getElementById('share-box')) {   // not in Lou Desktop
    document.getElementById('share').addEventListener('click', function () { share(false); });
    document.getElementById('share-live').addEventListener('click', function () { share(true); });
  }
})();
