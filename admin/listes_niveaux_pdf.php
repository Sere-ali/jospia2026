<?php
/**
 * PDF « Séminaristes par niveau » : nom et prénoms + niveau, en-tête des badges,
 * deux niveaux par page (A4 portrait). Un niveau plus long que la place prévue se poursuit
 * sur l'emplacement suivant, avec la mention « (suite) ».
 */
require_once __DIR__ . '/../includes/init.php';
exigerRole(['scientifique', 'admin', 'superadmin']);
require_once __DIR__ . '/../includes/pdf_docs.php';

$st = $pdo->query("SELECT matricule, nom_prenoms, niveau_affecte FROM seminaristes ORDER BY nom_prenoms");
$tous = $st->fetchAll(PDO::FETCH_ASSOC);

// Regroupement par niveau, dans l'ordre officiel puis « Sans niveau »
$groupes = [];
foreach ($tous as $r) {
    $n = trim((string)($r['niveau_affecte'] ?? ''));
    $cle = $n === '' ? 'Sans niveau' : $n;
    $groupes[$cle][] = $r;
}
$ordre = array_merge(array_values(array_filter(nomsNiveaux(), fn($n) => isset($groupes[$n]))), ['Pépinière'], ['Sans niveau']);
$ordre = array_values(array_unique(array_filter($ordre, fn($n) => isset($groupes[$n]))));
foreach (array_keys($groupes) as $n) { if (!in_array($n, $ordre, true)) $ordre[] = $n; }

// Morceaux à imprimer : chaque niveau est découpé en tranches de LIGNES_PAR_TRANCHE
const LIGNES_PAR_TRANCHE = 16;
$morceaux = [];
foreach ($ordre as $niveau) {
    $liste = $groupes[$niveau];
    foreach (array_chunk($liste, LIGNES_PAR_TRANCHE) as $i => $tranche) {
        $morceaux[] = ['niveau' => $niveau, 'lignes' => $tranche, 'suite' => $i > 0, 'effectif' => count($liste), 'depart' => $i * LIGNES_PAR_TRANCHE];
    }
}
if (!$morceaux) { $morceaux[] = ['niveau' => '', 'lignes' => [], 'suite' => false, 'effectif' => 0, 'depart' => 0]; }

const LP_W = 1240; const LP_H = 1754; // A4 portrait à 150 dpi
$vert = [30, 122, 61]; $vertF = [15, 77, 38]; $teinte = [234, 245, 238]; $noir = [22, 32, 26]; $gris = [91, 107, 97]; $or = [224, 122, 31];
$police = 'tinos-latin-400-normal.ttf'; $policeGras = 'tinos-latin-700-normal.ttf'; $titrePolice = 'barlow-latin-800-normal.ttf';

$colonnes = [
    ['x' => 70, 'w' => 110, 'titre' => 'N°', 'align' => 'c'],
    ['x' => 180, 'w' => 660, 'titre' => 'Nom et prénom(s)', 'align' => 'g'],
    ['x' => 840, 'w' => 330, 'titre' => 'Niveau', 'align' => 'g'],
];

function lpCell($img, $texte, $police, $taille, $maxW, $couleur, $x, $y, $align) {
    $t = (string)$texte;
    while ($taille > 14 && pdfLargeurTexte($taille, $police, $t) > $maxW - 14) { $taille--; }
    if (pdfLargeurTexte($taille, $police, $t) > $maxW - 14) {
        while (mb_strlen($t, 'UTF-8') > 1 && pdfLargeurTexte($taille, $police, $t . '…') > $maxW - 14) { $t = mb_substr($t, 0, -1, 'UTF-8'); }
        $t .= '…';
    }
    $l = pdfLargeurTexte($taille, $police, $t);
    $dx = $align === 'c' ? ($maxW - $l) / 2 : 8;
    pdfEcrire($img, $taille, $x + $dx, $y, $couleur, $police, $t);
}

// Zones verticales : en-tête (badge) puis deux emplacements de même hauteur
$yZone = [330, 1010];
$hLigne = 34; $hTitreNiveau = 52; $hEntTableau = 40;

$pdf = new PdfFlux('Seminaristes_par_niveau.pdf');
$totalPages = (int)ceil(count($morceaux) / 2);
$badge = imagecreatefrompng(__DIR__ . '/../assets/img/entete_badge.png');

