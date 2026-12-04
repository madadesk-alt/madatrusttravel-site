"""Conversion simple HTML -> Markdown pour les agents (contenu de <main> uniquement)."""
from html.parser import HTMLParser
import re

SKIP = {"script", "style", "noscript", "form", "svg", "button", "select", "textarea", "input", "label", "template"}
BLOCK = {"p", "div", "section", "article", "header", "aside", "dl", "dt", "dd", "table", "tr", "figure", "figcaption", "ul", "ol", "details", "summary"}


class _P(HTMLParser):
    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.out, self.skip, self.inmain, self.href, self.list = [], 0, 0, [], []

    def w(self, s):
        if self.inmain and not self.skip:
            self.out.append(s)

    def handle_starttag(self, t, a):
        a = dict(a)
        if t == "main":
            self.inmain += 1
            return
        if t in SKIP:
            self.skip += 1
            return
        if t in ("h1", "h2", "h3", "h4"):
            self.w("\n\n" + "#" * int(t[1]) + " ")
        elif t == "li":
            self.w("\n- ")
        elif t == "br":
            self.w("\n")
        elif t in ("strong", "b"):
            self.w("**")
        elif t == "a":
            self.href.append(a.get("href"))
            self.w("[")
        elif t == "img" and a.get("alt"):
            self.w(f"\n\n![{a['alt']}]({a.get('src', '')})\n\n")
        elif t in ("dt",):
            self.w("\n\n**")
        elif t in BLOCK:
            self.w("\n\n")

    def handle_endtag(self, t):
        if t == "main":
            self.inmain -= 1
            return
        if t in SKIP:
            self.skip = max(0, self.skip - 1)
            return
        if t in ("strong", "b"):
            self.w("**")
        elif t == "a":
            h = self.href.pop() if self.href else None
            self.w(f"]({h})" if h else "]")
        elif t == "dt":
            self.w("**: ")
        elif t in BLOCK or t in ("h1", "h2", "h3", "h4"):
            self.w("\n\n")
        elif t in ("span", "em", "i", "small", "time"):
            self.w(" ")

    def handle_data(self, d):
        self.w(re.sub(r"\s+", " ", d))


def convert(html: str, site: str, url: str, title: str, description: str) -> str:
    p = _P()
    p.feed(html)
    body = "".join(p.out)
    body = re.sub(r"\[\s*(!\[[^\]]*\]\([^)]*\))\s*\]\([^)]*\)", r"\n\1\n", body)
    body = re.sub(r"\[\s*\]\([^)]*\)", "", body)
    body = re.sub(r" {2,}", " ", body)
    body = re.sub(r"\]\(/", f"]({site}/", body)
    body = re.sub(r"\(\/static", f"({site}/static", body)
    body = re.sub(r"[ \t]+\n", "\n", body)
    body = re.sub(r"\n[ \t]+", "\n", body)
    body = re.sub(r"\*\*\s*\*\*", "", body)
    body = re.sub(r"\n{3,}", "\n\n", body).strip()
    head = f"---\ntitle: {title}\ndescription: {description}\nurl: {site}{url}\n---\n\n"
    return head + body + "\n"
