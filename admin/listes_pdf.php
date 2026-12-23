<?php
/**
 * Téléchargement PDF d'une liste par niveau (garçons, filles ou les deux).
 * Paramètres : niveau (nom du niveau, ou « none » pour les séminaristes sans niveau) ; genre = garcons | filles | tous.
 */
require_once __DIR__ . '/../includes/init.php';
exigerRole(['scientifique', 'admin', 'superadmin']);
require_once __DIR__ . '/../includes/pdf_docs.php';

$niveau = (string)($_GET['niveau'] ?? '');
$genre = (string)($_GET['genre'] ?? 'tous');

$where = $niveau === 'none' ? "(niveau_affecte IS NULL OR niveau_affecte = '')" : 'niveau_affecte = ?';
$params = $niveau === 'none' ? [] : [$niveau];
if ($genre === 'garcons') { $where .= " AND genre NOT LIKE 'F%'"; }
if ($genre === 'filles') { $where .= " AND genre LIKE 'F%'"; }
$st = $pdo->prepare("SELECT matricule, nom_prenoms, genre, note_test, test_complete, section, dortoir, contact FROM seminaristes WHERE $where ORDER BY nom_prenoms");
$st->execute($params);
$lignes = $st->fetchAll(PDO::FETCH_ASSOC);

$titreNiveau = $niveau === 'none' ? 'Sans niveau' : ($niveau !== '' ? $niveau : 'Tous niveaux');
$titreGenre = $genre === 'garcons' ? 'Frères' : ($genre === 'filles' ? 'Sœurs' : 'Tous');
$titre = 'Niveau ' . $titreNiveau . ' — ' . $titreGenre;
$nomFichier = 'Liste_' . preg_replace('/[^A-Za-z0-9]+/', '_', $titreNiveau . '_' . $titreGenre) . '.pdf';

const LP_DPI = 150;
$W = 1754; $H = 1240; // A4 paysage à 150 dpi
$police = 'tinos-latin-400-normal.ttf';
$policeGras = 'tinos-latin-700-normal.ttf';
$titrePolice = 'barlow-latin-800-normal.ttf';
$vert = [30, 122, 61]; $vertFonce = [15, 77, 38]; $teinte = [234, 245, 238]; $noir = [22, 32, 26]; $gris = [91, 107, 97];

// Colonnes (x de départ, largeur, titre, alignement)
$colonnes = [
    ['x' => 60, 'w' => 80, 'titre' => 'N°', 'align' => 'g'],
    ['x' => 140, 'w' => 220, 'titre' => 'Matricule', 'align' => 'g'],
    ['x' => 360, 'w' => 640, 'titre' => 'Nom et prénom(s)', 'align' => 'g'],
    ['x' => 1000, 'w' => 130, 'titre' => 'Note /20', 'align' => 'c'],
    ['x' => 1130, 'w' => 150, 'titre' => 'Section', 'align' => 'g'],
    ['x' => 1280, 'w' => 170, 'titre' => 'Dortoir', 'align' => 'g'],
    ['x' => 1450, 'w' => 240, 'titre' => 'Contact', 'align' => 'g'],
];

/** Texte réduit jusqu'à tenir dans la largeur donnée. */
function lpTexte($img, $texte, $police, $taille, $maxW, $couleur, $x, $y, $align, $x0, $w0) {
    $t = (string)$texte;
    while ($taille > 14 && pdfLargeurTexte($taille, $police, $t) > $maxW - 12) { $taille--; }
    $l = pdfLargeurTexte($taille, $police, $t);
    if ($l > $maxW - 12) { // dernier recours : tronquer
        while (mb_strlen($t, 'UTF-8') > 1 && pdfLargeurTexte($taille, $police, $t . '…') > $maxW - 12) { $t = mb_substr($t, 0, -1, 'UTF-8'); }
        $t .= '…'; $l = pdfLargeurTexte($taille, $police, $t);
    }
    $dx = $align === 'c' ? ($maxW - $l) / 2 : 6;
    pdfEcrire($img, $taille, $x + $dx, $y, $couleur, $police, $t);
}

