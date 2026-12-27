<?php
/**
 * Génération PDF (A4) des badges et diplômes JOSPIA 2026, côté serveur (GD + écriture PDF directe).
 *  - badges : 4 par page A4 (portrait, 2 x 2) ;
 *  - diplômes : 1 par page A4 (paysage).
 * Même mise en page que l'aperçu HTML (mêmes maquettes, mêmes coordonnées).
 */

const PDF_FONTS = __DIR__ . '/../assets/fonts/ttf/';
// Métriques verticales (ascendante, descendante) en fraction du corps, pour centrer comme le navigateur
const PDF_METRIQUES = [
    'barlow-latin-800-normal.ttf'              => [1.0, 0.2],
    'barlow-latin-700-normal.ttf'              => [1.0, 0.2],
    'barlow-semi-condensed-latin-700-normal.ttf' => [1.0, 0.2],
    'barlow-semi-condensed-latin-600-normal.ttf' => [1.0, 0.2],
    'anton-latin-400-normal.ttf'               => [1.1763, 0.3291],
    'tinos-latin-400-normal.ttf'               => [0.8911, 0.2163],
    'tinos-latin-700-normal.ttf'               => [0.8911, 0.2163],
];

function pdfPolice($nom) { return PDF_FONTS . $nom; }

/** Largeur (px) d'un texte avec espacement de lettres $ls (px). */
function pdfLargeurTexte($taille, $police, $texte, $ls = 0.0) {
    if ($texte === '') return 0;
    $b = imagettfbbox($taille, 0, pdfPolice($police), $texte);
    $l = max($b[2], $b[4]) - min($b[0], $b[6]);
    return $l + $ls * max(0, mb_strlen($texte, 'UTF-8') - 1);
}

/** Écrit un texte à partir de x, ligne de base y (avec ombre et espacement de lettres facultatifs). */
function pdfEcrire($img, $taille, $x, $y, $couleur, $police, $texte, $ls = 0.0) {
    $f = pdfPolice($police);
    if ($ls == 0.0) { imagettftext($img, $taille, 0, (int)round($x), (int)round($y), $couleur, $f, $texte); return; }
    $chars = preg_split('//u', $texte, -1, PREG_SPLIT_NO_EMPTY);
    $prefixe = '';
    foreach ($chars as $i => $c) {
        $dx = $i === 0 ? 0 : (pdfLargeurTexte($taille, $police, $prefixe . '|') - pdfLargeurTexte($taille, $police, '|')) + $ls * $i;
        imagettftext($img, $taille, 0, (int)round($x + $dx), (int)round($y), $couleur, $f, $c);
        $prefixe .= $c;
    }
}

function pdfBaseline($police, $taille, $centreY) {
    [$a, $d] = PDF_METRIQUES[$police];
    return $centreY + ($a - $d) / 2 * $taille;
}

/** Texte centré (ou aligné à gauche) dans une boîte, ajusté en largeur (équivaut à data-fit). */
function pdfTexteBoite($img, $S, $police, $tailleBase, $fit, $texte, $bx, $by, $bw, $bh, $couleur, $centre = true, $ls = 0.0, $ombre = null) {
    $taille = $tailleBase * $S;
    $l = pdfLargeurTexte($taille, $police, $texte, $ls * $S);
    $dispo = $bw * $S * $fit;
    if ($l > $dispo && $l > 0) { $taille *= $dispo / $l; $l = $dispo; }
    $x = $bx * $S + ($centre ? ($bw * $S - pdfLargeurTexte($taille, $police, $texte, $ls * $S)) / 2 : 0);
    $y = pdfBaseline($police, $taille, ($by + $bh / 2) * $S);
    if ($ombre) { pdfEcrire($img, $taille, $x, $y + 3 * $S, $ombre, $police, $texte, $ls * $S); }
    pdfEcrire($img, $taille, $x, $y, $couleur, $police, $texte, $ls * $S);
}

function pdfChargerImage($chemin) {
    $ext = strtolower(pathinfo($chemin, PATHINFO_EXTENSION));
    if ($ext === 'webp') return imagecreatefromwebp($chemin);
    if ($ext === 'png') return imagecreatefrompng($chemin);
    return imagecreatefromjpeg($chemin);
}

/** Photo du dossier uploads (ou de la base si le disque a été réinitialisé) sous forme de ressource GD, ou null. */
function pdfPhoto(PDO $pdo, $nom) {
    if (!$nom || !preg_match('/^[A-Za-z0-9._-]{1,120}$/', $nom)) return null;
    $donnees = null;
    $fichier = __DIR__ . '/../uploads/photos/' . $nom;
    if (is_file($fichier)) { $donnees = @file_get_contents($fichier); }
    if ($donnees === null || $donnees === false || $donnees === '') {
        try {
            photoTableBase($pdo);
            $st = $pdo->prepare("SELECT donnees FROM photos_stockees WHERE nom = ?");
            $st->execute([$nom]);
            $donnees = $st->fetchColumn();
        } catch (Throwable $e) { $donnees = null; }
    }
    if (!$donnees) return null;
    $im = @imagecreatefromstring($donnees);
    return $im ?: null;
}

/** Colle $src dans le rectangle (x,y,w,h) façon object-fit: cover avec object-position (px%, py%). */
function pdfCouvrir($dst, $src, $x, $y, $w, $h, $px, $py) {
    $sw = imagesx($src); $sh = imagesy($src);
    $r = max($w / $sw, $h / $sh);
    $cw = $w / $r; $ch = $h / $r;
    $sx = ($sw - $cw) * $px; $sy = ($sh - $ch) * $py;
    imagecopyresampled($dst, $src, (int)round($x), (int)round($y), (int)round($sx), (int)round($sy), (int)round($w), (int)round($h), (int)round($cw), (int)round($ch));
}

/** Photo cadrée automatiquement sur le visage dans le rectangle (x,y,w,h) ; sinon repli sur l'ancien cadrage "cover". */
function pdfPhotoCadree(PDO $pdo, $dst, $nom, $x, $y, $w, $h, $part) {
    $ph = pdfPhoto($pdo, $nom);
    if (!$ph) { pdfPlaceholderPhoto($dst, $x, $y, $w, $h); return; }
    $c = photoCadrage($pdo, $nom, $w / $h, $part);
    if ($c) {
        $sw = imagesx($ph); $sh = imagesy($ph);
        imagecopyresampled($dst, $ph, (int)round($x), (int)round($y), (int)round($c['x'] * $sw), (int)round($c['y'] * $sh), (int)round($w), (int)round($h), max(1, (int)round($c['w'] * $sw)), max(1, (int)round($c['h'] * $sh)));
    } else {
        [$fx, $fy] = photoFocus($pdo, $nom, $w / $h);
        pdfCouvrir($dst, $ph, $x, $y, $w, $h, $fx, $fy);
    }
    imagedestroy($ph);
}

function pdfToile($w, $h) {
    $im = imagecreatetruecolor($w, $h);
    imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));
    imagealphablending($im, true);
    return $im;
}

function pdfModele($toile, $fichier, $W, $H) {
    // Dossier de modèles alternatif (variantes de couleur de la présentation) – sinon modèles d'origine
    $dir = __DIR__ . '/../assets/img/modeles/';
    if (!empty($GLOBALS['pdfModelesDir']) && is_file($GLOBALS['pdfModelesDir'] . $fichier)) { $dir = $GLOBALS['pdfModelesDir']; }
    $m = pdfChargerImage($dir . $fichier);
    imagealphablending($toile, true);
    imagecopyresampled($toile, $m, 0, 0, 0, 0, $W, $H, imagesx($m), imagesy($m));
    imagedestroy($m);
}

function pdfPlaceholderPhoto($toile, $x, $y, $w, $h) {
    imagefilledrectangle($toile, (int)$x, (int)$y, (int)($x + $w), (int)($y + $h), imagecolorallocate($toile, 221, 226, 223));
    if (!empty($GLOBALS['pdfSilhouette'])) { // aperçu : silhouette neutre (présentation)
        $g = imagecolorallocate($toile, 178, 186, 181);
        imagefilledellipse($toile, (int)($x + $w / 2), (int)($y + $h * 0.36), (int)($w * 0.40), (int)($w * 0.46), $g);
        imagefilledellipse($toile, (int)($x + $w / 2), (int)($y + $h * 0.98), (int)($w * 0.95), (int)($h * 0.52), $g);
    }
}

/** Badge Séminariste (orange) 904 x 1280 -> image GD. */
function pdfBadgeSeminariste(PDO $pdo, array $s, $S = 2.0) {
    // Modèle orange 638 x 1016 (mise en page identique à .jos-badge-sem dans style.css)
    $W = (int)round(638 * $S); $H = (int)round(1016 * $S);
    $im = pdfToile($W, $H);
    pdfPhotoCadree($pdo, $im, $s['photo'] ?? '', 69 * $S, 376 * $S, 192 * $S, 265 * $S, 0.45);
    pdfModele($im, 'badge_seminariste.webp', $W, $H);
    $blanc = imagecolorallocate($im, 255, 255, 255);
    $t = josBadgeSeminaristeTextes($s);
    $b800 = 'barlow-latin-800-normal.ttf'; $b700 = 'barlow-latin-700-normal.ttf'; $semi = 'barlow-semi-condensed-latin-600-normal.ttf';
    if (!is_file(PDF_FONTS . $b700)) { $b700 = $b800; }
    if (!is_file(PDF_FONTS . $semi)) { $semi = 'barlow-semi-condensed-latin-700-normal.ttf'; }
    // [texte, police, corps, centre y, x, largeur, interlettre (em), centré]
    $zones = [
        [$t['nom'], $b800, 46, $t['prenoms'] === '' ? 418.7 : 467, 276, 310, 0.01, false],
        [$t['prenoms'], $b700, 30, 405, 276, 310, 0.0, false],
        [$t['matricule'], $b800, 42, 523, 276, 310, 0.04, false],
        [$t['dortoir'], $semi, 29, 575, 276, 310, 0.0, false],
        [$t['niveau'], $b800, 41, 713.5, 66, 198, 0.0, true],
    ];
    foreach ($zones as [$texte, $police, $corps, $cy, $x, $w, $lsEm, $centre]) {
        if ($texte === '') { continue; }
        $taille = $corps * $S; $ls = $lsEm * $taille;
        $l = pdfLargeurTexte($taille, $police, $texte, $ls);
        if ($l > $w * $S) { $taille *= ($w * $S) / $l; $ls = $lsEm * $taille; $l = pdfLargeurTexte($taille, $police, $texte, $ls); }
        $px = $x * $S + ($centre ? ($w * $S - $l) / 2 : 0);
        pdfEcrire($im, $taille, $px, pdfBaseline($police, $taille, $cy * $S), $blanc, $police, $texte, $ls);
    }
    return $im;
}


