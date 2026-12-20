<?php
/**
 * Activités du camp : planning avec date et heure de début, utilisé par le compte à rebours en direct.
 * Seules les activités « publiées » apparaissent sur le compte à rebours public.
 */
function activitesPreparer(PDO $pdo) {
    static $ok = false;
    if ($ok) return;
    $ok = true;
    $pdo->exec("CREATE TABLE IF NOT EXISTS activites (
        id INT AUTO_INCREMENT PRIMARY KEY,
        titre VARCHAR(190) NOT NULL,
        lieu VARCHAR(190) NOT NULL DEFAULT '',
        date_debut DATETIME NOT NULL,
        date_fin DATETIME NULL,
        publie TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_activites_debut (date_debut)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

/** Activités publiées qui ne sont pas encore terminées (en cours ou à venir), dans l'ordre. */
function activitesAVenir(PDO $pdo, $limite = 30) {
    activitesPreparer($pdo);
    $st = $pdo->prepare("SELECT id, titre, lieu, date_debut, date_fin FROM activites
        WHERE publie = 1 AND COALESCE(date_fin, DATE_ADD(date_debut, INTERVAL 2 HOUR)) > NOW()
        ORDER BY date_debut ASC LIMIT " . (int)$limite);
    $st->execute();
    return $st->fetchAll();
}
