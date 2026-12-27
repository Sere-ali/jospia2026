<?php
/**
 * JOSPIA 2026 - Fonctions utilitaires
 */

function e($str) {
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}

function genererMatricule($prefixe) {
    return $prefixe . '-' . date('y') . '-' . strtoupper(substr(uniqid(), -6));
}

/** Matricule séquentiel des séminaristes : JOS-001, JOS-002, ... */
function genererMatriculeSeminariste(PDO $pdo) {
    $stmt = $pdo->query("SELECT matricule FROM seminaristes WHERE matricule REGEXP '^JOS-[0-9]+$' ORDER BY CAST(SUBSTRING(matricule, 5) AS UNSIGNED) DESC LIMIT 1");
    $dernier = $stmt->fetchColumn();
    $prochain = 1;
    if ($dernier) {
        $prochain = ((int) substr($dernier, 4)) + 1;
    }
    return 'JOS-' . str_pad((string)$prochain, 3, '0', STR_PAD_LEFT);
}

function genererIdentifiantMotDePasse($contact) {
    $mdp = (string) random_int(100000, 999999);
    return [$contact, $mdp];
}

/**
 * Réduit une photo envoyée (côté le plus long : 700 px max) et corrige son orientation.
 * Sans effet si GD est absent ou si l'image est déjà petite : la photo d'origine est alors conservée.
 */
function photoRedimensionner($chemin, $ext, $max = 700) {
    if (!function_exists('imagecreatetruecolor') || !is_file($chemin)) return;
    $info = @getimagesize($chemin);
    if (!$info) return;
    [$l, $h] = $info;
    if ($l <= 0 || $h <= 0) return;
    $ext = strtolower($ext);
    $im = null;
    if ($ext === 'png') $im = @imagecreatefrompng($chemin);
    elseif ($ext === 'webp' && function_exists('imagecreatefromwebp')) $im = @imagecreatefromwebp($chemin);
    elseif ($ext === 'jpg' || $ext === 'jpeg') $im = @imagecreatefromjpeg($chemin);
    if (!$im) return;
    // Orientation EXIF (photos de téléphone prises en portrait)
    if (($ext === 'jpg' || $ext === 'jpeg') && function_exists('exif_read_data')) {
        $exif = @exif_read_data($chemin);
        $o = $exif['Orientation'] ?? 1;
        $angle = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
        if ($angle) { $rot = @imagerotate($im, $angle, 0); if ($rot) { $im = $rot; $l = imagesx($im); $h = imagesy($im); } }
    }
    if (max($l, $h) <= $max && filesize($chemin) <= 400 * 1024) { imagedestroy($im); return; }
    $ratio = min(1, $max / max($l, $h));
    $nl = max(1, (int) round($l * $ratio));
    $nh = max(1, (int) round($h * $ratio));
    $dst = imagecreatetruecolor($nl, $nh);
    if ($ext === 'png' || $ext === 'webp') {
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
    }
    imagecopyresampled($dst, $im, 0, 0, 0, 0, $nl, $nh, $l, $h);
    $tmp = $chemin . '.tmp';
    $ok = false;
    if ($ext === 'png') $ok = @imagepng($dst, $tmp, 7);
    elseif ($ext === 'webp' && function_exists('imagewebp')) $ok = @imagewebp($dst, $tmp, 82);
    else $ok = @imagejpeg($dst, $tmp, 82);
    imagedestroy($im); imagedestroy($dst);
    if ($ok && is_file($tmp) && filesize($tmp) > 0) { @rename($tmp, $chemin); } else { @unlink($tmp); }
}

/** Upload sécurisé d'une photo, retourne le nom de fichier stocké ou null */
/**
 * Détourage automatique : retire l'arrière-plan de la photo et le remplace par un fond gris neutre
 * (docker/detour.py, rembg). Le fichier garde son nom et son format. En cas d'échec (Python absent,
 * mémoire, délai), la photo d'origine est conservée. Renvoie true si la photo a été détourée.
 */
function photoDetourer($chemin, $ext) {
    $ext = strtolower((string)$ext);
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) return false;
    $script = __DIR__ . '/../docker/detour.py';
    if (!is_file($chemin) || !is_file($script) || !function_exists('shell_exec')) return false;
    $sortie = $chemin . '.detoure.' . $ext;
    @unlink($sortie);
    @shell_exec('timeout 90 python3 ' . escapeshellarg($script) . ' ' . escapeshellarg($chemin) . ' ' . escapeshellarg($sortie) . ' 2>/dev/null');
    if (is_file($sortie) && filesize($sortie) > 0 && @getimagesize($sortie)) {
        return @rename($sortie, $chemin);
    }
    @unlink($sortie);
    return false;
}