/** Texte doré (dégradé) sur 1 ou plusieurs lignes centrées en ($cx, $cy). */
function pdfTexteDore($im, $W, $H, array $lignes, $police, $taille, $cx, $cy) {
    $inter = 1.02 * $taille; $n = count($lignes);
    $maxL = 0;
    foreach ($lignes as $l) { $maxL = max($maxL, pdfLargeurTexte($taille, $police, $l, 0.01 * $taille)); }
    $tw = (int)ceil($maxL) + 12; $th = (int)ceil($n * $inter + $taille * 0.5);
    $x0 = (int)floor($cx - $tw / 2); $y0 = (int)floor($cy - $n * $inter / 2 - $taille * 0.15);
    if ($tw <= 0 || $th <= 0) return;
    $masque = imagecreatetruecolor($tw, $th);
    imagefill($masque, 0, 0, imagecolorallocate($masque, 0, 0, 0));
    $bl = imagecolorallocate($masque, 255, 255, 255);
    foreach ($lignes as $i => $l) {
        $lw = pdfLargeurTexte($taille, $police, $l, 0.01 * $taille);
        $centreLigne = $cy - $n * $inter / 2 + ($i + 0.5) * $inter;
        pdfEcrire($masque, $taille, ($tw - $lw) / 2, pdfBaseline($police, $taille, $centreLigne) - $y0, $bl, $police, $l, 0.01 * $taille);
    }
    for ($j = 0; $j < $th; $j++) {
        $t = $j / max(1, $th - 1);
        if ($t < 0.55) { $k = $t / 0.55; $r = 0xF0 + (0xD6 - 0xF0) * $k; $g = 0xCF + (0xA9 - 0xCF) * $k; $b = 0x73 + (0x3F - 0x73) * $k; }
        else { $k = ($t - 0.55) / 0.45; $r = 0xD6 + (0xB9 - 0xD6) * $k; $g = 0xA9 + (0x85 - 0xA9) * $k; $b = 0x3F + (0x26 - 0x3F) * $k; }
        for ($i2 = 0; $i2 < $tw; $i2++) {
            $a = imagecolorat($masque, $i2, $j) & 0xFF;
            if ($a < 4) continue;
            $px = $x0 + $i2; $py = $y0 + $j;
            if ($px < 0 || $py < 0 || $px >= $W || $py >= $H) continue;
            $dst = imagecolorat($im, $px, $py);
            $dr = ($dst >> 16) & 255; $dg = ($dst >> 8) & 255; $db = $dst & 255; $al = $a / 255;
            imagesetpixel($im, $px, $py, ((int)round($dr + ($r - $dr) * $al) << 16) | ((int)round($dg + ($g - $dg) * $al) << 8) | (int)round($db + ($b - $db) * $al));
        }
    }
    imagedestroy($masque);
}

/** Badge Commission (vert) 904 x 1280 -> image GD. */
function pdfBadgeCommission(PDO $pdo, array $m, $S = 2.0) {
    // Modèle orange 638 x 1016 (mise en page identique à .jos-badge dans style.css)
    $W = (int)round(638 * $S); $H = (int)round(1016 * $S);
    $im = pdfToile($W, $H);
    pdfPhotoCadree($pdo, $im, $m['photo'] ?? '', 20 * $S, 334 * $S, 222 * $S, 500 * $S, 0.5);
    pdfModele($im, 'badge_commission.webp', $W, $H);
    $mep = josBadgeCommissionMiseEnPage($m['nom_prenoms'], $m['commission']);
    $police = 'barlow-latin-800-normal.ttf';
    $blanc = imagecolorallocate($im, 255, 255, 255);
    $ombre = imagecolorallocatealpha($im, 130, 45, 0, 85);
    $x0 = 255 * $S; $dispo = 365 * $S;

    // Nom (une ligne, majuscules)
    $taille = 73 * $S; $ls = 0.01 * $taille;
    $l = pdfLargeurTexte($taille, $police, $mep['nom'], $ls);
    if ($l > $dispo) { $taille *= $dispo / $l; $ls = 0.01 * $taille; }
    $yn = pdfBaseline($police, $taille, ($mep['nt'] + 36.5) * $S);
    pdfEcrire($im, $taille, $x0, $yn + 2 * $S, $ombre, $police, $mep['nom'], $ls);
    pdfEcrire($im, $taille, $x0, $yn, $blanc, $police, $mep['nom'], $ls);

    // Prénoms (1 ou 2 lignes), taille commune ajustée à la ligne la plus large
    if ($mep['prenoms']) {
        $taille = $mep['prTaille'] * $S; $maxL = 0;
        foreach ($mep['prenoms'] as $t) { $maxL = max($maxL, pdfLargeurTexte($taille, $police, $t, 0.0)); }
        if ($maxL > $dispo) { $taille *= $dispo / $maxL; }
        foreach ($mep['prenoms'] as $i => $t) {
            $cy = ($mep['pt'] + ($i + 0.5) * $mep['prPas']) * $S;
            $yp = pdfBaseline($police, $taille, $cy);
            pdfEcrire($im, $taille, $x0, $yp + 2 * $S, $ombre, $police, $t, 0.0);
            pdfEcrire($im, $taille, $x0, $yp, $blanc, $police, $t, 0.0);
        }
    }

    // Commission : texte orange dans le bandeau blanc (centre 918, largeur 610)
    $lignes = $mep['com'];
    $taille = $mep['comTaille'] * $S; $maxL = 0;
    foreach ($lignes as $t) { $maxL = max($maxL, pdfLargeurTexte($taille, $police, $t, 0.01 * $taille)); }
    $dispoB = 610 * $S * 0.96;
    if ($maxL > $dispoB) { $taille *= $dispoB / $maxL; }
    $pas = 1.02 * $taille; $n = count($lignes);
    $bandeTop = (918 * $S) - $n * $pas / 2;
    $ls = 0.01 * $taille;
    foreach ($lignes as $i => $t) {
        $lw = pdfLargeurTexte($taille, $police, $t, $ls);
        $x = 14 * $S + (610 * $S - $lw) / 2;
        $yb = pdfBaseline($police, $taille, $bandeTop + ($i + 0.5) * $pas);
        $mx = (int)floor($x) - 4; $my = (int)floor($yb - $taille); $tw = (int)ceil($lw) + 10; $th = (int)ceil($taille * 1.3);
        if ($tw <= 0 || $th <= 0) continue;
        $masque = imagecreatetruecolor($tw, $th);
        imagefill($masque, 0, 0, imagecolorallocate($masque, 0, 0, 0));
        pdfEcrire($masque, $taille, $x - $mx, $yb - $my, imagecolorallocate($masque, 255, 255, 255), $police, $t, $ls);
        for ($j = 0; $j < $th; $j++) {
            $k = $j / max(1, $th - 1); // dégradé #F28B1E -> #EF6C12 (ou couleurs de variante)
            $c1 = $GLOBALS['pdfCommCouleur'][0] ?? [0xF2, 0x8B, 0x1E]; $c2 = $GLOBALS['pdfCommCouleur'][1] ?? [0xEF, 0x6C, 0x12];
            $r = $c1[0] + ($c2[0] - $c1[0]) * $k; $g = $c1[1] + ($c2[1] - $c1[1]) * $k; $bb = $c1[2] + ($c2[2] - $c1[2]) * $k;
            for ($i2 = 0; $i2 < $tw; $i2++) {
                $a = imagecolorat($masque, $i2, $j) & 0xFF;
                if ($a < 4) continue;
                $px = $mx + $i2; $py = $my + $j;
                if ($px < 0 || $py < 0 || $px >= $W || $py >= $H) continue;
                $dst = imagecolorat($im, $px, $py); $al = $a / 255;
                $dr = ($dst >> 16) & 255; $dg = ($dst >> 8) & 255; $db = $dst & 255;
                imagesetpixel($im, $px, $py, ((int)round($dr + ($r - $dr) * $al) << 16) | ((int)round($dg + ($g - $dg) * $al) << 8) | (int)round($db + ($bb - $db) * $al));
            }
        }
        imagedestroy($masque);
    }
    return $im;
}

/** Diplôme séminariste (doré) 1123 x 793. */
function pdfDiplomeSeminariste($nom, $S = 2.0) {
    $W = (int)round(1123 * $S); $H = (int)round(793 * $S);
    $im = pdfToile($W, $H);
    pdfModele($im, 'certificat_seminariste.jpg', $W, $H);
    $nc = $GLOBALS['pdfNomCouleur'] ?? [0, 0, 0];
    $noir = imagecolorallocate($im, $nc[0], $nc[1], $nc[2]);
    pdfTexteBoite($im, $S, 'anton-latin-400-normal.ttf', 52, 0.98, mb_strtoupper(josPrenomsNom($nom), 'UTF-8'), 190, 343, 750, 62, $noir, true, 0.52);
    return $im;
}

/** Diplôme commission (vert) 1280 x 904. */
function pdfDiplomeCommission($nom, $qualite, $S = 1.75) {
    $W = (int)round(1280 * $S); $H = (int)round(904 * $S);
    $im = pdfToile($W, $H);
    pdfModele($im, 'certificat.jpg', $W, $H);
    $noir = imagecolorallocate($im, 17, 17, 17);
    $nc = $GLOBALS['pdfNomCouleur'] ?? [17, 17, 17];
    $couleurNom = imagecolorallocate($im, $nc[0], $nc[1], $nc[2]);
    pdfTexteBoite($im, $S, 'barlow-latin-700-normal.ttf', 56, 0.98, mb_strtoupper(josPrenomsNom($nom), 'UTF-8'), 214, 378, 910, 54, $couleurNom, true, 56 * 0.03);

    // « (JOSPIA) en qualité de XXX , tenue » avec segments en gras
    $segments = [['(', 0], ['JOSPIA', 1], [')', 0], [' en qualité de ', 0], [mb_strtoupper($qualite, 'UTF-8'), 1], [' , tenue', 0]];
    $taille = 29.2 * $S;
    $mesure = function ($t) use ($segments) {
        $w = 0;
        foreach ($segments as [$txt, $gras]) { $w += pdfLargeurTexte($t, $gras ? 'tinos-latin-700-normal.ttf' : 'tinos-latin-400-normal.ttf', $txt . '|') - pdfLargeurTexte($t, $gras ? 'tinos-latin-700-normal.ttf' : 'tinos-latin-400-normal.ttf', '|'); }
        return $w;
    };
    $l = $mesure($taille);
    $dispo = 1000 * $S * 0.96;
    if ($l > $dispo) { $taille *= $dispo / $l; $l = $mesure($taille); }
    $x = 140 * $S + (1000 * $S - $l) / 2;
    $y = pdfBaseline('tinos-latin-400-normal.ttf', $taille, (493 + 17) * $S);
    foreach ($segments as [$txt, $gras]) {
        $p = $gras ? 'tinos-latin-700-normal.ttf' : 'tinos-latin-400-normal.ttf';
        pdfEcrire($im, $taille, $x, $y, $noir, $p, $txt);
        $x += pdfLargeurTexte($taille, $p, $txt . '|') - pdfLargeurTexte($taille, $p, '|');
    }
    return $im;
}

/* ------------------------------------------------------------------ */
/*  Écriture PDF en flux (mémoire constante, même pour des centaines de badges)  */
/* ------------------------------------------------------------------ */
class PdfFlux {
    private $pos = 0;
    private $offsets = [];
    private $pages = [];
    private $prochain = 3; // 1 = catalogue, 2 = arbre des pages
    private $sortie;

