// MadaTrust Travel : page Pro et collaboration.
// Cocher une case ajoute son texte au message ; la décocher le retire.
(function () {
  document.querySelectorAll("form[data-pro]").forEach(function (form) {
    var box = form.querySelector('textarea[name="message"]');
    var boxes = form.querySelectorAll('input[name="sujets[]"]');

    function strip(value, text) {
      var i = value.indexOf(text);
      if (i < 0) return value;
      return (value.slice(0, i) + value.slice(i + text.length)).replace(/\n{3,}/g, "\n\n").replace(/^\s+|\s+$/g, "");
    }

    boxes.forEach(function (cb) {
      cb.addEventListener("change", function () {
        var text = cb.getAttribute("data-text");
        var value = box.value;
        if (cb.checked) {
          if (value.indexOf(text) < 0) {
            value = value.replace(/\s+$/, "");
            box.value = value ? value + "\n\n" + text : text;
          }
        } else {
          box.value = strip(value, text);
        }
        box.dispatchEvent(new Event("input", { bubbles: true }));
      });
    });

    var clear = form.querySelector(".pro-clear");
    if (clear) {
      clear.addEventListener("click", function () {
        box.value = "";
        boxes.forEach(function (cb) { cb.checked = false; });
        box.focus();
      });
    }
  });
})();
