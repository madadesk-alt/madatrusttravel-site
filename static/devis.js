// MadaTrust Travel : formulaire de devis.
// Mesure le temps passé sur la page (anti-robots) et affiche les messages d'erreur.
(function () {
  var start = Date.now();
  document.querySelectorAll("form[data-devis]").forEach(function (form) {
    form.addEventListener("submit", function () {
      form.querySelector('input[name="t"]').value = Math.round((Date.now() - start) / 1000);
    });
  });
  var match = location.search.match(/[?&]erreur=(\d)/);
  if (match) {
    var box = document.getElementById("form-error-" + match[1]) || document.getElementById("form-error-1");
    if (box) { box.hidden = false; box.focus(); }
  }
})();