    public function __construct($nomFichier) {
        while (ob_get_level()) { ob_end_clean(); }
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $nomFichier . '"');
        header('Cache-Control: private, no-store');
        $this->ecrire("%PDF-1.4\n%\xE2\xE3\xCF\xD3\n");
    }
    private function ecrire($s) { echo $s; $this->pos += strlen($s); }
    private function objet($id, $corps) { $this->offsets[$id] = $this->pos; $this->ecrire($id . " 0 obj\n" . $corps . "\nendobj\n"); }

    /** $images : liste de [jpegBinaire, largeurPx, hauteurPx, x, y, w, h] (en points, origine en haut à gauche). */
    public function page($largeurPt, $hauteurPt, array $images, array $traits = []) {
        $xobj = ''; $contenu = '';
        foreach ($images as $k => $im) {
            [$jpeg, $wpx, $hpx, $x, $y, $w, $h] = $im;
            $idImg = $this->prochain++;
            $this->offsets[$idImg] = $this->pos;
            $this->ecrire($idImg . " 0 obj\n<< /Type /XObject /Subtype /Image /Width $wpx /Height $hpx /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($jpeg) . " >>\nstream\n");
            $this->ecrire($jpeg);
            $this->ecrire("\nendstream\nendobj\n");
            $xobj .= "/Im$k $idImg 0 R ";
            $yb = $hauteurPt - $y - $h;
            $contenu .= sprintf("q %.3F 0 0 %.3F %.3F %.3F cm /Im%d Do Q\n", $w, $h, $x, $yb, $k);
        }
        if ($traits) {
            $contenu .= "q 0.75 G 0.4 w [4 3] 0 d\n";
            foreach ($traits as [$x1, $y1, $x2, $y2]) { $contenu .= sprintf("%.2F %.2F m %.2F %.2F l S\n", $x1, $hauteurPt - $y1, $x2, $hauteurPt - $y2); }
            $contenu .= "Q\n";
        }
        $idC = $this->prochain++;
        $this->objet($idC, "<< /Length " . strlen($contenu) . " >>\nstream\n" . $contenu . "endstream");
        $idP = $this->prochain++;
        $this->objet($idP, sprintf("<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /XObject << %s>> >> /Contents %d 0 R >>", $largeurPt, $hauteurPt, $xobj, $idC));
        $this->pages[] = $idP;
        flush();
    }

    public function fin() {
        $kids = implode(' ', array_map(function ($i) { return $i . ' 0 R'; }, $this->pages));
        $this->objet(2, "<< /Type /Pages /Kids [ $kids ] /Count " . count($this->pages) . " >>");
        $this->objet(1, "<< /Type /Catalog /Pages 2 0 R >>");
        $xref = $this->pos;
        $n = $this->prochain;
        $this->ecrire("xref\n0 $n\n0000000000 65535 f \n");
        for ($i = 1; $i < $n; $i++) { $this->ecrire(sprintf("%010d 00000 n \n", $this->offsets[$i])); }
        $this->ecrire("trailer\n<< /Size $n /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n");
    }
}

function pdfJpeg($im, $qualite = 88) {
    ob_start();
    imageinterlace($im, false);
    imagejpeg($im, null, $qualite);
    return ob_get_clean();
}

/**
 * Badges : 4 par page A4 (2 x 2, cases A6 de 105 x 148,5 mm), ou 6 par page (2 x 3) avec $parPage = 6 ; repères de découpe en pointillés.
 * $generateur : fonction(array $ligne) => ressource GD ; $lignes : liste de lignes SQL.
 */
function pdfBadgesA4(array $lignes, callable $generateur, $nomFichier, $lr = 904, $hr = 1280, $parPage = 4) {
    @set_time_limit(600);
    @ini_set('memory_limit', '512M');
    $pdf = new PdfFlux($nomFichier);
    $A4w = 595.28; $A4h = 841.89;
    // 2 colonnes ; 2 rangées (4 par page) ou 3 rangées (6 par page)
    $rangees = intdiv($parPage, 2);
    $cw = $A4w / 2; $ch = $A4h / $rangees;
    $marge = 12; // points
    $guides = [[$cw, 0, $cw, $A4h]];
    for ($r = 1; $r < $rangees; $r++) { $guides[] = [0, $r * $ch, $A4w, $r * $ch]; }
    foreach (array_chunk($lignes, $parPage) as $groupe) {
        $images = [];
        foreach ($groupe as $i => $ligne) {
            $im = $generateur($ligne);
            $wpx = imagesx($im); $hpx = imagesy($im);
            $jpeg = pdfJpeg($im);
            imagedestroy($im);
            $col = $i % 2; $rang = intdiv($i, 2);
            // badge centré dans sa case
            $h = $ch - 2 * $marge; $w = $h * $lr / $hr;
            if ($w > $cw - 2 * $marge) { $w = $cw - 2 * $marge; $h = $w * $hr / $lr; }
            $x = $col * $cw + ($cw - $w) / 2;
            $y = $rang * $ch + ($ch - $h) / 2;
            $images[] = [$jpeg, $wpx, $hpx, $x, $y, $w, $h];
        }
        $pdf->page($A4w, $A4h, $images, $guides);
    }
    if (!$lignes) { $pdf->page($A4w, $A4h, []); }
    $pdf->fin();
    exit;
}

/** Diplôme(s) : une page A4 paysage par diplôme, image plein cadre. */
function pdfDiplomesA4(array $lignes, callable $generateur, $nomFichier) {
    @set_time_limit(600);
    @ini_set('memory_limit', '512M');
    $pdf = new PdfFlux($nomFichier);
    $w = 841.89; $h = 595.28;
    foreach ($lignes as $ligne) {
        $im = $generateur($ligne);
        $wpx = imagesx($im); $hpx = imagesy($im);
        $jpeg = pdfJpeg($im, 90);
        imagedestroy($im);
        $pdf->page($w, $h, [[$jpeg, $wpx, $hpx, 0, 0, $w, $h]]);
    }
    if (!$lignes) { $pdf->page($w, $h, []); }
    $pdf->fin();
    exit;
}