$pages = [];
$entete = function ($im, $page, $total) use ($titre, $lignes, $vert, $vertFonce, $gris, $titrePolice, $police, $noir, $colonnes, $W) {
    $couleurTitre = imagecolorallocate($im, $vertFonce[0], $vertFonce[1], $vertFonce[2]);
    $couleurGris = imagecolorallocate($im, $gris[0], $gris[1], $gris[2]);
    $couleurOr = imagecolorallocate($im, 224, 122, 31);
    pdfEcrire($im, 46, 60, 110, $couleurTitre, $titrePolice, 'JOSPIA 2026');
    pdfEcrire($im, 34, 60, 170, $couleurTitre, $titrePolice, $titre);
    pdfEcrire($im, 22, 60, 214, $couleurGris, $police, 'Effectif : ' . count($lignes) . '   ·   Édité le ' . date('d/m/Y') . '   ·   Page ' . $page . ' / ' . $total);
    imagefilledrectangle($im, 60, 240, $W - 60, 244, $couleurOr);
};

// Mise en page : d'abord le nombre de pages, puis le dessin
$parPage = 17; $hauteurLigne = 48; $yEntete = 280;
$morceaux = array_chunk($lignes ?: [null], $parPage);
$total = count($morceaux);

$pdf = new PdfFlux($nomFichier);
foreach ($morceaux as $numPage => $groupe) {
    $im = pdfToile($W, $H);
    $c = [
        'vert' => imagecolorallocate($im, $vert[0], $vert[1], $vert[2]),
        'vertF' => imagecolorallocate($im, $vertFonce[0], $vertFonce[1], $vertFonce[2]),
        'teinte' => imagecolorallocate($im, $teinte[0], $teinte[1], $teinte[2]),
        'noir' => imagecolorallocate($im, $noir[0], $noir[1], $noir[2]),
        'blanc' => imagecolorallocate($im, 255, 255, 255),
        'gris' => imagecolorallocate($im, 200, 215, 205),
    ];
    $entete($im, $numPage + 1, $total);
    // En-tête du tableau
    $yHaut = $yEntete;
    imagefilledrectangle($im, 60, $yHaut, $W - 60, $yHaut + $hauteurLigne, $c['vert']);
    foreach ($colonnes as $col) {
        lpTexte($im, $col['titre'], $policeGras, 22, $col['w'], $c['blanc'], $col['x'], $yHaut + 33, $col['align'], $col['x'], $col['w']);
    }
    // Lignes
    $y = $yHaut + $hauteurLigne;
    foreach ($groupe as $i => $r) {
        $numero = $numPage * $parPage + $i + 1;
        if ($i % 2 === 1) { imagefilledrectangle($im, 60, $y, $W - 60, $y + $hauteurLigne, $c['teinte']); }
        imageline($im, 60, $y + $hauteurLigne, $W - 60, $y + $hauteurLigne, $c['gris']);
        if ($r === null) {
            pdfEcrire($im, 26, 60, $y + 33, $c['noir'], $police, 'Aucun séminariste dans cette liste.');
        } else {
            $note = ($r['test_complete'] && $r['note_test'] !== null) ? $r['note_test'] : '—';
            $vals = [(string)$numero, (string)$r['matricule'], (string)$r['nom_prenoms'], (string)$note, (string)($r['section'] ?? ''), (string)($r['dortoir'] ?? ''), (string)($r['contact'] ?? '')];
            foreach ($colonnes as $k => $col) {
                lpTexte($im, $vals[$k], $k === 2 ? $policeGras : $police, 22, $col['w'], $c['noir'], $col['x'], $y + 33, $col['align'], $col['x'], $col['w']);
            }
        }
        $y += $hauteurLigne;
    }
    // Pied de page
    pdfEcrire($im, 18, 60, $H - 40, imagecolorallocate($im, 91, 107, 97), $police, 'JOSPIA 2026 — Journées Spirituelles Islamiques d\'Anyama — Document de la commission scientifique');
    $jpeg = pdfJpeg($im, 90);
    $pdf->page(841.89, 595.28, [[$jpeg, $W, $H, 0, 0, 841.89, 595.28]]);
    imagedestroy($im);
}
$pdf->fin();
exit;
