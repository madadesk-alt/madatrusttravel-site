/* Albums photo des incontournables : miniatures -> visionneuse plein écran */
(function () {
  var groups = document.querySelectorAll('[data-gal]');
  if (!groups.length) return;
  var dlg, img, cap, cred, count, items = [], i = 0, L = {}, x0 = null;
  function el(tag, cls, txt) { var e = document.createElement(tag); if (cls) e.className = cls; if (txt) e.textContent = txt; return e; }
  function link(href, txt, rel) { var a = el('a', '', txt); a.href = href; a.rel = rel; a.target = '_blank'; return a; }
  function build() {
    dlg = el('dialog', 'lb');
    var fig = el('figure', 'lb-fig');
    img = el('img', 'lb-img'); img.decoding = 'async';
    var fc = el('figcaption', 'lb-cap');
    cap = el('span', 'lb-title'); cred = el('span', 'lb-credit'); count = el('span', 'lb-count');
    fc.append(count, cap, cred); fig.append(img, fc);
    var close = el('button', 'lb-btn lb-close', '×'); close.type = 'button';
    var prev = el('button', 'lb-btn lb-prev', '‹'); prev.type = 'button';
    var next = el('button', 'lb-btn lb-next', '›'); next.type = 'button';
    close.onclick = function () { dlg.close(); };
    prev.onclick = function () { show(i - 1); };
    next.onclick = function () { show(i + 1); };
    dlg.append(fig, prev, next, close);
    dlg.addEventListener('click', function (e) { if (e.target === dlg) dlg.close(); });
    dlg.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowLeft') show(i - 1);
      if (e.key === 'ArrowRight') show(i + 1);
    });
    dlg.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
    dlg.addEventListener('touchend', function (e) {
      if (x0 === null) return;
      var dx = e.changedTouches[0].clientX - x0; x0 = null;
      if (Math.abs(dx) > 50) show(i + (dx < 0 ? 1 : -1));
    });
    dlg.addEventListener('close', function () { document.documentElement.classList.remove('lb-open'); if (items[i]) items[i].focus(); });
    document.body.append(dlg);
    dlg._btn = { close: close, prev: prev, next: next };
  }
  function show(n) {
    i = (n + items.length) % items.length;
    var a = items[i], d = a.dataset;
    img.src = a.getAttribute('href'); img.width = +d.w; img.height = +d.h; img.alt = d.cap;
    cap.textContent = d.cap;
    count.textContent = (i + 1) + ' / ' + items.length;
    cred.textContent = '';
    if (d.credit) {
      cred.textContent = L.photo + ' ';
      cred.append(d.creditUrl ? link(d.creditUrl, d.credit, 'noopener') : document.createTextNode(d.credit));
      if (d.lic) { cred.append(', '); cred.append(link(d.licUrl, d.lic, 'license noopener')); cred.append(', ' + L.mod); }
    }
    var multi = items.length > 1;
    dlg._btn.prev.hidden = dlg._btn.next.hidden = !multi;
    // précharge la suivante
    if (multi) { var p = new Image(); p.src = items[(i + 1) % items.length].getAttribute('href'); }
  }
  groups.forEach(function (g) {
    var list = Array.prototype.slice.call(g.querySelectorAll('.gal-item'));
    list.forEach(function (a, n) {
      a.addEventListener('click', function (e) {
        if (e.metaKey || e.ctrlKey || e.shiftKey || !window.HTMLDialogElement) return;
        e.preventDefault();
        if (!dlg) build();
        items = list;
        L = { photo: g.dataset.lPhoto, mod: g.dataset.lMod };
        dlg._btn.close.setAttribute('aria-label', g.dataset.lClose);
        dlg._btn.prev.setAttribute('aria-label', g.dataset.lPrev);
        dlg._btn.next.setAttribute('aria-label', g.dataset.lNext);
        show(n);
        document.documentElement.classList.add('lb-open');
        dlg.showModal();
      });
    });
  });
})();
