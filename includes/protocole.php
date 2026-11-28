<?php
/** Commission protocole : enregistrement des officiels présents lors du séminaire. */
function protocolePreparer(PDO $pdo) {
    static $ok = false;
    if ($ok) return;
    $ok = true;
    rolesPreparer($pdo);
    $pdo->exec("CREATE TABLE IF NOT EXISTS officiels_protocole (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nom_prenoms VARCHAR(190) NOT NULL,
        profession VARCHAR(190) NOT NULL,
        genre VARCHAR(10) NOT NULL,
        contact VARCHAR(40) NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_off_genre (genre), INDEX idx_off_contact (contact)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