/** Table de suivi du détourage des photos existantes. */
function photosDetoureesPreparer(PDO $pdo) {
    $pdo->exec("CREATE TABLE IF NOT EXISTS photos_detourees (
        nom VARCHAR(255) NOT NULL PRIMARY KEY,
        statut VARCHAR(10) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

/** Photos (séminaristes et membres) pas encore traitées : tableau de noms de fichiers. */
function photosEnAttenteDetourage(PDO $pdo) {
    photosDetoureesPreparer($pdo);
    $traitees = $pdo->query("SELECT nom FROM photos_detourees")->fetchAll(PDO::FETCH_COLUMN);
    $traitees = array_flip($traitees);
    $toutes = [];
    foreach (['seminaristes', 'membres_commission'] as $table) {
        foreach ($pdo->query("SELECT DISTINCT photo FROM $table WHERE photo IS NOT NULL AND photo <> ''")->fetchAll(PDO::FETCH_COLUMN) as $nom) {
            if (preg_match('/^[A-Za-z0-9._-]{1,120}$/', $nom) && !isset($traitees[$nom])) $toutes[$nom] = true;
        }
    }
    return array_keys($toutes);
}

/** Détoure une photo existante (fichier et copie en base) et note le résultat. Renvoie true si réussi. */
function photoDetourerExistante(PDO $pdo, $nom) {
    photosDetoureesPreparer($pdo);
    $chemin = __DIR__ . '/../uploads/photos/' . $nom;
    $ext = strtolower(pathinfo($nom, PATHINFO_EXTENSION));
    if (!is_file($chemin)) {
        // fichier absent du disque (redéploiement) : restauré depuis la copie en base
        $octets = photoOctets($pdo, $nom);
        if ($octets) { @file_put_contents($chemin, $octets); }
    }
    $reussi = is_file($chemin) && photoDetourer($chemin, $ext);
    if ($reussi) { photoSauvegarderEnBase($nom, $chemin, $ext); }
    $st = $pdo->prepare("INSERT INTO photos_detourees (nom, statut) VALUES (?, ?) ON DUPLICATE KEY UPDATE statut = VALUES(statut)");
    $st->execute([$nom, $reussi ? 'ok' : 'echec']);
    return $reussi;
}

function uploadPhoto($fichier, $sousDossier = 'photos') {
    if (!isset($fichier) || $fichier['error'] !== UPLOAD_ERR_OK) {
        return null;
    }
    $extensionsAutorisees = ['jpg', 'jpeg', 'png', 'webp'];
    $ext = strtolower(pathinfo($fichier['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $extensionsAutorisees)) {
        return null;
    }
    if ($fichier['size'] > 5 * 1024 * 1024) { // 5 Mo max
        return null;
    }
    $nomFichier = uniqid('photo_', true) . '.' . $ext;
    $cheminDestination = __DIR__ . '/../uploads/' . $sousDossier . '/' . $nomFichier;
    if (move_uploaded_file($fichier['tmp_name'], $cheminDestination)) {
        // Réduit la photo (les photos de téléphone pèsent 2 à 5 Mo) : pages et base beaucoup plus légères
        photoRedimensionner($cheminDestination, $ext);
        // Fond retiré et remplacé par un fond neutre (les photos des badges sont toujours détourées)
        try { photoDetourer($cheminDestination, $ext); } catch (Throwable $e) {}
        // Copie durable en base de données : le disque du site est effacé à chaque mise à jour
        photoSauvegarderEnBase($nomFichier, $cheminDestination, $ext);
        try { photoVisage($GLOBALS['pdo'], $nomFichier); } catch (Throwable $e) {} // détection du visage dès l'envoi (recadrage automatique des badges)
        return $nomFichier;
    }
    return null;
}

/**
 * Affecte automatiquement le dortoir :
 * - Jusqu'à AGE_PEPINIERE_SEUIL inclus (par défaut 10 ans, donc âge <= 10),
 *   le séminariste est logé dans "Pépinière" (dortoir dédié, sans limite
 *   de places suivie).
 * - Au-delà de ce seuil, répartition équilibrée entre les 4 dortoirs
 *   du genre concerné (celui qui a le moins d'occupants).
 * Le SOUS-COMITÉ (Anyama) et la SECTION choisis ne sont JAMAIS modifiés
 * automatiquement : ils restent toujours ceux choisis à l'inscription.
 */
function affecterDortoir(PDO $pdo, $genre, $age) {
    if ($age <= AGE_PEPINIERE_SEUIL) {
        return 'Pépinière';
    }
    $stmt = $pdo->prepare("SELECT id, nom, capacite, occupation FROM dortoirs WHERE genre = ? ORDER BY occupation ASC, id ASC LIMIT 1");
    $stmt->execute([$genre]);
    $dortoir = $stmt->fetch();
    if (!$dortoir) {
        return 'Non affecté';
    }
    $upd = $pdo->prepare("UPDATE dortoirs SET occupation = occupation + 1 WHERE id = ?");
    $upd->execute([$dortoir['id']]);
    return $dortoir['nom'];
}

/** Liste des sections par Anyama */
if (!defined('ANYAMA_EXTERIEUR')) define('ANYAMA_EXTERIEUR', 'Autre (extérieur)');
function sectionsParAnyama() {
    return [
        'Anyama 1' => ['LYMA', 'SAINT MICHEL', 'ATLAS', 'LYMAO', 'YVAC', 'GAOUSSOU', 'LA PERRUCHE', 'Autre'],
        'Anyama 2' => ['GSAMAT', 'BUTHMAAN', 'SOUNDJATA KEÏTA', 'Autre'],
        ANYAMA_EXTERIEUR => [], // personnes venant de l'extérieur : section facultative
    ];
}

/** La colonne seminaristes.anyama était un ENUM (Anyama 1 / 2) : elle devient un texte pour accepter « Autre (extérieur) ». */
function anyamaPreparer(PDO $pdo) {
    static $ok = false;
    if ($ok) return;
    $ok = true;
    try {
        $col = $pdo->query("SHOW COLUMNS FROM seminaristes LIKE 'anyama'")->fetch();
        $type = (string)($col['Type'] ?? $col['type'] ?? '');
        if ($type !== '' && stripos($type, 'enum') !== false) {
            $pdo->exec("ALTER TABLE seminaristes MODIFY anyama VARCHAR(40) NOT NULL");
        }
    } catch (Throwable $e) { error_log('Migration anyama : ' . $e->getMessage()); }
}

function listeCommissions() {
    $defaut = ['MG', 'MGA', 'ADMINISTRATION', 'SCIENTIFIQUE', 'MIC', 'FINANCE', 'SANTÉ', 'SÉCURITÉ', 'HYGIÈNE', 'PÉPINIÈRE', 'RESTAURATION', 'LOGISTIQUE', 'PROTOCOLE'];
    $enBase = trim((string)parametre('liste_commissions', ''));
    if ($enBase === '') return $defaut;
    $liste = array_values(array_filter(array_map('trim', preg_split('/\R/u', $enBase)), 'strlen'));
    return $liste ?: $defaut;
}

/**
 * Noms complets des commissions (badges et certificats). Modifiables par le super administrateur
 * dans « Paramètres du site » (une ligne par commission : SIGLE = Nom complet).
 */
function nomsCommissionsComplets() {
    static $map = null;
    if ($map !== null) return $map;
    $map = [
        'LOGISTIQUE' => 'Logistique, Transport et Hébergement',
        'HYGIÈNE' => 'Hygiène et Cadre de vie',
    ];
    foreach (preg_split('/\R/u', (string)parametre('noms_commissions', '')) as $ligne) {
        if (strpos($ligne, '=') === false) continue;
        [$court, $long] = array_map('trim', explode('=', $ligne, 2));
        if ($court !== '' && $long !== '') { $map[mb_strtoupper($court, 'UTF-8')] = $long; }
    }
    return $map;
}

function nomCommissionComplet($commission) {
    $c = trim((string)$commission);
    $map = nomsCommissionsComplets();
    return $map[mb_strtoupper($c, 'UTF-8')] ?? $c;
}

/** Qualité imprimée sur le diplôme de membre de commission.
 *  MG -> « MANAGER GÉNÉRAL », MGA -> « MANAGER GÉNÉRAL ADJOINT », autres -> « MEMBRE » ou « RESPONSABLE » DE LA COMMISSION <nom>. */
function qualiteDiplomeCommission($commission, $responsable = false) {
    $sigle = mb_strtoupper(trim((string)$commission), 'UTF-8');
    $nom = nomCommissionComplet($sigle);
    $sans = strtr(mb_strtoupper($nom, 'UTF-8'), ['É'=>'E','È'=>'E','Ê'=>'E','À'=>'A','Â'=>'A','Ô'=>'O','Ç'=>'C','Î'=>'I','Ï'=>'I','Û'=>'U','Ù'=>'U']);
    if ($sigle === 'MGA' || strpos($sans, 'MANAGER GENERAL ADJOINT') === 0) return 'MANAGER GÉNÉRAL ADJOINT';
    if ($sigle === 'MG' || $sans === 'MANAGER GENERAL') return 'MANAGER GÉNÉRAL';
    return ($responsable ? 'RESPONSABLE' : 'MEMBRE') . ' DE LA COMMISSION ' . $nom;
}

/** Réglage des niveaux (noms + notes de passage), modifiable par la commission scientifique. Défaut (grille officielle) : IQRA 0-7, ILM 8-11, BASĪRA 12-15, HIKMA 16-20 (frères et sœurs). */
function reglageNiveaux($relire = false) {
    static $c = null;
    if ($c !== null && !$relire) return $c;
    $c = ['seuils' => [8.0, 12.0, 16.0], 'noms' => ['IQRA', 'ILM', 'BASĪRA', 'HIKMA']];
    try {
        global $pdo;
        $lire = function ($cle) use ($pdo) {
            $st = $pdo->prepare("SELECT valeur FROM parametres WHERE cle = ?");
            $st->execute([$cle]);
            return json_decode((string)$st->fetchColumn(), true);
        };
        $se = $lire('seuils_niveaux'); $no = $lire('noms_niveaux');
        if (is_array($se) && is_array($no) && count($no) >= 2 && count($no) <= 12 && count($se) === count($no) - 1
            && count(array_filter($no, 'strlen')) === count($no)) {
            $ok = $se[0] > 0 && end($se) <= 20;
            for ($i = 1; $i < count($se); $i++) { if (!($se[$i - 1] < $se[$i])) $ok = false; }
            if ($ok) { $c = ['seuils' => array_map('floatval', $se), 'noms' => array_map('strval', $no)]; }
        }
    } catch (Throwable $e) {}
    return $c;
}
function seuilsNiveaux() { return reglageNiveaux()['seuils']; }
function nomsNiveaux() { return reglageNiveaux()['noms']; }
/**
 * Passage (une seule fois) à la grille officielle des niveaux : Iqra 0-7, Ilm 8-11, Basira 12-15, Hikma 16-20 (/20),
 * identique pour les frères et les sœurs. Les séminaristes déjà classés (Pépinière exclue) sont reclassés d'après leur note.
 */
function niveauxMigrerGrille(PDO $pdo) {
    static $fait = false;
    if ($fait) return;
    $fait = true;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS parametres (cle VARCHAR(50) PRIMARY KEY, valeur VARCHAR(255) NOT NULL) ENGINE=InnoDB");
        $st = $pdo->prepare("SELECT valeur FROM parametres WHERE cle = 'grille_niveaux_v3'");
        $st->execute();
        if ($st->fetchColumn() !== false) return;
        $noms = ['IQRA', 'ILM', 'BASĪRA', 'HIKMA']; $seuils = [8, 12, 16];
        $anciens = ['Primaire' => 'IQRA', 'Secondaire' => 'ILM', 'Universitaire' => 'BASĪRA', 'Leader' => 'HIKMA', 'Iqra' => 'IQRA', 'Ilm' => 'ILM', 'Basira' => 'BASĪRA', 'Hikma' => 'HIKMA'];
        $ren = $pdo->prepare("UPDATE seminaristes SET niveau_affecte = ? WHERE niveau_affecte = ?");
        foreach ($anciens as $a => $n) { $ren->execute([$n, $a]); }
        $ins = $pdo->prepare("INSERT INTO parametres (cle, valeur) VALUES (?, ?) ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)");
        $ins->execute(['seuils_niveaux', json_encode($seuils)]);
        $ins->execute(['noms_niveaux', json_encode($noms)]);
        $up = $pdo->prepare("UPDATE seminaristes SET niveau_affecte = ? WHERE id = ?");
        foreach ($pdo->query("SELECT id, note_test, niveau_affecte FROM seminaristes WHERE test_complete = 1 AND note_test IS NOT NULL")->fetchAll() as $r) {
            if ($r['niveau_affecte'] === 'Pépinière') continue;
            $niv = niveauPourNote((float)$r['note_test'], $noms, $seuils);
            if ($niv !== $r['niveau_affecte']) $up->execute([$niv, $r['id']]);
        }
        $ins->execute(['grille_niveaux_v3', '1']);
        reglageNiveaux(true);
    } catch (Throwable $e) {}
}

/** Liste ordonnée des niveaux pour les filtres : Pépinière + les niveaux définis. */
/** Nom de niveau tel qu'affiché sur les bulletins et les listes : sans macron (BASĪRA -> BASIRA). */
function nomNiveauAffiche($nom) { return str_replace(['Ī', 'ī'], ['I', 'i'], (string)$nom); }

function listeNiveaux() { return array_merge(['Pépinière'], nomsNiveaux()); }

/** Niveau correspondant à une note /20 selon des noms et seuils donnés */
function niveauPourNote($note, array $noms, array $seuils) {
    foreach ($seuils as $i => $seuil) { if ($note < $seuil) return $noms[$i]; }
    return end($noms);
}

/** Calcule le niveau d'affectation à partir de la note /20 (noms et notes réglables) */
function determinerNiveauTest($note) {
    return niveauPourNote($note, nomsNiveaux(), seuilsNiveaux());
}

/** Indique si le Super Admin / Admin a publié les résultats (bulletins visibles par les séminaristes) */
function resultatsPublies(PDO $pdo) {
    $stmt = $pdo->prepare("SELECT valeur FROM parametres WHERE cle = 'resultats_publies'");
    $stmt->execute();
    return $stmt->fetchColumn() === '1';
}

/** Test d'entrée ouvert ? Verrouillé par défaut : la commission scientifique ou le super admin le déverrouille. */
function testOuvert(PDO $pdo) {
    try {
        $st = $pdo->prepare("SELECT valeur FROM parametres WHERE cle = 'test_ouvert'");
        $st->execute();
        return $st->fetchColumn() === '1';
    } catch (Throwable $e) { return false; }
}

/** Correction détaillée du test visible par les séminaristes ? Verrouillée par défaut. */
function correctionOuverte(PDO $pdo) {
    try {
        $st = $pdo->prepare("SELECT valeur FROM parametres WHERE cle = 'correction_ouverte'");
        $st->execute();
        return $st->fetchColumn() === '1';
    } catch (Throwable $e) { return false; }
}

/** La commission scientifique a-t-elle accès au test d'entrée ? (autorisé par le super administrateur ; le super admin y a toujours accès) */
function accesTestScientifique(PDO $pdo) {
    return true; // plus de verrouillage par le super admin : la commission scientifique gère le test
    if (estSuperAdmin()) return true;
    try {
        $st = $pdo->prepare("SELECT valeur FROM parametres WHERE cle = 'test_acces_scientifique'");
        $st->execute();
        return $st->fetchColumn() === '1';
    } catch (Throwable $e) { return false; }
}

/** Bloque (message) la commission scientifique tant que le super administrateur n'a pas autorisé le test d'entrée. */
function exigerAccesTest(PDO $pdo) {
    if (accesTestScientifique($pdo)) return;
    $titrePage = "Test d'entrée verrouillé";
    require_once __DIR__ . '/header.php';
    require_once __DIR__ . '/admin_nav.php';
    echo '<section class="section"><div class="container"><div class="carte" style="max-width:640px;margin:0 auto;text-align:center;"><h3>Test d\'entrée verrouillé</h3><p>Le test d\'entrée (questions, configuration, déverrouillage) n\'est pas encore accessible à la commission scientifique. Il sera déverrouillé par le <strong>super administrateur</strong>.</p><a href="' . BASE_URL . '/admin/commission_scientifique" class="btn btn-outline btn-sm">&larr; Retour</a></div></div></section>';
    require_once __DIR__ . '/footer.php';
    exit;
}

function blocFormParametre($cle, $valeurActuelle, $libelleActiver, $libelleDesactiver, $classeActiver = 'btn-primaire') {
    $retour = strpos($_SERVER['PHP_SELF'], 'dashboard') !== false ? 'dashboard' : (strpos($_SERVER['PHP_SELF'], 'commission_scientifique') !== false ? 'scientifique' : '');
    return '<form method="post" action="' . BASE_URL . '/admin/test_entree" style="display:inline;"><input type="hidden" name="retour" value="' . $retour . '"><input type="hidden" name="cle" value="' . $cle . '"><input type="hidden" name="valeur" value="' . ($valeurActuelle ? '0' : '1') . '">'
        . '<button type="submit" class="btn btn-sm ' . ($valeurActuelle ? 'btn-danger' : $classeActiver) . '">' . ($valeurActuelle ? $libelleDesactiver : $libelleActiver) . '</button></form>';
}

/** Blocs de verrouillage du test d'entrée (super admin : accès commission scientifique + test des séminaristes). */
function blocTestEntree(PDO $pdo) {
    $h = '';
    if (accesTestScientifique($pdo)) {
        $ouvert = testOuvert($pdo);
        $h .= '<div class="carte" style="border-left:4px solid ' . ($ouvert ? 'var(--couleur-succes)' : '#dc3545') . ';margin-bottom:24px;">';
        $h .= '<h3>' . ($ouvert ? 'Test ouvert aux séminaristes' : 'Test fermé aux séminaristes') . '</h3>';
        $h .= '<p>' . ($ouvert ? 'Les séminaristes dont le paiement est validé peuvent composer le test.' : 'Les séminaristes (paiement validé) ne peuvent pas encore composer le test.') . '</p>';
        $h .= blocFormParametre('test_ouvert', $ouvert, 'Ouvrir le test aux séminaristes', 'Fermer le test') . '</div>';
        if (estScientifique()) {
            $co = correctionOuverte($pdo);
            $h .= '<div class="carte" style="border-left:4px solid ' . ($co ? 'var(--couleur-succes)' : '#dc3545') . ';margin-bottom:24px;">';
            $h .= '<h3>' . ($co ? 'Correction du test visible par les séminaristes' : 'Correction du test verrouillée') . '</h3>';
            $h .= '<p>' . ($co ? 'Les séminaristes ayant composé le test peuvent voir la correction détaillée de leurs réponses.' : 'Les séminaristes ne peuvent pas voir la correction détaillée de leur test.') . '</p>';
            $h .= blocFormParametre('correction_ouverte', $co, 'Déverrouiller la correction', 'Verrouiller la correction') . '</div>';
        }
    }
    return $h;
}

/** Appréciation littérale d'une note ramenée sur 20 (utilisée par le bulletin) */
function appreciationNote($ratio) {
    if ($ratio >= 16) return ['Excellent', 'vert'];
    if ($ratio >= 14) return ['Très bien', 'vert'];
    if ($ratio >= 12) return ['Bien', 'vert'];
    if ($ratio >= 10) return ['Passable', 'or'];
    return ['Insuffisant', 'rouge'];
}

/**
 * Observation automatique du bulletin, d'après la moyenne générale (/20).
 * Retourne une phrase, ou une chaîne vide si la moyenne n'est pas encore calculée.
 */
function bulletinObservation($moyenne) {
    if ($moyenne === null) return '';
    $m = (float)$moyenne;
    if ($m >= 16) return 'Excellent travail. Félicitations pour ce résultat remarquable.';
    if ($m >= 14) return 'Très bien. Continuez sur cette lancée.';
    if ($m >= 12) return 'Bien. Des efforts soutenus permettront de progresser encore.';
    if ($m >= 10) return 'Passable. Des efforts supplémentaires sont attendus.';
    return 'Insuffisant. Un effort important est attendu, avec un suivi renforcé.';
}

/**
 * Recalcule le dortoir (et le niveau si Pépinière) d'un séminariste existant
 * après modification de son âge/genre, en ajustant proprement les compteurs
 * d'occupation des dortoirs (pas de double comptage).
 */
function recalculerDortoirSeminariste(PDO $pdo, array $ancien, $nouvelAge, $nouveauGenre) {
    $ancienDortoir = $ancien['dortoir'];
    $etaitPepiniere = ($ancienDortoir === 'Pépinière');
    $doitEtrePepiniere = ($nouvelAge <= AGE_PEPINIERE_SEUIL);

    // Toujours Pépinière : rien à changer sur le dortoir
    if ($etaitPepiniere && $doitEtrePepiniere) {
        $niveauAffecte = $ancien['test_complete'] ? $ancien['niveau_affecte'] : 'Pépinière';
        return ['dortoir' => 'Pépinière', 'niveau_affecte' => $niveauAffecte];
    }

    // Toujours un dortoir normal, même genre : on ne reshuffle pas inutilement
    if (!$etaitPepiniere && !$doitEtrePepiniere && $ancien['genre'] === $nouveauGenre && $ancienDortoir) {
        return ['dortoir' => $ancienDortoir, 'niveau_affecte' => $ancien['niveau_affecte']];
    }

    // Transition : on libère l'ancien dortoir suivi (s'il y en avait un, hors Pépinière)
    if (!$etaitPepiniere && $ancienDortoir) {
        $pdo->prepare("UPDATE dortoirs SET occupation = GREATEST(occupation - 1, 0) WHERE nom = ?")->execute([$ancienDortoir]);
    }

    if ($doitEtrePepiniere) {
        $niveauAffecte = $ancien['test_complete'] ? $ancien['niveau_affecte'] : 'Pépinière';
        return ['dortoir' => 'Pépinière', 'niveau_affecte' => $niveauAffecte];
    }

    $nouveauDortoir = affecterDortoir($pdo, $nouveauGenre, $nouvelAge);
    // Si le séminariste sort de Pépinière sans avoir composé de test, on retire le niveau "Pépinière"
    $niveauAffecte = ($ancien['niveau_affecte'] === 'Pépinière' && !$ancien['test_complete']) ? null : $ancien['niveau_affecte'];
    return ['dortoir' => $nouveauDortoir, 'niveau_affecte' => $niveauAffecte];
}

function redirect($url) {
    if (strpos($url, '/') === 0 && strpos($url, '//') !== 0) {
        $url = BASE_URL . $url;
    }
    header("Location: $url");
    exit;
}

/** Valide un paiement et génère le code secret du reçu (utilisé dans le QR code). */
function validerPaiement(PDO $pdo, int $paiementId, ?int $validateurId): bool {
    $code = bin2hex(random_bytes(12));
    // Paiement en espèces reçu par la commission Finance : on garde une référence interne pour le reçu.
    $st = $pdo->prepare("UPDATE paiements SET statut = 'validé', paye_declare = 1, reference_transaction = IF(reference_transaction = '' OR reference_transaction IS NULL, CONCAT('ESPECES-', id), reference_transaction), admin_validateur_id = ?, code_recu = COALESCE(code_recu, ?), date_validation = NOW(), montant = ? WHERE id = ? AND statut <> 'validé'");
    $st->execute([$validateurId, $code, FRAIS_PARTICIPATION, $paiementId]);
    return $st->rowCount() > 0;
}

/** Répartit un nom en 1 ou 2 lignes équilibrées (majuscules) pour le badge. */
function josLignesNom($nom, $majuscules = true) {
    $mots = preg_split('/\s+/u', trim($majuscules ? mb_strtoupper($nom, 'UTF-8') : (string)$nom), -1, PREG_SPLIT_NO_EMPTY);
    if (count($mots) <= 1) { return $mots ?: ['']; }
    $meilleur = null; $score = PHP_INT_MAX;
    for ($i = 1; $i < count($mots); $i++) {
        $a = implode(' ', array_slice($mots, 0, $i));
        $b = implode(' ', array_slice($mots, $i));
        $s = max(mb_strlen($a), mb_strlen($b));
        // à longueur égale on préfère la première ligne la plus longue (comme la maquette : « CHEICK OMER / DIARRA »)
        if ($s < $score || ($s === $score && mb_strlen($a) >= mb_strlen($b))) { $score = $s; $meilleur = [$a, $b]; }
    }
    return $meilleur;
}

/**
 * Sépare « nom et prénoms » pour le badge commission : [NOM en majuscules, Prénoms en minuscules avec majuscule initiale].
 * Si la saisie mélange des mots en MAJUSCULES et d'autres non, les majuscules forment le nom ; sinon le 1er mot est le nom.
 */
function josNomPrenoms($nomPrenoms) {
    $mots = preg_split('/\s+/u', trim((string)$nomPrenoms), -1, PREG_SPLIT_NO_EMPTY);
    if (!$mots) { return ['', '']; }
    if (count($mots) === 1) { return [mb_strtoupper($mots[0], 'UTF-8'), '']; }
    $maj = []; $autres = [];
    foreach ($mots as $m) {
        if (mb_strlen($m, 'UTF-8') > 1 && $m === mb_strtoupper($m, 'UTF-8') && preg_match('/\p{L}/u', $m)) { $maj[] = $m; } else { $autres[] = $m; }
    }
    if ($maj && $autres) { $nom = implode(' ', $maj); $prenoms = implode(' ', $autres); }
    else { $nom = $mots[0]; $prenoms = implode(' ', array_slice($mots, 1)); }
    return [mb_strtoupper($nom, 'UTF-8'), mb_convert_case(mb_strtolower($prenoms, 'UTF-8'), MB_CASE_TITLE, 'UTF-8')];
}

/** Textes du badge séminariste (modèle orange 638 x 1016). */
function josPrenomsNom($nomPrenoms) {
    [$nom, $prenoms] = josNomPrenoms($nomPrenoms);
    return trim($prenoms . ' ' . $nom);
}

function josBadgeSeminaristeTextes(array $s) {
    [$nom, $prenoms] = josNomPrenoms($s['nom_prenoms']);
    $d = trim((string)($s['dortoir'] ?? ''));
    if ($d !== '' && !preg_match('/^(dortoir|p[ée]pini[èe]re)/iu', $d)) { $d = 'Dortoir ' . $d; }
    return [
        'nom' => $nom, 'prenoms' => $prenoms, 'matricule' => (string)($s['matricule'] ?? ''),
        // la police des badges n'a pas le « Ī » : on écrit I (BASĪRA -> BASIRA)
        'dortoir' => $d, 'niveau' => strtr(mb_strtoupper((string)(($s['niveau_affecte'] ?? '') ?: 'Non affecté'), 'UTF-8'), ['Ī' => 'I']),
    ];
}

/** Mise en page du badge commission (repère 638 x 1016) : lignes de prénoms, taille, décalage vertical. */
function josBadgeCommissionMiseEnPage($nomPrenoms, $commission) {
    [$nom, $prenoms] = josNomPrenoms($nomPrenoms);
    $prLignes = $prenoms === '' ? [] : (mb_strlen($prenoms, 'UTF-8') > 16 ? josLignesNom($prenoms, false) : [$prenoms]);
    $prLignes = array_slice($prLignes, 0, 2);
    $deuxLignes = count($prLignes) > 1;
    $com = mb_strtoupper(nomCommissionComplet($commission), 'UTF-8');
    $comLignes = mb_strlen($com, 'UTF-8') > 20 ? josLignesNom($com) : [$com];
    return [
        'nom' => $nom, 'prenoms' => $prLignes,
        'dy' => $deuxLignes ? -22 : 0,
        // prénoms d'abord (petits), NOM ensuite (grand) : positions hautes (repère 638 x 1016)
        'pt' => $deuxLignes ? 422 : 446, 'nt' => $prLignes ? ($deuxLignes ? 513.5 : 496) : 450.5,
        'prTaille' => $deuxLignes ? 36 : 44, 'prPas' => $deuxLignes ? 40 : 44,
        'com' => $comLignes, 'comTaille' => count($comLignes) > 1 ? 58 : 80,
    ];
}

/** Numéro de téléphone local : chiffres uniquement, sans indicatif 225 (ex : +225 05 46 15 53 98 => 0546155398). */
function numeroLocal($tel) {
    $n = preg_replace('/\D+/', '', (string)$tel);
    if (strpos($n, '00225') === 0) { $n = substr($n, 5); }
    elseif (strpos($n, '225') === 0 && strlen($n) >= 12) { $n = substr($n, 3); }
    return $n;
}

function synchroniserIdentifiantContact(PDO $pdo, $colonne, $id, $ancienContact, $nouveauContact) {
    if ($ancienContact === $nouveauContact || !in_array($colonne, ['membre_id', 'seminariste_id'], true)) { return null; }
    $st = $pdo->prepare("SELECT id, identifiant FROM comptes WHERE $colonne = ? LIMIT 1");
    $st->execute([$id]);
    $c = $st->fetch();
    if (!$c || $c['identifiant'] !== $ancienContact) { return null; }
    $st = $pdo->prepare("SELECT COUNT(*) FROM comptes WHERE identifiant = ? AND id <> ?");
    $st->execute([$nouveauContact, $c['id']]);
    if ($st->fetchColumn() > 0) { return null; }
    $pdo->prepare("UPDATE comptes SET identifiant = ? WHERE id = ?")->execute([$nouveauContact, $c['id']]);
    return $nouveauContact;
}

/** Table de stockage durable des photos (le disque du conteneur est éphémère sur Render). */
function photoTableBase(PDO $pdo) {
    $pdo->exec("CREATE TABLE IF NOT EXISTS photos_stockees (
        nom VARCHAR(120) NOT NULL PRIMARY KEY,
        mime VARCHAR(40) NOT NULL,
        donnees MEDIUMBLOB NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function photoSauvegarderEnBase($nom, $chemin, $ext) {
    global $pdo;
    try {
        photoTableBase($pdo);
        $mimes = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
        $st = $pdo->prepare("INSERT INTO photos_stockees (nom, mime, donnees) VALUES (?,?,?) ON DUPLICATE KEY UPDATE mime = VALUES(mime), donnees = VALUES(donnees)");
        $st->bindValue(1, $nom);
        $st->bindValue(2, $mimes[$ext] ?? 'image/jpeg');
        $st->bindValue(3, file_get_contents($chemin), PDO::PARAM_LOB);
        $st->execute();
    } catch (Throwable $e) {
        error_log('Sauvegarde photo en base échouée : ' . $e->getMessage());
    }
}

/** Adresse publique du site (https), utilisée pour les liens à partager. */
function urlSite() {
    // Nom de domaine officiel (variable d'environnement SITE_DOMAIN sur Render) : les liens à partager l'utilisent toujours,
    // même si l'administrateur est connecté par l'adresse technique onrender.com.
    $officiel = trim((string)getenv('SITE_DOMAIN'));
    $officiel = preg_replace('#^https?://#i', '', $officiel);
    $officiel = rtrim($officiel, '/');
    if ($officiel !== '' && preg_match('/^[a-z0-9.-]+$/i', $officiel)) { return 'https://' . $officiel . BASE_URL; }
    $hote = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return 'https://' . $hote . BASE_URL;
}

/* ------------------------------------------------------------------ */
/*  Paramètres du site + journal d'activité                            */
/* ------------------------------------------------------------------ */

/** Valeur d'un paramètre du site (table parametres), ou $defaut. */
function parametre($cle, $defaut = null) {
    global $JOS_PARAMS;
    return $JOS_PARAMS[$cle] ?? $defaut;
}

function journalPreparer(PDO $pdo) {
    static $ok = false;
    if ($ok) return;
    $ok = true;
    $drapeau = sys_get_temp_dir() . '/jospia_journal_ok';
    if (is_file($drapeau)) return;
    $pdo->exec("CREATE TABLE IF NOT EXISTS journal_activite (
        id INT AUTO_INCREMENT PRIMARY KEY, compte_id INT NULL, nom VARCHAR(150) NOT NULL DEFAULT '', role VARCHAR(20) NOT NULL DEFAULT '',
        action VARCHAR(150) NOT NULL, cible VARCHAR(200) NOT NULL DEFAULT '', ip VARCHAR(45) NOT NULL DEFAULT '',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP, INDEX idx_journal_date (created_at), INDEX idx_journal_compte (compte_id)) ENGINE=InnoDB");
    @file_put_contents($drapeau, '1');
}

/** Tickets de paiement numérotés avec code (table créée au premier usage). */
function ticketsPreparer(PDO $pdo) {
    static $ok = false;
    if ($ok) return;
    $ok = true;
    $pdo->exec("CREATE TABLE IF NOT EXISTS tickets (
        id INT AUTO_INCREMENT PRIMARY KEY, numero INT NOT NULL, code VARCHAR(20) NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uniq_ticket_numero (numero), UNIQUE KEY uniq_ticket_code (code)) ENGINE=InnoDB");
}

/** Le séminariste doit saisir un numéro de ticket valide (généré par la Finance) et non encore utilisé. */
function ticketsInscriptionPreparer(PDO $pdo) {
    static $ok = false;
    if ($ok) return;
    $ok = true;
    ticketsPreparer($pdo);
    $st = $pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'seminaristes' AND column_name = 'ticket_code'");
    if (!(int)$st->fetchColumn()) {
        $pdo->exec("ALTER TABLE seminaristes ADD COLUMN ticket_code VARCHAR(20) NULL, ADD UNIQUE KEY uniq_sem_ticket (ticket_code)");
    }
}

/** Met un numéro saisi au format des tickets : « ki 1 », « KI-001 » -> « KI001 ». */
function ticketNormaliser($saisie) {
    $t = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)$saisie));
    if (preg_match('/^([A-Z]{2})0*([0-9]{1,3})$/', $t, $m)) return $m[1] . str_pad($m[2], 3, '0', STR_PAD_LEFT);
    return $t;
}

/** Vérifie un numéro de ticket pour l'inscription. Retourne [code normalisé, null] si valide, sinon [code, message d'erreur]. */
function ticketVerifierPourInscription(PDO $pdo, $saisie) {
    ticketsInscriptionPreparer($pdo);
    $code = ticketNormaliser($saisie);
    if ($code === '') return [$code, "Saisissez le numéro inscrit sur votre ticket."];
    $st = $pdo->prepare("SELECT COUNT(*) FROM tickets WHERE code = ?");
    $st->execute([$code]);
    if (!(int)$st->fetchColumn()) return [$code, "Le numéro de ticket « $code » n'est pas reconnu. Vérifiez le numéro inscrit sur votre ticket ou rapprochez-vous de la commission Finance."];
    $st = $pdo->prepare("SELECT COUNT(*) FROM seminaristes WHERE ticket_code = ?");
    $st->execute([$code]);
    if ((int)$st->fetchColumn()) return [$code, "Le ticket « $code » a déjà été utilisé pour une inscription. Un ticket = un participant."];
    return [$code, null];
}

/** Séries de tickets : 5 séries (KI, AS, MS, OK, NS) de 5 souches de 20 tickets = 500 tickets. */
const TICKETS_SERIES = ['KI', 'AS', 'MS', 'OK', 'NS'];
const TICKETS_PAR_SOUCHE = 20;
const TICKETS_SOUCHES_PAR_SERIE = 5;

/** Infos d'un ticket d'après son code (ex. KI021) : série, rang dans la série, souche (1 à 5), plage de la souche. */
function ticketInfoCode($code) {
    $code = (string)$code;
    $serie = substr($code, 0, 2); $rang = max(1, (int)substr($code, 2));
    $souche = intdiv($rang - 1, TICKETS_PAR_SOUCHE) + 1;
    $d = ($souche - 1) * TICKETS_PAR_SOUCHE + 1; $f = $souche * TICKETS_PAR_SOUCHE;
    return ['serie' => $serie, 'rang' => $rang, 'souche' => $souche, 'code' => $code,
            'plage' => $serie . str_pad((string)$d, 3, '0', STR_PAD_LEFT) . ' à ' . $serie . str_pad((string)$f, 3, '0', STR_PAD_LEFT)];
}

/** État des lots : lots déjà générés par lettre, dernière lettre utilisée. */
function ticketsEtatLots(PDO $pdo) {
    ticketsPreparer($pdo);
    $codes = $pdo->query("SELECT code FROM tickets ORDER BY numero")->fetchAll(PDO::FETCH_COLUMN);
    $utilises = array_fill_keys(TICKETS_SERIES, 0); $dernier = '';
    foreach (array_chunk($codes, TICKETS_PAR_SOUCHE) as $lot) { $l = substr($lot[0], 0, 2); $dernier = $l; if (isset($utilises[$l])) $utilises[$l]++; }
    return ['total' => count($codes), 'utilises' => $utilises, 'dernier' => $dernier];
}

/**
 * Génère UN lot de 20 tickets (une souche) pour la lettre choisie (KI, AS, MS, OK ou NS).
 * Règles : 5 lots au maximum par lettre ; on ne peut pas enchaîner deux lots de la même lettre
 * (après les 20 tickets d'une lettre, on passe obligatoirement par une autre lettre).
 * Retourne [premier numéro, dernier numéro] ou une chaîne d'erreur.
 */
function ticketsGenererLot(PDO $pdo, $lettre) {
    $lettre = strtoupper(trim((string)$lettre));
    if (!in_array($lettre, TICKETS_SERIES, true)) return "Choisissez une lettre dans la liste.";
    $e = ticketsEtatLots($pdo);
    if ($e['total'] >= count(TICKETS_SERIES) * TICKETS_PAR_SOUCHE * TICKETS_SOUCHES_PAR_SERIE) return "Les 500 tickets sont déjà générés.";
    if ($e['utilises'][$lettre] >= TICKETS_SOUCHES_PAR_SERIE) return "La lettre $lettre a déjà ses " . TICKETS_SOUCHES_PAR_SERIE . " souches (" . $lettre . "001 à " . $lettre . "100).";
    if ($e['dernier'] === $lettre) return "Le lot précédent est déjà en $lettre : après les 20 tickets d'une lettre, il faut passer par une autre lettre.";
    $k = $e['utilises'][$lettre] + 1;
    $debut = $e['total'] + 1;
    $ins = $pdo->prepare("INSERT INTO tickets (numero, code) VALUES (?, ?)");
    for ($i = 1; $i <= TICKETS_PAR_SOUCHE; $i++) { $ins->execute([$debut + $i - 1, $lettre . str_pad((string)(($k - 1) * TICKETS_PAR_SOUCHE + $i), 3, '0', STR_PAD_LEFT)]); }
    return [$debut, $debut + TICKETS_PAR_SOUCHE - 1];
}

/** Supprime tous les tickets générés (pour recommencer à zéro). */
function ticketsReinitialiser(PDO $pdo) {
    ticketsPreparer($pdo);
    $pdo->exec("DELETE FROM tickets");
    $pdo->exec("ALTER TABLE tickets AUTO_INCREMENT = 1");
}

/** Enregistre une action dans le journal (ne provoque jamais d'erreur visible). */
function journaliser(PDO $pdo, $action, $cible = '', $compte = null) {
    try {
        journalPreparer($pdo);
        $c = $compte ?: ($_SESSION['compte'] ?? null);
        $pdo->prepare("INSERT INTO journal_activite (compte_id, nom, role, action, cible, ip) VALUES (?,?,?,?,?,?)")
            ->execute([$c['id'] ?? null, (string)($c['nom_affiche'] ?? ($c['identifiant'] ?? '')), (string)($c['role'] ?? ''), mb_substr((string)$action, 0, 150), mb_substr((string)$cible, 0, 200), substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45)]);
    } catch (Throwable $e) { error_log('Journal : ' . $e->getMessage()); }
}

/**
 * Journal automatique : toute action de modification faite par un compte du personnel
 * (admin, super admin, finance, scientifique) est enregistrée : qui, quoi, sur qui.
 */
function journalAutomatique(PDO $pdo) {
    $u = $_SESSION['compte'] ?? null;
    if (!$u || !in_array($u['role'], ['admin', 'superadmin', 'finance', 'scientifique', 'securite', 'protocole', 'logistique'], true)) return;
    $script = basename($_SERVER['SCRIPT_NAME'] ?? '', '.php');
    if (in_array($script, ['login', 'logout'], true)) return;
    $methode = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    $action = null;
    if ($methode === 'POST') {
        $action = $_POST['action'] ?? ($_POST['cle'] ?? ($_POST['ouvrir'] ?? ($_POST['publier'] ?? 'enregistrer')));
    } else {
        foreach (['supprimer' => 'supprimer', 'publier' => 'publier', 'reset' => 'reset', 'activer' => 'activer', 'desactiver' => 'désactiver'] as $k => $a) {
            if (isset($_GET[$k])) { $action = $a; break; }
        }
        if ($script === 'pdf') { $action = 'télécharger PDF ' . ($_GET['type'] ?? ''); }
    }
    if ($action === null) return;

    $libelles = [
        'paiements' => 'Paiements', 'seminaristes' => 'Séminaristes', 'commissions' => 'Membres commission',
        'edit_seminariste' => 'Modification séminariste', 'edit_membre' => 'Modification membre', 'edit_user' => 'Modification compte admin',
        'users' => 'Comptes admin', 'identifiants' => 'Identifiants', 'notes' => 'Saisie des notes', 'matieres' => 'Matières et résultats',
        'questions' => 'Questions du test', 'config_quiz' => 'Config quiz', 'test_entree' => "Test d'entrée", 'listes' => 'Listes',
        'dortoirs' => 'Dortoirs', 'parametres' => 'Paramètres du site', 'verifier' => 'Vérification de reçu', 'scanner' => 'Scanner de reçus', 'pdf' => 'Document',
        'critiques' => 'Critiques', 'correction' => 'Correction',
    ];
    $verbes = ['valider' => 'a validé', 'rejeter' => 'a rejeté', 'supprimer' => 'a supprimé', 'publier' => 'a publié', 'reset' => 'a réinitialisé'];
    $verbe = $verbes[$action] ?? ('a fait « ' . $action . ' »');
    $libelle = ($libelles[$script] ?? $script) . ' : ' . $verbe;

    // Personne / élément concerné (résolu AVANT l'exécution de l'action : l'élément peut être supprimé ensuite)
    $id = (int)($_POST['paiement_id'] ?? $_POST['id'] ?? $_GET['id'] ?? $_GET['supprimer'] ?? 0);
    $cible = '';
    try {
        if ($id > 0) {
            if ($script === 'paiements') {
                $st = $pdo->prepare("SELECT s.nom_prenoms FROM paiements p JOIN seminaristes s ON s.id = p.seminariste_id WHERE p.id = ?");
            } elseif (in_array($script, ['seminaristes', 'edit_seminariste', 'listes', 'notes', 'pdf', 'correction', 'seminariste_detail'], true)) {
                $tMembre = $script === 'pdf' && in_array($_GET['type'] ?? '', ['badge_com', 'diplome_com'], true);
                $st = $pdo->prepare($tMembre ? "SELECT nom_prenoms FROM membres_commission WHERE id = ?" : "SELECT nom_prenoms FROM seminaristes WHERE id = ?");
            } elseif (in_array($script, ['commissions', 'edit_membre'], true)) {
                $st = $pdo->prepare("SELECT nom_prenoms FROM membres_commission WHERE id = ?");
            } elseif (in_array($script, ['users', 'edit_user'], true)) {
                $st = $pdo->prepare("SELECT nom_affiche FROM comptes WHERE id = ?");
            } else { $st = null; }
            if ($st) { $st->execute([$id]); $cible = (string)$st->fetchColumn(); }
        }
    } catch (Throwable $e) { $cible = ''; }
    if ($cible === '' && $id > 0) { $cible = '#' . $id; }
    if ($script === 'pdf' && isset($_GET['tous'])) { $cible = 'tous'; }

    $compte = $u;
    register_shutdown_function(function () use ($pdo, $libelle, $cible, $compte) { journaliser($pdo, $libelle, $cible, $compte); });
}

/* ---------- Visiteurs (gérés par la commission Sécurité) ---------- */
function visiteursPreparer(PDO $pdo) {
    static $ok = false;
    if ($ok) return;
    $ok = true;
    rolesPreparer($pdo);
    $pdo->exec("CREATE TABLE IF NOT EXISTS visiteurs (
        id INT AUTO_INCREMENT PRIMARY KEY, nom_prenoms VARCHAR(150) NOT NULL, contact VARCHAR(20) NOT NULL,
        motif VARCHAR(255) NOT NULL DEFAULT '', heure_arrivee DATETIME NOT NULL, heure_sortie DATETIME NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP, INDEX idx_vis_contact (contact), INDEX idx_vis_arrivee (heure_arrivee)) ENGINE=InnoDB");
    // table créée avant l'ajout du motif : on ajoute la colonne
    if (!$pdo->query("SHOW COLUMNS FROM visiteurs LIKE 'motif'")->fetch()) {
        $pdo->exec("ALTER TABLE visiteurs ADD COLUMN motif VARCHAR(255) NOT NULL DEFAULT '' AFTER contact");
    }
}

/** « 2026-12-24T14:30 » (champ datetime-local) -> « 2026-12-24 14:30:00 », ou null si invalide. */
function dateHeureSaisie($v) {
    $v = trim((string)$v);
    if ($v === '') return null;
    $t = strtotime(str_replace('T', ' ', $v));
    return $t ? date('Y-m-d H:i:s', $t) : null;
}
function dateHeureAffiche($v) { return $v ? date('d/m/Y H:i', strtotime($v)) : '-'; }
function dateHeureChamp($v) { return $v ? date('Y-m-d\TH:i', strtotime($v)) : ''; }

/** Ajoute le rôle « securite » à la colonne comptes.role si elle ne l'accepte pas encore (migration automatique). */
function rolesPreparer(PDO $pdo) {
    try {
        $col = $pdo->query("SHOW COLUMNS FROM comptes LIKE 'role'")->fetch();
        $type = (string)($col['Type'] ?? $col['type'] ?? '');
        if ($type !== '' && (stripos($type, "'securite'") === false || stripos($type, "'mg'") === false || stripos($type, "'protocole'") === false || stripos($type, "'sante'") === false || stripos($type, "'communication'") === false || stripos($type, "'logistique'") === false || stripos($type, "'restauration'") === false)) {
            $pdo->exec("ALTER TABLE comptes MODIFY role ENUM('membre','seminariste','admin','superadmin','finance','scientifique','securite','mg','protocole','sante','communication','logistique','restauration') NOT NULL DEFAULT 'membre'");
        }
    } catch (Throwable $e) { error_log('Migration rôle sécurité : ' . $e->getMessage()); }
}

/* ---------- Rapports journaliers des commissions ---------- */
function rapportsPreparer(PDO $pdo) {
    static $ok = false;
    if ($ok) return;
    $ok = true;
    $pdo->exec("CREATE TABLE IF NOT EXISTS rapports_journaliers (
        id INT AUTO_INCREMENT PRIMARY KEY, commission VARCHAR(100) NOT NULL, date_rapport DATE NOT NULL,
        activites TEXT NOT NULL, difficultes TEXT NULL, previsions TEXT NULL,
        auteur_id INT NULL, auteur_nom VARCHAR(150) NOT NULL DEFAULT '',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL,
        INDEX idx_rapport_com (commission), INDEX idx_rapport_date (date_rapport)) ENGINE=InnoDB");
}

function normaliserCommission($c) {
    return strtr(mb_strtoupper(trim((string)$c), 'UTF-8'), ['É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Î' => 'I', 'Ô' => 'O', 'À' => 'A', 'Ç' => 'C']);
}

/** Commission du compte connecté (membre de commission ou compte Finance / Scientifique / Sécurité), ou null. */
function commissionPropre(PDO $pdo) {
    $u = utilisateurCourant();
    if (!$u) return null;
    $cible = null;
    if ($u['role'] === 'membre' && !empty($u['membre_id'])) {
        $st = $pdo->prepare("SELECT commission FROM membres_commission WHERE id = ?");
        $st->execute([$u['membre_id']]);
        $cible = (string)$st->fetchColumn();
    } elseif ($u['role'] === 'finance') { $cible = 'FINANCE'; }
    elseif ($u['role'] === 'scientifique') { $cible = 'SCIENTIFIQUE'; }
    elseif ($u['role'] === 'securite') { $cible = 'SÉCURITÉ'; }
    elseif ($u['role'] === 'protocole') { $cible = 'PROTOCOLE'; }
    elseif ($u['role'] === 'logistique') { $cible = 'LOGISTIQUE'; }
    elseif ($u['role'] === 'admin' || $u['role'] === 'superadmin') { $cible = 'ADMINISTRATION'; }
    if (!$cible) return null;
    $n = normaliserCommission($cible);
    foreach (listeCommissions() as $c) { if (normaliserCommission($c) === $n) return $c; }
    return null;
}

/** Affiche un rapport journalier sous forme de lettre (texte justifié). $actions = HTML des boutons. */
function lettreRapportHtml(array $r, $actions = '') {
    $mois = ['janvier','février','mars','avril','mai','juin','juillet','août','septembre','octobre','novembre','décembre'];
    $fr = function ($d) use ($mois) { $t = strtotime($d); $j = (int)date('j', $t); return $j . ($j === 1 ? 'er' : '') . ' ' . $mois[(int)date('n', $t) - 1] . ' ' . date('Y', $t); };
    $h = '<article class="lettre"><div class="lettre-bande"></div><div class="lettre-entete"><img src="' . BASE_URL . '/assets/img/bulletin_entete.png" alt="AEEMCI - JOSPIA"></div>';
    $h .= '<div class="lettre-tete"><div><strong>Commission ' . e($r['commission']) . '</strong>' . (normaliserCommission($r['commission']) === 'ADMINISTRATION' ? '' : '<br><small>Responsable : ' . e($r['auteur_nom'] ?: '-') . '</small>') . '</div>';
    $h .= '<div class="lettre-lieu">Abidjan, le ' . e($fr($r['created_at'] ?: $r['date_rapport'])) . '</div></div>';
    $h .= '<div class="lettre-dest"><small>À l\'attention de</small><br><strong>Messieurs les Managers généraux</strong></div>';
    $h .= '<div class="lettre-objet">Objet : Rapport journalier du ' . e($fr($r['date_rapport'])) . '</div>';
    $h .= '<p class="lettre-p">Messieurs,</p>';
    $h .= '<p class="lettre-p lettre-j">Nous avons l\'honneur de vous rendre compte des activités de la commission ' . e($r['commission']) . ' pour la journée du ' . e($fr($r['date_rapport'])) . '.</p>';
    foreach ([['1. Activités réalisées', 'activites'], ['2. Difficultés rencontrées', 'difficultes'], ['3. Prévisions et besoins', 'previsions']] as [$lib, $cle]) {
        if (trim((string)($r[$cle] ?? '')) === '') continue;
        $h .= '<h4 class="lettre-titre">' . e($lib) . '</h4>';
        foreach (preg_split('/\R+/u', trim((string)$r[$cle])) as $para) { if (trim($para) !== '') $h .= '<p class="lettre-p lettre-j">' . e(trim($para)) . '</p>'; }
    }
    $h .= '<p class="lettre-p lettre-j">Veuillez agréer, Messieurs, l\'expression de nos salutations distinguées.</p>';
    $h .= '<div class="lettre-sign"><small>Le responsable de la commission ' . e($r['commission']) . ',</small>' . (normaliserCommission($r['commission']) === 'ADMINISTRATION' ? '' : '<br><strong>' . e($r['auteur_nom'] ?: '-') . '</strong>') . '</div>';
    $h .= '<div class="lettre-meta">Déposé le ' . e(date('d/m/Y H:i', strtotime($r['created_at']))) . (!empty($r['updated_at']) ? ' · modifié le ' . e(date('d/m/Y H:i', strtotime($r['updated_at']))) : '') . '</div>';
    if ($actions !== '') $h .= '<div class="lettre-actions no-print">' . $actions . '</div>';
    return $h . '</article>';
}

/* ------------------------------------------------------------------ */
/*  Inscription séminariste : création du dossier + inscriptions en attente de paiement  */
/* ------------------------------------------------------------------ */

/** Crée le séminariste, son compte et sa ligne de paiement. $d : données validées du formulaire. */
function creerInscriptionSeminariste(PDO $pdo, array $d, $nomPhoto, $referenceTx = '', $waveSessionId = null, $payeDeclare = 1) {
    $dortoir = affecterDortoir($pdo, $d['genre'], $d['age']);
    $matricule = genererMatriculeSeminariste($pdo);
    $niveauAffecte = ($dortoir === 'Pépinière') ? 'Pépinière' : null;
    $pdo->prepare("INSERT INTO seminaristes
        (nom_prenoms, genre, niveau_etude, anyama, section, sous_comite_final, lieu_residence, maladie, maladie_autre, age, contact, photo, parent_nom, parent_lien, parent_contact, matricule, dortoir, niveau_affecte)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")->execute([
        $d['nom'], $d['genre'], $d['niveauEtude'], $d['anyama'], $d['section'], $d['section'], $d['lieuResidence'],
        $d['maladie'], $d['maladie'] === 'Autre' ? $d['maladieAutre'] : null, $d['age'], $d['contact'], $nomPhoto,
        $d['parentNom'], $d['parentLien'], $d['parentContact'], $matricule, $dortoir, $niveauAffecte
    ]);
    $sid = (int)$pdo->lastInsertId();

    [$identifiant, $motDePasse] = genererIdentifiantMotDePasse($d['contact']);
    $chk = $pdo->prepare("SELECT COUNT(*) FROM comptes WHERE identifiant = ?");
    $chk->execute([$identifiant]);
    if ($chk->fetchColumn() > 0) $identifiant .= '_' . $sid;
    $pdo->prepare("INSERT INTO comptes (identifiant, mot_de_passe, mdp_initial, role, seminariste_id, nom_affiche) VALUES (?,?,?,?,?,?)")
        ->execute([$identifiant, password_hash($motDePasse, PASSWORD_DEFAULT), $motDePasse, 'seminariste', $sid, $d['nom']]);

    paiementsPreparer($pdo);
    $pdo->prepare("INSERT INTO paiements (seminariste_id, reference_transaction, statut, numero_wave, montant, wave_session_id, paye_declare) VALUES (?, ?, 'en attente', ?, ?, ?, ?)")
        ->execute([$sid, (string)$referenceTx, $d['contact'], FRAIS_PARTICIPATION, $waveSessionId, $payeDeclare ? 1 : 0]);
    $pid = (int)$pdo->lastInsertId();
    return ['id' => $sid, 'paiement_id' => $pid, 'identifiant' => $identifiant, 'mdp' => $motDePasse, 'matricule' => $matricule, 'dortoir' => $dortoir];
}

