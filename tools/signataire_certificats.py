"""Remplace le signataire « SAKO MAMADOU / Manager général » par « CHEICK OMER DIARRA / Président »
sur les deux modèles de certificat (assets/img/modeles/).
À lancer APRÈS tools/lieu_certificats.py (qui repart des originaux)."""
from PIL import Image, ImageDraw, ImageFont
import sys

FONT_B = 'assets/fonts/ttf/tinos-latin-700-normal.ttf'
NOM = 'CHEICK OMER DIARRA'
TITRE = 'Président'

CONFIG = [
    dict(f='certificat.jpg',
         effacer_nom=(738, 742, 996, 778), effacer_titre=(760, 846, 958, 876),
         nom_cx=862, nom_base=764, nom_max=236, trait_y=770, trait_couleur=(16, 94, 70), trait_epais=3,
         titre_cx=858, titre_base=864, titre_taille=22, nom_couleur=(12, 12, 12), titre_couleur=(12, 12, 12),
         fond='degrade'),
    dict(f='certificat_seminariste.jpg',
         effacer_nom=(758, 626, 954, 658), effacer_titre=(766, 718, 938, 746),
         nom_cx=856, nom_base=647, nom_max=200, trait_y=652, trait_couleur=(176, 140, 70), trait_epais=1,
         titre_cx=852, titre_base=734, titre_taille=20, nom_couleur=(12, 12, 12), titre_couleur=(12, 12, 12),
         fond='blanc'),
]

def effacer(im, box, mode):
    """Efface une zone. « blanc » : fond blanc pur. « degrade » : interpolation verticale entre
    les lignes propres au-dessus et au-dessous (fond gris très clair de la commission)."""
    import numpy as np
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

def taille_pour(texte, largeur_max, taille_depart):
    t = taille_depart
    while ImageFont.truetype(FONT_B, t).getlength(texte) > largeur_max and t > 8:
        t -= 0.5
    return ImageFont.truetype(FONT_B, t), t

def run(c):
    im = Image.open('assets/img/modeles/' + c['f']).convert('RGB')
    effacer(im, c['effacer_nom'], c['fond'])
    effacer(im, c['effacer_titre'], c['fond'])
    d = ImageDraw.Draw(im)
    fnt, taille = taille_pour(NOM, c['nom_max'], 30)
    larg = fnt.getlength(NOM)
    d.text((c['nom_cx'], c['nom_base']), NOM, font=fnt, fill=c['nom_couleur'], anchor='ms')
    x0 = c['nom_cx'] - larg / 2 - 8
    x1 = c['nom_cx'] + larg / 2 + 8
    d.rectangle([x0, c['trait_y'], x1, c['trait_y'] + c['trait_epais'] - 1], fill=c['trait_couleur'])
    tf = ImageFont.truetype(FONT_B, c['titre_taille'])
    d.text((c['titre_cx'], c['titre_base']), TITRE, font=tf, fill=c['titre_couleur'], anchor='ms')
    im.save('assets/img/modeles/' + c['f'], quality=95, subsampling=0, optimize=True)
    print(c['f'], 'nom taille', round(taille, 1), 'largeur', round(larg))

for c in CONFIG:
    if len(sys.argv) < 2 or c['f'] == sys.argv[1]:
        run(c)
