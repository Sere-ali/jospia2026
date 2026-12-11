"""Modèles de badge (assets/img/modeles/badge_*.webp), à partir des originaux de tools/modeles_originaux/ :
 Les deux pastilles de date (« Du 22 déc 2026 » / « au 28 déc 2026 ») deviennent une seule pastille
    sur une ligne : « Du 22 au 28 décembre 2026 ».
Seule la date change : le reste du badge (en-tête, photo, logo, écritures, noms) est intact.
Lancé seul : python3 tools/badges_modeles.py [fichier]"""
from PIL import Image, ImageDraw, ImageFont
import numpy as np
import sys

FONT = 'assets/fonts/ttf/barlow-latin-800-normal.ttf'
TEXTE_DATE = 'Du 22 au 28 décembre 2026'

# Zone des deux anciennes pastilles et la nouvelle pastille (x0, y0, x1, y1)
ZONE_DATE = (740, 1316, 1262, 1576)
PASTILLE = (748, 1382, 1224, 1506)

CONFIG = [
    dict(f='badge_commission.webp', fond='degrade', couleur_texte=(224, 112, 24), pastille='blanc'),
    dict(f='badge_seminariste.webp', fond='blanc', couleur_texte=(255, 255, 255), pastille='degrade'),
]


def police(taille):
    return ImageFont.truetype(FONT, taille)


def police_ajustee(texte, largeur):
    lo, hi = 6.0, 200.0
    for _ in range(40):
        mid = (lo + hi) / 2
        b = police(mid).getbbox(texte, anchor='ls')
        if (b[2] - b[0]) > largeur:
            hi = mid
        else:
            lo = mid
    return police(lo)


def effacer(im, box, mode):
    x0, y0, x1, y1 = box
    if mode == 'blanc':
        im.paste((255, 255, 255, 255), (x0, y0, x1, y1))
        return
    a = np.array(im).astype(float)
    haut = a[y0 - 1, x0:x1, :3].copy()
    bas = a[y1 + 1, x0:x1, :3].copy()
    n = (y1 + 1) - (y0 - 1)
    for y in range(y0, y1):
        t = (y - (y0 - 1)) / n
        a[y, x0:x1, :3] = haut * (1 - t) + bas * t
    im.paste(Image.fromarray(a.clip(0, 255).astype('uint8'), 'RGBA'), (0, 0))


def pastille(im, box, mode):
    """Pastille arrondie anti-crénelée : blanche, ou dégradé orange (gauche clair -> droite foncé)."""
    x0, y0, x1, y1 = box
    w, h = x1 - x0, y1 - y0
    S = 4
    masque = Image.new('L', (w * S, h * S), 0)
    ImageDraw.Draw(masque).rounded_rectangle([0, 0, w * S - 1, h * S - 1], radius=h * S // 2, fill=255)
    masque = masque.resize((w, h), Image.LANCZOS)
    if mode == 'blanc':
        remplissage = Image.new('RGB', (w, h), (255, 255, 255))
    else:
        g = np.zeros((h, w, 3))
        gauche, droite = np.array([244, 150, 36]), np.array([236, 100, 14])
        t = np.linspace(0, 1, w)[None, :, None]
        g[:] = gauche * (1 - t) + droite * t
        remplissage = Image.fromarray(g.clip(0, 255).astype('uint8'))
    im.paste(remplissage, (x0, y0), masque)


def run(c):
    # RGBA obligatoire : la zone photo est transparente (la photo passe dessous)
    im = Image.open('tools/modeles_originaux/' + c['f']).convert('RGBA')

    # date : une seule pastille
    effacer(im, ZONE_DATE, c['fond'])
    pastille(im, PASTILLE, c['pastille'])
    x0, y0, x1, y1 = PASTILLE
    fnt = police_ajustee(TEXTE_DATE, (x1 - x0) * 0.93)
    d = ImageDraw.Draw(im)
    d.text(((x0 + x1) / 2, (y0 + y1) / 2), TEXTE_DATE, font=fnt, fill=c['couleur_texte'], anchor='mm')

    im.save('assets/img/modeles/' + c['f'], quality=95, method=6)
    print(c['f'], 'ok')


for c in CONFIG:
    if len(sys.argv) < 2 or c['f'] == sys.argv[1]:
        run(c)
