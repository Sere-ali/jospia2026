<?php
/** Formateurs : enregistrement par formulaire public, base consultée par la commission scientifique (badges et diplômes). */
function formateursPreparer(PDO $pdo) {
    static $ok = false;
    if ($ok) return;
    $ok = true;
    $pdo->exec("CREATE TABLE IF NOT EXISTS formateurs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nom VARCHAR(120) NOT NULL,
        prenoms VARCHAR(190) NOT NULL,
        contact VARCHAR(40) NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_formateur_contact (contact)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    if (!$pdo->query("SHOW COLUMNS FROM formateurs LIKE 'fonction'")->fetch()) {
        $pdo->exec("ALTER TABLE formateurs ADD fonction VARCHAR(20) NOT NULL DEFAULT 'Formateur' AFTER prenoms");
    }
}
