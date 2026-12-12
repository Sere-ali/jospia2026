<?php
/*  JOSPIA TV : diffusion en direct des activités, pilotée par la commission Mobilisation, Information et Communication.
 *  Le flux vidéo vient d'une plateforme (YouTube Live, Facebook Live, ou un flux HLS .m3u8) ; le site l'affiche comme une chaîne.
 *  Rien n'est supprimé par la commission : un programme s'annule, une archive se retire par le super administrateur. */

const TV_ROLES = ['communication', 'admin', 'superadmin'];
const TV_STATUTS = ['direct' => 'En direct', 'programme' => 'Suivre le programme', 'aleatoire' => 'Suivre la liste', 'pause' => 'Pause', 'hors_antenne' => 'Hors antenne'];

function tvPreparer(PDO $pdo) {
    static $ok = false;
    if ($ok) return;
    $ok = true;
    rolesPreparer($pdo); // le rôle « communication » doit exister
    $pdo->exec("CREATE TABLE IF NOT EXISTS tv_etat (
        id TINYINT PRIMARY KEY,
        statut VARCHAR(20) NOT NULL DEFAULT 'hors_antenne',
        titre VARCHAR(255) NOT NULL DEFAULT '',
        source_type VARCHAR(20) NOT NULL DEFAULT 'youtube',
        source_url VARCHAR(500) NOT NULL DEFAULT '',
        bandeau VARCHAR(255) NOT NULL DEFAULT '',
        maj_nom VARCHAR(150) NULL,
        maj_at DATETIME NULL) ENGINE=InnoDB");
    $pdo->exec("INSERT IGNORE INTO tv_etat (id) VALUES (1)");
    // Première mise en service : tant que personne n'a encore piloté l'antenne (maj_at vide),
    // la vidéo d'explication passe en boucle. Dès qu'un membre de la commission agit, ce réglage ne s'applique plus.
    $pdo->exec("UPDATE tv_etat SET statut = 'direct', titre = 'Comment s\'inscrire', source_type = 'mp4',
                source_url = '/assets/tv/explication-inscription.mp4'
                WHERE id = 1 AND maj_at IS NULL AND statut = 'hors_antenne' AND source_url = ''");
    $pdo->exec("CREATE TABLE IF NOT EXISTS tv_programme (
        id INT AUTO_INCREMENT PRIMARY KEY,
        debut DATETIME NOT NULL,
        fin DATETIME NULL,
        titre VARCHAR(255) NOT NULL,
        description TEXT NULL,
        lieu VARCHAR(150) NOT NULL DEFAULT '',
        statut VARCHAR(20) NOT NULL DEFAULT 'prevu',
        saisi_nom VARCHAR(150) NOT NULL DEFAULT '',
        modifie_nom VARCHAR(150) NULL, modifie_at DATETIME NULL,
        INDEX idx_tv_prog_debut (debut)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE IF NOT EXISTS tv_archives (
        id INT AUTO_INCREMENT PRIMARY KEY,
        titre VARCHAR(255) NOT NULL,
        date_activite DATE NULL,
        source_type VARCHAR(20) NOT NULL DEFAULT 'youtube',
        source_url VARCHAR(500) NOT NULL,
        saisi_nom VARCHAR(150) NOT NULL DEFAULT '',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
    // Colonnes ajoutées : arrêt programmé de la diffusion et source propre à chaque activité.
    $pdo->exec("ALTER TABLE tv_etat ADD COLUMN IF NOT EXISTS arret_prevu DATETIME NULL");
    $pdo->exec("CREATE TABLE IF NOT EXISTS tv_playlist (
        id INT AUTO_INCREMENT PRIMARY KEY,
        titre VARCHAR(255) NOT NULL,
        source_type VARCHAR(20) NOT NULL,
        source_url VARCHAR(500) NOT NULL,
        duree_min INT NOT NULL DEFAULT 5,
        actif TINYINT(1) NOT NULL DEFAULT 1,
        saisi_nom VARCHAR(150) NOT NULL DEFAULT '',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
    $pdo->exec("ALTER TABLE tv_etat ADD COLUMN IF NOT EXISTS aleatoire_id INT NULL, ADD COLUMN IF NOT EXISTS aleatoire_fin DATETIME NULL");
    $pdo->exec("ALTER TABLE tv_playlist ADD COLUMN IF NOT EXISTS ordre INT NOT NULL DEFAULT 0");
    $pdo->exec("UPDATE tv_playlist SET ordre = id WHERE ordre = 0"); // éléments créés avant l'ordre manuel
    $pdo->exec("ALTER TABLE tv_programme ADD COLUMN IF NOT EXISTS source_type VARCHAR(20) NULL, ADD COLUMN IF NOT EXISTS source_url VARCHAR(500) NULL, ADD COLUMN IF NOT EXISTS type VARCHAR(20) NOT NULL DEFAULT 'activite'");
}

function tvCompteNom() {
    $u = function_exists('utilisateurCourant') ? utilisateurCourant() : null;
    $nom = $u['nom_affiche'] ?? $_SESSION['compte']['nom_affiche'] ?? '';
    return $nom !== '' ? $nom : ($u['identifiant'] ?? 'Compte inconnu');
}

function peutGererTv() {
    $u = function_exists('utilisateurCourant') ? utilisateurCourant() : null;
    return $u && in_array($u['role'], TV_ROLES, true);
}

/**
 * Transforme le lien donné par la commission en adresse de lecture autorisée.
 * Renvoie [type, url] ou [null, message d'erreur].
 */
function tvSourceValide($type, $lien) {
    $lien = trim((string)$lien);
    if ($lien === '') return [null, "Collez le lien de la diffusion."];
    if (mb_strlen($lien) > 500) return [null, "Lien trop long."];
    $hote = strtolower((string)parse_url($lien, PHP_URL_HOST));
    $chemin = (string)parse_url($lien, PHP_URL_PATH);
    $requete = (string)parse_url($lien, PHP_URL_QUERY);

    if ($type === 'youtube') {
        // youtube.com/watch?v=ID, youtu.be/ID, youtube.com/live/ID, youtube.com/embed/ID
        $id = null;
        if (in_array($hote, ['youtu.be', 'www.youtu.be'], true)) $id = trim($chemin, '/');
        elseif (preg_match('#(^|\.)youtube\.com$#', $hote)) {
            parse_str($requete, $q);
            if (!empty($q['v'])) $id = $q['v'];
            elseif (preg_match('#^/(live|embed)/([A-Za-z0-9_-]+)#', $chemin, $m)) $id = $m[2];
        }
        if (!$id || !preg_match('/^[A-Za-z0-9_-]{6,20}$/', $id)) return [null, "Lien YouTube non reconnu. Exemple : https://www.youtube.com/live/XXXXXXXX"];
        return ['youtube', 'https://www.youtube.com/embed/' . $id . '?autoplay=1&rel=0'];
    }
    if ($type === 'facebook') {
        if (!preg_match('#(^|\.)facebook\.com$#', $hote) && $hote !== 'fb.watch') return [null, "Lien Facebook non reconnu."];
        return ['facebook', 'https://www.facebook.com/plugins/video.php?href=' . rawurlencode($lien) . '&show_text=false&autoplay=true'];
    }
    if ($type === 'hls') {
        if (parse_url($lien, PHP_URL_SCHEME) !== 'https' || !preg_match('#\.m3u8$#i', $chemin)) return [null, "Le flux doit être une adresse https se terminant par .m3u8"];
        return ['hls', $lien];
    }
    if ($type === 'mp4') {
        // Vidéo déposée dans le site (dossier assets/tv/), lue en boucle sur la chaîne.
        $lien = '/' . ltrim($lien, '/');
        if (!preg_match('#^/assets/tv/[A-Za-z0-9._-]+\.mp4$#i', $lien) || !is_file(__DIR__ . '/..' . $lien)) return [null, "Fichier vidéo introuvable dans assets/tv/."];
        return ['mp4', $lien];
    }
    return [null, "Type de diffusion inconnu."];
}

/**
 * État courant de la chaîne (page et API publique).
 * - un arrêt programmé passé coupe la diffusion ;
 * - en mode « Suivre le programme », la chaîne passe toute seule à l'activité en cours.
 */
function tvEtat(PDO $pdo) {
    tvPreparer($pdo);
    $e = $pdo->query("SELECT * FROM tv_etat WHERE id = 1")->fetch();
    $prog = $pdo->query("SELECT id, debut, fin, titre, description, lieu, statut FROM tv_programme WHERE DATE(debut) >= DATE_SUB(CURDATE(), INTERVAL 1 DAY) ORDER BY debut LIMIT 60")->fetchAll();
    $maintenant = date('Y-m-d H:i:s');
    $arrete = !empty($e['arret_prevu']) && $maintenant >= $e['arret_prevu'];
    if ($arrete) {
        $e['statut'] = 'hors_antenne';
    } elseif ($e['statut'] === 'aleatoire') {
        // Suivre la liste : les éléments passent dans l'ordre défini par la commission MIC, puis reviennent au premier.
        $maintenant2 = $maintenant;
        if (empty($e['aleatoire_id']) || empty($e['aleatoire_fin']) || $maintenant2 >= $e['aleatoire_fin']) {
            $liste = $pdo->query("SELECT id, titre, source_type, source_url, duree_min FROM tv_playlist WHERE actif = 1 ORDER BY ordre, id")->fetchAll();
            $choix = null;
            if ($liste) {
                $pos = -1;
                foreach ($liste as $k => $l) { if ((int)$l['id'] === (int)($e['aleatoire_id'] ?? 0)) { $pos = $k; break; } }
                $choix = $liste[($pos + 1) % count($liste)];
            }
            if ($choix) {
                $pdo->prepare("UPDATE tv_etat SET aleatoire_id = ?, aleatoire_fin = DATE_ADD(NOW(), INTERVAL ? MINUTE) WHERE id = 1")
                    ->execute([(int)$choix['id'], max(1, (int)$choix['duree_min'])]);
                $e['aleatoire_id'] = (int)$choix['id'];
                $e['aleatoire_fin'] = date('Y-m-d H:i:s', time() + max(1, (int)$choix['duree_min']) * 60);
                $e['titre'] = $choix['titre'];
                $e['source_type'] = $choix['source_type'];
                $e['source_url'] = $choix['source_url'];
            } else {
                $e['statut'] = 'hors_antenne';
            }
        }
        if ($e['statut'] === 'aleatoire') {
            $cur = $pdo->prepare("SELECT titre, source_type, source_url, duree_min FROM tv_playlist WHERE id = ?");
            $cur->execute([(int)$e['aleatoire_id']]);
            if ($x = $cur->fetch()) {
                $e['statut'] = 'direct';
                $e['titre'] = $x['titre'];
                $e['source_type'] = $x['source_type'];
                $e['source_url'] = $x['source_url'];
                $e['item_id'] = (int)$e['aleatoire_id'];
                $e['item_type'] = 'aleatoire';
                // Synchronisation : chaque spectateur reprend l'élément au point où la chaîne en est.
                $e['position_secondes'] = max(0, (int)$x['duree_min'] * 60 - (strtotime($e['aleatoire_fin']) - time()));
            } else {
                $e['statut'] = 'hors_antenne';
            }
        }
    } elseif ($e['statut'] === 'programme') {
        $cur = $pdo->prepare("SELECT id, type, titre, source_type, source_url, debut FROM tv_programme
                              WHERE statut <> 'annule' AND source_url IS NOT NULL AND source_url <> ''
                              AND debut <= ? AND (fin IS NULL OR fin > ?) ORDER BY debut DESC LIMIT 1");
        $cur->execute([$maintenant, $maintenant]);
        if ($x = $cur->fetch()) {
            $e['statut'] = 'direct';
            $e['source_type'] = $x['source_type'];
            $e['source_url'] = $x['source_url'];
            $e['titre'] = $x['titre'];
            $e['item_id'] = (int)$x['id'];
            $e['item_type'] = $x['type'];
            $e['position_secondes'] = max(0, time() - strtotime($x['debut']));
        } else {
            // Rien au programme à cet instant : la chaîne diffuse au hasard un élément de la liste, pour tous les spectateurs.
            $e = tvFondAleatoire($pdo, $e);
        }
    }
    return ['etat' => $e, 'programme' => $prog];
}

/**
 * Diffusion de remplissage : quand aucune activité du programme ne passe, la chaîne
 * tire au hasard un élément actif de la liste. Le tirage est gardé en base pour que
 * tous les spectateurs voient le même élément, au même point, jusqu'à sa fin.
 */
function tvFondAleatoire(PDO $pdo, array $e) {
    $liste = $pdo->query("SELECT id, titre, source_type, source_url, duree_min FROM tv_playlist WHERE actif = 1")->fetchAll();
    if (!$liste) { $e['statut'] = 'hors_antenne'; return $e; }
    $actuel = null;
    foreach ($liste as $l) { if ((int)$l['id'] === (int)($e['aleatoire_id'] ?? 0)) { $actuel = $l; break; } }
    if (empty($e['aleatoire_fin']) || $actuel === null || time() >= strtotime($e['aleatoire_fin'])) {
        // Tirage au sort : on évite de rejouer le même élément s'il y en a d'autres.
        $choix_possibles = count($liste) > 1 ? array_values(array_filter($liste, function ($l) use ($e) { return (int)$l['id'] !== (int)($e['aleatoire_id'] ?? 0); })) : $liste;
        $choix = $choix_possibles[random_int(0, count($choix_possibles) - 1)];
        $pdo->prepare("UPDATE tv_etat SET aleatoire_id = ?, aleatoire_fin = DATE_ADD(NOW(), INTERVAL ? MINUTE) WHERE id = 1")
            ->execute([(int)$choix['id'], max(1, (int)$choix['duree_min'])]);
        $e['aleatoire_id'] = (int)$choix['id'];
        $e['aleatoire_fin'] = date('Y-m-d H:i:s', time() + max(1, (int)$choix['duree_min']) * 60);
        $actuel = $choix;
    }
    $e['statut'] = 'direct';
    $e['titre'] = $actuel['titre'];
    $e['source_type'] = $actuel['source_type'];
    $e['source_url'] = $actuel['source_url'];
    $e['item_id'] = (int)$actuel['id'];
    $e['item_type'] = 'aleatoire';
    $e['position_secondes'] = max(0, (int)$actuel['duree_min'] * 60 - (strtotime($e['aleatoire_fin']) - time()));
    return $e;
}
