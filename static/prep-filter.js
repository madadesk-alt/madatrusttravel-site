(function () {
  var bar = document.querySelector('.pills');
  if (!bar) return;
  var pills = bar.querySelectorAll('.pill');
  var groups = document.querySelectorAll('.prep-group');
  var def = bar.getAttribute('data-default') || 'all';
  function show(cat, push) {
    var known = false;
    pills.forEach(function (p) { if (p.getAttribute('data-cat') === cat) known = true; });
    if (!known) cat = def;
    pills.forEach(function (p) {
      var on = p.getAttribute('data-cat') === cat;
      p.classList.toggle('is-on', on);
      if (on) { p.setAttribute('aria-current', 'true'); } else { p.removeAttribute('aria-current'); }
    });
    groups.forEach(function (g) {
      var c = g.getAttribute('data-cat');
      g.hidden = cat === 'all' ? c === 'start' : c !== cat;
    });
    if (push) {
      history.replaceState(null, '', cat === def ? location.pathname : '#' + (cat === 'all' ? 'tous' : cat));
    }
    var on = bar.querySelector('.is-on');
    if (on && on.scrollIntoView && bar.scrollWidth > bar.clientWidth) {
      bar.scrollLeft = on.offsetLeft - 16;
    }
  }
  pills.forEach(function (p) {
    p.addEventListener('click', function (e) {
      e.preventDefault();
      show(p.getAttribute('data-cat'), true);
      var top = document.querySelector('.pills-bar').getBoundingClientRect().top + window.scrollY;
      if (window.scrollY > top) window.scrollTo({ top: top, behavior: 'smooth' });
    });
  });
  function fromHash() {
    var h = (location.hash || '').slice(1);
    show(h === 'tous' ? 'all' : (h || def), false);
  }
  window.addEventListener('hashchange', fromHash);
  document.documentElement.classList.add('js-pills');
  fromHash();
})();
