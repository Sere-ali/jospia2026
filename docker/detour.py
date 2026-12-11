#!/usr/bin/env python3
"""Détourage automatique d'une photo : retire l'arrière-plan et le remplace par un fond gris neutre.
Usage : detour.py ENTREE SORTIE
 - le format de SORTIE (extension) est celui de la photo : .jpg, .png ou .webp (même nom que l'original) ;
 - code de sortie 0 et fichier SORTIE écrit si tout va bien ; code 1 sinon (le site garde alors la photo d'origine).
Modèle : u2net (rembg), chargé depuis $U2NET_HOME (par défaut /opt/rembg) ; option JOS_MODELE_DETOURAGE pour u2netp (plus léger)."""
import os
import sys

import numpy as np
from PIL import Image, ImageFilter


def keep_sujet(alpha):
    """Ne garde que le sujet principal : supprime les petites zones détachées (bouts de drapeau, reflets)."""
    try:
        from scipy import ndimage
    except Exception:
        return alpha
    binaire = alpha > 127
    etiquettes, n = ndimage.label(binaire)
    if n <= 1:
        return alpha
    tailles = ndimage.sum(binaire, etiquettes, range(1, n + 1))
    grand = tailles.max()
    garder = np.zeros(n + 1, dtype=bool)
    garder[1:] = tailles >= 0.03 * grand
    return np.where(garder[etiquettes], alpha, 0).astype('uint8')


def fond_neutre(w, h):
    """Dégradé gris très clair, neutre, du haut (plus clair) vers le bas."""
    haut = np.array([246, 246, 246], dtype=float)
    bas = np.array([222, 222, 222], dtype=float)
    t = np.linspace(0, 1, h)[:, None, None]
    couleur = haut * (1 - t) + bas * t
    return Image.fromarray(np.repeat(couleur, w, axis=1).astype('uint8'), 'RGB')


def main():
    entree, sortie = sys.argv[1], sys.argv[2]
    ext = os.path.splitext(sortie)[1].lower()
    os.environ.setdefault('U2NET_HOME', '/opt/rembg')
    from rembg import remove, new_session

    modele = os.environ.get('JOS_MODELE_DETOURAGE', 'u2net')
    session = new_session(modele)
    im = Image.open(entree)
    im = im.convert('RGB')
    # Détourage sur une image de travail raisonnable (mémoire limitée sur Render)
    max_cote = 800
    s = min(1.0, max_cote / max(im.size))
    travail = im.resize((max(1, int(im.width * s)), max(1, int(im.height * s))), Image.LANCZOS) if s < 1 else im
    cut = remove(travail, session=session, post_process_mask=True)
    masque = keep_sujet(np.array(cut.split()[-1]))
    alpha = Image.fromarray(masque, 'L').filter(ImageFilter.GaussianBlur(0.8))  # bord légèrement adouci
    if alpha.size != im.size:
        alpha = alpha.resize(im.size, Image.LANCZOS)
    fond = fond_neutre(*im.size)
    rendu = Image.composite(im, fond, alpha)
    if ext in ('.jpg', '.jpeg'):
        rendu.save(sortie, 'JPEG', quality=92, subsampling=0, optimize=True)
    elif ext == '.png':
        rendu.save(sortie, 'PNG', optimize=True)
    elif ext == '.webp':
        rendu.save(sortie, 'WEBP', quality=92)
    else:
        raise SystemExit(1)
    print('ok')


if __name__ == '__main__':
    try:
        main()
    except Exception as e:  # le site retombe sur la photo d'origine
        sys.stderr.write('detour: ' + str(e) + '\n')
        sys.exit(1)