/* ------------------------------------------------------------------ */
/*  Bulletin de notes : 2 par page A4 (cases A5 paysage, 1240 x 877 px)  */
/* ------------------------------------------------------------------ */
function pdfBulletin(PDO $pdo, array $s) {
    require_once __DIR__ . '/bulletin_calcul.php';
    // Feuille A4 portrait à 150 dpi, reprise de la maquette officielle du bulletin
    $W = 1240; $H = 1754; $k = $W / 210;
    $mm = function ($v) use ($k) { return (int)round($v * $k); };
    $im = pdfToile($W, $H);
    imageantialias($im, true);
    $vert = imagecolorallocate($im, 30, 107, 58); $vertF = imagecolorallocate($im, 15, 77, 38);
    $claire = imagecolorallocate($im, 232, 243, 236); $noir = imagecolorallocate($im, 17, 17, 17);
    $gris = imagecolorallocate($im, 120, 120, 120); $blanc = imagecolorallocate($im, 255, 255, 255);
    $orange = imagecolorallocate($im, 247, 127, 0); $rouge = imagecolorallocate($im, 192, 57, 43);
    $dossier = __DIR__ . '/../assets/img/bulletin/';

    // Texte centré (ou aligné) dans une zone, réduit si trop large
    $ecrire = function ($texte, $police, $taille, $x, $yBase, $couleur, $zone, $align = 'centre') use ($im) {
        $t = $taille;
        while ($t > 12 && pdfLargeurTexte($t, $police, $texte) > $zone) $t--;
        $l = pdfLargeurTexte($t, $police, $texte);
        $xx = $align === 'centre' ? $x - $l / 2 : ($align === 'droite' ? $x - $l : $x);
        pdfEcrire($im, $t, $xx, $yBase, $couleur, $police, $texte);
        return $l;
    };

    // Bande verte à gauche
    imagefilledrectangle($im, 0, 0, $mm(8), $H, $vert);

    // En-tête : logo AEEMCI, texte centré, logo JOSPIA sur fond vert foncé
    $ae = imagecreatefrompng($dossier . 'aeemci.png');
    $aw = $mm(33); $ah = (int)round($aw * imagesy($ae) / imagesx($ae));
    imagecopyresampled($im, $ae, $mm(22), $mm(12), 0, 0, $aw, $ah, imagesx($ae), imagesy($ae));
    imagedestroy($ae);
    $bx = $mm(156); $by = $mm(12); $bw = $mm(40); $bh = $mm(26);
    imagefilledrectangle($im, $bx, $by, $bx + $bw, $by + $bh, $vertF);
    $jo = imagecreatefrompng($dossier . 'jospia.png');
    $jh = $bh - $mm(4); $jw = (int)round($jh * imagesx($jo) / imagesy($jo));
    if ($jw > $bw - $mm(4)) { $jw = $bw - $mm(4); $jh = (int)round($jw * imagesy($jo) / imagesx($jo)); }
    imagecopyresampled($im, $jo, $bx + ($bw - $jw) / 2, $by + ($bh - $jh) / 2, 0, 0, $jw, $jh, imagesx($jo), imagesy($jo));
    imagedestroy($jo);
    $cx = $mm(106.5);
    $ecrire('AEEMCI', 'tinos-latin-700-normal.ttf', 30, $cx, $mm(18), $vert, $mm(94));
    $ecrire('Association des Élèves et Étudiants Musulmans de Côte d\'Ivoire', 'tinos-latin-400-normal.ttf', 22, $cx, $mm(23), $noir, $mm(94));
    $ecrire('Secrétariat Régional Abidjan Nord', 'tinos-latin-400-normal.ttf', 22, $cx, $mm(28), $noir, $mm(94));
    $ecrire('Sous-Comités Anyama 1&2', 'tinos-latin-400-normal.ttf', 22, $cx, $mm(33), $noir, $mm(94));
    $or = imagecreatefrompng($dossier . 'ornement.png');
    $ow = $mm(62); $oh = (int)round($ow * imagesy($or) / imagesx($or));
    imagecopyresampled($im, $or, $cx - $ow / 2, $mm(39), 0, 0, $ow, $oh, imagesx($or), imagesy($or));
    imagedestroy($or);

    // Titre et sous-titre
    $ecrire('BULLETIN DE NOTES – JOSPIA 2026', 'tinos-latin-700-normal.ttf', 52, $cx, $mm(56), $vert, $mm(176));
    $ecrire('15e édition des Journées Spirituelles Islamiques d\'Anyama', 'tinos-latin-400-normal.ttf', 27, $cx, $mm(66), $noir, $mm(176));

    // Identité : photo à gauche, puis Nom et prénoms / Classe / Matricule
    $x0 = $mm(22); $x1 = $mm(196);
    $xPhoto1 = $mm(68); $xLab1 = $mm(102);
    $yId = $mm(72); $hRow = $mm(13); $hId = $hRow * 3;
    $photo = pdfPhoto($pdo, $s['photo'] ?? '');
    if ($photo) {
        pdfCouvrir($im, $photo, $x0, $yId, $xPhoto1 - $x0, $hId, 0.5, 0.25);
        imagedestroy($photo);
    } else {
        $ecrire('PHOTO', 'tinos-latin-700-normal.ttf', 22, ($x0 + $xPhoto1) / 2, $yId + $hId / 2 - $mm(3), $gris, $xPhoto1 - $x0 - 10);
        $ecrire('du séminariste', 'tinos-latin-400-normal.ttf', 19, ($x0 + $xPhoto1) / 2, $yId + $hId / 2 + $mm(3), $gris, $xPhoto1 - $x0 - 10);
        $ecrire('(3,5 × 4,5 cm)', 'tinos-latin-400-normal.ttf', 17, ($x0 + $xPhoto1) / 2, $yId + $hId / 2 + $mm(7), $gris, $xPhoto1 - $x0 - 10);
    }
    imagerectangle($im, $x0, $yId, $xPhoto1, $yId + $hId, $vert);
    $ident = [
        ['Nom et prénoms', (string)$s['nom_prenoms']],
        ['Classe', $s['niveau_affecte'] ? (string)$s['niveau_affecte'] : '—'],
        ['Matricule', (string)($s['matricule'] ?? '')],
    ];
    foreach ($ident as $i => [$lib, $val]) {
        $yr = $yId + $i * $hRow;
        imagefilledrectangle($im, $xPhoto1, $yr, $xLab1, $yr + $hRow, $claire);
        imagerectangle($im, $xPhoto1, $yr, $x1, $yr + $hRow, $vert);
        $cy = $yr + $hRow / 2;
        $ecrire($lib, 'tinos-latin-700-normal.ttf', 23, $xPhoto1 + $mm(3), pdfBaseline('tinos-latin-700-normal.ttf', 23, $cy), $noir, $xLab1 - $xPhoto1 - $mm(5), 'gauche');
        $ecrire($val, 'tinos-latin-700-normal.ttf', 25, $xLab1 + $mm(3), pdfBaseline('tinos-latin-700-normal.ttf', 25, $cy), $noir, $x1 - $xLab1 - $mm(6), 'gauche');
    }
    imagerectangle($im, $x0, $yId, $x1, $yId + $hId, $vert);

    // Tableau des notes : Matière | Note/20 | Coef. | Note×Coef. | Appréciation
    $lignes = bulletinLignes($pdo, $s);
    $moy = bulletinMoyenne($lignes);
    [$rang, $nbClasses] = bulletinRang($pdo, $s['id'], $moy);
    $totalCoef = array_sum(array_column($lignes, 'coef'));
    $totalProduit = 0.0; foreach ($lignes as $l) { if ($l['produit'] !== null) $totalProduit += $l['produit']; }
    $fmtN = function ($v) { return rtrim(rtrim(number_format((float)$v, 2, ',', ''), '0'), ','); };
    $largeurs = [62, 24, 20, 30, 38];
    $colX = [$x0];
    foreach ($largeurs as $lg) { $colX[] = $colX[count($colX) - 1] + $mm($lg); }
    $yT = $mm(127); $hEnt = $mm(10); $hRow2 = $mm(13); $hTot = $mm(11);
    imagefilledrectangle($im, $x0, $yT, $x1, $yT + $hEnt, $vert);
    $entetes = ['Matière', 'Note / 20', 'Coef.', 'Note × Coef.', 'Appréciation'];
    foreach ($entetes as $i => $t) {
        $cx2 = $i === 0 ? $colX[0] + $mm(3) : ($colX[$i] + $colX[$i + 1]) / 2;
        $ecrire($t, 'tinos-latin-700-normal.ttf', 22, $cx2, pdfBaseline('tinos-latin-700-normal.ttf', 22, $yT + $hEnt / 2), $blanc, $largeurs[$i] * $k - $mm(4), $i === 0 ? 'gauche' : 'centre');
    }
    $yR = $yT + $hEnt;
    foreach ($lignes as $l) {
        imagerectangle($im, $x0, $yR, $x1, $yR + $hRow2, $vert);
        $cy = $yR + $hRow2 / 2;
        $base = pdfBaseline('tinos-latin-700-normal.ttf', 23, $cy);
        $ecrire($l['nom'], 'tinos-latin-700-normal.ttf', 23, $colX[0] + $mm(3), $base, $noir, $mm(58), 'gauche');
        if ($l['sur20'] !== null) {
            [$app, $coul] = appreciationNote($l['sur20']);
            $c = $coul === 'vert' ? $vert : ($coul === 'or' ? $orange : $rouge);
            $ecrire($fmtN($l['sur20']), 'tinos-latin-400-normal.ttf', 24, ($colX[1] + $colX[2]) / 2, $base, $noir, $mm(22));
            $ecrire($fmtN($l['coef']), 'tinos-latin-400-normal.ttf', 24, ($colX[2] + $colX[3]) / 2, $base, $noir, $mm(18));
            $ecrire($fmtN($l['produit']), 'tinos-latin-400-normal.ttf', 24, ($colX[3] + $colX[4]) / 2, $base, $noir, $mm(28));
            $ecrire($app, 'tinos-latin-700-normal.ttf', 21, ($colX[4] + $colX[5]) / 2, $base, $c, $mm(36));
        } else {
            $ecrire('—', 'tinos-latin-400-normal.ttf', 24, ($colX[1] + $colX[2]) / 2, $base, $gris, $mm(22));
            $ecrire('—', 'tinos-latin-400-normal.ttf', 24, ($colX[2] + $colX[3]) / 2, $base, $gris, $mm(18));
            $ecrire('—', 'tinos-latin-400-normal.ttf', 24, ($colX[3] + $colX[4]) / 2, $base, $gris, $mm(28));
        }
        for ($i = 1; $i < 5; $i++) { imageline($im, $colX[$i], $yR, $colX[$i], $yR + $hRow2, $vert); }
        $yR += $hRow2;
    }
    // ligne TOTAL
    imagefilledrectangle($im, $x0, $yR, $x1, $yR + $hTot, $claire);
    imagerectangle($im, $x0, $yR, $x1, $yR + $hTot, $vert);
    $baseT = pdfBaseline('tinos-latin-700-normal.ttf', 23, $yR + $hTot / 2);
    $ecrire('TOTAL', 'tinos-latin-700-normal.ttf', 23, $colX[0] + $mm(3), $baseT, $noir, $mm(58), 'gauche');
    $ecrire($fmtN($totalCoef), 'tinos-latin-700-normal.ttf', 24, ($colX[2] + $colX[3]) / 2, $baseT, $noir, $mm(18));
    if ($moy !== null) { $ecrire($fmtN($totalProduit), 'tinos-latin-700-normal.ttf', 24, ($colX[3] + $colX[4]) / 2, $baseT, $noir, $mm(28)); }
    for ($i = 1; $i < 5; $i++) { imageline($im, $colX[$i], $yT + $hEnt, $colX[$i], $yR + $hTot, $vert); }
    $yR += $hTot;

    // Moyenne générale et rang
    $yM = $yR + $mm(7); $hM = $mm(14); $xMil = $mm(127);
    imagefilledrectangle($im, $x0, $yM, $x1, $yM + $hM, $claire);
    imagerectangle($im, $x0, $yM, $x1, $yM + $hM, $vert);
    imageline($im, $xMil, $yM, $xMil, $yM + $hM, $vert);
    $baseM = pdfBaseline('tinos-latin-700-normal.ttf', 25, $yM + $hM / 2);
    $ecrire('MOYENNE GÉNÉRALE :   ' . ($moy !== null ? $fmtN($moy) : '………') . ' / 20', 'tinos-latin-700-normal.ttf', 25, $x0 + $mm(4), $baseM, $noir, $xMil - $x0 - $mm(6), 'gauche');
    $ecrire('RANG :   ' . ($rang !== null ? $rang . ' / ' . $nbClasses : '……… / ………'), 'tinos-latin-700-normal.ttf', 25, $xMil + $mm(4), $baseM, $noir, $x1 - $xMil - $mm(6), 'gauche');

    // Observations de la commission (zone à remplir)
    $yO = $yM + $hM + $mm(7); $hO = $mm(36);
    imagerectangle($im, $x0, $yO, $x1, $yO + $hO, $vert);
    $ecrire('Observations de la commission :', 'tinos-latin-700-normal.ttf', 22, $x0 + $mm(3), $yO + $mm(7), $noir, $mm(150), 'gauche');

    // Signature
    $sig = 'La Commission Scientifique';
    $yS = $yO + $hO + $mm(10);
    $lS = $ecrire($sig, 'tinos-latin-700-normal.ttf', 23, $x1, $yS, $noir, $mm(100), 'droite');
    imagefilledrectangle($im, $x1 - $lS, $yS + $mm(1.5), $x1, $yS + $mm(1.5) + 2, $noir);

    // Pied de page
    imagefilledrectangle($im, $x0, $mm(279), $x1, $mm(279) + 3, $noir);
    $ecrire('COMMISSION SCIENTIFIQUE JOSPIA : Concevoir pour former, innover pour transformer !', 'tinos-latin-400-normal.ttf', 19, $x1, $mm(284), $noir, $mm(170), 'droite');
    return $im;
}

/** Bulletins : 2 par feuille A4 paysage (côte à côte, format A5 portrait), repère de découpe au milieu. */
function pdfBulletinsA4(PDO $pdo, array $lignes, $nomFichier) {
    @set_time_limit(600);
    @ini_set('memory_limit', '512M');
    $pdf = new PdfFlux($nomFichier);
    $A4w = 595.28; $A4h = 841.89; // A4 portrait : un bulletin par feuille
    foreach ($lignes as $s) {
        $im = pdfBulletin($pdo, $s);
        $wpx = imagesx($im); $hpx = imagesy($im);
        $jpeg = pdfJpeg($im, 90); imagedestroy($im);
        $pdf->page($A4w, $A4h, [[$jpeg, $wpx, $hpx, 0, 0, $A4w, $A4h]], []);
    }
    if (!$lignes) { $pdf->page($A4w, $A4h, []); }
    $pdf->fin();
    exit;
}

/* ------------------------------------------------------------------ */
/*  Rapports journaliers : PDF A4 portrait (pagination automatique)      */
/* ------------------------------------------------------------------ */
class PdfRapport {
    private $W = 1654; private $H = 2339; // A4 à 200 dpi
    private $im; private $y; private $pdf; private $page = 0; private $titre; private $sous;
    private $c = [];
    const MARGE = 120;

