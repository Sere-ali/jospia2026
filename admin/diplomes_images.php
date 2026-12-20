<?php
/**
 * Export des diplômes en images PNG (une image par diplôme), regroupées dans un fichier ZIP.
 * Paramètres : groupe=sem|com ; niveau (séminaristes, « none » pour non affecté) ; commission (membres).
 * Réservé à l'administration. Les diplômes sont dessinés par les mêmes fonctions que les PDF.
 */
$GLOBALS['JOS_VISAGES_MAX'] = 400;
require_once __DIR__ . '/../includes/init.php';
exigerRole(['admin', 'superadmin']);
require_once __DIR__ . '/../includes/pdf_docs.php';

if (!class_exists('ZipArchive')) { http_response_code(500); die('Export impossible : extension ZIP absente sur le serveur.'); }

$groupe = $_GET['groupe'] ?? '';
@set_time_limit(900);
@ini_set('memory_limit', '768M');

if ($groupe === 'sem') {
    $w = ''; $p = []; $suffixe = 'seminaristes';
    if (($_GET['niveau'] ?? '') === 'none') { $w = " AND (niveau_affecte IS NULL OR niveau_affecte = '')"; $suffixe .= '_non_affectes'; }
    elseif (($_GET['niveau'] ?? '') !== '') { $w = ' AND niveau_affecte = ?'; $p[] = $_GET['niveau']; $suffixe .= '_' . preg_replace('/[^A-Za-z0-9]+/', '_', $_GET['niveau']); }
    $st = $pdo->prepare("SELECT id, nom_prenoms FROM seminaristes WHERE 1=1 $w ORDER BY dortoir, nom_prenoms");
    $st->execute($p);
    $lignes = $st->fetchAll();
    $dessiner = function ($l) { return pdfDiplomeSeminariste($l['nom_prenoms']); };
} elseif ($groupe === 'com') {
    $w = ''; $p = []; $suffixe = 'membres';
    if (($_GET['commission'] ?? '') !== '') { $w = ' AND commission = ?'; $p[] = $_GET['commission']; $suffixe .= '_' . preg_replace('/[^A-Za-z0-9]+/', '_', $_GET['commission']); }
    $st = $pdo->prepare("SELECT id, nom_prenoms, commission, responsable FROM membres_commission WHERE 1=1 $w ORDER BY commission, nom_prenoms");
    $st->execute($p);
    $lignes = $st->fetchAll();
    $dessiner = function ($l) { return pdfDiplomeCommission($l['nom_prenoms'], qualiteDiplomeCommission($l['commission'], !empty($l['responsable']))); };
} else {
    http_response_code(400);
    die('Groupe de diplômes inconnu.');
}

if (!$lignes) { die('Aucun diplôme à exporter.'); }

$tmp = tempnam(sys_get_temp_dir(), 'dipl');
$zip = new ZipArchive();
if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) { http_response_code(500); die('Export impossible : fichier ZIP non créé.'); }
$vus = [];
foreach ($lignes as $l) {
    $im = $dessiner($l);
    $base = 'diplome_' . trim(preg_replace('/[^A-Za-z0-9]+/', '_', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $l['nom_prenoms'])), '_');
    if ($base === 'diplome_') $base = 'diplome';
    $nom = $base . '.png';
    if (isset($vus[$nom])) { $nom = $base . '_' . $l['id'] . '.png'; }
    $vus[$nom] = true;
    $chemin = tempnam(sys_get_temp_dir(), 'dpng');
    imagepng($im, $chemin, 6);
    imagedestroy($im);
    $zip->addFile($chemin, $nom);
    $zip->close();          // enregistre au fur et à mesure (mémoire)
    $zip->open($tmp);
    @unlink($chemin);
}
$zip->close();

$nomZip = 'diplomes_' . $suffixe . '_images.zip';
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $nomZip . '"');
header('Content-Length: ' . filesize($tmp));
header('Cache-Control: no-store');
readfile($tmp);
@unlink($tmp);
exit;