/* ------------------------------------------------------------------ */
/*  QR code de la fiche d'inscription : vérification publique (vert = payé, rouge = refusé)  */
/* ------------------------------------------------------------------ */
function codeFichePreparer(PDO $pdo) {
    static $ok = false;
    if ($ok) return;
    $ok = true;
    try {
        $col = $pdo->query("SHOW COLUMNS FROM seminaristes LIKE 'code_fiche'")->fetch();
        if (!$col) { $pdo->exec("ALTER TABLE seminaristes ADD COLUMN code_fiche VARCHAR(40) NULL, ADD UNIQUE INDEX uniq_code_fiche (code_fiche)"); }
    } catch (Throwable $e) { error_log('Migration code_fiche : ' . $e->getMessage()); }
}

/** Code secret (non devinable) du séminariste pour son QR code ; créé à la première demande. */
function codeFiche(PDO $pdo, $seminaristeId) {
    codeFichePreparer($pdo);
    $st = $pdo->prepare("SELECT code_fiche FROM seminaristes WHERE id = ?");
    $st->execute([(int)$seminaristeId]);
    $code = (string)$st->fetchColumn();
    if ($code === '') {
        $code = bin2hex(random_bytes(10));
        $pdo->prepare("UPDATE seminaristes SET code_fiche = ? WHERE id = ? AND (code_fiche IS NULL OR code_fiche = '')")->execute([$code, (int)$seminaristeId]);
        $st->execute([(int)$seminaristeId]);
        $code = (string)$st->fetchColumn();
    }
    return $code;
}

