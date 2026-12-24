"""Générateur du site MadaTrust Travel.

Lit config.yml, les textes d'interface (i18n/<langue>.yml) et les pages
(content/<langue>/**.yml), puis écrit le site statique dans public/.

Une page content/fr/destinations/nosy-be.yml devient /fr/destinations/nosy-be/.
Le champ `template` de chaque page choisit le modèle dans templates/.
"""
from pathlib import Path
import re
import shutil
import hashlib
import subprocess

import yaml
import sys as _sys
_sys.path.insert(0, str(Path(__file__).resolve().parent / "scripts"))
import html2md  # noqa: E402
from jinja2 import Environment, FileSystemLoader, select_autoescape

ROOT = Path(__file__).parent
OUT = ROOT / "public"


def load_yaml(path: Path) -> dict:
    with path.open(encoding="utf-8") as f:
        return yaml.safe_load(f) or {}


def page_url(rel: Path) -> str:
    """content/fr/destinations/nosy-be.yml -> /fr/destinations/nosy-be/"""
    parts = list(rel.with_suffix("").parts)
    if parts[-1] == "index":
        parts = parts[:-1]
    return "/" + "/".join(parts) + "/"


def git(*args: str) -> str:
    return subprocess.run(["git", *args], cwd=ROOT, capture_output=True, text=True,
                          encoding="utf-8", timeout=300, check=True).stdout


def git_dates() -> dict[str, str]:
    """{chemin: AAAA-MM-JJ} : date du dernier commit qui a modifié chaque page de content/.

    GitHub ne récupère que le dernier commit : on complète d'abord l'historique,
    sinon toutes les pages auraient la date du jour. En cas d'échec : dictionnaire vide.
    """
    try:
        if git("rev-parse", "--is-shallow-repository").strip() == "true":
            git("fetch", "--quiet", "--unshallow", "--filter=blob:none", "origin")
        if git("rev-parse", "--is-shallow-repository").strip() == "true":
            raise RuntimeError("historique incomplet")
        log = git("-c", "core.quotePath=false", "log", "--no-renames", "--name-only",
                  "--format=@%cs", "--", "content")
    except Exception as e:  # ne bloque jamais la publication
        print("Dates git indisponibles, date de revue utilisée :", e)
        return {}
    dates: dict[str, str] = {}
    day = ""
    for line in log.splitlines():
        if line.startswith("@"):
            day = line[1:]
        elif line:
            dates.setdefault(line, day)  # du plus récent au plus ancien
    return dates


def split_title(page: dict) -> None:
    """Prépare le H1 à partir du titre : « Nosy Be : que voir... » -> nom en grand + précision."""
    name = str(page.get("name", ""))
    title = re.sub(r"\s*[|\-–]\s*MadaTrust( Travel)?\s*$", "", str(page.get("title") or name))
    m = re.match(r"(.+?)(\s*:\s+|：)(.+)$", title)
    if m:
        page["h1_main"], page["h1_sep"], page["h1_sub"] = m.groups()
    else:
        page["h1_main"], page["h1_sep"], page["h1_sub"] = title, "", ""
        if page.get("template") == "destination" and title != name:
            page["h1_sep"], page["h1_sub"] = " : ", title


