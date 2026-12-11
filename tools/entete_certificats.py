"""Remplace « Les Sous-Comités Anyama I & II » par « Les Sous-Comités Anyama 1 et 2 » dans l'en-tête
des deux modèles de certificat (assets/img/modeles/).
À lancer APRÈS tools/lieu_certificats.py, tools/signataire_certificats.py et tools/theme_certificats.py."""
from PIL import Image, ImageDraw, ImageFont
import numpy as np
import sys

FONT_B = 'assets/fonts/ttf/tinos-latin-700-normal.ttf'
TEXTE = 'Les Sous-Comités Anyama 1 et 2'

# x0, x1 : étendue de l'encre de la ligne d'origine ; base : ligne de base ;
# zone : boîte à effacer (x0, y0, x1, y1 exclus) ; mode : 'blanc' (fond blanc uni)
CONFIG = [
    dict(f='certificat.jpg', x0=512, x1=764, base=129, zone=(506, 113, 770, 134), mode='blanc'),
    # zone s'arrête avant la bordure dorée (lignes 144-146) : elle reste intacte
    dict(f='certificat_seminariste.jpg', x0=462, x1=684, base=139, zone=(456, 130, 690, 144), mode='blanc'),
]


def police_ajustee(largeur_ink):
    lo, hi = 6.0, 40.0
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
    x0, y0, x1, y1 = c['zone']
    im.paste((255, 255, 255), (x0, y0, x1, y1))
    fnt, taille = police_ajustee(c['x1'] - c['x0'])
    b = fnt.getbbox(TEXTE, anchor='ls')
    d = ImageDraw.Draw(im)
    d.text((c['x0'] - b[0], c['base']), TEXTE, font=fnt, fill=(12, 12, 12), anchor='ls')
    im.save('assets/img/modeles/' + c['f'], quality=95, subsampling=0, optimize=True)
    print(c['f'], 'taille', round(taille, 2))


for c in CONFIG:
    if len(sys.argv) < 2 or c['f'] == sys.argv[1]:
        run(c)