/** Statut de paiement d'un séminariste : 'validé' | 'en attente' | 'rejeté' | 'aucun'. */
function statutPaiementSeminariste(PDO $pdo, $seminaristeId) {
    $st = $pdo->prepare("SELECT statut FROM paiements WHERE seminariste_id = ? ORDER BY (statut = 'validé') DESC, id DESC LIMIT 1");
    $st->execute([(int)$seminaristeId]);
    $v = $st->fetchColumn();
    return $v === false ? 'aucun' : (string)$v;
}

/** Adresse lue par le QR code de la fiche. */
function urlVerificationFiche(PDO $pdo, $seminaristeId) {
    return urlSite() . '/verification?c=' . codeFiche($pdo, $seminaristeId);
}

/** Bloc HTML « QR code de la fiche » (nécessite assets/js/vendor/qrcode.js). */
function blocQrFiche(PDO $pdo, $seminaristeId) {
    $url = urlVerificationFiche($pdo, $seminaristeId);
    $statut = statutPaiementSeminariste($pdo, $seminaristeId);
    $badge = $statut === 'validé' ? '<span class="pill pill-vert">Paiement validé</span>' : ($statut === 'rejeté' ? '<span class="pill" style="background:#fde8e8;color:#b42318;">Paiement rejeté</span>' : '<span class="pill pill-or">Paiement en attente</span>');
    return '<div class="fiche-qr" style="text-align:center;margin:18px 0 6px;"><div id="qr-fiche" data-url="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;"></div>'
        . '<div style="font-size:.82rem;color:var(--texte-doux);margin:6px 0;">Scannez ce QR code : <strong style="color:#0a8f3c;">vert = payé</strong>, <strong style="color:#c81e1e;">rouge = refusé</strong></div>' . $badge . '</div>'
        . '<script src="' . BASE_URL . '/assets/js/vendor/qrcode.js"></script><script>(function(){var el=document.getElementById("qr-fiche");if(!el||typeof qrcode==="undefined")return;var q=qrcode(0,"M");q.addData(el.getAttribute("data-url"));q.make();el.innerHTML=q.createSvgTag(5,2);})();</script>';
}

