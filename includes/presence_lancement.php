<?php
/** Liste de présence de la cérémonie de lancement officiel des JOSPIA 2026 (formulaire public via QR code). */
function presencePreparer(PDO $pdo) {
    static $ok = false;
    if ($ok) return;
    $ok = true;
    $pdo->exec("CREATE TABLE IF NOT EXISTS presence_lancement (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nom_prenoms VARCHAR(190) NOT NULL,
        profession VARCHAR(190) NOT NULL,
        contact VARCHAR(40) NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_presence_contact (contact)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/** Contact ramené aux seuls chiffres (et « + » initial) pour éviter les doublons. */
function presenceContact($c) {
    $c = trim((string)$c);
    $plus = strpos($c, '+') === 0 ? '+' : '';
    return $plus . preg_replace('/\D+/', '', $c);
}