    public function __construct(PdfFlux $pdf, $titre, $sousTitre) {
        $this->pdf = $pdf; $this->titre = $titre; $this->sous = $sousTitre;
        $this->nouvellePage();
    }
    private function couleurs() {
        $i = $this->im;
        $this->c = ['vertF' => imagecolorallocate($i, 6, 83, 47), 'vert' => imagecolorallocate($i, 11, 138, 78), 'orange' => imagecolorallocate($i, 247, 127, 0),
            'noir' => imagecolorallocate($i, 30, 38, 33), 'gris' => imagecolorallocate($i, 100, 112, 105), 'ligne' => imagecolorallocate($i, 214, 226, 219),
            'teinte' => imagecolorallocate($i, 235, 247, 240), 'blanc' => imagecolorallocate($i, 255, 255, 255)];
    }
    private function nouvellePage() {
        if ($this->im) { $this->cloturer(); }
        $this->im = pdfToile($this->W, $this->H);
        imageantialias($this->im, true);
        $this->couleurs();
        $this->page++;
        $c = $this->c; $W = $this->W;
        imagefilledrectangle($this->im, 0, 0, (int)($W / 3), 12, $c['orange']);
        imagefilledrectangle($this->im, (int)($W * 2 / 3), 0, $W, 12, $c['vert']);
        if ($this->debut) {
            $this->debut = false;
            $ent = imagecreatefrompng(__DIR__ . '/../assets/img/bulletin_entete.png');
            $ew = 1000; $eh = (int)round($ew * imagesy($ent) / imagesx($ent));
            imagecopyresampled($this->im, $ent, (int)(($W - $ew) / 2), 50, 0, 0, $ew, $eh, imagesx($ent), imagesy($ent));
            imagedestroy($ent);
            $this->y = 50 + $eh + 28;
            imagefilledrectangle($this->im, (int)($W / 2 - 220), $this->y, (int)($W / 2 - 1), $this->y + 6, $c['orange']);
            imagefilledrectangle($this->im, (int)($W / 2), $this->y, (int)($W / 2 + 220), $this->y + 6, $c['vert']);
            $this->y += 50;
        } else {
            pdfEcrire($this->im, 24, self::MARGE, 70, $c['gris'], 'tinos-latin-400-normal.ttf', $this->titre . ($this->sous !== '' ? ' - ' . $this->sous : ''));
            $this->y = 120;
        }
    }
    private function cloturer() {
        $c = $this->c;
        $pied = (defined('EVENT_FULL') ? EVENT_FULL : 'JOSPIA') . ' - page ' . $this->page;
        $fw = pdfLargeurTexte(22, 'tinos-latin-400-normal.ttf', $pied);
        pdfEcrire($this->im, 22, ($this->W - $fw) / 2, $this->H - 60, $c['gris'], 'tinos-latin-400-normal.ttf', $pied);
        $this->pdf->page(595.28, 841.89, [[pdfJpeg($this->im, 88), $this->W, $this->H, 0, 0, 595.28, 841.89]]);
        imagedestroy($this->im);
        $this->im = null;
    }
    private function place($h) {
        if ($this->y + $h > $this->H - 130) { $this->nouvellePage(); }
    }
    /** Découpe un texte (avec retours à la ligne) en lignes tenant dans $largeur. */
    private function lignes($texte, $police, $taille, $largeur) {
        $res = [];
        foreach (preg_split('/\R/u', (string)$texte) as $para) {
            $mots = preg_split('/\s+/u', trim($para), -1, PREG_SPLIT_NO_EMPTY);
            if (!$mots) { $res[] = ''; continue; }
            $ligne = '';
            foreach ($mots as $m) {
                $test = $ligne === '' ? $m : $ligne . ' ' . $m;
                if (pdfLargeurTexte($taille, $police, $test) <= $largeur) { $ligne = $test; }
                else { if ($ligne !== '') $res[] = $ligne; $ligne = $m; }
            }
            $res[] = $ligne;
        }
        return $res;
    }
    private $nb = 0; private $debut = true;
    private function dateFr($d) {
        $m = ['janvier','février','mars','avril','mai','juin','juillet','août','septembre','octobre','novembre','décembre'];
        $t = strtotime($d);
        return (int)date('j', $t) . ((int)date('j', $t) === 1 ? 'er' : '') . ' ' . $m[(int)date('n', $t) - 1] . ' ' . date('Y', $t);
    }
    /** Écrit un paragraphe justifié (dernière ligne alignée à gauche). */
    private function paragrapheJustifie($texte, $taille, $x, $largeur, $retrait = 0, $interligne = 1.55) {
        $police = 'tinos-latin-400-normal.ttf'; $pas = (int)round($taille * 1.5 * $interligne / 1.5 * 1.0);
        foreach (preg_split('/\R/u', (string)$texte) as $para) {
            $mots = preg_split('/\s+/u', trim($para), -1, PREG_SPLIT_NO_EMPTY);
            if (!$mots) { $this->y += (int)($pas / 2); continue; }
            $lignes = []; $cur = []; $premiere = true;
            foreach ($mots as $m) {
                $lw = $largeur - ($premiere ? $retrait : 0);
                $test = $cur ? implode(' ', $cur) . ' ' . $m : $m;
                if ($cur && pdfLargeurTexte($taille, $police, $test) > $lw) { $lignes[] = [$cur, $premiere]; $cur = [$m]; $premiere = false; }
                else { $cur[] = $m; }
            }
            if ($cur) { $lignes[] = [$cur, $premiere]; }
            $n = count($lignes);
            foreach ($lignes as $i => [$ws, $prem]) {
                $this->place($pas + 10);
                $x0 = $x + ($prem ? $retrait : 0); $lw = $largeur - ($prem ? $retrait : 0);
                $base = $this->y + $taille;
                if ($i < $n - 1 && count($ws) > 1) {
                    $tot = 0; $wl = [];
                    foreach ($ws as $w) { $l = pdfLargeurTexte($taille, $police, $w); $wl[] = $l; $tot += $l; }
                    $gap = ($lw - $tot) / (count($ws) - 1); $cx = $x0;
                    foreach ($ws as $k => $w) { pdfEcrire($this->im, $taille, $cx, $base, $this->c['noir'], $police, $w); $cx += $wl[$k] + $gap; }
                } else {
                    pdfEcrire($this->im, $taille, $x0, $base, $this->c['noir'], $police, implode(' ', $ws));
                }
                $this->y += $pas;
            }
            $this->y += (int)($pas * 0.35);
        }
    }
    /** Un rapport = une lettre (une nouvelle page pour chaque rapport suivant). */
    public function rapport(array $r, $avecCommission = false) {
        $W = $this->W; $m = 170; $lw = $W - 2 * $m;
        if ($this->nb++ > 0) { $this->debut = true; $this->nouvellePage(); }
        $c = $this->c; $f = 'tinos-latin-400-normal.ttf'; $fb = 'tinos-latin-700-normal.ttf';
        // lieu et date, à droite
        $lieu = 'Abidjan, le ' . $this->dateFr($r['created_at'] ?: $r['date_rapport']);
        pdfEcrire($this->im, 30, $W - $m - pdfLargeurTexte(30, $f, $lieu), $this->y + 30, $c['noir'], $f, $lieu);
        $this->y += 70;
        // expéditeur / destinataire
        $com = (string)$r['commission'];
        pdfEcrire($this->im, 30, $m, $this->y + 30, $c['vertF'], $fb, 'Commission ' . $com);
        $this->y += 42;
        $admin = normaliserCommission($com) === 'ADMINISTRATION';
        if (!$admin) { pdfEcrire($this->im, 28, $m, $this->y + 28, $c['gris'], $f, 'Responsable : ' . ($r['auteur_nom'] ?: '-')); }
        $this->y += 70;
        $dest = ['À l\'attention de', 'Monsieur le Responsable du Comité d\'organisation', 'JOSPIA'];
        $dx = (int)($W / 2) - 20;
        pdfEcrire($this->im, 26, $dx, $this->y + 26, $c['gris'], $f, $dest[0]);
        pdfEcrire($this->im, 28, $dx, $this->y + 70, $c['noir'], $fb, 'Messieurs les Managers généraux');
        $this->y += 160;
        // objet
        $obj = 'Objet : Rapport journalier du ' . $this->dateFr($r['date_rapport']);
        imagefilledrectangle($this->im, $m, $this->y, $m + 8, $this->y + 56, $c['orange']);
        pdfEcrire($this->im, 32, $m + 26, pdfBaseline('barlow-latin-700-normal.ttf', 32, $this->y + 28), $c['vertF'], 'barlow-latin-700-normal.ttf', $obj);
        $this->y += 56 + 14;
        imageline($this->im, $m, $this->y, $W - $m, $this->y, $c['ligne']);
        $this->y += 40;
        pdfEcrire($this->im, 30, $m, $this->y + 30, $c['noir'], $f, 'Messieurs,');
        $this->y += 66;
        $this->paragrapheJustifie('Nous avons l\'honneur de vous rendre compte du déroulement des activités de la commission ' . $com . ' pour la journée du ' . $this->dateFr($r['date_rapport']) . '.', 30, $m, $lw, 90);
        $this->y += 10;
        foreach ([['1. Activités réalisées', 'activites'], ['2. Difficultés rencontrées', 'difficultes'], ['3. Prévisions et besoins', 'previsions']] as [$lib, $cle]) {
            $t = trim((string)($r[$cle] ?? ''));
            if ($t === '') continue;
            $this->place(150);
            pdfEcrire($this->im, 31, $m, $this->y + 31, $c['vertF'], $fb, $lib);
            $this->y += 58;
            $this->paragrapheJustifie($t, 30, $m, $lw, 90);
            $this->y += 8;
        }
        $this->y += 10;
        $this->paragrapheJustifie('Veuillez agréer, Messieurs, l\'expression de nos salutations distinguées.', 30, $m, $lw, 90);
        $this->place(170);
        $this->y += 24;
        $sig = (string)($r['auteur_nom'] ?: ('Commission ' . $com));
        $sx = $W - $m - 700;
        pdfEcrire($this->im, 28, $sx, $this->y + 28, $c['gris'], $f, 'Le responsable de la commission ' . $com . ',');
        if (!$admin) {
            pdfEcrire($this->im, 32, $sx, $this->y + 110, $c['noir'], $fb, $sig);
            imagefilledrectangle($this->im, $sx, $this->y + 124, $sx + 520, $this->y + 128, $c['orange']);
        } else { imagefilledrectangle($this->im, $sx, $this->y + 48, $sx + 520, $this->y + 52, $c['orange']); }
        $this->y += 150;
    }
    public function fin() {
        if (!$this->im) return;
        $this->cloturer();
    }
}

/** Télécharge un PDF de rapports : $rapports = lignes de rapports_journaliers (chaque ligne contient 'commission'). */
function pdfRapportsDocument(array $rapports, $titre, $sousTitre, $nomFichier, $avecCommission = false) {
    @set_time_limit(300);
    @ini_set('memory_limit', '512M');
    $pdf = new PdfFlux($nomFichier);
    $doc = new PdfRapport($pdf, $titre, $sousTitre);
    foreach ($rapports as $r) { $doc->rapport($r, $avecCommission); }
    if (!$rapports) { /* page vide avec message */ }
    $doc->fin();
    $pdf->fin();
    exit;
}