for ($p = 0; $p < $totalPages; $p++) {
    $im = pdfToile(LP_W, LP_H);
    $cVert = imagecolorallocate($im, $vert[0], $vert[1], $vert[2]);
    $cVertF = imagecolorallocate($im, $vertF[0], $vertF[1], $vertF[2]);
    $cTeinte = imagecolorallocate($im, $teinte[0], $teinte[1], $teinte[2]);
    $cNoir = imagecolorallocate($im, $noir[0], $noir[1], $noir[2]);
    $cGris = imagecolorallocate($im, $gris[0], $gris[1], $gris[2]);
    $cOr = imagecolorallocate($im, $or[0], $or[1], $or[2]);
    $cBlanc = imagecolorallocate($im, 255, 255, 255);
    $cLigne = imagecolorallocate($im, 200, 215, 205);

    // En-tête des badges, centré en haut
    $bw = LP_W - 120; $bh = (int)round(imagesy($badge) * $bw / imagesx($badge));
    imagecopyresampled($im, $badge, 60, 36, 0, 0, $bw, $bh, imagesx($badge), imagesy($badge));
    imagefilledrectangle($im, 60, 36 + $bh + 14, LP_W - 60, 36 + $bh + 18, $cOr);
    pdfEcrire($im, 26, 60, 36 + $bh + 58, $cVertF, $titrePolice, 'Séminaristes par niveau');
    $total = count($tous);
    pdfEcrire($im, 18, 60, 36 + $bh + 88, $cGris, $police, 'Effectif total : ' . $total . '   ·   Édité le ' . date('d/m/Y') . '   ·   Page ' . ($p + 1) . ' / ' . $totalPages);

    foreach ([0, 1] as $k) {
        $m = $morceaux[$p * 2 + $k] ?? null;
        if ($m === null) continue;
        $y0 = $yZone[$k];
        // Bandeau du niveau
        imagefilledrectangle($im, 60, $y0, LP_W - 60, $y0 + $hTitreNiveau, $cVert);
        $libelle = ($m['niveau'] === 'Sans niveau' ? 'Sans niveau attribué' : 'Niveau ' . $m['niveau'])
            . ($m['suite'] ? ' (suite)' : '') . '   ·   ' . $m['effectif'] . ' séminariste' . ($m['effectif'] > 1 ? 's' : '');
        lpCell($im, $libelle, $policeGras, 26, LP_W - 120, $cBlanc, 60, $y0 + 36, 'g');
        // En-tête du tableau
        $yT = $y0 + $hTitreNiveau;
        imagefilledrectangle($im, 60, $yT, LP_W - 60, $yT + $hEntTableau, $cVertF);
        foreach ($colonnes as $col) {
            lpCell($im, $col['titre'], $policeGras, 20, $col['w'], $cBlanc, $col['x'], $yT + 28, $col['align']);
        }
        // Lignes
        $y = $yT + $hEntTableau;
        foreach ($m['lignes'] as $i => $r) {
            $numero = $m['depart'] + $i + 1;
            if ($i % 2 === 1) imagefilledrectangle($im, 60, $y, LP_W - 60, $y + $hLigne, $cTeinte);
            imageline($im, 60, $y + $hLigne, LP_W - 60, $y + $hLigne, $cLigne);
            $vals = [(string)$numero, (string)$r['nom_prenoms'], $m['niveau'] === 'Sans niveau' ? '—' : (string)$m['niveau']];
            foreach ($colonnes as $c => $col) {
                lpCell($im, $vals[$c], $c === 1 ? $policeGras : $police, 22, $col['w'], $cNoir, $col['x'], $y + 27, $col['align']);
            }
            $y += $hLigne;
        }
        if (!$m['lignes']) pdfEcrire($im, 22, 60, $yT + 60, $cNoir, $police, 'Aucun séminariste.');
    }
    pdfEcrire($im, 18, 60, LP_H - 40, $cGris, $police, 'JOSPIA 2026 — Journées Spirituelles Islamiques d\'Anyama — Commission scientifique');
    $jpeg = pdfJpeg($im, 92);
    $pdf->page(595.28, 841.89, [[$jpeg, LP_W, LP_H, 0, 0, 595.28, 841.89]]);
    imagedestroy($im);
}
imagedestroy($badge);
$pdf->fin();
exit;
