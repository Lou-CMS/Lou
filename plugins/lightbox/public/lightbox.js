/* Opens pictures full screen in a <dialog>: links marked data-lightbox, and every picture inside data-lightbox-gallery.
   Like a phone's gallery: the pictures sit side by side on a strip (previous, current, next). A drag moves the strip, so
   the next picture comes in beside the current one, and letting go slides it the rest of the way, or back. Buttons and
   arrow keys slide too, or switch at once when the slide option is off; Esc or a click beside the picture closes it.
   Without this script the links simply open the picture. */
(() => {
  'use strict';
  const script = document.currentScript;
  const holder = document.querySelector('[data-lightbox-options]');
  if (!holder || !script || typeof HTMLDialogElement !== 'function') return;
  const opt = JSON.parse(holder.dataset.lightboxOptions);

  // every picture that opens, in page order, in series by group name
  const series = new Map();
  document.querySelectorAll('a[data-lightbox], [data-lightbox-gallery] img').forEach((el) => {
    const link = el.matches('a');
    if (!link && el.closest('a, button')) return;
    const img = link ? el.querySelector('img') : el;
    const group = link ? el.dataset.lightbox : el.closest('[data-lightbox-gallery]').dataset.lightboxGallery;
    if (!series.has(group)) series.set(group, []);
    const items = series.get(group);
    const at = items.length;
    items.push({ el, img, src: link ? el.href : img.getAttribute('src') });
    if (link) {
      el.addEventListener('click', (e) => {
        if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return; // new tab etc. stays the browser's
        e.preventDefault();
        open(items, at);
      });
      return;
    }
    el.classList.add('lightbox-zoom');
    el.tabIndex = 0;
    el.setAttribute('role', 'button');
    if (!el.alt.trim()) el.setAttribute('aria-label', opt.text.open);
    el.addEventListener('click', () => open(items, at));
    el.addEventListener('keydown', (e) => {
      if (e.key !== 'Enter' && e.key !== ' ') return;
      e.preventDefault();
      open(items, at);
    });
  });
  if (!series.size) return;

  // The styles, first in <head> so the site's own come after them. The viewer opens once they are there.
  const css = document.createElement('link');
  css.rel = 'stylesheet';
  css.href = script.src.replace(/\.js(?=$|\?)/, '.css');
  const styled = new Promise((done) => { css.onload = css.onerror = done; });
  document.head.prepend(css);

  const make = (tag, cls) => { const el = document.createElement(tag); el.className = cls; return el; };
  const button = (name, label, path) => {
    const b = make('button', `lightbox__btn lightbox__${name}`);
    b.type = 'button';
    b.title = label;
    b.setAttribute('aria-label', label);
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('aria-hidden', 'true');
    const p = document.createElementNS('http://www.w3.org/2000/svg', 'path');
    p.setAttribute('d', path);
    svg.append(p);
    b.append(svg);
    return b;
  };
  const dialog = make('dialog', `lightbox lightbox--${opt.background}${opt.captions ? ' lightbox--captions' : ''}`);
  dialog.setAttribute('aria-label', opt.text.label);
  const track = make('div', 'lightbox__track');
  // previous, current, next; a slide moves the outer one round to the other end, so no picture loads again
  const slides = [0, 1, 2].map(() => { const im = make('img', 'lightbox__img'); im.draggable = false; return im; });
  track.append(...slides);
  const close = button('close', opt.text.close, 'M6 6l12 12M18 6L6 18');
  const prev = button('prev', opt.text.prev, 'M15 5l-7 7 7 7');
  const next = button('next', opt.text.next, 'M9 5l7 7-7 7');
  const count = make('p', 'lightbox__count');
  const caption = make('p', 'lightbox__caption');
  dialog.append(close, track, prev, next, count, caption);
  document.body.append(dialog);

  let items = [];
  let at = 0;
  const many = () => items.length > 1;
  // the picture n places from the current one, or null past the ends when the series doesn't start again
  const near = (n) => {
    const i = at + n;
    if (i >= 0 && i < items.length) return i;
    return opt.loop && many() ? (i + items.length) % items.length : null;
  };
  const load = (el, i) => {
    const item = i === null ? null : items[i];
    // the page's smaller copies too, so a phone doesn't fetch the full size
    const set = item && item.img ? item.img.getAttribute('srcset') : null;
    if (set) { el.sizes = '100vw'; el.srcset = set; } else { el.removeAttribute('srcset'); el.removeAttribute('sizes'); }
    if (!item) el.removeAttribute('src');
    else if (el.getAttribute('src') !== item.src) el.src = item.src;
    el.alt = item && item.img ? item.img.alt : '';
  };
  const label = () => {
    slides.forEach((s, n) => {   // only the picture on screen is for screen readers
      if (n === 1) s.removeAttribute('aria-hidden'); else s.setAttribute('aria-hidden', 'true');
      s.hidden = !many() && n !== 1;
    });
    track.classList.toggle('is-single', !many());
    count.textContent = `${at + 1} / ${items.length}`;
    count.hidden = !opt.counter || !many();
    caption.textContent = slides[1].alt;
    caption.hidden = !opt.captions;
    prev.hidden = next.hidden = !many();
    prev.disabled = near(-1) === null;
    next.disabled = near(1) === null;
  };
  const turn = (dir) => {
    at = near(dir);
    if (dir > 0) { const s = slides.shift(); slides.push(s); track.append(s); load(s, near(1)); }
    else { const s = slides.pop(); slides.unshift(s); track.prepend(s); load(s, near(-1)); }
    label();
  };

  // The strip: one picture's width plus the gap between pictures (CSS), and where it rests.
  const step = () => (many() ? slides[2].getBoundingClientRect().left - slides[1].getBoundingClientRect().left : 0);
  const place = (px, animate) => {
    const x = px - step();
    track.classList.toggle('is-moving', animate);
    track.style.transform = `translateX(${x}px)`;
  };
  let finish = null;   // ends the slide that is running
  const slide = (dir, instant = false) => {   // dir: 1 next, -1 previous
    if (finish || !many()) return;
    if (instant) {   // the buttons and keys with the slide option off: no movement, the next picture is just there
      if (near(dir) !== null) { turn(dir); place(0, false); }
      return;
    }
    if (near(dir) === null) { place(0, true); return; }
    const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
    finish = () => {
      track.removeEventListener('transitionend', finish);
      clearTimeout(timer);
      finish = null;
      turn(dir);
      place(0, false);
    };
    const timer = setTimeout(finish, calm ? 0 : 450);   // also in case transitionend never comes (hidden tab)
    track.addEventListener('transitionend', finish);
    place(-dir * step(), true);
  };

  const open = async (list, i) => {
    await styled;
    if (dialog.open) return;
    items = list;
    at = i;
    [-1, 0, 1].forEach((n) => load(slides[n + 1], n === 0 || many() ? near(n) : null));
    label();
    document.documentElement.classList.add('lightbox-open');
    dialog.showModal();
    place(0, false);
  };
  dialog.addEventListener('close', () => {
    if (finish) finish();
    drag = null;
    track.classList.remove('is-dragging');
    document.documentElement.classList.remove('lightbox-open');
    slides.forEach((s) => load(s, null));
    items[at].el.focus();
  });
  window.addEventListener('resize', () => { if (dialog.open && !finish && !drag) place(0, false); });
  close.addEventListener('click', () => dialog.close());
  const tap = opt.slide === false;   // older pages have no slide option: they slide
  prev.addEventListener('click', () => slide(-1, tap));
  next.addEventListener('click', () => slide(1, tap));
  dialog.addEventListener('keydown', (e) => {
    if (e.altKey || e.ctrlKey || e.metaKey || (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight')) return;
    e.preventDefault();
    slide(e.key === 'ArrowLeft' ? -1 : 1, tap);
  });

  // pinched in, one finger moves around the picture instead of turning to the next one
  const zoomed = () => !!window.visualViewport && window.visualViewport.scale > 1.01;
  if (window.visualViewport) window.visualViewport.addEventListener('resize', () => dialog.classList.toggle('is-zoomed', zoomed()));

  // A click on the empty space around the picture closes it. The <img> fills the screen (object-fit: contain),
  // so work out where the picture itself is drawn inside it.
  const onPicture = (e) => {
    const img = slides[1];
    const r = img.getBoundingClientRect();
    if (!img.naturalWidth || !img.naturalHeight) return false;
    const scale = Math.min(r.width / img.naturalWidth, r.height / img.naturalHeight);
    const w = img.naturalWidth * scale, h = img.naturalHeight * scale;
    const x = r.left + (r.width - w) / 2, y = r.top + (r.height - h) / 2;
    return e.clientX >= x && e.clientX <= x + w && e.clientY >= y && e.clientY <= y + h;
  };
  let dragged = false;   // a drag is not a click
  dialog.addEventListener('click', (e) => {
    if (dragged || finish || e.target.closest('button, .lightbox__caption')) return;
    if (!onPicture(e)) dialog.close();
  });

  // Swipe with a finger or drag with the mouse. Past a quarter of the screen, or with a quick flick, the strip
  // slides on to the next picture; otherwise it slides back.
  let drag = null;
  dialog.addEventListener('pointerdown', (e) => {
    if (e.isPrimary) dragged = false;
    if (!e.isPrimary || e.button !== 0 || e.target.closest('button, .lightbox__caption') || !many() || finish || zoomed()) return;
    drag = { id: e.pointerId, from: e.clientX, x: e.clientX, t: e.timeStamp, dx: 0, speed: 0 };
  });
  dialog.addEventListener('pointermove', (e) => {
    if (!drag || e.pointerId !== drag.id) return;
    drag.dx = e.clientX - drag.from;
    if (!dragged && Math.abs(drag.dx) <= 5) return;
    if (!dragged) {
      dragged = true;
      dialog.setPointerCapture(e.pointerId);   // goes on outside the window too
      track.classList.add('is-dragging');
    }
    const dt = e.timeStamp - drag.t;
    if (dt > 0) drag.speed = (e.clientX - drag.x) / dt;   // px per ms, of the latest movement
    drag.x = e.clientX;
    drag.t = e.timeStamp;
    const wall = near(drag.dx < 0 ? 1 : -1) === null;   // nothing there: the strip gives a little and comes back
    place(wall ? drag.dx / 4 : drag.dx, false);
  });
  const end = (e) => {
    if (!drag || e.pointerId !== drag.id) return;
    const { dx, speed, t } = drag;
    drag = null;
    track.classList.remove('is-dragging');
    if (!dragged) return;
    const flick = e.timeStamp - t < 100 && Math.abs(speed) > 0.4 && Math.abs(dx) > 20 && Math.sign(speed) === Math.sign(dx);
    if (e.type === 'pointerup' && (Math.abs(dx) > step() / 4 || flick)) slide(dx < 0 ? 1 : -1);
    else place(0, true);
  };
  dialog.addEventListener('pointerup', end);
  dialog.addEventListener('pointercancel', end);
})();