/* ------------------------------------------------------------------ */
/*  Reçu de paiement : 1 page A4 (entête, attestation justifiée, détails, QR code)  */
/* ------------------------------------------------------------------ */
function pdfRecu(array $s, array $recu, $nomFichier) {
    require_once __DIR__ . '/qrcode_php.php';
    $W = 1654; $H = 2339; $M = 140; $R = 'tinos-latin-400-normal.ttf'; $B = 'tinos-latin-700-normal.ttf';
    $im = pdfToile($W, $H); imageantialias($im, true);
    $vertF = imagecolorallocate($im, 6, 83, 47); $vert = imagecolorallocate($im, 11, 138, 78); $orange = imagecolorallocate($im, 247, 127, 0);
    $noir = imagecolorallocate($im, 30, 38, 33); $gris = imagecolorallocate($im, 100, 112, 105); $ligne = imagecolorallocate($im, 214, 226, 219); $blanc = imagecolorallocate($im, 255, 255, 255);
    imagefilledrectangle($im, 0, 0, (int)($W / 3), 12, $orange); imagefilledrectangle($im, (int)($W * 2 / 3), 0, $W, 12, $vert);
    // entête
    $ent = imagecreatefrompng(__DIR__ . '/../assets/img/bulletin_entete.png');
    $ew = 1000; $eh = (int)round($ew * imagesy($ent) / imagesx($ent));
    imagecopyresampled($im, $ent, (int)(($W - $ew) / 2), 50, 0, 0, $ew, $eh, imagesx($ent), imagesy($ent)); imagedestroy($ent);
    $y = 50 + $eh + 28;
    imagefilledrectangle($im, (int)($W / 2 - 220), $y, (int)($W / 2 - 1), $y + 6, $orange); imagefilledrectangle($im, (int)($W / 2), $y, (int)($W / 2 + 220), $y + 6, $vert);
    $y += 70;
    // titre
    $t = 'REÇU DE PAIEMENT'; $tw = pdfLargeurTexte(60, $B, $t);
    pdfEcrire($im, 60, ($W - $tw) / 2, $y + 50, $vertF, $B, $t); $y += 85;
    $sub = defined('EVENT_FULL') ? EVENT_FULL : 'JOSPIA'; $sw = pdfLargeurTexte(28, $R, $sub);
    pdfEcrire($im, 28, ($W - $sw) / 2, $y + 20, $gris, $R, $sub); $y += 55;
    $numRecu = 'R-' . str_pad((string)$recu['id'], 5, '0', STR_PAD_LEFT);
    $dateRecu = $recu['date_validation'] ?: $recu['updated_at'];
    $dateTxt = date('d/m/Y à H:i', strtotime($dateRecu));
    $montant = number_format((int)$recu['montant'], 0, ',', ' ') . ' FCFA';
    // pastille PAYÉ
    $pt = 'PAYÉ'; $pw = pdfLargeurTexte(34, $B, $pt);
    imagefilledrectangle($im, (int)(($W - $pw) / 2 - 40), $y, (int)(($W + $pw) / 2 + 40), $y + 70, $vert);
    pdfEcrire($im, 34, ($W - $pw) / 2, $y + 50, $blanc, $B, $pt); $y += 130;
    // attestation justifiée (segments en gras possibles via ** )
    $texte = "La commission Finance atteste avoir reçu de **" . $s['nom_prenoms'] . "**, matricule **" . $s['matricule'] . "**, la somme de **" . $montant
        . "** au titre des frais d'inscription aux " . $sub . ". Ce paiement a été vérifié et validé le " . $dateTxt . ". Le présent reçu est délivré pour servir et valoir ce que de droit.";
    $taille = 34; $largeur = $W - 2 * $M; $inter = 58;
    $mots = []; $gras = false;
    foreach (preg_split('/(\*\*)/', $texte, -1, PREG_SPLIT_DELIM_CAPTURE) as $morceau) {
        if ($morceau === '**') { $gras = !$gras; continue; }
        foreach (preg_split('/\s+/u', trim($morceau), -1, PREG_SPLIT_NO_EMPTY) as $m) { $mots[] = [$m, $gras ? $B : $R]; }
    }
    $lignes = []; $cour = []; $cw = 0; $esp = pdfLargeurTexte($taille, $R, 'a a') - pdfLargeurTexte($taille, $R, 'aa');
    foreach ($mots as $m) {
        $w = pdfLargeurTexte($taille, $m[1], $m[0]);
        if ($cour && $cw + $esp + $w > $largeur) { $lignes[] = [$cour, false]; $cour = []; $cw = 0; }
        $cw += ($cour ? $esp : 0) + $w; $cour[] = [$m[0], $m[1], $w];
    }
    if ($cour) $lignes[] = [$cour, true];
    foreach ($lignes as [$l, $derniere]) {
        $tot = 0; foreach ($l as $m) $tot += $m[2];
        $n = count($l); $gap = ($derniere || $n < 2) ? $esp : ($largeur - $tot) / ($n - 1);
        $x = $M;
        foreach ($l as $m) { pdfEcrire($im, $taille, $x, $y + 40, $noir, $m[1], $m[0]); $x += $m[2] + $gap; }
        $y += $inter;
    }
    $y += 40;
    // détails
    $det = [['N° de reçu', $numRecu], ['Date de validation', $dateTxt], ['Nom et prénoms', $s['nom_prenoms']], ['Matricule', $s['matricule']],
        ['Sous-comité / Section', trim(($s['anyama'] ?? '') . ' - ' . ($s['section'] ?? ''), ' -')], ['Dortoir', (string)($s['dortoir'] ?? '')], ['Contact', (string)($s['contact'] ?? '')],
        ['Mode de paiement', 'Espèces']];
    if (($recu['reference_transaction'] ?? '') !== '' && strpos($recu['reference_transaction'], 'ESPECES-') !== 0) $det[] = ['ID transaction', $recu['reference_transaction']];
    $det[] = ['Montant payé', $montant]; $det[] = ['Validé par', (string)($recu['valideur'] ?? '') ?: 'Commission Finance'];
    imagefilledrectangle($im, $M, $y, $W - $M, $y + 3, $ligne);
    foreach ($det as [$k, $v]) {
        $y += 66;
        pdfEcrire($im, 30, $M + 10, $y, $gris, $R, $k); pdfEcrire($im, 32, $M + 520, $y, $noir, $B, (string)$v);
        imagefilledrectangle($im, $M, $y + 22, $W - $M, $y + 24, $ligne);
    }
    $y += 90;
    // QR code
    $qr = QRCode::getMinimumQRCode('JOSPIA:' . $recu['code_recu'], QR_ERROR_CORRECT_LEVEL_M);
    $nb = $qr->getModuleCount(); $cell = 12; $q = $nb * $cell; $qx = (int)(($W - $q) / 2);
    imagefilledrectangle($im, $qx - 20, $y - 20, $qx + $q + 20, $y + $q + 20, $blanc);
    for ($r = 0; $r < $nb; $r++) for ($c = 0; $c < $nb; $c++) if ($qr->isDark($r, $c)) imagefilledrectangle($im, $qx + $c * $cell, $y + $r * $cell, $qx + ($c + 1) * $cell - 1, $y + ($r + 1) * $cell - 1, $noir);
    $y += $q + 60;
    $nt = 'Présentez ce QR code à la commission Finance pour vérification.'; $nw = pdfLargeurTexte(26, $R, $nt);
    pdfEcrire($im, 26, ($W - $nw) / 2, $y, $gris, $R, $nt);
    $pied = $sub . ' - ' . $numRecu; $fw = pdfLargeurTexte(22, $R, $pied);
    pdfEcrire($im, 22, ($W - $fw) / 2, $H - 60, $gris, $R, $pied);
    $pdf = new PdfFlux($nomFichier);
    $pdf->page(595.28, 841.89, [[pdfJpeg($im, 90), $W, $H, 0, 0, 595.28, 841.89]]);
    $pdf->fin();
    exit;
}

/* ------------------------------------------------------------------ */
/*  Fiche d'inscription du séminariste : 1 page A4 (entête, photo, informations, dortoir, QR code)  */
/* ------------------------------------------------------------------ */
function pdfFiche(PDO $pdo, array $s, $nomFichier) {
    require_once __DIR__ . '/qrcode_php.php';
    $W = 1654; $H = 2339; $M = 140; $R = 'tinos-latin-400-normal.ttf'; $B = 'tinos-latin-700-normal.ttf';
    $im = pdfToile($W, $H); imageantialias($im, true);
    $vertF = imagecolorallocate($im, 6, 83, 47); $vert = imagecolorallocate($im, 11, 138, 78); $orange = imagecolorallocate($im, 247, 127, 0);
    $noir = imagecolorallocate($im, 30, 38, 33); $gris = imagecolorallocate($im, 100, 112, 105); $ligne = imagecolorallocate($im, 214, 226, 219);
    $blanc = imagecolorallocate($im, 255, 255, 255); $rouge = imagecolorallocate($im, 200, 30, 30);
    imagefilledrectangle($im, 0, 0, (int)($W / 3), 12, $orange); imagefilledrectangle($im, (int)($W * 2 / 3), 0, $W, 12, $vert);
    $ent = imagecreatefrompng(__DIR__ . '/../assets/img/bulletin_entete.png');
    $ew = 1000; $eh = (int)round($ew * imagesy($ent) / imagesx($ent));
    imagecopyresampled($im, $ent, (int)(($W - $ew) / 2), 50, 0, 0, $ew, $eh, imagesx($ent), imagesy($ent)); imagedestroy($ent);
    $y = 50 + $eh + 28;
    imagefilledrectangle($im, (int)($W / 2 - 220), $y, (int)($W / 2 - 1), $y + 6, $orange); imagefilledrectangle($im, (int)($W / 2), $y, (int)($W / 2 + 220), $y + 6, $vert);
    $y += 70;
    $t = "FICHE D'INSCRIPTION - SÉMINARISTE"; $tw = pdfLargeurTexte(48, $B, $t);
    pdfEcrire($im, 48, ($W - $tw) / 2, $y + 40, $vertF, $B, $t); $y += 75;
    $sub = defined('EVENT_FULL') ? EVENT_FULL : 'JOSPIA'; $sw = pdfLargeurTexte(28, $R, $sub);
    pdfEcrire($im, 28, ($W - $sw) / 2, $y + 20, $gris, $R, $sub); $y += 70;
    // photo à droite
    $yDebut = $y; $px = $W - $M - 300;
    $ph = pdfPhoto($pdo, $s['photo'] ?? '');
    if ($ph) { pdfCouvrir($im, $ph, $px, $y, 300, 380, 0.5, 0.3); imagedestroy($ph); }
    else { pdfPlaceholderPhoto($im, $px, $y, 300, 380); }
    $det = [['Matricule', $s['matricule']], ['Nom et prénoms', $s['nom_prenoms']], ['Genre', $s['genre']], ['Âge', $s['age'] . ' ans'], ["Niveau d'études", $s['niveau_etude']],
        ['Sous-comité', $s['anyama']], ['Section', $s['section']], ['Lieu de résidence', $s['lieu_residence']], ['Contact', $s['contact']],
        ['Maladie / allergie', trim($s['maladie'] . ($s['maladie_autre'] ? ' - ' . $s['maladie_autre'] : ''))],
        ["Contact d'urgence", $s['parent_nom'] . ' (' . $s['parent_lien'] . ') - ' . $s['parent_contact']]];
    if (!empty($s['test_complete'])) $det[] = ["Test d'entrée", $s['note_test'] . '/20 - Niveau ' . $s['niveau_affecte']];
    foreach ($det as [$k, $v]) {
        $y += 62;
        pdfEcrire($im, 28, $M + 10, $y, $gris, $R, $k);
        $v = (string)$v; $taille = 31; $maxw = $W - $M - 320 - ($M + 480);
        if ($y < $yDebut + 400) { $maxw = $px - 30 - ($M + 480); }
        while ($taille > 18 && pdfLargeurTexte($taille, $B, $v) > $maxw) $taille--;
        pdfEcrire($im, $taille, $M + 480, $y, $noir, $B, $v);
        imagefilledrectangle($im, $M, $y + 20, $y < $yDebut + 400 ? $px - 30 : $W - $M, $y + 22, $ligne);
    }
    $y += 90;
    // dortoir
    imagefilledrectangle($im, $M, $y, $W - $M, $y + 120, $vertF);
    $l = 'DORTOIR ATTRIBUÉ'; pdfEcrire($im, 26, $M + 30, $y + 45, $blanc, $R, $l);
    $d = (string)($s['dortoir'] ?: 'Non attribué'); pdfEcrire($im, 48, $M + 30, $y + 100, $blanc, $B, $d);
    $y += 160;
    // identifiants de connexion (tant que le mot de passe initial n'a pas été changé)
    try {
        $stI = $pdo->prepare("SELECT identifiant, mdp_initial FROM comptes WHERE seminariste_id = ? AND role = 'seminariste' AND mdp_initial IS NOT NULL LIMIT 1");
        $stI->execute([$s['id']]);
        if ($ids = $stI->fetch()) {
            imagefilledrectangle($im, $M, $y, $W - $M, $y + 3, $ligne);
            pdfEcrire($im, 28, $M + 10, $y + 55, $gris, $R, 'Identifiant de connexion'); pdfEcrire($im, 34, $M + 480, $y + 55, $noir, $B, (string)$ids['identifiant']);
            pdfEcrire($im, 28, $M + 10, $y + 115, $gris, $R, 'Mot de passe'); pdfEcrire($im, 34, $M + 480, $y + 115, $noir, $B, (string)$ids['mdp_initial']);
            imagefilledrectangle($im, $M, $y + 135, $W - $M, $y + 138, $ligne);
            $y += 175;
        }
    } catch (Throwable $e) {}
    $y += 30;
    // QR
    $qr = QRCode::getMinimumQRCode(urlVerificationFiche($pdo, $s['id']), QR_ERROR_CORRECT_LEVEL_M);
    $nb = $qr->getModuleCount(); $cell = 10; $q = $nb * $cell; $qx = (int)(($W - $q) / 2);
    for ($r = 0; $r < $nb; $r++) for ($c = 0; $c < $nb; $c++) if ($qr->isDark($r, $c)) imagefilledrectangle($im, $qx + $c * $cell, $y + $r * $cell, $qx + ($c + 1) * $cell - 1, $y + ($r + 1) * $cell - 1, $noir);
    $y += $q + 55;
    $nt = 'Scannez ce QR code : vert = payé, rouge = refusé'; $nw = pdfLargeurTexte(26, $R, $nt); pdfEcrire($im, 26, ($W - $nw) / 2, $y, $gris, $R, $nt);
    $y += 60;
    $st = statutPaiementSeminariste($pdo, $s['id']);
    $lab = $st === 'validé' ? 'Paiement validé' : ($st === 'rejeté' ? 'Paiement rejeté' : 'Paiement en attente');
    $lw = pdfLargeurTexte(32, $B, $lab); pdfEcrire($im, 32, ($W - $lw) / 2, $y, $st === 'validé' ? $vert : $rouge, $B, $lab);
    $pied = $sub . ' - ' . $s['matricule']; $fw = pdfLargeurTexte(22, $R, $pied); pdfEcrire($im, 22, ($W - $fw) / 2, $H - 60, $gris, $R, $pied);
    $pdf = new PdfFlux($nomFichier);
    $pdf->page(595.28, 841.89, [[pdfJpeg($im, 90), $W, $H, 0, 0, 595.28, 841.89]]);
    $pdf->fin();
    exit;
}

