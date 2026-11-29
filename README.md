# MadaTrust Travel — site

Site guide de voyage sur Madagascar : madatrusttravel.com

## Principe

- Le contenu est écrit en Markdown dans `content/`.
- `build.py` génère le site HTML statique dans `public/` à partir des modèles de `templates/`.
- La GitHub Action `.github/workflows/build.yml` régénère le site à chaque push sur `main` et publie `public/` sur la branche `deploy`.
- Hostinger (Git auto-deploy) déploie la branche `deploy` vers `public_html`.

## Arborescence

```
content/      pages en Markdown (destinations, préparer, itinéraires…)
templates/    modèles HTML (base, page destination, article…)
static/       CSS, images, icônes, manifeste PWA
build.py      générateur
public/       sortie générée (non versionnée sur main)
```

## Générer en local

```
pip install -r requirements.txt
python build.py
```

## Règles de contenu

- Chaque page sensible (visa, santé, prix, sécurité) porte une date de vérification sur place.
- Pas de faux avis, pas de photos qui ne sont pas les nôtres ou celles des agences avec leur accord.
- Adresses jamais payées pour figurer dans le guide.

## À venir (phase 2, 2027)

- Rubrique Culture et nature : faune, flore, histoire, parcs nationaux, fêtes, artisanat.
