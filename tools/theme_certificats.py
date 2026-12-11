"""Réécrit la ligne du thème central sur les deux modèles de certificat (assets/img/modeles/),
en gras (Tinos 700), avec « pérenniser » à l'infinitif.
À lancer APRÈS tools/lieu_certificats.py puis tools/signataire_certificats.py."""
from PIL import Image, ImageDraw, ImageFont
import numpy as np
import sys

FONT_B = 'assets/fonts/ttf/tinos-latin-700-normal.ttf'
TEXTE = "« Le transfert entre génération à l’épreuve du temps : pérenniser l’héritage de l’AEEMCI.»"

# y0, y1 : bande à effacer (lettres + jambages) ; x0, x1 : étendue de la ligne d'origine ;
# base : ligne de base d'origine ; mode : fond à reconstituer (voir signataire_certificats.py)
CONFIG = [
    dict(f='certificat.jpg', y0=569, y1=597, x0=134, x1=1186, base=588, mode='degrade'),
    dict(f='certificat_seminariste.jpg', y0=502, y1=526, x0=111, x1=1033, base=519, mode='blanc'),
]


def effacer(im, box, mode):
    x0, y0, x1, y1 = box
    if mode == 'blanc':
        im.paste((255, 255, 255), (x0, y0, x1, y1))
        return
    a = np.array(im).astype(float)
    haut = a[y0 - 3, x0:x1].copy()
    bas = a[y1 + 3, x0:x1].copy()
    n = (y1 + 3) - (y0 - 3)
    for y in range(y0, y1):
        t = (y - (y0 - 3)) / n
        a[y, x0:x1] = haut * (1 - t) + bas * t
    im.paste(Image.fromarray(a.clip(0, 255).astype('uint8')), (0, 0))


def police_ajustee(largeur_ink):
    """Taille de police pour que l'encre du texte ait la largeur d'origine."""
    lo, hi = 8.0, 60.0
    for _ in range(40):
        mid = (lo + hi) / 2
        f = ImageFont.truetype(FONT_B, mid)
        b = f.getbbox(TEXTE, anchor='ls')
        if (b[2] - b[0]) > largeur_ink:
            hi = mid
        else:
            lo = mid
    return ImageFont.truetype(FONT_B, lo), lo


def run(c):
    im = Image.open('assets/img/modeles/' + c['f']).convert('RGB')
    effacer(im, (c['x0'] - 4, c['y0'], c['x1'] + 4, c['y1']), c['mode'])
    fnt, taille = police_ajustee(c['x1'] - c['x0'])
    b = fnt.getbbox(TEXTE, anchor='ls')
    x = c['x0'] - b[0]
    d = ImageDraw.Draw(im)
    d.text((x, c['base']), TEXTE, font=fnt, fill=(12, 12, 12), anchor='ls')
    im.save('assets/img/modeles/' + c['f'], quality=95, subsampling=0, optimize=True)
    print(c['f'], 'taille', round(taille, 2))


for c in CONFIG:
    if len(sys.argv) < 2 or c['f'] == sys.argv[1]:
        run(c)
