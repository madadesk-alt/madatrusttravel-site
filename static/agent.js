// Outils WebMCP pour les agents IA dans le navigateur (navigator.modelContext).
// Sans effet dans un navigateur qui ne connaît pas cette interface.
(function () {
  var mc = navigator.modelContext;
  if (!mc || typeof mc.registerTool !== "function") return;
  var langs = ["fr", "en", "it", "es", "de", "ja", "zh", "ru", "ar"];
  var current = (document.documentElement.lang || "en").slice(0, 2);
  if (langs.indexOf(current) === -1) current = "en";
  function norm(s) { return (s || "").toLowerCase().normalize("NFD").replace(/[̀-ͯ]/g, ""); }
  function text(obj) { return { content: [{ type: "text", text: JSON.stringify(obj) }] }; }
  try {
    mc.registerTool({
      name: "search_madagascar_guide",
      description: "Search the MadaTrust Travel guide to Madagascar (destinations, itineraries, visa, health, budget, season, safety). Returns matching pages with title, URL and summary.",
      inputSchema: {
        type: "object",
        properties: {
          query: { type: "string", description: "Words to look for, e.g. 'whales', 'Nosy Be', 'malaria', 'baobabs'." },
          language: { type: "string", enum: langs, description: "Language of the results. Defaults to the page language." }
        },
        required: ["query"]
      },
      execute: function (input) {
        var lang = langs.indexOf(input.language) !== -1 ? input.language : current;
        var words = norm(input.query).split(/\s+/).filter(Boolean);
        return fetch("/" + lang + "/search.json").then(function (r) { return r.json(); }).then(function (data) {
          var hits = data.filter(function (x) {
            var all = norm(x.n + " " + x.d + " " + x.k);
            return words.every(function (w) { return all.indexOf(w) !== -1; });
          }).slice(0, 10).map(function (x) {
            return { title: x.n, url: location.origin + x.u, summary: x.d, markdown: location.origin + x.u + "index.md" };
          });
          return text({ results: hits });
        });
      }
    });
    mc.registerTool({
      name: "get_quote_request_info",
      description: "How to request a free, no-commitment trip quote from MadaTrust Travel: the form URL, required fields and contact email.",
      inputSchema: { type: "object", properties: { language: { type: "string", enum: langs } } },
      execute: function (input) {
        var lang = langs.indexOf(input && input.language) !== -1 ? input.language : current;
        return Promise.resolve(text({
          form_url: location.origin + "/" + lang + "/devis/",
          required: ["name", "email", "consent"],
          optional: ["phone", "country", "destination", "dates", "length", "travellers", "budget", "wishes"],
          reply_time: "within 48 hours",
          cost: "free for the traveller",
          email: "contact@madatrusttravel.com"
        }));
      }
    });
  } catch (e) { /* interface non prise en charge */ }
})();