def main() -> None:
    config = load_yaml(ROOT / "config.yml")
    langs = config["languages"]
    codes = [l["code"] for l in langs]

    if OUT.exists():
        shutil.rmtree(OUT)
    OUT.mkdir()
    shutil.copytree(ROOT / "static", OUT / "static")
    # Scripts PHP (formulaire de devis) : copiés à la racine du site
    for php in (ROOT / "php").glob("*.php"):
        shutil.copy(php, OUT / php.name)
    # Fichiers servis à la racine (vérification Google, etc.)
    for f in (ROOT / "root").glob("*"):
        if f.is_dir():
            shutil.copytree(f, OUT / f.name)
        else:
            shutil.copy(f, OUT / f.name)

    env = Environment(
        loader=FileSystemLoader(ROOT / "templates"),
        autoescape=select_autoescape(["html"]),
        trim_blocks=True,
        lstrip_blocks=True,
    )

    # Inventaire des pages : clé = chemin sans la langue (ex. destinations/nosy-be)
    pages: dict[str, dict[str, dict]] = {}
    dates = git_dates()
    reviewed = str(config["content_updated"])
    for code in codes:
        base = ROOT / "content" / code
        for path in sorted(base.rglob("*.yml")):
            key = path.relative_to(base).with_suffix("").as_posix()
            data = load_yaml(path)
            data["url"] = page_url(path.relative_to(ROOT / "content"))
            data["lastmod"] = dates.get(path.relative_to(ROOT).as_posix(), reviewed)
            split_title(data)
            pages.setdefault(key, {})[code] = data

    def link(code: str, key: str):
        """URL d'une page dans une langue, ou None si elle n'existe pas encore."""
        page = pages.get(key, {}).get(code)
        return page["url"] if page else None

    # Nom court de chaque page, pour les listes de liens (« À lire aussi »)
    titles = {
        code: {key: v[code].get("name", key) for key, v in pages.items() if code in v}
        for code in codes
    }
    photos = load_yaml(ROOT / "photos.yml") if (ROOT / "photos.yml").exists() else {}
    # Photos complémentaires (photos-extra.yml) : ajoutées seulement si leurs fichiers
    # existent dans static/img, puis placées dans la partie « section » de l'article.
    if (ROOT / "photos-extra.yml").exists():
        for key, ph in (load_yaml(ROOT / "photos-extra.yml") or {}).items():
            if not (ROOT / "static" / "img" / f"{ph['file']}-1600.webp").exists():
                continue
            photos[key] = ph
            for code, page in pages.get(key, {}).items():
                secs = page.get("sections") or []
                i = ph.get("section", 0)
                if i < len(secs) and not secs[i].get("photo"):
                    secs[i]["photo"] = key
                    cap = (ph.get("caption") or {}).get(code)
                    if cap:
                        secs[i]["caption"] = cap
    # Données complémentaires : data/<nom>.yml -> data["<nom>"] (ex. descriptions longues)
    data = {p.stem: load_yaml(p) for p in sorted((ROOT / "data").glob("*.yml"))}
    # Questions « Vos questions » : data/faq_<langue>_*.yml remplace le champ faq des pages.
    for name, entries in data.items():
        if name.startswith("faq_"):
            code = name.split("_")[1]
            for key, faq in (entries or {}).items():
                if code in pages.get(key, {}):
                    pages[key][code]["faq"] = faq
    # Version des CSS/JS dans l'URL (?v=...) : le CDN Hostinger garde ces fichiers 7 jours,
    # un nouveau numéro à chaque modification force le rechargement.
    def asset(name):
        return "/static/%s?v=%s" % (name, hashlib.md5((ROOT / "static" / name).read_bytes()).hexdigest()[:8])
    env.globals.update(config=config, langs=langs, link=link, titles=titles, photos=photos, data=data, asset=asset)
    # Nombre de destinations, affiché dans llms.txt et sur la page racine
    n_destinations = sum(1 for v in pages.values() if v.get(codes[0], {}).get("template") == "destination")
    env.globals["n_destinations"] = n_destinations
    llms = OUT / "llms.txt"
    if llms.exists():
        llms.write_text(llms.read_text(encoding="utf-8").replace("{{destinations}}", str(n_destinations)), encoding="utf-8")

    sitemap = []
    for key, versions in pages.items():
        for code, page in versions.items():
            t = load_yaml(ROOT / "i18n" / f"{code}.yml")
            alternates = [
                {"code": c, "url": versions[c]["url"]} for c in codes if c in versions
            ]
            html = env.get_template(page["template"] + ".html").render(
                page=page, t=t, lang=code, key=key, alternates=alternates
            )
            dest = OUT / page["url"].strip("/") / "index.html"
            dest.parent.mkdir(parents=True, exist_ok=True)
            dest.write_text(html, encoding="utf-8")
            (dest.parent / "index.md").write_text(
                html2md.convert(html, config["site_url"].rstrip("/"), page["url"], page.get("title", ""), page.get("description", "")),
                encoding="utf-8")
            if not page.get("noindex"):
                sitemap.append((page["url"], alternates, page["lastmod"]))

    # Page racine : envoie le visiteur vers sa langue (français par défaut)
    root_pages = {c: pages["index"][c] for c in codes if c in pages.get("index", {})}
    root_t = {c: load_yaml(ROOT / "i18n" / f"{c}.yml") for c in codes}
    root_html = env.get_template("root.html").render(root_pages=root_pages, root_t=root_t, link=link)
    (OUT / "index.html").write_text(root_html, encoding="utf-8")
    (OUT / "index.md").write_text(html2md.convert(root_html, config["site_url"].rstrip("/"), "/", "MadaTrust Travel", "Practical travel guide to Madagascar in nine languages"), encoding="utf-8")

    # Index de recherche par langue (champ de recherche de l'accueil)
    import json as _json
    for code in codes:
        idx = []
        for key, versions in pages.items():
            pg = versions.get(code)
            if not pg or pg.get("noindex") or key in ("index", "devis", "merci", "mentions-legales", "confidentialite"):
                continue
            extra = " ".join(str(x.get("title", "")) + " " + str(x.get("text", "")) for x in (pg.get("sights") or []) if isinstance(x, dict))
            idx.append({"n": pg.get("name", key), "u": pg["url"], "d": pg.get("description", ""), "k": (pg.get("verdict", "") + " " + extra)[:600]})
        (OUT / code).mkdir(parents=True, exist_ok=True)
        (OUT / code / "search.json").write_text(_json.dumps(idx, ensure_ascii=False), encoding="utf-8")

    # robots.txt et sitemap.xml
    site = config["site_url"].rstrip("/")
    if config.get("noindex"):
        robots = "User-agent: *\nDisallow: /\n"
    else:
        robots = f"User-agent: *\nContent-Signal: {config.get('content_signal', 'search=yes, ai-input=yes, ai-train=no')}\nAllow: /\n\nSitemap: {site}/sitemap.xml\n"
    (OUT / "robots.txt").write_text(robots, encoding="utf-8")

    lines = [
        '<?xml version="1.0" encoding="UTF-8"?>',
        '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" '
        'xmlns:xhtml="http://www.w3.org/1999/xhtml">',
    ]
    for url, alternates, lastmod in sitemap:
        lines.append(f"  <url><loc>{site}{url}</loc>")
        lines.append(f"    <lastmod>{lastmod}</lastmod>")
        for alt in alternates:
            lines.append(
                f'    <xhtml:link rel="alternate" hreflang="{alt["code"]}" '
                f'href="{site}{alt["url"]}"/>'
            )
        lines.append("  </url>")
    lines.append(f"  <url><loc>{site}/</loc>")
    lines.append(f"    <lastmod>{max(p['lastmod'] for p in root_pages.values())}</lastmod>")
    lines.append("  </url>")
    lines.append("</urlset>")
    (OUT / "sitemap.xml").write_text("\n".join(lines) + "\n", encoding="utf-8")

    print(f"{sum(len(v) for v in pages.values())} pages générées dans {OUT}")


if __name__ == "__main__":
    main()
