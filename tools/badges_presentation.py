"""Variantes de couleur du badge commission présentées (assets/img/pres/badges/commission_*.webp).
Corrections appliquées comme sur les modèles de production :
 - la date tient sur une seule pastille : « Du 22 au 28 décembre 2026 » ;
 - le prénom et le nom ne se touchent plus (le prénom remonte, le nom reste à sa place).
Les zones effacées sont reconstruites par interpolation verticale du fond, puis le texte est redessiné.
Lancé seul : python3 tools/badges_presentation.py [variante]   (le fichier source est remplacé ; le dépôt garde l'historique)."""
from PIL import Image, ImageDraw, ImageFont
import numpy as np
import sys

FONT_700 = 'assets/fonts/ttf/barlow-latin-700-normal.ttf'
FONT_800 = 'assets/fonts/ttf/barlow-latin-800-normal.ttf'
DOSSIER = 'assets/img/pres/badges/'
VARIANTES = ['actuel', 'petrole', 'vert', 'nuit']

# Géométrie mesurée sur la maquette (repère 957 x 1524)
PRENOM = dict(texte='Ibrahim Moussa', x0=387, x1=930, base=712, zone=(380, 650, 940, 700))
NOM = dict(texte='TRAORE', x0=387, x1=923, base=840, zone=(380, 700, 940, 850))
DATE_ZONE = (560, 987, 925, 1181)
PASTILLE = (560, 1043, 916, 1123)
TEXTE_DATE = 'Du 22 au 28 décembre 2026'


def police(chemin, taille):
    return ImageFont.truetype(chemin, taille)


def police_ajustee(chemin, texte, largeur):
    lo, hi = 6.0, 200.0
    for _ in range(40):
        mid = (lo + hi) / 2
        b = police(chemin, mid).getbbox(texte, anchor='ls')
        if (b[2] - b[0]) > largeur:
            hi = mid
        else:
            lo = mid
    return police(chemin, lo)


def effacer(im, box):
    """Efface une zone de texte en reconstruisant le fond par interpolation verticale."""
    x0, y0, x1, y1 = box
    a = np.array(im).astype(float)
    haut = a[y0 - 3, x0:x1].copy()
    bas = a[y1 + 3, x0:x1].copy()
    n = (y1 + 3) - (y0 - 3)
    for y in range(y0, y1):
        t = (y - (y0 - 3)) / n
        a[y, x0:x1] = haut * (1 - t) + bas * t
    im.paste(Image.fromarray(a.clip(0, 255).astype('uint8')), (0, 0))


def texte_ajuste(im, cfg, couleur, font):
    fnt = police_ajustee(font, cfg['texte'], cfg['x1'] - cfg['x0'])
    b = fnt.getbbox(cfg['texte'], anchor='ls')
    ImageDraw.Draw(im).text((cfg['x0'] - b[0], cfg['base']), cfg['texte'], font=fnt, fill=couleur, anchor='ls')


def pastille_blanche(im, box):
    x0, y0, x1, y1 = box
    w, h = x1 - x0, y1 - y0
    S = 4
    masque = Image.new('L', (w * S, h * S), 0)
    ImageDraw.Draw(masque).rounded_rectangle([0, 0, w * S - 1, h * S - 1], radius=h * S // 2, fill=255)
    masque = masque.resize((w, h), Image.LANCZOS)
    im.paste(Image.new('RGB', (w, h), (255, 255, 255)), (x0, y0), masque)


def couleur_texte_date(im):
    """Couleur foncée de la date, prise sur le texte existant (teinte de la variante)."""
    a = np.array(im).astype(int)
    reg = a[1000:1070, 585:895]
    sombre = reg[reg.mean(axis=2) < 120]
    return tuple(int(v) for v in np.median(sombre, axis=0)) if len(sombre) else (16, 69, 84)


def run(v):
    chemin = DOSSIER + 'commission_%s.webp' % v
    im = Image.open(chemin).convert('RGB')
    couleur = couleur_texte_date(im)
    # nom et prénom
    effacer(im, PRENOM['zone'])
    effacer(im, NOM['zone'])
    texte_ajuste(im, PRENOM, (255, 255, 255), FONT_700)
    texte_ajuste(im, NOM, (255, 255, 255), FONT_700)
    # date : une seule pastille
    effacer(im, DATE_ZONE)
    pastille_blanche(im, PASTILLE)
    x0, y0, x1, y1 = PASTILLE
    fnt = police_ajustee(FONT_800, TEXTE_DATE, (x1 - x0) * 0.86)
    ImageDraw.Draw(im).text(((x0 + x1) / 2, (y0 + y1) / 2), TEXTE_DATE, font=fnt, fill=couleur, anchor='mm')
    im.save(chemin, quality=95, method=6)
    print(v, 'ok', couleur)


if __name__ == '__main__':
    for v in ([sys.argv[1]] if len(sys.argv) > 1 else VARIANTES):
        run(v)
