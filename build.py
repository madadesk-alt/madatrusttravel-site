"""Générateur du site MadaTrust Travel.

Lit config.yml, les textes d'interface (i18n/<langue>.yml) et les pages
(content/<langue>/**.yml), puis écrit le site statique dans public/.

Une page content/fr/destinations/nosy-be.yml devient /fr/destinations/nosy-be/.
Le champ `template` de chaque page choisit le modèle dans templates/.
"""
from pathlib import Path
import shutil
import hashlib

import yaml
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
        shutil.copy(f, OUT / f.name)

    env = Environment(
        loader=FileSystemLoader(ROOT / "templates"),
        autoescape=select_autoescape(["html"]),
        trim_blocks=True,
        lstrip_blocks=True,
    )

    # Inventaire des pages : clé = chemin sans la langue (ex. destinations/nosy-be)
    pages: dict[str, dict[str, dict]] = {}
    for code in codes:
        base = ROOT / "content" / code
        for path in sorted(base.rglob("*.yml")):
            key = path.relative_to(base).with_suffix("").as_posix()
            data = load_yaml(path)
            data["url"] = page_url(path.relative_to(ROOT / "content"))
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
    # Données complémentaires : data/<nom>.yml -> data["<nom>"] (ex. descriptions longues)
    data = {p.stem: load_yaml(p) for p in sorted((ROOT / "data").glob("*.yml"))}
    # Version des CSS/JS dans l'URL (?v=...) : le CDN Hostinger garde ces fichiers 7 jours,
    # un nouveau numéro à chaque modification force le rechargement.
    def asset(name):
        return "/static/%s?v=%s" % (name, hashlib.md5((ROOT / "static" / name).read_bytes()).hexdigest()[:8])
    env.globals.update(config=config, langs=langs, link=link, titles=titles, photos=photos, data=data, asset=asset)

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
            if not page.get("noindex"):
                sitemap.append((page["url"], alternates))

    # Page racine : envoie le visiteur vers sa langue (français par défaut)
    (OUT / "index.html").write_text(
        env.get_template("root.html").render(), encoding="utf-8"
    )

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
        robots = f"User-agent: *\nAllow: /\nSitemap: {site}/sitemap.xml\n"
    (OUT / "robots.txt").write_text(robots, encoding="utf-8")

    lines = [
        '<?xml version="1.0" encoding="UTF-8"?>',
        '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" '
        'xmlns:xhtml="http://www.w3.org/1999/xhtml">',
    ]
    for url, alternates in sitemap:
        lines.append(f"  <url><loc>{site}{url}</loc>")
        for alt in alternates:
            lines.append(
                f'    <xhtml:link rel="alternate" hreflang="{alt["code"]}" '
                f'href="{site}{alt["url"]}"/>'
            )
        lines.append("  </url>")
    lines.append("</urlset>")
    (OUT / "sitemap.xml").write_text("\n".join(lines) + "\n", encoding="utf-8")

    print(f"{sum(len(v) for v in pages.values())} pages générées dans {OUT}")


if __name__ == "__main__":
    main()