/* ------------------------------------------------------------------ */
/*  Tickets de paiement avec souche (4 par page A4, à découper)        */
/* ------------------------------------------------------------------ */

/** Un ticket (souche à gauche, ticket à droite) 1680 x 570 px -> image GD. $t : ['code' => 'KI001', 'numero' => 1]. Modèle « e » retenu. */
function pdfTicket(array $t) {
    require_once __DIR__ . '/qrcode_php.php';
    $W = 1680; $H = 570; $XP = 600; // $XP : ligne de découpe entre la souche et le ticket
    $R = 'tinos-latin-400-normal.ttf'; $B = 'tinos-latin-700-normal.ttf'; $BA = 'barlow-latin-800-normal.ttf';
    $im = pdfToile($W, $H); imageantialias($im, true);
    $vertF = imagecolorallocate($im, 6, 83, 47); $vert = imagecolorallocate($im, 11, 138, 78); $orange = imagecolorallocate($im, 247, 127, 0);
    $noir = imagecolorallocate($im, 30, 38, 33); $gris = imagecolorallocate($im, 100, 112, 105); $blanc = imagecolorallocate($im, 255, 255, 255);
    // cadre + bandes
    imagesetthickness($im, 5); imagerectangle($im, 4, 4, $W - 5, $H - 5, $vert); imagesetthickness($im, 1);
    imagefilledrectangle($im, 5, 5, $XP - 12, 16, $orange); imagefilledrectangle($im, $XP + 12, 5, $W - 6, 16, $vert);
    imagefilledrectangle($im, 5, $H - 17, $XP - 12, $H - 6, $vert); imagefilledrectangle($im, $XP + 12, $H - 17, $W - 6, $H - 6, $vert);
    // découpe pointillée
    for ($y = 24; $y < $H - 14; $y += 18) { imagefilledrectangle($im, $XP - 1, $y, $XP + 1, $y + 8, $gris); }
    // Entête (logos AEEMCI/JOSPIA) et grand logo JOSPIA 2026 – 15ème édition, extraits de la maquette
    $src = imagecreatefrompng(__DIR__ . '/../assets/img/ticket_entete.png');
    $ex = imagesx($src); $ey = imagesy($src);
    $ent = imagecreatetruecolor($ex, $ey); imagefill($ent, 0, 0, imagecolorallocate($ent, 255, 255, 255));
    imagealphablending($ent, true); imagecopy($ent, $src, 0, 0, 0, 0, $ex, $ey); imagedestroy($src);
    $penteH = (int)round($ey * 0.205);        // hauteur de la pastille d'entête (en haut de la maquette)
    $logoY0 = (int)round($ey * 0.25); $logoH = $ey - $logoY0; // grand logo (en dessous)
    $code = (string)$t['code'];
    $ti = ticketInfoCode($code);
    // Le QR code ouvre le formulaire d'inscription du site : la personne qui achète le ticket scanne et s'inscrit.
    $qrTexte = urlSite() . '/inscription_seminariste';

    // Ligne à remplir : libellé suivi d'un pointillé jusqu'à $xFin
    $champ = function ($libelle, $x, $y, $xFin, $taille) use ($im, $noir, $gris, $B) {
        pdfEcrire($im, $taille, $x, $y, $noir, $B, $libelle . ' :');
        $lx = $x + pdfLargeurTexte($taille, $B, $libelle . ' :') + 12;
        for ($px = $lx; $px < $xFin; $px += 10) { imagefilledrectangle($im, (int)$px, $y + 4, (int)$px + 4, $y + 5, $gris); }
    };

    // ---------- SOUCHE (conservée par l'organisation) ----------
    $sw = 520; $sh = (int)round($sw * $penteH / $ex);
    imagecopyresampled($im, $ent, 28, 30, 0, 0, $sw, $sh, $ex, $penteH);
    pdfEcrire($im, 30, 30, 160, $orange, $BA, 'SOUCHE - À CONSERVER');
    pdfEcrire($im, 36, 30, 212, $vertF, $BA, 'N° ' . $code);
    pdfEcrire($im, 18, 30, 246, $orange, $B, '15e ÉDITION · SOUCHE ' . $ti['serie'] . ' n° ' . $ti['souche'] . '/' . TICKETS_SOUCHES_PAR_SERIE, 2);
    $y = 282;
    foreach (['Nom', 'Prénoms', 'Contact', "Contact d'un parent", 'Date de paiement'] as $lib) {
        $champ($lib, 30, $y, $XP - 30, 19);
        $y += 50;
    }

    // ---------- TICKET (remis à la personne, vendu) ----------
    $mx = $XP + 50; $mw = $W - $mx - 40;
    $hw = 420; $hh = (int)round($hw * $penteH / $ex);
    imagecopyresampled($im, $ent, $mx, 26, 0, 0, $hw, $hh, $ex, $penteH);
    // grand logo en haut à droite + 15e ÉDITION
    $lw = 400; $lh = (int)round($lw * $logoH / $ex);
    imagecopyresampled($im, $ent, $W - 40 - $lw, 20, 0, $logoY0, $lw, $lh, $ex, $logoH);
    $ed = '15e ÉDITION'; $edw = pdfLargeurTexte(34, $BA, $ed, 3);
    pdfEcrire($im, 34, $W - 40 - $lw + ($lw - $edw) / 2, 20 + $lh + 36, $vert, $BA, $ed, 3);
    // bandeau orange
    imagefilledrectangle($im, $mx, 92, $mx + 548, 92 + 56, $orange);
    $tt = 'TICKET JOSPIA 2026'; $tw = pdfLargeurTexte(37, $BA, $tt, 3);
    pdfEcrire($im, 37, $mx + (548 - $tw) / 2, 92 + 42, $blanc, $BA, $tt, 3);
    $m1 = number_format(FRAIS_PARTICIPATION, 0, ',', ' ') . ' FCFA';
    pdfEcrire($im, 22, $mx, 184, $gris, $B, 'Prix du ticket');
    pdfEcrire($im, 58, $mx, 258, $vertF, $BA, $m1);
    $mois = defined('EVENT_MOIS_ANNEE') ? mb_strtolower(EVENT_MOIS_ANNEE, 'UTF-8') : 'décembre 2026';
    pdfEcrire($im, 20, $mx, 300, $noir, $R, 'Du ' . (defined('EVENT_JOUR_DEBUT') ? EVENT_JOUR_DEBUT : '22') . ' au ' . (defined('EVENT_JOUR_FIN') ? EVENT_JOUR_FIN : '28') . ' ' . $mois);
    $lt = 'Lieu : ' . EVENT_LIEU; // calé à droite de la date, avant le QR code
    pdfEcrire($im, 13, 1478 - pdfLargeurTexte(13, $R, $lt), 298, $gris, $R, $lt);
    // QR code (lien du site) + numéro codé, en bas à droite
    $qr = QRCode::getMinimumQRCode($qrTexte, QR_ERROR_CORRECT_LEVEL_M);
    $nb = $qr->getModuleCount(); $cell = max(3, (int)floor(152 / $nb)); $q = $nb * $cell;
    $qx = $W - 40 - $q; $qy = 304;
    for ($r = 0; $r < $nb; $r++) for ($c = 0; $c < $nb; $c++) if ($qr->isDark($r, $c)) imagefilledrectangle($im, $qx + $c * $cell, $qy + $r * $cell, $qx + ($c + 1) * $cell - 1, $qy + ($r + 1) * $cell - 1, $noir);
    $sc = 'Scannez pour vous inscrire'; $scw = pdfLargeurTexte(13, $R, $sc);
    pdfEcrire($im, 13, $qx + ($q - $scw) / 2, $qy + $q + 22, $vert, $R, $sc);
    $cw = pdfLargeurTexte(18, $BA, 'N° ' . $code);
    pdfEcrire($im, 18, $W - 40 - $cw, $qy + $q + 52, $vertF, $BA, 'N° ' . $code);
    // champs à remplir par l'acheteur
    $xFin = $W - 40 - $q - 30;
    $champ('Nom et prénoms', $mx, 352, $xFin, 22);
    $champ('Contact', $mx, 424, $mx + 440, 22);
    $champ('Date', $mx + 490, 424, $xFin, 22);
    pdfEcrire($im, 14, $mx, 523, $gris, $R, "Ticket vendu " . $m1 . ". Un ticket = un participant. À présenter à la commission Finance.");
    imagedestroy($ent);
    return $im;
}