/* ------------------------------------------------------------------ */
/*  Autorisations de sortie du camp : demande -> MG/MGA -> Sécurité -> retour  */
/* ------------------------------------------------------------------ */
function sortiesPreparer(PDO $pdo) {
    static $ok = false;
    if ($ok) return;
    $ok = true;
    $pdo->exec("CREATE TABLE IF NOT EXISTS sorties (
        id INT AUTO_INCREMENT PRIMARY KEY, compte_id INT NOT NULL, type VARCHAR(20) NOT NULL DEFAULT 'membre', personne_id INT NULL,
        nom VARCHAR(150) NOT NULL, groupe VARCHAR(100) NOT NULL DEFAULT '', motif VARCHAR(255) NOT NULL,
        heure_sortie DATETIME NOT NULL, heure_retour DATETIME NOT NULL, statut VARCHAR(20) NOT NULL DEFAULT 'attente_mg',
        mg_nom VARCHAR(150) NULL, mg_at DATETIME NULL, refus_motif VARCHAR(255) NULL, secu_nom VARCHAR(150) NULL, secu_at DATETIME NULL,
        rentre_at DATETIME NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_sortie_compte (compte_id), INDEX idx_sortie_statut (statut)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE IF NOT EXISTS sorties_roles (compte_id INT NOT NULL, role VARCHAR(10) NOT NULL, PRIMARY KEY (compte_id, role)) ENGINE=InnoDB");
    try {
        if (!$pdo->query("SHOW COLUMNS FROM sorties LIKE 'refus_vu'")->fetch()) { $pdo->exec("ALTER TABLE sorties ADD COLUMN refus_vu TINYINT NOT NULL DEFAULT 0"); }
        if (!$pdo->query("SHOW COLUMNS FROM sorties LIKE 'jeton'")->fetch()) { $pdo->exec("ALTER TABLE sorties ADD COLUMN jeton VARCHAR(32) NULL"); }
        if (!$pdo->query("SHOW COLUMNS FROM sorties LIKE 'sorti_at'")->fetch()) { $pdo->exec("ALTER TABLE sorties ADD COLUMN sorti_at DATETIME NULL"); }
    } catch (Throwable $e) { error_log('Migration sorties : ' . $e->getMessage()); }
}

/** Jeton secret d'une autorisation de sortie (créé à la demande), utilisé dans le QR code. */
/** Autorisation (donnée par le superadmin uniquement) de refaire le test d'entrée. */
function testRepriseAutoPreparer(PDO $pdo) {
    static $ok = false;
    if ($ok) return;
    $ok = true;
    try {
        if (!$pdo->query("SHOW COLUMNS FROM seminaristes LIKE 'reprise_autorisee'")->fetch()) {
            $pdo->exec("ALTER TABLE seminaristes ADD COLUMN reprise_autorisee TINYINT NOT NULL DEFAULT 0");
        }
    } catch (Throwable $e) { error_log('Migration reprise test : ' . $e->getMessage()); }
}

/** Personnes (séminaristes ou membres) dont le nom contient tous les mots saisis. */
function sortiePersonnesTrouvees(PDO $pdo, string $saisie): array {
    $mots = array_values(array_filter(preg_split('/\s+/u', trim($saisie)), fn($m) => $m !== ''));
    if (!$mots) return [];
    $cond = implode(' AND ', array_fill(0, count($mots), 'nom_prenoms LIKE ?'));
    $params = array_map(fn($m) => '%' . $m . '%', $mots);
    $res = [];
    $st = $pdo->prepare("SELECT id, nom_prenoms, dortoir, niveau_affecte FROM seminaristes WHERE $cond ORDER BY nom_prenoms LIMIT 10");
    $st->execute($params);
    foreach ($st->fetchAll() as $r) {
        $res[] = ['type' => 'seminariste', 'id' => (int)$r['id'], 'nom' => $r['nom_prenoms'], 'groupe' => 'Séminariste - ' . ($r['niveau_affecte'] ?: ($r['dortoir'] ?? ''))];
    }
    $st = $pdo->prepare("SELECT id, nom_prenoms, commission FROM membres_commission WHERE $cond ORDER BY nom_prenoms LIMIT 10");
    $st->execute($params);
    foreach ($st->fetchAll() as $r) {
        $res[] = ['type' => 'membre', 'id' => (int)$r['id'], 'nom' => $r['nom_prenoms'], 'groupe' => 'Commission ' . ($r['commission'] ?? '')];
    }
    return $res;
}

/** Une personne précise, relue en base (le nom n'est jamais pris dans le formulaire). */
function sortiePersonneParId(PDO $pdo, string $type, int $id): ?array {
    if ($type === 'seminariste') {
        $st = $pdo->prepare("SELECT id, nom_prenoms, dortoir, niveau_affecte FROM seminaristes WHERE id = ?");
        $st->execute([$id]);
        $r = $st->fetch();
        return $r ? ['type' => 'seminariste', 'id' => $id, 'nom' => $r['nom_prenoms'], 'groupe' => 'Séminariste - ' . ($r['niveau_affecte'] ?: ($r['dortoir'] ?? '')), 'compte' => null] : null;
    }
    if ($type === 'membre') {
        $st = $pdo->prepare("SELECT id, nom_prenoms, commission FROM membres_commission WHERE id = ?");
        $st->execute([$id]);
        $r = $st->fetch();
        return $r ? ['type' => 'membre', 'id' => $id, 'nom' => $r['nom_prenoms'], 'groupe' => 'Commission ' . ($r['commission'] ?? ''), 'compte' => null] : null;
    }
    return null;
}

// Retour automatique : à l'heure de retour prévue, la présence est validée d'office.
function sortiesAutoRetour(PDO $pdo) {
    $pdo->exec("UPDATE sorties SET statut = 'rentre', rentre_at = heure_retour WHERE statut = 'autorisee' AND heure_retour <= NOW()");
}

function critiquesPreparer(PDO $pdo) {
    // L'auteur peut être un séminariste OU un membre de commission ; aucun des deux n'est visible hors du super administrateur principal.
    $col = $pdo->query("SHOW COLUMNS FROM critiques LIKE 'membre_id'")->fetch();
    if (!$col) $pdo->exec("ALTER TABLE critiques ADD COLUMN membre_id INT NULL AFTER seminariste_id");
    $pdo->exec("ALTER TABLE critiques MODIFY seminariste_id INT NULL");
}

function sortieJeton(PDO $pdo, $sortieId) {
    sortiesPreparer($pdo);
    $st = $pdo->prepare("SELECT jeton FROM sorties WHERE id = ?");
    $st->execute([(int)$sortieId]);
    $jeton = $st->fetchColumn();
    if (!$jeton) {
        $jeton = bin2hex(random_bytes(12));
        $pdo->prepare("UPDATE sorties SET jeton = ? WHERE id = ?")->execute([$jeton, (int)$sortieId]);
    }
    return $jeton;
}

/** URL de suivi d'une demande de sortie (contenue dans le QR code). */
function urlVerificationSortie(PDO $pdo, $sortieId) {
    return urlSite() . '/sortie_statut?id=' . (int)$sortieId . '&k=' . sortieJeton($pdo, $sortieId);
}

/** Image PNG du QR code d'un texte, en data-URI (affichage direct dans une balise img). */
function qrDataUri($texte, $cellule = 8) {
    require_once __DIR__ . '/qrcode_php.php';
    $qr = QRCode::getMinimumQRCode($texte, QR_ERROR_CORRECT_LEVEL_M);
    $nb = $qr->getModuleCount(); $marge = 4; $taille = ($nb + 2 * $marge) * $cellule;
    $im = imagecreatetruecolor($taille, $taille);
    imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));
    $noir = imagecolorallocate($im, 15, 77, 38);
    for ($r = 0; $r < $nb; $r++) for ($c = 0; $c < $nb; $c++) {
        if ($qr->isDark($r, $c)) imagefilledrectangle($im, ($c + $marge) * $cellule, ($r + $marge) * $cellule, ($c + $marge + 1) * $cellule - 1, ($r + $marge + 1) * $cellule - 1, $noir);
    }
    ob_start(); imagepng($im); $png = ob_get_clean(); imagedestroy($im);
    return 'data:image/png;base64,' . base64_encode($png);
}

