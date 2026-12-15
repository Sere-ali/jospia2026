<?php
/**
 * Commission logistique : matériel emprunté (personne ou lieu, quantité) et salles
 * transformées en dortoirs (nombre de bancs, disposition photographiée).
 */
function logistiquePreparer(PDO $pdo) {
    static $ok = false;
    if ($ok) return;
    $ok = true;
    rolesPreparer($pdo);
    photoTableBase($pdo);
    $pdo->exec("CREATE TABLE IF NOT EXISTS logistique_materiel (
        id INT AUTO_INCREMENT PRIMARY KEY,
        date_retrait DATE NOT NULL,
        source VARCHAR(190) NOT NULL,
        designation VARCHAR(190) NOT NULL,
        quantite INT NOT NULL,
        observation VARCHAR(255) NULL,
        cree_par VARCHAR(120) NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_log_mat_date (date_retrait)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS logistique_salles (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nom_salle VARCHAR(120) NOT NULL,
        nombre_bancs INT NOT NULL DEFAULT 0,
        disposition VARCHAR(120) NULL,
        observation VARCHAR(255) NULL,
        cree_par VARCHAR(120) NULL,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_log_salle_nom (nom_salle)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // Colonnes ajoutées après la première version (restitution du matériel, affectation des salles)
    try { $pdo->exec("ALTER TABLE logistique_materiel ADD COLUMN IF NOT EXISTS date_restitution DATE NULL, ADD COLUMN IF NOT EXISTS restitue_a VARCHAR(190) NULL"); } catch (Throwable $e) {}
    try { $pdo->exec("ALTER TABLE logistique_salles ADD COLUMN IF NOT EXISTS affectation VARCHAR(120) NULL"); } catch (Throwable $e) {}
    try { $pdo->exec("ALTER TABLE logistique_salles DROP COLUMN IF EXISTS affectation_detail"); } catch (Throwable $e) {}
}

/**
 * Change le dortoir d'un séminariste (attribution par la commission logistique).
 * Tient à jour l'occupation des dortoirs et le niveau Pépinière comme le fait le recalcul automatique.
 * Retourne un message d'erreur, ou null si tout est correct.
 */
function logistiqueChangerDortoir(PDO $pdo, int $id, string $cible) {
    $st = $pdo->prepare("SELECT id, genre, dortoir, test_complete, niveau_affecte FROM seminaristes WHERE id = ?");
    $st->execute([$id]);
    $s = $st->fetch();
    if (!$s) return "Séminariste introuvable.";
    if ($cible === ($s['dortoir'] ?? '')) return null;
    $ancien = $s['dortoir'] ?? '';
    if ($cible !== 'Pépinière') {
        $d = $pdo->prepare("SELECT nom, genre, capacite, occupation FROM dortoirs WHERE nom = ?");
        $d->execute([$cible]);
        $dortoir = $d->fetch();
        if (!$dortoir) return "Dortoir inconnu.";
        if ($dortoir['genre'] !== $s['genre']) return "Ce dortoir n'est pas pour ce genre.";
        if ((int)$dortoir['occupation'] >= (int)$dortoir['capacite']) return "Le dortoir " . $dortoir['nom'] . " est complet.";
    }
    if ($ancien !== '' && $ancien !== 'Pépinière') {
        $pdo->prepare("UPDATE dortoirs SET occupation = GREATEST(occupation - 1, 0) WHERE nom = ?")->execute([$ancien]);
    }
    if ($cible !== 'Pépinière') {
        $pdo->prepare("UPDATE dortoirs SET occupation = occupation + 1 WHERE nom = ?")->execute([$cible]);
        $niveau = ($ancien === 'Pépinière' && !$s['test_complete']) ? null : $s['niveau_affecte'];
    } else {
        $niveau = $s['test_complete'] ? $s['niveau_affecte'] : 'Pépinière';
    }
    $pdo->prepare("UPDATE seminaristes SET dortoir = ?, niveau_affecte = ? WHERE id = ?")->execute([$cible, $niveau, $id]);
    return null;
}

/**
 * Enregistre la photo de la disposition d'une salle. Pas de détourage (ce n'est pas un portrait) :
 * seulement réduction, copie sur le disque et copie durable en base.
 * Retourne le nom du fichier, ou null si la photo est refusée.
 */
function logistiqueEnregistrerPhoto(PDO $pdo, $fichier) {
    if (!isset($fichier) || ($fichier['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) return null;
    $ext = strtolower(pathinfo($fichier['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) return null;
    if ($fichier['size'] > 8 * 1024 * 1024) return null;
    $info = @getimagesize($fichier['tmp_name']);
    if (!$info) return null;
    $nom = 'logi_' . bin2hex(random_bytes(8)) . '.' . ($ext === 'jpeg' ? 'jpg' : $ext);
    $chemin = __DIR__ . '/../uploads/photos/' . $nom;
    if (!move_uploaded_file($fichier['tmp_name'], $chemin)) return null;
    photoRedimensionner($chemin, $ext, 1600); // assez net pour voir les rangées de bancs, léger pour la base
    photoSauvegarderEnBase($nom, $chemin, $ext);
    return $nom;
}
