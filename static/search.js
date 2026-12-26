// Recherche de l'accueil : filtre l'index /<lang>/search.json, sans service extérieur.
(function () {
  var form = document.querySelector("form[data-search]");
  if (!form) return;
  var input = form.querySelector("input[type=search]");
  var list = document.getElementById("q-results");
  var data = null;
  function norm(s) { return (s || "").toLowerCase().normalize("NFD").replace(/[̀-ͯ]/g, ""); }
  function load(cb) {
    if (data) return cb();
    fetch(form.getAttribute("data-search")).then(function (r) { return r.json(); }).then(function (j) {
      data = j.map(function (x) { return { x: x, n: norm(x.n), all: norm(x.n + " " + x.d + " " + x.k) }; });
      cb();
    }).catch(function () {});
  }
  function find(q) {
    var words = norm(q).split(/\s+/).filter(Boolean);
    if (!words.length) return [];
    return data.map(function (e) {
      var score = 0;
      for (var i = 0; i < words.length; i++) {
        if (e.all.indexOf(words[i]) === -1) return null;
        score += e.n.indexOf(words[i]) !== -1 ? 10 : 1;
      }
      return { e: e, s: score };
    }).filter(Boolean).sort(function (a, b) { return b.s - a.s; }).slice(0, 8);
  }
  function show() {
    var res = find(input.value);
    list.innerHTML = "";
    res.forEach(function (r) {
      var li = document.createElement("li"), a = document.createElement("a");
      a.href = r.e.x.u; a.innerHTML = "<strong></strong><span></span>";
      a.firstChild.textContent = r.e.x.n; a.lastChild.textContent = r.e.x.d;
      li.appendChild(a); list.appendChild(li);
    });
    list.hidden = !res.length;
    return res;
  }
  input.addEventListener("input", function () { load(show); });
  input.addEventListener("focus", function () { load(function () {}); });
  form.addEventListener("submit", function (ev) {
    ev.preventDefault();
    load(function () { var r = show(); if (r.length) location.href = r[0].e.x.u; });
  });
  document.addEventListener("click", function (ev) { if (!form.contains(ev.target)) list.hidden = true; });
})();