/** Le super administrateur attribue le rôle « mg » (validation) ou « securite » (confirmation) à des comptes. */
function sortieRoleAttribue(PDO $pdo, $compteId, $role) {
    sortiesPreparer($pdo);
    $st = $pdo->prepare("SELECT COUNT(*) FROM sorties_roles WHERE compte_id = ? AND role = ?");
    $st->execute([(int)$compteId, $role]);
    return $st->fetchColumn() > 0;
}

/** Valide les demandes de sortie : administrateurs, ou compte à qui le super administrateur a attribué « MG / MGA ». */
function estMG() {
    static $cache = null;
    if ($cache !== null) return $cache;
    $u = utilisateurCourant();
    if (!$u) return $cache = false;
    if (in_array($u['role'], ['admin', 'superadmin', 'mg'], true)) return $cache = true;
    global $pdo;
    try { return $cache = sortieRoleAttribue($pdo, $u['id'], 'mg'); } catch (Throwable $e) { return $cache = false; }
}

/** Confirme les sorties (bouton OK) : commission Sécurité (et administrateurs). */
function estSortieSecurite() {
    return estSecurite();
}

/** Identité de la personne connectée pour une demande de sortie : [type, personne_id, nom, groupe]. */
function sortiePersonne(PDO $pdo, array $u) {
    if ($u['role'] === 'seminariste' && !empty($u['seminariste_id'])) {
        $st = $pdo->prepare("SELECT nom_prenoms, dortoir, niveau_affecte FROM seminaristes WHERE id = ?");
        $st->execute([$u['seminariste_id']]);
        $r = $st->fetch();
        return ['seminariste', (int)$u['seminariste_id'], (string)($r['nom_prenoms'] ?? $u['nom_affiche']), 'Séminariste - ' . ($r['niveau_affecte'] ?: ($r['dortoir'] ?? ''))];
    }
    if ($u['role'] === 'membre' && !empty($u['membre_id'])) {
        $st = $pdo->prepare("SELECT nom_prenoms, commission FROM membres_commission WHERE id = ?");
        $st->execute([$u['membre_id']]);
        $r = $st->fetch();
        return ['membre', (int)$u['membre_id'], (string)($r['nom_prenoms'] ?? $u['nom_affiche']), 'Commission ' . ($r['commission'] ?? '')];
    }
    $com = commissionPropre($pdo);
    return ['membre', null, (string)($u['nom_affiche'] ?: $u['identifiant']), $com ? 'Commission ' . $com : ucfirst((string)$u['role'])];
}