/** Couverture d'une souche au MÊME FORMAT QUE LE TICKET (1680 x 570 px). $n : 1 = 1re de couverture, 2 = 2e, 3 = 3e, 4 = 4e. $codes : les 20 codes de la souche. */
function pdfCouverture($n, array $codes) {
    require_once __DIR__ . '/qrcode_php.php';
    $W = 1680; $H = 570; $XP = 600;
    $R = 'tinos-latin-400-normal.ttf'; $B = 'tinos-latin-700-normal.ttf'; $BA = 'barlow-latin-800-normal.ttf';
    $im = pdfToile($W, $H); imageantialias($im, true);
    $vertF = imagecolorallocate($im, 6, 83, 47); $vert = imagecolorallocate($im, 11, 138, 78); $orange = imagecolorallocate($im, 247, 127, 0);
    $noir = imagecolorallocate($im, 30, 38, 33); $gris = imagecolorallocate($im, 100, 112, 105); $blanc = imagecolorallocate($im, 255, 255, 255);
    $creme = imagecolorallocate($im, 255, 244, 230);
    $premier = (string)$codes[0]; $dernier = (string)$codes[count($codes) - 1];
    $ti = ticketInfoCode($premier); $serie = $ti['serie'];
    $m1 = number_format(FRAIS_PARTICIPATION, 0, ',', ' ') . ' FCFA';
    $totalF = number_format(FRAIS_PARTICIPATION * count($codes), 0, ',', ' ') . ' FCFA';
    // cadre + bandes (comme le ticket)
    imagesetthickness($im, 5); imagerectangle($im, 4, 4, $W - 5, $H - 5, $vert); imagesetthickness($im, 1);
    imagefilledrectangle($im, 5, 5, (int)($W / 3), 16, $orange); imagefilledrectangle($im, (int)($W * 2 / 3), 5, $W - 6, 16, $vert);
    imagefilledrectangle($im, 5, $H - 17, (int)($W / 3), $H - 6, $vert); imagefilledrectangle($im, (int)($W * 2 / 3), $H - 17, $W - 6, $H - 6, $orange);
    $src = imagecreatefrompng(__DIR__ . '/../assets/img/ticket_entete.png');
    $ex = imagesx($src); $ey = imagesy($src);
    $ent = imagecreatetruecolor($ex, $ey); imagefill($ent, 0, 0, imagecolorallocate($ent, 255, 255, 255));
    imagealphablending($ent, true); imagecopy($ent, $src, 0, 0, 0, 0, $ex, $ey); imagedestroy($src);
    $penteH = (int)round($ey * 0.205); $logoY0 = (int)round($ey * 0.25); $logoH = $ey - $logoY0;
    $entete = function ($x, $y, $w) use ($im, $ent, $ex, $penteH) { $h = (int)round($w * $penteH / $ex); imagecopyresampled($im, $ent, $x, $y, 0, 0, $w, $h, $ex, $penteH); return $h; };
    $logo = function ($x, $y, $w) use ($im, $ent, $ex, $logoY0, $logoH) { $h = (int)round($w * $logoH / $ex); imagecopyresampled($im, $ent, $x, $y, 0, $logoY0, $w, $h, $ex, $logoH); return $h; };
    $centreX = function ($taille, $x0, $x1, $y, $coul, $police, $texte, $ls = 0) use ($im) { $w = pdfLargeurTexte($taille, $police, $texte, $ls); pdfEcrire($im, $taille, $x0 + ($x1 - $x0 - $w) / 2, $y, $coul, $police, $texte, $ls); };
    $etiq = function ($txt) use ($im, $W, $H, $gris, $R) { $w = pdfLargeurTexte(13, $R, $txt); pdfEcrire($im, 13, $W - 30 - $w, $H - 28, $gris, $R, $txt); };
    $champ = function ($lib, $x, $y, $xFin, $t) use ($im, $noir, $gris, $B) { pdfEcrire($im, $t, $x, $y, $noir, $B, $lib . ' :'); for ($px = $x + pdfLargeurTexte($t, $B, $lib . ' :') + 12; $px < $xFin; $px += 10) imagefilledrectangle($im, (int)$px, $y + 4, (int)$px + 4, $y + 5, $gris); };

    if ($n === 1) {            // ---------- 1re de couverture ----------
        $entete(28, 30, 520);
        pdfEcrire($im, 30, 30, 160, $orange, $BA, 'CARNET DE TICKETS');
        $w = pdfLargeurTexte(150, $BA, $serie, 8); pdfEcrire($im, 150, 30, 330, $vertF, $BA, $serie, 8);
        pdfEcrire($im, 30, 30 + $w + 40, 262, $orange, $BA, 'SOUCHE n° ' . $ti['souche'] . '/' . TICKETS_SOUCHES_PAR_SERIE);
        pdfEcrire($im, 24, 30 + $w + 40, 310, $noir, $BA, $premier . ' à ' . $dernier, 2);
        pdfEcrire($im, 18, 30, 380, $gris, $B, count($codes) . ' tickets × ' . $m1 . ' = ' . $totalF);
        $champ('Responsable du carnet', 30, 450, $XP - 30, 20); $champ('Remis le', 30, 510, $XP - 30, 20);
        for ($y = 24; $y < $H - 14; $y += 18) { imagefilledrectangle($im, $XP - 1, $y, $XP + 1, $y + 8, $gris); }
        $mx = $XP + 50; $lw = 560; $lh = $logo($W - 40 - $lw, 20, $lw);
        imagefilledrectangle($im, $mx, 70, $mx + 330, 70 + 56, $orange); pdfEcrire($im, 28, $mx + 22, 70 + 40, $blanc, $BA, 'JOSPIA 2026', 3);
        pdfEcrire($im, 22, $mx, 190, $gris, $B, '15e ÉDITION');
        pdfEcrire($im, 20, $mx, 250, $noir, $R, 'Du 22 au 28 décembre 2026');
        pdfEcrire($im, 15, $mx, 280, $gris, $R, 'Lieu : ' . EVENT_LIEU);
        pdfEcrire($im, 20, $mx, 440, $vertF, $BA, 'JOSPIA, votre formation, notre priorité !');
        pdfEcrire($im, 18, $mx, 480, $orange, $BA, 'AEEMCI, pour une identité islamique !');
        $etiq('1re de couverture');
    } elseif ($n === 2) {      // ---------- 2e de couverture ----------
        $entete(28, 30, 420);
        imagefilledrectangle($im, 30, 110, $W - 40, 110 + 50, $orange); $centreX(30, 30, $W - 40, 110 + 36, $blanc, $BA, "MODE D'EMPLOI DU CARNET", 4);
        $pts = [
            "1. Ce carnet contient " . count($codes) . " tickets ($premier à $dernier) : utilisez-les dans l'ordre.",
            "2. Chaque ticket est vendu $m1. Un ticket = un participant.",
            "3. À la vente, remplissez la SOUCHE (nom, prénoms, contact, contact d'un parent, date de paiement), puis le TICKET.",
            "4. Détachez le ticket au pointillé et remettez-le à l'acheteur ; la souche reste dans le carnet.",
            "5. L'acheteur scanne le QR code du ticket pour s'inscrire sur le site.",
            "6. Ne jamais remettre un ticket sans souche remplie. Tout ticket perdu ou abîmé est signalé à la commission Finance.",
            "7. Remettez l'argent encaissé, le carnet et les tickets non vendus à la commission Finance.",
        ];
        $y = 215; $maxw = $W - 140;
        foreach ($pts as $txt) {
            $l = ''; $mots = explode(' ', $txt);
            foreach ($mots as $mot) { $essai = $l === '' ? $mot : $l . ' ' . $mot; if (pdfLargeurTexte(19, $R, $essai) > $maxw) { pdfEcrire($im, 19, 50, $y, $noir, $R, $l); $y += 28; $l = $mot; } else { $l = $essai; } }
            pdfEcrire($im, 19, 50, $y, $noir, $R, $l); $y += 44;
        }
        $etiq('2e de couverture · Carnet ' . $serie . ' n° ' . $ti['souche'] . '/' . TICKETS_SOUCHES_PAR_SERIE);
    } elseif ($n === 3) {      // ---------- 3e de couverture ----------
        $entete(28, 24, 300);
        imagefilledrectangle($im, 350, 30, $W - 40, 30 + 40, $orange); $centreX(24, 350, $W - 40, 30 + 29, $blanc, $BA, 'FICHE DE SUIVI · ' . $premier . ' à ' . $dernier, 3);
        $colW = (int)(($W - 80 - 30) / 2); $rows = 10; $hr = 36; $y0 = 98;
        foreach ([0, 1] as $c) {
            $x0 = 40 + $c * ($colW + 30); $x1 = $x0 + $colW; $cx = [$x0, $x0 + 100, $x0 + 440, $x0 + 580, $x1];
            imagefilledrectangle($im, $x0, $y0, $x1, $y0 + $hr, $vertF);
            foreach (['N°', "Nom de l'acheteur", 'Date', 'Payé'] as $i => $t) pdfEcrire($im, 14, $cx[$i] + 8, $y0 + 26, $blanc, $BA, $t);
            for ($r = 0; $r < $rows; $r++) {
                $yy = $y0 + $hr + $r * $hr; if ($r % 2 === 0) imagefilledrectangle($im, $x0, $yy, $x1, $yy + $hr, $creme);
                pdfEcrire($im, 15, $cx[0] + 8, $yy + 26, $vertF, $BA, (string)$codes[$c * $rows + $r]);
                imagerectangle($im, $cx[3] + 40, $yy + 9, $cx[3] + 62, $yy + 31, $gris);
            }
            imagesetthickness($im, 2);
            foreach ($cx as $xx) imageline($im, $xx, $y0, $xx, $y0 + $hr * ($rows + 1), $gris);
            for ($r = 0; $r <= $rows + 1; $r++) imageline($im, $x0, $y0 + $r * $hr, $x1, $y0 + $r * $hr, $gris);
            imagesetthickness($im, 1);
        }
        pdfEcrire($im, 17, 40, 536, $noir, $B, 'Tickets vendus : ...... / ' . count($codes) . '    Montant remis à la Finance : ................ FCFA    Date de remise : ............');
        $etiq('3e de couverture');
    } else {                   // ---------- 4e de couverture ----------
        $entete(28, 30, 520);
        $lw = 520; $logo(30, 130, $lw);
        for ($y = 24; $y < $H - 14; $y += 18) { imagefilledrectangle($im, $XP - 1, $y, $XP + 1, $y + 8, $gris); }
        $mx = $XP + 50;
        pdfEcrire($im, 36, $mx, 120, $vertF, $BA, 'JOSPIA, votre formation, notre priorité !');
        pdfEcrire($im, 32, $mx, 180, $orange, $BA, 'AEEMCI, pour une identité islamique !');
        imagefilledrectangle($im, $mx, 215, $mx + 300, 221, $orange);
        pdfEcrire($im, 20, $mx, 275, $noir, $R, 'Du 22 au 28 décembre 2026');
        pdfEcrire($im, 16, $mx, 308, $gris, $R, 'Lieu : ' . EVENT_LIEU);
        pdfEcrire($im, 16, $mx, 360, $gris, $R, 'Secrétariat Régional Abidjan Nord · Sous-comités Anyama 1 & 2');
        $qr = QRCode::getMinimumQRCode(urlSite() . '/inscription_seminariste', QR_ERROR_CORRECT_LEVEL_M);
        $nb = $qr->getModuleCount(); $cell = max(3, (int)floor(250 / $nb)); $q = $nb * $cell; $qx = $W - 60 - $q; $qy = 150;
        for ($r = 0; $r < $nb; $r++) for ($c = 0; $c < $nb; $c++) if ($qr->isDark($r, $c)) imagefilledrectangle($im, $qx + $c * $cell, $qy + $r * $cell, $qx + ($c + 1) * $cell - 1, $qy + ($r + 1) * $cell - 1, $noir);
        $sc = 'Scannez pour vous inscrire'; $scw = pdfLargeurTexte(15, $R, $sc); pdfEcrire($im, 15, $qx + ($q - $scw) / 2, $qy + $q + 28, $vert, $R, $sc);
        $etiq('4e de couverture');
    }
    imagedestroy($ent);
    return $im;
}

/** Tickets : 4 par page A4 portrait, repères de découpe en pointillés. Chaque souche complète (20 tickets) est précédée d'une page de garde : 1re à 4e de couverture au même format que les tickets. */
function pdfTicketsA4(array $tickets, $nomFichier) {
    @set_time_limit(600);
    @ini_set('memory_limit', '512M');
    $pdf = new PdfFlux($nomFichier);
    $A4w = 595.28; $A4h = 841.89;
    $ch = $A4h / 4; $marge = 8;
    $w = $A4w - 2 * 18; $h = $w * 570 / 1680;
    $pageCouvertures = function ($codes) use ($pdf, $A4w, $A4h, $ch, $w, $h) {
        $images = [];
        foreach ([1, 2, 3, 4] as $i => $n) {
            $im = pdfCouverture($n, $codes); $jpeg = pdfJpeg($im, 90); $wpx = imagesx($im); $hpx = imagesy($im); imagedestroy($im);
            $images[] = [$jpeg, $wpx, $hpx, ($A4w - $w) / 2, $i * $ch + ($ch - $h) / 2, $w, $h];
        }
        $pdf->page($A4w, $A4h, $images, [[0, $ch, $A4w, $ch], [0, 2 * $ch, $A4w, 2 * $ch], [0, 3 * $ch, $A4w, 3 * $ch]]);
    };
    $souches = [];
    foreach ($tickets as $t) { $souches[intdiv(((int)$t['numero']) - 1, TICKETS_PAR_SOUCHE)][] = $t; }
    foreach ($souches as $groupeSouche) {
        $complete = count($groupeSouche) === TICKETS_PAR_SOUCHE;
        $codes = array_map(function ($t) { return (string)$t['code']; }, $groupeSouche);
        if ($complete) { $pageCouvertures($codes); }
        foreach (array_chunk($groupeSouche, 4) as $groupe) {
            $images = [];
            foreach ($groupe as $i => $t) {
                $im = pdfTicket($t);
                $jpeg = pdfJpeg($im, 90); $wpx = imagesx($im); $hpx = imagesy($im); imagedestroy($im);
                $images[] = [$jpeg, $wpx, $hpx, ($A4w - $w) / 2, $i * $ch + ($ch - $h) / 2, $w, $h];
            }
            $traits = [[0, $ch, $A4w, $ch], [0, 2 * $ch, $A4w, 2 * $ch], [0, 3 * $ch, $A4w, 3 * $ch]];
            $pdf->page($A4w, $A4h, $images, $traits);
        }
    }
    if (!$tickets) { $pdf->page($A4w, $A4h, []); }
    $pdf->fin();
    exit;
}
