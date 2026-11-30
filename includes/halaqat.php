<?php
/** HALAQÂT AT-TA'LÎM : niveau de Coran de chaque séminariste (commission scientifique). */
const HALAQAT_NIVEAUX = [1 => 'AT-TA’SÎS', 2 => 'AT-TAMKÎN', 3 => 'AL-ITQÂN', 4 => 'AL-IHSÂN'];

function halaqatPreparer(PDO $pdo) {
    static $ok = false;
    if ($ok) return;
    $ok = true;
    $cols = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'seminaristes'")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('niveau_coran', $cols, true))      $pdo->exec("ALTER TABLE seminaristes ADD COLUMN niveau_coran TINYINT NULL DEFAULT NULL");
    if (!in_array('niveau_coran_date', $cols, true)) $pdo->exec("ALTER TABLE seminaristes ADD COLUMN niveau_coran_date DATETIME NULL DEFAULT NULL");
    if (!in_array('niveau_coran_par', $cols, true))  $pdo->exec("ALTER TABLE seminaristes ADD COLUMN niveau_coran_par VARCHAR(120) NULL DEFAULT NULL");
}