function libelleStatutSortie($st) {
    return ['attente_mg' => ['En attente du MG / MGA', 'pill-or'], 'refusee' => ['Refusée', 'pill-gris'], 'attente_securite' => ['Validée par le MG - en attente de la Sécurité', 'pill-or'],
            'autorisee' => ['Autorisation accordée', 'pill-vert'], 'rentre' => ['Rentré sur le camp', 'pill-vert'], 'annulee' => ['Annulée', 'pill-gris']][$st] ?? [$st, 'pill-gris'];
}

/** Nombre de demandes que la personne connectée doit traiter (pastille du menu). */
function sortiesATraiter(PDO $pdo) {
    try {
        $n = 0;
        sortiesPreparer($pdo);
        if (estMG()) $n += (int)$pdo->query("SELECT COUNT(*) FROM sorties WHERE statut = 'attente_mg'")->fetchColumn();
        if (estSortieSecurite()) $n += (int)$pdo->query("SELECT COUNT(*) FROM sorties WHERE statut = 'attente_securite'")->fetchColumn();
        return $n;
    } catch (Throwable $e) { return 0; }
}

/** Sortie autorisée en cours de la personne (pour l'alerte « heure épuisée »), ou null. */
function sortieEnCours(PDO $pdo, $compteId) {
    try {
        sortiesPreparer($pdo);
        $st = $pdo->prepare("SELECT * FROM sorties WHERE compte_id = ? AND statut = 'autorisee' ORDER BY id DESC LIMIT 1");
        $st->execute([(int)$compteId]);
        return $st->fetch() ?: null;
    } catch (Throwable $e) { return null; }
}

/** Dernière demande refusée que la personne n'a pas encore « vue » (message de refus), ou null. */
function sortieRefusee(PDO $pdo, $compteId) {
    try {
        sortiesPreparer($pdo);
        $st = $pdo->prepare("SELECT * FROM sorties WHERE compte_id = ? AND statut = 'refusee' AND refus_vu = 0 ORDER BY id DESC LIMIT 1");
        $st->execute([(int)$compteId]);
        return $st->fetch() ?: null;
    } catch (Throwable $e) { return null; }
}


/* ------------------------------------------------------------------ */
/*  Cadrage automatique des photos (visage centré dans le cercle / cadre du badge)  */
/* ------------------------------------------------------------------ */
/**
 * Position (px, py) entre 0 et 1 pour un affichage « cover » dans une fenêtre de rapport $ratio (largeur / hauteur) :
 * on repère les pixels « couleur de peau » et on centre la fenêtre sur le visage. Repli : [0.5, 0.25].
 */
function photoFocus(PDO $pdo, $nom, $ratio = 1.0) {
    static $cache = [];
    $cle = $nom . '|' . round($ratio, 3);
    if (isset($cache[$cle])) return $cache[$cle];
    $defaut = [0.5, 0.25];
    if (!$nom || !function_exists('imagecreatefromstring') || !preg_match('/^[A-Za-z0-9._-]{1,120}$/', $nom)) return $cache[$cle] = $defaut;
    try {
        $donnees = null;
        $f = __DIR__ . '/../uploads/photos/' . $nom;
        if (is_file($f)) $donnees = @file_get_contents($f);
        if (!$donnees) {
            photoTableBase($pdo);
            $st = $pdo->prepare("SELECT donnees FROM photos_stockees WHERE nom = ?");
            $st->execute([$nom]);
            $donnees = $st->fetchColumn();
        }
        $im = $donnees ? @imagecreatefromstring($donnees) : null;
        if (!$im) return $cache[$cle] = $defaut;
        $w0 = imagesx($im); $h0 = imagesy($im);
        $w = min(80, $w0); $h = max(1, (int)round($h0 * $w / $w0));
        $p = imagecreatetruecolor($w, $h);
        imagecopyresampled($p, $im, 0, 0, 0, 0, $w, $h, $w0, $h0);
        imagedestroy($im);
        $xs = []; $ys = [];
        for ($y = 0; $y < $h; $y++) for ($x = 0; $x < $w; $x++) {
            $c = imagecolorat($p, $x, $y);
            $r = ($c >> 16) & 255; $g = ($c >> 8) & 255; $b = $c & 255;
            $Y = 0.299 * $r + 0.587 * $g + 0.114 * $b;
            $cb = 128 - 0.168736 * $r - 0.331264 * $g + 0.5 * $b;
            $cr = 128 + 0.5 * $r - 0.418688 * $g - 0.081312 * $b;
            // pixel de peau (large pour couvrir les peaux foncées), pondéré vers le centre de l'image
            if ($Y > 35 && $Y < 235 && $cb > 80 && $cb < 125 && $cr > 143 && $cr < 178 && $r > $b) {
                $dx = abs($x / $w - 0.5); if ($dx > 0.42) continue;
                $xs[] = $x; $ys[] = $y;
            } elseif ($Y < 60) {
                // vêtements / voile / cheveux sombres : repère de la personne quand la peau n'est pas détectée (peaux foncées, visage couvert)
                $xs[] = $x; $ys[] = $y;
            }
        }
        imagedestroy($p);
        if (count($xs) < max(30, $w * $h * 0.03)) return $cache[$cle] = $defaut;
        sort($xs); sort($ys);
        $n = count($xs);
        $fx = $xs[(int)($n * 0.5)] / $w;
        $fy = $ys[(int)($n * 0.38)] / $h; // plutôt vers le haut de la zone de peau : le visage, pas le cou
        $ia = $w0 / $h0;
        $pos = [0.5, 0.5];
        if ($ia > $ratio) { // image plus large que la fenêtre : on décale horizontalement
            $vis = $ratio / $ia; // part visible de la largeur
            $pos[0] = $vis >= 1 ? 0.5 : max(0, min(1, ($fx - $vis / 2) / (1 - $vis)));
            $pos[1] = 0.5;
        } else { // image plus haute : on décale verticalement
            $vis = $ia / $ratio; // part visible de la hauteur
            // plafonné : sur les peaux foncées / vêtements proches de la peau, la détection descend vers le torse et coupe le haut du visage
            $pos[1] = $vis >= 1 ? 0.5 : max(0, min(0.2, ($fy - $vis * 0.46) / (1 - $vis)));
        }
        return $cache[$cle] = $pos;
    } catch (Throwable $e) { return $cache[$cle] = $defaut; }
}


/* ------------------------------------------------------------------ */
/*  Recadrage automatique sur le visage (détection : docker/face.py, OpenCV)  */
/* ------------------------------------------------------------------ */
function photoOctets(PDO $pdo, $nom) {
    $f = __DIR__ . '/../uploads/photos/' . $nom;
    $d = is_file($f) ? @file_get_contents($f) : false;
    if ($d) return $d;
    try {
        photoTableBase($pdo);
        $st = $pdo->prepare("SELECT donnees FROM photos_stockees WHERE nom = ?");
        $st->execute([$nom]);
        $d = $st->fetchColumn();
    } catch (Throwable $e) { $d = false; }
    return $d ?: null;
}

/** Visage principal de la photo : ['iw','ih','x','y','w','h'] (x,y,w,h en fractions de l'image) ou null. Résultat mémorisé en base. */
function photoVisage(PDO $pdo, $nom) {
    static $cache = [];
    if (isset($cache[$nom])) return $cache[$nom];
    if (!$nom || !preg_match('/^[A-Za-z0-9._-]{1,120}$/', $nom)) return $cache[$nom] = null;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS photos_visages (
            nom VARCHAR(120) NOT NULL PRIMARY KEY, iw INT NOT NULL DEFAULT 0, ih INT NOT NULL DEFAULT 0,
            fx FLOAT NULL, fy FLOAT NULL, fw FLOAT NULL, fh FLOAT NULL, trouve TINYINT NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $st = $pdo->prepare("SELECT * FROM photos_visages WHERE nom = ?");
        $st->execute([$nom]);
        $r = $st->fetch();
        if ($r) {
            return $cache[$nom] = ((int)$r['trouve'] === 1 && $r['fw'] > 0)
                ? ['iw' => (int)$r['iw'], 'ih' => (int)$r['ih'], 'x' => (float)$r['fx'], 'y' => (float)$r['fy'], 'w' => (float)$r['fw'], 'h' => (float)$r['fh']] : null;
        }
        // détecteur indisponible (pas de Python / OpenCV) : on ne mémorise rien, repli sur l'ancien cadrage
        if (!function_exists('shell_exec') || !is_file(__DIR__ . '/../docker/face.py')) return $cache[$nom] = null;
        // limite de détections par requête (les photos suivantes seront traitées aux affichages suivants)
        static $calculs = 0;
        $max = isset($GLOBALS['JOS_VISAGES_MAX']) ? (int)$GLOBALS['JOS_VISAGES_MAX'] : 8;
        if ($calculs >= $max) return $cache[$nom] = null;
        $calculs++;
        $octets = photoOctets($pdo, $nom);
        if (!$octets) return $cache[$nom] = null;
        $tmp = tempnam(sys_get_temp_dir(), 'vis');
        file_put_contents($tmp, $octets);
        $dim = @getimagesize($tmp);
        $sortie = @shell_exec('timeout 25 python3 ' . escapeshellarg(__DIR__ . '/../docker/face.py') . ' ' . escapeshellarg($tmp) . ' 2>/dev/null');
        @unlink($tmp);
        $j = json_decode(trim((string)$sortie), true);
        if (!is_array($j) || !$dim) {
            if ($sortie === null || $sortie === '') return $cache[$nom] = null; // Python absent : réessaiera plus tard
            $j = [];
        }
        $trouve = isset($j['w']) && $j['w'] > 0 ? 1 : 0;
        $pdo->prepare("INSERT INTO photos_visages (nom, iw, ih, fx, fy, fw, fh, trouve) VALUES (?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE iw=VALUES(iw), ih=VALUES(ih), fx=VALUES(fx), fy=VALUES(fy), fw=VALUES(fw), fh=VALUES(fh), trouve=VALUES(trouve)")
            ->execute([$nom, (int)($dim[0] ?? 0), (int)($dim[1] ?? 0), $trouve ? $j['x'] : null, $trouve ? $j['y'] : null, $trouve ? $j['w'] : null, $trouve ? $j['h'] : null, $trouve]);
        return $cache[$nom] = $trouve ? ['iw' => (int)$dim[0], 'ih' => (int)$dim[1], 'x' => (float)$j['x'], 'y' => (float)$j['y'], 'w' => (float)$j['w'], 'h' => (float)$j['h']] : null;
    } catch (Throwable $e) { return $cache[$nom] = null; }
}

