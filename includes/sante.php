<?php
/*  Commission Santé : base des personnes allergiques et suivi des cas (maladie, médicament, posologie).
 *  Les séminaristes et les membres de commission sont retrouvés par matricule, nom ou prénom.
 *  Un cas ne se supprime pas : il reste dans le dossier, avec son auteur et sa date. */

const SANTE_ROLES = ['sante', 'admin', 'superadmin'];

/** Crée les tables si besoin (idempotent). */
function santePreparer(PDO $pdo) {
    static $ok = false;
    if ($ok) return;
    $ok = true;
    rolesPreparer($pdo); // le rôle « sante » doit exister dans la liste des rôles des comptes
    $pdo->exec("CREATE TABLE IF NOT EXISTS sante_dossiers (
        id INT AUTO_INCREMENT PRIMARY KEY,
        type VARCHAR(20) NOT NULL,
        personne_id INT NOT NULL,
        matricule VARCHAR(50) NOT NULL DEFAULT '',
        nom_prenoms VARCHAR(150) NOT NULL DEFAULT '',
        allergies TEXT NULL,
        allergies_maj_nom VARCHAR(150) NULL,
        allergies_maj_at DATETIME NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_sante_personne (type, personne_id)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE IF NOT EXISTS sante_cas (
        id INT AUTO_INCREMENT PRIMARY KEY,
        dossier_id INT NOT NULL,
        date_cas DATETIME NOT NULL,
        maladie VARCHAR(255) NOT NULL,
        symptomes TEXT NULL,
        medicament VARCHAR(255) NOT NULL DEFAULT '',
        posologie VARCHAR(255) NOT NULL DEFAULT '',
        quantite VARCHAR(60) NOT NULL DEFAULT '',
        evolution VARCHAR(255) NOT NULL DEFAULT '',
        saisi_par INT NULL,
        saisi_nom VARCHAR(150) NOT NULL DEFAULT '',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_sante_cas_dossier (dossier_id)) ENGINE=InnoDB");
}

function santeCompteNom() {
    $u = function_exists('utilisateurCourant') ? utilisateurCourant() : null;
    $nom = $u['nom_affiche'] ?? $_SESSION['compte']['nom_affiche'] ?? '';
    return $nom !== '' ? $nom : ($u['identifiant'] ?? 'Compte inconnu');
}

function santeCompteId() {
    $id = $_SESSION['compte_id'] ?? $_SESSION['compte']['id'] ?? null;
    return $id !== null ? (int)$id : null;
}

/** Recherche par matricule, nom ou prénom parmi les séminaristes et les membres de commission. */
function santeRechercher(PDO $pdo, $q) {
    $q = trim($q);
    if (mb_strlen($q) < 2) return [];
    $like = '%' . $q . '%';
    $st = $pdo->prepare("SELECT 'seminariste' AS type, id, matricule, nom_prenoms, CONCAT(anyama, ' · ', section) AS info
                         FROM seminaristes WHERE matricule LIKE ? OR nom_prenoms LIKE ?
                         UNION ALL
                         SELECT 'membre' AS type, id, matricule, nom_prenoms, commission AS info
                         FROM membres_commission WHERE matricule LIKE ? OR nom_prenoms LIKE ?
                         ORDER BY nom_prenoms LIMIT 40");
    $st->execute([$like, $like, $like, $like]);
    return $st->fetchAll();
}

/** Ouvre (ou crée) le dossier santé d'une personne. Renvoie son id. */
function santeDossierPour(PDO $pdo, $type, $personneId) {
    $type = $type === 'membre' ? 'membre' : 'seminariste';
    $table = $type === 'membre' ? 'membres_commission' : 'seminaristes';
    $st = $pdo->prepare("SELECT matricule, nom_prenoms FROM $table WHERE id = ?");
    $st->execute([(int)$personneId]);
    $p = $st->fetch();
    if (!$p) return null;
    $pdo->prepare("INSERT INTO sante_dossiers (type, personne_id, matricule, nom_prenoms) VALUES (?,?,?,?)
                   ON DUPLICATE KEY UPDATE matricule = VALUES(matricule), nom_prenoms = VALUES(nom_prenoms)")
        ->execute([$type, (int)$personneId, (string)$p['matricule'], (string)$p['nom_prenoms']]);
    $st = $pdo->prepare("SELECT id FROM sante_dossiers WHERE type = ? AND personne_id = ?");
    $st->execute([$type, (int)$personneId]);
    return (int)$st->fetchColumn();
}

/** Accès à la commission santé. */
function peutVoirSante() {
    $u = function_exists('utilisateurCourant') ? utilisateurCourant() : null;
    return $u && in_array($u['role'], SANTE_ROLES, true);
}
