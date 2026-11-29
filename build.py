"""Générateur du site MadaTrust Travel (squelette, à compléter en semaine 2)."""
from pathlib import Path
import shutil

ROOT = Path(__file__).parent
OUT = ROOT / "public"


def main() -> None:
    if OUT.exists():
        shutil.rmtree(OUT)
    OUT.mkdir()
    static = ROOT / "static"
    if static.exists():
        shutil.copytree(static, OUT / "static")
    (OUT / "index.html").write_text(
        "<!doctype html><html lang=\"fr\"><meta charset=\"utf-8\">"
        "<title>MadaTrust Travel</title><h1>MadaTrust Travel</h1>"
        "<p>Le guide pratique de Madagascar arrive bientôt.</p></html>",
        encoding="utf-8",
    )
    print(f"Site généré dans {OUT}")


if __name__ == "__main__":
    main()