/**
 * Zone à afficher (fractions de l'image : x, y, w, h) pour un cadre de rapport $ratio (largeur / hauteur),
 * centrée sur le visage (visage = ~40 % de la largeur du cadre, yeux au tiers haut). Null si aucun visage détecté.
 */
function photoCadrage(PDO $pdo, $nom, $ratio, $part = 0.40) {
    $v = photoVisage($pdo, $nom);
    if (!$v || $v['iw'] < 1 || $v['ih'] < 1) return null;
    $iw = $v['iw']; $ih = $v['ih'];
    $fw = $v['w'] * $iw; $fcx = ($v['x'] + $v['w'] / 2) * $iw; $fcy = ($v['y'] + $v['h'] / 2) * $ih;
    $cw = $fw / $part; $ch = $cw / $ratio;                // fenêtre en pixels
    $k = min(1, $iw / $cw, $ih / $ch);                    // ne dépasse pas l'image
    $cw *= $k; $ch *= $k;
    $x = max(0, min($iw - $cw, $fcx - $cw / 2));
    $y = max(0, min($ih - $ch, $fcy - 0.36 * $ch));
    return ['x' => $x / $iw, 'y' => $y / $ih, 'w' => $cw / $iw, 'h' => $ch / $ih];
}

/** Attributs HTML du cadre photo des badges : [style du conteneur interne (img), ...]. Retourne le style CSS de l'image. */
function photoStyleCadrage($c) {
    return 'position:absolute;max-width:none;object-fit:fill;width:' . round(100 / $c['w'], 3) . '%;height:' . round(100 / $c['h'], 3) . '%;left:-' . round($c['x'] / $c['w'] * 100, 3) . '%;top:-' . round($c['y'] / $c['h'] * 100, 3) . '%;';
}

/* ------------------------------------------------------------------ */
/*  Noms des dortoirs : les quatre Califes (frères) et quatre figures féminines (sœurs)  */
/* ------------------------------------------------------------------ */
const DORTOIRS_FRERES = ['ABU BAKR AS-SIDDIQ', 'OUMAR IBN AL-KHATTAB', 'OUTHMAN IBN AFFAN', 'ALI IBN ABI TALIB'];
const DORTOIRS_SOEURS = ['KHADÎDJA BINT KHOUWAYLID', 'AÏCHA BINT ABOU BAKR', 'FATIMA BINT MUHAMMAD', 'HAFSA BINT OUMAR'];

/** Renomme (une seule fois) « Dortoir Hommes 1..4 / Femmes 1..4 » dans la table dortoirs et chez les séminaristes. */
function dortoirsRenommer(PDO $pdo) {
    static $fait = false;
    if ($fait) return;
    $fait = true;
    try {
        $st = $pdo->query("SELECT COUNT(*) FROM dortoirs WHERE nom LIKE 'Dortoir Hommes %' OR nom LIKE 'Dortoir Femmes %'");
        if ((int)$st->fetchColumn() === 0) return;
        foreach ([['Hommes', DORTOIRS_FRERES], ['Femmes', DORTOIRS_SOEURS]] as [$groupe, $noms]) {
            foreach ($noms as $i => $nouveau) {
                $ancien = 'Dortoir ' . $groupe . ' ' . ($i + 1);
                $pdo->prepare("UPDATE dortoirs SET nom = ? WHERE nom = ?")->execute([$nouveau, $ancien]);
                $pdo->prepare("UPDATE seminaristes SET dortoir = ? WHERE dortoir = ?")->execute([$nouveau, $ancien]);
            }
        }
    } catch (Throwable $e) { error_log('Renommage dortoirs : ' . $e->getMessage()); }
}


/** Table des programmes journaliers (fichier stocké en base : disque éphémère sur Render). */
function programmePreparer(PDO $pdo) {
    $pdo->exec("CREATE TABLE IF NOT EXISTS programmes_journaliers (
        id INT AUTO_INCREMENT PRIMARY KEY,
        titre VARCHAR(160) NOT NULL,
        nom_fichier VARCHAR(160) NOT NULL,
        mime VARCHAR(60) NOT NULL,
        donnees LONGBLOB NOT NULL,
        publie TINYINT(1) NOT NULL DEFAULT 0,
        auteur VARCHAR(120) DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

/** Bandeau affiché à tout le monde quand un programme journalier est publié. */
function programmeBandeau(PDO $pdo) {
    try {
        programmePreparer($pdo);
        $p = $pdo->query("SELECT id, titre, created_at FROM programmes_journaliers WHERE publie = 1 ORDER BY id DESC LIMIT 1")->fetch();
    } catch (Throwable $e) { return ''; }
    if (!$p) return '';
    $u = BASE_URL . '/programme?id=' . (int)$p['id'];
    return '<div class="programme-bandeau"><span class="pb-ico"></span><div><strong>Programme journalier</strong><br><small>' . e($p['titre']) . '</small></div>'
        . '<a class="btn btn-or btn-sm" href="' . $u . '" target="_blank" rel="noopener">Voir</a> '
        . '<a class="btn btn-outline btn-sm" href="' . $u . '&dl=1">Télécharger</a></div>';
}

/** Colonne « responsable de commission » sur les membres (cochée par les administrateurs). */
function responsablePreparer(PDO $pdo) {
    static $ok = false;
    if ($ok) return;
    $ok = true;
    try {
        if (!$pdo->query("SHOW COLUMNS FROM membres_commission LIKE 'responsable'")->fetch()) {
            $pdo->exec("ALTER TABLE membres_commission ADD responsable TINYINT(1) NOT NULL DEFAULT 0");
        }
    } catch (Throwable $e) { error_log('Migration responsable : ' . $e->getMessage()); }
}

/** Le compte connecté est-il membre ET responsable de sa commission ? */
function estResponsableCommission(PDO $pdo) {
    $u = utilisateurCourant();
    if (!$u || $u['role'] !== 'membre' || empty($u['membre_id'])) return false;
    responsablePreparer($pdo);
    try {
        $st = $pdo->prepare("SELECT responsable FROM membres_commission WHERE id = ?");
        $st->execute([$u['membre_id']]);
        return (int)$st->fetchColumn() === 1;
    } catch (Throwable $e) { return false; }
}

/** Renomme la section « SOUNTIATA KEÏTA » en « SOUNDJATA KEÏTA » pour les inscriptions déjà enregistrées. */
function sectionsRenommer(PDO $pdo) {
    static $ok = false;
    if ($ok) return;
    $ok = true;
    try {
        $st = $pdo->prepare("UPDATE seminaristes SET section = 'SOUNDJATA KEÏTA' WHERE section = 'SOUNTIATA KEÏTA'");
        $st->execute();
    } catch (Throwable $e) { error_log('Renommage section : ' . $e->getMessage()); }
}


/** Liens courts partageables (/l/CODE), créés uniquement par le super administrateur. */
const LIENS_COURTS = [
    'seminariste' => ['Formulaire des séminaristes', '/inscription_seminariste', 6],
    'commission'  => ['Formulaire des membres de commission', '/inscription_commission', 6],
    'visiteur'    => ['Formulaire des visiteurs', '/visiteur', 6],
    'logistique'  => ['Liste de la commission Logistique (lecture seule, à envoyer à son responsable)', null, 10],
    'protocole'   => ['Liste de la commission Protocole (lecture seule, à envoyer à son responsable)', null, 10],
    'niveaux'     => ['Niveaux selon les notes (commission scientifique)', null, 10],
    'halaqat'     => ['Halaqât at-Ta’lîm : niveau de Coran (commission scientifique, sans compte)', null, 10],
    'officiels'   => ['Officiels du protocole : formulaire + base avec progression (commission protocole, sans compte)', null, 10],
    'ressources'  => ['Archives de la commission scientifique (fichiers à ouvrir ou télécharger, sans compte)', null, 10],
];
function liensCourtsPreparer(PDO $pdo) {
    static $ok = false;
    if ($ok) return;
    $ok = true;
    $pdo->exec("CREATE TABLE IF NOT EXISTS liens_courts (cible VARCHAR(20) NOT NULL PRIMARY KEY, code VARCHAR(20) NOT NULL UNIQUE, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
    // Lien « Officiels du protocole » créé une seule fois (le super administrateur peut ensuite le renouveler ou le désactiver dans « Liens »).
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS parametres (cle VARCHAR(80) NOT NULL PRIMARY KEY, valeur TEXT)");
        $deja = $pdo->prepare("SELECT 1 FROM parametres WHERE cle = 'lien_officiels_v1'");
        $deja->execute();
        if (!$deja->fetchColumn()) {
            $pdo->prepare("INSERT IGNORE INTO liens_courts (cible, code) VALUES ('officiels', 'mb3aq46sxt')")->execute();
            $pdo->exec("INSERT IGNORE INTO parametres (cle, valeur) VALUES ('lien_officiels_v1', '1')");
        }
    } catch (Throwable $e) { error_log('Lien officiels : ' . $e->getMessage()); }
}
function codeCourt($longueur) {
    $alpha = 'abcdefghjkmnpqrstuvwxyz23456789';
    $c = '';
    for ($i = 0; $i < $longueur; $i++) { $c .= $alpha[random_int(0, strlen($alpha) - 1)]; }
    return $c;
}


/** Colonne « paye_declare » : 1 = la personne a indiqué avoir payé (à valider par la Finance), 0 = en attente de paiement. */
function paiementsPreparer(PDO $pdo) {
    static $ok = false;
    if ($ok) return;
    $ok = true;
    try {
        if (!$pdo->query("SHOW COLUMNS FROM paiements LIKE 'paye_declare'")->fetch()) {
            $pdo->exec("ALTER TABLE paiements ADD paye_declare TINYINT(1) NOT NULL DEFAULT 0");
            // Paiements déjà en attente avant cette évolution : le parcours impliquait que la personne avait payé
            $pdo->exec("UPDATE paiements SET paye_declare = 1 WHERE statut = 'en attente'");
        }
    } catch (Throwable $e) { error_log('Migration paye_declare : ' . $e->getMessage()); }
    // Plus de validation manuelle : un séminariste inscrit avec un ticket acheté est validé automatiquement.
    try {
        if ($pdo->query("SHOW COLUMNS FROM seminaristes LIKE 'ticket_code'")->fetch()) {
            $pdo->exec("UPDATE paiements p JOIN seminaristes s ON s.id = p.seminariste_id
                SET p.statut = 'validé', p.paye_declare = 1,
                    p.reference_transaction = IF(p.reference_transaction = '' OR p.reference_transaction IS NULL, CONCAT('ESPECES-', p.id), p.reference_transaction),
                    p.code_recu = COALESCE(p.code_recu, SUBSTRING(MD5(CONCAT(p.id, RAND())), 1, 24)),
                    p.date_validation = NOW(), p.montant = " . (int)FRAIS_PARTICIPATION . "
                WHERE p.statut = 'en attente' AND s.ticket_code IS NOT NULL AND s.ticket_code <> ''");
        }
    } catch (Throwable $e) { error_log('Validation automatique : ' . $e->getMessage()); }
}
