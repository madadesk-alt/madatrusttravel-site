"""Signale à IndexNow (Bing, Yandex…) les pages modifiées depuis la dernière publication.
Usage : python scripts/indexnow.py <dossier ancien site> <dossier nouveau site>"""
import hashlib, json, sys, urllib.request
from pathlib import Path

SITE = "madatrusttravel.com"
old, new = Path(sys.argv[1]), Path(sys.argv[2])
key = next(p.stem for p in (Path(__file__).resolve().parent.parent / "root").glob("*.txt") if len(p.stem) == 32)

def h(p):
    return hashlib.md5(p.read_bytes()).hexdigest() if p.exists() else None

urls = []
for f in sorted(new.rglob("index.html")):
    rel = f.relative_to(new)
    if h(f) != h(old / rel):
        path = "/" + str(rel.parent).replace("\\", "/").strip(".").strip("/")
        urls.append(f"https://{SITE}{path.rstrip('/')}/")
urls = [u for u in urls if "/merci/" not in u][:10000]
print(f"{len(urls)} page(s) modifiée(s)")
if not urls:
    sys.exit(0)
body = json.dumps({"host": SITE, "key": key, "keyLocation": f"https://{SITE}/{key}.txt", "urlList": urls}).encode()
req = urllib.request.Request("https://api.indexnow.org/indexnow", data=body, headers={"Content-Type": "application/json; charset=utf-8"})
try:
    with urllib.request.urlopen(req, timeout=30) as r:
        print("IndexNow :", r.status)
except Exception as e:  # ne bloque jamais la publication
    print("IndexNow : échec", e)
